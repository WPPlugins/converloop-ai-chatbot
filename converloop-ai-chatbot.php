<?php
/**
 * Plugin Name: Converloop AI Chatbot
 * Plugin URI: https://converloop.com/product/multipurpose-ai-chatbot
 * Description: Adds Converloop AI chatbots to WordPress, with optional WooCommerce features.
 * Version: 1.0.21
 * Author: Converloop AI
 * Author URI: https://converloop.com
 * Developer: Converloop AI
 * Developer URI: https://converloop.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: converloop-ai-chatbot
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 10.1
 */

defined('ABSPATH') || exit;

final class Converloop_AI_WooCommerce_Chatbot
{
    private const OPTION = 'converloop_ai_woocommerce_settings';
    private const APP_URL = 'https://converloop.com';
    private const PROMOTION_DISMISSED = 'converloop_ai_promotion_dismissed';

    public static function boot(): void
    {
        add_action('rest_api_init', [self::class, 'register_base_pricing']);
        add_action('before_woocommerce_init', [self::class, 'declare_compatibility']);
        add_action('admin_menu', [self::class, 'admin_menu']);
        add_action('admin_init', [self::class, 'register_settings']);
        add_action('admin_enqueue_scripts', [self::class, 'admin_assets']);
        add_action('admin_notices', [self::class, 'dashboard_promotion']);
        add_action('wp_ajax_converloop_dismiss_promotion', [self::class, 'dismiss_promotion']);
        add_action('admin_post_converloop_dismiss_promotion', [self::class, 'dismiss_promotion']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_chatbot']);
        add_filter('script_loader_tag', [self::class, 'add_script_attributes'], 10, 3);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [self::class, 'plugin_action_links']);
        add_filter('plugin_row_meta', [self::class, 'plugin_row_meta'], 10, 2);
        add_action('woocommerce_init', [self::class, 'register_checkout_consent_fields']);
        add_action('woocommerce_set_additional_field_value', [self::class, 'mirror_block_checkout_consent'], 10, 4);
        add_action('woocommerce_review_order_before_submit', [self::class, 'render_classic_checkout_consent']);
        add_action('woocommerce_checkout_create_order', [self::class, 'save_classic_checkout_consent'], 10, 2);
    }

    /** Authenticated base pricing stays in the entry file to avoid incomplete-update activation errors. */
    public static function register_base_pricing(): void
    {
        if (!function_exists('wc_get_product')) return;
        // The wc namespace uses WooCommerce's existing consumer-key authentication
        // and read/write key permissions; no new shared secret or public endpoint.
        register_rest_route('wc/v3', '/converloop/base-prices', [
            'methods' => 'GET',
            'permission_callback' => static function () {
                return function_exists('wc_rest_check_post_permissions') && wc_rest_check_post_permissions('product', 'read');
            },
            'args' => ['include' => ['required' => true, 'type' => 'string', 'validate_callback' => static function ($value) {
                return is_string($value) && preg_match('/^\d+(?:,\d+){0,99}$/D', $value);
            }]],
            'callback' => static function ($request) {
                global $wpdb;
                // Read the saved base option, not get_woocommerce_currency(), which
                // currency switchers intentionally filter for the current visitor.
                $currency = strtoupper((string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'woocommerce_currency')));
                if (!preg_match('/^[A-Z]{3}$/D', $currency)) return new WP_Error('converloop_currency_unavailable', 'Base currency is unavailable.', ['status' => 422]);
                $products = [];
                foreach (array_unique(array_map('absint', explode(',', $request['include']))) as $id) {
                    $product = wc_get_product($id);
                    if (!$product || $product->get_status() !== 'publish') continue;
                    if ($product->is_type('variation')) {
                        $parent = wc_get_product($product->get_parent_id());
                        if (!$parent || $parent->get_status() !== 'publish') continue;
                    }
                    // edit context bypasses frontend price conversion filters.
                    $money = apply_filters('converloop_base_product_pricing', [
                        'price' => $product->get_price('edit'), 'currency' => $currency,
                        'price_range' => $product->is_type('variable') || $product->is_type('grouped'),
                    ], $product);
                    if (!is_array($money) || !preg_match('/^[A-Z]{3}$/D', (string) ($money['currency'] ?? ''))
                        || !preg_match('/^\d+(?:\.\d+)?$/D', (string) ($money['price'] ?? ''))) continue;
                    $products[] = ['id' => $id, 'price' => (string) $money['price'], 'currency' => $money['currency'],
                        'price_range' => !empty($money['price_range'])];
                }
                $response = rest_ensure_response(['source' => 'converloop_base_catalog', 'products' => $products]);
                $response->header('Cache-Control', 'no-store, private');
                return $response;
            },
        ]);
    }

    public static function declare_compatibility(): void
    {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }

    public static function admin_menu(): void
    {
        add_menu_page(
            __('Converloop AI Chatbot', 'converloop-ai-chatbot'),
            __('Converloop AI', 'converloop-ai-chatbot'),
            class_exists('WooCommerce') ? 'manage_woocommerce' : 'manage_options',
            'converloop-ai-chatbot',
            [self::class, 'settings_page'],
            'dashicons-format-chat',
            58
        );
    }

    public static function register_settings(): void
    {
        register_setting('converloop_ai_woocommerce', self::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [self::class, 'sanitize_settings'],
            'default' => [],
        ]);
    }

    public static function plugin_action_links(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=converloop-ai-chatbot')) . '">' . esc_html__('Settings', 'converloop-ai-chatbot') . '</a>');
        return $links;
    }

    public static function plugin_row_meta(array $links, string $file): array
    {
        if ($file !== plugin_basename(__FILE__)) return $links;

        return array_map(static function ($link) {
            if (strpos($link, '<a ') === false || strpos($link, ' target=') !== false) return $link;
            return preg_replace('/<a\s+/', '<a target="_blank" rel="noopener noreferrer" ', $link, 1);
        }, $links);
    }

    public static function admin_assets(string $hook): void
    {
        if (!in_array($hook, ['toplevel_page_converloop-ai-chatbot', 'index.php'], true)) return;
        if (!current_user_can('manage_options') && !current_user_can('manage_woocommerce')) return;

        wp_enqueue_script('converloop-admin-promotions', plugin_dir_url(__FILE__) . 'assets/admin-promotions.js', [], '1.0.19', true);
        wp_register_style('converloop-woocommerce-admin', false, [], '1.0.19');
        wp_enqueue_style('converloop-woocommerce-admin');
        wp_add_inline_style('converloop-woocommerce-admin', '
            .converloop-admin{max-width:1040px;margin:28px 20px 0 0;color:#172033}
            .converloop-hero{position:relative;overflow:hidden;border-radius:20px;padding:34px;background:linear-gradient(135deg,#087c5a 0%,#10b77f 58%,#26c995 100%);color:#fff;box-shadow:0 18px 42px rgba(16,183,127,.22)}
            .converloop-hero:after{content:"";position:absolute;width:260px;height:260px;border-radius:50%;right:-70px;top:-120px;background:rgba(255,255,255,.12)}
            .converloop-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:24px}
            .converloop-brand{position:relative;z-index:1;min-width:0}
            .converloop-meta{position:relative;z-index:1;display:inline-flex;align-items:center;flex-shrink:0;padding:10px 16px;border-radius:12px;background:#fff}
            .converloop-meta img{display:block;width:126px;height:auto}
            .converloop-logo{display:block;width:210px;max-width:100%;height:auto;margin-bottom:16px}
            .converloop-hero h1{position:relative;z-index:1;color:#fff;font-size:30px;line-height:1.2;margin:0 0 10px;padding:0}
            .converloop-hero p{position:relative;z-index:1;max-width:68ch;margin:0;color:#e6fff6;font-size:15px;line-height:1.65}
            .converloop-grid{display:grid;grid-template-columns:minmax(0,1fr) 290px;gap:22px;margin-top:22px}
            .converloop-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:26px;box-shadow:0 8px 24px rgba(15,23,42,.06)}
            .converloop-card h2{margin:0 0 5px;font-size:19px;color:#172033}
            .converloop-muted{color:#64748b;margin:0 0 24px;line-height:1.55}
            .converloop-field{margin-bottom:20px}
            .converloop-field label{display:block;font-weight:600;color:#25324a;margin-bottom:7px}
            .converloop-field input[type=text],.converloop-field input[type=url],.converloop-field input[type=number],.converloop-field select{width:100%;max-width:none;min-height:44px;border:1px solid #cbd5e1;border-radius:9px;padding:8px 12px;box-shadow:none}
            .converloop-field input:focus,.converloop-field select:focus{border-color:#10b77f;box-shadow:0 0 0 3px rgba(16,183,127,.14)}
            .converloop-help{display:block;color:#64748b;margin-top:6px;font-size:12px}
            .converloop-toggle{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:16px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;margin-bottom:24px}
            .converloop-toggle strong{display:block;color:#172033;margin-bottom:3px}.converloop-toggle span{color:#64748b;font-size:12px}
            .converloop-switch{position:relative;display:inline-block;flex:0 0 auto;width:48px;height:26px;margin:0;cursor:pointer}
            .converloop-switch input{position:absolute;width:1px!important;height:1px!important;margin:-1px!important;padding:0!important;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
            .converloop-switch-track{position:absolute;inset:0;border-radius:999px;background:#cbd5e1;transition:background .2s ease,box-shadow .2s ease}
            .converloop-switch-track:before{content:"";position:absolute;width:20px;height:20px;left:3px;top:3px;border-radius:50%;background:#fff;box-shadow:0 2px 5px rgba(15,23,42,.25);transition:transform .2s ease}
            .converloop-switch input:checked + .converloop-switch-track{background:#10b77f}
            .converloop-switch input:checked + .converloop-switch-track:before{transform:translateX(22px)}
            .converloop-switch input:focus-visible + .converloop-switch-track{box-shadow:0 0 0 3px rgba(16,183,127,.22)}
            .converloop-actions{display:flex;align-items:center;gap:14px;padding-top:5px}
            .converloop-actions .button-primary{min-height:42px;padding:0 22px;border:0;border-radius:9px;background:#10b77f;font-weight:600}.converloop-actions .button-primary:hover{background:#0d9669}
            .converloop-status{display:flex;align-items:center;gap:9px;padding:13px 14px;border-radius:10px;background:#f0fdf4;color:#166534;font-weight:600;margin-bottom:20px}
            .converloop-status.off{background:#fff7ed;color:#9a3412}.converloop-dot{width:9px;height:9px;border-radius:50%;background:#22c55e}.converloop-status.off .converloop-dot{background:#f97316}
            .converloop-steps{margin:18px 0 0;padding:0;list-style:none;counter-reset:converloop-step}.converloop-steps li{position:relative;padding:0 0 20px 36px;color:#475569;line-height:1.5}.converloop-steps li:before{counter-increment:converloop-step;content:counter(converloop-step);position:absolute;left:0;top:-2px;display:grid;place-items:center;width:25px;height:25px;border-radius:50%;background:#dff8ef;color:#087c5a;font-weight:700;font-size:12px}
            .converloop-note{margin-top:18px;padding:14px;border-radius:10px;background:#f8fafc;color:#475569;font-size:12px;line-height:1.55}
            .converloop-account{margin-top:20px;padding-top:20px;border-top:1px solid #e2e8f0}.converloop-account p{color:#64748b;font-size:12px;line-height:1.55;margin:6px 0 12px}.converloop-account-actions{display:flex;flex-wrap:wrap;gap:8px}.converloop-account-actions .button{display:inline-flex;align-items:center;justify-content:center;min-height:36px;border-radius:8px}.converloop-account-actions .button-primary{background:#10b77f;border-color:#10b77f}.converloop-account-actions .button-primary:hover{background:#0d9669;border-color:#0d9669}
            .converloop-promotion{box-sizing:border-box;position:relative;overflow:hidden;margin-top:22px;padding:24px;border-radius:16px;background:linear-gradient(135deg,#087c5a 0%,#10b77f 58%,#26c995 100%);color:#fff;box-shadow:0 18px 42px rgba(16,183,127,.16)}
            .converloop-promotion:after{content:"";position:absolute;width:260px;height:260px;border-radius:50%;right:-70px;top:-120px;background:rgba(255,255,255,.12);pointer-events:none}
            .converloop-promotion > *{position:relative;z-index:1}
            .converloop-promo-top{display:flex;align-items:center;gap:22px;flex-wrap:wrap}.converloop-promotion.is-dismissible .converloop-promo-top{padding-right:30px}
            .converloop-promo-brand{display:flex;align-items:center;gap:14px;flex:0 1 auto;min-width:0;max-width:100%}
            .converloop-promo-copy{flex:1 1 240px;min-width:0}.converloop-promo-copy p{max-width:54ch;font-size:13px}
            .converloop-promo-brand .converloop-meta{padding:7px 10px;border-radius:9px}.converloop-promo-brand .converloop-meta img{width:82px}
            .converloop-dashboard-promotion{clear:both;box-sizing:border-box;margin:18px 20px 22px 0;max-width:1200px}
            .converloop-promotion h2{color:#fff;font-size:20px;line-height:1.3;margin:0 0 5px}.converloop-promotion p{color:#e6fff6;line-height:1.6;margin:0}
            .converloop-promo-logo{display:block;width:130px;min-width:0;max-width:100%;height:auto;object-fit:contain}
            .converloop-promotion .converloop-promo-dismiss{position:absolute;z-index:2;right:10px;top:10px;margin:0}
            .converloop-promo-dismiss button{display:grid;place-items:center;width:36px;height:36px;padding:0;border:0;border-radius:8px;background:rgba(255,255,255,.12);color:#fff;cursor:pointer}
            .converloop-promo-dismiss button:hover{background:rgba(255,255,255,.24)}.converloop-promo-dismiss button:disabled{opacity:.5;cursor:wait}
            .converloop-promo-features{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px;margin:18px 0 0;padding:16px 0 0;border-top:1px solid rgba(255,255,255,.25);list-style:none}
            .converloop-promo-features li{min-width:0;margin:0;padding-left:12px;border-left:2px solid rgba(255,255,255,.3)}
            .converloop-promo-features a,.converloop-promo-features strong{display:inline-flex;gap:7px;align-items:center;color:#fff;font-size:15px;font-weight:600;text-decoration:none}.converloop-promo-features a:hover{text-decoration:underline}
            .converloop-promo-features p{font-size:13px;margin-top:4px}
            .converloop-promo-cta{display:inline-flex;align-items:center;gap:8px;flex:0 0 auto;padding:10px 14px;border-radius:9px;background:#fff;color:#075c48;font-weight:600;text-decoration:none}.converloop-promo-cta:hover{background:#e6fff6;color:#075c48}
            .converloop-promotion a:focus-visible,.converloop-promo-dismiss button:focus-visible{outline:2px solid #fff;outline-offset:4px}
            .converloop-promotion .converloop-promo-error{margin-top:14px;color:#fff}
            @media(max-width:782px){.converloop-hero{flex-direction:column;gap:18px}.converloop-promotion{padding:20px}.converloop-promo-top{gap:16px}.converloop-promo-copy{flex-basis:100%}.converloop-promo-features{grid-template-columns:1fr;gap:14px}.converloop-meta img{width:108px}.converloop-dashboard-promotion{margin-right:10px}}
            @media(max-width:782px){.converloop-admin{margin-right:10px}.converloop-hero{padding:26px}.converloop-grid{grid-template-columns:1fr}.converloop-card{padding:20px}}
        ');
    }

    public static function sanitize_settings($input): array
    {
        $input = is_array($input) ? $input : [];
        $positions = ['bottom-right', 'bottom-left'];
        $position = sanitize_key($input['position'] ?? 'bottom-right');
        $chatbot_type = sanitize_key($input['chatbot_type'] ?? 'woocommerce');

        return [
            'enabled' => empty($input['enabled']) ? 0 : 1,
            'widget_id' => sanitize_text_field($input['widget_id'] ?? ''),
            'tenant_id' => absint($input['tenant_id'] ?? 0),
            'subscription_id' => absint($input['subscription_id'] ?? 0),
            'whatsapp_subscription_id' => absint($input['whatsapp_subscription_id'] ?? 0),
            'chatbot_type' => in_array($chatbot_type, ['multipurpose', 'woocommerce'], true) ? $chatbot_type : 'woocommerce',
            'position' => in_array($position, $positions, true) ? $position : 'bottom-right',
            'checkout_consent_enabled' => empty($input['checkout_consent_enabled']) ? 0 : 1,
            'utility_consent_text' => sanitize_text_field($input['utility_consent_text'] ?? ''),
            'marketing_consent_enabled' => empty($input['marketing_consent_enabled']) ? 0 : 1,
            'marketing_consent_text' => sanitize_text_field($input['marketing_consent_text'] ?? ''),
        ];
    }

    public static function settings_page(): void
    {
        if (!current_user_can('manage_options') && !current_user_can('manage_woocommerce')) return;
        $settings = wp_parse_args(get_option(self::OPTION, []), [
            'enabled' => 0,
            'widget_id' => '',
            'tenant_id' => '',
            'subscription_id' => '',
            'whatsapp_subscription_id' => '',
            'chatbot_type' => 'woocommerce',
            'position' => 'bottom-right',
            'checkout_consent_enabled' => 0,
            'utility_consent_text' => self::default_utility_text(),
            'marketing_consent_enabled' => 0,
            'marketing_consent_text' => self::default_marketing_text(),
        ]);
        $configured = !empty($settings['enabled']) && (!empty($settings['widget_id']) || (!empty($settings['tenant_id']) && !empty($settings['subscription_id'])));
        if (!in_array($settings['position'], ['bottom-right', 'bottom-left'], true)) {
            $settings['position'] = 'bottom-right';
        }
        ?>
        <div class="wrap converloop-admin">
            <h1 class="screen-reader-text"><?php esc_html_e('Converloop AI Chatbot', 'converloop-ai-chatbot'); ?></h1>
            <section class="converloop-hero">
                <div class="converloop-brand">
                    <img class="converloop-logo" src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/converloop-white.png'); ?>" alt="<?php esc_attr_e('Converloop AI', 'converloop-ai-chatbot'); ?>">
                    <h1><?php esc_html_e('AI Built for Every Business', 'converloop-ai-chatbot'); ?></h1>
                    <p><?php esc_html_e('AI chatbots for websites, ecommerce and WhatsApp—with campaigns, automation and a visual flow builder. Capture leads in one inbox and manage client workspaces with tools built for agencies.', 'converloop-ai-chatbot'); ?></p>
                </div>
                <span class="converloop-meta"><img src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/meta-tech-provider.png'); ?>" alt="<?php esc_attr_e('Meta Tech Provider', 'converloop-ai-chatbot'); ?>"></span>
            </section>
            <div class="converloop-grid">
                <section class="converloop-card">
                    <div class="converloop-status <?php echo $configured ? '' : 'off'; ?>"><span class="converloop-dot"></span><?php echo esc_html($configured ? __('Chatbot enabled', 'converloop-ai-chatbot') : __('Setup required', 'converloop-ai-chatbot')); ?></div>
                    <h2><?php esc_html_e('Storefront settings', 'converloop-ai-chatbot'); ?></h2>
                    <p class="converloop-muted"><?php esc_html_e('Enter the widget ID from your Converloop AI subscription embed code.', 'converloop-ai-chatbot'); ?></p>
                    <form method="post" action="options.php">
                        <?php settings_fields('converloop_ai_woocommerce'); ?>
                        <div class="converloop-toggle"><div><strong><?php esc_html_e('Enable chatbot', 'converloop-ai-chatbot'); ?></strong><span><?php esc_html_e('Display the widget on your public storefront.', 'converloop-ai-chatbot'); ?></span></div><label class="converloop-switch"><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="1" <?php checked($settings['enabled'], 1); ?> aria-label="<?php esc_attr_e('Enable chatbot', 'converloop-ai-chatbot'); ?>"><span class="converloop-switch-track" aria-hidden="true"></span></label></div>
                        <div class="converloop-field"><label for="converloop-chatbot-type"><?php esc_html_e('Chatbot type', 'converloop-ai-chatbot'); ?></label><select id="converloop-chatbot-type" name="<?php echo esc_attr(self::OPTION); ?>[chatbot_type]"><option value="multipurpose" <?php selected($settings['chatbot_type'], 'multipurpose'); ?>><?php esc_html_e('Multipurpose AI', 'converloop-ai-chatbot'); ?></option><option value="woocommerce" <?php selected($settings['chatbot_type'], 'woocommerce'); ?>><?php esc_html_e('WooCommerce AI', 'converloop-ai-chatbot'); ?></option></select></div>
                        <div class="converloop-field"><label for="converloop-widget"><?php esc_html_e('Widget ID', 'converloop-ai-chatbot'); ?></label><input id="converloop-widget" type="text" name="<?php echo esc_attr(self::OPTION); ?>[widget_id]" value="<?php echo esc_attr($settings['widget_id']); ?>" placeholder="wgt_xxxxxxxxxxxxxxxxxxxxxxxx"><span class="converloop-help"><?php esc_html_e('In Converloop, open the subscription and select Install on your website, then Copy Widget ID.', 'converloop-ai-chatbot'); ?></span></div>
                        <div class="converloop-field"><label for="converloop-position"><?php esc_html_e('Widget position', 'converloop-ai-chatbot'); ?></label><select id="converloop-position" name="<?php echo esc_attr(self::OPTION); ?>[position]"><?php foreach (['bottom-right', 'bottom-left'] as $position) : ?><option value="<?php echo esc_attr($position); ?>" <?php selected($settings['position'], $position); ?>><?php echo esc_html(ucwords(str_replace('-', ' ', $position))); ?></option><?php endforeach; ?></select></div>
                        <?php if (class_exists('WooCommerce')) : ?><hr style="margin:26px 0;border:0;border-top:1px solid #e2e8f0">
                        <h2><?php esc_html_e('WhatsApp store connection', 'converloop-ai-chatbot'); ?></h2>
                        <p class="converloop-muted"><?php esc_html_e('Connect this store to an active Converloop WhatsApp subscription for order automation. A website chatbot is optional. Save the subscription ID, then open setup to approve WooCommerce access.', 'converloop-ai-chatbot'); ?></p>
                        <div class="converloop-field"><label for="converloop-whatsapp-subscription"><?php esc_html_e('WhatsApp subscription ID', 'converloop-ai-chatbot'); ?></label><input id="converloop-whatsapp-subscription" type="number" min="1" name="<?php echo esc_attr(self::OPTION); ?>[whatsapp_subscription_id]" value="<?php echo esc_attr($settings['whatsapp_subscription_id']); ?>" placeholder="229"></div>
                        <?php if (!empty($settings['whatsapp_subscription_id'])) : ?>
                        <p><a class="button" href="<?php echo esc_url(add_query_arg(['section' => 'settings', 'woo_store_url' => home_url()], self::APP_URL . '/subscriptions/' . absint($settings['whatsapp_subscription_id']) . '/whatsapp-workspace')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open WhatsApp store setup', 'converloop-ai-chatbot'); ?></a></p>
                        <?php endif; ?>
                        <h2><?php esc_html_e('WhatsApp checkout consent', 'converloop-ai-chatbot'); ?></h2>
                        <p class="converloop-muted"><?php esc_html_e('Optional. Enable these store-branded choices only when WooCommerce order events should send WhatsApp automations. They do not affect the chatbot.', 'converloop-ai-chatbot'); ?></p>
                        <div class="converloop-toggle"><div><strong><?php esc_html_e('Order and service updates', 'converloop-ai-chatbot'); ?></strong><span><?php esc_html_e('Records Utility consent when the customer checks the box.', 'converloop-ai-chatbot'); ?></span></div><label class="converloop-switch"><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[checkout_consent_enabled]" value="1" <?php checked($settings['checkout_consent_enabled'], 1); ?>><span class="converloop-switch-track" aria-hidden="true"></span></label></div>
                        <div class="converloop-field"><label for="converloop-utility-text"><?php esc_html_e('Order updates checkbox text', 'converloop-ai-chatbot'); ?></label><input id="converloop-utility-text" type="text" name="<?php echo esc_attr(self::OPTION); ?>[utility_consent_text]" value="<?php echo esc_attr($settings['utility_consent_text']); ?>"></div>
                        <div class="converloop-toggle"><div><strong><?php esc_html_e('Offers and product updates', 'converloop-ai-chatbot'); ?></strong><span><?php esc_html_e('Records Marketing consent separately. The box is never preselected.', 'converloop-ai-chatbot'); ?></span></div><label class="converloop-switch"><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[marketing_consent_enabled]" value="1" <?php checked($settings['marketing_consent_enabled'], 1); ?>><span class="converloop-switch-track" aria-hidden="true"></span></label></div>
                        <div class="converloop-field"><label for="converloop-marketing-text"><?php esc_html_e('Marketing checkbox text', 'converloop-ai-chatbot'); ?></label><input id="converloop-marketing-text" type="text" name="<?php echo esc_attr(self::OPTION); ?>[marketing_consent_text]" value="<?php echo esc_attr($settings['marketing_consent_text']); ?>"></div>
                        <?php endif; ?>
                        <div class="converloop-actions"><?php submit_button(__('Save settings', 'converloop-ai-chatbot'), 'primary', 'submit', false); ?><span class="converloop-help"><?php esc_html_e('Changes appear on the storefront immediately.', 'converloop-ai-chatbot'); ?></span></div>
                    </form>
                </section>
                <aside class="converloop-card">
                    <h2><?php esc_html_e('Quick setup', 'converloop-ai-chatbot'); ?></h2>
                    <ol class="converloop-steps"><li><?php esc_html_e('Open your chatbot subscription in Converloop AI.', 'converloop-ai-chatbot'); ?></li><li><?php esc_html_e('Under Install on your website, select Copy Widget ID.', 'converloop-ai-chatbot'); ?></li><li><?php esc_html_e('Choose the matching chatbot type, paste the ID, enable the chatbot and save.', 'converloop-ai-chatbot'); ?></li></ol>
                    <div class="converloop-note"><strong><?php esc_html_e('Plugin optional', 'converloop-ai-chatbot'); ?></strong><br><?php esc_html_e('You can remove this plugin and install the same chatbot using the manual embed code.', 'converloop-ai-chatbot'); ?></div>
                    <div class="converloop-account">
                        <strong><?php esc_html_e('Converloop account', 'converloop-ai-chatbot'); ?></strong>
                        <p><?php esc_html_e('Open your dashboard to copy an existing Widget ID, or start a free trial if you do not have an account.', 'converloop-ai-chatbot'); ?></p>
                        <div class="converloop-account-actions">
                            <a class="button button-primary" href="<?php echo esc_url(self::APP_URL . '/register?utm_source=wordpress-plugin&utm_medium=plugin&utm_campaign=wordpress-onboarding'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Start free trial', 'converloop-ai-chatbot'); ?></a>
                            <a class="button" href="<?php echo esc_url(self::APP_URL . '/subscriptions'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open dashboard', 'converloop-ai-chatbot'); ?></a>
                        </div>
                    </div>
                </aside>
            </div>
            <?php self::render_promotion(); ?>
        </div>
        <?php
    }

    public static function dashboard_promotion(): void
    {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'dashboard' || (!current_user_can('manage_options') && !current_user_can('manage_woocommerce'))) return;
        $dismissed_at = (int) get_user_meta(get_current_user_id(), self::PROMOTION_DISMISSED, true);
        if ($dismissed_at > time() - 7 * DAY_IN_SECONDS) return;
        echo '<div class="converloop-dashboard-promotion">';
        self::render_promotion(true);
        echo '</div>';
    }

    private static function render_promotion(bool $dismissible = false): void
    {
        ?>
        <section class="converloop-promotion <?php echo $dismissible ? 'is-dismissible' : ''; ?>" aria-labelledby="converloop-promo-title">
            <?php if ($dismissible) : ?>
            <form class="converloop-promo-dismiss" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-converloop-dismiss data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>">
                <input type="hidden" name="action" value="converloop_dismiss_promotion">
                <?php wp_nonce_field('converloop_dismiss_promotion'); ?>
                <button type="submit" aria-label="<?php esc_attr_e('Dismiss Converloop promotion', 'converloop-ai-chatbot'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
            </form>
            <?php endif; ?>
            <div class="converloop-promo-top">
                <div class="converloop-promo-brand">
                    <img class="converloop-promo-logo" src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/converloop-white.png'); ?>" alt="<?php esc_attr_e('Converloop AI', 'converloop-ai-chatbot'); ?>">
                    <span class="converloop-meta"><img src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/meta-tech-provider.png'); ?>" alt="<?php esc_attr_e('Meta Tech Provider', 'converloop-ai-chatbot'); ?>"></span>
                </div>
                <div class="converloop-promo-copy">
                    <h2 id="converloop-promo-title"><?php esc_html_e('Explore more with Converloop', 'converloop-ai-chatbot'); ?></h2>
                    <p><?php esc_html_e('Bring your customer conversations, leads and client workspaces together.', 'converloop-ai-chatbot'); ?></p>
                </div>
                <a class="converloop-promo-cta" href="<?php echo esc_url(self::APP_URL . '/?utm_source=wordpress-plugin&utm_medium=plugin&utm_campaign=explore-converloop'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Explore Converloop', 'converloop-ai-chatbot'); ?><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
            </div>
            <ul class="converloop-promo-features">
                <li><a href="<?php echo esc_url(self::APP_URL . '/product/whatsapp-ai-chatbot'); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><?php esc_html_e('WhatsApp AI', 'converloop-ai-chatbot'); ?></a><p><?php esc_html_e('Run campaigns, automate replies, build flows and connect custom integrations.', 'converloop-ai-chatbot'); ?></p></li>
                <li><strong><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e('Lead Inbox', 'converloop-ai-chatbot'); ?></strong><p><?php esc_html_e('Keep captured leads organized so your team can follow up.', 'converloop-ai-chatbot'); ?></p></li>
                <li><a href="<?php echo esc_url(self::APP_URL . '/product/agency-lead-management'); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-groups" aria-hidden="true"></span><?php esc_html_e('Agency workspace', 'converloop-ai-chatbot'); ?></a><p><?php esc_html_e('Manage customer workspaces for your agency.', 'converloop-ai-chatbot'); ?></p></li>
            </ul>
            <p class="converloop-promo-error" role="alert" hidden><?php esc_html_e('Could not dismiss this card. Please try again.', 'converloop-ai-chatbot'); ?></p>
        </section>
        <?php
    }

    public static function dismiss_promotion(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || (!current_user_can('manage_options') && !current_user_can('manage_woocommerce'))) {
            wp_die(esc_html__('You cannot perform this action.', 'converloop-ai-chatbot'), '', ['response' => 403]);
        }

        if (wp_doing_ajax()) {
            check_ajax_referer('converloop_dismiss_promotion', '_wpnonce');
        } else {
            check_admin_referer('converloop_dismiss_promotion');
        }

        $dismissed_at = time();
        update_user_meta(get_current_user_id(), self::PROMOTION_DISMISSED, $dismissed_at);
        if ((int) get_user_meta(get_current_user_id(), self::PROMOTION_DISMISSED, true) !== $dismissed_at) {
            if (wp_doing_ajax()) wp_send_json_error(null, 500);
            wp_die(esc_html__('Could not dismiss this card. Please try again.', 'converloop-ai-chatbot'), '', ['response' => 500]);
        }

        if (wp_doing_ajax()) wp_send_json_success();
        wp_safe_redirect(admin_url('index.php'));
        exit;
    }

    public static function enqueue_chatbot(): void
    {
        if (is_admin()) return;
        $settings = get_option(self::OPTION, []);
        if (empty($settings['enabled']) || (empty($settings['widget_id']) && (empty($settings['tenant_id']) || empty($settings['subscription_id'])))) return;

        $is_multipurpose = ($settings['chatbot_type'] ?? 'woocommerce') === 'multipurpose';
        $handle = $is_multipurpose ? 'converloop-ai-chatbot' : 'converloop-woocommerce-chatbot';
        $embed_path = $is_multipurpose ? '/embed.js' : '/woocommerce-embed.js';
        wp_enqueue_script($handle, self::APP_URL . $embed_path, [], '1.0.12', true);
    }

    public static function add_script_attributes(string $tag, string $handle, string $src): string
    {
        if (!in_array($handle, ['converloop-ai-chatbot', 'converloop-woocommerce-chatbot'], true)) return $tag;
        $settings = get_option(self::OPTION, []);
        $position = in_array($settings['position'] ?? null, ['bottom-right', 'bottom-left'], true)
            ? $settings['position']
            : 'bottom-right';
        $attributes = [
            'src' => $src,
            'data-position' => $position,
            'async' => true,
        ];
        // WooCommerce exposes a filtered currency, but third-party converters may use their own state.
        // Plugins can supply the current currency via this filter; monetary values never cross here.
        $pricing = apply_filters('converloop_storefront_pricing_context', [
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '',
        ]);
        if (is_array($pricing)) {
            foreach (['country' => 2, 'currency' => 3] as $key => $length) {
                $value = strtoupper(trim((string) ($pricing[$key] ?? '')));
                if (preg_match('/^[A-Z]{'.$length.'}$/D', $value)) $attributes['data-'.$key] = $value;
            }
        }
        if (!empty($settings['widget_id'])) {
            $attributes['data-widget'] = $settings['widget_id'];
        } else {
            $attributes['data-tenant'] = absint($settings['tenant_id'] ?? 0);
            $attributes['data-subscription'] = absint($settings['subscription_id'] ?? 0);
        }

        return wp_get_script_tag($attributes);
    }

    public static function register_checkout_consent_fields(): void
    {
        if (!function_exists('woocommerce_register_additional_checkout_field')) return;
        $settings = get_option(self::OPTION, []);
        if (!empty($settings['checkout_consent_enabled'])) {
            woocommerce_register_additional_checkout_field([
                'id' => 'converloop/utility-consent', 'label' => self::utility_text($settings),
                'location' => 'order', 'type' => 'checkbox', 'required' => false,
            ]);
        }
        if (!empty($settings['marketing_consent_enabled'])) {
            woocommerce_register_additional_checkout_field([
                'id' => 'converloop/marketing-consent', 'label' => self::marketing_text($settings),
                'location' => 'order', 'type' => 'checkbox', 'required' => false,
            ]);
        }
    }

    public static function render_classic_checkout_consent(): void
    {
        if (function_exists('woocommerce_register_additional_checkout_field')) return;
        $settings = get_option(self::OPTION, []);
        if (!empty($settings['checkout_consent_enabled'])) woocommerce_form_field('converloop_whatsapp_utility_consent', ['type'=>'checkbox','required'=>false,'label'=>self::utility_text($settings)], 0);
        if (!empty($settings['marketing_consent_enabled'])) woocommerce_form_field('converloop_whatsapp_marketing_consent', ['type'=>'checkbox','required'=>false,'label'=>self::marketing_text($settings)], 0);
    }

    public static function save_classic_checkout_consent($order, array $data): void
    {
        if (function_exists('woocommerce_register_additional_checkout_field')) return;
        $checkout_nonce = isset($_POST['woocommerce-process-checkout-nonce'])
            ? sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce']))
            : '';
        if (!$checkout_nonce || !wp_verify_nonce($checkout_nonce, 'woocommerce-process_checkout')) return;

        $settings = get_option(self::OPTION, []);
        $utility_consent = isset($_POST['converloop_whatsapp_utility_consent'])
            ? sanitize_text_field(wp_unslash($_POST['converloop_whatsapp_utility_consent']))
            : '';
        $marketing_consent = isset($_POST['converloop_whatsapp_marketing_consent'])
            ? sanitize_text_field(wp_unslash($_POST['converloop_whatsapp_marketing_consent']))
            : '';
        if (!empty($settings['checkout_consent_enabled']) && $utility_consent !== '') {
            $order->update_meta_data('_converloop_whatsapp_utility_consent', '1');
            $order->update_meta_data('_converloop_whatsapp_utility_disclosure', self::utility_text($settings));
        }
        if (!empty($settings['marketing_consent_enabled']) && $marketing_consent !== '') {
            $order->update_meta_data('_converloop_whatsapp_marketing_consent', '1');
            $order->update_meta_data('_converloop_whatsapp_marketing_disclosure', self::marketing_text($settings));
        }
    }

    public static function mirror_block_checkout_consent(string $key, $value, string $group, $order): void
    {
        if ($group !== 'other' || !is_object($order) || !method_exists($order, 'update_meta_data')) return;
        $settings = get_option(self::OPTION, []);
        if ($key === 'converloop/utility-consent' && !empty($value)) {
            $order->update_meta_data('_converloop_whatsapp_utility_consent', '1', true);
            $order->update_meta_data('_converloop_whatsapp_utility_disclosure', self::utility_text($settings), true);
        }
        if ($key === 'converloop/marketing-consent' && !empty($value)) {
            $order->update_meta_data('_converloop_whatsapp_marketing_consent', '1', true);
            $order->update_meta_data('_converloop_whatsapp_marketing_disclosure', self::marketing_text($settings), true);
        }
    }

    private static function utility_text(array $settings): string { return trim((string)($settings['utility_consent_text'] ?? '')) ?: self::default_utility_text(); }
    private static function marketing_text(array $settings): string { return trim((string)($settings['marketing_consent_text'] ?? '')) ?: self::default_marketing_text(); }
    private static function default_utility_text(): string { return __('Send me order and service updates on WhatsApp. I can opt out at any time.', 'converloop-ai-chatbot'); }
    private static function default_marketing_text(): string { return __('Also send me occasional offers and product updates on WhatsApp. I can opt out at any time.', 'converloop-ai-chatbot'); }
}

Converloop_AI_WooCommerce_Chatbot::boot();
