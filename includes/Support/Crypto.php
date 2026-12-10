<?php
/**
 * Authenticated symmetric encryption for stored API keys.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts and decrypts short secrets using libsodium when available.
 *
 * IMPORTANT: this is obfuscation, not a hardware security module. The key is
 * derived from salts that live in the same installation as the ciphertext, so
 * an attacker with filesystem and database access can decrypt the values. It
 * exists to keep API keys out of plaintext backups, database exports and
 * casual inspection — not to withstand a full server compromise.
 *
 * Sites that need stronger guarantees should define a dedicated key:
 *
 *     define( 'MCP_AI_BRIDGE_KEY', '...' );
 */
final class Crypto {

	/**
	 * Prefix written before the ciphertext so we can detect our own values.
	 */
	private const PREFIX = '$mab1$';

	/**
	 * Whether libsodium is available.
	 *
	 * @var ?bool
	 */
	private static ?bool $sodium = null;

	/**
	 * Returns the 32-byte symmetric key.
	 *
	 * @return string Raw 32-byte key.
	 */
	private static function key(): string {
		if ( defined( 'MCP_AI_BRIDGE_KEY' ) && is_string( MCP_AI_BRIDGE_KEY ) && '' !== MCP_AI_BRIDGE_KEY ) {
			return hash( 'sha256', 'mcp-ai-bridge|' . MCP_AI_BRIDGE_KEY, true );
		}

		$salts = array();

		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $constant ) {
			if ( defined( $constant ) && is_string( constant( $constant ) ) && '' !== constant( $constant ) ) {
				$salts[] = (string) constant( $constant );
			}
		}

		/*
		 * Default WordPress salts are unchanged across installs, so a missing
		 * salt is not fatal but does weaken key uniqueness. The site URL adds a
		 * per-install differentiator.
		 */
		$salts[] = home_url( '/' );

		return hash( 'sha256', 'mcp-ai-bridge|' . implode( '|', $salts ), true );
	}

	/**
	 * Whether libsodium is usable in this installation.
	 */
	private static function has_sodium(): bool {
		if ( null === self::$sodium ) {
			self::$sodium = function_exists( 'sodium_crypto_secretbox' )
				&& function_exists( 'random_bytes' );
		}

		return self::$sodium;
	}

	/**
	 * Encrypts a value.
	 *
	 * @param string $plaintext Secret to encrypt.
	 * @return string Ciphertext, or the plaintext unchanged on failure.
	 */
	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! self::has_sodium() ) {
			// Fail closed: without a cipher we must not pretend the value is safe.
			return '';
		}

		try {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plaintext, $nonce, self::key() );

			return self::PREFIX . base64_encode( $nonce . $cipher );
		} catch ( \Throwable $e ) {
			Logger::error( 'Failed to encrypt a secret.', array( 'error' => $e->getMessage() ) );

			return '';
		}
	}

	/**
	 * Decrypts a value produced by encrypt().
	 *
	 * @param string $stored Possibly-encrypted value.
	 * @return string|null Plaintext, or null when the value cannot be decrypted.
	 */
	public static function decrypt( string $stored ): ?string {
		if ( '' === $stored ) {
			return '';
		}

		if ( ! str_starts_with( $stored, self::PREFIX ) ) {
			// Not encrypted by us; return as-is so upgrades are not destructive.
			return $stored;
		}

		if ( ! self::has_sodium() ) {
			return null;
		}

		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );

		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		try {
			$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );
		} catch ( \Throwable $e ) {
			Logger::error( 'Failed to decrypt a secret.', array( 'error' => $e->getMessage() ) );

			return null;
		}

		return false === $plain ? null : $plain;
	}

	/**
	 * Whether a stored value looks like it was encrypted by this plugin.
	 *
	 * @param string $stored Value to inspect.
	 */
	public static function is_encrypted( string $stored ): bool {
		return str_starts_with( $stored, self::PREFIX );
	}
}
