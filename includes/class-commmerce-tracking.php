<?php
/**
 * Shows the tracking number Commmerce saved on an order.
 *
 * The connector writes it through the REST API (src/woo/egress.js), as a
 * list of array( number, company, date ) in one order meta. This class only
 * reads and prints: in the customer's email, on their order page, and on the
 * order screen in WordPress admin.
 *
 * @package Commmerce_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tracking display.
 */
class Commmerce_Tracking {

	const META = '_commmerce_tracking';

	/**
	 * Hook up, once per site. Several Commmerce plugins can be active, and
	 * the meta is shared, so each of them printing it would show it twice.
	 */
	public static function init() {
		if ( defined( 'COMMMERCE_TRACKING_SHOWN' ) ) {
			return;
		}
		define( 'COMMMERCE_TRACKING_SHOWN', true );
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'email' ), 10, 3 );
		add_action( 'woocommerce_order_details_before_order_table', array( __CLASS__, 'order_page' ) );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin' ) );
	}

	/**
	 * One line per parcel, as plain text.
	 *
	 * @param WC_Order $order Order.
	 * @return string[]
	 */
	private static function lines( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}
		$saved = $order->get_meta( self::META );
		$lines = array();
		foreach ( is_array( $saved ) ? $saved : array() as $parcel ) {
			$parcel = (array) $parcel;
			if ( empty( $parcel['number'] ) || ! is_scalar( $parcel['number'] ) ) {
				continue;
			}
			$company = isset( $parcel['company'] ) && is_scalar( $parcel['company'] ) ? (string) $parcel['company'] : '';
			$lines[] = '' !== $company ? $company . ': ' . $parcel['number'] : (string) $parcel['number'];
		}
		return $lines;
	}

	/**
	 * Heading and list.
	 *
	 * @param string[] $lines Lines.
	 */
	private static function html( $lines ) {
		echo '<h2>' . esc_html__( 'Tracking', 'commmerce-for-woocommerce' ) . '</h2><ul>';
		foreach ( $lines as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * In emails to the customer.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether this is the shop's copy.
	 * @param bool     $plain_text    Whether the email is plain text.
	 */
	public static function email( $order, $sent_to_admin = false, $plain_text = false ) {
		$lines = $sent_to_admin ? array() : self::lines( $order );
		if ( ! $lines ) {
			return;
		}
		if ( $plain_text ) {
			echo esc_html( __( 'Tracking', 'commmerce-for-woocommerce' ) . "\n" . implode( "\n", $lines ) ) . "\n\n";
			return;
		}
		self::html( $lines );
	}

	/**
	 * On the customer's order page.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_page( $order ) {
		$lines = self::lines( $order );
		if ( $lines ) {
			self::html( $lines );
		}
	}

	/**
	 * On the order screen in WordPress admin.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function admin( $order ) {
		$lines = self::lines( $order );
		if ( $lines ) {
			echo '<p><strong>' . esc_html__( 'Tracking', 'commmerce-for-woocommerce' ) . ':</strong><br>' . wp_kses( implode( '<br>', array_map( 'esc_html', $lines ) ), array( 'br' => array() ) ) . '</p>';
		}
	}
}
