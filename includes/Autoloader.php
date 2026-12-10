<?php
/**
 * Minimal PSR-4 autoloader.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Registers PSR-4 namespace prefixes for bundled code.
 *
 * WordPress plugins distributed on WordPress.org may not rely on Composer
 * autoloading, so the plugin ships its own loader for its own `includes/`
 * directory and for the bundled MCP adapter.
 */
final class Autoloader {

	/**
	 * Registered prefix => base directory pairs.
	 *
	 * @var array<string,string>
	 */
	private static array $prefixes = array();

	/**
	 * Whether the SPL callback has been attached.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Registers a PSR-4 prefix mapped to a base directory.
	 *
	 * @param string $prefix   Namespace prefix including the trailing separator, e.g. `Acme\`.
	 * @param string $base_dir Absolute directory path that the prefix maps onto.
	 * @return void
	 */
	public static function register( string $prefix, string $base_dir ): void {
		self::$prefixes[ trim( $prefix, '\\' ) . '\\' ] = rtrim( $base_dir, '/\\' ) . '/';

		if ( ! self::$registered ) {
			spl_autoload_register( array( self::class, 'load' ) );
			self::$registered = true;
		}
	}

	/**
	 * Resolves and includes the file for a class.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		foreach ( self::$prefixes as $prefix => $base_dir ) {
			if ( ! str_starts_with( $class_name, $prefix ) ) {
				continue;
			}

			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';

			if ( is_readable( $file ) ) {
				require_once $file;

				return;
			}
		}
	}
}
