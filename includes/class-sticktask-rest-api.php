<?php
/**
 * REST API: sticktask/v1.
 *
 * @package StickTask
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes for notes, replies, history, team users and per-user settings.
 *
 * Every route requires StickTask access (see StickTask_Access). Routes that
 * receive a note ID validate the note and enforce per-note ownership.
 */
class StickTask_REST_API {

	const NAMESPACE_V1 = 'sticktask/v1';

	/**
	 * Fields only the note creator (or an Administrator) may change.
	 *
	 * @var string[]
	 */
	const OWNER_FIELDS = array( 'title', 'content', 'assignee', 'priority', 'due_date', 'page_id', 'pinned' );

	/**
	 * Register routes.
	 */
	public static function register_routes() {
		$id_arg = array(
			'id' => array(
				'description'       => __( 'Note ID.', 'sticktask' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notes',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_notes' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
					'args'                => self::get_collection_args(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_note' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
					'args'                => self::get_note_args( true ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/notes/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_note' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
					'args'                => array_merge( $id_arg, self::get_note_args( false ) ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_note' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
					'args'                => $id_arg,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/notes/(?P<id>\d+)/comments',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_comments' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
					'args'                => $id_arg,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_comment' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
					'args'                => array_merge(
						$id_arg,
						array(
							'content' => array(
								'description'       => __( 'Reply text.', 'sticktask' ),
								'type'              => 'string',
								'required'          => true,
								'maxLength'         => 5000,
								'validate_callback' => 'rest_validate_request_arg',
								'sanitize_callback' => array( __CLASS__, 'sanitize_textarea' ),
							),
						)
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/notes/(?P<id>\d+)/history',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_history' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
					'args'                => $id_arg,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/users',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_users' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_settings' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
					'args'                => array(
						'last_read' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'sound'     => array(
							'type' => 'string',
							'enum' => array( '0', '1' ),
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/unread',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_unread_count' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
				),
			)
		);
	}

	/**
	 * Base permission check for every route: Administrators and Editors
	 * (`manage_options` OR `edit_others_posts`). A nonce alone is never enough.
	 *
	 * @return bool
	 */
	public static function check_permissions() {
		return StickTask_Access::user_can_access();
	}

	/**
	 * Arguments for GET /notes.
	 *
	 * @return array
	 */
	private static function get_collection_args() {
		return array(
			'search'   => array(
				'type'              => 'string',
				'maxLength'         => 200,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'   => array(
				'type' => 'string',
				'enum' => array_merge( array( 'all' ), StickTask_Access::STATUSES ),
			),
			'assignee' => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'page_id'  => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
		);
	}

	/**
	 * Arguments for creating/updating a note.
	 *
	 * @param bool $creating Whether these are create arguments (adds defaults).
	 * @return array
	 */
	private static function get_note_args( $creating ) {
		$args = array(
			'title'    => array(
				'type'              => 'string',
				'maxLength'         => 200,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'content'  => array(
				'type'              => 'string',
				'maxLength'         => 20000,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => array( __CLASS__, 'sanitize_textarea' ),
			),
			'status'   => array(
				'type' => 'string',
				'enum' => StickTask_Access::STATUSES,
			),
			'priority' => array(
				'type' => 'string',
				'enum' => StickTask_Access::PRIORITIES,
			),
			'due_date' => array(
				'type'              => 'string',
				'validate_callback' => array( __CLASS__, 'validate_due_date' ),
			),
			'assignee' => array(
				'type'              => 'integer',
				'validate_callback' => array( __CLASS__, 'validate_assignee' ),
				'sanitize_callback' => 'absint',
			),
			'page_id'  => array(
				'type'              => 'integer',
				'validate_callback' => array( __CLASS__, 'validate_page' ),
				'sanitize_callback' => 'absint',
			),
			'pinned'   => array(
				'type' => 'boolean',
			),
		);
		if ( $creating ) {
			$args['status']['default']   = 'todo';
			$args['priority']['default'] = 'medium';
			$args['due_date']['default'] = '';
			$args['assignee']['default'] = 0;
			$args['page_id']['default']  = 0;
			$args['content']['default']  = '';
			$args['title']['default']    = '';
		}
		return $args;
	}

	/**
	 * Sanitize multi-line plain text (Markdown source). Rendering is escaped client-side.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_textarea( $value ) {
		$value = wp_check_invalid_utf8( (string) $value );
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		// Strip HTML tags but keep Markdown, URLs (including %-encoding) and ampersands intact.
		return trim( wp_strip_all_tags( $value, false ) );
	}

	/**
	 * Validate due date (empty or Y-m-d).
	 *
	 * @param mixed $value Value.
	 * @return true|WP_Error
	 */
	public static function validate_due_date( $value ) {
		return StickTask_Access::is_valid_date( $value ) ? true : new WP_Error( 'sticktask_invalid_due_date', __( 'Due date must be a valid date in YYYY-MM-DD format.', 'sticktask' ), array( 'status' => 400 ) );
	}

	/**
	 * Validate assignee.
	 *
	 * @param mixed $value Value.
	 * @return true|WP_Error
	 */
	public static function validate_assignee( $value ) {
		return StickTask_Access::is_valid_assignee( $value ) ? true : new WP_Error( 'sticktask_invalid_assignee', __( 'The assignee must be a team member who can use StickTask.', 'sticktask' ), array( 'status' => 400 ) );
	}

	/**
	 * Validate page association.
	 *
	 * @param mixed $value Value.
	 * @return true|WP_Error
	 */
	public static function validate_page( $value ) {
		return StickTask_Access::is_valid_page( $value ) ? true : new WP_Error( 'sticktask_invalid_page', __( 'The page you attached the note to is invalid.', 'sticktask' ), array( 'status' => 400 ) );
	}

	/**
	 * Append an activity entry.
	 *
	 * @param array  $log    Log.
	 * @param string $action Action key.
	 * @param array  $meta   Extra data.
	 * @return array
	 */
	private static function log_entry( $log, $action, $meta = array() ) {
		$entry = array(
			'date'   => current_time( 'mysql' ),
			'user'   => sanitize_text_field( wp_get_current_user()->display_name ),
			'action' => $action,
		);
		if ( $meta ) {
			$entry['meta'] = $meta;
		}
		$log[] = $entry;
		return $log;
	}

	/**
	 * Read a note's activity log.
	 *
	 * @param int $post_id Note ID.
	 * @return array
	 */
	private static function get_log( $post_id ) {
		$log = get_post_meta( $post_id, '_sticktask_activity_log', true );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * GET /users: team members who can use StickTask (no emails).
	 *
	 * @return WP_REST_Response
	 */
	public static function get_users() {
		$out = array();
		foreach ( StickTask_Access::get_team_users() as $u ) {
			$out[] = array(
				'id'     => absint( $u->ID ),
				'name'   => sanitize_text_field( $u->display_name ),
				'avatar' => esc_url_raw( get_avatar_url( $u->ID, array( 'size' => 32 ) ) ),
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Prepare a note for the response.
	 *
	 * @param WP_Post $post            Note.
	 * @param int     $current_user_id Current user.
	 * @return array
	 */
	private static function prepare_note( $post, $current_user_id ) {
		$assignee_id = absint( get_post_meta( $post->ID, '_sticktask_assignee', true ) );
		$status      = get_post_meta( $post->ID, '_sticktask_status', true );
		$priority    = get_post_meta( $post->ID, '_sticktask_priority', true );
		$due_date    = get_post_meta( $post->ID, '_sticktask_due_date', true );
		$assignee    = $assignee_id ? get_userdata( $assignee_id ) : false;
		$can_edit    = StickTask_Access::can_edit_note( $post, $current_user_id );

		return array(
			'id'              => absint( $post->ID ),
			'title'           => sanitize_text_field( $post->post_title ),
			'content'         => (string) $post->post_content,
			'author'          => sanitize_text_field( get_the_author_meta( 'display_name', $post->post_author ) ),
			'author_avatar'   => esc_url_raw( get_avatar_url( $post->post_author, array( 'size' => 24 ) ) ),
			'assignee'        => $assignee ? sanitize_text_field( $assignee->display_name ) : null,
			'assignee_avatar' => $assignee ? esc_url_raw( get_avatar_url( $assignee_id, array( 'size' => 24 ) ) ) : null,
			'assignee_id'     => $assignee ? $assignee_id : 0,
			'status'          => in_array( $status, StickTask_Access::STATUSES, true ) ? $status : 'todo',
			'priority'        => in_array( $priority, StickTask_Access::PRIORITIES, true ) ? $priority : 'medium',
			'due_date'        => StickTask_Access::is_valid_date( $due_date ) ? (string) $due_date : '',
			'page_id'         => absint( get_post_meta( $post->ID, '_sticktask_page_id', true ) ),
			'pinned'          => (bool) get_post_meta( $post->ID, '_sticktask_pinned', true ),
			'reply_count'     => absint( $post->comment_count ),
			'date'            => get_the_date( 'Y-m-d H:i', $post ),
			'can_edit'        => $can_edit,
			'can_update'      => $can_edit || ( $assignee_id && $assignee_id === $current_user_id ),
		);
	}

	/**
	 * GET /notes.
	 *
	 * Status, assignee and page filters are applied in PHP on the bounded result
	 * set instead of via meta_query, which avoids slow meta table joins.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_notes( WP_REST_Request $request ) {
		$current_user_id = get_current_user_id();

		/**
		 * Filters the maximum number of notes returned to the widget.
		 *
		 * @param int $limit Maximum notes. Default 500.
		 */
		$limit = absint( apply_filters( 'sticktask_notes_limit', 500 ) );

		$args   = array(
			'post_type'              => StickTask_Access::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => $limit ? $limit : 500,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);
		$search = (string) $request->get_param( 'search' );
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		$query = new WP_Query( $args );

		// Prime the user cache for authors and assignees (avoids N+1 user lookups).
		$user_ids = array();
		foreach ( $query->posts as $post ) {
			$user_ids[] = absint( $post->post_author );
			$user_ids[] = absint( get_post_meta( $post->ID, '_sticktask_assignee', true ) );
		}
		$user_ids = array_filter( array_unique( $user_ids ) );
		if ( $user_ids ) {
			cache_users( $user_ids );
		}

		$filter_status   = $request->get_param( 'status' );
		$filter_assignee = $request->get_param( 'assignee' );
		$filter_page     = $request->get_param( 'page_id' );

		$notes = array();
		foreach ( $query->posts as $post ) {
			$note = self::prepare_note( $post, $current_user_id );
			if ( $filter_status && 'all' !== $filter_status && $note['status'] !== $filter_status ) {
				continue;
			}
			if ( $filter_assignee && absint( $filter_assignee ) !== $note['assignee_id'] ) {
				continue;
			}
			if ( null !== $filter_page && 0 !== $note['page_id'] && absint( $filter_page ) !== $note['page_id'] ) {
				continue;
			}
			$notes[] = $note;
		}

		// Pinned first; keep date order inside each group (stable on all PHP versions).
		$pinned   = array_values( wp_list_filter( $notes, array( 'pinned' => true ) ) );
		$unpinned = array_values( wp_list_filter( $notes, array( 'pinned' => false ) ) );
		return rest_ensure_response( array_merge( $pinned, $unpinned ) );
	}

	/**
	 * POST /notes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_note( WP_REST_Request $request ) {
		$title   = (string) $request->get_param( 'title' );
		$post_id = wp_insert_post(
			array(
				'post_title'   => '' !== $title ? $title : __( 'Untitled Note', 'sticktask' ),
				'post_content' => (string) $request->get_param( 'content' ),
				'post_type'    => StickTask_Access::POST_TYPE,
				'post_status'  => 'publish',
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return new WP_Error( 'sticktask_create_failed', $post_id->get_error_message(), array( 'status' => 500 ) );
		}

		$status = $request->get_param( 'status' );
		update_post_meta( $post_id, '_sticktask_status', $status );
		update_post_meta( $post_id, '_sticktask_priority', $request->get_param( 'priority' ) );
		update_post_meta( $post_id, '_sticktask_due_date', (string) $request->get_param( 'due_date' ) );
		update_post_meta( $post_id, '_sticktask_page_id', absint( $request->get_param( 'page_id' ) ) );
		update_post_meta( $post_id, '_sticktask_pinned', false );
		$assignee_id = absint( $request->get_param( 'assignee' ) );
		if ( $assignee_id ) {
			update_post_meta( $post_id, '_sticktask_assignee', $assignee_id );
		}

		update_post_meta( $post_id, '_sticktask_activity_log', self::log_entry( array(), 'created_note', array( 'status' => $status ) ) );
		return rest_ensure_response(
			array(
				'success' => true,
				'id'      => absint( $post_id ),
			)
		);
	}

	/**
	 * PUT/PATCH /notes/{id}.
	 *
	 * The creator or an Administrator may change every field. The assignee may
	 * change the status only. Any other change is rejected with 403.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_note( WP_REST_Request $request ) {
		$post = StickTask_Access::get_note( $request->get_param( 'id' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$post_id  = $post->ID;
		$can_edit = StickTask_Access::can_edit_note( $post );
		$params   = $request->get_params();

		$owner_changes = array_intersect( self::OWNER_FIELDS, array_keys( $params ) );
		if ( $owner_changes && ! $can_edit ) {
			return new WP_Error( 'sticktask_forbidden', __( 'Only the note creator or an Administrator can edit this note.', 'sticktask' ), array( 'status' => 403 ) );
		}
		if ( isset( $params['status'] ) && ! StickTask_Access::can_update_status( $post ) ) {
			return new WP_Error( 'sticktask_forbidden', __( 'Only the note creator, the assignee or an Administrator can change the status.', 'sticktask' ), array( 'status' => 403 ) );
		}

		$log = self::get_log( $post_id );

		if ( isset( $params['status'] ) ) {
			$old_status = get_post_meta( $post_id, '_sticktask_status', true );
			$old_status = $old_status ? $old_status : 'todo';
			if ( $old_status !== $params['status'] ) {
				$log = self::log_entry(
					$log,
					'status_changed',
					array(
						'from' => $old_status,
						'to'   => $params['status'],
					)
				);
				update_post_meta( $post_id, '_sticktask_status', $params['status'] );
			}
		}

		if ( $can_edit ) {
			$update = array( 'ID' => $post_id );
			if ( isset( $params['title'] ) && $params['title'] !== $post->post_title ) {
				$update['post_title'] = '' !== $params['title'] ? $params['title'] : __( 'Untitled Note', 'sticktask' );
			}
			if ( isset( $params['content'] ) && $params['content'] !== $post->post_content ) {
				$update['post_content'] = $params['content'];
			}
			if ( count( $update ) > 1 ) {
				$result = wp_update_post( $update, true );
				if ( is_wp_error( $result ) ) {
					return new WP_Error( 'sticktask_update_failed', $result->get_error_message(), array( 'status' => 500 ) );
				}
				$log = self::log_entry( $log, 'edited_note' );
			}
			if ( isset( $params['assignee'] ) ) {
				$old_assignee = absint( get_post_meta( $post_id, '_sticktask_assignee', true ) );
				$new_assignee = absint( $params['assignee'] );
				if ( $old_assignee !== $new_assignee ) {
					$log = self::log_entry( $log, 'reassigned_note', array( 'to' => $new_assignee ? get_the_author_meta( 'display_name', $new_assignee ) : __( 'Unassigned', 'sticktask' ) ) );
					update_post_meta( $post_id, '_sticktask_assignee', $new_assignee );
				}
			}
			if ( isset( $params['pinned'] ) ) {
				$old_pinned = (bool) get_post_meta( $post_id, '_sticktask_pinned', true );
				$new_pinned = (bool) $params['pinned'];
				if ( $old_pinned !== $new_pinned ) {
					$log = self::log_entry( $log, $new_pinned ? 'pinned_note' : 'unpinned_note' );
					update_post_meta( $post_id, '_sticktask_pinned', $new_pinned );
				}
			}
			if ( isset( $params['priority'] ) ) {
				$old = get_post_meta( $post_id, '_sticktask_priority', true );
				$old = $old ? $old : 'medium';
				if ( $old !== $params['priority'] ) {
					$log = self::log_entry(
						$log,
						'priority_changed',
						array(
							'from' => $old,
							'to'   => $params['priority'],
						)
					);
					update_post_meta( $post_id, '_sticktask_priority', $params['priority'] );
				}
			}
			if ( isset( $params['due_date'] ) ) {
				$old = (string) get_post_meta( $post_id, '_sticktask_due_date', true );
				if ( $old !== $params['due_date'] ) {
					$log = self::log_entry( $log, 'due_date_changed', array( 'to' => $params['due_date'] ) );
					update_post_meta( $post_id, '_sticktask_due_date', $params['due_date'] );
				}
			}
			if ( isset( $params['page_id'] ) ) {
				update_post_meta( $post_id, '_sticktask_page_id', absint( $params['page_id'] ) );
			}
		}

		update_post_meta( $post_id, '_sticktask_activity_log', $log );
		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * DELETE /notes/{id}. Moves the note to the trash (recoverable in wp-admin).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_note( WP_REST_Request $request ) {
		$post = StickTask_Access::get_note( $request->get_param( 'id' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! StickTask_Access::can_edit_note( $post ) ) {
			return new WP_Error( 'sticktask_forbidden', __( 'Only the note creator or an Administrator can delete this note.', 'sticktask' ), array( 'status' => 403 ) );
		}
		update_post_meta( $post->ID, '_sticktask_activity_log', self::log_entry( self::get_log( $post->ID ), 'deleted_note' ) );
		if ( ! wp_trash_post( $post->ID ) ) {
			return new WP_Error( 'sticktask_delete_failed', __( 'Could not delete note.', 'sticktask' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * GET /notes/{id}/comments.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_comments( WP_REST_Request $request ) {
		$post = StickTask_Access::get_note( $request->get_param( 'id' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$comments = get_comments(
			array(
				'post_id' => $post->ID,
				'type'    => StickTask_Access::COMMENT_TYPE,
				'status'  => 'approve',
				'orderby' => 'comment_date_gmt',
				'order'   => 'ASC',
			)
		);
		$out      = array();
		foreach ( $comments as $c ) {
			$out[] = array(
				'id'      => absint( $c->comment_ID ),
				'author'  => sanitize_text_field( $c->comment_author ),
				'avatar'  => esc_url_raw( get_avatar_url( $c->user_id, array( 'size' => 24 ) ) ),
				'content' => (string) $c->comment_content,
				'date'    => mysql2date( 'Y-m-d H:i', $c->comment_date ),
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * POST /notes/{id}/comments.
	 *
	 * Uses wp_insert_comment() so StickTask replies never trigger comment
	 * notification emails, flood checks or third-party anti-spam services.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_comment( WP_REST_Request $request ) {
		$post = StickTask_Access::get_note( $request->get_param( 'id' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$content = (string) $request->get_param( 'content' );
		if ( '' === $content ) {
			return new WP_Error( 'sticktask_empty_reply', __( 'Reply cannot be empty.', 'sticktask' ), array( 'status' => 400 ) );
		}

		$user       = wp_get_current_user();
		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'  => $post->ID,
				'comment_content'  => $content,
				'comment_type'     => StickTask_Access::COMMENT_TYPE,
				'user_id'          => $user->ID,
				'comment_author'   => sanitize_text_field( $user->display_name ),
				'comment_approved' => 1,
			)
		);
		if ( ! $comment_id ) {
			return new WP_Error( 'sticktask_reply_failed', __( 'Could not save reply.', 'sticktask' ), array( 'status' => 500 ) );
		}

		$log = self::log_entry( self::get_log( $post->ID ), 'added_reply' );

		// Record @mentions of team members. A first name alone only counts when no other team member shares it.
		$team        = StickTask_Access::get_team_users();
		$first_names = array();
		foreach ( $team as $m ) {
			$first                 = strtolower( (string) current( explode( ' ', trim( $m->display_name ) ) ) );
			$first_names[ $first ] = isset( $first_names[ $first ] ) ? $first_names[ $first ] + 1 : 1;
		}
		foreach ( $team as $m ) {
			$name = trim( $m->display_name );
			if ( '' === $name ) {
				continue;
			}
			$candidates = array( $name, str_replace( ' ', '', $name ) );
			$first      = (string) current( explode( ' ', $name ) );
			if ( 1 === $first_names[ strtolower( $first ) ] ) {
				$candidates[] = $first;
			}
			$candidates = array_unique( $candidates );
			foreach ( $candidates as $token ) {
				if ( '' !== $token && preg_match( '/@' . preg_quote( $token, '/' ) . '(?![\p{L}\p{N}_])/u', $content ) ) {
					$log = self::log_entry( $log, 'mentioned_user', array( 'name' => sanitize_text_field( $name ) ) );
					break;
				}
			}
		}

		update_post_meta( $post->ID, '_sticktask_activity_log', $log );
		return rest_ensure_response(
			array(
				'success' => true,
				'id'      => absint( $comment_id ),
			)
		);
	}

	/**
	 * GET /notes/{id}/history.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_history( WP_REST_Request $request ) {
		$post = StickTask_Access::get_note( $request->get_param( 'id' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return rest_ensure_response( self::get_log( $post->ID ) );
	}

	/**
	 * GET /settings (current user only).
	 *
	 * @return WP_REST_Response
	 */
	public static function get_settings() {
		$user_id = get_current_user_id();
		$sound   = get_user_meta( $user_id, 'sticktask_sound', true );
		return rest_ensure_response(
			array(
				'last_read' => absint( get_user_meta( $user_id, 'sticktask_last_read', true ) ),
				'sound'     => '0' === $sound ? '0' : '1',
			)
		);
	}

	/**
	 * POST /settings (current user only).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function update_settings( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		if ( null !== $request->get_param( 'last_read' ) ) {
			update_user_meta( $user_id, 'sticktask_last_read', min( absint( $request->get_param( 'last_read' ) ), time() ) );
		}
		if ( null !== $request->get_param( 'sound' ) ) {
			update_user_meta( $user_id, 'sticktask_sound', '0' === $request->get_param( 'sound' ) ? '0' : '1' );
		}
		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * GET /unread: number of notes created since the user last marked all as read.
	 *
	 * On first use the read marker is initialised to "now".
	 *
	 * @return WP_REST_Response
	 */
	public static function get_unread_count() {
		$user_id   = get_current_user_id();
		$last_read = absint( get_user_meta( $user_id, 'sticktask_last_read', true ) );
		if ( ! $last_read ) {
			update_user_meta( $user_id, 'sticktask_last_read', time() );
			return rest_ensure_response( 0 );
		}
		$query = new WP_Query(
			array(
				'post_type'              => StickTask_Access::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'date_query'             => array(
					array(
						'column' => 'post_date_gmt',
						'after'  => gmdate( 'Y-m-d H:i:s', $last_read ),
					),
				),
			)
		);
		return rest_ensure_response( absint( $query->found_posts ) );
	}
}
