=== PixelFlow: Server Side Ad Tracking for WooCommerce ===
Contributors: pixelflow
Tags: server-side tracking, conversions api, facebook pixel, tiktok pixel, google ads
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Server-side ad tracking for WooCommerce. Send sales to Meta, Google Ads, TikTok, Reddit, Snapchat, ChatGPT Ads, Pinterest and more. No code, no GTM.

== Description ==

**Your ads are only as good as the data you send them.** iOS privacy rules, ad blockers and cookie limits stop browser pixels from firing, so your ad platforms miss sales and leads and optimise on half the picture.

PixelFlow fixes that. It sends your WooCommerce and WordPress conversions **server-side** to every ad platform you connect. Multi ad platform support includes **Meta (Facebook & Instagram), Google Ads, TikTok, Reddit, Snapchat, ChatGPT Ads, Pinterest and more**.

Built for store owners and marketers, not developers. Install the plugin, connect your ad platforms, and events start flowing. No code, no Google Tag Manager, no server to manage.

**Free 7-day trial, no credit card required.** [Start at pixelflow.so](https://pixelflow.so)

= Why store owners choose PixelFlow =

- **One plugin for all your ad platforms.** The same event is sent to each platform you connect, so you don't need a separate plugin for each one.
- **WooCommerce tracked automatically.** Add to Cart, Initiate Checkout and Purchase are sent from your server, with full order data.
- **Forms tracked automatically.** Contact Form 7, Elementor Pro, Fluent Forms, Gravity Forms, Ninja Forms and WPForms.
- **Point & click setup.** Tag any button or page from your dashboard. No GTM, no developer.
- **Set up with your AI.** Connect Claude, Claude Code, ChatGPT, Codex or Cursor and let it guide you through setup.
- **See what's working.** Attribution, conversion journeys and a full event log show what's driving your results.

= Supported ad platforms =

- **Meta (Facebook & Instagram):** Conversions API
- **Google Ads:** server-side conversions, sent to your conversion actions
- **TikTok:** Events API
- **Reddit:** Conversions API
- **Snapchat:** Conversions API
- **ChatGPT Ads:** server-side conversions
- **Pinterest:** Conversions API

Connect one platform or several. Ad platforms differ in the events they accept, so if one doesn't support an event type, PixelFlow skips it there and still sends it to the others.

= Automatic WooCommerce event tracking =

PixelFlow tracks the events that matter for ecommerce:

- **Add to Cart** with product, price and quantity
- **Initiate Checkout** with cart totals
- **Purchase** with full order data and revenue

Events are enriched with the data ad platforms use to match a buyer to an ad: hashed email, phone, name and address where available, plus browser identifiers, IP address and user agent. Better matching means more attributed sales and better data for your ads to optimise on.

**Store controls:**

- **Pick your events.** Turn Add to Cart, Initiate Checkout or Purchase on or off individually.
- **First purchase only.** Send Purchase only for a customer's first order, so subscription renewals and repeat orders don't count as new sales.
- **Exclude SKUs.** Stop specific products (gift cards, samples, wholesale items) from triggering events.
- **Free products.** Choose whether free products trigger Add to Cart, Checkout and Purchase events.
- **Product IDs for catalog ads.** Send product IDs in the format your Meta catalog uses, for dynamic product ads and catalog reporting.

= Automatic form tracking =

Turn on form tracking and PixelFlow detects the forms on your site from the most popular form plugins:

- Contact Form 7
- Elementor Pro Forms
- Fluent Forms
- Gravity Forms
- Ninja Forms
- WPForms

Choose the event each form sends (Lead, CompleteRegistration and more) and which fields to use. Contact details are normalised and SHA-256 hashed before they leave your server, and message text is never sent, stored or logged. Only have one name field? Pick it for both first and last name and PixelFlow splits it automatically.

= Point & click setup, no Google Tag Manager =

For anything else, use the PixelFlow dashboard:

- **Visual Tagger:** open your live site, click any button, link or form, and choose the event it should fire.
- **Page URL triggers:** fire an event when someone lands on a page, like /thank-you = Lead, with an optional value.

= Set up with your AI =

Prefer to ask? Connect PixelFlow to Claude, Claude Code, ChatGPT, Codex or Cursor. Your AI walks you through installing the plugin, connecting your ad platforms with a secure link and checking that tracking works, then suggests conversions to track. Nothing is created until you approve it.

= Clean data your ads can trust =

- **Bot blocking:** known bots, crawlers and automation tools are filtered out before they reach your ad platforms.
- **Deduplication:** when PixelFlow sends an event from both the browser and the server, the copies share an event ID so it is counted once. WooCommerce Add to Cart, Initiate Checkout and Purchase are sent from the server only.
- **Blocking rules:** decide when a browser event should not fire, such as a repeat from the same visitor or a page you want to leave out. WooCommerce events have their own controls in the plugin.
- **Exclude user roles:** keep administrators, shop managers and your own team out of your tracking.
- **Consent aware:** follows your cookie banner and the WP Consent API, holds events until consent is given where that is required, and honours Global Privacy Control in the US states that require it.

= See what's driving results =

- **Attribution:** visitors, leads, purchases and revenue by traffic source, including paid, organic and direct.
- **Conversion journeys:** the path behind your purchases and leads, from the first visit to the pages they viewed.
- **Event log:** your events, the data sent with them and which ad platforms received them.

= Also included =

- Unlimited events on every plan, with no per-event fees
- Stripe and Calendly integrations
- Debug logs for WooCommerce and form events
- Free setup help

= Not using WooCommerce? =

PixelFlow works on any WordPress site. Track leads from your forms, or tag buttons and pages with point & click triggers. PixelFlow also works on Webflow, Framer, Squarespace, HubSpot, Next.js, Lovable and more at [pixelflow.so](https://pixelflow.so).

= External services and privacy =

This plugin connects your site to PixelFlow, a third-party service that needs an account. It loads the PixelFlow tracking script from pixelflow.so, opens the PixelFlow dashboard (dashboard.pixelflow.so) to log in and set up, and sends events to the PixelFlow API (api.pixelflow.so).

When PixelFlow is active, it processes page views, product and cart interactions, purchases and, if you turn it on, form submissions. Event data can include order details, hashed contact details, browser and click identifiers, IP address, user agent and traffic source. PixelFlow then passes your conversions on to the ad platforms you connect. A platform you haven't connected receives nothing from PixelFlow.

Form submissions are sent only when form tracking is turned on in the Form Settings. A form event carries the event name, the form title, and the visitor's contact details (email, phone, name, city, state, postcode, country), normalised and SHA-256 hashed before they leave the server. Message bodies and other free-text fields are never sent, stored or logged.

When you save settings or change the connection, and on plugin update, activation and deactivation, the plugin also sends PixelFlow its version, the names of the WooCommerce events it tracks, and the form plugin, title and event of each tracked form, so the dashboard can list them. This report contains no visitor data.

Your data is handled under the terms and policies of PixelFlow and of each ad platform you connect:

- PixelFlow: [Terms](https://pixelflow.so/terms), [Privacy Policy](https://pixelflow.so/privacy)
- Meta: [Business Tools Terms](https://www.facebook.com/legal/businesstech), [Privacy Policy](https://www.facebook.com/privacy/policy)
- Google Ads: [Data Processing Terms](https://business.safety.google/adsprocessorterms/), [Privacy Policy](https://policies.google.com/privacy)
- TikTok: [Business Products (Data) Terms](https://ads.tiktok.com/i18n/official/policy/business-products-terms)
- Reddit: [Privacy Policy](https://www.reddit.com/policies/privacy-policy)
- Snapchat: [Business Tools Terms](https://www.snap.com/terms/snap-business-tools), [Privacy Policy](https://values.snap.com/privacy/privacy-policy)
- ChatGPT Ads (OpenAI): [Advertising Terms](https://openai.com/policies/advertising-terms/), [Privacy Policy](https://openai.com/policies/privacy-policy/)
- Pinterest: [Ad Data Terms](https://policy.pinterest.com/en/ad-data-terms), [Privacy Policy](https://policy.pinterest.com/en/privacy-policy)

Please make sure you have appropriate consent mechanisms in place where required by law (e.g. GDPR, CCPA).

= Links =

- [PixelFlow website](https://pixelflow.so)
- [Documentation](https://docs.pixelflow.so)
- [Support](https://pixelflow.so/contact)
- [Source code on GitHub](https://github.com/PixelFlow-org/pixelflow-wordpress)

*PixelFlow is an independent product and is not affiliated with, endorsed by or sponsored by Meta Platforms, Google, TikTok, Reddit, Snap, OpenAI, Pinterest, Anthropic, Cursor, Automattic or WooCommerce.*

== Installation ==

1. Install PixelFlow from **Plugins → Add New** (search for "PixelFlow") and click **Activate**.
2. Go to **Settings → PixelFlow Settings** and click **Start Free Trial** (or **Log In**). No credit card needed.
3. In the PixelFlow dashboard, connect the ad platforms you use: Meta, Google Ads, TikTok, Reddit, Snapchat, ChatGPT Ads or Pinterest.
4. Back in WordPress, reopen **Settings → PixelFlow Settings**. PixelFlow inserts its script and switches itself on; if it says it is not active, click **Activate PixelFlow**.
5. Clear any WordPress, hosting or CDN cache. WooCommerce events start sending automatically.
6. Optional: turn on **Form Settings** to track your forms, and set up exclusions under **WooCommerce Settings** and **Advanced Settings**.
7. If another plugin or code snippet already loads the same ad platform's pixel, turn it off so conversions aren't counted twice.

== Frequently Asked Questions ==

= What is PixelFlow? =

PixelFlow is a server-side ad tracking plugin for WordPress and WooCommerce. It sends your sales, leads and other events from the server to the ad platforms you connect, so they get the data the browser pixel misses.

= Which ad platforms does PixelFlow support? =

Meta (Facebook & Instagram), Google Ads, TikTok, Reddit, Snapchat, ChatGPT Ads and Pinterest.

= Can I send events to more than one ad platform? =

Yes. Each event is sent to every ad platform you connect that accepts it, with no separate setup per platform. The number of platforms included depends on your plan, and you can add more. See [pricing](https://pixelflow.so/pricing).

= How does Google Ads tracking work? =

Connect your Google Ads account in the PixelFlow dashboard and create a conversion action for each event you want to send. PixelFlow sends those conversions to Google Ads server-side. Google Ads starts receiving them about 6 hours after you create the action, and reports can take up to 72 hours.

= How is this different from a standard browser pixel? =

A browser pixel runs in your visitor's browser, where iOS privacy settings, ad blockers and cookie restrictions can block it. PixelFlow sends your events from the server too, so your ad platforms don't have to rely on the browser alone.

= Do I need to remove my existing pixel? =

We recommend it. PixelFlow manages tracking for the ad platforms you connect, so another plugin, theme setting or code snippet sending the same events to the same platform can count conversions twice. Our [documentation](https://docs.pixelflow.so) has removal guides for WooCommerce.

= Do I need Google Tag Manager or a developer? =

No. WooCommerce events are tracked automatically, form tracking can be switched on in the plugin, and anything else can be set up with point & click triggers in the PixelFlow dashboard.

= Can I set PixelFlow up with AI? =

Yes. Connect PixelFlow to Claude, Claude Code, ChatGPT, Codex or Cursor and it will guide you through setup. You still install the plugin and connect your ad accounts yourself, and you approve changes before they are made.

= Which WooCommerce events are tracked? =

Add to Cart, Initiate Checkout and Purchase, with product details, cart totals and full order data including revenue. You can turn each event on or off, include or exclude free products, exclude specific SKUs, and send Purchase only for a customer's first order.

= Which form plugins are supported? =

Contact Form 7, Elementor Pro, Fluent Forms, Gravity Forms, Ninja Forms and WPForms. Forms built with other tools can be tracked with a page URL or Visual Tagger trigger from the PixelFlow dashboard.

= Can I send product IDs for catalog / dynamic product ads? =

Yes. Turn on product IDs in WooCommerce Settings and choose the format that matches the Content ID in your Meta catalog. PixelFlow does not upload or sync your catalog. It tags each event with the ID so Meta can match it to products already in your catalog.

= Can I stop admins and staff being tracked? =

Yes. Under Advanced Settings, choose any user roles (Administrator, Editor, Shop manager and more) that should not be tracked. The tracking script is not loaded for them, and their form and WooCommerce events are not sent while they are signed in. A Purchase can still be sent when a payment gateway, automation or another staff member changes the order's status, and a tracking script added to the site by hand is not affected.

= Does PixelFlow help with GDPR and cookie consent? =

Yes. PixelFlow follows the choice made in supported cookie banners and the WP Consent API, and holds events until consent is given in regions that require it. It does not show a cookie banner of its own. You remain responsible for collecting consent where the law requires it.

= Will PixelFlow slow down my website? =

PixelFlow loads one tracking script, and WooCommerce and form events are sent from your server, so you don't need a separate tracking plugin for every ad platform.

= How do I know events are tracking correctly? =

The PixelFlow dashboard has an event log showing your events, the data sent with them and which ad platforms received them. You can also check in each ad platform's own events or conversions manager.

= Can I try PixelFlow for free? =

Yes. Every plan starts with a free 7-day trial, with no credit card required.

= What support is available? =

Documentation and email support on all plans, plus free setup help. Ask a question in the support forum, or contact us at [pixelflow.so](https://pixelflow.so/contact).

== Screenshots ==

1. Server-side ad tracking for WooCommerce: purchases sent to Meta, Google Ads, TikTok, ChatGPT Ads, Snapchat, Reddit and Pinterest.
2. WooCommerce settings: Add to Cart, Initiate Checkout and Purchase tracked with full order data.
3. Form tracking for Contact Form 7, Elementor Pro, Fluent Forms, Gravity Forms, Ninja Forms and WPForms.
4. Point & click Visual Tagger and page URL triggers. No code, no Google Tag Manager.
5. Set up with your AI: Claude, Claude Code, ChatGPT, Codex or Cursor.
6. Event log: see your events and the data sent to each ad platform.
7. Conversion journeys: the path behind your purchases and leads.
8. Attribution: visitors, leads and revenue by traffic source.
9. Clean data: bot blocking, deduplication, consent mode and blocking rules.
10. Product IDs for catalog ads, plus excluded SKUs.
11. Exclude admins, shop managers and any user role from tracking.

== Changelog ==

= 1.4.0 =
The plugin now tells PixelFlow which WooCommerce events and forms it tracks, after each settings save, once after an update and on deactivation, so your PixelFlow dashboard lists them and warns before you add a second trigger for the same event.

= 1.3.0 =
PixelFlow now turns itself on when a site is first connected, warns on the settings page when the site is not sending, and offers WooCommerce and form tracking in a one-time onboarding window; location is no longer read from the pf_loc cookie, as PixelFlow now resolves it from the visitor's IP; the settings page loads React from WordPress; with Consent mode disabled in PixelFlow, WooCommerce and form server events send for every visitor.

= 1.2.3 =
Excluded user roles now also stop WooCommerce AddToCart, InitiateCheckout and Purchase events from their own signed-in requests, so sites that exclude roles may see lower event counts

= 1.2.2 =
WooCommerce: optional setting to send Purchase only for a customer's first paid order, so subscription renewals and repeat orders stop counting as new purchases. Forms: events now include city, state, postcode and country from the visitor's location when the form has no such fields.

= 1.2.1 =
Refreshed the WordPress.org listing (description, screenshots, banner); listing images no longer ship inside the plugin zip.

= 1.2.0 =
Form submissions from Contact Form 7, Elementor Pro, Fluent Forms, Gravity Forms, Ninja Forms and WPForms can now be sent as Meta events from the server, off by default and configured per form.

= 1.1.20 =
WooCommerce AddToCart, InitiateCheckout and Purchase now include TikTok's ttp and ttclid when the shopper's cookies carry them.

= 1.1.19 =
AddToCart now reports product prices excluding tax, matching InitiateCheckout and Purchase, on stores that display prices including tax.

= 1.1.18 =
The plugin now derives external_id itself from the visitor id, using the same formula as the PixelFlow browser script, so guests are no longer collapsed onto a single site-wide identifier; added guzzle, httpx, aiohttp and meta-externalads to the bot signatures plus a meta-external catch-all for the rest of Meta's crawler family, stopped reporting speculative browser prefetch and anonymous cookieless add-to-cart URLs, named the matched rule in the debug log instead of BOT_UA, and a site missing its credentials now stops sending events.

= 1.1.17 =
Added GDPR consent gating: WooCommerce events now carry the visitor's consent state, resolved from the WP Consent API or the _pf_consent cookie. Raised the minimum supported WordPress version to 6.5, which the admin settings page requires. Added Refresh button to Debug Log popup in Advanced Settings, enabling log re-fetch without closing the modal.

= 1.1.16 =
Fixed a fatal error (HTTP 500) on WooCommerce add-to-cart when a third-party integration (e.g. CheckoutWC Order Bumps) calls the add-to-cart hook with null instead of an int/array for the variation arguments.

= 1.1.15 =
Initial setup fix

= 1.1.14 =
Added Product ID Format setting for WooCommerce events — choose between numeric ID, prefixed, SKU, legacy, or off; removed the redundant content_ids field from all event payloads.
Added support of the first and last touch attribution collection.

= 1.1.13 =
Add an option to exclude products with custom SKU from tracking
Custom filters introduced to disable certain e-commerce events programmatically: pixelflow_should_send_add_to_cart, pixelflow_should_send_initiate_checkout, pixelflow_should_send_purchase

= 1.1.12 =
Disable some WooCommerce events from tracking, add plugin version to logs

= 1.1.11 =
XStore theme false AddToCart event sending disabled

= 1.1.10 =
Woo events tracking hardened to prevent double or unnecessary events tracked

= 1.1.9 =
Improved Woo events tracking: blocked bots actions, cart updates now counts, include hashed customer details if the user is logged in, coupon in cart counts in products prices for InitiateCheckout and Purchase events

= 1.1.8 =
Fixed plugin authentication

= 1.1.7 =
Prevent sending events from bots to PixelFlow
Improved the way of finding the correct siteURL to send
Improved getting the UTM params

= 1.1.6 =
New logic for working with URL triggers (formerly known as tracking urls)

= 1.1.5 =
Added debug section to debug WooCommerce events

= 1.1.4 =
Track WooCommerce events, such as Add to Cart, Initiate Checkout, Purchase, using Woo hooks, so this is now working out of the box

= 1.1.3 =
Error handling and auth handling improved

= 1.1.2 =
Making e-mail field optional for register

= 1.1.1 =
Made the main plugin options available after setup even if not auth in PixelFlow

= 1.1.0 =
Simplified the analytics script, excluded dynamically loaded parameters, WordPress support up to 6.9

= 0.1.21 =
Replaced ob_ usage with javascript to add classes

= 0.1.20 =
Updated the way how the script is injected

= 0.1.19 =
Added button to quickly copy site ID (on the login screen)
Fixed Woo settings global variable name
Updated UI components

= 0.1.18 =
Main developer changed
Option name changed from pixelflow_script_code to pixelflow_code

= 0.1.17 =
Improved pixel id form field validation to prevent invalid values from submitting

= 0.1.16 =
* Added links to docs and PixelFlow Dashboard
* UX improved

= 0.1.15 =
* Initial public release
* Automatic PixelFlow tracking code insertion
* WooCommerce integration with auto-class assignment
* Settings page for configuration
* User role exclusion feature
* Debug mode for testing
* Support for all major PixelFlow event classes
