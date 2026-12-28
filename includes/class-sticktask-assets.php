<?php
/**
 * Widget assets and markup.
 *
 * @package StickTask
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the widget (scripts, styles, configuration and markup) for users with StickTask access only.
 */
class StickTask_Assets {

	/**
	 * Hook into admin and frontend.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
		add_action( 'admin_footer', array( __CLASS__, 'render_floating_container' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_floating_container' ) );
	}

	/**
	 * Resolve the "current page" ID on the frontend and on admin edit screens.
	 *
	 * @return int
	 */
	private static function get_current_page_id() {
		if ( ! is_admin() && is_singular() ) {
			return (int) get_queried_object_id();
		}
		if ( is_admin() && function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen && 'post' === $screen->base && StickTask_Access::POST_TYPE !== $screen->post_type ) {
				global $post;
				if ( $post && $post->ID && current_user_can( 'read_post', $post->ID ) ) {
					return (int) $post->ID;
				}
			}
		}
		return 0;
	}

	/**
	 * Translatable strings used by the widget script. Plain text: the script inserts them as text.
	 *
	 * @return array
	 */
	private static function get_i18n() {
		return array(
			'new_note'          => __( 'New note', 'sticktask' ),
			'edit_note'         => __( 'Edit note', 'sticktask' ),
			'title'             => __( 'Title', 'sticktask' ),
			'description'       => __( 'Description', 'sticktask' ),
			'assignee'          => __( 'Assignee', 'sticktask' ),
			'status'            => __( 'Status', 'sticktask' ),
			'priority'          => __( 'Priority', 'sticktask' ),
			'due_date'          => __( 'Due date', 'sticktask' ),
			'attach_page'       => __( 'Attach to this page', 'sticktask' ),
			'unassigned'        => __( 'Unassigned', 'sticktask' ),
			'save_note'         => __( 'Save note', 'sticktask' ),
			'saving'            => __( 'Saving…', 'sticktask' ),
			'cancel'            => __( 'Cancel', 'sticktask' ),
			'settings'          => __( 'Settings', 'sticktask' ),
			'sound_effects'     => __( 'Sound effects', 'sticktask' ),
			'sound_desc'        => __( 'Play a sound after you update a note or send a reply.', 'sticktask' ),
			'notifications'     => __( 'Notifications', 'sticktask' ),
			'notif_desc'        => __( 'Mark all notes as read to clear the badge.', 'sticktask' ),
			'mark_all_read'     => __( 'Mark all read', 'sticktask' ),
			'dark_mode'         => __( 'Dark mode', 'sticktask' ),
			'dark_desc'         => __( 'Switch to a dark theme for low-light work.', 'sticktask' ),
			'position_title'    => __( 'Widget position', 'sticktask' ),
			'position_desc'     => __( 'Move the widget back to the bottom-right corner.', 'sticktask' ),
			'reset_position'    => __( 'Reset', 'sticktask' ),
			'position_reset'    => __( 'Widget position reset', 'sticktask' ),
			'search_notes'      => __( 'Search notes...', 'sticktask' ),
			'loading'           => __( 'Loading...', 'sticktask' ),
			'no_notes'          => __( 'No notes found', 'sticktask' ),
			'failed_load'       => __( 'Could not load notes. Please reload the page.', 'sticktask' ),
			'request_failed'    => __( 'Something went wrong. Please try again.', 'sticktask' ),
			'to_do'             => __( 'To Do', 'sticktask' ),
			'in_progress'       => __( 'In Progress', 'sticktask' ),
			'completed'         => __( 'Completed', 'sticktask' ),
			'all'               => __( 'All', 'sticktask' ),
			'this_page'         => __( 'This Page', 'sticktask' ),
			'built_for'         => __( 'Built for WordPress teams.', 'sticktask' ),
			'low'               => __( 'Low', 'sticktask' ),
			'medium'            => __( 'Medium', 'sticktask' ),
			'high'              => __( 'High', 'sticktask' ),
			'urgent'            => __( 'Urgent', 'sticktask' ),
			'reply_placeholder' => __( 'Write a reply…', 'sticktask' ),
			'replies'           => __( 'Replies', 'sticktask' ),
			'activity'          => __( 'Activity', 'sticktask' ),
			'history'           => __( 'History', 'sticktask' ),
			'send'              => __( 'Send reply', 'sticktask' ),
			'workspace_notes'   => __( 'Workspace notes', 'sticktask' ),
			'show_more'         => __( 'Show more', 'sticktask' ),
			'show_less'         => __( 'Show less', 'sticktask' ),
			'untitled'          => __( 'Untitled', 'sticktask' ),
			'actions'           => __( 'Note actions', 'sticktask' ),
			'change_status'     => __( 'Change status', 'sticktask' ),
			'pin'               => __( 'Pin', 'sticktask' ),
			'unpin'             => __( 'Unpin', 'sticktask' ),
			'copy_link'         => __( 'Copy link', 'sticktask' ),
			'delete'            => __( 'Delete', 'sticktask' ),
			'delete_confirm'    => __( 'Move this note to the trash?', 'sticktask' ),
			'link_copied'       => __( 'Link copied', 'sticktask' ),
			'copy_failed'       => __( 'Copy failed', 'sticktask' ),
			'note_deleted'      => __( 'Note deleted', 'sticktask' ),
			'note_pinned'       => __( 'Note pinned', 'sticktask' ),
			'note_unpinned'     => __( 'Note unpinned', 'sticktask' ),
			'note_updated'      => __( 'Note updated', 'sticktask' ),
			'note_created'      => __( 'Note created', 'sticktask' ),
			'status_updated'    => __( 'Status updated', 'sticktask' ),
			'reply_sent'        => __( 'Reply sent', 'sticktask' ),
			'settings_saved'    => __( 'Settings saved', 'sticktask' ),
			'marked_read'       => __( 'All notes marked as read', 'sticktask' ),
			'dark_on'           => __( 'Dark mode on', 'sticktask' ),
			'dark_off'          => __( 'Dark mode off', 'sticktask' ),
			'no_users'          => __( 'No users found', 'sticktask' ),
			'no_access'         => __( '(no StickTask access)', 'sticktask' ),
			'pinned'            => __( 'Pinned', 'sticktask' ),
			'overdue'           => __( 'Overdue', 'sticktask' ),
			/* translators: %s: due date. */
			'due'               => __( 'Due %s', 'sticktask' ),
			'tl_created_note'   => __( 'created this note', 'sticktask' ),
			'tl_edited_note'    => __( 'edited the note', 'sticktask' ),
			'tl_deleted_note'   => __( 'deleted the note', 'sticktask' ),
			'tl_added_reply'    => __( 'replied', 'sticktask' ),
			'tl_pinned_note'    => __( 'pinned the note', 'sticktask' ),
			'tl_unpinned_note'  => __( 'unpinned the note', 'sticktask' ),
			/* translators: 1: previous status, 2: new status. */
			'tl_status'         => __( 'changed status %1$s → %2$s', 'sticktask' ),
			/* translators: 1: previous priority, 2: new priority. */
			'tl_priority'       => __( 'changed priority %1$s → %2$s', 'sticktask' ),
			/* translators: %s: due date. */
			'tl_due'            => __( 'set the due date to %s', 'sticktask' ),
			'tl_due_cleared'    => __( 'removed the due date', 'sticktask' ),
			/* translators: %s: user display name. */
			'tl_reassigned'     => __( 'reassigned to %s', 'sticktask' ),
			/* translators: %s: user display name. */
			'tl_mentioned'      => __( 'mentioned %s', 'sticktask' ),
		);
	}

	/**
	 * Enqueue the widget for users with access only.
	 */
	public static function enqueue_scripts() {
		if ( ! StickTask_Access::user_can_access() ) {
			return;
		}

		wp_enqueue_style( 'sticktask-css', STICKTASK_PLUGIN_URL . 'assets/css/admin.css', array(), STICKTASK_VERSION );
		wp_enqueue_script( 'sticktask-js', STICKTASK_PLUGIN_URL . 'assets/js/admin.js', array(), STICKTASK_VERSION, true );

		$user_id = get_current_user_id();
		$config  = array(
			'apiBase'     => esc_url_raw( rest_url( StickTask_REST_API::NAMESPACE_V1 ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'userId'      => $user_id,
			'storageKey'  => 'sticktask_' . get_current_blog_id() . '_' . $user_id,
			'editBase'    => esc_url_raw( admin_url( 'post.php' ) ),
			'isFrontend'  => ! is_admin(),
			'currentPage' => self::get_current_page_id(),
			'i18n'        => self::get_i18n(),
		);
		wp_add_inline_script( 'sticktask-js', 'var sticktaskData = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Print the widget markup for users with access only.
	 */
	public static function render_floating_container() {
		if ( ! StickTask_Access::user_can_access() ) {
			return;
		}
		$current_page_id = self::get_current_page_id();
		?>
		<div id="sticktask-app" role="region" aria-label="<?php esc_attr_e( 'StickTask workspace notes', 'sticktask' ); ?>">
			<div class="nf-minimized-pill" id="nf-minimized-pill" role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Open StickTask', 'sticktask' ); ?>">
				<span class="nf-pill-logo" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg></span>
				<span class="nf-pill-text">StickTask</span>
				<span class="nf-unread-badge" id="nf-unread-badge" style="display:none">0</span>
			</div>
			<div class="nf-header" id="nf-drag-handle">
				<div class="nf-brand">
					<div class="nf-brand-title"><span class="nf-logo" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg></span>StickTask</div>
					<div class="nf-brand-subtitle"><?php esc_html_e( 'Workspace notes', 'sticktask' ); ?></div>
				</div>
				<div class="nf-header-actions">
					<button type="button" class="nf-icon-btn primary" id="nf-new-note-btn" title="<?php esc_attr_e( 'New Note', 'sticktask' ); ?>" aria-label="<?php esc_attr_e( 'New Note', 'sticktask' ); ?>"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></button>
					<button type="button" class="nf-icon-btn nf-settings-btn" title="<?php esc_attr_e( 'Settings', 'sticktask' ); ?>" aria-label="<?php esc_attr_e( 'Settings', 'sticktask' ); ?>"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></button>
					<button type="button" class="nf-icon-btn nf-minimize-btn" id="nf-minimize-btn" title="<?php esc_attr_e( 'Minimize', 'sticktask' ); ?>" aria-label="<?php esc_attr_e( 'Minimize', 'sticktask' ); ?>"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/></svg></button>
				</div>
			</div>
			<div class="nf-toolbar">
				<div class="nf-search-box"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg><input type="search" id="nf-search-input" placeholder="<?php esc_attr_e( 'Search notes...', 'sticktask' ); ?>" aria-label="<?php esc_attr_e( 'Search notes', 'sticktask' ); ?>" autocomplete="off" /></div>
				<div class="nf-filters" id="nf-status-filters" role="group" aria-label="<?php esc_attr_e( 'Filter notes', 'sticktask' ); ?>">
					<button type="button" class="nf-filter-chip active" data-status="all" aria-pressed="true"><?php esc_html_e( 'All', 'sticktask' ); ?> <span class="nf-filter-count" id="count-all">0</span></button>
					<button type="button" class="nf-filter-chip" data-status="todo" aria-pressed="false"><?php esc_html_e( 'To Do', 'sticktask' ); ?> <span class="nf-filter-count" id="count-todo">0</span></button>
					<button type="button" class="nf-filter-chip" data-status="in_progress" aria-pressed="false"><?php esc_html_e( 'In Progress', 'sticktask' ); ?> <span class="nf-filter-count" id="count-progress">0</span></button>
					<button type="button" class="nf-filter-chip" data-status="completed" aria-pressed="false"><?php esc_html_e( 'Completed', 'sticktask' ); ?> <span class="nf-filter-count" id="count-completed">0</span></button>
					<?php if ( $current_page_id > 0 ) : ?>
					<button type="button" class="nf-filter-chip nf-page-chip" data-page="<?php echo esc_attr( $current_page_id ); ?>" aria-pressed="false"><?php esc_html_e( 'This Page', 'sticktask' ); ?></button>
					<?php endif; ?>
				</div>
			</div>
			<div class="nf-notes-container" id="nf-notes-list" aria-live="polite"><div class="nf-loading"><?php esc_html_e( 'Loading workspace notes...', 'sticktask' ); ?></div></div>
			<div id="nf-global-dropdown" class="nf-dropdown" role="menu"></div>
		</div>

		<div id="sticktask-modal-root" class="nf-modal-root" aria-hidden="true">
			<div class="nf-modal-backdrop" data-action="modal-close"></div>
			<div class="nf-modal" role="dialog" aria-modal="true" aria-labelledby="nf-modal-title">
				<div class="nf-modal-head"><h3 id="nf-modal-title"></h3><button type="button" class="nf-icon-btn" data-action="modal-close" aria-label="<?php esc_attr_e( 'Close', 'sticktask' ); ?>"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button></div>
				<div class="nf-modal-body">
					<label class="nf-field"><span class="nf-label-title"></span><input type="text" id="nf-m-title" maxlength="200" autocomplete="off" /></label>
					<label class="nf-field"><span class="nf-label-desc"></span><textarea id="nf-m-content" rows="4"></textarea></label>
					<div class="nf-field-row">
						<label class="nf-field"><span class="nf-label-assignee"></span><select id="nf-m-assignee"></select></label>
						<label class="nf-field"><span class="nf-label-status"></span><select id="nf-m-status"></select></label>
					</div>
					<div class="nf-field-row">
						<label class="nf-field"><span class="nf-label-priority"></span><select id="nf-m-priority"></select></label>
						<label class="nf-field"><span class="nf-label-due"></span><input type="date" id="nf-m-due" /></label>
					</div>
					<?php if ( $current_page_id > 0 ) : ?>
					<label class="nf-check"><input type="checkbox" id="nf-m-page" /> <span class="nf-label-page"></span></label>
					<?php endif; ?>
				</div>
				<div class="nf-modal-foot"><button type="button" class="nf-btn-ghost" data-action="modal-close"></button><button type="button" class="nf-btn-primary" id="nf-m-save"></button></div>
			</div>
		</div>

		<div id="sticktask-settings-root" class="nf-modal-root" aria-hidden="true">
			<div class="nf-modal-backdrop" data-action="settings-close"></div>
			<div class="nf-modal" role="dialog" aria-modal="true" aria-labelledby="nf-settings-title">
				<div class="nf-modal-head"><h3 id="nf-settings-title"></h3><button type="button" class="nf-icon-btn" data-action="settings-close" aria-label="<?php esc_attr_e( 'Close', 'sticktask' ); ?>"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button></div>
				<div class="nf-modal-body">
					<div class="nf-setting-row">
						<div>
							<div class="nf-setting-title nf-set-sound-title" id="nf-set-sound-label"></div>
							<div class="nf-setting-desc nf-set-sound-desc"></div>
						</div>
						<label class="nf-switch"><input type="checkbox" id="nf-set-sound" aria-labelledby="nf-set-sound-label" checked><span class="nf-slider"></span></label>
					</div>
					<div class="nf-setting-row">
						<div>
							<div class="nf-setting-title nf-set-notif-title"></div>
							<div class="nf-setting-desc nf-set-notif-desc"></div>
						</div>
						<button type="button" class="nf-btn-ghost" id="nf-mark-read-btn"></button>
					</div>
					<div class="nf-setting-row">
						<div>
							<div class="nf-setting-title nf-set-dark-title" id="nf-set-dark-label"></div>
							<div class="nf-setting-desc nf-set-dark-desc"></div>
						</div>
						<label class="nf-switch"><input type="checkbox" id="nf-set-dark" aria-labelledby="nf-set-dark-label"><span class="nf-slider"></span></label>
					</div>
					<div class="nf-setting-row">
						<div>
							<div class="nf-setting-title nf-set-pos-title"></div>
							<div class="nf-setting-desc nf-set-pos-desc"></div>
						</div>
						<button type="button" class="nf-btn-ghost" id="nf-reset-pos-btn"></button>
					</div>
					<div class="nf-about">
						<strong>StickTask v<?php echo esc_html( STICKTASK_VERSION ); ?></strong><br>
						<span class="nf-set-about"></span>
					</div>
				</div>
			</div>
		</div>
		<div id="sticktask-toast-container" role="status" aria-live="polite"></div>
		<?php
	}
}
