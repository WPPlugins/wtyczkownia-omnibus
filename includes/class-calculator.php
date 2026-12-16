<?php
/**
 * The rule: the lowest price the product was offered at in the 30 days before the (new or next) reduction.
 *
 * @package Wtyczkownia\Omnibus
 */

namespace Wtyczkownia\Omnibus;

defined( 'ABSPATH' ) || exit;

/**
 * Pure calculation on a list of prices: no database, no WooCommerce.
 */
class Calculator {

	/**
	 * Calculate.
	 *
	 * Rows, oldest first: id, ts (from when), price (float, null = not offered), on_sale, excluded, source.
	 * A price applies from its row until the next row.
	 *
	 * - The reduction starts when the current reduced price starts. While this price does not change, the
	 *   start and so the result stay the same, however long the sale lasts.
	 * - A lower (or higher) sale price is the next reduction: it gets its own 30 days, with the previous
	 *   sale price inside.
	 * - A price left out by the shop does not count and does not interrupt a running sale.
	 * - A public code (source coupon) on top of a running sale does not interrupt it: the sale went on.
	 *   For the next reduction the price with the code counts like any other.
	 *
	 * @param array    $rows      Rows.
	 * @param int      $days      Days.
	 * @param callable $day_start Timestamp → timestamp of midnight (shop time), $days earlier.
	 * @return array on_sale, start, from, lowest, row, window (ids inside), state:
	 *               ok = full history, new = offered for a shorter time, partial = our history is shorter,
	 *               none = no earlier price known.
	 */
	public static function calculate( array $rows, $days, $day_start ) {
		$rows   = array_values( $rows );
		$n      = count( $rows );
		$result = array(
			'on_sale' => false,
			'start'   => 0,
			'from'    => 0,
			'lowest'  => null,
			'row'     => 0,
			'window'  => array(),
			'state'   => '',
		);
		if ( ! $n || null === $rows[ $n - 1 ]['price'] || ! $rows[ $n - 1 ]['on_sale'] ) {
			return $result;
		}

		// 1. When did this reduction start?
		$current = $rows[ $n - 1 ];
		$first   = $n - 1;
		for ( $i = $n - 2; $i >= 0; $i-- ) {
			$row = $rows[ $i ];
			if ( null === $row['price'] ) {
				// Hidden for a moment: the same offer comes back. Longer: a new one.
				if ( $rows[ $i + 1 ]['ts'] - $row['ts'] < $days * DAY_IN_SECONDS ) {
					continue;
				}
				break;
			}
			if ( $row['on_sale'] && self::same( $row['price'], $current['price'] ) ) {
				$first = $i;
				continue;
			}
			if ( ! $row['excluded'] && 'coupon' !== $row['source'] ) {
				break;
			}
		}
		$start = (int) $rows[ $first ]['ts'];
		$from  = (int) call_user_func( $day_start, $start, $days );

		// 2. Prices that applied between $from and $start.
		$lowest  = null;
		$row_id  = 0;
		$window  = array();
		$covered = false;
		$oldest  = null;
		for ( $i = 0; $i < $first; $i++ ) {
			$row   = $rows[ $i ];
			$until = (int) $rows[ $i + 1 ]['ts'];
			if ( null === $row['price'] || $until <= $from || $until <= $row['ts'] ) {
				continue;
			}
			if ( $row['ts'] <= $from ) {
				$covered = true;
			}
			if ( null === $oldest ) {
				$oldest = $row;
			}
			$window[] = (int) $row['id'];
			if ( $row['excluded'] ) {
				continue;
			}
			if ( null === $lowest || $row['price'] < $lowest || self::same( $row['price'], $lowest ) ) {
				$lowest = (float) $row['price'];
				$row_id = (int) $row['id'];
			}
		}

		if ( null === $lowest ) {
			$state = 'none';
		} elseif ( $covered ) {
			$state = 'ok';
		} else {
			$state = in_array( $oldest['source'], array( 'start', 'manual' ), true ) ? 'partial' : 'new';
		}

		return array(
			'on_sale' => true,
			'start'   => $start,
			'from'    => $from,
			'lowest'  => $lowest,
			'row'     => $row_id,
			'window'  => $window,
			'state'   => $state,
		);
	}

	/**
	 * The same price?
	 *
	 * @param float $a Price.
	 * @param float $b Price.
	 * @return bool
	 */
	public static function same( $a, $b ) {
		return abs( (float) $a - (float) $b ) < 0.00005;
	}
}
