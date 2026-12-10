<?php
/**
 * Comment abilities.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Abilities;

use WP_Comment;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Read, reply to and moderate comments.
 *
 * ## Unapproved comments are quarantined, not published
 *
 * A comment created through this ability is always created with
 * `comment_approved = 0`. WordPress treats an unapproved comment as held for
 * moderation: it does not appear on the front end, does not send a
 * notification email, and does not contribute to the comment count. Letting a
 * model publish directly would turn a prompt injection in any page it can read
 * into a defacement channel, so approval stays a human decision.
 */
final class Comment {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		Registrar::register_ability(
			'mcp-ai-bridge/list-comments',
			array(
				'label'               => __( 'List comments', 'mcp-ai-bridge' ),
				'description'         => __( 'Lists comments, optionally filtered by approval status or post.', 'mcp-ai-bridge' ),
				'category'            => 'comments',
				'permission_callback' => array( self::class, 'can_read' ),
				'execute_callback'    => array( self::class, 'list_comments' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'  => array( 'type' => 'integer' ),
						'status'   => array(
							'type'        => 'string',
							'description' => __( 'Filter by approval status: approved, unapproved, spam or trash.', 'mcp-ai-bridge' ),
							'enum'        => array( 'approve', 'hold', 'spam', 'trash' ),
						),
						'search'   => array( 'type' => 'string' ),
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
						'comments' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'           => array( 'type' => 'integer' ),
									'post_id'      => array( 'type' => 'integer' ),
									'author'       => array( 'type' => 'string' ),
									'author_email' => array( 'type' => 'string' ),
									'content'      => array( 'type' => 'string' ),
									'status'       => array( 'type' => 'string' ),
									'date'         => array( 'type' => 'string' ),
								),
							),
						),
						'total'    => array( 'type' => 'integer' ),
					),
					'required'   => array( 'comments', 'total' ),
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
			'mcp-ai-bridge/reply-to-comment',
			array(
				'label'               => __( 'Reply to comment', 'mcp-ai-bridge' ),
				'description'         => __( 'Posts a reply to an existing comment. The reply is held for moderation and is not published until approved.', 'mcp-ai-bridge' ),
				'category'            => 'comments',
				'permission_callback' => array( self::class, 'can_reply' ),
				'execute_callback'    => array( self::class, 'reply_to_comment' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'comment_id' => array(
							'type'        => 'integer',
							'description' => __( 'ID of the comment being replied to.', 'mcp-ai-bridge' ),
						),
						'content'    => array(
							'type'        => 'string',
							'description' => __( 'Reply text. Must not be empty.', 'mcp-ai-bridge' ),
						),
					),
					'required'             => array( 'comment_id', 'content' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'        => array( 'type' => 'integer' ),
						'status'    => array( 'type' => 'string' ),
						'moderated' => array( 'type' => 'boolean' ),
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
			'mcp-ai-bridge/moderate-comment',
			array(
				'label'               => __( 'Moderate comment', 'mcp-ai-bridge' ),
				'description'         => __( 'Approves, unapproves, marks as spam or trashes a comment.', 'mcp-ai-bridge' ),
				'category'            => 'comments',
				'permission_callback' => array( self::class, 'can_moderate' ),
				'execute_callback'    => array( self::class, 'moderate_comment' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'comment_id' => array( 'type' => 'integer' ),
						'action'     => array(
							'type'        => 'string',
							'description' => __( 'Moderation action to apply.', 'mcp-ai-bridge' ),
							'enum'        => array( 'approve', 'unapprove', 'spam', 'trash' ),
						),
					),
					'required'             => array( 'comment_id', 'action' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'     => array( 'type' => 'integer' ),
						'status' => array( 'type' => 'string' ),
					),
					'required'   => array( 'id', 'status' ),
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
	 * Requires the capability to read comments.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_read( $input = null ): bool {
		unset( $input );

		/*
		 * Comment lists include author email addresses and unapproved, spam and
		 * trashed items. In wp-admin those are only visible on the Comments
		 * screen, which requires `moderate_comments`; requiring `edit_posts`
		 * here would hand contributors every commenter's email address.
		 */
		return current_user_can( 'moderate_comments' );
	}

	/**
	 * Requires the capability to comment.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_reply( $input = null ): bool {
		if ( current_user_can( 'moderate_comments' ) ) {
			return true;
		}

		/*
		 * There is no `comment_posts` capability in WordPress, so the previous
		 * check effectively limited replies to moderators. Replying is also
		 * reasonable for someone who may edit the post the comment belongs to —
		 * that is the same authority that lets them manage discussion on it in
		 * wp-admin.
		 */
		$comment = is_array( $input ) ? self::comment_from_input( $input ) : null;

		return $comment instanceof WP_Comment && current_user_can( 'edit_post', (int) $comment->comment_post_ID );
	}

	/**
	 * Requires the capability to moderate comments.
	 *
	 * @param array<string,mixed>|null $input Ability input.
	 */
	public static function can_moderate( $input = null ): bool {
		unset( $input );

		return current_user_can( 'moderate_comments' );
	}

	/**
	 * Lists comments.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>
	 */
	public static function list_comments( $input ) {
		$per_page = isset( $input['per_page'] ) ? min( 100, max( 1, (int) $input['per_page'] ) ) : 20;
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;

		$query = array(
			'status'  => self::status_from_input( $input ),
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
			'number'  => $per_page,
			'offset'  => ( $page - 1 ) * $per_page,
		);

		if ( ! empty( $input['post_id'] ) ) {
			$query['post_id'] = (int) $input['post_id'];
		}

		if ( ! empty( $input['search'] ) ) {
			$query['search'] = sanitize_text_field( (string) $input['search'] );
		}

		$comments = get_comments( $query );

		$results = array();

		foreach ( $comments as $comment ) {
			$results[] = array(
				'id'           => (int) $comment->comment_ID,
				'post_id'      => (int) $comment->comment_post_ID,
				'author'       => (string) $comment->comment_author,
				'author_email' => (string) $comment->comment_author_email,
				'content'      => (string) $comment->comment_content,
				'status'       => (string) wp_get_comment_status( $comment ),
				'date'         => (string) $comment->comment_date,
			);
		}

		$count_query = array_merge(
			$query,
			array(
				'count'  => true,
				'number' => 0,
				'offset' => 0,
			)
		);

		// get_comments() with count => true returns the bare integer, not a post object.
		$total = get_comments( $count_query );

		return array(
			'comments' => $results,
			'total'    => is_numeric( $total ) ? (int) $total : count( $results ),
		);
	}

	/**
	 * Replies to a comment as a held-for-moderation comment.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function reply_to_comment( $input ) {
		$parent = self::comment_from_input( $input );

		if ( ! $parent instanceof WP_Comment ) {
			return new WP_Error(
				'mcp_ai_bridge_comment_not_found',
				__( 'No comment was found with that ID.', 'mcp-ai-bridge' )
			);
		}

		$content = isset( $input['content'] ) ? trim( (string) $input['content'] ) : '';

		if ( '' === $content ) {
			return new WP_Error(
				'mcp_ai_bridge_empty_comment',
				__( 'Reply content must not be empty.', 'mcp-ai-bridge' )
			);
		}

		$user = wp_get_current_user();

		$reply_id = wp_insert_comment(
			array(
				'comment_post_ID'      => (int) $parent->comment_post_ID,
				'comment_content'      => wp_kses( $content, self::allowed_comment_html() ),
				'comment_parent'       => (int) $parent->comment_ID,
				'user_id'              => (int) $user->ID,
				'comment_author'       => (string) $user->display_name,
				'comment_author_email' => (string) $user->user_email,
				'comment_author_url'   => (string) $user->user_url,
				'comment_approved'     => 0,
				'comment_type'         => 'comment',
			)
		);

		if ( ! $reply_id ) {
			return new WP_Error(
				'mcp_ai_bridge_comment_failed',
				__( 'WordPress refused to store the reply.', 'mcp-ai-bridge' )
			);
		}

		return array(
			'id'        => (int) $reply_id,
			'status'    => 'hold',
			'moderated' => true,
		);
	}

	/**
	 * Moderates a comment.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function moderate_comment( $input ) {
		$comment = self::comment_from_input( $input );

		if ( ! $comment instanceof WP_Comment ) {
			return new WP_Error(
				'mcp_ai_bridge_comment_not_found',
				__( 'No comment was found with that ID.', 'mcp-ai-bridge' )
			);
		}

		$action = isset( $input['action'] ) ? sanitize_key( (string) $input['action'] ) : '';

		// WP_Comment::$comment_ID is typed string, but the moderation entry
		// points require an int.
		$comment_id = (int) $comment->comment_ID;

		switch ( $action ) {
			case 'approve':
				wp_set_comment_status( $comment_id, 'approve' );
				break;

			case 'unapprove':
				wp_set_comment_status( $comment_id, 'hold' );
				break;

			case 'spam':
				wp_set_comment_status( $comment_id, 'spam' );
				break;

			case 'trash':
				wp_trash_comment( $comment_id );
				break;

			default:
				return new WP_Error(
					'mcp_ai_bridge_invalid_action',
					__( 'Unknown moderation action.', 'mcp-ai-bridge' )
				);
		}//end switch

		$fresh = get_comment( $comment->comment_ID );

		return array(
			'id'     => (int) $comment->comment_ID,
			'status' => $fresh instanceof WP_Comment ? (string) wp_get_comment_status( $fresh ) : $action,
		);
	}

	/**
	 * HTML allowed in a comment body.
	 *
	 * WordPress filters `comment_text` through `wp_kses` for front-end display,
	 * but that runs late and is bypassable for content read back through the
	 * admin. Comments are sanitised here as well, with the same allowlist core
	 * applies on the front end.
	 *
	 * @return array<string,array<string,bool>>
	 */
	private static function allowed_comment_html(): array {
		$allowed = array(
			'a'          => array(
				'href'   => true,
				'title'  => true,
				'rel'    => true,
				'target' => true,
			),
			'abbr'       => array( 'title' => true ),
			'acronym'    => array( 'title' => true ),
			'b'          => array(),
			'blockquote' => array( 'cite' => true ),
			'code'       => array(),
			'em'         => array(),
			'i'          => array(),
			'li'         => array(),
			'ol'         => array(),
			'p'          => array(),
			'pre'        => array(),
			'strong'     => array(),
			'ul'         => array(),
		);

		/**
		 * Filters the HTML allowed in comments created through this ability.
		 *
		 * @param array<string,array<string,bool>> $allowed Allowed tag attributes.
		 */
		$filtered = apply_filters( 'mcp_ai_bridge_comment_allowed_html', $allowed );

		return is_array( $filtered ) && array() !== $filtered ? $filtered : $allowed;
	}

	/**
	 * Maps the schema's status vocabulary onto WordPress comment status names.
	 *
	 * @param array<string,mixed> $input Ability input.
	 */
	private static function status_from_input( $input ): string {
		$status = isset( $input['status'] ) ? sanitize_key( (string) $input['status'] ) : 'approve';

		return match ( $status ) {
			'approve'   => 'approve',
			'hold'      => 'hold',
			'spam'      => 'spam',
			'trash'     => 'trash',
			default     => 'approve',
		};
	}

	/**
	 * Loads the comment referenced by the input.
	 *
	 * @param array<string,mixed> $input Ability input.
	 * @return WP_Comment|null
	 */
	private static function comment_from_input( $input ): ?WP_Comment {
		$id = isset( $input['comment_id'] ) ? (int) $input['comment_id'] : 0;

		if ( $id <= 0 ) {
			return null;
		}

		$comment = get_comment( $id );

		return $comment instanceof WP_Comment ? $comment : null;
	}
}
