<?php
/**
 * Application Password authentication for the MCP endpoint.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Mcp;

use McpAiBridge\Support\Settings;
use WP_Error;
use WP_User;
defined( 'ABSPATH' ) || exit;

/**
 * Makes WordPress Application Passwords work with MCP clients.
 *
 * ## Why this class exists
 *
 * WordPress only reads credentials from `PHP_AUTH_USER` / `PHP_AUTH_PW`, which
 * the server populates for HTTP Basic authentication. Three things routinely
 * break that in practice:
 *
 * 1. MCP clients overwhelmingly send `Authorization: Bearer …` rather than
 *    `Authorization: Basic …`, and core ignores the Bearer form.
 * 2. nginx and several FastCGI/PHP-FPM configurations strip the
 *    `PHP_AUTH_*` server variables even when a valid Basic header is present.
 * 3. Application passwords are refused outright unless the site is served over
 *    SSL or is detected as a local environment.
 *
 * This class re-parses the `Authorization` header for our own REST namespace
 * only, then delegates the actual credential check to core's
 * `wp_authenticate_application_password()`. No new credential type is
 * introduced and no verification logic is reimplemented, so this widens the
 * transport surface without widening the auth surface.
 */
final class Auth {

	/**
	 * Priority for the determine_current_user callback.
	 *
	 * Core registers `wp_validate_application_password` at 20 and
	 * `wp_validate_logged_in_cookie` at 20, so 30 runs after both and only
	 * handles requests core could not authenticate.
	 */
	private const DETERMINE_PRIORITY = 30;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'determine_current_user', array( self::class, 'determine_current_user' ), self::DETERMINE_PRIORITY );
		add_filter( 'application_password_is_api_request', array( self::class, 'allow_api_request' ), 99 );
	}

	/**
	 * Authenticates Bearer-style credentials that core does not parse.
	 *
	 * @param int|false $input_user User ID determined so far, or false.
	 * @return int|false The authenticated user ID, or the incoming value.
	 */
	public static function determine_current_user( $input_user ) {
		if ( ! empty( $input_user ) ) {
			return $input_user;
		}

		/*
		 * Core already had what it needed. phpcs:ignore
		 * WordPressVIPMinimum.Variables.ServerVariables.BasicAuthentication --
		 * Reading these is the documented way to detect that core already
		 * performed Basic auth, and no credential is touched here.
		 */
		// phpcs:ignore WordPressVIPMinimum.Variables.ServerVariables.BasicAuthentication -- Detection only, no credential handling.
		if ( isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
			return $input_user;
		}

		if ( ! self::is_plugin_rest_request() ) {
			return $input_user;
		}

		$credentials = self::extract_credentials();

		if ( null === $credentials ) {
			return $input_user;
		}

		[ $username, $password ] = $credentials;

		$user = wp_authenticate_application_password( null, $username, $password );

		if ( ! $user instanceof WP_User ) {
			/**
			 * Fires when Bearer-style application password auth is attempted.
			 *
			 * @param string $code    Error code from core, or 'unknown_username'.
			 * @param string $username Username that was supplied.
			 */
			do_action(
				'mcp_ai_bridge_auth_failed',
				$user instanceof WP_Error ? $user->get_error_code() : 'unknown_username',
				$username
			);

			// Mirror core: pass the original value through untouched.
			return $input_user;
		}

		/*
		 * Populate the variables core expects so that any code running later in
		 * the request (and any third-party plugin) behaves as if the server had
		 * populated them natively. MCP clients send credentials in a header
		 * that PHP does not always expose as PHP_AUTH_*, so this is the only way
		 * to hand them to core, which is what validates them.
		 */
		// phpcs:disable WordPressVIPMinimum.Variables.ServerVariables.BasicAuthentication -- Assigning, not reading, credentials this class already validated via wp_authenticate_application_password().
		$_SERVER['PHP_AUTH_USER'] = $username;
		$_SERVER['PHP_AUTH_PW']   = $password;
		// phpcs:enable WordPressVIPMinimum.Variables.ServerVariables.BasicAuthentication

		/**
		 * Fires after a successful Bearer-style application password login.
		 *
		 * @param int $user_id Authenticated user ID.
		 */
		do_action( 'mcp_ai_bridge_authenticated', $user->ID );

		return $user->ID;
	}

	/**
	 * Extracts a username and application password from the request headers.
	 *
	 * Supported forms:
	 * - `Authorization: Basic <base64(user:app-password)>`
	 * - `Authorization: Bearer <user>:<app-password>`
	 *
	 * A bare `Bearer <app-password>` with no username is intentionally not
	 * supported: resolving it would require scanning every user's stored
	 * password hashes on every request.
	 *
	 * @return array{0:string,1:string}|null Credentials, or null if absent/unparseable.
	 */
	private static function extract_credentials(): ?array {
		$header = '';

		if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) );
		} elseif ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			// Apache with CGI/FastCGI commonly exposes the header here instead.
			$header = sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
		}

		if ( '' === $header ) {
			return null;
		}

		// Split on the first space only. Application passwords are displayed in
		// space-separated groups, so anything that tokenises on spaces would
		// truncate a correctly copied credential.
		$parts  = explode( ' ', trim( $header ), 2 );
		$scheme = strtolower( trim( $parts[0] ) );
		$value  = isset( $parts[1] ) ? trim( $parts[1] ) : '';

		if ( '' === $value ) {
			return null;
		}

		if ( 'basic' === $scheme ) {
			$decoded = base64_decode( $value, true );

			if ( false === $decoded || ! str_contains( $decoded, ':' ) ) {
				return null;
			}

			[ $username, $password ] = explode( ':', $decoded, 2 );
		} elseif ( 'bearer' === $scheme ) {
			if ( ! str_contains( $value, ':' ) ) {
				return null;
			}

			[ $username, $password ] = explode( ':', $value, 2 );
		} else {
			return null;
		}

		$username = trim( $username );
		$password = trim( $password );

		if ( '' === $username || '' === $password ) {
			return null;
		}

		return array( $username, $password );
	}

	/**
	 * Treats this plugin's REST namespace as an acceptable API request.
	 *
	 * Core limits application passwords to REST and XML-RPC requests. The MCP
	 * endpoint is a REST route, so this is normally already true; the filter
	 * exists to cover requests that reach our filter before `REST_REQUEST` is
	 * defined, and is deliberately narrow.
	 *
	 * @param bool $is_api_request Whether core considers this an API request.
	 */
	public static function allow_api_request( $is_api_request ): bool {
		if ( $is_api_request ) {
			return true;
		}

		return self::is_plugin_rest_request();
	}

	/**
	 * Whether the current request targets an MCP route we own.
	 *
	 * Covers this plugin's dedicated endpoint and the discovery route that the
	 * adapter registers, so that Application Passwords work on both. Without the
	 * adapter route, clients that only have the discovery URL (the URL most MCP
	 * clients discover first) would fail to authenticate.
	 */
	public static function is_plugin_rest_request(): bool {
		$route = self::current_rest_route();

		if ( '' === $route ) {
			return false;
		}

		return self::route_is_in_namespace( $route, Settings::REST_NAMESPACE )
			|| self::route_is_in_namespace( $route, ServerRegistrar::ADAPTER_NAMESPACE );
	}

	/**
	 * Whether a REST route belongs to a namespace.
	 *
	 * A REST route is `<namespace>/<route>`, so the namespace has to be followed
	 * by a separator. A bare `str_starts_with()` would also accept
	 * `mcp-ai-bridge/v1-evil/v1/mcp`, letting an unrelated route authenticate
	 * with an application password.
	 *
	 * @param string $route             Route without the REST prefix.
	 * @param string $target_namespace  Namespace to test for.
	 */
	private static function route_is_in_namespace( string $route, string $target_namespace ): bool {
		if ( $route === $target_namespace ) {
			return true;
		}

		return str_starts_with( $route, $target_namespace . '/' );
	}

	/**
	 * Resolves the REST route for the current request.
	 *
	 * Handles both the pretty-permalink form (`/wp-json/…`) and the plain
	 * permalink form (`?rest_route=/…`).
	 */
	private static function current_rest_route(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only route detection; REST requests are unauthenticated at this point and carry no nonce.
		if ( isset( $_GET['rest_route'] ) ) {
			return ltrim( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ), '/' );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		$uri  = (string) wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Not written to output; only parsed for the REST prefix.
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path = rawurldecode( $path );

		if ( '' === $path ) {
			return '';
		}

		$prefix = '/' . trim( rest_get_url_prefix(), '/' );

		$position = strpos( $path, $prefix . '/' );

		if ( false === $position ) {
			return '';
		}

		return ltrim( substr( $path, $position + strlen( $prefix ) ), '/' );
	}

	/**
	 * Permission callback for the MCP transport.
	 *
	 * The transport gate is intentionally the broadest capability any ability
	 * on the server needs. Per-object checks (`edit_post`, `manage_options`,
	 * `upload_files`, …) belong in each ability's own `permission_callback`.
	 *
	 * @param \WP_REST_Request|null $request Incoming request, when available.
	 * @return true|WP_Error True when allowed, otherwise a descriptive error.
	 */
	public static function transport_permission( ?\WP_REST_Request $request = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Signature is fixed by the adapter's permission callback contract.
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'mcp_ai_bridge_not_authenticated',
				__( 'Authentication required. Send an Application Password as "Authorization: Bearer <username>:<app-password>".', 'mcp-ai-bridge' ),
				array( 'status' => 401 )
			);
		}

		$capability = Settings::get_string( 'transport_capability', 'edit_posts' );

		if ( '' === $capability || ! current_user_can( $capability ) ) {
			return new WP_Error(
				'mcp_ai_bridge_insufficient_capability',
				sprintf(
					/* translators: %s: WordPress capability name. */
					__( 'The authenticated user lacks the required capability: %s', 'mcp-ai-bridge' ),
					$capability
				),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Returns the configured application password for the current user, if any.
	 *
	 * @param int $user_id User to inspect.
	 * @return array<int,array<string,mixed>> Application password records.
	 */
	public static function get_application_passwords( int $user_id ): array {
		if ( ! class_exists( '\WP_Application_Passwords' ) ) {
			return array();
		}

		$passwords = \WP_Application_Passwords::get_user_application_passwords( $user_id );

		return is_array( $passwords ) ? $passwords : array();
	}
}
