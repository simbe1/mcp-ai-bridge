<?php
/**
 * Plugin Name:       MCP AI Bridge
 * Plugin URI:        https://profiles.wordpress.org/simbe1/
 * Description:       Manage your WordPress site from the AI chat you already use. Exposes WordPress Abilities as Model Context Protocol tools through a secure, capability-checked endpoint.
 * Version:           1.2.6
 * Requires at least: 7.1
 * Requires PHP:      8.1
 * Author:            simbe1
 * Author URI:        https://profiles.wordpress.org/simbe1/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mcp-ai-bridge
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.2.6';

/**
 * Minimum supported WordPress version.
 *
 * The Abilities API is the foundation of this plugin, and the `public` meta
 * argument used for client exposure only exists from WordPress 7.1 onwards.
 */
const MIN_WP_VERSION = '7.1';

/**
 * Newest WordPress version this release is tested against.
 *
 * WordPress 7.2 makes the `category` argument to `wp_register_ability()`
 * optional. Every ability registered here still sets one, so the same code
 * runs unchanged on both 7.1 and 7.2.
 */
const TESTED_WP_VERSION = '7.2';

/**
 * Minimum supported PHP version.
 *
 * Driven by the bundled MCP client SDK, which requires PHP 8.1+.
 */
const MIN_PHP_VERSION = '8.1';

/**
 * Registers the plugin's autoloaders.
 *
 * Kept separate from {@see bootstrap()} because the activation and deactivation
 * hooks also need our classes. WordPress includes a plugin file *after*
 * `plugins_loaded` has already fired during an activation request, so a hook
 * registered on `plugins_loaded` never runs for that request, and the autoloader
 * would not exist when the activation callback executes.
 *
 * Composer's autoloader also provides `WP\MCP\`, the bundled MCP adapter, so it
 * must be loaded before {@see requirements_met()} can detect the adapter.
 */
function load_autoloaders(): void {
	$vendor_autoload = __DIR__ . '/vendor/autoload.php';

	if ( is_readable( $vendor_autoload ) ) {
		require_once $vendor_autoload;
	}

	Autoloader::register( __NAMESPACE__ . '\\', __DIR__ . '/includes' );
}

/**
 * Loads the autoloaders and boots the plugin.
 */
function bootstrap(): void {
	load_autoloaders();

	if ( ! requirements_met() ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\render_requirements_notice' );
		add_action( 'admin_init', __NAMESPACE__ . '\deactivate_self' );

		return;
	}

	Plugin::instance()->boot();
}

/**
 * Checks that the environment satisfies the plugin's hard requirements.
 *
 * @return bool True when the plugin can run.
 */
function requirements_met(): bool {
	if ( version_compare( PHP_VERSION, MIN_PHP_VERSION, '<' ) ) {
		return false;
	}

	/*
	 * The class checks below already fail on anything older than 7.1, but an
	 * explicit version comparison produces a notice that names the actual
	 * problem ("WordPress 6.8") instead of "the Abilities API is missing".
	 * The version string is empty on some test harnesses, so the comparison is
	 * skipped rather than failing open falsely.
	 */
	$wp_version = current_wordpress_version();

	if ( '' !== $wp_version && version_compare( $wp_version, MIN_WP_VERSION, '<' ) ) {
		return false;
	}

	/*
	 * The Abilities API and the bundled MCP adapter are both hard dependencies.
	 * class_exists() is sufficient here: WordPress 7.1 always provides the
	 * Abilities API, and the adapter is bundled as a Composer dependency.
	 *
	 * Note the `Core\` segment: the adapter's entry class is
	 * `WP\MCP\Core\McpAdapter`, not `WP\MCP\McpAdapter`.
	 */
	return class_exists( '\WP_Ability' ) && class_exists( '\WP\MCP\Core\McpAdapter' );
}

/**
 * Returns the current WordPress version, or '' when it is unknown.
 */
function current_wordpress_version(): string {
	$version = get_bloginfo( 'version' );

	return is_string( $version ) ? trim( $version ) : '';
}

/**
 * Renders the admin notice shown when requirements are not met.
 *
 * @return void
 */
function render_requirements_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$messages = array();

	if ( version_compare( PHP_VERSION, MIN_PHP_VERSION, '<' ) ) {
		$messages[] = sprintf(
			/* translators: 1: required PHP version, 2: current PHP version. */
			__( 'MCP AI Bridge requires PHP %1$s or newer. This site runs PHP %2$s.', 'mcp-ai-bridge' ),
			MIN_PHP_VERSION,
			PHP_VERSION
		);
	}

	$wp_version = current_wordpress_version();

	if ( '' !== $wp_version && version_compare( $wp_version, MIN_WP_VERSION, '<' ) ) {
		$messages[] = sprintf(
			/* translators: 1: required WordPress version, 2: current WordPress version. */
			__( 'MCP AI Bridge requires WordPress %1$s or newer. This site runs WordPress %2$s.', 'mcp-ai-bridge' ),
			MIN_WP_VERSION,
			$wp_version
		);
	} elseif ( ! class_exists( '\WP_Ability' ) ) {
		$messages[] = sprintf(
			/* translators: %s: minimum WordPress version. */
			__( 'MCP AI Bridge requires WordPress %s or newer, because it builds on the Abilities API.', 'mcp-ai-bridge' ),
			MIN_WP_VERSION
		);
	}

	if ( ! class_exists( '\WP\MCP\Core\McpAdapter' ) ) {
		$messages[] = __( 'The bundled Model Context Protocol adapter could not be loaded. Reinstall the plugin to restore its dependencies.', 'mcp-ai-bridge' );
	}

	$items = array_map( fn( string $message ): string => '<li>' . esc_html( $message ) . '</li>', $messages );

	printf(
		'<div class="notice notice-error"><p><strong>%s</strong></p><ul style="list-style:disc;margin-left:20px">%s</ul></div>',
		esc_html__( 'MCP AI Bridge is not running.', 'mcp-ai-bridge' ),
		implode( '', $items ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each message is escaped in the map above.
	);
}

/**
 * Deactivates the plugin when requirements are not met.
 *
 * @return void
 */
function deactivate_self(): void {
	if ( function_exists( 'deactivate_plugins' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
	}
}

add_action( 'plugins_loaded', __NAMESPACE__ . '\bootstrap' );

register_activation_hook(
	__FILE__,
	static function (): void {
		// An activation request runs after `plugins_loaded`, so bootstrap() has
		// not run and our autoloader is not registered yet.
		load_autoloaders();

		if ( ! requirements_met() ) {
			// The admin notice added in bootstrap() explains the situation.
			return;
		}

		Support\Installer::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		load_autoloaders();

		Support\Installer::deactivate();
	}
);
