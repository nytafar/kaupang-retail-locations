<?php
/**
 * Uninstall: the settings go, the locations stay.
 *
 * @package Kaupang\RetailLocations
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('retail_locations_api_key');
delete_option('retail_locations_slug');
delete_option('retail_locations_map_id');
delete_option('kaupang_retail_locations_flush_rewrite');
delete_option('kaupang_retail_locations_version');
