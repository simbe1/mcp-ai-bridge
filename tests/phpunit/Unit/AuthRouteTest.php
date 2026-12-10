<?php
/**
 * REST route detection tests.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests\Unit;

use McpAiBridge\Mcp\Auth;
use McpAiBridge\Mcp\ServerRegistrar;
use McpAiBridge\Support\Settings;
use McpAiBridge\Tests\TestCase;

/**
 * Covers which requests are treated as this plugin's own.
 *
 * `is_plugin_rest_request()` gates application-password authentication. If it
 * fails to match the adapter's discovery route, every client that only has the
 * discovery URL gets a 401; if it matches too broadly, application passwords
 * would be honoured on unrelated routes.
 */
final class AuthRouteTest extends TestCase {

	/**
	 * Points the fake request at a pretty-permalink URL.
	 *
	 * @param string $url Full request URI.
	 * @return void
	 */
	private function request_uri( string $url ): void {
		$_SERVER['REQUEST_URI'] = $url;
	}

	/**
	 * Asserts a route is or is not considered ours.
	 *
	 * @param bool   $expected Expected outcome.
	 * @param string $path     Route after the REST prefix.
	 * @return void
	 */
	private function assertRoute( bool $expected, string $path ): void {
		$this->request_uri( 'https://example.test/wp-json/' . ltrim( $path, '/' ) );

		$this->assertSame( $expected, Auth::is_plugin_rest_request(), $path );
	}

	public function test_the_dedicated_endpoint_is_ours(): void {
		$this->assertRoute( true, Settings::REST_NAMESPACE . '/' . Settings::MCP_ROUTE );
	}

	public function test_the_adapter_discovery_route_is_ours(): void {
		// This is the URL most MCP clients are handed first, so authentication
		// has to work on it too.
		$this->assertRoute(
			true,
			ServerRegistrar::ADAPTER_NAMESPACE . '/' . ServerRegistrar::DEFAULT_SERVER_ROUTE
		);
	}

	public function test_another_route_in_the_adapter_namespace_is_ours(): void {
		$this->assertRoute( true, ServerRegistrar::ADAPTER_NAMESPACE . '/something-else' );
	}

	public function test_an_unrelated_rest_route_is_not_ours(): void {
		$this->assertRoute( false, 'wp/v2/posts' );
	}

	public function test_a_route_that_merely_starts_with_the_same_letters_is_not_ours(): void {
		// A prefix match on the namespace alone would let
		// `mcp-ai-bridge-evil/v1/mcp` authenticate with an app password.
		$this->assertRoute( false, Settings::REST_NAMESPACE . '-evil/v1/mcp' );
	}

	public function test_a_non_rest_request_is_not_ours(): void {
		$this->request_uri( 'https://example.test/wp-admin/admin.php' );

		$this->assertFalse( Auth::is_plugin_rest_request() );
	}

	public function test_the_plain_permalink_form_is_recognised(): void {
		// `?rest_route=` is what rest_url() returns when pretty permalinks are
		// off, and the admin screen hands that form straight to the user.
		$_GET['rest_route'] = '/' . Settings::REST_NAMESPACE . '/' . Settings::MCP_ROUTE;

		$this->assertTrue( Auth::is_plugin_rest_request() );

		unset( $_GET['rest_route'] );
	}

	public function test_the_plain_permalink_form_recognises_the_discovery_route(): void {
		$_GET['rest_route'] = '/' . ServerRegistrar::ADAPTER_NAMESPACE . '/' . ServerRegistrar::DEFAULT_SERVER_ROUTE;

		$this->assertTrue( Auth::is_plugin_rest_request() );

		unset( $_GET['rest_route'] );
	}

	public function test_a_leading_slash_in_the_query_form_is_optional(): void {
		$_GET['rest_route'] = Settings::REST_NAMESPACE . '/' . Settings::MCP_ROUTE;

		$this->assertTrue( Auth::is_plugin_rest_request() );

		unset( $_GET['rest_route'] );
	}

	public function test_an_empty_request_uri_is_not_ours(): void {
		$this->request_uri( '' );

		$this->assertFalse( Auth::is_plugin_rest_request() );
	}
}
