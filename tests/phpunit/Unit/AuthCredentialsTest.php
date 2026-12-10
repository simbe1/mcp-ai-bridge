<?php
/**
 * Authorization header parsing tests.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests\Unit;

use McpAiBridge\Mcp\Auth;
use McpAiBridge\Tests\TestCase;

/**
 * Covers the credential forms the transport accepts.
 *
 * Application passwords are displayed in space-separated groups. A parser that
 * tokenises the header on every space truncates a correctly copied credential
 * at the first group, which produces an authentication failure that looks like a
 * wrong password. These tests pin the grouped form.
 */
final class AuthCredentialsTest extends TestCase {

	/**
	 * Removes request headers between tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );

		parent::tearDown();
	}

	public function test_a_grouped_bearer_password_is_kept_whole(): void {
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer admin:abcd EFGH ijkl mnop qrst uvwx';

		$this->assertSame(
			array( 'admin', 'abcd EFGH ijkl mnop qrst uvwx' ),
			$this->extract()
		);
	}

	public function test_basic_credentials_are_decoded(): void {
		$_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode( 'admin:abcd EFGH ijkl' );

		$this->assertSame( array( 'admin', 'abcd EFGH ijkl' ), $this->extract() );
	}

	public function test_the_redirect_header_is_used_as_a_fallback(): void {
		$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer admin:secret';

		$this->assertSame( array( 'admin', 'secret' ), $this->extract() );
	}

	public function test_a_bare_bearer_token_is_rejected(): void {
		// Without a username there is nothing to look up without scanning every
		// stored password hash on every request.
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer abcd efgh ijkl';

		$this->assertNull( $this->extract() );
	}

	public function test_an_empty_bearer_value_is_rejected(): void {
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer';

		$this->assertNull( $this->extract() );
	}

	public function test_an_unknown_scheme_is_rejected(): void {
		$_SERVER['HTTP_AUTHORIZATION'] = 'Digest admin:secret';

		$this->assertNull( $this->extract() );
	}

	public function test_malformed_basic_base64_is_rejected(): void {
		$_SERVER['HTTP_AUTHORIZATION'] = 'Basic not-valid-base64!';

		$this->assertNull( $this->extract() );
	}

	public function test_an_empty_username_or_password_is_rejected(): void {
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer :secret';
		$this->assertNull( $this->extract() );

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer admin:';
		$this->assertNull( $this->extract() );
	}

	public function test_no_authorization_header_yields_null(): void {
		$this->assertNull( $this->extract() );
	}

	/**
	 * Invokes the private parser.
	 *
	 * @return array{0:string,1:string}|null
	 */
	private function extract(): ?array {
		$method = new \ReflectionMethod( Auth::class, 'extract_credentials' );
		$method->setAccessible( true );

		/** @var array{0:string,1:string}|null $result */
		$result = $method->invoke( null );

		return $result;
	}
}
