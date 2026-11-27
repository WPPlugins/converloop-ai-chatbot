=== Converloop AI Chatbot ===
Contributors: converloop
Tags: chatbot, ai, support, woocommerce
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.21
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a Converloop AI chatbot to any WordPress website, with optional WooCommerce and WhatsApp checkout features.

== Description ==

This plugin installs the Converloop AI chatbot embed on any WordPress website. It supports Multipurpose AI chatbots and WooCommerce AI chatbots. When WooCommerce is active, optional store features such as WhatsApp checkout consent are also available.

== Installation ==

1. Upload and activate the plugin.
2. Open Converloop AI from the main WordPress admin menu.
3. In your Converloop subscription, select Install on your website and copy the Widget ID into the plugin.
4. Enable the chatbot and save.

WhatsApp commerce automations are optional. In the same settings page, merchants can separately enable unchecked order-update (Utility) and offers (Marketing) consent choices. The chatbot continues to work without those choices.

== External services ==

This plugin connects to the Converloop AI hosted service at https://converloop.com. Converloop AI is a service provided by Nextech Studio. This external service is required to load and operate the chatbot; the plugin cannot provide chatbot functionality without it.

When the chatbot is enabled, the plugin loads either https://converloop.com/embed.js or https://converloop.com/woocommerce-embed.js on public website pages. The request sends the website visitor's IP address and standard browser request information to Converloop, as occurs when loading any external script. It also includes the configured Converloop Widget ID, or legacy tenant and subscription identifiers, so Converloop can identify the chatbot configuration. The configured widget position is included as well.

When a visitor uses the chatbot, the hosted script may send the current page URL and referring page, chatbot messages, session identifiers, timestamps, and information the visitor voluntarily enters, such as name, email address, phone number, lead details, and order lookup information. This information is sent only as needed to provide chatbot replies, lead capture, product or order assistance, conversation history, security, diagnostics, and other features enabled by the site owner in their Converloop account.

On WooCommerce stores, optional WhatsApp consent choices can be displayed at checkout. The plugin records the customer's selected consent and the displayed disclosure text in the WooCommerce order. When the merchant has configured related Converloop commerce automations, this information may be processed by Converloop to provide those requested automations. These choices are optional and are not preselected.

Use of the Converloop service is subject to the following policies:

* Terms of Service: https://converloop.com/terms
* Privacy Policy: https://converloop.com/privacy

== Changelog ==

= 1.0.21 =
* Keep authenticated base pricing in the plugin entry file so incomplete updates cannot omit a required PHP module.

= 1.0.20 =
* Add authenticated base-catalog pricing for integrations when currency switchers alter storefront prices or hide currency settings.
* Keep base amounts paired with their saved currency; reuse existing WooCommerce REST API read permissions.

= 1.0.19 =
* Keep the dashboard promotion below WordPress Screen Options and Help controls so it uses the available mobile width.
* Allow promotion branding to shrink within narrow screens without clipping.

= 1.0.18 =
* Pass the current WooCommerce currency as a storefront hint, with a filter for converter integrations. Prices are verified by Converloop against the store API.

= 1.0.17 =
* Add WhatsApp-only WooCommerce setup using a WhatsApp subscription ID, without enabling the website chatbot.
* Keep checkout consent collection optional and separate from store authorisation.

= 1.0.16 =
* Introduce the full product range in the settings header with a readable description width.
* Compact the promotion layout with smaller branding and an inline call to action.

= 1.0.15 =
* Show the promotion on the main WordPress Dashboard, with dismissal lasting seven days per user.
* Keep the promotion visible in plugin settings and add the Meta Tech Provider logo to the card.
* Tighten header spacing and refresh promotion styling and feature descriptions.

= 1.0.14 =
* Add a dismissible promotion on the plugin settings page, saved separately for each WordPress user.
* Show the Meta Tech Provider logo alongside Converloop branding.

= 1.0.13 =
* Update the WordPress.org contributor listing to the Converloop brand account.

= 1.0.12 =
* Move settings to a dedicated Converloop AI admin menu for both Multipurpose and WooCommerce chatbots.
* Add clearer Widget ID guidance and links to open the Converloop dashboard or start a free trial.

= 1.0.11 =
* Generate the external embed tag with the WordPress script API.
* Explicitly verify the WooCommerce checkout nonce before processing consent fields.

= 1.0.10 =
* Clearly document the Converloop hosted external service and the data sent to it.
* Package the plugin under the approved converloop-ai-chatbot slug.

= 1.0.9 =
* Keep storefront chatbot placement to the supported bottom-right and bottom-left positions.
* Safely move previously saved top positions to bottom-right.

= 1.0.8 =
* Add optional store-branded WhatsApp Utility and Marketing consent choices for classic and block checkout.
* Store consent evidence with the WooCommerce order for Converloop event automations.
* Keep chatbot installation independent from commerce consent collection.

= 1.0.7 =
* Use the full Converloop white logo in the settings hero.
* Open plugin author and website links in a new browser tab.

= 1.0.6 =
* Keep WordPress admin notices outside the Converloop hero.
* Refresh the settings page with the Converloop logo and brand colors.
* Replace legacy internal branding with Converloop identifiers.

= 1.0.5 =
* Rebrand the plugin and production service from Nexaflow to Converloop AI.

= 1.0.4 =
* Use the production service URL automatically and remove the URL setting.

= 1.0.3 =
* Use a secure Widget ID for storefront installation.

= 1.0.2 =
* Replace the native enable checkbox with an accessible toggle switch.

= 1.0.1 =
* Add a modern responsive settings experience and a direct Plugins-page Settings link.

= 1.0.0 =
* Initial release.
