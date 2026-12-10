<?php
/**
 * MCP server registration.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Mcp;

use McpAiBridge\Abilities\Registrar;
use McpAiBridge\Support\Logger;
use McpAiBridge\Support\Settings;
use WP_Ability;
use WP_Error;
use WP\MCP\Core\McpAdapter;
use WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler;
use WP\MCP\Transport\HttpTransport;

defined( 'ABSPATH' ) || exit;

/**
 * Registers this plugin's MCP servers with the bundled adapter.
 *
 * ## Why every adapter call lives in this one file
 *
 * `McpAdapter::create_server()` takes thirteen positional arguments, its last
 * eight of which have defaults, and `mcp_adapter_init` is the only moment at
 * which `create_server()` will accept a call at all. Confining every call to
 * this class means a deliberate adapter upgrade is a single-file change, and
 * means a signature drift shows up in exactly one place.
 *
 * The signature verified against `wordpress/mcp-adapter` v0.6.1 is:
 *
 *     create_server(
 *         string $server_id,
 *         string $server_route_namespace,
 *         string $server_route,
 *         string $server_name,
 *         string $server_description,
 *         string $server_version,
 *         array  $mcp_transports,
 *         ?string $error_handler,
 *         ?string $observability_handler = null,
 *         array  $tools = array(),
 *         array  $resources = array(),
 *         array  $prompts = array(),
 *         ?callable $transport_permission_callback = null
 *     )
 *
 * It returns the adapter on success and a `WP_Error` on every failure path. It
 * never throws, so the return value must be checked: an unchecked call fails
 * silently and the server simply never appears in the REST API.
 */
final class ServerRegistrar {

	/**
	 * Identifier of this plugin's dedicated MCP server.
	 */
	public const SERVER_ID = 'mcp-ai-bridge';

	/**
	 * REST namespace the bundled adapter registers its routes under.
	 *
	 * Everything in this namespace belongs to the adapter, so authentication and
	 * other cross-cutting concerns should treat it as ours.
	 */
	public const ADAPTER_NAMESPACE = 'mcp';

	/**
	 * Route of the adapter's default discovery server, relative to the namespace.
	 */
	public const DEFAULT_SERVER_ROUTE = 'mcp-adapter-default-server';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		self::bootstrap_adapter();

		add_action( 'mcp_adapter_init', array( self::class, 'create_server' ) );
		add_filter( 'mcp_adapter_default_server_config', array( self::class, 'filter_default_server_config' ) );
		add_filter( 'mcp_adapter_default_transport_permission_user_capability', array( self::class, 'filter_default_capability' ) );
		add_filter( 'mcp_adapter_session_max_per_user', array( self::class, 'filter_max_sessions' ) );
	}

	/**
	 * Starts the bundled MCP adapter.
	 *
	 * Composer only autoloads the adapter's classes; nothing runs the adapter's
	 * own entry point. The supported way to start it is
	 * `McpAdapter::instance()`, which registers `McpAdapter::init()` on
	 * `rest_api_init` and fires `mcp_adapter_init` from there.
	 *
	 * `WP\MCP\Plugin::instance()`, the adapter's documented bootstrap, must not
	 * be used. In v0.6.1 that class declares
	 * `private static self $instance;` with no default, and reading an
	 * uninitialised typed static property throws
	 * `Error: Typed static property WP\MCP\Plugin::$instance must not be
	 * accessed before initialization`, so the adapter's own entry file
	 * (`mcp-adapter.php`) fatals. Going straight to `McpAdapter` sidesteps that
	 * class entirely.
	 */
	private static function bootstrap_adapter(): void {
		if ( ! class_exists( McpAdapter::class ) ) {
			Logger::error(
				'The bundled MCP adapter is not autoloadable, so no MCP server can be created.'
			);

			return;
		}

		/*
		 * The adapter initialises on `rest_api_init`. Calling it after that
		 * point would fire `mcp_adapter_init` too late for our listener to be
		 * registered, or not at all.
		 */
		if ( did_action( 'rest_api_init' ) ) {
			Logger::error(
				'The MCP adapter was bootstrapped after rest_api_init fired, so no MCP server could be registered.'
			);

			return;
		}

		McpAdapter::instance();
	}

	/**
	 * Creates this plugin's dedicated MCP server.
	 *
	 * @param McpAdapter $adapter The adapter instance passed by `mcp_adapter_init`.
	 * @return void
	 */
	public static function create_server( $adapter ): void {
		if ( ! $adapter instanceof McpAdapter ) {
			Logger::error( 'The mcp_adapter_init action did not provide a usable adapter instance.' );

			return;
		}

		$tools     = self::public_names_of_type( 'tool' );
		$resources = self::public_names_of_type( 'resource' );
		$prompts   = self::public_names_of_type( 'prompt' );

		if ( array() === $tools ) {
			Logger::warning( 'No public abilities are registered, so the dedicated MCP server will expose no tools.' );
		}

		$result = $adapter->create_server(
			self::SERVER_ID,
			Settings::REST_NAMESPACE,
			Settings::MCP_ROUTE,
			Settings::get_string( 'server_name' ),
			Settings::get_string( 'server_description' ),
			\McpAiBridge\VERSION,
			array( HttpTransport::class ),
			ErrorLogMcpErrorHandler::class,
			AuditObservabilityHandler::class,
			$tools,
			$resources,
			$prompts,
			array( Auth::class, 'transport_permission' )
		);

		if ( $result instanceof WP_Error ) {
			/*
			 * The adapter reports every validation failure as a WP_Error and
			 * never throws, so this is the only place a bad server definition
			 * can be caught.
			 */
			Logger::error(
				'The adapter refused to create the MCP server.',
				array(
					'code'    => (string) $result->get_error_code(),
					'message' => $result->get_error_message(),
				)
			);

			return;
		}

		/**
		 * Fires after this plugin's MCP server has been created.
		 *
		 * @param array<string,int> $counts Tool, resource and prompt counts.
		 */
		do_action(
			'mcp_ai_bridge_server_created',
			array(
				'tools'     => count( $tools ),
				'resources' => count( $resources ),
				'prompts'   => count( $prompts ),
			)
		);
	}

	/**
	 * Shapes the adapter's default discovery server.
	 *
	 * The default server exposes three meta-abilities that let an agent
	 * discover and run *any* publicly exposed ability, including abilities
	 * registered by other plugins. It is kept enabled by default because it
	 * costs three tool schemas and makes the whole ecosystem reachable.
	 *
	 * Disabling it means emptying tools, resources and prompts together. The
	 * adapter merges the filtered array over its own defaults with
	 * `wp_parse_args()`, so clearing only `tools` would still leave the
	 * auto-discovered resources and prompts in place.
	 *
	 * @param array<string,mixed> $config Adapter default server configuration.
	 * @return array<string,mixed>
	 */
	public static function filter_default_server_config( $config ) {
		if ( ! is_array( $config ) ) {
			return $config;
		}

		$config['server_name']        = Settings::get_string( 'server_name' );
		$config['server_description'] = Settings::get_string( 'server_description' );

		if ( ! Settings::get_bool( 'enable_discovery', true ) ) {
			$config['tools']     = array();
			$config['resources'] = array();
			$config['prompts']   = array();
		}

		return $config;
	}

	/**
	 * Applies the configured capability to the adapter's default server.
	 *
	 * The adapter defaults this to `read`, which would let any subscriber
	 * reach the discovery server. The dedicated server uses its own permission
	 * callback instead, so this filter only affects the default server.
	 *
	 * @param string $capability Capability the adapter would use.
	 * @return string
	 */
	public static function filter_default_capability( $capability ): string {
		$configured = Settings::get_string( 'transport_capability', 'edit_posts' );

		return '' !== $configured ? $configured : $capability;
	}

	/**
	 * Caps concurrent MCP sessions per user.
	 *
	 * The adapter's own default is generous, and AI clients tend to leak
	 * sessions when a request is interrupted rather than closed.
	 *
	 * @param int $max_sessions Default from the adapter.
	 * @return int
	 */
	public static function filter_max_sessions( $max_sessions ): int { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Filter signature; the adapter's default is intentionally replaced.
		/**
		 * Filters the maximum number of concurrent MCP sessions per user.
		 *
		 * @param int $max_sessions Session cap.
		 */
		return (int) apply_filters( 'mcp_ai_bridge_max_sessions', 8 );
	}

	/**
	 * Returns the URL of this plugin's dedicated MCP endpoint.
	 *
	 * `rest_url()` returns the `?rest_route=` form when pretty permalinks are
	 * disabled, so the value is usable either way.
	 */
	public static function endpoint_url(): string {
		return rest_url( Settings::REST_NAMESPACE . '/' . Settings::MCP_ROUTE );
	}

	/**
	 * Returns the URL of the adapter's default discovery endpoint.
	 */
	public static function default_endpoint_url(): string {
		return rest_url( self::ADAPTER_NAMESPACE . '/' . self::DEFAULT_SERVER_ROUTE );
	}

	/**
	 * Returns the names of publicly exposed abilities of a given MCP type.
	 *
	 * Exposure resolution is delegated to {@see Registrar::is_public()}, which
	 * in turn defers to the adapter's `McpAbilityExposure`.
	 *
	 * @param string $type Either tool, resource or prompt.
	 * @return string[] Ability names.
	 */
	private static function public_names_of_type( string $type ): array {
		$names = array();

		foreach ( Registrar::namespace_abilities() as $name => $ability ) {
			if ( ! $ability instanceof WP_Ability || ! Registrar::is_public( $ability ) ) {
				continue;
			}

			if ( Registrar::mcp_type( $ability ) === $type ) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}
}
