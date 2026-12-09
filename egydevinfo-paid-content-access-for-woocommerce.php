<?php
/**
 * Plugin Name: EgyDevInfo Paid Content Access for WooCommerce
 * Description: Opens paid lessons, courses or workshops for a buyer once WooCommerce confirms the payment.
 * Version: 0.8.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: EgyDevInfo.com - Egypt Web Developers
 * Author URI: https://www.egydevinfo.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: egydevinfo-paid-content-access-for-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EGYDEVINFO_PCA_VERSION', '0.8.0' );
define( 'EGYDEVINFO_PCA_DIR', plugin_dir_path( __FILE__ ) );
define( 'EGYDEVINFO_PCA_MAIN', __FILE__ );

require_once EGYDEVINFO_PCA_DIR . 'includes/class-paid-content-item.php';
require_once EGYDEVINFO_PCA_DIR . 'includes/class-access.php';
require_once EGYDEVINFO_PCA_DIR . 'includes/class-orders.php';
require_once EGYDEVINFO_PCA_DIR . 'includes/class-integrations.php';
require_once EGYDEVINFO_PCA_DIR . 'includes/class-storage.php';
require_once EGYDEVINFO_PCA_DIR . 'includes/class-stream.php';
require_once EGYDEVINFO_PCA_DIR . 'includes/class-migrate.php';
require_once EGYDEVINFO_PCA_DIR . 'includes/class-frontend.php';
require_once EGYDEVINFO_PCA_DIR . 'includes/class-admin.php';

function egydevinfo_pca_boot() {
	EgyDevInfo_Paid_Content_Item::init();
	EgyDevInfo_Paid_Content_Frontend::init();
	EgyDevInfo_Paid_Content_Stream::init();
	EgyDevInfo_Paid_Content_Admin::init();
	EgyDevInfo_Paid_Content_Migrate::init();

	if ( class_exists( 'WooCommerce' ) ) {
		EgyDevInfo_Paid_Content_Orders::init();
	}
}
add_action( 'plugins_loaded', 'egydevinfo_pca_boot' );

/**
 * Registers the item post type and the My Account endpoint once, then flushes
 * rewrite rules so the new URLs work immediately after activation.
 */
function egydevinfo_pca_activate() {
	EgyDevInfo_Paid_Content_Item::register();
	EgyDevInfo_Paid_Content_Frontend::add_endpoints();
	EgyDevInfo_Paid_Content_Storage::ensure_dir();
	EgyDevInfo_Paid_Content_Stream::ensure_dir();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'egydevinfo_pca_activate' );

function egydevinfo_pca_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'egydevinfo_pca_deactivate' );
