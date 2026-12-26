<?php
/**
 * Remove Last Seen data when the plugin is deleted.
 *
 * Visit and login times are user meta, which is shared by every site in a
 * network; the "tracking since" date is stored per site.
 *
 * @package LastSeen
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete both keys for every user in one query each.
delete_metadata( 'user', 0, 'last_seen_at', '', true );
delete_metadata( 'user', 0, 'last_seen_login', '', true );

if ( ! is_multisite() ) {
	delete_option( 'last_seen_since' );
	return;
}

foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
	switch_to_blog( $site_id );
	delete_option( 'last_seen_since' );
	restore_current_blog();
}
