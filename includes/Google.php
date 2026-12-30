<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations;

defined('ABSPATH') || exit;

/** Google Maps: the key, and finding an address. */
final class Google
{
    /** The option, or what a theme gives in its place. */
    public static function key(): string
    {
        return (string) \apply_filters('kaupang/retail-locations/maps_api_key', \get_option('retail_locations_api_key', ''));
    }

    /** The pins are Advanced Markers, which need a Map ID; Google's own demo id works, with a rate limit. */
    public static function mapId(): string
    {
        return (string) \get_option('retail_locations_map_id') ?: 'DEMO_MAP_ID';
    }

    /** null when Google doesn't know it, isn't there or there is no key. */
    public static function find(string $address): ?Pin
    {
        $key = trim($address) === '' ? '' : self::key();
        if ($key === '') {
            return null;
        }
        $answer = \wp_remote_get(
            'https://maps.googleapis.com/maps/api/geocode/json?' . http_build_query(['address' => trim($address), 'key' => $key]),
            ['timeout' => 8]
        );
        $body   = json_decode((string) \wp_remote_retrieve_body($answer), true);
        $place  = is_array($body) && ($body['status'] ?? '') === 'OK' ? ($body['results'][0]['geometry']['location'] ?? null) : null;

        return is_array($place) ? Pin::parse($place['lat'] ?? '', $place['lng'] ?? '') : null;
    }

    /** A search on Google's or Apple's own map, which needs no key and no script. */
    public static function searchUrl(string $place): string
    {
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($place);
    }

    public static function appleUrl(string $place): string
    {
        return 'https://maps.apple.com/?q=' . rawurlencode($place);
    }
}
