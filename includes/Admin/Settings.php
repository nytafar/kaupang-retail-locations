<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations\Admin;

use Kaupang\RetailLocations\Location;

defined('ABSPATH') || exit;

/** Utsalgssteder → Settings: Google's key and Map ID, and the addresses' first part. */
final class Settings
{
    private const string GROUP = 'retail_locations';

    /** admin_init */
    public static function register(): void
    {
        \register_setting(self::GROUP, 'retail_locations_api_key', ['sanitize_callback' => 'sanitize_text_field']);
        \register_setting(self::GROUP, 'retail_locations_slug', ['sanitize_callback' => 'sanitize_title']);
        \register_setting(self::GROUP, 'retail_locations_map_id', ['sanitize_callback' => 'sanitize_text_field']);
    }

    /** admin_menu */
    public static function menu(): void
    {
        $title = \__('Settings', 'kaupang-retail-locations');
        \add_submenu_page('edit.php?post_type=' . Location::TYPE, $title, $title, 'manage_options', 'retail-locations-settings', [self::class, 'page']);
    }

    public static function page(): void
    {
        $fields = [
            'retail_locations_api_key' => [\__('Google Maps API Key', 'kaupang-retail-locations'), '', \__('Enter your Google Maps API key.', 'kaupang-retail-locations')],
            'retail_locations_slug'    => [\__('URL Slug', 'kaupang-retail-locations'), 'location', \__('The URL slug for locations (default: location).', 'kaupang-retail-locations')],
            'retail_locations_map_id'  => [\__('Google Maps Map ID', 'kaupang-retail-locations'), '', \__('Google Cloud Map ID for Advanced Markers and custom map styling. Leave blank to use Google\'s rate-limited DEMO_MAP_ID.', 'kaupang-retail-locations')],
        ];
        echo '<div class="wrap"><h1>' . \esc_html__('Retail Locations Settings', 'kaupang-retail-locations') . '</h1><form method="post" action="options.php">';
        \settings_fields(self::GROUP);
        echo '<table class="form-table" role="presentation">';
        foreach ($fields as $name => [$label, $default, $help]) {
            printf(
                '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" id="%1$s" name="%1$s" value="%3$s" class="regular-text"><p class="description">%4$s</p></td></tr>',
                \esc_attr($name),
                \esc_html($label),
                \esc_attr((string) \get_option($name, $default)),
                \esc_html($help)
            );
        }
        echo '</table>';
        \submit_button();
        echo '</form></div>';
    }

    /** wp_default_autoload_value: the slug is read on every request, the rest only where a map is made. */
    public static function autoload($autoload, $option)
    {
        return match ($option) {
            'retail_locations_slug' => true,
            'retail_locations_api_key', 'retail_locations_map_id' => false,
            default => $autoload,
        };
    }

    /** {add,update}_option_retail_locations_slug: the addresses change on the next request (Plugin::init). */
    public static function flushLater(): void
    {
        \update_option('kaupang_retail_locations_flush_rewrite', true, false);
    }
}
