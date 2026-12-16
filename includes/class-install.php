<?php
/**
 * Database table and the first recording of all prices.
 *
 * @package Wtyczkownia\Omnibus
 */

namespace Wtyczkownia\Omnibus;

defined( 'ABSPATH' ) || exit;

/**
 * Install.
 */
class Install {

	const DB_VERSION = '1';
	const DB_OPTION  = 'wtyczkownia_omnibus_db';
	/**
	 * Waiting scan of all products: "1" = record prices, "recalc" = also calculate everything again.
	 */
	const SCAN_OPTION = 'wtyczkownia_omnibus_scan';

	/**
	 * Activation.
	 */
	public static function activate() {
		self::table();
		update_option( self::DB_OPTION, self::DB_VERSION, true );
		update_option( self::SCAN_OPTION, '1', true );
	}

	/**
	 * Deactivation: no scans without the plugin.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'wtyczkownia-omnibus' );
		}
	}

	/**
	 * Update the table after a plugin update.
	 */
	public static function maybe_update() {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::activate();
		}
	}

	/**
	 * Price history table.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wtyczk_prices';
	}

	/**
	 * Create / update the table. One row = "from this moment the product had this price";
	 * price NULL = from this moment it was not offered. The newest row of a product also
	 * keeps the result of the calculation, for the list in the admin.
	 */
	public static function table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table_name();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				price decimal(19,4) NULL,
				regular_price decimal(19,4) NULL,
				on_sale tinyint(1) NOT NULL DEFAULT 0,
				source varchar(20) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				excluded tinyint(1) NOT NULL DEFAULT 0,
				excluded_by bigint(20) unsigned NOT NULL DEFAULT 0,
				excluded_at datetime NULL,
				note varchar(200) NOT NULL DEFAULT '',
				is_current tinyint(1) NOT NULL DEFAULT 0,
				sale_from datetime NULL,
				lowest decimal(19,4) NULL,
				state varchar(10) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY product_id (product_id,created_at),
				KEY parent_id (parent_id),
				KEY is_current (is_current,on_sale)
			) {$charset};"
		);
	}
}
