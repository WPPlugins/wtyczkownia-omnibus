<?php
/**
 * Bootstrap and shared helpers.
 *
 * @package Wtyczkownia\Omnibus
 */

namespace Wtyczkownia\Omnibus;

defined( 'ABSPATH' ) || exit;

/**
 * Main class.
 */
final class Plugin {

	const OPTION    = 'wtyczkownia_omnibus';
	const SHORTCODE = 'wtyczkownia_omnibus';
	const SITE_URL  = 'https://wtyczkownia.pl/';

	/**
	 * Load everything once WooCommerce is there.
	 */
	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Omnibus Price History needs WooCommerce.', 'wtyczkownia-omnibus' ) . '</p></div>';
				}
			);
			return;
		}

		foreach ( array( 'calculator', 'prices', 'recorder', 'frontend', 'settings', 'admin' ) as $file ) {
			require_once WTYCZKOWNIA_OMNIBUS_DIR . 'includes/class-' . $file . '.php';
		}

		Install::maybe_update();
		Recorder::init();
		Frontend::init();
		Settings::init();
		Admin::init();

		add_filter( 'plugin_action_links_' . plugin_basename( WTYCZKOWNIA_OMNIBUS_FILE ), array( __CLASS__, 'action_links' ) );

		/**
		 * The plugin is loaded (the PRO add-on hooks in here).
		 */
		do_action( 'wtyczkownia_omnibus_loaded' );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'days'         => '30',
			'show_product' => 'yes',
			'show_lists'   => 'yes',
			'show_cart'    => 'yes',
			'text'         => '',
			'text_new'     => '',
			// hide = say nothing we do not know; regular = the shop confirms there was no other sale.
			'no_history'   => 'hide',
			'delete_data'  => 'no',
		);
	}

	/**
	 * A setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function setting( $key ) {
		$options  = (array) get_option( self::OPTION, array() );
		$defaults = self::defaults();
		return array_key_exists( $key, $options ) ? $options[ $key ] : ( $defaults[ $key ] ?? '' );
	}

	/**
	 * Days before the reduction (the law: at least 30).
	 *
	 * @return int
	 */
	public static function days() {
		return max( 30, (int) self::setting( 'days' ) );
	}

	/**
	 * Text shown next to the price; {price} and {days} are replaced.
	 *
	 * @param bool $new The product has been on sale in the shop for less than 30 days.
	 * @return string
	 */
	public static function text( $new = false ) {
		$text = trim( (string) self::setting( $new ? 'text_new' : 'text' ) );
		if ( '' === $text ) {
			$text = $new
				/* translators: {price} is replaced with the price: keep it */
				? __( 'Lowest price since the product was introduced: {price}', 'wtyczkownia-omnibus' )
				/* translators: {days} and {price} are replaced: keep them */
				: __( 'Lowest price in the {days} days before the reduction: {price}', 'wtyczkownia-omnibus' );
		}
		if ( false === strpos( $text, '{price}' ) ) {
			$text .= ' {price}';
		}
		return str_replace( '{days}', (string) self::days(), $text );
	}

	/**
	 * Plugins screen link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( Settings::url() ) . '">' . esc_html__( 'Settings', 'wtyczkownia-omnibus' ) . '</a>' );
		return $links;
	}
}
