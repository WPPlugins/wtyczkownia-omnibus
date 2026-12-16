<?php
/**
 * Notices every price change: product screen, quick and bulk edit, import, REST API, scheduled sales, other plugins.
 *
 * @package Wtyczkownia\Omnibus
 */

namespace Wtyczkownia\Omnibus;

defined( 'ABSPATH' ) || exit;

/**
 * Recorder.
 */
class Recorder {

	const SCAN  = 'wtyczkownia_omnibus_scan';
	const DAILY = 'wtyczkownia_omnibus_daily';
	const GROUP = 'wtyczkownia-omnibus';
	const BATCH = 100;

	/**
	 * Products to look at before the request ends: id => source.
	 *
	 * @var array
	 */
	protected static $queue = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_meta' ), 10, 3 );
		}
		foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_new_product_variation', 'woocommerce_update_product_variation' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'queue' ) );
		}
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 5 );

		add_action( self::SCAN, array( __CLASS__, 'scan' ), 10, 2 );
		add_action( self::DAILY, array( __CLASS__, 'daily' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	/* ------------------------------------------------------------------ changes */

	/**
	 * A price was written directly.
	 *
	 * @param int|int[] $meta_id Meta.
	 * @param int       $post_id Product.
	 * @param string    $key     Key.
	 */
	public static function on_meta( $meta_id, $post_id, $key ) {
		if ( '_price' === $key || '_sale_price' === $key || '_regular_price' === $key ) {
			self::queue( $post_id );
		}
	}

	/**
	 * Published, hidden, moved to the bin.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public static function on_status( $new, $old, $post ) {
		if ( $new === $old || ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		self::queue( $post->ID, 'publish' === $new ? 'publish' : '' );
	}

	/**
	 * Remember a product: looked at once, when all its data is saved.
	 *
	 * @param int    $product_id Product.
	 * @param string $source     Source.
	 */
	public static function queue( $product_id, $source = '' ) {
		$product_id = (int) $product_id;
		$source     = is_string( $source ) ? $source : '';
		if ( ! isset( self::$queue[ $product_id ] ) || '' !== $source ) {
			self::$queue[ $product_id ] = $source;
		}
	}

	/**
	 * Record the remembered products.
	 */
	public static function flush() {
		while ( self::$queue ) {
			$queue       = self::$queue;
			self::$queue = array();
			foreach ( $queue as $id => $source ) {
				$product = wc_get_product( $id );
				if ( ! $product ) {
					continue;
				}
				if ( $product->is_type( 'variable' ) ) {
					// Hiding the product hides its variations.
					foreach ( '' !== $source || 'publish' !== $product->get_status() ? $product->get_children() : array() as $child ) {
						self::record( wc_get_product( $child ), $source );
					}
				}
				self::record( $product, $source );
			}
		}
	}

	/**
	 * Add a row when the price is different from the last one.
	 *
	 * @param \WC_Product|false $product Product or variation.
	 * @param string            $source  Source.
	 * @return bool Added.
	 */
	public static function record( $product, $source = '' ) {
		if ( ! $product ) {
			return false;
		}
		$latest = Prices::latest( $product->get_id() );
		$now    = self::current( $product );
		if ( null === $now ) {
			if ( ! $latest || null === $latest['price'] ) {
				return false;
			}
			Prices::add(
				array(
					'product_id' => $product->get_id(),
					'parent_id'  => $product->get_parent_id(),
					'source'     => 'hidden',
				)
			);
			return true;
		}
		if ( $latest && null !== $latest['price'] && $latest['on_sale'] === $now['on_sale'] && Calculator::same( $latest['price'], $now['price'] )
			&& Calculator::same( (float) $latest['regular_price'], (float) $now['regular_price'] ) ) {
			return false;
		}

		$ts = time();
		if ( '' === $source ) {
			$source = $latest && ! empty( $now['source'] ) ? $now['source'] : self::source();
		}
		unset( $now['source'] );
		if ( ! $latest ) {
			// The product is older than our history: the price before today is not known.
			$created = $product->get_date_created();
			if ( 'publish' !== $source && $created && $created->getTimestamp() < $ts - DAY_IN_SECONDS ) {
				$source = 'start';
				$since  = $product->get_date_on_sale_from( 'edit' );
				if ( $now['on_sale'] && $since && $since->getTimestamp() < $ts ) {
					$ts = $since->getTimestamp();
				}
			}
		}
		Prices::add(
			$now + array(
				'product_id' => $product->get_id(),
				'parent_id'  => $product->get_parent_id(),
				'source'     => $source,
				'ts'         => $ts,
			)
		);
		return true;
	}

	/**
	 * Price the product is offered at now, as entered in the product.
	 *
	 * @param \WC_Product $product Product.
	 * @return array|null Null = not offered.
	 */
	public static function current( $product ) {
		if ( $product->is_type( array( 'variable', 'grouped' ) ) || 'publish' !== $product->get_status( 'edit' ) ) {
			return null;
		}
		if ( $product->get_parent_id() && 'publish' !== get_post_status( $product->get_parent_id() ) ) {
			return null;
		}
		$price = $product->get_price( 'edit' );
		if ( '' === $price || null === $price ) {
			return null;
		}
		$regular = $product->get_regular_price( 'edit' );
		$now = array(
			'price'         => (float) $price,
			'regular_price' => '' === $regular || null === $regular ? (float) $price : (float) $regular,
			'on_sale'       => (bool) $product->is_on_sale( 'edit' ),
		);

		/**
		 * Filter the price the product is offered at now (PRO: the price with a publicly announced code).
		 *
		 * @param array       $now     price, regular_price, on_sale; optional source and note.
		 * @param \WC_Product $product Product or variation.
		 */
		return (array) apply_filters( 'wtyczkownia_omnibus_current', $now, $product );
	}

	/**
	 * Where does the change come from?
	 *
	 * @return string
	 */
	protected static function source() {
		if ( doing_action( self::SCAN ) ) {
			return 'scan';
		}
		if ( WC()->is_rest_api_request() ) {
			return 'api';
		}
		if ( wp_doing_cron() || doing_action( 'action_scheduler_run_queue' ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return 'schedule';
		}
		return get_current_user_id() ? 'edit' : 'system';
	}

	/* ------------------------------------------------------------------ all products */

	/**
	 * First recording after the activation, then a daily check for prices changed outside WordPress.
	 */
	public static function schedule() {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		$wait = (string) get_option( Install::SCAN_OPTION, '' );
		if ( '' !== $wait ) {
			update_option( Install::SCAN_OPTION, '', true );
			as_enqueue_async_action( self::SCAN, array( 0, 'recalc' === $wait ), self::GROUP );
		}
		if ( is_admin() && ! wp_doing_ajax() && ! as_has_scheduled_action( self::DAILY, null, self::GROUP ) ) {
			as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, self::DAILY, array(), self::GROUP );
		}
	}

	/**
	 * Daily check.
	 */
	public static function daily() {
		as_enqueue_async_action( self::SCAN, array( 0, false ), self::GROUP );
	}

	/**
	 * Go through all products in small steps.
	 *
	 * @param int  $after  Last id of the previous step.
	 * @param bool $recalc Calculate everything again (the number of days changed).
	 */
	public static function scan( $after = 0, $recalc = false ) {
		$last = self::scan_batch( (int) $after, (bool) $recalc );
		if ( $last ) {
			as_enqueue_async_action( self::SCAN, array( $last, (bool) $recalc ), self::GROUP );
		}
	}

	/**
	 * One step.
	 *
	 * @param int  $after  Last id.
	 * @param bool $recalc Calculate again.
	 * @return int Last id, 0 = finished.
	 */
	public static function scan_batch( $after, $recalc = false ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status = 'publish' AND ID > %d ORDER BY ID LIMIT %d", $after, self::BATCH ) );
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( $product && ! self::record( $product, '' ) && $recalc && ! $product->is_type( array( 'variable', 'grouped' ) ) ) {
				Prices::refresh( (int) $id );
			}
		}
		return count( $ids ) === self::BATCH ? (int) end( $ids ) : 0;
	}
}
