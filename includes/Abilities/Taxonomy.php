<?php
/**
 * Taxonomy abilities.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Abilities;

use WP_Error;
use WP_Taxonomy;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Read and write abilities for taxonomy terms.
 *
 * ## Hierarchical taxonomies and the default-term trap
 *
 * `wp_insert_term()` creates a term as a child of whatever parent it is given,
 * and `$args['parent'] = 0` is indistinguishable from "not specified" in the
 * arguments array. `wp_set_object_terms()` therefore has a habit of silently
 * re-parenting the default category or the default post tag when an assignment
 * is made without an explicit parent. Term creation here never sends a parent
 * unless the caller asked for one, and existing terms are resolved by slug
 * first so a repeat call updates rather than duplicates.
 */
final class Taxonomy {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		Registrar::register_ability(
			'mcp-ai-bridge/list-terms',
			array(
				'label'               => __( 'List terms', 'mcp-ai-bridge' ),
				'description'         => __( 'Lists the terms of a taxonomy, such as categories or tags.', 'mcp-ai-bridge' ),
				'category'            => 'taxonomy',
				'permission_callback' => array( self::class, 'can_read' ),
				'execute_callback'    => array( self::class, 'list_terms' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'taxonomy'   => array(
							'type'        => 'string',
							'description' => __( 'Taxonomy to list, for example category or post_tag.', 'mcp-ai-bridge' ),
							'default'     => 'category',
						),
						'hide_empty' => array(
							'type'        => 'boolean',
							'description' => __( 'Omit terms that are not assigned to any post.', 'mcp-ai-bridge' ),
							'default'     => true,
						),
						'search'     => array( 'type' => 'string' ),
						'per_page'   => array(
							'type'    => 'integer',
							'default' => 50,
							'minimum' => 1,
							'maximum' => 200,
						),
						'page'       => array(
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
						'terms' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'       => array( 'type' => 'integer' ),
									'name'     => array( 'type' => 'string' ),
									'slug'     => array( 'type' => 'string' ),
									'count'    => array( 'type' => 'integer' ),
									'parent'   => array( 'type' => 'integer' ),
									'taxonomy' => array( 'type' => 'string' ),
									'link'     => array( 'type' => 'string' ),
								),
							),
						),
						'total' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'terms', 'total' ),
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
			'mcp-ai-bridge/create-term',
			array(
				'label'               => __( 'Create term', 'mcp-ai-bridge' ),
				'description'         => __( 'Creates a category, tag or other taxonomy term. If the slug already exists it is updated instead of duplicated.', 'mcp-ai-bridge' ),
				'category'            => 'taxonomy',
				'permission_callback' => array( self::class, 'can_manage' ),
				'execute_callback'    => array( self::class, 'create_term' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'        => array(
							'type'        => 'string',
							'description' => __( 'Term name.', 'mcp-ai-bridge' ),
						),
						'taxonomy'    => array(
							'type'    => 'string',
							'default' => 'category',
						),
						'slug'        => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'parent'      => array(
							'type'        => 'integer',
							'description' => __( 'Parent term ID. Leave unset for a top-level term.', 'mcp-ai-bridge' ),
						),
					),
					'required'             => array( 'name' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'       => array( 'type' => 'integer' ),
						'name'     => array( 'type' => 'string' ),
						'slug'     => array( 'type' => 'string' ),
						'taxonomy' => array( 'type' => 'string' ),
						'created'  => array( 'type' => 'boolean' ),
					),
					'required'   => array( 'id', 'slug' ),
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
			'mcp-ai-bridge/assign-terms',
			array(
				'label'               => __( 'Assign terms to post', 'mcp-ai-bridge' ),
				'description'         => __( 'Assigns or removes taxonomy terms on a post. Omitting a taxonomy leaves its existing terms untouched.', 'mcp-ai-bridge' ),
				'category'            => 'taxonomy',
				'permission_callback' => array( self::class, 'can_assign' ),
				'execute_callback'    => array( self::class, 'assign_terms' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'   => array(
							'type'        => 'integer',
							'description' => __( 'Post to update.', 'mcp-ai-bridge' ),
						),
						'post_type' => array(
							'type'    => 'string',
							'default' => 'post',
						),
						'terms'     => array(
							'type'                 => 'object',
							'description'          => __( 'Map of taxonomy name to a list of term slugs. A null value clears that taxonomy.', 'mcp-ai-bridge' ),
							'additionalProperties' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						),
					),
					'required'             => array( 'post_id', 'terms' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'assigned' => array(
							'type'                 => 'object',
							'additionalProperties' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						),
					),
					'required'   => array( 'post_id' ),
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
	 * Requires read access to a taxonomy.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_read( $input = null ): bool {
		$taxonomy = self::taxonomy_from_input( $input );

		return null !== $taxonomy && current_user_can( $taxonomy->cap->read_terms ?? 'manage_categories' );
	}

	/**
	 * Requires permission to manage terms in a taxonomy.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_manage( $input = null ): bool {
		$taxonomy = self::taxonomy_from_input( $input );

		return null !== $taxonomy && current_user_can( $taxonomy->cap->manage_terms ?? 'manage_categories' );
	}

	/**
	 * Requires permission to assign terms on the target post.
	 *
	 * Uses the post's own meta capability, which accounts for the post's status
	 * and author, rather than the taxonomy's manage_terms capability.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_assign( $input = null ): bool {
		$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;

		if ( $post_id <= 0 ) {
			return false;
		}

		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Lists terms.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function list_terms( $input ) {
		$taxonomy = self::taxonomy_from_input( $input );

		if ( null === $taxonomy ) {
			return self::unknown_taxonomy_error( $input );
		}

		$per_page = isset( $input['per_page'] ) ? min( 200, max( 1, (int) $input['per_page'] ) ) : 50;
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;

		$query = array(
			'taxonomy'   => $taxonomy->name,
			'hide_empty' => ! empty( $input['hide_empty'] ),
			'number'     => $per_page,
			'offset'     => ( $page - 1 ) * $per_page,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if ( ! empty( $input['search'] ) ) {
			$query['search'] = sanitize_text_field( (string) $input['search'] );
		}

		$terms = get_terms( $query );

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$results = array();

		foreach ( (array) $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}

			// get_term_link() is documented to return WP_Error on failure, and
			// casting that to a string is a fatal error on PHP 8.
			$link = get_term_link( $term );

			$results[] = array(
				'id'       => (int) $term->term_id,
				'name'     => (string) $term->name,
				'slug'     => (string) $term->slug,
				'count'    => (int) $term->count,
				'parent'   => (int) $term->parent,
				'taxonomy' => (string) $term->taxonomy,
				'link'     => is_string( $link ) ? $link : '',
			);
		}

		$total = get_terms(
			array_merge(
				$query,
				array(
					'number' => 0,
					'offset' => 0,
					'fields' => 'count',
				)
			)
		);

		return array(
			'terms' => $results,
			'total' => is_numeric( $total ) ? (int) $total : count( $results ),
		);
	}

	/**
	 * Creates a term, or updates the existing term with the same slug.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function create_term( $input ) {
		$taxonomy = self::taxonomy_from_input( $input );

		if ( null === $taxonomy ) {
			return self::unknown_taxonomy_error( $input );
		}

		$name = isset( $input['name'] ) ? sanitize_text_field( (string) $input['name'] ) : '';

		if ( '' === $name ) {
			return new WP_Error(
				'mcp_ai_bridge_missing_term_name',
				__( 'A term name is required.', 'mcp-ai-bridge' )
			);
		}

		$slug = ! empty( $input['slug'] )
			? sanitize_title( (string) $input['slug'] )
			: sanitize_title( $name );

		$args = array( 'description' => isset( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '' );

		/*
		 * Only send a parent when the caller supplied one. Passing parent => 0
		 * is what silently re-parents existing terms, so the key is omitted
		 * entirely for top-level terms.
		 */
		if ( isset( $input['parent'] ) && (int) $input['parent'] > 0 ) {
			$parent = (int) $input['parent'];

			if ( $taxonomy->hierarchical && get_term( $parent, $taxonomy->name ) instanceof WP_Term ) {
				$args['parent'] = $parent;
			}
		}

		$existing = get_term_by( 'slug', $slug, $taxonomy->name );

		if ( $existing instanceof WP_Term ) {
			$updated = wp_update_term( $existing->term_id, $taxonomy->name, array_merge( $args, array( 'name' => $name ) ) );

			if ( is_wp_error( $updated ) ) {
				return $updated;
			}

			return array(
				'id'       => (int) $existing->term_id,
				'name'     => $name,
				'slug'     => $slug,
				'taxonomy' => $taxonomy->name,
				'created'  => false,
			);
		}

		$created = wp_insert_term( $name, $taxonomy->name, array_merge( $args, array( 'slug' => $slug ) ) );

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		return array(
			'id'       => (int) $created['term_id'],
			'name'     => $name,
			'slug'     => $slug,
			'taxonomy' => $taxonomy->name,
			'created'  => true,
		);
	}

	/**
	 * Assigns terms to a post.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function assign_terms( $input ) {
		$post_id   = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$post_type = isset( $input['post_type'] ) ? sanitize_key( (string) $input['post_type'] ) : 'post';

		$post = get_post( $post_id );

		if ( ! $post || $post->post_type !== $post_type ) {
			return new WP_Error(
				'mcp_ai_bridge_not_found',
				__( 'No post was found with that ID and post type.', 'mcp-ai-bridge' )
			);
		}

		$object = get_post_type_object( $post_type );
		$terms  = isset( $input['terms'] ) && is_array( $input['terms'] ) ? $input['terms'] : array();

		if ( array() === $terms ) {
			return new WP_Error(
				'mcp_ai_bridge_no_terms',
				__( 'No taxonomies were supplied.', 'mcp-ai-bridge' )
			);
		}

		$supported = (array) ( $object->taxonomies ?? array() );
		$assigned  = array();

		foreach ( $terms as $taxonomy => $slugs ) {
			$taxonomy = sanitize_key( (string) $taxonomy );

			// Refuse taxonomies the post type does not support, rather than silently skipping.
			if ( ! isset( $supported[ $taxonomy ] ) ) {
				return new WP_Error(
					'mcp_ai_bridge_unsupported_taxonomy',
					sprintf(
						/* translators: 1: taxonomy slug, 2: post type slug. */
						__( 'The post type %2$s does not support the %1$s taxonomy.', 'mcp-ai-bridge' ),
						$taxonomy,
						$post_type
					)
				);
			}

			// A null value clears the taxonomy.
			if ( null === $slugs ) {
				wp_set_object_terms( $post_id, array(), $taxonomy, false );
				$assigned[ $taxonomy ] = array();

				continue;
			}

			$clean = array_values( array_unique( array_filter( array_map( 'sanitize_title', (array) $slugs ) ) ) );

			/*
			 * Reject unknown slugs instead of letting wp_set_object_terms()
			 * create them, which would let a typo quietly invent taxonomy terms.
			 */
			foreach ( $clean as $slug ) {
				if ( ! get_term_by( 'slug', $slug, $taxonomy ) instanceof WP_Term ) {
					return new WP_Error(
						'mcp_ai_bridge_unknown_term',
						sprintf(
							/* translators: 1: term slug, 2: taxonomy slug. */
							__( 'No %2$s term with the slug %1$s exists. Create it first.', 'mcp-ai-bridge' ),
							$slug,
							$taxonomy
						)
					);
				}
			}

			$result = wp_set_object_terms( $post_id, $clean, $taxonomy, false );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$assigned[ $taxonomy ] = $clean;
		}//end foreach

		return array(
			'post_id'  => $post_id,
			'assigned' => $assigned,
		);
	}

	/**
	 * Resolves the taxonomy object from ability input.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return WP_Taxonomy|null
	 */
	private static function taxonomy_from_input( $input ): ?WP_Taxonomy {
		$taxonomy = isset( $input['taxonomy'] ) ? sanitize_key( (string) $input['taxonomy'] ) : 'category';

		$object = get_taxonomy( '' !== $taxonomy ? $taxonomy : 'category' );

		return $object instanceof WP_Taxonomy ? $object : null;
	}

	/**
	 * Builds a consistent error for an unknown taxonomy.
	 *
	 * @param array<string,mixed> $input Ability input.
	 */
	private static function unknown_taxonomy_error( $input ): WP_Error {
		$taxonomy = isset( $input['taxonomy'] ) ? sanitize_key( (string) $input['taxonomy'] ) : 'category';

		return new WP_Error(
			'mcp_ai_bridge_unknown_taxonomy',
			sprintf(
				/* translators: %s: taxonomy slug. */
				__( 'Unknown taxonomy: %s', 'mcp-ai-bridge' ),
				$taxonomy
			)
		);
	}
}
