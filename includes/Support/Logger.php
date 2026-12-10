<?php
/**
 * Plugin logging.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper over the WordPress logger.
 *
 * All messages are tagged with a constant prefix so that a misbehaving site can
 * be diagnosed with nothing more than a grep over the PHP error log.
 */
final class Logger {

	/**
	 * Prefix applied to every message.
	 */
	private const PREFIX = '[MCP AI Bridge] ';

	/**
	 * Records an error.
	 *
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Extra data. Must never contain secrets.
	 * @return void
	 */
	public static function error( string $message, array $context = array() ): void {
		self::write( 'error', $message, $context );
	}

	/**
	 * Records a warning.
	 *
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Extra data.
	 * @return void
	 */
	public static function warning( string $message, array $context = array() ): void {
		self::write( 'warning', $message, $context );
	}

	/**
	 * Records an informational message.
	 *
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Extra data.
	 * @return void
	 */
	public static function info( string $message, array $context = array() ): void {
		self::write( 'info', $message, $context );
	}

	/**
	 * Writes a message to the WordPress logger.
	 *
	 * @param string              $level   One of error, warning, info, debug.
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Extra data.
	 * @return void
	 */
	private static function write( string $level, string $message, array $context ): void {
		if ( ! function_exists( 'do_action' ) ) {
			return;
		}

		if ( ! empty( $context ) ) {
			$message .= ' ' . wp_json_encode( $context );
		}

		do_action( 'mcp_ai_bridge_log', $level, $message, $context );

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( self::PREFIX . ucfirst( $level ) . ': ' . $message );
		}
	}
}
