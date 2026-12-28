<?php
/**
 * Note post type, meta registration and data-privacy guards.
 *
 * @package StickTask
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the private `sticktask_note` post type and keeps its data private.
 */
class StickTask_CPT {

	/**
	 * Hook privacy guards. Called once on load.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'pre_get_comments', array( __CLASS__, 'filter_comment_queries' ) );
		add_filter( 'comment_feed_where', array( __CLASS__, 'filter_comment_feed_where' ) );
		add_filter( 'comments_pre_query', array( __CLASS__, 'guard_comment_queries' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
	}

	/**
	 * Register the post type and its meta.
	 */
	public static function register() {
		$labels = array(
			'name'          => _x( 'StickTask Notes', 'post type general name', 'sticktask' ),
			'singular_name' => _x( 'Note', 'post type singular name', 'sticktask' ),
			'menu_name'     => _x( 'StickTask', 'admin menu', 'sticktask' ),
			'add_new'       => _x( 'Add New', 'note', 'sticktask' ),
			'add_new_item'  => __( 'Add New Note', 'sticktask' ),
			'edit_item'     => __( 'Edit Note', 'sticktask' ),
			'all_items'     => __( 'All Notes', 'sticktask' ),
		);

		/*
		 * Capabilities are mapped onto the StickTask access model:
		 * - Using StickTask (list, create, edit own) requires `edit_others_posts`
		 *   (Administrators and Editors).
		 * - Editing or deleting another user's note requires `manage_options`.
		 * With `map_meta_cap`, WordPress resolves edit_post/delete_post/read_post
		 * per note through these primitives.
		 */
		$capabilities = array(
			'edit_post'              => 'edit_sticktask_note',
			'read_post'              => 'read_sticktask_note',
			'delete_post'            => 'delete_sticktask_note',
			'read'                   => 'edit_others_posts',
			'edit_posts'             => 'edit_others_posts',
			'create_posts'           => 'edit_others_posts',
			'publish_posts'          => 'edit_others_posts',
			'edit_published_posts'   => 'edit_others_posts',
			'delete_posts'           => 'edit_others_posts',
			'delete_published_posts' => 'edit_others_posts',
			'edit_others_posts'      => 'manage_options',
			'delete_others_posts'    => 'manage_options',
			'read_private_posts'     => 'manage_options',
			'edit_private_posts'     => 'manage_options',
			'delete_private_posts'   => 'manage_options',
		);

		register_post_type(
			StickTask_Access::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_admin_bar'   => true,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'query_var'           => false,
				'rewrite'             => false,
				'menu_position'       => 30,
				'menu_icon'           => 'dashicons-sticky',
				'supports'            => array( 'title', 'editor', 'author', 'revisions' ),
				'capability_type'     => 'post',
				'capabilities'        => $capabilities,
				'map_meta_cap'        => true,
			)
		);
		self::register_meta_fields();
	}

	/**
	 * Register note meta. Not exposed in the core REST API.
	 */
	private static function register_meta_fields() {
		$meta_fields = array(
			'_sticktask_status'   => 'string',
			'_sticktask_assignee' => 'integer',
			'_sticktask_priority' => 'string',
			'_sticktask_due_date' => 'string',
			'_sticktask_page_id'  => 'integer',
			'_sticktask_pinned'   => 'boolean',
		);
		foreach ( $meta_fields as $meta_key => $type ) {
			register_post_meta(
				StickTask_Access::POST_TYPE,
				$meta_key,
				array(
					'show_in_rest'      => false,
					'single'            => true,
					'type'              => $type,
					'sanitize_callback' => array( __CLASS__, 'sanitize_meta' ),
					'auth_callback'     => array( __CLASS__, 'auth_callback' ),
				)
			);
		}
	}

	/**
	 * Sanitize registered meta values.
	 *
	 * @param mixed  $value    Meta value.
	 * @param string $meta_key Meta key.
	 * @return mixed
	 */
	public static function sanitize_meta( $value, $meta_key ) {
		switch ( $meta_key ) {
			case '_sticktask_assignee':
			case '_sticktask_page_id':
				return absint( $value );
			case '_sticktask_pinned':
				return (bool) $value;
			case '_sticktask_status':
				return in_array( $value, StickTask_Access::STATUSES, true ) ? $value : 'todo';
			case '_sticktask_priority':
				return in_array( $value, StickTask_Access::PRIORITIES, true ) ? $value : 'medium';
			case '_sticktask_due_date':
				return StickTask_Access::is_valid_date( $value ) ? (string) $value : '';
		}
		return sanitize_text_field( $value );
	}

	/**
	 * Meta write authorization (used by core meta APIs/screens).
	 *
	 * @param bool   $allowed  Whether allowed.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 * @return bool
	 */
	public static function auth_callback( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Whether a comment query explicitly asks for StickTask replies.
	 *
	 * @param array $vars Query vars.
	 * @return bool
	 */
	private static function query_requests_replies( $vars ) {
		foreach ( array( 'type', 'type__in' ) as $key ) {
			if ( ! empty( $vars[ $key ] ) && in_array( StickTask_Access::COMMENT_TYPE, (array) $vars[ $key ], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Keep StickTask replies out of every comment query (admin Comments screen,
	 * widgets, dashboard, themes, core REST) unless a StickTask user explicitly
	 * asks for them.
	 *
	 * @param WP_Comment_Query $query Comment query.
	 */
	public static function filter_comment_queries( $query ) {
		if ( self::query_requests_replies( $query->query_vars ) && StickTask_Access::user_can_access() ) {
			return;
		}
		$not_in                            = (array) $query->query_vars['type__not_in'];
		$not_in[]                          = StickTask_Access::COMMENT_TYPE;
		$query->query_vars['type__not_in'] = array_values( array_unique( array_filter( $not_in ) ) );
	}

	/**
	 * Short-circuit any reply query that still targets StickTask replies for
	 * a user without access (for example, an explicit `type` request).
	 *
	 * @param array|int|null   $comment_data Pre-query result.
	 * @param WP_Comment_Query $query        Comment query.
	 * @return array|int|null
	 */
	public static function guard_comment_queries( $comment_data, $query ) {
		if ( null === $comment_data && self::query_requests_replies( $query->query_vars ) && ! StickTask_Access::user_can_access() ) {
			return ! empty( $query->query_vars['count'] ) ? 0 : array();
		}
		return $comment_data;
	}

	/**
	 * Remove StickTask replies from comment feeds.
	 *
	 * @param string $where WHERE clause.
	 * @return string
	 */
	public static function filter_comment_feed_where( $where ) {
		global $wpdb;
		return $where . $wpdb->prepare( " AND {$wpdb->comments}.comment_type != %s", StickTask_Access::COMMENT_TYPE );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'StickTask stores internal notes, task details, replies and an activity history created by logged-in site team members (users who can manage options or edit others\' posts). This data includes the author\'s user ID and display name, assignees, @mentions of team members, and the time of each action.', 'sticktask' ) . '</p>'
			. '<p>' . esc_html__( 'This data is stored only in this site\'s database, is not visible to site visitors and is not sent to any external service. Widget position, minimized state and dark-mode preference are stored in the team member\'s browser (localStorage). All StickTask data is deleted when the plugin is deleted.', 'sticktask' ) . '</p>';
		wp_add_privacy_policy_content( 'StickTask', wp_kses_post( $content ) );
	}
}
