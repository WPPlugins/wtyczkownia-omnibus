<?php
/**
 * Plugin Name:          Wtyczkownia - Omnibus Price History for WooCommerce
 * Plugin URI:           https://wtyczkownia.pl/wtyczki/omnibus-woocommerce/
 * Description:          EU Omnibus rules for WooCommerce: keeps the price history of every product and shows the lowest price in the 30 days before a reduction. Wrong past prices can be left out with one checkbox.
 * Version:              1.0.0
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Wtyczkownia
 * Author URI:           https://wtyczkownia.pl/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          wtyczkownia-omnibus
 * Domain Path:          /languages
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package Wtyczkownia\Omnibus
 */

defined( 'ABSPATH' ) || exit;

define( 'WTYCZKOWNIA_OMNIBUS_VERSION', '1.0.0' );
define( 'WTYCZKOWNIA_OMNIBUS_FILE', __FILE__ );
define( 'WTYCZKOWNIA_OMNIBUS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WTYCZKOWNIA_OMNIBUS_URL', plugin_dir_url( __FILE__ ) );

require_once WTYCZKOWNIA_OMNIBUS_DIR . 'includes/class-plugin.php';
require_once WTYCZKOWNIA_OMNIBUS_DIR . 'includes/class-install.php';

register_activation_hook( __FILE__, array( \Wtyczkownia\Omnibus\Install::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Wtyczkownia\Omnibus\Install::class, 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( \Wtyczkownia\Omnibus\Plugin::class, 'boot' ), 20 );
