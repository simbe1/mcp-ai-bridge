<?php
/**
 * Media abilities.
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
 * Read and delete abilities for the media library.
 *
 * ## Uploads are deliberately not exposed
 *
 * There is no `upload-media` ability. Two reasons:
 *
 * - A model that can upload arbitrary files can write PHP into `wp-content`
 *   and own the site. The MIME and extension checks in core prevent most of
 *   this, but "most" is the wrong threshold for an endpoint reachable by any
 *   AI client.
 * - Outbound uploads are covered by a dedicated, auditable flow in the admin
 *   screen, where a human sees exactly what is being sent.
 *
 * Deletion *is* exposed, because bulk-cleaning a media library is a legitimate
 * maintenance task and `wp_delete_attachment()` handles the file unlink and
 * thumbnail cleanup that hand-rolled deletion would get wrong.
 */
final class Media {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		Registrar::register_ability(
			'mcp-ai-bridge/list-media',
			array(
				'label'               => __( 'List media', 'mcp-ai-bridge' ),
				'description'         => __( 'Lists items in the media library, with their URLs, MIME types and attachment metadata.', 'mcp-ai-bridge' ),
				'category'            => 'media',
				'permission_callback' => array( self::class, 'can_read' ),
				'execute_callback'    => array( self::class, 'list_media' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'search'    => array( 'type' => 'string' ),
						'mime_type' => array(
							'type'        => 'string',
							'description' => __( 'Restrict results to a MIME type such as image/jpeg.', 'mcp-ai-bridge' ),
						),
						'parent_id' => array(
							'type'        => 'integer',
							'description' => __( 'Return only attachments of this post.', 'mcp-ai-bridge' ),
						),
						'per_page'  => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						),
						'page'      => array(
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
						'items' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'        => array( 'type' => 'integer' ),
									'title'     => array( 'type' => 'string' ),
									'filename'  => array( 'type' => 'string' ),
									'mime_type' => array( 'type' => 'string' ),
									'url'       => array( 'type' => 'string' ),
									'date'      => array( 'type' => 'string' ),
									'author'    => array( 'type' => 'integer' ),
									'width'     => array( 'type' => 'integer' ),
									'height'    => array( 'type' => 'integer' ),
									'filesize'  => array( 'type' => 'integer' ),
								),
							),
						),
						'total' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'items', 'total' ),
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
			'mcp-ai-bridge/get-media',
			array(
				'label'               => __( 'Get media item', 'mcp-ai-bridge' ),
				'description'         => __( 'Returns a single media item, including its image dimensions and responsive image metadata.', 'mcp-ai-bridge' ),
				'category'            => 'media',
				'permission_callback' => array( self::class, 'can_read' ),
				'execute_callback'    => array( self::class, 'get_media' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array( 'type' => 'integer' ),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'integer' ),
						'title'       => array( 'type' => 'string' ),
						'filename'    => array( 'type' => 'string' ),
						'mime_type'   => array( 'type' => 'string' ),
						'url'         => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'caption'     => array( 'type' => 'string' ),
						'alt_text'    => array( 'type' => 'string' ),
						'date'        => array( 'type' => 'string' ),
						'author'      => array( 'type' => 'integer' ),
						'width'       => array( 'type' => 'integer' ),
						'height'      => array( 'type' => 'integer' ),
						'filesize'    => array( 'type' => 'integer' ),
						'thumbnails'  => array(
							'type'                 => 'object',
							'description'          => __( 'Generated thumbnail URLs keyed by size name.', 'mcp-ai-bridge' ),
							'additionalProperties' => array( 'type' => 'string' ),
						),
					),
					'required'   => array( 'id', 'url' ),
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
			'mcp-ai-bridge/delete-media',
			array(
				'label'               => __( 'Delete media item', 'mcp-ai-bridge' ),
				'description'         => __( 'Deletes a media item and its generated thumbnails. Prefer force false so the file can be restored from the trash.', 'mcp-ai-bridge' ),
				'category'            => 'media',
				'permission_callback' => array( self::class, 'can_delete' ),
				'execute_callback'    => array( self::class, 'delete_media' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'    => array( 'type' => 'integer' ),
						'force' => array(
							'type'        => 'boolean',
							'description' => __( 'Permanently delete the file instead of moving the attachment to the trash.', 'mcp-ai-bridge' ),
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
	 * Requires permission to read the media library.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_read( $input = null ): bool {
		unset( $input );

		return current_user_can( 'upload_files' );
	}

	/**
	 * Requires permission to delete a specific attachment.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_delete( $input = null ): bool {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;

		if ( $id <= 0 ) {
			return false;
		}

		// Maps onto delete_post for the attachment, so authorship is respected.
		return current_user_can( 'delete_post', $id );
	}

	/**
	 * Lists media items.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>
	 */
	public static function list_media( $input ) {
		$per_page = isset( $input['per_page'] ) ? min( 100, max( 1, (int) $input['per_page'] ) ) : 20;
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;

		$query = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( ! empty( $input['search'] ) ) {
			$query['s'] = sanitize_text_field( (string) $input['search'] );
		}

		if ( ! empty( $input['mime_type'] ) ) {
			$query['post_mime_type'] = sanitize_text_field( (string) $input['mime_type'] );
		}

		if ( ! empty( $input['parent_id'] ) ) {
			$query['post_parent'] = (int) $input['parent_id'];
		}

		/*
		 * A WP_Query rather than get_posts(): only the query object carries
		 * found_posts, so a single paginated query yields both the page of items
		 * and the total number of matches. A second counting pass would double
		 * the queries for no benefit.
		 */
		$query['no_found_rows'] = false;

		$found = new WP_Query( $query );

		$items = array();

		foreach ( $found->posts as $attachment ) {
			$items[] = self::shape( $attachment );
		}

		return array(
			'items' => $items,
			'total' => (int) $found->found_posts,
		);
	}

	/**
	 * Returns a single media item.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function get_media( $input ) {
		$attachment = self::attachment_from_input( $input );

		if ( ! $attachment instanceof WP_Post ) {
			return new WP_Error(
				'mcp_ai_bridge_not_found',
				__( 'No media item was found with that ID.', 'mcp-ai-bridge' )
			);
		}

		$shaped                = self::shape( $attachment );
		$shaped['description'] = (string) $attachment->post_content;
		$shaped['caption']     = (string) $attachment->post_excerpt;
		$shaped['alt_text']    = (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
		$shaped['thumbnails']  = self::thumbnails( $attachment );

		return $shaped;
	}

	/**
	 * Deletes a media item.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function delete_media( $input ) {
		$attachment = self::attachment_from_input( $input );

		if ( ! $attachment instanceof WP_Post ) {
			return new WP_Error(
				'mcp_ai_bridge_not_found',
				__( 'No media item was found with that ID.', 'mcp-ai-bridge' )
			);
		}

		$force   = ! empty( $input['force'] );
		$deleted = wp_delete_attachment( $attachment->ID, $force );

		if ( ! $deleted ) {
			return new WP_Error(
				'mcp_ai_bridge_delete_failed',
				__( 'WordPress refused to delete the media item.', 'mcp-ai-bridge' )
			);
		}

		return array(
			'id'      => (int) $attachment->ID,
			'deleted' => true,
			'forced'  => $force,
		);
	}

	/**
	 * Shapes an attachment into the output schema.
	 *
	 * @param WP_Post $attachment Attachment post.
	 * @return array<string,mixed>
	 */
	private static function shape( WP_Post $attachment ): array {
		$metadata = wp_get_attachment_metadata( $attachment->ID );

		return array(
			'id'        => (int) $attachment->ID,
			'title'     => (string) get_the_title( $attachment ),
			'filename'  => (string) wp_basename( (string) $attachment->guid ),
			'mime_type' => (string) $attachment->post_mime_type,
			'url'       => (string) wp_get_attachment_url( $attachment->ID ),
			'date'      => (string) $attachment->post_date,
			'author'    => (int) $attachment->post_author,
			'width'     => isset( $metadata['width'] ) ? (int) $metadata['width'] : 0,
			'height'    => isset( $metadata['height'] ) ? (int) $metadata['height'] : 0,
			'filesize'  => isset( $metadata['filesize'] ) ? (int) $metadata['filesize'] : 0,
		);
	}

	/**
	 * Returns generated thumbnail URLs keyed by size.
	 *
	 * @param WP_Post $attachment Attachment post.
	 * @return array<string,string>
	 */
	private static function thumbnails( WP_Post $attachment ): array {
		$thumbnails = array();

		foreach ( array( 'thumbnail', 'medium', 'large' ) as $size ) {
			$image = wp_get_attachment_image_src( $attachment->ID, $size );

			if ( is_array( $image ) && ! empty( $image[0] ) ) {
				$thumbnails[ $size ] = (string) $image[0];
			}
		}

		return $thumbnails;
	}

	/**
	 * Loads the attachment referenced by the input.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return WP_Post|null
	 */
	private static function attachment_from_input( $input ): ?WP_Post {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;

		if ( $id <= 0 ) {
			return null;
		}

		$post = get_post( $id );

		return ( $post instanceof WP_Post && 'attachment' === $post->post_type ) ? $post : null;
	}
}
