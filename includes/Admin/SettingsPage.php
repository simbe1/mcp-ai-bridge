<?php
/**
 * Admin settings screen.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Admin;

use McpAiBridge\Abilities\Registrar;
use McpAiBridge\Mcp\HealthCheck;
use McpAiBridge\Mcp\ServerRegistrar;
use McpAiBridge\Support\AuditLog;
use McpAiBridge\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders Settings → MCP AI Bridge.
 */
final class SettingsPage {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'mcp-ai-bridge';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_init', array( self::class, 'handle_post' ) );
	}

	/**
	 * Adds the top-level menu.
	 *
	 * @return void
	 */
	public static function add_menu(): void {
		add_menu_page(
			__( 'MCP AI Bridge', 'mcp-ai-bridge' ),
			__( 'MCP AI Bridge', 'mcp-ai-bridge' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' ),
			'dashicons-superhero-alt',
			76
		);
	}

	/**
	 * Handles form submission.
	 *
	 * @return void
	 */
	public static function handle_post(): void {
		if ( ! isset( $_POST['mcp_ai_bridge_settings_nonce'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'mcp-ai-bridge' ) );
		}

		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['mcp_ai_bridge_settings_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'mcp_ai_bridge_save_settings' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'mcp-ai-bridge' ) );
		}

		/*
		 * The API key is collected here and handed to Settings::update(), which
		 * encrypts it. Settings::update() also treats an empty value as "keep
		 * the stored key", so submitting the form without retyping it does not
		 * clear the credential.
		 */
		$input = array(
			'server_name'          => isset( $_POST['server_name'] ) ? sanitize_text_field( wp_unslash( $_POST['server_name'] ) ) : '',
			'server_description'   => isset( $_POST['server_description'] ) ? sanitize_text_field( wp_unslash( $_POST['server_description'] ) ) : '',
			'enable_discovery'     => ! empty( $_POST['enable_discovery'] ),
			'transport_capability' => isset( $_POST['transport_capability'] ) ? sanitize_text_field( wp_unslash( $_POST['transport_capability'] ) ) : 'edit_posts',
			'provider'             => isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '',
			'provider_base_url'    => isset( $_POST['provider_base_url'] ) ? esc_url_raw( wp_unslash( $_POST['provider_base_url'] ) ) : '',
			'provider_model'       => isset( $_POST['provider_model'] ) ? sanitize_text_field( wp_unslash( $_POST['provider_model'] ) ) : '',
			// An API key is opaque and must survive verbatim, so only whitespace is
			// stripped. It is never rendered back into the page, and Settings::update()
			// encrypts it before storage.
			'provider_api_key'     => isset( $_POST['provider_api_key'] ) ? trim( (string) wp_unslash( $_POST['provider_api_key'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Opaque credential, trimmed only.
			'clear_api_key'        => ! empty( $_POST['clear_api_key'] ),
			'max_tool_iterations'  => isset( $_POST['max_tool_iterations'] ) ? (int) $_POST['max_tool_iterations'] : 10,
			'max_tool_calls'       => isset( $_POST['max_tool_calls'] ) ? (int) $_POST['max_tool_calls'] : 25,
			'retain_conversations' => ! empty( $_POST['retain_conversations'] ),
			'retention_days'       => isset( $_POST['retention_days'] ) ? (int) $_POST['retention_days'] : 90,
			'audit_log'            => ! empty( $_POST['audit_log'] ),
		);

		Settings::update( $input );

		add_settings_error( 'mcp-ai-bridge', 'saved', __( 'Settings saved.', 'mcp-ai-bridge' ), 'success' );

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Renders the settings screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		AuditLog::maybe_upgrade();

		$endpoint         = ServerRegistrar::endpoint_url();
		$checks           = HealthCheck::checks();
		$public_abilities = Registrar::public_ability_names();
		$audit_available  = AuditLog::is_available();
		$recent_audit     = $audit_available ? AuditLog::recent( 6 ) : array();
		$requests_recent  = $audit_available ? AuditLog::count_recent( 7 ) : 0;

		include __DIR__ . '/views/settings.php';
	}
}
