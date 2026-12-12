<?php
/**
 * Plugin Name: AffiliateHub - ACCESSTRADE Connector
 * Description: Đồng bộ campaign đã duyệt và sản phẩm ACCESSTRADE qua API/Datafeed CSV; tạo bài review Pending Review.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: AffiliateHub
 * Text Domain: aah-accesstrade
 */
if (!defined('ABSPATH')) { exit; }

define('AAH_AT_VERSION', '1.0.0');
define('AAH_AT_FILE', __FILE__);
define('AAH_AT_DIR', plugin_dir_path(__FILE__));
define('AAH_AT_URL', plugin_dir_url(__FILE__));

require_once AAH_AT_DIR . 'includes/class-aah-at-module.php';

register_activation_hook(__FILE__, array('AAH_AT_Module', 'activate'));
register_deactivation_hook(__FILE__, array('AAH_AT_Module', 'deactivate'));

add_action('plugins_loaded', function () {
    AAH_AT_Module::instance();
});
