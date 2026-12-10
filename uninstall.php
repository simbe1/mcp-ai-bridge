<?php
/**
 * Uninstall routine.
 *
 * Runs when the plugin is deleted from the Plugins screen, never on
 * deactivation: deactivating must leave settings and audit records intact so the
 * site can be brought back without losing configuration.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/*
 * The plugin is not loaded in this context, so the Composer autoloader is
 * pulled in directly. That lets the option names and the cron hook be read
 * from the classes that own them instead of being duplicated here, where a
 * rename would silently leave rows and cron entries behind.
 */
$mcp_ai_bridge_vendor_autoload = __DIR__ . '/vendor/autoload.php';

if ( is_readable( $mcp_ai_bridge_vendor_autoload ) ) {
	require_once $mcp_ai_bridge_vendor_autoload;
}

$mcp_ai_bridge_options = class_exists( '\McpAiBridge\Support\Settings' )
	? \McpAiBridge\Support\Settings::OWNED_OPTIONS
	: array( 'mcp_ai_bridge_settings' );

$mcp_ai_bridge_hooks = class_exists( '\McpAiBridge\Support\Installer' )
	? array( \McpAiBridge\Support\Installer::CRON_HOOK )
	: array();

foreach ( $mcp_ai_bridge_options as $mcp_ai_bridge_option ) {
	delete_option( $mcp_ai_bridge_option );

	// Multisite keeps one row per blog; delete_site_option() covers a network
	// that stored the value network-wide.
	if ( is_multisite() ) {
		delete_site_option( $mcp_ai_bridge_option );
	}
}

if ( class_exists( '\McpAiBridge\Support\AuditLog' ) ) {
	\McpAiBridge\Support\AuditLog::drop_table();
}

foreach ( $mcp_ai_bridge_hooks as $mcp_ai_bridge_hook ) {
	$mcp_ai_bridge_timestamp = wp_next_scheduled( $mcp_ai_bridge_hook );

	// More than one entry can exist if activation ran twice.
	while ( false !== $mcp_ai_bridge_timestamp ) {
		wp_unschedule_event( $mcp_ai_bridge_timestamp, $mcp_ai_bridge_hook );
		$mcp_ai_bridge_timestamp = wp_next_scheduled( $mcp_ai_bridge_hook );
	}
}

if ( is_multisite() ) {
	/*
	 * A network-activated install only gets uninstall.php run once, for the
	 * main site, so every remaining blog has to be swept explicitly.
	 */
	$mcp_ai_bridge_site_ids = get_sites(
		array(
			'fields'                 => 'ids',
			'number'                 => 0,
			'update_site_meta_cache' => false,
		)
	);

	foreach ( $mcp_ai_bridge_site_ids as $mcp_ai_bridge_site_id ) {
		switch_to_blog( $mcp_ai_bridge_site_id );

		foreach ( $mcp_ai_bridge_options as $mcp_ai_bridge_option ) {
			delete_option( $mcp_ai_bridge_option );
		}

		foreach ( $mcp_ai_bridge_hooks as $mcp_ai_bridge_hook ) {
			wp_clear_scheduled_hook( $mcp_ai_bridge_hook );
		}

		if ( class_exists( '\McpAiBridge\Support\AuditLog' ) ) {
			\McpAiBridge\Support\AuditLog::drop_table();
		}

		restore_current_blog();
	}
}//end if
