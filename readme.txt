=== Product Page Layouts for WooCommerce ===
Contributors: dottechsol
Tags: woocommerce, product page, product templates, product design, product layout
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Full-width, high-converting WooCommerce product page layouts that work on any theme. Native purchase forms, product assignments and one-click restore.

== Description ==

Product Page Layouts is a template-first WooCommerce product page designer. Choose a real product, preview a layout, personalize optional factual content and publish to one product, selected products or all eligible products.

* Full-Width Conversion Hero: banner hero, trust strip, benefit cards and full-width lower sections.
* Sticky Buy-Box Split: tall stacked gallery with a sticky price, options and add-to-cart card.
* Digital / SaaS Launch Page: showcase header, key-facts grid, demo band and FAQ accordion.
* Works with Storefront, Twenty Twenty-Five, Astra, Kadence, Blocksy, GeneratePress and other standard WooCommerce themes. Your own header and footer are kept; the product area becomes a full-width canvas.
* Single, selected and global assignment rules, rule exclusions and explicit original-page overrides.
* Real-product desktop, tablet and mobile preview, private supplemental-content drafts, basic styling and a short tutorial video.
* Native WooCommerce price, stock, variation and add-to-cart hooks.
* One-click original-page restore, previous settings undo, safe mode, JSON and readable content export.
* Local assets, no telemetry or external service required to render a page.
* Translatable interface and guarded WPML/Polylang string integration.

Classic themes use a full-width canvas template between the theme's header and footer. Block themes keep their header and footer template parts. Products owned by a page builder keep their native page. Test on staging before use.

An optional Pro add-on adds nine more full-page layouts (twelve in total): Editorial Lookbook, Express Deal, Tech Spec Sheet, Beauty Routine, Home & Living, Subscription & Box, B2B Wholesale / Bulk, Food & Beverage DTC and Fitness & Supplement. It also adds Pro conversion sections, category and tag rules and brand presets. The settings screen shows each Pro layout as a bundled static preview image with links to the Pro page and the Pro trial; the Pro layouts themselves are only available in the separate Pro add-on, and nothing is sent from your site.

== External services ==

This plugin can show a short tutorial video. The video is hosted on YouTube (a Google service) and embedded from youtube-nocookie.com.

* When it is contacted: only after you click the Play button on the tutorial poster in the plugin's own settings screen, or click the "Watch on YouTube" link. Nothing is sent to YouTube when the plugin is installed or activated, or when any admin page, including the plugin screen, loads. The poster image is bundled with the plugin.
* What is sent: once the player loads, or the link opens, your browser's IP address, browser information and any cookies or identifiers that YouTube or Google may set or read, as with any embedded YouTube video. The plugin itself sends nothing from your server.
* Why: to play the tutorial.
* Terms and privacy: YouTube Terms of Service https://www.youtube.com/t/terms and Google Privacy Policy https://policies.google.com/privacy .

The video ID can be changed or removed with the `pplay_free_tutorial_yt_id` filter (an empty value hides the video).

== Installation ==

1. Ensure WooCommerce is installed and active.
2. Install the ZIP and activate the plugin.
3. Open WooCommerce > Product Pages. The plugin starts in safe mode and does not alter existing pages automatically.
4. Choose a published product and a layout. Preview the actual product, save optional factual content as a draft, then publish to the single product first.
5. Verify the native purchase flow on staging, including variations if applicable. Purge any page cache after rule changes.
6. Use the Rules and Health screens for exceptions, undo, safe mode and export.

== Frequently Asked Questions ==

= Does it replace my checkout? =
No. The design uses native WooCommerce purchase hooks. It does not replace cart or checkout pages.

= Can I use my existing theme? =
Layouts run on any standard WooCommerce theme. Products owned by a page builder fall back to the native page.

= Does it change original product information? =
No. Title, price, stock, product images, description and purchase data remain WooCommerce data. Supplemental fields and assignments are stored separately.

= Can I restore a product page? =
Choose Use original page. This explicit override takes precedence over all assignments. Undo restores the previous settings, and safe mode disables all layouts. Clear page caches after these actions.

= What happens on deactivate or uninstall? =
Deactivation restores native rendering and retains design data. Reactivation starts in safe mode. Export settings or use the Health screen's explicit deletion action before uninstalling. Deleting the plugin removes its interface settings (Quick Start and tutorial flags, review reminder) but, by design, retains your layout assignments and supplemental content so a reinstall does not lose your work; use the Health screen's deletion action first if you want those removed too. No products, media or orders are ever deleted.

= Can I see the Pro layouts before buying? =
Yes. The settings screen shows each Pro layout as a static preview image of a demo product, and links to a 7 day free trial of the Pro add-on.

= Does it send data to another service? =
No analytics or tracking is used, and rendering a page needs no external service. The only external service is YouTube, for the optional tutorial video, and it is contacted only after you click Play or Watch on YouTube (see External services). Media URLs are generated from WordPress attachments; any external media or CDN behavior configured by the store remains the store owner's responsibility.

= Where can I get help? =
Open the Quick Start panel or the Help section on the settings screen to watch the short tutorial. Support: contact@dottechsolution.com.pk.

== Screenshots ==

1. Setup screen using a local test product and a visual layout picker.
2. Sticky Buy-Box Split on a desktop product page.
3. Digital / SaaS Launch Page on a desktop product page.
4. Full-Width Conversion Hero on a mobile product page.
5. Rules, original overrides and compatibility controls.

== Changelog ==

= 0.4.0 =
* Renamed to Product Page Layouts for WooCommerce (new slug product-page-layouts).
* The Pro layouts are no longer part of this plugin. The picker shows the nine Pro layouts as bundled static preview images with Try 7 days free and Upgrade to Pro links; the Pro add-on registers and renders them.
* Safe one-time redirect to the settings page after a single activation (skipped for bulk, network, WP-CLI, AJAX and REST activation).
* Dismissible Quick Start panel on first visit, with a click-to-play tutorial video (YouTube, loaded only after you click Play; see External services) and a link to reopen it. Removed the unused local tutorial placeholder.

= 0.3.0 =
* Settings screen is now two columns with a sticky right sidebar holding the Upgrade to Pro card and an optional, dismissible Write a review card.
* Four new Pro layouts: Subscription & Box, B2B Wholesale / Bulk, Food & Beverage DTC and Fitness & Supplement (nine Pro layouts, twelve in total).
* New filters pplay_pro_url and pplay_trial_url for the Pro links.

= 0.2.0 =
* Works on any standard WooCommerce theme; the two-theme restriction is gone.
* New full-width canvas for classic themes and a full-width block template for block themes (fixes the narrow column on Twenty Twenty-Five).
* Three redesigned layouts with different page structures: Conversion Hero, Sticky Buy-Box Split and Digital / SaaS Launch.
* Simpler settings screen with real layout thumbnails, a Pro overview and an optional review request.

= 0.1.0 =
* Initial Free engineering candidate.
