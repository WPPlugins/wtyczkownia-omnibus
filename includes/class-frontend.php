<?php
/**
 * Shop: the lowest price next to every reduced price.
 *
 * @package Wtyczkownia\Omnibus
 */

namespace Wtyczkownia\Omnibus;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend.
 */
class Frontend {

	/**
	 * Hooks.
	 */
	public static function init() {
		// Everything that shows a price uses this filter: classic templates, blocks, the selected variation.
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 100, 2 );
		add_filter( 'woocommerce_show_variation_price', array( __CLASS__, 'show_variation_price' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_shortcode( Plugin::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * A few lines of CSS: own line, the theme's colour, readable size.
	 */
	public static function styles() {
		wp_register_style( 'wtyczkownia-omnibus', false, array(), WTYCZKOWNIA_OMNIBUS_VERSION );
		wp_enqueue_style( 'wtyczkownia-omnibus' );
		wp_add_inline_style( 'wtyczkownia-omnibus', '.wtyo-lowest{display:block;margin-top:.35em;font-size:max(13px,.75em);font-weight:400;line-height:1.4;color:inherit;opacity:1;text-decoration:none}.wtyo-lowest .amount{font-size:inherit;font-weight:600;color:inherit}' );
	}

	/**
	 * What to show for a product: the amount, as entered in the product.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array|null price, new, child.
	 */
	public static function lowest( $product ) {
		$result = null;
		/**
		 * Filter whether the shop announces a reduction of this product (PRO: also with a code).
		 *
		 * @param bool        $reduced Reduced.
		 * @param \WC_Product $product Product or variation.
		 */
		if ( ! $product->is_type( 'grouped' ) && apply_filters( 'wtyczkownia_omnibus_reduced', $product->is_on_sale(), $product ) ) {
			$data = Prices::get( $product );
			if ( ! empty( $data['on_sale'] ) ) {
				if ( null !== $data['lowest'] ) {
					$result = array(
						'price' => (float) $data['lowest'],
						'new'   => 'new' === $data['state'],
						'child' => (int) ( $data['child'] ?? 0 ),
					);
				} elseif ( 'regular' === Plugin::setting( 'no_history' ) && null !== $data['regular'] ) {
					$result = array(
						'price' => (float) $data['regular'],
						'new'   => false,
						'child' => (int) ( $data['child'] ?? 0 ),
					);
				}
			}
		}

		if ( $result ) {
			$result['price'] = self::convert( $result['price'], $product );
			$result          = null === $result['price'] ? null : $result;
		}

		/**
		 * Filter the lowest price of a product (null = show nothing).
		 *
		 * @param array|null  $result  price (as entered in the product), new, child.
		 * @param \WC_Product $product Product or variation.
		 */
		return apply_filters( 'wtyczkownia_omnibus_lowest', $result, $product );
	}

	/**
	 * The history is kept in the currency of the shop. A customer who sees another currency must not get
	 * the same number with another symbol: without a conversion nothing is shown.
	 *
	 * @param float       $price   Price in the currency of the shop.
	 * @param \WC_Product $product Product or variation.
	 * @return float|null
	 */
	public static function convert( $price, $product ) {
		$same = get_woocommerce_currency() === get_option( 'woocommerce_currency' );
		/**
		 * Filter the amount in the currency the customer sees (PRO converts it).
		 *
		 * @param float|null  $amount  Amount, null = not known.
		 * @param float       $price   Price in the currency of the shop.
		 * @param \WC_Product $product Product or variation.
		 */
		$amount = $same ? $price : apply_filters( 'wtyczkownia_omnibus_convert', null, $price, $product );
		return null === $amount ? null : (float) $amount;
	}

	/**
	 * Amount with or without tax, like the other prices of the shop.
	 *
	 * @param \WC_Product $product Product.
	 * @param float       $price   Price.
	 * @param bool        $cart    In the cart.
	 * @return string HTML.
	 */
	public static function amount( $product, $price, $cart = false ) {
		if ( $cart && 'incl' === get_option( 'woocommerce_tax_display_cart' ) ) {
			$price = wc_get_price_including_tax( $product, array( 'price' => $price ) );
		} elseif ( $cart ) {
			$price = wc_get_price_excluding_tax( $product, array( 'price' => $price ) );
		} else {
			$price = wc_get_price_to_display( $product, array( 'price' => $price ) );
		}
		return wc_price( $price );
	}

	/**
	 * The line under the price.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string HTML, empty when there is nothing to show.
	 */
	public static function html( $product ) {
		$lowest = self::lowest( $product );
		if ( ! $lowest ) {
			return '';
		}
		$text = str_replace( '{price}', self::amount( $product, $lowest['price'] ), esc_html( Plugin::text( $lowest['new'] ) ) );
		if ( $lowest['child'] ) {
			$child = wc_get_product( $lowest['child'] );
			if ( $child ) {
				$text .= ' (' . esc_html( wc_get_formatted_variation( $child, true, false, false ) ) . ')';
			}
		}

		/**
		 * Filter the line under the price.
		 *
		 * @param string      $html    HTML.
		 * @param \WC_Product $product Product or variation.
		 */
		return (string) apply_filters( 'wtyczkownia_omnibus_html', '<small class="wtyo-lowest">' . $text . '</small>', $product );
	}

	/**
	 * Add the line to the price.
	 *
	 * @param string      $html    Price.
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		if ( '' === (string) $html || ! $product instanceof \WC_Product || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $html;
		}
		$main = $product->is_type( 'variation' ) || ( did_action( 'wp' ) && is_product() && get_queried_object_id() === $product->get_id() );
		if ( 'yes' !== Plugin::setting( $main ? 'show_product' : 'show_lists' ) ) {
			return $html;
		}
		return $html . self::html( $product );
	}

	/**
	 * WooCommerce hides the price of the selected variation when all variations cost the same:
	 * show it when their lowest prices are different.
	 *
	 * @param bool        $show    Show.
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	public static function show_variation_price( $show, $product ) {
		if ( ! $show && 'yes' === Plugin::setting( 'show_product' ) && self::lowest( $product ) ) {
			$data = Prices::get( $product );
			return ! empty( $data['differ'] );
		}
		return $show;
	}

	/**
	 * Cart and checkout, classic and blocks.
	 *
	 * @param array $data Item data.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function cart_item( $data, $item ) {
		$product = $item['data'] ?? null;
		if ( 'yes' !== Plugin::setting( 'show_cart' ) || ! $product instanceof \WC_Product ) {
			return $data;
		}
		$lowest = self::lowest( $product );
		if ( ! $lowest ) {
			return $data;
		}
		$price = trim( html_entity_decode( wp_strip_all_tags( self::amount( $product, $lowest['price'], true ) ), ENT_QUOTES, 'UTF-8' ) );
		$parts = explode( '{price}', Plugin::text( $lowest['new'] ), 2 );
		$data[] = array(
			'key'   => rtrim( $parts[0], ': ' ),
			'value' => $price . $parts[1],
		);
		return $data;
	}

	/**
	 * Shortcode for page builders: [wtyczkownia_omnibus] or [wtyczkownia_omnibus id="12"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts    = shortcode_atts( array( 'id' => 0 ), $atts, Plugin::SHORTCODE );
		$product = wc_get_product( absint( $atts['id'] ) ? absint( $atts['id'] ) : get_the_ID() );
		return $product ? self::html( $product ) : '';
	}
}
