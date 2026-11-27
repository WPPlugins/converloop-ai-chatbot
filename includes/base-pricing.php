<?php
/** Base catalog prices for authenticated WooCommerce read integrations. */
defined('ABSPATH') || exit;

add_action('rest_api_init', static function () {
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
});
