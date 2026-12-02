=== Alad Payment Gateway for WooCommerce ===
Contributors: alad
Tags: payments, ethiopia, telebirr, cbe, woocommerce
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept Ethiopian bank and wallet payments in WooCommerce. Every payment is verified at the source.

== Description ==

Alad lets Ethiopian merchants accept Telebirr, CBE and other bank and wallet payments through a hosted checkout page. Funds settle directly into your own accounts, and every payment is confirmed with the institution that processed it before your order is marked paid.

* Classic checkout and the Cart & Checkout blocks
* High-Performance Order Storage (HPOS) compatible
* Orders update from the Alad webhook and again when the customer returns to your store
* Underpayments are put on hold for review instead of being fulfilled

= Requirements =

* Store currency set to Ethiopian Birr (ETB)
* An Alad account and API key: https://dashboard.alad.et

= External service =

This plugin connects to the Alad API (https://api.alad.et) to create checkout sessions and confirm payment status. It sends the order total, the customer's name, phone and email, and the order ID. Customers are redirected to the Alad payment page to pay. See https://alad.et for terms of service and privacy policy.

== Installation ==

1. Upload the plugin zip from Plugins > Add New > Upload Plugin and activate it.
2. Go to WooCommerce > Settings > Payments > Alad.
3. Paste your API key, enable the gateway and save.

== Frequently Asked Questions ==

= Why is Alad not shown at checkout? =

Alad is only offered when an API key is set and the store currency is ETB.

= Do I need to configure a webhook? =

No. The webhook URL is sent with every checkout automatically.

= My site runs on localhost. Will orders still update? =

Yes. When the customer returns to the order-received page the plugin checks the payment with Alad directly.

== Changelog ==

= 0.1.0 =
* First release.
