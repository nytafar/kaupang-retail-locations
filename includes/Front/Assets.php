<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations\Front;

use Kaupang\RetailLocations\Google;

defined('ABSPATH') || exit;

/** The stylesheet, the map's module and the icons: registered when a map or a list is made, so on no other page. */
final class Assets
{
    /** blocks/*.json's `style`; a theme's own sheet hangs on it. */
    public const string STYLE = 'retail-locations';

    public const string MAP = '@kaupang/retail-locations/map';

    public static function registerStyle(): void
    {
        if (!\wp_style_is(self::STYLE, 'registered')) {
            \wp_register_style(self::STYLE, KAUPANG_RETAIL_LOCATIONS_URI . 'assets/css/frontend.css', [], self::version('assets/css/frontend.css'));
            \add_action('wp_footer', [Icons::class, 'sprite']);
        }
    }

    public static function enqueueMap(): void
    {
        \wp_enqueue_script_module(self::MAP, KAUPANG_RETAIL_LOCATIONS_URI . 'assets/js/map.js', [], self::version('assets/js/map.js'));
        \add_filter('script_module_data_' . self::MAP, [self::class, 'mapData']);
    }

    /** @param array<string, mixed> $data */
    public static function mapData($data): array
    {
        return [
            'google' => 'https://maps.googleapis.com/maps/api/js?' . http_build_query(['key' => Google::key(), 'v' => 'weekly', 'loading' => 'async', 'callback' => 'kaupangMapsReady']),
            'mapId'  => Google::mapId(),
            'text'   => [
                'directions' => \__('Get Directions', 'kaupang-retail-locations'),
                'details'    => \__('View Details', 'kaupang-retail-locations'),
                'map'        => \__('Map:', 'kaupang-retail-locations'),
                'google'     => \__('Open in Google Maps', 'kaupang-retail-locations'),
                'apple'      => \__('Open in Apple Maps', 'kaupang-retail-locations'),
                'focus'      => \__('Click to focus map', 'kaupang-retail-locations'),
            ],
        ] + (array) $data;
    }

    public static function version(string $file): string
    {
        return (string) filemtime(KAUPANG_RETAIL_LOCATIONS_DIR . $file);
    }
}
