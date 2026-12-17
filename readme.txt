=== Ostal for Smoobu ===
Contributors: devthis
Tags: smoobu, booking calendar, vacation rental, direct booking, availability
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Take commission-free direct bookings on your own website with Smoobu: live availability calendar, instant prices and bookings synced to Smoobu.

== Description ==

**Ostal connects your WordPress site to your Smoobu account.** Guests see the real availability of your rentals, get the exact price for their dates, and book directly on your website. Smoobu stays your single source of truth: bookings made on Airbnb, Booking.com or in Smoobu block the website calendar, and website bookings land in Smoobu like any other channel.

Built for the new Smoobu API authentication (HMAC API key + secret, mandatory since 31 October 2026).

= What you get, for free =

* **Live availability calendar** that respects your Smoobu calendar, with changeover days shown as half days (departure in the morning, arrival in the afternoon) and optional nightly prices.
* **Instant quotes**: the price, minimum stay, arrival days, booking lead time and capacity come from your Smoobu booking settings, so the website never quotes a wrong price.
* **Booking requests**: guests send a request, you accept it with one click from WordPress and Ostal creates the reservation in Smoobu and emails the guest.
* **Or instant reservations**: the reservation is created in Smoobu immediately (payment on arrival or by bank transfer).
* **Smoobu's own booking engine** in one block, loaded only after a click to respect your visitors' privacy.
* **Instant updates with Smoobu webhooks**, registered in one click and protected by a secret URL.
* **Gutenberg blocks, shortcodes and an Elementor widget.**
* **Multilingual**: the widgets follow the page language (Polylang, WPML) for dates, prices and texts; guest emails are sent in the guest's language. Fully translatable; French, German and Korean translations will be published on translate.wordpress.org.
* **Privacy by design**: no third-party captcha (self-hosted proof-of-work anti-spam), API secret stored encrypted, personal data exporter and eraser, automatic anonymization after a configurable period, suggested privacy policy text.
* **Fast and light**: vanilla JavaScript, no jQuery, one small stylesheet with CSS variables, cached API calls that respect the Smoobu rate limit.
* **Accessible**: keyboard navigation in the calendar, labelled controls, live regions for prices and messages.

= Ostal Pro =

[Ostal Pro](https://extensions.devthis.fr/en/ostal-pro/) is an optional add-on for hosts who want to be paid online:

* Online payment with **Mollie** or **Stripe**, paid directly into your own account (full amount or deposit). The reservation is created in Smoobu once the payment is confirmed.
* Dates are **held during checkout**, so two guests cannot pay for the same night.
* **Smoobu extras** (breakfast, cleaning, bikes…) and **Smoobu discount codes** in the booking form.
* **Multi-property search**: dates and guests, then the list of available properties with their price.
* Customizable HTML emails, priority support and automatic updates.

Ostal is not affiliated with, endorsed or sponsored by Smoobu GmbH. "Smoobu" is a trademark of its respective owner.

= Development =

Ostal is developed in the open on [GitHub](https://github.com/DevThis-FR/ostal-for-smoobu): bug reports and pull requests are welcome there. Updates are only distributed through WordPress.org.

== External services ==

This plugin connects to services operated by Smoobu GmbH (Pappelallee 78/79, 10437 Berlin, Germany). It is needed to show the availability and prices stored in your Smoobu account and to create reservations there.

* **Smoobu API** (`https://login.smoobu.com`). Calls are made from your server, never from the visitor's browser, with the API key and secret you enter in the settings:
	* when you save or test your credentials and when properties are synchronized (daily): your account id and the list and details of your properties are read;
	* when a visitor displays a calendar: the availability and nightly prices of the property for the displayed months are read (results are cached);
	* when a visitor asks for a price: the property id, dates, number of guests and optional discount code are sent;
	* when a booking is created (instant mode, or when you accept a request): the dates, number of guests, price, and the guest's name, email, phone, optional postal address, message and language are sent;
	* when you register the webhook: your site's webhook URL is sent; Smoobu then calls this URL when your bookings or rates change.
* **Smoobu booking engine** (`https://login.smoobu.com/js/Settings/BookingToolIframe.js` and the booking engine page). Only if you add the booking engine block or `[ostal_engine]` shortcode; by default it is loaded only after the visitor clicks, and then the visitor's browser connects to Smoobu.

Smoobu terms and conditions: https://www.smoobu.com/en/terms/ — Smoobu privacy policy: https://www.smoobu.com/en/privacy-policy/

== Installation ==

1. Install and activate the plugin.
2. In Smoobu, open **Settings > Advanced > API Keys**, click **Create API Key**, then **Generate Secret**. You do not need the "Guest Data (PII)" option.
3. In WordPress, open **Ostal > Settings > Connection**, paste the key and the secret and click **Save and test the connection**. Your properties are imported.
4. Click **Register automatically in Smoobu** to enable instant calendar updates (requires HTTPS).
5. Add the **Ostal booking** block (or `[ostal_booking apartment="ID"]`, or the Elementor widget) to the page of each property.
6. Choose what happens when a guest books in **Ostal > Settings > Booking**, and set your rental terms page.

Advanced: you can define `OSTAL_API_KEY` and `OSTAL_API_SECRET` in `wp-config.php` instead of storing them in the database.

== Frequently Asked Questions ==

= Do I need a paid Smoobu plan? =

You need a Smoobu account with access to API keys (Settings > Advanced > API Keys).

= Are the prices on my website the same as in Smoobu? =

Yes. Ostal asks Smoobu for the price of each stay using your Smoobu booking settings (nightly rates, cleaning fee, extra guests, long-stay discounts, discount codes). Nothing is calculated in WordPress.

= Does a booking made on Airbnb or Booking.com block my website calendar? =

Yes, through Smoobu's channel manager. With the webhook registered the website is updated immediately, otherwise within the cache duration (15 minutes by default).

= How do guests pay? =

With the free version: on arrival or by bank transfer (instant reservation or request mode), or through the online payment configured in the Smoobu booking engine (block "Smoobu booking engine"). With Ostal Pro: online with Mollie or Stripe on your own account.

= Is the old "bookingflow Smoobu for WP" plugin compatible? =

No. That plugin uses the legacy Api-Key authentication that Smoobu switched off on 31 October 2026. Ostal uses the new HMAC authentication. You can deactivate the old plugin and add Ostal blocks in place of its calendar.

= My site is multilingual. =

Create one page per language and add the block to each one. Dates, prices and texts follow the page language, and the guest's language is sent to Smoobu with the reservation.

= Can I change the design? =

Choose your colors in Ostal > Settings > Display or in the Elementor widget, override the CSS variables (`--ostal-accent`, `--ostal-available`, `--ostal-booked`, `--ostal-text`, `--ostal-radius`), or copy the templates from `templates/` to `yourtheme/ostal/`.

= Is there a captcha? =

No third-party captcha. The booking form uses a self-hosted proof-of-work challenge (solved invisibly by the visitor's browser), a honeypot field and rate limits.

= Where is the data stored? =

Booking requests are stored in WordPress (private post type, administrators only) and in Smoobu. Personal data is anonymized in WordPress after 730 days by default, and is handled by the WordPress personal data exporter and eraser.

== Screenshots ==

1. Calendar with changeover days, live price and booking form.
2. Mobile view.
3. Connection settings: HMAC credentials and webhook.
4. Properties imported from Smoobu, with their shortcodes.
5. Booking request details with one-click acceptance.

== Changelog ==

= 1.0.6 =
* Settings fields are sanitized one by one where they are read. Add-ons now read their own settings fields.
* Colour variables printed late are attached through the WordPress style queue.
* Translations now come from translate.wordpress.org language packs.

= 1.0.5 =
* Links to Ostal Pro point to its new page.
* Readme and plugin header aligned for the WordPress.org directory.

= 1.0.4 =
* The whole stay, from arrival to departure, now shows in the accent colour, as "Your stay" in the legend. While the departure is being chosen, the nights in between show a lighter preview.
* The "Clear dates" link keeps its look with themes that style every button (Hello Elementor), with a 44 px touch target.

= 1.0.3 =
* Every calendar now shows a legend: available, not available, arrival only, departure only and, in the booking widget, your selected stay. Developers can hide it with the `ostal_show_legend` filter.
* Better readability on phones: 15 px labels, 14 px weekdays, 44 px touch targets (month arrows, days, fields), 16 px fields (no zoom on iOS), stronger contrast for secondary text (at least 4.5:1), no line break inside Korean words.

= 1.0.2 =
* Colours and corner radius from the settings now apply when the module is placed with Elementor (its stylesheet is printed early).

= 1.0.1 =
* Dates without a price in Smoobu now show "Price confirmed by the host" instead of 0, and are always handled as booking requests.
* Calendar and buttons keep their look with themes that style every button (Hello Elementor, Elementor kits).
* Correct singular/plural for the guest count in the admin.

= 1.0.0 =
* First release: availability calendar, live quotes, booking requests and instant reservations synced to Smoobu, official booking engine block, webhooks, blocks, shortcodes, Elementor widget, French, German and Korean translations.

== Upgrade Notice ==

= 1.0.6 =
Code quality update for the WordPress.org directory. Update Ostal Pro to 1.1.1 or later at the same time.

= 1.0.5 =
Updated links, no functional change.

= 1.0.4 =
Shows the whole selected stay in the accent colour and fixes the "Clear dates" link with Hello Elementor.

= 1.0.3 =
Adds a legend under the calendars and improves readability on phones.

= 1.0.2 =
Applies your colour settings on Elementor pages.

= 1.0.1 =
Fixes the price display for dates without a Smoobu price, and calendar styling with Hello Elementor.

= 1.0.0 =
First release.
