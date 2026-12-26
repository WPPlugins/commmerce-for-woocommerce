<?php
/**
 * Plugin Name:          Commmerce Connector for WooCommerce
 * Plugin URI:           https://commmerce.com/
 * Description:          Connect your WooCommerce store to Commmerce: sync products, stock, customers and orders to your Commmerce account.
 * Version:              0.1.1
 * Requires at least:    6.7
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.9
 * WC tested up to:      11.3
 * Author:               Commmerce
 * Author URI:           https://commmerce.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          commmerce-for-woocommerce
 *
 * Thin on purpose (docs/woocommerce-connector-plan.md section 8): the sync
 * runs in the Commmerce connector service, not in this plugin. This plugin
 * lets the merchant connect and link, and shows the sync status the
 * connector reports. Nothing is sent to Commmerce until the merchant clicks
 * Connect.
 *
 * @package Commmerce_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'COMMMERCE_WC_VERSION', '0.1.1' );
define( 'COMMMERCE_WC_FILE', __FILE__ );
define( 'COMMMERCE_WC_DIR', plugin_dir_path( __FILE__ ) );

/*
 * Which of the Commmerce plugins this is: DeliveryHub, Commmerce POS or
 * Commmerce. One source, three builds (plugin/build.mjs), and includes/app.php
 * is the only file that differs in substance between them.
 */
require_once COMMMERCE_WC_DIR . 'includes/app.php';

/*
 * Where the Commmerce connector lives. Overridable in wp-config.php for
 * local development (dev/woo sets it).
 */
if ( ! defined( 'COMMMERCE_CONNECTOR_URL' ) ) {
	define( 'COMMMERCE_CONNECTOR_URL', 'https://connector.commmerceapps.com' );
}

/*
 * Compatibility declarations. Both are required for the WooCommerce
 * Marketplace: HPOS because every new extension must support it, blocks
 * because the Cart and Checkout blocks are the default checkout. This plugin
 * reads orders only through WooCommerce's own order objects and does not
 * touch checkout, so both are true.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', COMMMERCE_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', COMMMERCE_WC_FILE, true );
		}
	}
);

require_once COMMMERCE_WC_DIR . 'includes/class-commmerce-keys.php';
require_once COMMMERCE_WC_DIR . 'includes/class-commmerce-connector.php';
require_once COMMMERCE_WC_DIR . 'includes/class-commmerce-environment.php';
require_once COMMMERCE_WC_DIR . 'includes/class-commmerce-admin.php';
require_once COMMMERCE_WC_DIR . 'includes/class-commmerce-privacy.php';
require_once COMMMERCE_WC_DIR . 'includes/class-commmerce-tracking.php';

add_action(
	'plugins_loaded',
	static function () {
		/*
		 * "Requires Plugins" stops activation without WooCommerce on WP 6.5+,
		 * but WooCommerce can still be deactivated afterwards.
		 */
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		Commmerce_Admin::init();
		Commmerce_Privacy::init();
		Commmerce_Tracking::init();
	}
);
