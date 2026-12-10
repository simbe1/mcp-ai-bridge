<?php
/**
 * Plugin settings accessor.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Typed access to the single plugin option row.
 *
 * Provider API keys are stored encrypted, so this class is the only place that
 * knows the on-disk shape of the settings array.
 */
final class Settings {

	/**
	 * Option name holding the settings array.
	 */
	public const OPTION = 'mcp_ai_bridge_settings';

	/**
	 * REST namespace for this plugin.
	 */
	public const REST_NAMESPACE = 'mcp-ai-bridge/v1';

	/**
	 * Option name holding the installed database schema version.
	 *
	 * Used by the audit log installer to decide whether `dbDelta()` has to run
	 * on this request.
	 */
	public const DB_VERSION_OPTION = 'mcp_ai_bridge_db_version';

	/**
	 * Every option row this plugin owns, for uninstall.php to clean up.
	 *
	 * Kept here rather than in uninstall.php so a new table cannot be added
	 * without also declaring how to remove it.
	 *
	 * @var string[]
	 */
	public const OWNED_OPTIONS = array(
		self::OPTION,
		self::DB_VERSION_OPTION,
	);

	/**
	 * Requested REST route for the MCP endpoint.
	 */
	public const MCP_ROUTE = 'mcp';

	/**
	 * Per-request cache of the loaded settings.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			// Inbound MCP server.
			'server_name'          => get_bloginfo( 'name' ) . ' MCP Server',
			'server_description'   => __( 'Manage this WordPress site through the Model Context Protocol.', 'mcp-ai-bridge' ),
			'enable_discovery'     => true,
			'transport_capability' => 'edit_posts',

			// Outbound provider.
			'provider'             => 'openai-compatible',
			'provider_base_url'    => '',
			'provider_api_key'     => '',
			'provider_model'       => '',
			'provider_temperature' => null,
			'provider_max_tokens'  => null,

			// Outbound loop guardrails.
			'max_tool_iterations'  => 10,
			'max_tool_calls'       => 25,

			// Conversations and auditing.
			'retain_conversations' => true,
			'retention_days'       => 90,
			'audit_log'            => true,

			// Remote MCP servers (populated in M4).
			'remote_servers'       => array(),
		);
	}

	/**
	 * Capabilities a site may require for MCP transport access.
	 *
	 * This is an allowlist rather than a free-text field: the value is fed to
	 * `current_user_can()` on every request, so an unvalidated stored string
	 * could deny every client access to the site.
	 *
	 * @return string[]
	 */
	public static function allowed_capabilities(): array {
		return array(
			'edit_posts',
			'edit_others_posts',
			'publish_posts',
			'manage_options',
		);
	}

	/**
	 * Allowlist of valid `provider` values.
	 *
	 * No provider endpoints are hardcoded: the base URL is supplied by the
	 * site owner, and outbound requests are not implemented yet.
	 *
	 * @return string[]
	 */
	public static function providers(): array {
		return array(
			'openai-compatible',
			'anthropic',
			'gemini',
		);
	}

	/**
	 * Returns all settings, merged over the defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored = get_option( self::OPTION, array() );
			$stored = is_array( $stored ) ? $stored : array();

			self::$cache = array_replace_recursive( self::defaults(), $stored );
		}

		return self::$cache;
	}

	/**
	 * Returns a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default_value Value returned when the key is absent.
	 * @return mixed
	 */
	public static function get( string $key, mixed $default_value = null ): mixed {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $default_value;
	}

	/**
	 * Returns a setting as a string.
	 *
	 * @param string $key           Setting key.
	 * @param string $default_value Fallback when absent or empty.
	 */
	public static function get_string( string $key, string $default_value = '' ): string {
		$value = self::get( $key, $default_value );

		return is_scalar( $value ) ? trim( (string) $value ) : $default_value;
	}

	/**
	 * Returns a setting as an int.
	 *
	 * @param string $key           Setting key.
	 * @param int    $default_value Fallback when absent or non-numeric.
	 */
	public static function get_int( string $key, int $default_value = 0 ): int {
		$value = self::get( $key, $default_value );

		return is_numeric( $value ) ? (int) $value : $default_value;
	}

	/**
	 * Returns a setting as a bool.
	 *
	 * @param string $key           Setting key.
	 * @param bool   $default_value Fallback when absent.
	 */
	public static function get_bool( string $key, bool $default_value = false ): bool {
		$value = self::get( $key, $default_value );

		return is_bool( $value ) ? $value : (bool) $value;
	}

	/**
	 * Returns the decrypted provider API key.
	 */
	public static function provider_api_key(): string {
		$encrypted = self::get_string( 'provider_api_key' );

		if ( '' === $encrypted ) {
			return '';
		}

		$plain = Crypto::decrypt( $encrypted );

		return is_string( $plain ) ? $plain : '';
	}

	/**
	 * Persists settings, encrypting the provider API key.
	 *
	 * @param array<string,mixed> $input Raw, untrusted values.
	 * @return void
	 */
	public static function update( array $input ): void {
		$current = self::all();
		$next    = $current;

		/*
		 * `provider_base_url` is deliberately absent from the map above: it has
		 * to be handled as a URL, not as a string. Running it through the string
		 * pass would store the raw value first, and the scheme check below only
		 * ever overwrites — so a `file://` or relative URL would be persisted
		 * and the rejection would never fire.
		 */
		$allowed = array(
			'server_name'          => 'string',
			'server_description'   => 'string',
			'enable_discovery'     => 'bool',
			'transport_capability' => 'string',
			'provider'             => 'string',
			'provider_model'       => 'string',
			'max_tool_iterations'  => 'int',
			'max_tool_calls'       => 'int',
			'retain_conversations' => 'bool',
			'retention_days'       => 'int',
			'audit_log'            => 'bool',
		);

		/*
		 * Bounds per integer setting, applied after the value is cast. The
		 * admin form already constrains these with min/max attributes, but the
		 * form is not the trust boundary: the same array is reachable by any
		 * code calling update(), and a runaway retention period would delete
		 * real content.
		 */
		$int_bounds = array(
			'max_tool_iterations' => array( 1, 50 ),
			'max_tool_calls'      => array( 1, 200 ),
			'retention_days'      => array( 1, 3650 ),
		);

		foreach ( $allowed as $key => $type ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			if ( 'string' === $type ) {
				$next[ $key ] = sanitize_text_field( (string) $input[ $key ] );
				continue;
			}

			if ( 'bool' === $type ) {
				$next[ $key ] = (bool) $input[ $key ];
				continue;
			}

			list( $min, $max ) = $int_bounds[ $key ] ?? array( 1, PHP_INT_MAX );

			$next[ $key ] = min( $max, max( $min, (int) $input[ $key ] ) );
		}

		/*
		 * The transport capability gates the MCP endpoint, so it is restricted
		 * to capabilities this plugin actually offers. Without this, a stored
		 * value like `exist` or a mistyped name would lock every MCP client out
		 * of the site with no way back through the UI.
		 */
		if ( array_key_exists( 'transport_capability', $input ) ) {
			$capability = (string) $input['transport_capability'];

			$next['transport_capability'] = in_array( $capability, self::allowed_capabilities(), true )
				? $capability
				: (string) $current['transport_capability'];
		}

		/*
		 * The provider identifier selects a request builder, so it is likewise
		 * restricted to known values.
		 */
		if ( array_key_exists( 'provider', $input ) ) {
			$provider = (string) $input['provider'];

			$next['provider'] = in_array( $provider, self::providers(), true )
				? $provider
				: (string) $current['provider'];
		}

		/*
		 * The base URL is persisted verbatim once it parses as an absolute
		 * http(s) URL; anything else leaves the stored value untouched. Note
		 * that loopback addresses are intentionally allowed, because pointing
		 * this at a local Ollama or vLLM server is a supported configuration —
		 * the URL is only ever called by the server, never by the browser.
		 */
		$base_url = esc_url_raw( (string) ( $input['provider_base_url'] ?? $next['provider_base_url'] ) );
		$scheme   = wp_parse_url( $base_url, PHP_URL_SCHEME );

		if ( in_array( $scheme, array( 'http', 'https' ), true ) ) {
			$next['provider_base_url'] = untrailingslashit( $base_url );
		}

		// Temperature and max tokens are nullable floats/ints; handle separately.
		if ( array_key_exists( 'provider_temperature', $input ) ) {
			$next['provider_temperature'] = is_numeric( $input['provider_temperature'] )
				? min( 2.0, max( 0.0, (float) $input['provider_temperature'] ) )
				: null;
		}

		if ( array_key_exists( 'provider_max_tokens', $input ) ) {
			$next['provider_max_tokens'] = is_numeric( $input['provider_max_tokens'] )
				? max( 1, (int) $input['provider_max_tokens'] )
				: null;
		}

		/*
		 * An empty API key field in the UI means "leave the existing key
		 * alone", so the key is only ever replaced by a non-empty value or
		 * removed by the explicit clear flag the Settings screen submits.
		 */
		if ( ! empty( $input['clear_api_key'] ) ) {
			$next['provider_api_key'] = '';
		} elseif ( array_key_exists( 'provider_api_key', $input ) ) {
			$candidate = trim( (string) $input['provider_api_key'] );

			if ( '' !== $candidate ) {
				$next['provider_api_key'] = Crypto::encrypt( $candidate );
			}
		}

		update_option( self::OPTION, $next, false );
		self::$cache = null;
	}

	/**
	 * Clears the cached settings so the next read hits the database.
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$cache = null;
	}
}
