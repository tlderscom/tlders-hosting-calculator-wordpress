<?php
/**
 * TLDers Hosting Calculator uninstall.
 *
 * Settings are kept unless "Delete a TLDers plugin's data when the plugin is deleted" is ticked on the TLDers dashboard.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;


if ( ! get_option( 'tlders_delete_data' ) ) {
	return;
}

global $wpdb;
delete_option( 'tlders_calculator' );
