<?php
/**
 * Uninstall: revoke this plugin's WooCommerce API keys and remove its options.
 *
 * Revoking the keys is what actually disconnects the store: from then on
 * every connector request is refused, and the connector marks the store
 * disconnected. The connector is told first, so it stops at once instead
 * of on its next failed call (plan section 8).
 *
 * Only this plugin's keys go (Commmerce_Keys matches its exact name). Our
 * other plugins on the same store keep theirs.
 *
 * @package Commmerce_For_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/class-commmerce-keys.php';
require_once __DIR__ . '/includes/class-commmerce-connector.php';

if ( ! defined( 'COMMMERCE_CONNECTOR_URL' ) ) {
	define( 'COMMMERCE_CONNECTOR_URL', 'https://connector.commmerceapps.com' );
}
if ( ! defined( 'COMMMERCE_WC_VERSION' ) ) {
	define( 'COMMMERCE_WC_VERSION', 'uninstall' );
}

/*
 * Tell the connector first, while the key still exists to sign with, so it
 * stops at once. Best effort with a short timeout: revoking the keys below
 * stops it for certain either way.
 */
Commmerce_Connector::disconnect();
Commmerce_Keys::revoke_all();
delete_option( Commmerce_App::option( 'connect_started_at' ) );
