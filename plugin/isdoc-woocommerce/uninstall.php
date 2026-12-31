<?php
/**
 * ISDOC WooCommerce — Clean Uninstall Handler.
 * Removes plugin options and transient caches.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$isdoc_wc_options = array(
	'isdoc_wc_settings',
	'isdoc_wc_license_key',
	'isdoc_wc_version',
);

foreach ( $isdoc_wc_options as $isdoc_wc_opt ) {
	delete_option( $isdoc_wc_opt );
}

delete_transient( 'isdoc_wc_polar_license_status' );
