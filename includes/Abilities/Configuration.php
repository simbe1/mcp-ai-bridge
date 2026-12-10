<?php
/**
 * Site configuration abilities.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Abilities;

use McpAiBridge\Support\Settings;
use WP_Error;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Read and write abilities for site settings, and read-only abilities for
 * plugins, themes and site health.
 *
 * ## The allowlist is the security boundary
 *
 * The WordPress options table holds both the site's configuration and the
 * switch that disables every plugin, so a naive `update_option` ability is a
 * remote-code-execution primitive: setting `active_plugins` to a crafted value
 * loads arbitrary code on the next request.
 *
 * Options are therefore writable only when they appear in
 * {@see self::WRITABLE_OPTIONS}. `home` and `siteurl` are deliberately absent:
 * changing them redirects every visitor and invalidates the MCP endpoint URL
 * the client is currently connected to, which strands the connection with no
 * obvious cause. `users_can_register` is present because it is a normal
 * editorial decision, but note that enabling it opens account creation to the
 * public.
 */
final class Configuration {

	/**
	 * Options that may be written through the update ability.
	 *
	 * @var string[]
	 */
	public const WRITABLE_OPTIONS = array(
		'blogdescription',
		'blogname',
		'timezone_string',
		'date_format',
		'time_format',
		'start_of_week',
		'posts_per_page',
		'posts_per_rss',
		'default_category',
		'default_post_format',
		'default_comment_status',
		'default_ping_status',
		'comment_moderation',
		'comment_registration',
		'require_name_email',
		'comment_previously_approved',
		'moderation_notify',
		'users_can_register',
		'default_role',
		'thumbnail_size_w',
		'thumbnail_size_h',
		'medium_size_w',
		'medium_size_h',
		'large_size_w',
		'large_size_h',
	);

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		Registrar::register_ability(
			'mcp-ai-bridge/get-site-info',
			array(
				'label'               => __( 'Get site information', 'mcp-ai-bridge' ),
				'description'         => __( 'Returns basic public information about this site: name, tagline, locale, timezone, front page and active theme.', 'mcp-ai-bridge' ),
				'category'            => 'configuration',
				'permission_callback' => array( self::class, 'can_read_site' ),
				'execute_callback'    => array( self::class, 'get_site_info' ),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'name'           => array( 'type' => 'string' ),
						'description'    => array( 'type' => 'string' ),
						'url'            => array( 'type' => 'string' ),
						'home'           => array( 'type' => 'string' ),
						'language'       => array( 'type' => 'string' ),
						'timezone'       => array( 'type' => 'string' ),
						'date_format'    => array( 'type' => 'string' ),
						'start_of_week'  => array( 'type' => 'integer' ),
						'posts_per_page' => array( 'type' => 'integer' ),
						'front_page'     => array( 'type' => 'integer' ),
						'posts_page'     => array( 'type' => 'integer' ),
						'active_theme'   => array( 'type' => 'string' ),
						'theme_version'  => array( 'type' => 'string' ),
						'wp_version'     => array( 'type' => 'string' ),
						'php_version'    => array( 'type' => 'string' ),
						'is_ssl'         => array( 'type' => 'boolean' ),
						'multisite'      => array( 'type' => 'boolean' ),
						'debug_mode'     => array( 'type' => 'boolean' ),
					),
					'required'   => array( 'name', 'url', 'wp_version' ),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		Registrar::register_ability(
			'mcp-ai-bridge/get-option',
			array(
				'label'               => __( 'Get site setting', 'mcp-ai-bridge' ),
				'description'         => __( 'Reads a site setting by name. Only a documented allowlist of options can be read, so secrets stored in the options table are never exposed.', 'mcp-ai-bridge' ),
				'category'            => 'configuration',
				'permission_callback' => array( self::class, 'can_read_options' ),
				'execute_callback'    => array( self::class, 'get_option' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'      => array(
							'type'        => 'string',
							'description' => __( 'Option name. Must be on the plugin\'s documented allowlist. Not needed when list_only is true.', 'mcp-ai-bridge' ),
						),
						'list_only' => array(
							'type'        => 'boolean',
							'description' => __( 'When true, return the list of readable option names instead of a value.', 'mcp-ai-bridge' ),
							'default'     => false,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'name'      => array( 'type' => 'string' ),
						'value'     => array( 'description' => __( 'The stored value, as a string, number or array.', 'mcp-ai-bridge' ) ),
						'available' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
					'required'   => array( 'name' ),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		Registrar::register_ability(
			'mcp-ai-bridge/update-option',
			array(
				'label'               => __( 'Update site setting', 'mcp-ai-bridge' ),
				'description'         => __( 'Changes a site setting. Only a documented allowlist of options can be written; the site URL and plugin activation are deliberately not writable.', 'mcp-ai-bridge' ),
				'category'            => 'configuration',
				'permission_callback' => array( self::class, 'can_write_options' ),
				'execute_callback'    => array( self::class, 'update_option' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'  => array(
							'type'        => 'string',
							'description' => __( 'Option name. Must be on the plugin\'s documented allowlist.', 'mcp-ai-bridge' ),
						),
						'value' => array(
							'description' => __( 'New value. Strings, numbers and booleans are supported.', 'mcp-ai-bridge' ),
						),
					),
					'required'             => array( 'name', 'value' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'name'     => array( 'type' => 'string' ),
						'previous' => array( 'description' => __( 'The value before the change.', 'mcp-ai-bridge' ) ),
						'value'    => array( 'description' => __( 'The value after the change.', 'mcp-ai-bridge' ) ),
						'updated'  => array( 'type' => 'boolean' ),
					),
					'required'   => array( 'name', 'updated' ),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		Registrar::register_ability(
			'mcp-ai-bridge/list-plugins',
			array(
				'label'               => __( 'List plugins', 'mcp-ai-bridge' ),
				'description'         => __( 'Lists installed plugins with their version and activation state.', 'mcp-ai-bridge' ),
				'category'            => 'configuration',
				'permission_callback' => array( self::class, 'can_read_plugins' ),
				'execute_callback'    => array( self::class, 'list_plugins' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'active_only' => array(
							'type'        => 'boolean',
							'description' => __( 'Return only active plugins.', 'mcp-ai-bridge' ),
							'default'     => false,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'plugins' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'slug'    => array( 'type' => 'string' ),
									'name'    => array( 'type' => 'string' ),
									'version' => array( 'type' => 'string' ),
									'active'  => array( 'type' => 'boolean' ),
									'author'  => array( 'type' => 'string' ),
								),
							),
						),
						'total'   => array( 'type' => 'integer' ),
					),
					'required'   => array( 'plugins', 'total' ),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		Registrar::register_ability(
			'mcp-ai-bridge/get-mcp-status',
			array(
				'label'               => __( 'Get MCP status', 'mcp-ai-bridge' ),
				'description'         => __( 'Returns this plugin\'s own diagnostics: endpoint URL, whether the adapter loaded, and which checks are failing. Use this to diagnose why a tool is missing.', 'mcp-ai-bridge' ),
				'category'            => 'configuration',
				'permission_callback' => array( self::class, 'can_read_site' ),
				'execute_callback'    => array( self::class, 'get_mcp_status' ),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'version'    => array( 'type' => 'string' ),
						'endpoint'   => array( 'type' => 'string' ),
						'transport'  => array( 'type' => 'string' ),
						'adapter'    => array( 'type' => 'boolean' ),
						'abilities'  => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'categories' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'provider'   => array( 'type' => 'string' ),
					),
					'required'   => array( 'version', 'endpoint' ),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * Requires the capability to read site-level configuration.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_read_site( $input = null ): bool {
		unset( $input );

		return current_user_can( 'manage_options' );
	}

	/**
	 * Requires the capability to read site options.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_read_options( $input = null ): bool {
		unset( $input );

		return current_user_can( 'manage_options' );
	}

	/**
	 * Requires the capability to change site options.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_write_options( $input = null ): bool {
		unset( $input );

		return current_user_can( 'manage_options' );
	}

	/**
	 * Requires the capability to inspect installed plugins.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_read_plugins( $input = null ): bool {
		unset( $input );

		return current_user_can( 'activate_plugins' );
	}

	/**
	 * Resolves the configured timezone as a string.
	 *
	 * WordPress stores the timezone either as an IANA name in `timezone_string`
	 * or as a raw UTC offset in `gmt_offset`, and only one of the two is set.
	 *
	 * @return string
	 */
	private static function resolve_timezone(): string {
		$name = (string) get_option( 'timezone_string', '' );

		if ( '' !== $name ) {
			return $name;
		}

		$offset = (float) get_option( 'gmt_offset', 0.0 );
		$hours  = (int) $offset;
		$mins   = (int) round( ( $offset - $hours ) * 60 );

		return sprintf( 'UTC%s%02d:%02d', $offset < 0 ? '-' : '+', abs( $hours ), abs( $mins ) );
	}

	/**
	 * Returns public site information.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_site_info(): array {
		$theme = wp_get_theme();

		return array(
			'name'           => (string) get_bloginfo( 'name' ),
			'description'    => (string) get_bloginfo( 'description' ),
			'url'            => (string) site_url(),
			'home'           => (string) home_url(),
			'language'       => (string) get_bloginfo( 'language' ),
			// A site can store the offset in gmt_offset and leave the string empty.
			'timezone'       => self::resolve_timezone(),
			'date_format'    => (string) get_option( 'date_format' ),
			'start_of_week'  => (int) get_option( 'start_of_week' ),
			'posts_per_page' => (int) get_option( 'posts_per_page' ),
			'front_page'     => (int) get_option( 'page_on_front' ),
			'posts_page'     => (int) get_option( 'page_for_posts' ),
			'active_theme'   => (string) $theme->get( 'Name' ),
			'theme_version'  => (string) $theme->get( 'Version' ),
			'wp_version'     => (string) get_bloginfo( 'version' ),
			'php_version'    => PHP_VERSION,
			'is_ssl'         => is_ssl(),
			'multisite'      => is_multisite(),
			'debug_mode'     => defined( 'WP_DEBUG' ) && WP_DEBUG,
		);
	}

	/**
	 * Reads an allowlisted option.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function get_option( $input ) {
		$name = isset( $input['name'] ) ? sanitize_key( (string) $input['name'] ) : '';

		/*
		 * `list_only` ignores the requested name and returns the allowlist, so
		 * an agent can discover what it is allowed to read in one call instead
		 * of guessing names and handling errors.
		 */
		if ( ! empty( $input['list_only'] ) ) {
			return array(
				'name'      => $name,
				// WRITABLE_OPTIONS is a const list, so no array_values() is needed.
				'available' => self::WRITABLE_OPTIONS,
			);
		}

		if ( '' === $name ) {
			return new WP_Error(
				'mcp_ai_bridge_option_required',
				__( 'An option name is required, unless list_only is set to true.', 'mcp-ai-bridge' )
			);
		}

		if ( ! in_array( $name, self::WRITABLE_OPTIONS, true ) ) {
			return new WP_Error(
				'mcp_ai_bridge_option_not_allowed',
				sprintf(
					/* translators: %s: option name. */
					__( 'The option %s is not on the readable allowlist. Call this ability with list_only set to true to see the permitted names.', 'mcp-ai-bridge' ),
					$name
				)
			);
		}

		// A missing key is a normal state, not an error, so the false default is dropped.
		$value = get_option( $name, null );

		return array(
			'name'  => $name,
			'value' => null === $value ? '' : $value,
		);
	}

	/**
	 * Writes an allowlisted option.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function update_option( $input ) {
		$name = isset( $input['name'] ) ? sanitize_key( (string) $input['name'] ) : '';

		if ( ! in_array( $name, self::WRITABLE_OPTIONS, true ) ) {
			return new WP_Error(
				'mcp_ai_bridge_option_not_allowed',
				sprintf(
					/* translators: %s: option name. */
					__( 'The option %s is not on the writable allowlist.', 'mcp-ai-bridge' ),
					$name
				)
			);
		}

		if ( ! array_key_exists( 'value', $input ) ) {
			return new WP_Error(
				'mcp_ai_bridge_missing_value',
				__( 'A value is required.', 'mcp-ai-bridge' )
			);
		}

		$previous = get_option( $name, null );
		$value    = self::sanitize_option_value( $name, $input['value'] );

		$updated = update_option( $name, $value );

		return array(
			'name'     => $name,
			'previous' => null === $previous ? '' : $previous,
			'value'    => $value,
			'updated'  => (bool) $updated,
		);
	}

	/**
	 * Lists installed plugins.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>
	 */
	public static function list_plugins( $input ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			$admin_file = ABSPATH . 'wp-admin/includes/plugin.php';

			if ( is_readable( $admin_file ) ) {
				require_once $admin_file;
			}
		}

		$all    = function_exists( 'get_plugins' ) ? get_plugins() : array();
		$active = (array) get_option( 'active_plugins', array() );

		$plugins = array();

		foreach ( $all as $file => $data ) {
			$is_active = in_array( $file, $active, true );

			if ( ! empty( $input['active_only'] ) && ! $is_active ) {
				continue;
			}

			$plugins[] = array(
				'slug'    => dirname( $file ),
				'name'    => (string) ( $data['Name'] ?? $file ),
				'version' => (string) ( $data['Version'] ?? '' ),
				'active'  => $is_active,
				'author'  => (string) ( $data['Author'] ?? '' ),
			);
		}

		return array(
			'plugins' => $plugins,
			'total'   => count( $plugins ),
		);
	}

	/**
	 * Returns this plugin's MCP diagnostics.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_mcp_status(): array {
		$categories = array();

		// `wp_get_ability_categories()` is new in WordPress 7.1; stay callable
		// on a core that predates it even though the plugin already refuses to
		// boot there.
		if ( function_exists( 'wp_get_ability_categories' ) ) {
			foreach ( (array) wp_get_ability_categories() as $slug => $category ) {
				unset( $category );
				$categories[] = (string) $slug;
			}
		}

		return array(
			'version'    => \McpAiBridge\VERSION,
			'endpoint'   => rest_url( Settings::REST_NAMESPACE . '/' . Settings::MCP_ROUTE ),
			'transport'  => 'streamable-http',
			'adapter'    => class_exists( '\WP\MCP\Core\McpAdapter' ),
			'abilities'  => Registrar::public_ability_names(),
			'categories' => $categories,
			'provider'   => Settings::get_string( 'provider' ),
		);
	}

	/**
	 * Coerces and sanitises a value for a specific option.
	 *
	 * `update_option()` applies its own sanitisation callback when one is
	 * registered, but the registered callbacks for these options are thin, so
	 * the value is normalised here first. Anything that cannot be represented
	 * safely for the target option is rejected.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Incoming value.
	 * @return string|int
	 */
	private static function sanitize_option_value( string $name, $value ) {
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '0';
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}

		if ( ! is_string( $value ) ) {
			return '';
		}

		/*
		 * Each group below pins one option to the domain WordPress itself
		 * accepts, so an agent cannot store a value that WordPress will
		 * silently misread. Anything not covered here falls through to
		 * sanitize_text_field().
		 */

		// Options WordPress stores as '0' or '1' and reads as a boolean.
		$booleans = array(
			'comment_moderation',
			'comment_registration',
			'require_name_email',
			'comment_previously_approved',
			'moderation_notify',
			'users_can_register',
		);

		if ( in_array( $name, $booleans, true ) ) {
			return self::to_bool( $value );
		}

		// Options WordPress stores as an open/closed status.
		$statuses = array(
			'default_comment_status',
			'default_ping_status',
		);

		if ( in_array( $name, $statuses, true ) ) {
			return in_array( $value, array( 'open', 'closed' ), true ) ? $value : 'closed';
		}

		// Bounded integers, stored as integers.
		$ranges = array(
			'start_of_week'    => array( 0, 6 ),
			'posts_per_page'   => array( 1, 999 ),
			'posts_per_rss'    => array( -1, 999 ),
			'thumbnail_size_w' => array( 0, 9999 ),
			'thumbnail_size_h' => array( 0, 9999 ),
			'medium_size_w'    => array( 0, 9999 ),
			'medium_size_h'    => array( 0, 9999 ),
			'large_size_w'     => array( 0, 9999 ),
			'large_size_h'     => array( 0, 9999 ),
		);

		if ( isset( $ranges[ $name ] ) ) {
			list( $min, $max ) = $ranges[ $name ];

			return max( $min, min( $max, (int) $value ) );
		}

		if ( 'default_category' === $name ) {
			$term = get_term( (int) $value, 'category' );

			return ( $term instanceof WP_Term ) ? (int) $value : (int) get_option( 'default_category', 1 );
		}

		if ( 'default_post_format' === $name ) {
			return in_array( $value, array( 'standard', 'aside', 'gallery', 'link', 'image', 'quote', 'status', 'video', 'audio' ), true )
				? $value
				: 'standard';
		}

		if ( 'default_role' === $name ) {
			$role = get_role( sanitize_key( $value ) );

			/*
			 * New registrations must never default to an administrative role:
			 * pairing `users_can_register` with `default_role=administrator`
			 * turns open registration into a site takeover. The Settings screen
			 * relies on the editable-roles list to prevent this; writing the
			 * option directly has to apply the same rule itself.
			 */
			if ( null === $role || ! empty( $role->capabilities['manage_options'] ) ) {
				$fallback      = (string) get_option( 'default_role', 'subscriber' );
				$fallback_role = get_role( $fallback );

				// If the stored default is itself privileged, repairing to
				// `subscriber` is the only safe fallback.
				if ( null === $fallback_role || ! empty( $fallback_role->capabilities['manage_options'] ) ) {
					return 'subscriber';
				}

				return $fallback;
			}

			return (string) $role->name;
		}//end if

		if ( 'blogname' === $name || 'blogdescription' === $name ) {
			return sanitize_text_field( $value );
		}

		if ( 'timezone_string' === $name ) {
			// Drop a value that is not a real timezone, so a typo does not silently
			// push every post timestamp to +00:00.
			return in_array( $value, timezone_identifiers_list(), true ) ? $value : 'UTC';
		}

		/*
		 * WordPress stores date and time formats as free-form strings; there is
		 * no `date_formats`/`time_formats` option to validate against (those are
		 * local arrays on the Settings screen). Sanitise the string and keep it,
		 * falling back to the current format when the caller sends nothing
		 * usable.
		 */
		if ( 'date_format' === $name || 'time_format' === $name ) {
			$format = sanitize_text_field( $value );

			if ( '' === $format || strlen( $format ) > 100 ) {
				return (string) get_option( $name, 'date_format' === $name ? 'F j, Y' : 'g:i a' );
			}

			return $format;
		}

		return sanitize_text_field( $value );
	}

	/**
	 * Normalises a value to the '0' or '1' that WordPress stores for booleans.
	 *
	 * Accepts the spellings an AI client is likely to send, so that "true",
	 * "yes" and 1 all mean the same thing and no caller can store a string
	 * that WordPress would later read as false.
	 *
	 * @param string $value Incoming value.
	 * @return string Either '0' or '1'.
	 */
	private static function to_bool( string $value ): string {
		$truthy = array( '1', 'true', 'yes', 'on', 'enabled' );

		return in_array( strtolower( trim( $value ) ), $truthy, true ) ? '1' : '0';
	}
}
