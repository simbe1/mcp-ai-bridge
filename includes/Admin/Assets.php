<?php
/**
 * Admin asset loading.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Admin;

use McpAiBridge\Mcp\ServerRegistrar;
use McpAiBridge\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues admin scripts and styles.
 *
 * There is deliberately no build step: the admin screens are plain ES2017 and
 * `wp-api-fetch`, so the plugin folder is the distributable artifact.
 */
final class Assets {

	/**
	 * Script handle for the settings screen.
	 */
	public const HANDLE = 'mcp-ai-bridge-settings';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Enqueues assets on the plugin's own screens.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, SettingsPage::SLUG ) ) {
			return;
		}

		$base = plugins_url( 'assets/', dirname( __DIR__, 2 ) . '/mcp-ai-bridge.php' );
		$ver  = \McpAiBridge\VERSION;

		wp_enqueue_style( self::HANDLE, $base . 'css/admin.css', array(), $ver );

		wp_enqueue_script( self::HANDLE, $base . 'js/settings.js', array( 'wp-api-fetch' ), $ver, true );

		wp_add_inline_script(
			self::HANDLE,
			'window.mcpAiBridge = ' . wp_json_encode(
				array(
					'restUrl'   => esc_url_raw( rest_url( Settings::REST_NAMESPACE . '/' ) ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'endpoint'  => ServerRegistrar::endpoint_url(),
					'userLogin' => wp_get_current_user()->user_login,
				)
			) . ';',
			'before'
		);
	}
}
