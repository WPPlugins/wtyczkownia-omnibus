<?php
/**
 * Uninstall: settings always; the price history only when the shop asked for it (it can be proof of past prices).
 *
 * @package Wtyczkownia\Omnibus
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wtyczkownia_omnibus_settings = (array) get_option( 'wtyczkownia_omnibus', array() );
if ( 'yes' === ( $wtyczkownia_omnibus_settings['delete_data'] ?? 'no' ) ) {
	global $wpdb;
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wtyczk_prices' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	delete_option( 'wtyczkownia_omnibus_db' );
}
delete_post_meta_by_key( '_wtyczkownia_omnibus' );
delete_option( 'wtyczkownia_omnibus' );
delete_option( 'wtyczkownia_omnibus_scan' );
