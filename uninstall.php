<?php
/**
 * Uninstall: drop the plugin's own settings and flag. Keeps `retail_locations_api_key`
 * (kaupang-wholesale reads it as its geocoding fallback) and all location content.
 *
 * @package Kaupang\RetailLocations
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('retail_locations_slug');
delete_option('retail_locations_map_id');
delete_option('kaupang_retail_locations_flush_rewrite');
delete_option('kaupang_retail_locations_version');
