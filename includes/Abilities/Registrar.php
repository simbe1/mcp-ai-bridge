<?php
/**
 * Ability and ability-category registration.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Abilities;

use McpAiBridge\Support\Logger;
use McpAiBridge\Support\Settings;
use WP_Ability;

defined( 'ABSPATH' ) || exit;

/**
 * Owns registration of this plugin's abilities and ability categories.
 *
 * ## WordPress version constraints that shape this class
 *
 * The Abilities API itself is `@since 6.9.0`, but two of its behaviours are what
 * this plugin's 7.1 floor is actually about:
 *
 * - `meta.public` is `@since 7.1.0`. It is the flag that marks an ability as
 *   intended for AI clients, and it seeds `meta.show_in_rest`, which is why
 *   every ability here sets `show_in_rest => false` explicitly: an ability
 *   exposed to MCP must not silently become a public unauthenticated REST route.
 * - `category` only became optional in 7.2, where it defaults to
 *   `uncategorized`. Every ability therefore names a category this plugin
 *   registers itself.
 *
 * ## The silent-failure problem
 *
 * `wp_register_ability()` returns `null` on failure and only emits a
 * `_doing_it_wrong()` notice, which is silent unless `WP_DEBUG` is on. The two
 * realistic causes are registering outside the `wp_abilities_api_init` action
 * and naming a category that was never registered. Either way the ability
 * simply never appears in `tools/list`, which is close to impossible to debug
 * from the client side. Every registration therefore goes through
 * {@see self::register_ability()}, which treats `null` as an error and logs it.
 */
final class Registrar {

	/**
	 * Ability name namespace. Must match `^[a-z0-9-]+$`.
	 */
	public const ABILITY_NAMESPACE = 'mcp-ai-bridge';

	/**
	 * Ability modules registered on the abilities API init hook.
	 *
	 * Each entry is a class exposing a static `register()` method. Entries are
	 * probed with `is_callable()` rather than assumed to exist, so a partially
	 * built install degrades to "no abilities" instead of a fatal error.
	 *
	 * @var string[]
	 */
	private const MODULES = array(
		Content::class,
		Taxonomy::class,
		Media::class,
		User::class,
		Comment::class,
		Configuration::class,
	);

	/**
	 * Ability categories owned by this plugin.
	 *
	 * `site` and `user` are registered by WordPress core and must not be reused
	 * here; a duplicate slug returns `null` from `wp_register_ability_category()`.
	 *
	 * @return array<string,array{label:string,description:string}>
	 */
	public static function categories(): array {
		return array(
			'content'       => array(
				'label'       => __( 'Content', 'mcp-ai-bridge' ),
				'description' => __( 'Create, read, update and delete posts, pages and custom post types.', 'mcp-ai-bridge' ),
			),
			'taxonomy'      => array(
				'label'       => __( 'Taxonomies', 'mcp-ai-bridge' ),
				'description' => __( 'Manage categories, tags and other taxonomy terms and their assignments.', 'mcp-ai-bridge' ),
			),
			'media'         => array(
				'label'       => __( 'Media', 'mcp-ai-bridge' ),
				'description' => __( 'List, upload and delete media library items.', 'mcp-ai-bridge' ),
			),
			'users'         => array(
				'label'       => __( 'Users', 'mcp-ai-bridge' ),
				'description' => __( 'List and update users and their roles.', 'mcp-ai-bridge' ),
			),
			'comments'      => array(
				'label'       => __( 'Comments', 'mcp-ai-bridge' ),
				'description' => __( 'List, reply to and moderate comments.', 'mcp-ai-bridge' ),
			),
			'configuration' => array(
				'label'       => __( 'Configuration', 'mcp-ai-bridge' ),
				'description' => __( 'Read and change site settings, and inspect installed plugins and themes.', 'mcp-ai-bridge' ),
			),
		);
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		/*
		 * Category registration and ability registration are separate hooks and
		 * the order matters: core fires the categories hook first, and an ability
		 * whose category is missing at registration time is dropped.
		 */
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	/**
	 * Registers the plugin's ability categories.
	 *
	 * @return void
	 */
	public static function register_categories(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		foreach ( self::categories() as $slug => $args ) {
			// Registered by core or another plugin; never attempt to overwrite.
			if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( $slug ) ) {
				continue;
			}

			$category = wp_register_ability_category( $slug, $args );

			if ( null === $category ) {
				Logger::error(
					'Failed to register an ability category; abilities in this category will not be exposed.',
					array( 'category' => $slug )
				);
			}
		}
	}

	/**
	 * Registers the plugin's abilities.
	 *
	 * @return void
	 */
	public static function register_abilities(): void {
		foreach ( self::MODULES as $module ) {
			if ( ! is_callable( array( $module, 'register' ) ) ) {
				continue;
			}

			$module::register();
		}
	}

	/**
	 * Registers a single ability, logging the silent-failure case.
	 *
	 * @param string              $name Fully qualified ability name.
	 * @param array<string,mixed> $args Ability arguments.
	 * @return WP_Ability|null The registered ability, or null on failure.
	 */
	public static function register_ability( string $name, array $args ): ?WP_Ability {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return null;
		}

		$ability = wp_register_ability( $name, $args );

		if ( null === $ability ) {
			Logger::error(
				'wp_register_ability() returned null; the ability will not appear in tools/list.',
				array(
					'ability'  => $name,
					'category' => isset( $args['category'] ) ? (string) $args['category'] : '(none)',
					'label'    => isset( $args['label'] ) ? (string) $args['label'] : '(none)',
				)
			);

			return null;
		}

		return $ability;
	}

	/**
	 * Returns every registered ability belonging to this plugin's namespace.
	 *
	 * @return array<string,WP_Ability> Keyed by ability name.
	 */
	public static function namespace_abilities(): array {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}

		/*
		 * `wp_get_abilities()` is documented to return WP_Ability[], and its
		 * internal filters cast their result with `(array)`. The
		 * `wp_get_abilities_result` filter is filterable by third-party code
		 * regardless, so the array cast guards against a filter that narrows the
		 * set to null or a scalar.
		 */
		$abilities = wp_get_abilities( array( 'namespace' => self::ABILITY_NAMESPACE ) );

		return (array) $abilities;
	}

	/**
	 * Whether an ability is exposed to MCP clients.
	 *
	 * Delegates to the adapter's `McpAbilityExposure` when it is available,
	 * because that class is the adapter's documented single source of truth: an
	 * explicit `meta.mcp.public` wins, exposure otherwise falls back to
	 * `meta.public`, and a malformed `meta.mcp` fails closed. Reimplementing
	 * that resolution here would reintroduce the exact bug it was written to
	 * prevent.
	 *
	 * @param WP_Ability $ability Ability to test.
	 */
	public static function is_public( WP_Ability $ability ): bool {
		if ( class_exists( '\WP\MCP\Abilities\McpAbilityExposure' ) ) {
			return \WP\MCP\Abilities\McpAbilityExposure::is_public( $ability );
		}

		$meta = $ability->get_meta();

		if ( isset( $meta['mcp'] ) ) {
			if ( ! is_array( $meta['mcp'] ) ) {
				return false;
			}

			if ( isset( $meta['mcp']['public'] ) ) {
				return (bool) $meta['mcp']['public'];
			}
		}

		return true === ( $meta['public'] ?? false );
	}

	/**
	 * Returns this plugin's publicly exposed ability names.
	 *
	 * @return string[] Ability names such as `mcp-ai-bridge/list-posts`.
	 */
	public static function public_ability_names(): array {
		$names = array();

		foreach ( self::namespace_abilities() as $name => $ability ) {
			if ( $ability instanceof WP_Ability && self::is_public( $ability ) ) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}

	/**
	 * Returns the MCP type declared by an ability, defaulting to `tool`.
	 *
	 * @param WP_Ability $ability Ability to inspect.
	 */
	public static function mcp_type( WP_Ability $ability ): string {
		$meta = $ability->get_meta();
		$type = $meta['mcp']['type'] ?? 'tool';

		return is_string( $type ) && '' !== $type ? $type : 'tool';
	}

	/**
	 * Returns this plugin's publicly exposed abilities, narrowed to those the
	 * current user could actually reach.
	 *
	 * This is a coarse pre-filter only. Per-object authorisation such as
	 * `edit_post` for a specific post belongs in each ability's own
	 * `permission_callback`, which core evaluates on execution.
	 *
	 * @return array<string,WP_Ability>
	 */
	public static function public_abilities(): array {
		$abilities = array();

		foreach ( self::namespace_abilities() as $name => $ability ) {
			if ( ! $ability instanceof WP_Ability || ! self::is_public( $ability ) ) {
				continue;
			}

			if ( ! self::is_ability_permitted( $ability ) ) {
				continue;
			}

			$abilities[ $name ] = $ability;
		}

		return $abilities;
	}

	/**
	 * Whether the current user clears the broad transport-level gate.
	 *
	 * @param WP_Ability $ability Ability to test.
	 */
	public static function is_ability_permitted( $ability ): bool {
		if ( ! $ability instanceof WP_Ability ) {
			return false;
		}

		$capability = Settings::get_string( 'transport_capability', 'edit_posts' );

		return '' === $capability || current_user_can( $capability );
	}
}
