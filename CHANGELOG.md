# Changelog

## 1.0.21

- Remove the new mandatory include dependency from activation; register base pricing from the plugin entry file.
- Add initial-load regression coverage.

## 1.0.20

- Expose published base catalog pricing through WooCommerce-authenticated read access.
- Read saved base currency and edit-context prices together, independently of frontend currency switchers.
- Provide `converloop_base_product_pricing` for custom price data stores.

## 1.0.19

- Clear WordPress dashboard header floats before the promotion to prevent a narrow mobile banner.
- Keep the promotion branding within the available width on small screens.

## 1.0.18

- Pass the filtered WooCommerce currency to the embed loader without sending visitor cookies, cart contents or prices.
- Add `converloop_storefront_pricing_context` for currency integrations. Converloop verifies amounts independently against the store API.

## 1.0.17

- Added a WhatsApp subscription setup link for connecting WooCommerce order automation without enabling a website chatbot.
- Kept checkout consent controls optional and independent from the store connection.

## 1.0.16

- Updated the settings heading to AI Built for Every Business with a width-limited product description.
- Compacted promotion branding, heading and call to action into one responsive row above the features.

## 1.0.15

- Added the promotion to the main WordPress Dashboard with a seven-day dismissal per user.
- Kept the settings promotion always visible and added the Meta Tech Provider logo to both promotions.
- Matched the promotion background to the settings header and tightened header spacing.
- Updated WhatsApp feature copy and removed the Lead Inbox and partner program links.

## 1.0.14

- Added a responsive promotion for WhatsApp AI, Lead Inbox and agency workspaces on the plugin settings page.
- Saved promotion dismissal per WordPress user, with nonce and capability checks.
- Added the Meta Tech Provider logo to the settings header.

## 1.0.13

- Updated the WordPress.org contributor listing to the Converloop brand account.

## 1.0.12

- Moved settings to a dedicated Converloop AI admin menu for both Multipurpose and WooCommerce chatbots.
- Added clearer Widget ID guidance and links to open the Converloop dashboard or start a free trial.

## 1.0.8

- Added separate optional WhatsApp order-update and marketing consent controls.
- Supported WooCommerce classic and block checkout consent fields.
- Kept chatbot installation independent from commerce consent collection.

## 1.0.7

- Replaced the hero icon/text lockup with the full Converloop white logo.
- Made plugin author and website metadata links open safely in a new tab.

## 1.0.6

- Kept WordPress admin notices outside the Converloop hero.
- Updated the settings header with the Converloop logo and primary brand color.
- Replaced legacy internal branding with Converloop identifiers.

## 1.0.5

- Rebrand the plugin and production service from Nexaflow to Converloop AI.

## 1.0.4

- Hard-code the production host and remove the URL field from plugin settings.

## 1.0.3

- Use a secure Widget ID for storefront installation.

## 1.0.2

- Replace the native enable checkbox with an accessible toggle switch.

## 1.0.1

- Redesign the settings page with a responsive branded interface.
- Add a direct Settings action on the WordPress Plugins page.

## 1.0.0

- Add a configurable WooCommerce chatbot embed.
- Declare WooCommerce HPOS compatibility.
- Remove plugin settings on uninstall.
# 1.0.11

- Generate the external embed tag with the WordPress script API.
- Explicitly verify the WooCommerce checkout nonce before processing consent fields.

# 1.0.10

- Document the Converloop hosted external service, transmitted data, and applicable Terms and Privacy Policy.
- Package the plugin using the approved `converloop-ai-chatbot` slug.
