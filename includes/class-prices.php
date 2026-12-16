<?php
/**
 * Price history in the database and the calculated lowest price of a product.
 *
 * @package Wtyczkownia\Omnibus
 */

namespace Wtyczkownia\Omnibus;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; the result is cached in product meta.

/**
 * Prices.
 */
class Prices {

	/**
	 * Result of the calculation, so the shop pages need no extra queries.
	 */
	const META = '_wtyczkownia_omnibus';

	/**
	 * Parse a date from the database.
	 *
	 * @param string $gmt Date (GMT).
	 * @return int
	 */
	public static function ts( $gmt ) {
		return (int) strtotime( $gmt . ' UTC' );
	}

	/**
	 * Midnight (shop time) some days before.
	 *
	 * @param int $ts   Timestamp.
	 * @param int $days Days.
	 * @return int
	 */
	public static function day_start( $ts, $days ) {
		$date = new \DateTime( '@' . (int) $ts );
		$date->setTimezone( wp_timezone() );
		$date->setTime( 0, 0 );
		$date->modify( '-' . (int) $days . ' days' );
		return $date->getTimestamp();
	}

	/**
	 * History of a product, oldest first.
	 *
	 * @param int $product_id Product or variation.
	 * @return array
	 */
	public static function history( $product_id ) {
		global $wpdb;
		$table = Install::table_name();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE product_id = %d ORDER BY created_at, id", $product_id ), ARRAY_A );
		foreach ( $rows as &$row ) {
			$row = self::cast( $row );
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Types.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	public static function cast( $row ) {
		foreach ( array( 'id', 'product_id', 'parent_id', 'user_id', 'excluded_by' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		foreach ( array( 'price', 'regular_price', 'lowest' ) as $key ) {
			$row[ $key ] = null === $row[ $key ] ? null : (float) $row[ $key ];
		}
		$row['on_sale']  = (bool) $row['on_sale'];
		$row['excluded'] = (bool) $row['excluded'];
		$row['ts']       = self::ts( $row['created_at'] );
		return $row;
	}

	/**
	 * Newest row of a product.
	 *
	 * @param int $product_id Product or variation.
	 * @return array|null
	 */
	public static function latest( $product_id ) {
		global $wpdb;
		$table = Install::table_name();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE product_id = %d ORDER BY created_at DESC, id DESC LIMIT 1", $product_id ), ARRAY_A );
		return $row ? self::cast( $row ) : null;
	}

	/**
	 * Add a price.
	 *
	 * @param array $data    product_id, parent_id, price, regular_price, on_sale, source, ts, note.
	 * @param bool  $refresh Calculate again; false = the caller does it after the last row.
	 * @return int Row id.
	 */
	public static function add( $data, $refresh = true ) {
		global $wpdb;
		$wpdb->insert(
			Install::table_name(),
			array(
				'product_id'    => (int) $data['product_id'],
				'parent_id'     => (int) ( $data['parent_id'] ?? 0 ),
				'price'         => isset( $data['price'] ) ? wc_format_decimal( $data['price'], 4 ) : null,
				'regular_price' => isset( $data['regular_price'] ) ? wc_format_decimal( $data['regular_price'], 4 ) : null,
				'on_sale'       => empty( $data['on_sale'] ) ? 0 : 1,
				'source'        => (string) ( $data['source'] ?? '' ),
				'user_id'       => get_current_user_id(),
				'created_at'    => gmdate( 'Y-m-d H:i:s', (int) ( $data['ts'] ?? time() ) ),
				'note'          => (string) ( $data['note'] ?? '' ),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $refresh ) {
			self::refresh( (int) $data['product_id'] );
		}
		return $id;
	}

	/**
	 * Leave prices out of the calculation or count them again. Nothing is deleted.
	 *
	 * @param int   $product_id Product or variation.
	 * @param int[] $shown      Rows on the screen: only these change.
	 * @param int[] $excluded   Rows to leave out; the other shown rows count.
	 * @param array $notes      Reasons: row id => text.
	 * @return int Changed rows.
	 */
	public static function set_excluded( $product_id, $shown, $excluded, $notes = array() ) {
		global $wpdb;
		$changed = 0;
		foreach ( self::history( $product_id ) as $row ) {
			if ( null === $row['price'] || ! in_array( $row['id'], $shown, true ) ) {
				continue;
			}
			$data = array();
			$out  = in_array( $row['id'], $excluded, true );
			if ( $out !== $row['excluded'] ) {
				$data['excluded']    = $out ? 1 : 0;
				$data['excluded_by'] = get_current_user_id();
				$data['excluded_at'] = gmdate( 'Y-m-d H:i:s' );
			}
			if ( isset( $notes[ $row['id'] ] ) && $notes[ $row['id'] ] !== $row['note'] ) {
				$data['note'] = $notes[ $row['id'] ];
			}
			if ( $data ) {
				$wpdb->update( Install::table_name(), $data, array( 'id' => $row['id'] ) );
				++$changed;
			}
		}
		if ( $changed ) {
			self::refresh( $product_id );
		}
		return $changed;
	}

	/**
	 * Delete a price added by hand (recorded prices are never deleted).
	 *
	 * @param int $product_id Product or variation.
	 * @param int $row_id     Row.
	 */
	public static function delete_manual( $product_id, $row_id ) {
		global $wpdb;
		$wpdb->delete( Install::table_name(), array( 'id' => $row_id, 'product_id' => $product_id, 'source' => 'manual' ) );
		self::refresh( $product_id );
	}

	/**
	 * Calculate from the history.
	 *
	 * @param array $rows Rows from history().
	 * @return array See Calculator::calculate().
	 */
	public static function calculate( $rows ) {
		return Calculator::calculate( $rows, Plugin::days(), array( __CLASS__, 'day_start' ) );
	}

	/**
	 * Calculate again and save the result.
	 *
	 * @param int $product_id Product or variation.
	 * @return array Saved result.
	 */
	public static function refresh( $product_id ) {
		global $wpdb;
		$table = Install::table_name();
		$rows  = self::history( $product_id );
		$calc  = self::calculate( $rows );
		$last  = $rows ? $rows[ count( $rows ) - 1 ] : null;

		if ( $last ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_current = 0 WHERE product_id = %d AND is_current = 1 AND id <> %d", $product_id, $last['id'] ) );
			$wpdb->update(
				$table,
				array(
					'is_current' => 1,
					'sale_from'  => $calc['start'] ? gmdate( 'Y-m-d H:i:s', $calc['start'] ) : null,
					'lowest'     => null === $calc['lowest'] ? null : wc_format_decimal( $calc['lowest'], 4 ),
					'state'      => $calc['state'],
				),
				array( 'id' => $last['id'] )
			);
		}

		$data = self::save(
			$product_id,
			array(
				'on_sale' => $calc['on_sale'],
				'price'   => $last ? $last['price'] : null,
				'lowest'  => $calc['lowest'],
				'regular' => $last ? $last['regular_price'] : null,
				'state'   => $calc['state'],
			)
		);
		if ( $last && $last['parent_id'] ) {
			self::refresh_parent( $last['parent_id'] );
		}
		return $data;
	}

	/**
	 * Product with variations: the price "from ..." in the lists belongs to the cheapest variation, so its
	 * lowest price is shown. A sale price of one variation is never put next to a lowest price of another.
	 *
	 * @param int $parent_id Product.
	 * @return array Saved result.
	 */
	public static function refresh_parent( $parent_id ) {
		global $wpdb;
		$table = Install::table_name();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE parent_id = %d AND is_current = 1 AND price IS NOT NULL ORDER BY price, lowest, id", $parent_id ), ARRAY_A );
		$best  = null;
		$seen  = array();
		$sales = array();
		foreach ( $rows as $i => $row ) {
			$row    = self::cast( $row );
			$seen[] = $row['on_sale'] ? $row['state'] . '|' . $row['lowest'] : '-';
			if ( ! $best && $row['on_sale'] ) {
				$best = $row;
				// Not the cheapest one: say which variation it is about.
				$best['named'] = $i > 0 && ! Calculator::same( $row['price'], $rows[0]['price'] );
			}
			$sales[] = $row['on_sale'] ? array( $row['price'], $row['lowest'], $row['regular_price'] ) : 0;
		}
		return self::save(
			$parent_id,
			array(
				'on_sale' => (bool) $best,
				'best'    => $best ? $best['product_id'] : 0,
				'sales'   => $best ? array_values( array_unique( $sales, SORT_REGULAR ) ) : array(), // Different reductions, 0 = not reduced.
				'lowest'  => $best ? $best['lowest'] : null,
				'regular' => $best ? $best['regular_price'] : null,
				'state'   => $best ? $best['state'] : '',
				'child'   => $best && $best['named'] ? $best['product_id'] : 0,
				'differ'  => count( array_unique( $seen ) ) > 1,
			)
		);
	}

	/**
	 * Save the result in the product.
	 *
	 * @param int   $product_id Product.
	 * @param array $data       Result.
	 * @return array
	 */
	protected static function save( $product_id, $data ) {
		$data['id']   = (int) $product_id; // A duplicated product copies the meta: the id shows it is not its own.
		$data['days'] = Plugin::days();
		update_post_meta( $product_id, self::META, $data );
		return $data;
	}

	/**
	 * Result for a product, for the shop pages.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array on_sale, lowest, regular, state (+ child, differ for a product with variations).
	 */
	public static function get( $product ) {
		$id   = $product->get_id();
		$data = get_post_meta( $id, self::META, true );
		if ( ! is_array( $data ) || (int) ( $data['id'] ?? 0 ) !== $id || (int) ( $data['days'] ?? 0 ) !== Plugin::days() ) {
			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $child ) {
					self::refresh( $child );
				}
				$data = self::refresh_parent( $id );
			} else {
				$data = self::refresh( $id );
			}
		}
		return $data;
	}

	/**
	 * Products for the list in the admin.
	 *
	 * @param array $args filter (sale, check), search, page, per_page.
	 * @return array Rows, total.
	 */
	public static function query( $args ) {
		global $wpdb;
		$table = Install::table_name();
		$where = "r.is_current = 1 AND r.price IS NOT NULL AND p.post_status = 'publish'";
		if ( 'sale' === $args['filter'] ) {
			$where .= ' AND r.on_sale = 1';
		} elseif ( 'check' === $args['filter'] ) {
			$where .= " AND r.on_sale = 1 AND r.state IN ('none','partial')";
		}
		if ( '' !== ( $args['search'] ?? '' ) ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= $wpdb->prepare( ' AND (p.post_title LIKE %s OR l.sku LIKE %s OR p.ID = %d)', $like, $like, absint( $args['search'] ) );
		}
		$from   = "FROM {$table} r JOIN {$wpdb->posts} p ON p.ID = r.product_id LEFT JOIN {$wpdb->wc_product_meta_lookup} l ON l.product_id = r.product_id WHERE {$where}";
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" );
		$offset = ( max( 1, (int) $args['page'] ) - 1 ) * (int) $args['per_page'];
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.* {$from} ORDER BY r.on_sale DESC, r.created_at DESC, r.id DESC LIMIT %d OFFSET %d", $args['per_page'], $offset ), ARRAY_A );
		return array( array_map( array( __CLASS__, 'cast' ), $rows ), $total );
	}

	/**
	 * Numbers for the filters.
	 *
	 * @return array all, sale, check.
	 */
	public static function counts() {
		global $wpdb;
		$table = Install::table_name();
		$row   = $wpdb->get_row( "SELECT COUNT(*) AS total, SUM(r.on_sale = 1) AS sale, SUM(r.on_sale = 1 AND r.state IN ('none','partial')) AS tocheck FROM {$table} r JOIN {$wpdb->posts} p ON p.ID = r.product_id WHERE r.is_current = 1 AND r.price IS NOT NULL AND p.post_status = 'publish'", ARRAY_A );
		return array(
			'all'   => (int) ( $row['total'] ?? 0 ),
			'sale'  => (int) ( $row['sale'] ?? 0 ),
			'check' => (int) ( $row['tocheck'] ?? 0 ),
		);
	}
}
