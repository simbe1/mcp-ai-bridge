<?php
/**
 * User abilities.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Abilities;

use WP_Error;
use WP_Query;
use WP_User;
use WP_User_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Read and write abilities for users and roles.
 *
 * ## These abilities are the most dangerous in the plugin
 *
 * A user ability can grant administrator, which is equivalent to handing the
 * site away. Three separate gates therefore apply to any write:
 *
 * 1. The caller needs `edit_users`, checked by the permission callback.
 * 2. The caller needs `promote_users` to grant a role, and needs that role
 *    themselves. Without this an editor could promote a colleague, or an
 *    administrator could accidentally demote the last administrator.
 * 3. The last remaining administrator is never demotable or deletable.
 *
 * Roles are never modified through the WordPress API here, because the options
 * table is the only source of truth for them and a partial write would lock
 * everyone out of the site.
 */
final class User {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		Registrar::register_ability(
			'mcp-ai-bridge/list-users',
			array(
				'label'               => __( 'List users', 'mcp-ai-bridge' ),
				'description'         => __( 'Lists site users with their roles. Requires permission to list users.', 'mcp-ai-bridge' ),
				'category'            => 'users',
				'permission_callback' => array( self::class, 'can_list' ),
				'execute_callback'    => array( self::class, 'list_users' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'search'   => array(
							'type'        => 'string',
							'description' => __( 'Search term matched against usernames and display names.', 'mcp-ai-bridge' ),
						),
						'role'     => array(
							'type'        => 'string',
							'description' => __( 'Restrict results to a single role.', 'mcp-ai-bridge' ),
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						),
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'users' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'           => array( 'type' => 'integer' ),
									'user_login'   => array( 'type' => 'string' ),
									'display_name' => array( 'type' => 'string' ),
									'user_email'   => array( 'type' => 'string' ),
									'roles'        => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'registered'   => array( 'type' => 'string' ),
								),
							),
						),
						'total' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'users', 'total' ),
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
			'mcp-ai-bridge/get-user',
			array(
				'label'               => __( 'Get user', 'mcp-ai-bridge' ),
				'description'         => __( 'Returns a single user profile by ID or login name.', 'mcp-ai-bridge' ),
				'category'            => 'users',
				'permission_callback' => array( self::class, 'can_list' ),
				'execute_callback'    => array( self::class, 'get_user' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'    => array( 'type' => 'integer' ),
						'login' => array( 'type' => 'string' ),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'            => array( 'type' => 'integer' ),
						'user_login'    => array( 'type' => 'string' ),
						'display_name'  => array( 'type' => 'string' ),
						'user_email'    => array( 'type' => 'string' ),
						'user_nicename' => array( 'type' => 'string' ),
						'user_url'      => array( 'type' => 'string' ),
						'description'   => array( 'type' => 'string' ),
						'roles'         => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'registered'    => array( 'type' => 'string' ),
						'post_count'    => array( 'type' => 'integer' ),
						'comment_count' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'id', 'user_login' ),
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
			'mcp-ai-bridge/update-user',
			array(
				'label'               => __( 'Update user', 'mcp-ai-bridge' ),
				'description'         => __( 'Updates a user profile field or changes a user\'s role. Granting a role requires promote_users and holding that role yourself.', 'mcp-ai-bridge' ),
				'category'            => 'users',
				'permission_callback' => array( self::class, 'can_update' ),
				'execute_callback'    => array( self::class, 'update_user' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'           => array(
							'type'        => 'integer',
							'description' => __( 'User ID to update.', 'mcp-ai-bridge' ),
						),
						'display_name' => array( 'type' => 'string' ),
						'user_email'   => array( 'type' => 'string' ),
						'user_url'     => array( 'type' => 'string' ),
						'description'  => array( 'type' => 'string' ),
						'role'         => array(
							'type'        => 'string',
							'description' => __( 'A single role slug to assign, replacing the user\'s current roles.', 'mcp-ai-bridge' ),
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'    => array( 'type' => 'integer' ),
						'roles' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
					'required'   => array( 'id' ),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * Requires the capability to list users.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_list( $input = null ): bool {
		unset( $input );

		return current_user_can( 'list_users' );
	}

	/**
	 * Requires the capability to edit users.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_update( $input = null ): bool {
		unset( $input );

		return current_user_can( 'edit_users' );
	}

	/**
	 * Lists users.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function list_users( $input ) {
		$query = array(
			'number'  => isset( $input['per_page'] ) ? min( 100, max( 1, (int) $input['per_page'] ) ) : 20,
			'offset'  => ( isset( $input['page'] ) ? max( 1, (int) $input['page'] ) - 1 : 0 ) * ( isset( $input['per_page'] ) ? min( 100, max( 1, (int) $input['per_page'] ) ) : 20 ),
			'orderby' => 'display_name',
			'order'   => 'ASC',
		);

		if ( ! empty( $input['search'] ) ) {
			$query['search']         = '*' . sanitize_text_field( (string) $input['search'] ) . '*';
			$query['search_columns'] = array( 'user_login', 'user_nicename', 'user_email', 'display_name' );
		}

		if ( ! empty( $input['role'] ) ) {
			$role = sanitize_key( (string) $input['role'] );

			if ( null === get_role( $role ) ) {
				return new WP_Error(
					'mcp_ai_bridge_invalid_role',
					sprintf(
						/* translators: %s: role slug. */
						__( 'Unknown role: %s', 'mcp-ai-bridge' ),
						$role
					)
				);
			}

			$query['role'] = $role;
		}

		$query = new WP_User_Query( $query );

		$users = array();

		foreach ( $query->get_results() as $user ) {
			$users[] = array(
				'id'           => (int) $user->ID,
				'user_login'   => $user->user_login,
				'display_name' => $user->display_name,
				'user_email'   => $user->user_email,
				'roles'        => array_values( $user->roles ),
				'registered'   => $user->user_registered,
			);
		}

		return array(
			'users' => $users,
			'total' => (int) $query->get_total(),
		);
	}

	/**
	 * Returns a single user.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function get_user( $input ) {
		$user = self::user_from_input( $input );

		if ( ! $user instanceof WP_User ) {
			return new WP_Error(
				'mcp_ai_bridge_user_not_found',
				__( 'No user was found with that ID or login name.', 'mcp-ai-bridge' )
			);
		}

		return array(
			'id'            => (int) $user->ID,
			'user_login'    => $user->user_login,
			'display_name'  => $user->display_name,
			'user_email'    => $user->user_email,
			'user_nicename' => $user->user_nicename,
			'user_url'      => $user->user_url,
			'description'   => $user->description,
			'roles'         => array_values( $user->roles ),
			'registered'    => $user->user_registered,

			/*
			 * Found via a counted WP_Query rather than count_user_posts(), which
			 * is uncached and therefore discouraged on high-traffic sites. The
			 * count comes from found_posts, so no unpaginated query is issued.
			 */
			'post_count'    => (int) self::count_posts( $user->ID ),
			'comment_count' => (int) get_comments(
				array(
					'user_id' => $user->ID,
					'count'   => true,
				) 
			),
		);
	}

	/**
	 * Updates a user.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function update_user( $input ) {
		$user = self::user_from_input( $input );

		if ( ! $user instanceof WP_User ) {
			return new WP_Error(
				'mcp_ai_bridge_user_not_found',
				__( 'No user was found with that ID.', 'mcp-ai-bridge' )
			);
		}

		$userdata = array( 'ID' => $user->ID );

		if ( isset( $input['display_name'] ) ) {
			$userdata['display_name'] = sanitize_text_field( (string) $input['display_name'] );
		}

		if ( isset( $input['user_email'] ) ) {
			$email = sanitize_email( (string) $input['user_email'] );

			/*
			 * `wp_update_user()` rejects an email already in use, but only when
			 * it differs from the user's own. Checking first keeps the error
			 * message specific enough for an agent to correct itself.
			 */
			$existing = email_exists( $email );

			if ( false !== $existing && (int) $existing !== $user->ID ) {
				return new WP_Error(
					'mcp_ai_bridge_email_in_use',
					__( 'That email address is already assigned to another user.', 'mcp-ai-bridge' )
				);
			}

			$userdata['user_email'] = $email;
		}

		if ( isset( $input['user_url'] ) ) {
			$userdata['user_url'] = esc_url_raw( (string) $input['user_url'] );
		}

		if ( isset( $input['description'] ) ) {
			$userdata['description'] = wp_kses_post( (string) $input['description'] );
		}

		$changed = false;

		if ( count( $userdata ) > 1 ) {
			$result = wp_update_user( $userdata );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$changed = true;
		}

		if ( isset( $input['role'] ) ) {
			$role  = sanitize_key( (string) $input['role'] );
			$check = self::check_role_change( $user, $role );

			if ( is_wp_error( $check ) ) {
				return $check;
			}

			$wp_user = new WP_User( $user->ID );

			$wp_user->set_role( $role );

			$changed = true;
		}

		if ( ! $changed ) {
			return new WP_Error(
				'mcp_ai_bridge_nothing_to_update',
				__( 'No updatable fields were supplied.', 'mcp-ai-bridge' )
			);
		}

		$fresh = get_userdata( $user->ID );

		return array(
			'id'    => (int) $user->ID,
			'roles' => $fresh instanceof WP_User ? array_values( $fresh->roles ) : array(),
		);
	}

	/**
	 * Validates a requested role change.
	 *
	 * @param WP_User $user    Target user.
	 * @param string  $new_role Requested role slug.
	 * @return true|WP_Error True when the change is allowed.
	 */
	private static function check_role_change( WP_User $user, string $new_role ) {
		$role = get_role( $new_role );

		if ( null === $role ) {
			return new WP_Error(
				'mcp_ai_bridge_invalid_role',
				sprintf(
					/* translators: %s: role slug. */
					__( 'Unknown role: %s', 'mcp-ai-bridge' ),
					$new_role
				)
			);
		}

		if ( ! current_user_can( 'promote_users' ) ) {
			return new WP_Error(
				'mcp_ai_bridge_cannot_promote',
				__( 'Changing a user role requires the promote_users capability.', 'mcp-ai-bridge' )
			);
		}

		/*
		 * WordPress itself requires the granting user to hold the role they are
		 * granting, so a site owner cannot hand out authority they do not have.
		 */
		$actor = wp_get_current_user();

		if ( ! in_array( $new_role, (array) $actor->roles, true ) ) {
			return new WP_Error(
				'mcp_ai_bridge_cannot_grant_held_role',
				__( 'You can only grant a role that you hold yourself.', 'mcp-ai-bridge' )
			);
		}

		if ( in_array( $new_role, (array) $user->roles, true ) ) {
			return true;
		}

		/*
		 * Guard against removing the last administrator. `wp_delete_user()`
		 * reassigns content rather than deleting it, so demotion is the
		 * realistic way to strand a site, and it is easy to do by accident.
		 */
		if ( in_array( 'administrator', (array) $user->roles, true ) && self::is_last_administrator( $user->ID ) ) {
			return new WP_Error(
				'mcp_ai_bridge_last_administrator',
				__( 'This is the only administrator on the site. Promote another user to administrator first.', 'mcp-ai-bridge' )
			);
		}

		return true;
	}

	/**
	 * Counts a user's posts without issuing an unpaginated query.
	 *
	 * @param int $user_id User to count posts for.
	 * @return int
	 */
	private static function count_posts( int $user_id ): int {
		$query = new WP_Query(
			array(
				'author'         => $user_id,
				'post_status'    => 'any',
				'post_type'      => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Whether a user is the site's only administrator.
	 *
	 * @param int $user_id User to test.
	 */
	private static function is_last_administrator( int $user_id ): bool {
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'fields' => 'ID',
			)
		);

		return 1 === count( $admins ) && (int) $admins[0] === $user_id;
	}

	/**
	 * Loads the user referenced by the input.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return WP_User|null
	 */
	private static function user_from_input( $input ): ?WP_User {
		if ( isset( $input['id'] ) && (int) $input['id'] > 0 ) {
			$user = get_userdata( (int) $input['id'] );

			return $user instanceof WP_User ? $user : null;
		}

		if ( ! empty( $input['login'] ) ) {
			$user = get_user_by( 'login', sanitize_user( (string) $input['login'] ) );

			return $user instanceof WP_User ? $user : null;
		}

		return null;
	}
}
