<?php
/**
 * Calls to the Commmerce connector: status, link, import, disconnect.
 *
 * Server to server (wp_remote_request), never from the browser. Each call
 * is signed with this plugin's own WooCommerce API key: the consumer secret
 * WooCommerce stores for the key the merchant approved, which the connector
 * received on its callback and holds encrypted. No other secret exists, so
 * there is nothing to configure, and revoking the key in WooCommerce stops
 * these calls too.
 *
 * Signed string (the connector's src/woo/plugin-auth.js must match):
 *   v1 \n METHOD \n action \n app key \n home_url() \n key id \n unix time \n sha256(body)
 *
 * @package Commmerce_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signed requests to the connector.
 */
class Commmerce_Connector {

	/**
	 * The newest API key of this plugin: the one the connector holds.
	 *
	 * @return array|null { key_id, consumer_secret } or null when not connected.
	 */
	public static function key() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce has no API for reading a key's secret; this is its own table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT key_id, consumer_secret FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s ORDER BY key_id DESC LIMIT 1",
				$wpdb->esc_like( Commmerce_Keys::prefix() ) . '%'
			),
			ARRAY_A
		);
		return $row ? $row : null;
	}

	/**
	 * One signed request.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $action The connector's name for the route: status, link-start, import, disconnect.
	 * @param string     $path   Route path under the connector URL, without the app key.
	 * @param array|null $body   JSON body for POST.
	 * @param int        $timeout Seconds.
	 * @return array { ok (bool), code (int), data (array), error (string|null) }
	 */
	public static function request( $method, $action, $path, $body = null, $timeout = 15 ) {
		$key = self::key();
		if ( ! $key ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'data'  => array(),
				'error' => 'not_connected',
			);
		}

		$store   = home_url();
		$time    = (string) time();
		$payload = null === $body ? '' : wp_json_encode( $body );
		$signed  = implode(
			"\n",
			array( 'v1', strtoupper( $method ), $action, COMMMERCE_WC_APP_KEY, $store, (string) $key['key_id'], $time, hash( 'sha256', $payload ) )
		);

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => $timeout,
			'headers' => array(
				'Accept'                => 'application/json',
				'X-Commmerce-Store'     => $store,
				'X-Commmerce-Key'       => (string) $key['key_id'],
				'X-Commmerce-Time'      => $time,
				'X-Commmerce-Signature' => hash_hmac( 'sha256', $signed, $key['consumer_secret'] ),
				'X-Commmerce-Plugin'    => COMMMERCE_WC_VERSION,
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = $payload;
		}

		$url      = trailingslashit( COMMMERCE_CONNECTOR_URL ) . ltrim( $path, '/' ) . '/' . COMMMERCE_WC_APP_KEY;
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'data'  => array(),
				'error' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : array();
		return array(
			'ok'    => $code >= 200 && $code < 300,
			'code'  => $code,
			'data'  => $data,
			'error' => $code >= 200 && $code < 300 ? null : ( isset( $data['message'] ) ? $data['message'] : ( isset( $data['error'] ) ? $data['error'] : 'HTTP ' . $code ) ),
		);
	}

	/**
	 * Connection, link, import and sync status.
	 *
	 * @return array See request().
	 */
	public static function status() {
		return self::request( 'GET', 'status', 'wc/status' );
	}

	/**
	 * Start linking; the response carries the Commmerce sign-in URL.
	 *
	 * @param string $return_url Where Commmerce sends the merchant back to.
	 * @return array See request().
	 */
	public static function link_start( $return_url ) {
		return self::request( 'POST', 'link-start', 'wc/link/start', array( 'return_url' => $return_url ) );
	}

	/**
	 * Import everything again.
	 *
	 * @return array See request().
	 */
	public static function import() {
		return self::request( 'POST', 'import', 'wc/import', array() );
	}

	/**
	 * Tell the connector to stop. Short timeout: it is also called on
	 * uninstall, which must not hang if the connector is unreachable.
	 *
	 * @return array See request().
	 */
	public static function disconnect() {
		return self::request( 'POST', 'disconnect', 'wc/disconnect', array(), 8 );
	}
}
