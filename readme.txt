=== Abandoned Cart Recovery Suite for WooCommerce ===
Contributors: tazeenehsan
Tags: abandoned cart, cart recovery, cart abandonment, woocommerce, abandoned cart recovery
Requires at least: 6.2
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Recover abandoned WooCommerce carts automatically with email reminders, one-click cart restore links, and auto-generated discount coupons.

== Description ==

**Turn abandoned carts into recovered revenue — automatically, and without paying for another SaaS subscription.**

Around **70% of all WooCommerce shopping carts are abandoned** before checkout. That's real revenue walking out of your store every single day. Abandoned Cart Recovery Suite for WooCommerce is a complete **WooCommerce abandoned cart recovery plugin** that captures those lost carts the moment a shopper types their email, then automatically follows up with a perfectly timed sequence of **cart abandonment recovery emails** — each with a **one-click link that restores the exact cart** — until the sale is won back.

No external service. No monthly fees. No API keys. Everything runs on your own WordPress site, so your customer data never leaves your server.

### Why Store Owners Search For (And Choose) This Plugin

Store owners come looking for answers to questions like *"how do I recover abandoned carts in WooCommerce"*, *"best free abandoned cart plugin"*, or *"does WooCommerce have built-in cart recovery?"* WooCommerce does not recover abandoned carts on its own — this plugin fills that gap with a self-hosted, no-subscription **abandoned cart email plugin** built specifically for WooCommerce stores of any size.

### 🚀 How It Works

1. A shopper adds products to their cart and starts the checkout.
2. The plugin captures the cart as soon as an email address is entered (guests) or automatically (logged-in customers).
3. If the order is not completed within your chosen time (default: 15 minutes), the cart is marked **abandoned**.
4. Up to **3 automated recovery emails** go out at intervals you control — for example after 1 hour, 24 hours, and 72 hours.
5. Each email contains a secure **one-click cart restore link**. The shopper lands back on the cart page with every item (and any coupon) already in place.
6. The moment the order is placed, the cart is marked **recovered**, remaining reminders are cancelled, and the revenue shows up on your dashboard.

### ✨ Key Features

* **Automatic cart capture** — guests are captured from the checkout email field; logged-in customers are tracked automatically, even before reaching checkout
* **Works with the Checkout Block AND classic checkout** — full support for modern WooCommerce block-based checkout
* **3-step email sequence** — enable/disable each step, set custom delays and subject lines
* **One-click cart restore links** — secure, tokenized links that rebuild the shopper's exact cart (products, variations, quantities)
* **Auto-generated discount coupons** — single-use WooCommerce coupons, restricted to the recipient's email, with percentage or fixed discounts and automatic expiry
* **Open & click tracking** — see how many recovery emails are opened and clicked
* **Built-in unsubscribe link** — every reminder includes a working unsubscribe link for full email compliance
* **Recovery analytics dashboard** — a fast React dashboard with abandoned/recovered counts, recovery rate, lost vs. recovered revenue, and email performance
* **Cart browser** — filter tracked carts by status, search by email or name, delete records individually
* **Consent mode (GDPR-friendly)** — optionally show a consent checkbox at checkout and only track guests who tick it
* **Automatic data cleanup** — old cart records are purged after a retention period you choose
* **Clean uninstall** — optionally remove every trace of the plugin (tables, options) on uninstall
* **HPOS compatible** — works with WooCommerce High-Performance Order Storage
* **Translation-ready** — every string is translatable, and cart totals and coupons follow your store's own currency
* **No external dependencies** — powered by WP-Cron and the WooCommerce mailer; your data never leaves your server

### 💰 Why Store Owners Love This Plugin

* **Recover lost revenue automatically** — set it up once, win back sales forever
* **Convert hesitant shoppers** — a well-timed discount coupon is often all it takes
* **Own your data** — unlike SaaS cart recovery tools, everything stays in your WordPress database
* **Lightweight & fast** — scripts load only on cart and checkout pages; the dashboard is a modern single-page app
* **100% free** — every feature in this readme, including the analytics dashboard and coupon automation, is included at no cost

### Who Is This For?

Abandoned Cart Recovery Suite for WooCommerce is built for any WooCommerce-powered store that wants to reduce **cart abandonment rate** without adding a paid, third-party service to the checkout flow — physical product stores, digital downloads, subscription boxes, and dropshipping shops alike. It works with any WordPress theme or page builder, because it hooks directly into WooCommerce's own cart and checkout lifecycle rather than your site's design layer.

### 🔒 Privacy & Data

Abandoned Cart Recovery Suite for WooCommerce stores cart data (email address, first name, cart contents, cart total) in your own WordPress database only. Nothing is sent to any third-party service.

* Optional consent checkbox before tracking guest shoppers
* Every email includes an unsubscribe link that stops all future reminders for that address
* Configurable data retention with automatic cleanup
* Optional full data removal on uninstall

### 🧩 Template Customization

The recovery email template can be overridden from your theme — copy `templates/emails/recovery-email.php` to `yourtheme/woocommerce/emails/recovery-email.php` and customize freely.

### Source Code

The source code link is [Source Code](https://bitbucket.org/teebro/cart-revive-for-woocommerce/src/dev/)

== Installation ==

= Automatic installation =

1. Go to **Plugins → Add New** in your WordPress dashboard.
2. Search for **Abandoned Cart Recovery Suite for WooCommerce**.
3. Click **Install Now**, then **Activate**.
4. Open the **Cart Recovery** menu and configure your email sequence.

= Manual installation =

1. Upload the `abandoned-cart-recovery-suite-for-woocommerce` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** screen.
3. Open the **Cart Recovery** admin menu to configure settings.

= Requirements =

* WordPress 6.2 or later
* WooCommerce 7.0 or later
* PHP 7.4 or later

== Frequently Asked Questions ==

= Does WooCommerce have built-in abandoned cart recovery? =

No. WooCommerce does not track or recover abandoned carts out of the box. Abandoned Cart Recovery Suite for WooCommerce adds that missing functionality — cart tracking, automated recovery emails, one-click restore links, and analytics — directly to your existing WooCommerce store.

= Is this plugin really free? =

Yes. Cart capture, the full 3-step email sequence, one-click restore links, auto-generated coupons, open/click tracking, and the analytics dashboard are all included at no cost. There is no premium upgrade required.

= Does the plugin work with the WooCommerce Checkout Block? =

Yes. The plugin captures emails from both the classic checkout form and the modern block-based checkout, and detects recovered orders placed through either one.

= Do I need an external email service? =

No. Emails are sent through the WooCommerce mailer using your site's email configuration. For best deliverability we recommend using any SMTP plugin, but it is not required.

= How are carts captured for guest visitors? =

As soon as a guest types their email address into the checkout form, the cart is saved together with the email. If they leave without buying, the recovery sequence starts automatically.

= Are logged-in customers tracked too? =

Yes. Because their email is already known, logged-in customers are tracked automatically whenever their cart changes — no checkout visit needed.

= Is the plugin GDPR compliant? =

Abandoned Cart Recovery Suite for WooCommerce gives you the tools to operate compliantly: an optional consent checkbox before tracking guests, an unsubscribe link in every email, configurable data retention with automatic cleanup, and full data deletion on uninstall. All data stays on your own server.

= Can I customize the recovery emails? =

You can edit each email's subject line and delay from the settings page, and fully customize the HTML template by overriding it in your theme.

= What happens when a customer completes their order? =

The cart is marked as recovered, all remaining reminder emails for that cart are cancelled instantly, and the recovered revenue is added to your dashboard statistics.

= Does the coupon work for anyone who gets the link? =

No. Auto-generated coupons are single-use and restricted to the recipient's email address, so forwarded links cannot be abused.

= Will this slow down my store? =

No. The tracking script (about 1 KB) loads only on cart and checkout pages. All processing happens in scheduled background tasks.

= How is this different from paid cart abandonment tools? =

Most abandoned cart recovery services are SaaS products that charge a monthly fee, send your customer data to an external server, and often cap the number of emails you can send. This plugin runs entirely on your own WordPress install using WP-Cron and your site's own mailer — no subscription, no per-email limits, and no customer data leaving your server.

= Will it work with my theme or page builder? =

Yes. The plugin does not modify your theme or checkout design — it hooks into WooCommerce's cart and checkout process in the background, so it works with any properly coded WooCommerce theme or page builder (Elementor, Divi, Bricks, and others).

= Is the plugin translation-ready? =

Yes. Every string in the plugin is translatable via WordPress's standard localization tools, and a `.pot` file is included in the `/languages` folder to make creating a translation straightforward.

= Does it work with WooCommerce High-Performance Order Storage (HPOS)? =

Yes. The plugin is fully compatible with WooCommerce's High-Performance Order Storage (custom order tables) as well as the legacy post-based order storage.

= What data does the recovery email need to be sent? =

Only an email address is required. Once captured, the plugin stores the cart contents, total, and (optionally) the shopper's first name so the recovery email can be personalized.

== Screenshots ==

1. Recovery Overview dashboard — abandoned vs. recovered carts, recovery rate, and email performance at a glance.
2. Tracked Carts list with status filter and search by email or name.
3. Settings — cart tracking threshold and the 3-step reminder email sequence.
4. Settings — auto-generated discount coupon options.
5. The built-in setup Guide with a smart checklist, walkthrough, tips and FAQ.
6. The abandoned cart recovery email a shopper receives, with a one-click cart restore button.

== Changelog ==

= 1.0.2 =
* Changed plugin slug to abandoned-cart-recovery-suite-for-woocommerce per WordPress.org directory requirement.

= 1.0.1 =
* Fixed plugin name issue.
* Added source code link

= 1.0.0 =
* Initial release.
* Automatic cart capture for guests and logged-in customers.
* Support for classic checkout and WooCommerce Checkout Block.
* Three-step configurable recovery email sequence.
* Secure one-click cart restore links.
* Auto-generated single-use, email-restricted discount coupons.
* Email open and click tracking.
* Unsubscribe handling.
* Recovery analytics dashboard.
* Consent mode, data retention cleanup, and clean uninstall.

== Upgrade Notice ==

= 1.0.0 =
Initial release of Abandoned Cart Recovery Suite for WooCommerce.
