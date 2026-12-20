<?php
/**
 * Plugin Name: Product Page Layouts for WooCommerce
 * Description: Redesign WooCommerce product pages with full-width, high-converting layouts that work on any theme. Reversible and server-rendered.
 * Version: 0.4.0
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Plugin URI: https://dottechsolution.com.pk/service/product-page-layouts-free/
 * Author: Dot Tech Solution
 * Support: contact@dottechsolution.com.pk
 * Text Domain: product-page-layouts
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
defined( 'ABSPATH' ) || exit;
define( 'PPLAY_FILE', __FILE__ );
define( 'PPLAY_DIR', plugin_dir_path( __FILE__ ) );
define( 'PPLAY_VERSION', '0.4.0' );
// Release maintainer: set the public listing links. Empty values hide the matching buttons.
define( 'PPLAY_REVIEW_URL', 'https://wordpress.org/support/plugin/product-page-layouts/reviews/#new-post' ); // pplay-approved-url
// Tutorial video on YouTube (11-character ID). Nothing is requested from YouTube until the Play button is pressed.
// Override with the pplay_free_tutorial_yt_id filter. An invalid or empty ID hides the video.
if ( ! defined( 'PPLAY_FREE_TUTORIAL_YT_ID' ) ) {
    define( 'PPLAY_FREE_TUTORIAL_YT_ID', 'VELm4Xw4x10' );
}
// Pro links. Override in wp-config.php or with the pplay_pro_url and pplay_trial_url filters.
if ( ! defined( 'PPLAY_PRO_URL' ) ) {
    define( 'PPLAY_PRO_URL', 'https://dottechsolution.com.pk/product-page-layouts-pro/' ); // pplay-approved-url
}
if ( ! defined( 'PPLAY_TRIAL_URL' ) ) {
    define( 'PPLAY_TRIAL_URL', 'https://dottechsolution.com.pk/product-page-layouts-pro-trial/' ); // pplay-approved-url
}
require_once PPLAY_DIR . 'includes/Data.php';
require_once PPLAY_DIR . 'includes/Runtime.php';
require_once PPLAY_DIR . 'includes/Layouts.php';
require_once PPLAY_DIR . 'includes/Admin.php';
require_once PPLAY_DIR . 'includes/Strings.php';
add_action( 'plugins_loaded', static function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', static function () {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Product Page Layouts requires WooCommerce. No product layouts are active.', 'product-page-layouts' ) . '</p></div>';
        } );
        return;
    }
    \PPLAY\Runtime::boot();
    \PPLAY\Admin::boot();
} );
register_activation_hook( __FILE__, static function ( $network_wide = false ) {
    $data = \PPLAY\Store::read();
    $data['safe'] = true;
    \PPLAY\Store::write( $data );
    \PPLAY\Admin::arm_redirect( (bool) $network_wide );
} );
// Compatibility must pass the independent matrix before merge.
add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );
