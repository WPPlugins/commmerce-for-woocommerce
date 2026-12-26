<?php
/**
 * This plugin's WooCommerce API keys: find them, and revoke the ones the
 * connector no longer holds.
 *
 * Every Approve on WooCommerce's screen creates a NEW read/write key, named
 * "{app name} - API ({date})" (WC_Auth::create_keys). The connector keeps
 * only the newest, so without this a merchant who reconnects is left with
 * live keys nobody uses. WooCommerce's REST API cannot delete keys, so the
 * cleanup has to happen here, on the store.
 *
 * Matching is on the exact "{app name} - API (" prefix, which is unique per
 * plugin (the connector's test/woo-apps-registry.test.js asserts it), so
 * one of our plugins never touches another's keys, and nothing here ever
 * touches keys the merchant made for other apps.
 *
 * @package Commmerce_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * API key housekeeping.
 */
class Commmerce_Keys {

	/**
	 * The description prefix WooCommerce gives this plugin's keys.
	 *
	 * @return string
	 */
	public static function prefix() {
		return COMMMERCE_WC_APP_NAME . ' - API (';
	}

	/**
	 * This plugin's key ids, newest first.
	 *
	 * @return int[]
	 */
	public static function ids() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce has no API for listing keys; this is its own table.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT key_id FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s ORDER BY key_id DESC",
				$wpdb->esc_like( self::prefix() ) . '%'
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Revoke every key of ours except the newest: the one just approved,
	 * which the connector now holds. Called on the return from a successful
	 * approval. WooCommerce runs the callback before it redirects back, and
	 * deletes the key itself if the callback fails, so the newest key is
	 * the connector's.
	 *
	 * @return int How many keys were revoked.
	 */
	public static function revoke_stale() {
		return self::revoke( array_slice( self::ids(), 1 ) );
	}

	/**
	 * Revoke every key of ours. On uninstall.
	 *
	 * @return int How many keys were revoked.
	 */
	public static function revoke_all() {
		return self::revoke( self::ids() );
	}

	/**
	 * Delete keys by id, as WooCommerce's own Revoke link does.
	 *
	 * @param int[] $ids Key ids.
	 * @return int
	 */
	private static function revoke( $ids ) {
		global $wpdb;
		$n = 0;
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- same as WC_Admin_API_Keys::remove_key.
			$n += (int) $wpdb->delete( $wpdb->prefix . 'woocommerce_api_keys', array( 'key_id' => $id ), array( '%d' ) );
		}
		return $n;
	}
}
