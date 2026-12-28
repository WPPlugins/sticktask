<?php
/**
 * Central access control, ownership rules and shared validation for StickTask.
 *
 * @package StickTask
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access and validation helpers used by the REST API, the CPT and the assets loader.
 *
 * Access model:
 * - StickTask is available to users who can `manage_options` OR `edit_others_posts`
 *   (Administrators and Editors by default, or custom roles with those capabilities).
 * - Note creators may edit, pin, reassign and delete their own notes.
 * - Administrators (`manage_options`) may edit and delete any note.
 * - The creator, the assignee and Administrators may change a note's status.
 */
class StickTask_Access {

	const POST_TYPE    = 'sticktask_note';
	const COMMENT_TYPE = 'sticktask_reply';

	/**
	 * Allowed task statuses.
	 *
	 * @var string[]
	 */
	const STATUSES = array( 'todo', 'in_progress', 'completed' );

	/**
	 * Allowed task priorities.
	 *
	 * @var string[]
	 */
	const PRIORITIES = array( 'low', 'medium', 'high', 'urgent' );

	/**
	 * Whether a user may use StickTask at all.
	 *
	 * @param int|null $user_id User ID, or null for the current user.
	 * @return bool
	 */
	public static function user_can_access( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );
		if ( ! $user_id ) {
			return false;
		}
		$allowed = user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'edit_others_posts' );

		/**
		 * Filters whether a user may access StickTask.
		 *
		 * @param bool $allowed Whether access is allowed.
		 * @param int  $user_id User ID.
		 */
		return (bool) apply_filters( 'sticktask_user_can_access', $allowed, $user_id );
	}

	/**
	 * Whether the user has the Administrator override.
	 *
	 * @param int|null $user_id User ID, or null for the current user.
	 * @return bool
	 */
	public static function user_is_admin( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );
		return $user_id && user_can( $user_id, 'manage_options' );
	}

	/**
	 * Whether the user may edit, pin, reassign or delete a note.
	 *
	 * @param WP_Post  $post    Note.
	 * @param int|null $user_id User ID, or null for the current user.
	 * @return bool
	 */
	public static function can_edit_note( $post, $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );
		if ( ! self::user_can_access( $user_id ) ) {
			return false;
		}
		return absint( $post->post_author ) === $user_id || self::user_is_admin( $user_id );
	}

	/**
	 * Whether the user may change a note's status.
	 *
	 * @param WP_Post  $post    Note.
	 * @param int|null $user_id User ID, or null for the current user.
	 * @return bool
	 */
	public static function can_update_status( $post, $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );
		if ( self::can_edit_note( $post, $user_id ) ) {
			return true;
		}
		return self::user_can_access( $user_id ) && absint( get_post_meta( $post->ID, '_sticktask_assignee', true ) ) === $user_id;
	}

	/**
	 * Load a live StickTask note or return an error.
	 *
	 * @param mixed $id Note ID.
	 * @return WP_Post|WP_Error
	 */
	public static function get_note( $id ) {
		$id   = is_numeric( $id ) ? absint( $id ) : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return new WP_Error( 'sticktask_invalid_note', __( 'Invalid note.', 'sticktask' ), array( 'status' => 404 ) );
		}
		return $post;
	}

	/**
	 * Users who can be assigned or mentioned (users with StickTask access).
	 *
	 * @return WP_User[]
	 */
	public static function get_team_users() {
		$users = get_users(
			array(
				'capability__in' => array( 'manage_options', 'edit_others_posts' ),
				'orderby'        => 'display_name',
				'order'          => 'ASC',
				'fields'         => array( 'ID', 'display_name' ),
			)
		);
		return array_values(
			array_filter(
				$users,
				function ( $u ) {
					return self::user_can_access( $u->ID );
				}
			)
		);
	}

	/**
	 * Validate a due date: empty, or a real calendar date in Y-m-d format.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_valid_date( $value ) {
		if ( '' === $value || null === $value ) {
			return true;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Validate an assignee: 0 (unassigned) or an existing user with StickTask access.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_valid_assignee( $value ) {
		if ( ! is_numeric( $value ) || (int) $value < 0 ) {
			return false;
		}
		$value = absint( $value );
		return 0 === $value || ( get_userdata( $value ) && self::user_can_access( $value ) );
	}

	/**
	 * Validate a page association: 0 (global) or a post the current user can read.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_valid_page( $value ) {
		if ( ! is_numeric( $value ) || (int) $value < 0 ) {
			return false;
		}
		$value = absint( $value );
		if ( 0 === $value ) {
			return true;
		}
		$post = get_post( $value );
		return $post && self::POST_TYPE !== $post->post_type && current_user_can( 'read_post', $value );
	}
}
