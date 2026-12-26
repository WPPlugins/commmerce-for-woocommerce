<?php
/**
 * Pre-connect checks.
 *
 * Every one of these is a way the connection fails AFTER the merchant has
 * approved keys, with an error that reads like our bug. Checking first lets
 * the admin page say what to fix in words the merchant can act on.
 *
 * @package Commmerce_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Environment checks for the connect screen.
 */
class Commmerce_Environment {

	/**
	 * Run every check.
	 *
	 * @return array[] Each: { id, ok (bool), blocking (bool), label, help }.
	 */
	public static function checks() {
		$checks = array();

		/*
		 * WooCommerce accepts API keys over HTTPS only (over HTTP it requires
		 * OAuth 1.0a signing, which we do not support), and its key handshake
		 * refuses to run without it.
		 */
		$https    = 0 === strpos( home_url(), 'https://' );
		$checks[] = array(
			'id'       => 'https',
			'ok'       => $https,
			'blocking' => true,
			'label'    => __( 'Your site uses HTTPS', 'commmerce-for-woocommerce' ),
			'help'     => __( 'Commmerce connects over HTTPS only. Ask your host to enable an SSL certificate, then update your site address in Settings → General.', 'commmerce-for-woocommerce' ),
		);

		/*
		 * With plain permalinks /wp-json/ is not a route. The connector can
		 * fall back to ?rest_route=, so this is a warning, not a blocker.
		 */
		$pretty   = '' !== (string) get_option( 'permalink_structure' );
		$checks[] = array(
			'id'       => 'permalinks',
			'ok'       => $pretty,
			'blocking' => false,
			'label'    => __( 'Pretty permalinks are enabled', 'commmerce-for-woocommerce' ),
			'help'     => __( 'Recommended: choose any option except "Plain" in Settings → Permalinks.', 'commmerce-for-woocommerce' ),
		);

		$wc_ok    = defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '9.9', '>=' );
		$checks[] = array(
			'id'       => 'woocommerce',
			'ok'       => $wc_ok,
			'blocking' => true,
			/* translators: %s: installed WooCommerce version. */
			'label'    => sprintf( __( 'WooCommerce 9.9 or newer (you have %s)', 'commmerce-for-woocommerce' ), defined( 'WC_VERSION' ) ? WC_VERSION : '—' ),
			'help'     => __( 'Update WooCommerce from Plugins → Installed Plugins.', 'commmerce-for-woocommerce' ),
		);

		/*
		 * Without WP-Cron, WooCommerce queues webhooks and never sends them.
		 * The connector polls as well, so sync still works, only slower.
		 */
		$cron     = ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
		$checks[] = array(
			'id'       => 'cron',
			'ok'       => $cron,
			'blocking' => false,
			'label'    => __( 'WordPress scheduled tasks are running', 'commmerce-for-woocommerce' ),
			'help'     => __( 'DISABLE_WP_CRON is set. Make sure your host runs wp-cron.php on a schedule, or changes will take up to a few minutes to reach Commmerce.', 'commmerce-for-woocommerce' ),
		);

		return $checks;
	}

	/**
	 * Whether every blocking check passes.
	 *
	 * @return bool
	 */
	public static function can_connect() {
		foreach ( self::checks() as $check ) {
			if ( $check['blocking'] && ! $check['ok'] ) {
				return false;
			}
		}
		return true;
	}
}
