<?php
/**
 * Secret storage tests.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests\Unit;

use McpAiBridge\Support\Crypto;
use McpAiBridge\Tests\TestCase;

/**
 * Covers the authenticated cipher that protects the provider API key.
 */
final class CryptoTest extends TestCase {

	/**
	 * The suite skips rather than fails without libsodium, because the cipher
	 * fails closed there and every other assertion would be vacuous.
	 */
	public static function setUpBeforeClass(): void {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			self::markTestSkipped( 'libsodium is not available in this PHP build.' );
		}
	}

	public function test_round_trip_returns_the_original_secret(): void {
		$secret = 'sk-live-0123456789abcdef';

		$encrypted = Crypto::encrypt( $secret );

		$this->assertNotSame( $secret, $encrypted, 'The secret must not be stored in plaintext.' );
		$this->assertSame( $secret, Crypto::decrypt( $encrypted ) );
	}

	public function test_ciphertext_is_tagged_with_the_plugin_prefix(): void {
		$this->assertTrue( Crypto::is_encrypted( Crypto::encrypt( 'value' ) ) );
		$this->assertFalse( Crypto::is_encrypted( 'value' ) );
	}

	public function test_ciphertext_does_not_contain_the_plaintext(): void {
		$secret = 'sk-live-0123456789abcdef';

		$this->assertStringNotContainsString(
			$secret,
			Crypto::encrypt( $secret ),
			'The base64 payload must not embed the secret verbatim.'
		);
	}

	public function test_two_encryptions_of_the_same_secret_differ(): void {
		$first  = Crypto::encrypt( 'same-secret' );
		$second = Crypto::encrypt( 'same-secret' );

		$this->assertNotSame(
			$first,
			$second,
			'A fresh nonce is required per encryption, or identical secrets become identifiable.'
		);

		$this->assertSame( 'same-secret', Crypto::decrypt( $first ) );
		$this->assertSame( 'same-secret', Crypto::decrypt( $second ) );
	}

	public function test_empty_string_stays_empty(): void {
		$this->assertSame( '', Crypto::encrypt( '' ) );
		$this->assertSame( '', Crypto::decrypt( '' ) );
	}

	public function test_unprefixed_value_is_passed_through_untouched(): void {
		// A value stored before the plugin encrypted anything must survive an
		// upgrade, so decrypt() returns non-prefixed input as-is.
		$this->assertSame( 'legacy-plaintext', Crypto::decrypt( 'legacy-plaintext' ) );
	}

	public function test_tampered_ciphertext_fails_to_decrypt(): void {
		$encrypted = Crypto::encrypt( 'sk-live-original' );
		$raw       = base64_decode( substr( $encrypted, 6 ), true );
		$raw[20]   = chr( ord( $raw[20] ) ^ 0xff );
		$tampered  = '$mab1$' . base64_encode( $raw );

		$this->assertNull(
			Crypto::decrypt( $tampered ),
			'A modified payload must be rejected rather than returning garbage.'
		);
	}

	public function test_truncated_ciphertext_fails_to_decrypt(): void {
		$encrypted = Crypto::encrypt( 'sk-live-original' );
		$short     = '$mab1$' . base64_encode( 'too-short' );

		$this->assertNull( Crypto::decrypt( $short ) );
		$this->assertNotSame( '', $encrypted );
	}

	public function test_non_base64_payload_fails_to_decrypt(): void {
		$this->assertNull( Crypto::decrypt( '$mab1$!!!not-base64!!!' ) );
	}
}
