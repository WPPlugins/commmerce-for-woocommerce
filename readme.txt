=== Commmerce Connector for WooCommerce ===
Contributors: commmerceapps
Tags: woocommerce, inventory sync, order fulfillment, shipping, multichannel
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect your WooCommerce store to Commmerce: sync products, stock, customers and orders to your Commmerce account.

== Description ==

Commmerce Connector for WooCommerce connects your store to your Commmerce account.

* Products, variations, categories and stock levels sync to Commmerce POS and your other sales channels.
* Your orders from the last 12 months, and every new or updated paid order, reach DeliveryHub for picking, packing and shipping.
* Tracking numbers come back to the order, and the customer sees them in the email and on the order page.
* A sale in Commmerce POS lowers the stock in WooCommerce.
* A status panel in WooCommerce shows what has synced and anything that needs attention.

The plugin is free. Using it requires a Commmerce account with an active Commmerce subscription, billed by Commmerce; new accounts start with a free trial. Every feature in this plugin works the same during the trial and after it: the plugin itself has no locked or time-limited features.

== External services ==

This plugin connects your store to the Commmerce service, operated by Commmerce. A Commmerce account is required.

Nothing is sent until you click "Connect to Commmerce" and approve access on WooCommerce's own approval screen. After that:

* The Commmerce service reads your products, categories, stock levels, customers, orders and store address through the WooCommerce REST API, limited to what this plugin syncs, and sends them to your Commmerce account.
* The Commmerce service writes back to your store through the same REST API, again limited to what this plugin syncs: the tracking number of a shipped order (marking a paid order completed), and stock levels changed by sales and stock receipts in Commmerce.
* This plugin calls the Commmerce connector (https://connector.commmerceapps.com) when you open its page in WordPress admin, to show the connection and sync status, and when you link, import again or disconnect. Each call sends your site address and the ID of the API key you approved, signed with that key. The plugin itself sends no customer, order or product data.
* Linking opens the Commmerce sign-in page in your browser, where you choose which Commmerce account this store belongs to.

* Service: https://commmerce.com/
* Terms and conditions: https://commmerce.com/terms-and-conditions/
* Privacy policy: https://commmerce.com/privacy-policy/
* Support: wp@commmerceapps.com

== Frequently Asked Questions ==

= Does my site need HTTPS? =

Yes. WooCommerce only accepts API keys over HTTPS.

= How quickly do changes sync? =

Within about five minutes. Where orders are synced, an order is sent once it is paid: one waiting for payment is sent when its status changes.

= What does Commmerce change in my store? =

Only stock levels and shipped orders, and only where this plugin syncs them. Stock changes only for items where "Track stock quantity" is on in WooCommerce. An item is matched by its SKU. A shipped order gets its tracking number, and a paid order is marked completed, which sends WooCommerce's usual email. Prices, descriptions, categories and customers are never changed.

= What is imported when I link? =

Everything this plugin syncs that already exists in your store (for orders, the last 12 months). The status panel shows the progress.

= What happens when I disconnect or delete the plugin? =

Syncing stops at once and this plugin's API keys are revoked. Data already sent to your Commmerce account stays there.

= Does it support multiple stock locations? =

Not yet. Stock is synced as one location per store.

== Screenshots ==

1. The status panel: what has synced, what came back from Commmerce, and anything that needs attention.
2. Step 1: approve access on WooCommerce's own approval screen.
3. Step 2: sign in to Commmerce and choose your store.

== Changelog ==

= 0.1.1 =
* The plugin is now called Commmerce Connector for WooCommerce. Nothing else changes: connected stores stay connected.

= 0.1.0 =
* Connect, link to a Commmerce account, import and ongoing sync in both directions, and a status panel.
