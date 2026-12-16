<?php
/**
 * Settings: WooCommerce → Omnibus → Settings (a WooCommerce settings tab).
 *
 * @package Wtyczkownia\Omnibus
 */

namespace Wtyczkownia\Omnibus;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Settings {

	const TAB = 'wtyczkownia-omnibus';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_settings_pages', array( __CLASS__, 'add_page' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Plugin::OPTION . '[days]', array( __CLASS__, 'sanitize_days' ) );
		add_action( 'update_option_' . Plugin::OPTION, array( __CLASS__, 'on_change' ), 10, 2 );
	}

	/**
	 * URL.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB );
	}

	/**
	 * Register the tab.
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public static function add_page( $pages ) {
		require_once WTYCZKOWNIA_OMNIBUS_DIR . 'includes/class-settings-page.php';
		$pages[] = new Settings_Page();
		return $pages;
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public static function fields() {
		$o     = Plugin::OPTION;
		$d     = Plugin::defaults();
		$field = static function ( $key, $args ) use ( $o, $d ) {
			return array_merge(
				array(
					'id'      => $o . '[' . $key . ']',
					'default' => $d[ $key ] ?? '',
				),
				$args
			);
		};

		$fields = array(
			array(
				'type'  => 'title',
				'id'    => 'wtyo_show',
				'title' => __( 'Where to show the lowest price', 'wtyczkownia-omnibus' ),
				'desc'  => __( 'It appears only next to reduced products. The EU rules ask for it wherever you announce the reduction, so keep all places on.', 'wtyczkownia-omnibus' ),
			),
			$field( 'show_product', array( 'title' => __( 'Show in', 'wtyczkownia-omnibus' ), 'type' => 'checkbox', 'desc' => __( 'Product page, also for the selected variation', 'wtyczkownia-omnibus' ), 'checkboxgroup' => 'start' ) ),
			$field( 'show_lists', array( 'type' => 'checkbox', 'desc' => __( 'Shop, categories, search, related products and product blocks', 'wtyczkownia-omnibus' ), 'checkboxgroup' => '' ) ),
			$field( 'show_cart', array( 'type' => 'checkbox', 'desc' => __( 'Cart and checkout', 'wtyczkownia-omnibus' ), 'checkboxgroup' => 'end', 'desc_tip' => sprintf( /* translators: %s: shortcode */ __( 'Page builder? Put the shortcode %s in the product template.', 'wtyczkownia-omnibus' ), '<code>[' . Plugin::SHORTCODE . ']</code>' ) ) ),
			array( 'type' => 'sectionend', 'id' => 'wtyo_show' ),

			array(
				'type'  => 'title',
				'id'    => 'wtyo_text',
				'title' => __( 'Texts', 'wtyczkownia-omnibus' ),
				/* translators: {price} and {days} are placeholders: keep them */
				'desc'  => __( '{price} is replaced with the price and {days} with the number of days. Empty = the default text in the language of your shop. Say clearly what the price means: words like "Omnibus price" or "was" are not enough.', 'wtyczkownia-omnibus' ),
			),
			$field( 'text', array( 'title' => __( 'Text', 'wtyczkownia-omnibus' ), 'type' => 'text', 'placeholder' => __( 'Lowest price in the {days} days before the reduction: {price}', 'wtyczkownia-omnibus' ) ) ),
			$field( 'text_new', array( 'title' => __( 'Text for new products', 'wtyczkownia-omnibus' ), 'type' => 'text', 'placeholder' => __( 'Lowest price since the product was introduced: {price}', 'wtyczkownia-omnibus' ), 'desc_tip' => __( 'For products offered for a shorter time than the number of days below.', 'wtyczkownia-omnibus' ) ) ),
			array( 'type' => 'sectionend', 'id' => 'wtyo_text' ),

			array(
				'type'  => 'title',
				'id'    => 'wtyo_rules',
				'title' => __( 'Calculation', 'wtyczkownia-omnibus' ),
			),
			$field( 'days', array( 'title' => __( 'Days before the reduction', 'wtyczkownia-omnibus' ), 'type' => 'number', 'css' => 'width:90px', 'custom_attributes' => array( 'min' => 30, 'step' => 1 ), 'desc_tip' => __( 'The law asks for at least 30 days.', 'wtyczkownia-omnibus' ) ) ),
			$field(
				'no_history',
				array(
					'title'   => __( 'When no earlier price is known', 'wtyczkownia-omnibus' ),
					'type'    => 'select',
					'options' => array(
						'hide'    => __( 'Show nothing', 'wtyczkownia-omnibus' ),
						'regular' => __( 'Show the regular price', 'wtyczkownia-omnibus' ),
					),
					'desc'    => __( 'This happens when the sale was already running when you installed the plugin. Choose the regular price only if these products had no other sale in the 30 days before. Otherwise add the earlier price in the price history of the product.', 'wtyczkownia-omnibus' ),
				)
			),
			$field( 'delete_data', array( 'title' => __( 'When deleting the plugin', 'wtyczkownia-omnibus' ), 'type' => 'checkbox', 'desc' => __( 'Also delete the price history of all products', 'wtyczkownia-omnibus' ), 'desc_tip' => __( 'Keep it if you may need to prove your past prices.', 'wtyczkownia-omnibus' ) ) ),
			array( 'type' => 'sectionend', 'id' => 'wtyo_rules' ),
		);

		/**
		 * Filter the settings (the PRO add-on adds its own).
		 *
		 * @param array $fields Fields.
		 */
		return apply_filters( 'wtyczkownia_omnibus_settings', $fields );
	}

	/**
	 * At least 30 days.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_days( $value ) {
		return (string) max( 30, absint( $value ) );
	}

	/**
	 * Other number of days: calculate all products again in the background.
	 *
	 * @param mixed $old Old options.
	 * @param mixed $new New options.
	 */
	public static function on_change( $old, $new ) {
		$days = static function ( $options ) {
			return max( 30, (int) ( is_array( $options ) ? ( $options['days'] ?? 30 ) : 30 ) );
		};
		if ( $days( $old ) !== $days( $new ) ) {
			update_option( Install::SCAN_OPTION, 'recalc', true );
		}
	}
}
