<?php
/**
 * Plugin Name:       ISDOC WooCommerce
 * Plugin URI:        https://github.com/IberiaTools/isdoc-woocommerce
 * Description:       Generate valid Czech ISDOC 6.0.2 XML invoices from WooCommerce orders. HPOS compatible, zero external tracking, with optional Polar.sh Pro licensing.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Tested up to:      7.2
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   9.5
 * Author:            IberiaTools
 * Author URI:        https://github.com/IberiaTools
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       isdoc-woocommerce
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'ISDOC_WC_VERSION', '0.1.0' );
define( 'ISDOC_WC_PLUGIN_FILE', __FILE__ );
define( 'ISDOC_WC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

require_once ISDOC_WC_PLUGIN_DIR . 'includes/class-isdoc-xml-generator.php';
require_once ISDOC_WC_PLUGIN_DIR . 'includes/class-isdoc-polar.php';
require_once ISDOC_WC_PLUGIN_DIR . 'includes/class-isdoc-admin.php';

/**
 * Bootstrap plugin once all plugins are loaded.
 */
function isdoc_wc_init_plugin(): void {
	load_plugin_textdomain(
		'isdoc-woocommerce',
		false,
		dirname( plugin_basename( ISDOC_WC_PLUGIN_FILE ) ) . '/languages'
	);

	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	$generator = new ISDOC_WC_XML_Generator();
	$polar     = new ISDOC_WC_Polar();
	$admin     = new ISDOC_WC_Admin( $generator, $polar );
	$admin->register_hooks();
}
add_action( 'plugins_loaded', 'isdoc_wc_init_plugin' );

/**
 * Initialize default options on plugin activation without making any outbound requests.
 */
function isdoc_wc_activate_plugin(): void {
	if ( false === get_option( 'isdoc_wc_settings', false ) ) {
		add_option(
			'isdoc_wc_settings',
			array(
				'company_name' => '',
				'ico'          => '',
				'dic'          => '',
				'street'       => '',
				'city'         => '',
				'postcode'     => '',
				'country'      => 'CZ',
				'iban'         => '',
				'bank_account' => '',
				'bank_code'    => '',
				'bic'          => '',
			)
		);
	}
	update_option( 'isdoc_wc_version', ISDOC_WC_VERSION );
}
register_activation_hook( __FILE__, 'isdoc_wc_activate_plugin' );
