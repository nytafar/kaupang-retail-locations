<?php
/**
 * Plugin Name: Kaupang Retail Locations
 * Plugin URI:  https://github.com/nytafar/kaupang-retail-locations
 * Description: Display retail locations on a Google Map with filtering by category and area.
 * Version: 3.3.0
 * Author: Lasse Jellum
 * Author URI: https://jellum.net
 * Text Domain: kaupang-retail-locations
 * Domain Path: /languages
 * Requires at least: 6.7
 * Requires PHP: 8.5
 * License: GPL-2.0-or-later
 *
 * @package Kaupang\RetailLocations
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('KAUPANG_RETAIL_LOCATIONS_VERSION', '3.3.0');
define('KAUPANG_RETAIL_LOCATIONS_FILE', __FILE__);
define('KAUPANG_RETAIL_LOCATIONS_DIR', trailingslashit(plugin_dir_path(__FILE__)));
define('KAUPANG_RETAIL_LOCATIONS_URI', trailingslashit(plugin_dir_url(__FILE__)));

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Kaupang\\RetailLocations\\')) {
        $file = KAUPANG_RETAIL_LOCATIONS_DIR . 'includes/' . str_replace('\\', '/', substr($class, strlen('Kaupang\\RetailLocations\\'))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

add_action('plugins_loaded', [\Kaupang\RetailLocations\Plugin::class, 'boot']);

register_activation_hook(__FILE__, static function (): void {
    update_option('kaupang_retail_locations_flush_rewrite', true, false);
});

register_deactivation_hook(__FILE__, 'flush_rewrite_rules');
