<?php
/**
 * Activation and deactivation routines.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Handles scheduled events and one-time setup on activation.
 */
final class Installer {

	/**
	 * Cron hook used to prune old conversations and audit entries.
	 */
	public const CRON_HOOK = 'mcp_ai_bridge_prune';

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		AuditLog::install();
		self::schedule_pruning();

		// Seed the option row so the settings screen has a predictable shape.
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', false );
		}

		Settings::flush();

		/**
		 * Fires once when MCP AI Bridge is activated.
		 */
		do_action( 'mcp_ai_bridge_activated' );
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * Deactivation deliberately leaves settings and data in place; only
	 * scheduled work is cleared. Data removal happens in uninstall.php.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		self::unschedule_pruning();

		/**
		 * Fires once when MCP AI Bridge is deactivated.
		 */
		do_action( 'mcp_ai_bridge_deactivated' );
	}

	/**
	 * Registers the recurring prune event if it is not already scheduled.
	 *
	 * @return void
	 */
	public static function schedule_pruning(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Removes the recurring prune event.
	 *
	 * @return void
	 */
	public static function unschedule_pruning(): void {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );

		while ( false !== $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
			$timestamp = wp_next_scheduled( self::CRON_HOOK );
		}
	}
}
