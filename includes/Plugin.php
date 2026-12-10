<?php
/**
 * Plugin bootstrap and service wiring.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge;

use McpAiBridge\Abilities\Registrar;
use McpAiBridge\Admin\Assets;
use McpAiBridge\Admin\SettingsPage;
use McpAiBridge\Mcp\Auth;
use McpAiBridge\Mcp\HealthCheck;
use McpAiBridge\Mcp\ServerRegistrar;
use McpAiBridge\Support\AuditLog;
use McpAiBridge\Support\Installer;
use McpAiBridge\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Central service container.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var ?Plugin
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Returns the shared instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Wires up hooks and starts subsystems.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		add_action( 'admin_init', array( Installer::class, 'schedule_pruning' ) );
		add_action( 'admin_init', array( AuditLog::class, 'maybe_upgrade' ) );

		AuditLog::register();
		Auth::register();
		Registrar::register();
		ServerRegistrar::register();
		HealthCheck::register();
		SettingsPage::register();
		Assets::register();

		/**
		 * Fires when MCP AI Bridge has finished wiring itself.
		 *
		 * Third-party code can use this to register additional abilities on the
		 * plugin's MCP server, or to add outbound tool sources.
		 */
		do_action( 'mcp_ai_bridge_booted', $this );
	}

	/**
	 * Writes a plugin log entry.
	 *
	 * Convenience passthrough so callers outside the Support namespace do not
	 * need to import the logger.
	 *
	 * @param string              $level   Log level.
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context data.
	 * @return void
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		switch ( $level ) {
			case 'error':
				Logger::error( $message, $context );
				break;
			case 'warning':
				Logger::warning( $message, $context );
				break;
			default:
				Logger::info( $message, $context );
				break;
		}
	}
}
