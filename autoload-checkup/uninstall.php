<?php
/**
 * Remove Autoload Checkup data when the plugin is deleted.
 *
 * Only the list of options stopped from its screen is removed. The autoload
 * changes themselves stay, so the site keeps the speed-up.
 *
 * @package AutoloadCheckup
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! is_multisite() ) {
	delete_option( 'autoload_checkup_stopped' );
	return;
}

// On multisite the list is stored per site, so clear it on every site, not just the current one.
foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
	switch_to_blog( $site_id );
	delete_option( 'autoload_checkup_stopped' );
	restore_current_blog();
}
