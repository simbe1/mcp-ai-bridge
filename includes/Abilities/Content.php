<?php
/**
 * Content abilities.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Abilities;

use WP_Error;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Read and write abilities for posts, pages and custom post types.
 *
 * ## Deletion is trashed by default
 *
 * A model that can permanently delete content is a model that can empty a site
 * after a single misinterpreted instruction. `force` is therefore required to
 * bypass the trash, and the schema says so, so an agent reading the tool
 * description sees the distinction before it acts rather than after.
 */
final class Content {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		Registrar::register_ability(
			'mcp-ai-bridge/list-posts',
			array(
				'label'               => __( 'List posts', 'mcp-ai-bridge' ),
				'description'         => __( 'Lists published posts or pages, optionally filtered by post type, search term, author or category.', 'mcp-ai-bridge' ),
				'category'            => 'content',
				'permission_callback' => array( self::class, 'can_read' ),
				'execute_callback'    => array( self::class, 'list_posts' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_type'      => array(
							'type'        => 'string',
							'description' => __( 'Post type to list. Defaults to post.', 'mcp-ai-bridge' ),
							'default'     => 'post',
						),
						'search'         => array(
							'type'        => 'string',
							'description' => __( 'Search term matched against post titles and content.', 'mcp-ai-bridge' ),
						),
						'per_page'       => array(
							'type'        => 'integer',
							'description' => __( 'Maximum number of posts to return.', 'mcp-ai-bridge' ),
							'default'     => 10,
							'minimum'     => 1,
							'maximum'     => 100,
						),
						'page'           => array(
							'type'        => 'integer',
							'description' => __( 'Page of results to return.', 'mcp-ai-bridge' ),
							'default'     => 1,
							'minimum'     => 1,
						),
						'include_drafts' => array(
							'type'        => 'boolean',
							'description' => __( 'Include drafts and pending posts the current user can edit.', 'mcp-ai-bridge' ),
							'default'     => false,
						),
						'author'         => array(
							'type'        => 'integer',
							'description' => __( 'Only return posts written by this user ID.', 'mcp-ai-bridge' ),
						),
						'category'       => array(
							'type'        => 'array',
							'description' => __( 'Only return posts in these category slugs.', 'mcp-ai-bridge' ),
							'items'       => array( 'type' => 'string' ),
						),
						'post_tag'       => array(
							'type'        => 'array',
							'description' => __( 'Only return posts with these tag slugs.', 'mcp-ai-bridge' ),
							'items'       => array( 'type' => 'string' ),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'posts' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'       => array( 'type' => 'integer' ),
									'title'    => array( 'type' => 'string' ),
									'slug'     => array( 'type' => 'string' ),
									'status'   => array( 'type' => 'string' ),
									'type'     => array( 'type' => 'string' ),
									'link'     => array( 'type' => 'string' ),
									'modified' => array( 'type' => 'string' ),
								),
							),
						),
						'total' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'posts', 'total' ),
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
			'mcp-ai-bridge/get-post',
			array(
				'label'               => __( 'Get post', 'mcp-ai-bridge' ),
				'description'         => __( 'Returns a single post or page, including its rendered content.', 'mcp-ai-bridge' ),
				'category'            => 'content',
				'permission_callback' => array( self::class, 'can_read' ),
				'execute_callback'    => array( self::class, 'get_post' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'          => array(
							'type'        => 'integer',
							'description' => __( 'Post ID.', 'mcp-ai-bridge' ),
						),
						'post_type'   => array(
							'type'        => 'string',
							'description' => __( 'Post type the ID belongs to. Usually safe to omit.', 'mcp-ai-bridge' ),
						),
						'raw_content' => array(
							'type'        => 'boolean',
							'description' => __( 'Return the stored post_content instead of the rendered content.', 'mcp-ai-bridge' ),
							'default'     => false,
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'       => array( 'type' => 'integer' ),
						'title'    => array( 'type' => 'string' ),
						'slug'     => array( 'type' => 'string' ),
						'status'   => array( 'type' => 'string' ),
						'type'     => array( 'type' => 'string' ),
						'author'   => array( 'type' => 'integer' ),
						'date'     => array( 'type' => 'string' ),
						'modified' => array( 'type' => 'string' ),
						'content'  => array( 'type' => 'string' ),
						'excerpt'  => array( 'type' => 'string' ),
						'link'     => array( 'type' => 'string' ),
					),
					'required'   => array( 'id', 'title' ),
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
			'mcp-ai-bridge/create-post',
			array(
				'label'               => __( 'Create post', 'mcp-ai-bridge' ),
				'description'         => __( 'Creates a new post or page, optionally as a draft.', 'mcp-ai-bridge' ),
				'category'            => 'content',
				'permission_callback' => array( self::class, 'can_create' ),
				'execute_callback'    => array( self::class, 'create_post' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'title'      => array(
							'type'        => 'string',
							'description' => __( 'Post title.', 'mcp-ai-bridge' ),
						),
						'content'    => array(
							'type'        => 'string',
							'description' => __( 'Post content. Supports standard block markup.', 'mcp-ai-bridge' ),
						),
						'post_type'  => array(
							'type'        => 'string',
							'description' => __( 'Post type to create.', 'mcp-ai-bridge' ),
							'default'     => 'post',
						),
						'status'     => array(
							'type'        => 'string',
							'description' => __( 'Publication status. Use draft to avoid publishing immediately.', 'mcp-ai-bridge' ),
							'default'     => 'draft',
							'enum'        => array( 'draft', 'publish', 'pending', 'private' ),
						),
						'author'     => array(
							'type'        => 'integer',
							'description' => __( 'Author user ID. Defaults to the current user.', 'mcp-ai-bridge' ),
						),
						'categories' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Category slugs to assign.', 'mcp-ai-bridge' ),
						),
						'tags'       => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Tag slugs to assign.', 'mcp-ai-bridge' ),
						),
						'excerpt'    => array(
							'type'        => 'string',
							'description' => __( 'Post excerpt.', 'mcp-ai-bridge' ),
						),
					),
					'required'             => array( 'title' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'     => array( 'type' => 'integer' ),
						'link'   => array( 'type' => 'string' ),
						'status' => array( 'type' => 'string' ),
					),
					'required'   => array( 'id' ),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		Registrar::register_ability(
			'mcp-ai-bridge/update-post',
			array(
				'label'               => __( 'Update post', 'mcp-ai-bridge' ),
				'description'         => __( 'Updates an existing post or page. Only the supplied fields are changed.', 'mcp-ai-bridge' ),
				'category'            => 'content',
				'permission_callback' => array( self::class, 'can_edit_post' ),
				'execute_callback'    => array( self::class, 'update_post' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'        => array(
							'type'        => 'integer',
							'description' => __( 'Post ID to update.', 'mcp-ai-bridge' ),
						),
						'post_type' => array(
							'type'        => 'string',
							'description' => __( 'Post type the ID belongs to. Usually safe to omit.', 'mcp-ai-bridge' ),
						),
						'title'     => array( 'type' => 'string' ),
						'content'   => array( 'type' => 'string' ),
						'excerpt'   => array( 'type' => 'string' ),
						'status'    => array(
							'type' => 'string',
							'enum' => array( 'draft', 'publish', 'pending', 'private' ),
						),
						'slug'      => array( 'type' => 'string' ),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'     => array( 'type' => 'integer' ),
						'link'   => array( 'type' => 'string' ),
						'status' => array( 'type' => 'string' ),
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

		Registrar::register_ability(
			'mcp-ai-bridge/delete-post',
			array(
				'label'               => __( 'Delete post', 'mcp-ai-bridge' ),
				'description'         => __( 'Moves a post to the trash, or permanently deletes it when force is true. Prefer leaving force false so the content can be restored.', 'mcp-ai-bridge' ),
				'category'            => 'content',
				'permission_callback' => array( self::class, 'can_delete_post' ),
				'execute_callback'    => array( self::class, 'delete_post' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'        => array(
							'type'        => 'integer',
							'description' => __( 'Post ID to delete.', 'mcp-ai-bridge' ),
						),
						'post_type' => array(
							'type'        => 'string',
							'description' => __( 'Post type the ID belongs to. Usually safe to omit.', 'mcp-ai-bridge' ),
						),
						'force'     => array(
							'type'        => 'boolean',
							'description' => __( 'Permanently delete instead of moving to the trash. This cannot be undone.', 'mcp-ai-bridge' ),
							'default'     => false,
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => 'integer' ),
						'deleted' => array( 'type' => 'boolean' ),
						'forced'  => array( 'type' => 'boolean' ),
					),
					'required'   => array( 'id', 'deleted' ),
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
	}

	/**
	 * Requires read access to the requested post.
	 *
	 * A single object is checked against WordPress's own post-visibility rules
	 * via the `read_post` meta capability, which is what keeps a caller from
	 * reading a private post or someone else's draft by guessing its ID. A
	 * collection only needs read access to the post type as a whole.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_read( $input = null ): bool {
		$post_type = self::post_type_from_input( $input );

		if ( ! post_type_exists( $post_type ) ) {
			return false;
		}

		if ( isset( $input['id'] ) && (int) $input['id'] > 0 ) {
			$post = self::post_from_input( $input );

			return null !== $post && current_user_can( 'read_post', $post->ID );
		}

		return current_user_can( 'read' )
			&& current_user_can( self::meta_cap_for_post_type( $post_type ) );
	}

	/**
	 * Requires permission to publish content of the requested type.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_create( $input = null ): bool {
		$post_type = self::post_type_from_input( $input );

		if ( ! post_type_exists( $post_type ) ) {
			return false;
		}

		$object = get_post_type_object( $post_type );

		if ( null === $object ) {
			return false;
		}

		return current_user_can( $object->cap->create_posts ?? 'edit_posts' );
	}

	/**
	 * Requires edit permission on the specific post.
	 *
	 * Maps the meta capability onto the concrete post, so an author editing
	 * their own post is allowed while editing someone else's is not.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_edit_post( $input = null ): bool {
		$post = self::post_from_input( $input );

		return null !== $post && current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Requires delete permission on the specific post.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_delete_post( $input = null ): bool {
		$post = self::post_from_input( $input );

		return null !== $post && current_user_can( 'delete_post', $post->ID );
	}

	/**
	 * Lists posts.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function list_posts( $input ) {
		$post_type = self::post_type_from_input( $input );

		if ( ! post_type_exists( $post_type ) ) {
			return new WP_Error(
				'mcp_ai_bridge_invalid_post_type',
				sprintf(
					/* translators: %s: post type name. */
					__( 'Unknown post type: %s', 'mcp-ai-bridge' ),
					$post_type
				)
			);
		}

		$per_page = isset( $input['per_page'] ) ? (int) $input['per_page'] : 10;
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;

		$query = array(
			'post_type'           => $post_type,
			'post_status'         => 'publish',
			'posts_per_page'      => min( 100, max( 1, $per_page ) ),
			'paged'               => $page,
			'orderby'             => 'modified',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
		);

		if ( ! empty( $input['search'] ) ) {
			$query['s'] = sanitize_text_field( (string) $input['search'] );
		}

		if ( ! empty( $input['include_drafts'] ) ) {
			$query['post_status'] = array( 'publish', 'draft', 'pending', 'future' );

			/*
			 * Unpublished content is only listed site-wide for a user who may
			 * edit other people's posts and read private ones. Everyone else
			 * gets their own unpublished content only; without the author
			 * filter, `draft` and `pending` would expose every draft on the
			 * site to any contributor.
			 */
			if ( current_user_can( self::edit_others_cap_for_post_type( $post_type ) )
				&& current_user_can( 'read_private_posts' ) ) {
				$query['post_status'][] = 'private';
			} else {
				$query['author'] = get_current_user_id();
			}
		}

		$query = self::apply_query_filters( $query, $input, $post_type );

		/*
		 * A WP_Query rather than get_posts(): only the query object carries
		 * found_posts, so the reported total is the number of matches across all
		 * pages and not just the size of the current page.
		 */
		$found = new WP_Query( $query );

		$results = array();

		foreach ( $found->posts as $post ) {
			$results[] = array(
				'id'       => $post->ID,
				'title'    => (string) get_the_title( $post ),
				'slug'     => $post->post_name,
				'status'   => $post->post_status,
				'type'     => $post->post_type,
				'link'     => (string) get_permalink( $post ),
				'modified' => (string) get_post_modified_time( 'c', true, $post ),
			);
		}

		return array(
			'posts' => $results,
			'total' => (int) $found->found_posts,
		);
	}

	/**
	 * Returns a single post.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function get_post( $input ) {
		$post = self::post_from_input( $input );

		if ( null === $post ) {
			return new WP_Error(
				'mcp_ai_bridge_not_found',
				__( 'No post was found with that ID and post type.', 'mcp-ai-bridge' )
			);
		}

		$raw = ! empty( $input['raw_content'] );

		return array(
			'id'       => $post->ID,
			'title'    => (string) get_the_title( $post ),
			'slug'     => $post->post_name,
			'status'   => $post->post_status,
			'type'     => $post->post_type,
			'author'   => (int) $post->post_author,
			'date'     => (string) get_post_time( 'c', true, $post ),
			'modified' => (string) get_post_modified_time( 'c', true, $post ),
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core content filter.
			'content'  => $raw ? (string) $post->post_content : (string) apply_filters( 'the_content', $post->post_content ),
			'excerpt'  => (string) $post->post_excerpt,
			'link'     => (string) get_permalink( $post ),
		);
	}

	/**
	 * Creates a post.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function create_post( $input ) {
		$post_type = self::post_type_from_input( $input );
		$title     = isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '';

		if ( '' === $title ) {
			return new WP_Error(
				'mcp_ai_bridge_missing_title',
				__( 'A title is required to create a post.', 'mcp-ai-bridge' )
			);
		}

		$status = self::status_from_input( $input, 'draft' );

		/*
		 * `wp_insert_post()` does not enforce publication capabilities. Without
		 * this check a Contributor — who has `edit_posts` and no `publish_posts`
		 * — could publish or make posts private through the MCP endpoint, which
		 * wp-admin does not allow.
		 */
		if ( ! self::can_use_status( $post_type, $status ) ) {
			return self::status_not_allowed_error( $post_type, $status );
		}

		$postarr = array(
			'post_title'   => $title,
			'post_content' => isset( $input['content'] ) ? (string) $input['content'] : '',
			'post_type'    => $post_type,
			'post_status'  => $status,
			'post_excerpt' => isset( $input['excerpt'] ) ? (string) $input['excerpt'] : '',
		);

		$author = isset( $input['author'] ) ? (int) $input['author'] : get_current_user_id();

		// Never let a caller assign authorship to someone they cannot edit.
		if ( $author > 0 && get_current_user_id() !== $author ) {
			if ( ! current_user_can( 'edit_users' ) ) {
				return new WP_Error(
					'mcp_ai_bridge_cannot_assign_author',
					__( 'You do not have permission to assign another user as the author.', 'mcp-ai-bridge' )
				);
			}

			$postarr['post_author'] = $author;
		}

		$post_id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		self::assign_terms( $post_id, $input, $post_type );

		return array(
			'id'     => (int) $post_id,
			'link'   => (string) get_permalink( $post_id ),
			'status' => (string) get_post_status( $post_id ),
		);
	}

	/**
	 * Updates a post.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function update_post( $input ) {
		$post = self::post_from_input( $input );

		if ( null === $post ) {
			return new WP_Error(
				'mcp_ai_bridge_not_found',
				__( 'No post was found with that ID.', 'mcp-ai-bridge' )
			);
		}

		$postarr = array( 'ID' => $post->ID );

		foreach ( array( 'title', 'content', 'excerpt', 'slug', 'status' ) as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}

			$postarr[ 'post_' . $field ] = match ( $field ) {
				'title'   => sanitize_text_field( (string) $input[ $field ] ),
				'slug'    => sanitize_title( (string) $input[ $field ] ),
				'status'  => self::status_from_input( $input, (string) $post->post_status ),
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Block content requires wp_slash() below.
				default   => (string) $input[ $field ],
			};
		}

		// As in create_post(): a status change to publish or private needs the
		// publish capability for the post's real type, not just `edit_post`.
		if ( isset( $postarr['post_status'] ) && ! self::can_use_status( $post->post_type, (string) $postarr['post_status'] ) ) {
			return self::status_not_allowed_error( $post->post_type, (string) $postarr['post_status'] );
		}

		$post_id = wp_update_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		return array(
			'id'     => (int) $post_id,
			'link'   => (string) get_permalink( $post_id ),
			'status' => (string) get_post_status( $post_id ),
		);
	}

	/**
	 * Deletes a post, trashing it unless `force` is set.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function delete_post( $input ) {
		$post = self::post_from_input( $input );

		if ( null === $post ) {
			return new WP_Error(
				'mcp_ai_bridge_not_found',
				__( 'No post was found with that ID.', 'mcp-ai-bridge' )
			);
		}

		$force = ! empty( $input['force'] );

		/*
		 * `wp_delete_post()` skips the trash when $force is true, and also when
		 * the post is already in the trash. Passing force=false on an already
		 * trashed post therefore returns WP_Error, which is surfaced rather
		 * than swallowed.
		 */
		$deleted = wp_delete_post( $post->ID, $force );

		if ( ! $deleted ) {
			return new WP_Error(
				'mcp_ai_bridge_delete_failed',
				__( 'WordPress refused to delete the post.', 'mcp-ai-bridge' )
			);
		}

		return array(
			'id'      => (int) $post->ID,
			'deleted' => true,
			'forced'  => $force,
		);
	}

	/**
	 * Applies taxonomy and author filters that are valid for a post type.
	 *
	 * Taxonomy names are validated against the post type's registered
	 * taxonomies, so a caller cannot attach a term to a taxonomy the post type
	 * does not support.
	 *
	 * @param array<string,mixed> $query     Accumulated query arguments.
	 * @param array<string,mixed> $input     Ability input.
	 * @param string              $post_type Post type being queried.
	 * @return array<string,mixed>
	 */
	private static function apply_query_filters( array $query, array $input, string $post_type ): array {
		$object = get_post_type_object( $post_type );

		if ( null === $object ) {
			return $query;
		}

		// `$taxonomies` is a non-nullable array<string> on WP_Post_Type.
		$supported = array_keys( $object->taxonomies );

		foreach ( $supported as $taxonomy ) {
			if ( empty( $input[ $taxonomy ] ) ) {
				continue;
			}

			$values = array_filter( array_map( 'sanitize_title', (array) $input[ $taxonomy ] ) );

			if ( array() === $values ) {
				continue;
			}

			$query[ $taxonomy ] = $values;
		}

		if ( ! empty( $input['author'] ) ) {
			$query['author__in'] = array( (int) $input['author'] );
		}

		return $query;
	}

	/**
	 * Assigns category and tag slugs to a post.
	 *
	 * @param int                 $post_id   Post to assign terms to.
	 * @param array<string,mixed> $input     Ability input.
	 * @param string              $post_type Post type of the post.
	 * @return void
	 */
	private static function assign_terms( int $post_id, array $input, string $post_type ): void {
		$object = get_post_type_object( $post_type );

		if ( null === $object ) {
			return;
		}

		// `$taxonomies` is a non-nullable array<string> on WP_Post_Type.
		$supported = $object->taxonomies;

		foreach ( array(
			'category' => 'category',
			'post_tag' => 'tags',
		) as $taxonomy => $input_key ) {
			if ( ! isset( $supported[ $taxonomy ] ) || empty( $input[ $input_key ] ) ) {
				continue;
			}

			$slugs = array_filter( array_map( 'sanitize_title', (array) $input[ $input_key ] ) );

			if ( array() === $slugs ) {
				continue;
			}

			wp_set_object_terms( $post_id, $slugs, $taxonomy, false );
		}
	}

	/**
	 * Resolves the post type from ability input.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	private static function post_type_from_input( $input ): string {
		$post_type = isset( $input['post_type'] ) ? sanitize_key( (string) $input['post_type'] ) : 'post';

		return '' !== $post_type ? $post_type : 'post';
	}

	/**
	 * Resolves a post-status value, constrained to the schema's enum.
	 *
	 * @param array<string,mixed>|null $input          Ability input.
	 * @param string                   $default_status Fallback status.
	 */
	private static function status_from_input( $input, string $default_status ): string {
		$allowed = array( 'draft', 'publish', 'pending', 'private' );
		$status  = isset( $input['status'] ) ? sanitize_key( (string) $input['status'] ) : $default_status;

		return in_array( $status, $allowed, true ) ? $status : 'draft';
	}

	/**
	 * Whether the current user may set a post status that exposes content.
	 *
	 * Draft and pending are reachable with `edit_posts`; publish and private
	 * additionally require the post type's publish capability. WordPress's own
	 * REST controller enforces this, and `wp_insert_post()` does not, so it has
	 * to be checked explicitly here.
	 *
	 * @param string $post_type Post type being written.
	 * @param string $status    Requested post status.
	 */
	private static function can_use_status( string $post_type, string $status ): bool {
		if ( 'publish' !== $status && 'private' !== $status ) {
			return true;
		}

		$object = get_post_type_object( $post_type );

		if ( null === $object ) {
			return false;
		}

		return current_user_can( (string) ( $object->cap->publish_posts ?? 'publish_posts' ) );
	}

	/**
	 * Builds the error returned when a status needs a capability the caller lacks.
	 *
	 * @param string $post_type Post type being written.
	 * @param string $status    Requested post status.
	 */
	private static function status_not_allowed_error( string $post_type, string $status ): WP_Error {
		return new WP_Error(
			'mcp_ai_bridge_cannot_publish',
			sprintf(
				/* translators: 1: post type slug, 2: requested post status. */
				__( 'Setting %1$s content to %2$s requires the publish capability for that post type.', 'mcp-ai-bridge' ),
				$post_type,
				$status
			)
		);
	}

	/**
	 * Loads the post referenced by the input.
	 *
	 * Only the ID is trusted; the resolved post is fetched from the database, so
	 * the caller cannot substitute an arbitrary post type or status. Whether the
	 * caller may act on that post is decided by the meta capability checks in
	 * the permission callbacks, which are keyed to the post's real type.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 * @return \WP_Post|null
	 */
	private static function post_from_input( $input ): ?\WP_Post {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;

		if ( $id <= 0 ) {
			return null;
		}

		$post = get_post( $id );

		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		return $post;
	}

	/**
	 * Returns the meta capability used to read a post type.
	 *
	 * This is the type-level read capability, not `read_private_posts`: the
	 * latter describes access to a single post's `private` status, which is
	 * enforced per object by `read_post` instead. Using it as a type gate would
	 * deny every author access to their own published content.
	 *
	 * @param string $post_type Post type name.
	 */
	private static function meta_cap_for_post_type( string $post_type ): string {
		$object = get_post_type_object( $post_type );

		return (string) ( $object->cap->read ?? 'read' );
	}

	/**
	 * Returns the capability required to edit other users' content of a type.
	 *
	 * @param string $post_type Post type name.
	 */
	private static function edit_others_cap_for_post_type( string $post_type ): string {
		$object = get_post_type_object( $post_type );

		return (string) ( $object->cap->edit_others_posts ?? 'edit_others_posts' );
	}
}
