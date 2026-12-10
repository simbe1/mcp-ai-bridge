<?php
/**
 * MCP request audit trail.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Stores one row per MCP request, and prunes old rows on the daily cron.
 *
 * ## Why a custom table
 *
 * An MCP request is not a post, a comment or an option, so there is nowhere in
 * core storage that keeps an append-only record of "who called which tool when,
 * and did it succeed". A custom table written on every request is the
 * straightforward equivalent of an access log, and the settings screen's
 * retention period is meaningless without one.
 *
 * Writes are best-effort: a missing table or a failed insert must never break
 * the MCP request that is being audited, so failures are swallowed after the
 * schema has been checked once per request.
 */
final class AuditLog {

	/**
	 * Table name suffix; the site prefix is added at runtime.
	 */
	public const TABLE_SUFFIX = 'mcp_ai_bridge_audit';

	/**
	 * Schema version stored in the options table.
	 *
	 * Bump this when the CREATE TABLE statement changes so dbDelta() runs again
	 * on the next load instead of only on activation.
	 */
	public const SCHEMA_VERSION = '1';

	/**
	 * Event name the adapter emits for every routed MCP call.
	 */
	public const REQUEST_EVENT = 'mcp.request';

	/**
	 * Registers the prune hook.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action(
			Installer::CRON_HOOK,
			static function (): void {
				self::prune_expired();
			}
		);
	}

	/**
	 * Creates or updates the audit table.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table = self::table_name();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event varchar(40) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT '',
			method varchar(64) NOT NULL DEFAULT '',
			target varchar(191) NOT NULL DEFAULT '',
			server_id varchar(191) NOT NULL DEFAULT '',
			duration_ms float DEFAULT NULL,
			detail longtext NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY user_id (user_id)
		) {$wpdb->get_charset_collate()};";

		dbDelta( $sql );

		update_option( Settings::DB_VERSION_OPTION, self::SCHEMA_VERSION, false );
	}

	/**
	 * Installs the table when the stored schema version is missing or stale.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( self::SCHEMA_VERSION === (string) get_option( Settings::DB_VERSION_OPTION, '' ) ) {
			return;
		}

		self::install();
	}

	/**
	 * Whether auditing is switched on and the table is at the current schema.
	 */
	public static function is_available(): bool {
		return self::is_enabled()
			&& self::SCHEMA_VERSION === (string) get_option( Settings::DB_VERSION_OPTION, '' );
	}

	/**
	 * Whether the audit_log setting is on.
	 */
	public static function is_enabled(): bool {
		return Settings::get_bool( 'audit_log', true );
	}

	/**
	 * Records one adapter `mcp.request` event.
	 *
	 * @param array<mixed> $tags        Adapter event tags.
	 * @param float|null   $duration_ms Request duration in milliseconds.
	 * @return void
	 */
	public static function record_event( array $tags, ?float $duration_ms = null ): void {
		if ( ! self::is_enabled() ) {
			return;
		}

		self::maybe_upgrade();

		$target = '';

		// The adapter names the component differently per method; the audit
		// table has a single column for "what was asked for" either way.
		foreach ( array( 'tool_name', 'prompt_name', 'resource_uri', 'component_name' ) as $key ) {
			if ( isset( $tags[ $key ] ) && is_scalar( $tags[ $key ] ) && '' !== (string) $tags[ $key ] ) {
				$target = (string) $tags[ $key ];
				break;
			}
		}

		self::insert(
			array(
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
				'user_id'     => get_current_user_id(),
				'event'       => self::REQUEST_EVENT,
				'status'      => isset( $tags['status'] ) ? sanitize_key( (string) $tags['status'] ) : '',
				'method'      => isset( $tags['method'] ) ? (string) $tags['method'] : '',
				'target'      => $target,
				'server_id'   => isset( $tags['server_id'] ) ? (string) $tags['server_id'] : '',
				'duration_ms' => $duration_ms,
				'detail'      => self::detail_json( $tags ),
			)
		);
	}

	/**
	 * Returns the most recent audit rows, newest first.
	 *
	 * @param int $limit Maximum number of rows (1–100).
	 * @return array<int,array<string,mixed>>
	 */
	public static function recent( int $limit = 10 ): array {
		global $wpdb;

		$limit = min( 100, max( 1, $limit ) );
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Audit rows must reflect the latest inserts, so they are deliberately not cached; the table name is built from $wpdb->prefix.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix.
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts audit rows created in the last N days.
	 *
	 * @param int $days Number of days to look back (1–3650).
	 */
	public static function count_recent( int $days = 7 ): int {
		global $wpdb;

		$days   = min( 3650, max( 1, $days ) );
		$table  = self::table_name();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live count for the dashboard; table name is built from $wpdb->prefix.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s", $cutoff ) );

		return is_numeric( $count ) ? (int) $count : 0;
	}

	/**
	 * Deletes rows older than the configured retention period.
	 *
	 * @return int Number of deleted rows.
	 */
	public static function prune_expired(): int {
		global $wpdb;

		$days = Settings::get_int( 'retention_days', 90 );

		if ( $days <= 0 ) {
			return 0;
		}

		$table  = self::table_name();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Retention cleanup runs on cron; table name is built from $wpdb->prefix.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );

		return is_numeric( $deleted ) ? (int) $deleted : 0;
	}

	/**
	 * Drops the audit table for the current site.
	 *
	 * @return void
	 */
	public static function drop_table(): void {
		global $wpdb;

		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup; table name is built from $wpdb->prefix.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}

	/**
	 * Full table name for the current site.
	 */
	public static function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Inserts a row, truncating fields to their column sizes.
	 *
	 * @param array<string,mixed> $row Column values.
	 * @return void
	 */
	private static function insert( array $row ): void {
		global $wpdb;

		// mb_substr() so a truncated multibyte value stays valid UTF-8 for the
		// utf8mb4 column; WordPress provides a polyfill on hosts without mbstring.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Append-only audit write with no cacheable read path.
		$wpdb->insert(
			self::table_name(),
			array(
				'created_at'  => (string) $row['created_at'],
				'user_id'     => (int) $row['user_id'],
				'event'       => mb_substr( (string) $row['event'], 0, 40, 'UTF-8' ),
				'status'      => mb_substr( (string) $row['status'], 0, 20, 'UTF-8' ),
				'method'      => mb_substr( sanitize_text_field( (string) $row['method'] ), 0, 64, 'UTF-8' ),
				'target'      => mb_substr( sanitize_text_field( (string) $row['target'] ), 0, 191, 'UTF-8' ),
				'server_id'   => mb_substr( sanitize_key( (string) $row['server_id'] ), 0, 191, 'UTF-8' ),
				'duration_ms' => null === $row['duration_ms'] ? null : (float) $row['duration_ms'],
				'detail'      => (string) $row['detail'],
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%f', '%s' )
		);
	}

	/**
	 * Serialises the non-identifying tags into a JSON detail blob.
	 *
	 * @param array<mixed> $tags Adapter event tags.
	 */
	private static function detail_json( array $tags ): string {
		$allowed = array(
			'transport',
			'error_code',
			'error_type',
			'error_category',
			'failure_reason',
			'request_id',
			'session_id',
		);

		$detail = array();

		foreach ( $allowed as $key ) {
			if ( ! isset( $tags[ $key ] ) ) {
				continue;
			}

			$value = $tags[ $key ];

			if ( is_scalar( $value ) ) {
				$detail[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		$encoded = wp_json_encode( $detail );

		return is_string( $encoded ) ? $encoded : '{}';
	}
}
