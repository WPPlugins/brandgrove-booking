=== BrandGrove Booking ===
Contributors: meganphiljdtb
Tags: booking, appointments, scheduling, calendar, woocommerce
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers book your services online, right from your WordPress site.

== Description ==

BrandGrove Booking puts an online booking form on your WordPress site, so customers can book your services without calling. Customers pick a service and a time that is really free in your schedule, and the booking goes straight into your BrandGrove calendar with an email confirmation.

* **Connect in one click.** Press Connect, sign in to BrandGrove (or create an account), choose your business, and you're back in WordPress. No keys to copy.
* **Block and shortcode.** Add the "BrandGrove Booking" block in the block editor, or use `[brandgrove_booking]` anywhere shortcodes work.
* **WooCommerce "Book now" button (optional).** Tick a box on any product to show a booking button on that product page.
* **Plan status at a glance.** See your trial, plan and booking status on the settings page, with a link to manage your plan on BrandGrove.

Your business details, services, opening hours and bookings are managed in your BrandGrove dashboard. Visitors don't see a working booking form until your booking times are published and your plan is active, so you can set everything up first. Your plan is billed on BrandGrove; this plugin never takes payments and never asks for card details.

= Pricing =

BrandGrove Booking needs a BrandGrove account and the BrandGrove Starter plan: $12.99 per month, or $99 per year, after a 7-day free trial. A payment method is needed to start the trial, and you can cancel at any time on BrandGrove. Fees are non-refundable, as set out in the BrandGrove terms. The plugin itself is free.

= Shortcode =

* `[brandgrove_booking]` shows the booking form for your connected business.
* `[brandgrove_booking height="700"]` sets the starting height in pixels (200 to 4000).
* `[brandgrove_booking key="bgpk_…"]` shows a different BrandGrove business's form (advanced).

== External services ==

This plugin connects to BrandGrove (https://book.brandgrove.net), a booking service operated by 4 Paws Charitable Company LLC. It is needed to show your booking form and to read your plan status.

* **Showing the booking form:** pages with the block or shortcode load `https://book.brandgrove.net/embed.js`, which displays the booking form in a frame served by BrandGrove. When a visitor opens such a page, their browser connects to BrandGrove, which receives the usual request data (IP address, browser user agent, the page address). If the visitor books, the details they type (name, contact details, notes and the chosen time) are sent from their browser directly to BrandGrove; they are not stored in WordPress.
* **Connecting your site:** when you press Connect, your browser goes to BrandGrove with your site's address and name. After you approve, this site's server exchanges a one-time code with BrandGrove and stores a site id and a site secret in your WordPress options.
* **Plan status:** while connected, the settings page asks BrandGrove (at most about every 10 minutes, and when you press Refresh) for your business name, plan status and setup status. The request carries your site id and a signature; no visitor or customer data is sent.
* **Disconnecting or deleting the plugin** tells BrandGrove to revoke this site's secret.

BrandGrove terms of service: https://book.brandgrove.net/terms
BrandGrove privacy policy: https://book.brandgrove.net/privacy

== Installation ==

1. In WordPress, go to Plugins → Add New, search for "BrandGrove Booking", then Install and Activate. (Or upload the zip under Plugins → Add New → Upload Plugin.)
2. Go to Settings → BrandGrove Booking and press **Connect to BrandGrove**.
3. Sign in to BrandGrove, or create an account, then choose your business and press Connect.
4. Add the "BrandGrove Booking" block, or the `[brandgrove_booking]` shortcode, to a page.
5. Optional, with WooCommerce: edit a product, tick **Show BrandGrove Book now button** under Product data → General, and update the product.

== Frequently Asked Questions ==

= Do I need a BrandGrove account? =

Yes. You can create one while connecting. The Starter plan is $12.99 per month or $99 per year, with a 7-day free trial; you choose and manage your plan on BrandGrove (Manage plan & billing on the settings page).

= Does this plugin take payments? =

No. Your BrandGrove plan is billed on BrandGrove. The WooCommerce button only opens your booking form; it does not add anything to the cart.

= The form doesn't appear on my page. =

Check Settings → BrandGrove Booking: the site must be connected and online booking must be on. Connecting adds your site to the allowed websites in BrandGrove automatically; if you changed your site address, press Reconnect.

= What happens when I deactivate or delete the plugin? =

Deactivating keeps your connection, so reactivating just works. Deleting the plugin disconnects the site from BrandGrove and removes the plugin's settings. Your BrandGrove business and bookings are not affected.

== Screenshots ==

1. Customers pick a date and an arrival window on their phone.
2. Settings → BrandGrove Booking, connected: business, plan status and online booking status, with a link to manage your plan on BrandGrove.
3. Connecting on BrandGrove: choose your business (or create one) and press Connect.
4. The BrandGrove Booking block in the block editor.
5. The booking form on a published page.
6. The optional WooCommerce "Book now" button on a product page.

== Changelog ==

= 1.0.2 =
* Tested up to WordPress 7.2.
* Settings page: small Terms, Privacy policy and Support (email) links at the bottom.
* Advanced: an embed key that is not valid (for example one containing HTML) now shows "That embed key does not look right…" instead of "Settings saved.", and that message appears once.
* If the key typed into a shortcode or block is not valid, the booking form now uses the key saved from your BrandGrove connection instead, so a connected site keeps showing its form.
* The note editors see when no booking form can be shown now says more clearly what to do: refresh the status if the site is connected but has no key yet, or correct the key if it does not look right.
* If the booking form cannot load on your page, visitors now see "The booking form didn't load. Open the booking page." with a link to your booking page, instead of an empty space.

= 1.0.1 =
* Load the booking embed with WordPress script enqueue (async) instead of a raw script tag.

= 1.0.0 =
* Connect your BrandGrove account from WordPress (sign in or create an account), with plan and booking status.
* Optional WooCommerce "Book now" button on chosen products.
* Clean uninstall: disconnects the site and removes plugin data.

= 0.1.0 =
* First version: block and shortcode with a pasted embed key.

== Upgrade Notice ==

= 1.0.0 =
Adds one-click connect, plan status and the optional WooCommerce "Book now" button. Existing embed keys keep working.
