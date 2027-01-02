<?php
/**
 * Remove Cron Checkup data when the plugin is deleted.
 *
 * Only the list of events removed from its screen is deleted. Events that
 * were run, removed or put back stay as they are.
 *
 * @package CronCheckup
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! is_multisite() ) {
	delete_option( 'cron_checkup_removed' );
	return;
}

// On multisite the list is stored per site, so clear it on every site, not just the current one.
foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
	switch_to_blog( $site_id );
	delete_option( 'cron_checkup_removed' );
	restore_current_blog();
}
