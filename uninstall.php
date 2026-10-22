<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('converloop_ai_woocommerce_settings');
delete_metadata('user', 0, 'converloop_ai_promotion_dismissed', '', true);
