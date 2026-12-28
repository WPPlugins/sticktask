<?php
/**
 * Uninstall StickTask: removes only StickTask-owned data.
 *
 * Deletes every `sticktask_note` post (any status, including trashed), its
 * revisions, meta and `sticktask_reply` comments, plus the StickTask user meta.
 * On multisite, runs for every site in the network.
 *
 * @package StickTask
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove StickTask data from the current site.
 */
function sticktask_uninstall_site() {
	$sticktask_statuses = array_keys( get_post_stati() );
	$sticktask_seen     = array();

	do {
		$sticktask_notes = get_posts(
			array(
				'post_type'      => 'sticktask_note',
				'post_status'    => $sticktask_statuses,
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		// Stop if a batch repeats (a note could not be deleted) to avoid looping forever.
		$sticktask_notes = array_diff( $sticktask_notes, $sticktask_seen );
		foreach ( $sticktask_notes as $sticktask_post_id ) {
			$sticktask_seen[] = $sticktask_post_id;
			// wp_delete_post() also removes the note's meta, revisions and comments.
			wp_delete_post( $sticktask_post_id, true );
		}
	} while ( ! empty( $sticktask_notes ) );

	// Any StickTask replies left without a parent note.
	$sticktask_replies = get_comments(
		array(
			'type'   => 'sticktask_reply',
			'status' => 'any',
			'fields' => 'ids',
		)
	);
	foreach ( $sticktask_replies as $sticktask_comment_id ) {
		wp_delete_comment( $sticktask_comment_id, true );
	}
}

if ( is_multisite() ) {
	$sticktask_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $sticktask_site_ids as $sticktask_site_id ) {
		switch_to_blog( $sticktask_site_id );
		sticktask_uninstall_site();
		restore_current_blog();
	}
} else {
	sticktask_uninstall_site();
}

// User meta is network-wide: delete it once for all users.
delete_metadata( 'user', 0, 'sticktask_last_read', '', true );
delete_metadata( 'user', 0, 'sticktask_sound', '', true );
