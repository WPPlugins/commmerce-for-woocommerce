<?php
/**
 * Privacy: suggested privacy-policy text for the merchant.
 *
 * WordPress shows this under Settings → Privacy → Policy Guide. Personal
 * data exporter and eraser hooks, which forward requests to the connector,
 * arrive with the connector's API in a later milestone (plan section 8).
 *
 * @package Commmerce_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy policy content.
 */
class Commmerce_Privacy {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
	}

	/**
	 * Register the suggested policy text.
	 */
	public static function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html( Commmerce_App::privacy() ) . '</p>';
		wp_add_privacy_policy_content( COMMMERCE_WC_NAME, wp_kses_post( $text ) );
	}
}
