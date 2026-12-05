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

delete_option( 'autoload_checkup_stopped' );
