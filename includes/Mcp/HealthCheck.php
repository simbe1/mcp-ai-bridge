<?php
/**
 * Environment diagnostics for the MCP endpoint.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Mcp;

use McpAiBridge\Abilities\Registrar;
use McpAiBridge\Admin\SettingsPage;
use McpAiBridge\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reports whether this site can actually serve MCP requests.
 *
 * The failure modes that break MCP connections are almost never obvious: plain
 * permalinks produce a 404 that looks like a routing bug, a missing SSL
 * certificate makes application passwords silently unavailable, and an ability
 * that failed to register simply never appears in `tools/list`. Surfacing all
 * three in one place is most of what "easy to connect" actually means.
 */
final class HealthCheck {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render_blocking_notices' ) );
		add_filter( 'mcp_ai_bridge_status', array( self::class, 'checks' ) );
	}

	/**
	 * Runs every diagnostic check.
	 *
	 * @return array<string,array{label:string,status:string,detail:string}>
	 *         Check slug => human-readable result.
	 */
	public static function checks(): array {
		return array(
			'wordpress'     => self::check_wordpress(),
			'php'           => self::check_php(),
			'permalinks'    => self::check_permalinks(),
			'ssl'           => self::check_ssl(),
			'app-passwords' => self::check_application_passwords(),
			'abilities'     => self::check_abilities(),
			'adapter'       => self::check_adapter(),
			'crypto'        => self::check_crypto(),
			'provider-key'  => self::check_provider_key(),
		);
	}

	/**
	 * Confirms the Abilities API is present.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_wordpress(): array {
		$version = (string) get_bloginfo( 'version' );

		if ( '' !== $version && version_compare( $version, \McpAiBridge\MIN_WP_VERSION, '<' ) ) {
			return self::result(
				__( 'WordPress version', 'mcp-ai-bridge' ),
				'error',
				sprintf(
					/* translators: 1: current WordPress version, 2: required WordPress version. */
					__( 'WordPress %1$s is too old. WordPress %2$s or newer is required for the Abilities API.', 'mcp-ai-bridge' ),
					$version,
					\McpAiBridge\MIN_WP_VERSION
				)
			);
		}

		if ( ! class_exists( '\WP_Ability' ) ) {
			return self::result(
				__( 'WordPress version', 'mcp-ai-bridge' ),
				'error',
				sprintf(
					/* translators: %s: WordPress version. */
					__( 'WordPress %s does not provide the Abilities API. WordPress 7.1 or newer is required.', 'mcp-ai-bridge' ),
					$version
				)
			);
		}

		// A newer release than the one this build was tested on is not broken,
		// but it is worth surfacing in the status table rather than silently
		// claiming full support.
		if ( '' !== $version && version_compare( $version, \McpAiBridge\TESTED_WP_VERSION, '>' ) ) {
			return self::result(
				__( 'WordPress version', 'mcp-ai-bridge' ),
				'warning',
				sprintf(
					/* translators: 1: current WordPress version, 2: newest tested WordPress version. */
					__( 'WordPress %1$s is newer than the newest version this release was tested with (%2$s). The Abilities API is present, but some behaviour may have changed.', 'mcp-ai-bridge' ),
					$version,
					\McpAiBridge\TESTED_WP_VERSION
				)
			);
		}

		return self::result(
			__( 'WordPress version', 'mcp-ai-bridge' ),
			'ok',
			sprintf(
				/* translators: 1: WordPress version, 2: newest tested WordPress version. */
				__( 'WordPress %1$s with the Abilities API available (tested up to %2$s).', 'mcp-ai-bridge' ),
				$version,
				\McpAiBridge\TESTED_WP_VERSION
			)
		);
	}

	/**
	 * Confirms the PHP version.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_php(): array {
		$version = PHP_VERSION;

		if ( version_compare( $version, '8.1', '<' ) ) {
			return self::result(
				__( 'PHP version', 'mcp-ai-bridge' ),
				'error',
				sprintf(
					/* translators: %s: PHP version. */
					__( 'PHP %s is too old. PHP 8.1 or newer is required.', 'mcp-ai-bridge' ),
					$version
				)
			);
		}

		return self::result(
			__( 'PHP version', 'mcp-ai-bridge' ),
			'ok',
			sprintf(
				/* translators: %s: PHP version. */
				__( 'PHP %s', 'mcp-ai-bridge' ),
				$version
			)
		);
	}

	/**
	 * Confirms pretty permalinks so the `/wp-json/` URL resolves.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_permalinks(): array {
		if ( get_option( 'permalink_structure' ) ) {
			return self::result(
				__( 'Permalink structure', 'mcp-ai-bridge' ),
				'ok',
				__( 'Pretty permalinks are enabled, so the /wp-json/ endpoint URL works.', 'mcp-ai-bridge' )
			);
		}

		return self::result(
			__( 'Permalink structure', 'mcp-ai-bridge' ),
			'warning',
			__( 'Plain permalinks are enabled. The ?rest_route= form of the endpoint URL will be shown instead; enabling pretty permalinks under Settings → Permalinks is recommended.', 'mcp-ai-bridge' )
		);
	}

	/**
	 * Confirms application passwords can be used on this site.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_ssl(): array {
		if ( is_ssl() ) {
			return self::result(
				__( 'HTTPS', 'mcp-ai-bridge' ),
				'ok',
				__( 'This site is served over HTTPS, so Application Passwords are available.', 'mcp-ai-bridge' )
			);
		}

		// Mirrors the condition inside wp_is_application_passwords_available().
		if ( 'local' === wp_get_environment_type() ) {
			return self::result(
				__( 'HTTPS', 'mcp-ai-bridge' ),
				'ok',
				__( 'No HTTPS, but WordPress reports a local environment, so Application Passwords remain available.', 'mcp-ai-bridge' )
			);
		}

		return self::result(
			__( 'HTTPS', 'mcp-ai-bridge' ),
			'error',
			__( 'Application Passwords are disabled by WordPress on sites that are not served over HTTPS and are not a local environment, so AI clients cannot authenticate. Serve this site over HTTPS, or mark it as a local environment for development.', 'mcp-ai-bridge' )
		);
	}

	/**
	 * Confirms at least one Application Password exists for a capable user.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_application_passwords(): array {
		if ( ! class_exists( '\WP_Application_Passwords' ) || ! \WP_Application_Passwords::is_in_use() ) {
			return self::result(
				__( 'Application Passwords', 'mcp-ai-bridge' ),
				'warning',
				__( 'No Application Password has been created on this site yet. Create one under Users → Profile → Application Passwords.', 'mcp-ai-bridge' )
			);
		}

		$user_id = get_current_user_id();

		if ( $user_id && array() !== Auth::get_application_passwords( $user_id ) ) {
			return self::result(
				__( 'Application Passwords', 'mcp-ai-bridge' ),
				'ok',
				sprintf(
					/* translators: %d: number of application passwords. */
					_n( 'Your account has %d Application Password.', 'Your account has %d Application Passwords.', count( Auth::get_application_passwords( $user_id ) ), 'mcp-ai-bridge' ),
					count( Auth::get_application_passwords( $user_id ) )
				)
			);
		}

		return self::result(
			__( 'Application Passwords', 'mcp-ai-bridge' ),
			'ok',
			__( 'Application Passwords are in use on this site.', 'mcp-ai-bridge' )
		);
	}

	/**
	 * Confirms abilities registered, and how many are exposed.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_abilities(): array {
		$names = Registrar::public_ability_names();

		if ( array() === $names ) {
			return self::result(
				__( 'Exposed abilities', 'mcp-ai-bridge' ),
				'warning',
				__( 'No public abilities are registered. Registering abilities happens on the wp_abilities_api_init action; this usually means the plugin was only partially loaded.', 'mcp-ai-bridge' )
			);
		}

		return self::result(
			__( 'Exposed abilities', 'mcp-ai-bridge' ),
			'ok',
			sprintf(
				/* translators: %d: number of abilities. */
				_n( '%d ability is exposed to AI clients.', '%d abilities are exposed to AI clients.', count( $names ), 'mcp-ai-bridge' ),
				count( $names )
			)
		);
	}

	/**
	 * Confirms the bundled MCP adapter loaded.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_adapter(): array {
		if ( class_exists( '\WP\MCP\Core\McpAdapter' ) ) {
			return self::result(
				__( 'MCP adapter', 'mcp-ai-bridge' ),
				'ok',
				__( 'The bundled Model Context Protocol adapter is loaded.', 'mcp-ai-bridge' )
			);
		}

		return self::result(
			__( 'MCP adapter', 'mcp-ai-bridge' ),
			'error',
			__( 'The bundled Model Context Protocol adapter is missing. Reinstall the plugin to restore its dependencies.', 'mcp-ai-bridge' )
		);
	}

	/**
	 * Confirms secrets can actually be encrypted.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_crypto(): array {
		$probe = 'mcp-ai-bridge-health-check';

		if ( '' === \McpAiBridge\Support\Crypto::encrypt( $probe ) ) {
			return self::result(
				__( 'Secret storage', 'mcp-ai-bridge' ),
				'error',
				__( 'Secrets cannot be encrypted, because libsodium is unavailable. Define MCP_AI_BRIDGE_KEY, or install the sodium PHP extension, before saving an AI provider API key.', 'mcp-ai-bridge' )
			);
		}

		$round_trip = \McpAiBridge\Support\Crypto::decrypt( \McpAiBridge\Support\Crypto::encrypt( $probe ) );

		if ( $probe !== $round_trip ) {
			return self::result(
				__( 'Secret storage', 'mcp-ai-bridge' ),
				'error',
				__( 'Secret encryption round-trip failed. Define a stable MCP_AI_BRIDGE_KEY constant.', 'mcp-ai-bridge' )
			);
		}

		return self::result(
			__( 'Secret storage', 'mcp-ai-bridge' ),
			'ok',
			__( 'AI provider API keys are encrypted at rest.', 'mcp-ai-bridge' )
		);
	}

	/**
	 * Confirms an outbound provider key is configured.
	 *
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function check_provider_key(): array {
		if ( '' === Settings::provider_api_key() ) {
			return self::result(
				__( 'Outbound AI provider', 'mcp-ai-bridge' ),
				'warning',
				__( 'No AI provider API key is saved. AI clients can still connect to this site as an MCP server without one.', 'mcp-ai-bridge' )
			);
		}

		return self::result(
			__( 'Outbound AI provider', 'mcp-ai-bridge' ),
			'ok',
			sprintf(
				/* translators: 1: provider identifier, 2: model identifier. */
				__( 'Configured for %1$s using model %2$s.', 'mcp-ai-bridge' ),
				Settings::get_string( 'provider' ),
				Settings::get_string( 'provider_model', __( '(not set)', 'mcp-ai-bridge' ) )
			)
		);
	}

	/**
	 * Builds a normalised check result.
	 *
	 * @param string $label  Human-readable check name.
	 * @param string $status One of ok, warning, error.
	 * @param string $detail Explanation.
	 * @return array{label:string,status:string,detail:string}
	 */
	private static function result( string $label, string $status, string $detail ): array {
		return array(
			'label'  => $label,
			'status' => $status,
			'detail' => $detail,
		);
	}

	/**
	 * Renders an admin notice for any check reporting an error.
	 *
	 * @return void
	 */
	public static function render_blocking_notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		/*
		 * Only nag on the plugin's own screen. Screen IDs are built from the
		 * menu slug, not from the REST namespace, so the slug is what has to be
		 * matched here; comparing against the REST namespace would never match
		 * and would silently suppress every notice.
		 */
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && ! str_contains( (string) $screen->id, SettingsPage::SLUG ) ) {
			return;
		}

		$errors = array();

		foreach ( self::checks() as $check ) {
			if ( 'error' === $check['status'] ) {
				$errors[] = sprintf( '<strong>%s:</strong> %s', esc_html( $check['label'] ), esc_html( $check['detail'] ) );
			}
		}

		if ( array() === $errors ) {
			return;
		}

		$items = array_map( fn( string $line ): string => '<li>' . $line . '</li>', $errors );

		printf(
			'<div class="notice notice-error"><p><strong>%s</strong></p><ul style="list-style:disc;margin-left:20px">%s</ul></div>',
			esc_html__( 'MCP AI Bridge cannot serve AI clients yet.', 'mcp-ai-bridge' ),
			implode( '', $items ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each line is escaped in the loop above.
		);
	}
}
