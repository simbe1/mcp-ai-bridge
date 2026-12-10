<?php
/**
 * Mutable state for the WordPress stub layer.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests\Stubs;

/**
 * In-memory replacement for the parts of WordPress the suite fakes.
 *
 * The properties are static because the functions that consume them are plain
 * global functions: WordPress offers no seam to inject an option store, and
 * mocking that would mean testing the mock.
 */
final class State {

	/**
	 * In-memory option table backing get_option() and update_option().
	 *
	 * @var array<string,mixed>
	 */
	public static array $options = array();

	/**
	 * Capability grants for the fake current user.
	 *
	 * @var array<string,bool>
	 */
	public static array $capabilities = array();

	/**
	 * Option names passed to update_option(), in order.
	 *
	 * @var string[]
	 */
	public static array $written_options = array();

	/**
	 * Callables recorded by add_action().
	 *
	 * @var array<string,callable[]>
	 */
	public static array $actions = array();

	/**
	 * Callables recorded by add_filter().
	 *
	 * @var array<string,callable[]>
	 */
	public static array $filters = array();

	/**
	 * Roles that get_role() knows about.
	 *
	 * Built on demand rather than as a property initialiser, because a static
	 * property may only hold a constant expression and an object cast is not one.
	 *
	 * @var array<string,object>
	 */
	private static array $roles = array();

	/**
	 * Returns the known roles.
	 *
	 * @return array<string,object>
	 */
	public static function roles(): array {
		if ( array() === self::$roles ) {
			$capabilities = array(
				'administrator' => array(
					'manage_options'    => true,
					'edit_posts'        => true,
					'publish_posts'     => true,
					'edit_others_posts' => true,
					'delete_posts'      => true,
					'moderate_comments' => true,
					'upload_files'      => true,
				),
				'editor'        => array(
					'edit_posts'        => true,
					'publish_posts'     => true,
					'edit_others_posts' => true,
					'delete_posts'      => true,
					'upload_files'      => true,
				),
				'author'        => array(
					'edit_posts'    => true,
					'publish_posts' => true,
					'upload_files'  => true,
				),
				'contributor'   => array(
					'edit_posts' => true,
				),
				'subscriber'    => array(
					'read' => true,
				),
			);

			foreach ( $capabilities as $slug => $role_capabilities ) {
				// WP_Role::$name holds the role key, not the display name.
				self::$roles[ $slug ] = (object) array(
					'name'         => $slug,
					'capabilities' => $role_capabilities,
				);
			}
		}

		return self::$roles;
	}

	/**
	 * Clears everything a test may have mutated.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$options         = array();
		self::$capabilities    = array();
		self::$written_options = array();
		self::$actions         = array();
		self::$filters         = array();
	}
}
