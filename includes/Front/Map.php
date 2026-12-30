<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations\Front;

use Kaupang\RetailLocations\Google;
use Kaupang\RetailLocations\Location;

defined('ABSPATH') || exit;

/** The map: its pins stand in the page, and map.js, which asks Google for the map itself, loads with it. */
final class Map
{
    private const array DEFAULTS = [
        'category'         => '',
        'width'            => '100%',
        'height'           => '500px',
        'map_controls'     => 'yes',
        'scrollwheel'      => 'no',
        'mobile_draggable' => 'no',
        'sticky'           => 'no',
    ];

    /** The block. Core puts its `style` on the page when this has registered it. */
    public static function block($attributes): string
    {
        return self::html((array) $attributes);
    }

    public static function shortcode($attributes): string
    {
        $html = self::html((array) $attributes);
        if ($html !== '') {
            \wp_enqueue_style(Assets::STYLE);
        }

        return $html;
    }

    private static function html(array $attributes): string
    {
        Assets::registerStyle();
        if (Google::key() === '') {
            return ''; // no map without a key; the list needs none
        }
        Assets::enqueueMap();
        $a        = \shortcode_atts(self::DEFAULTS, $attributes);
        $settings = [
            'mapControls'     => $a['map_controls'] === 'yes',
            'scrollwheel'     => $a['scrollwheel'] === 'yes',
            'mobileDraggable' => $a['mobile_draggable'] === 'yes',
            'markers'         => self::markers((string) $a['category']),
        ];

        return sprintf(
            '<div class="retail-locations-map%s" data-settings="%s"><div class="retail-locations-map-canvas" style="width:%s;height:%s;"></div></div>',
            $a['sticky'] === 'yes' ? ' retail-locations-map--sticky' : '',
            \esc_attr((string) \wp_json_encode($settings)),
            \esc_attr((string) $a['width']),
            \esc_attr((string) $a['height'])
        );
    }

    /**
     * Every published location with a pin, as plain text: map.js puts it in as text, never as HTML.
     *
     * @return list<array<string, mixed>>
     */
    public static function markers(string $category = ''): array
    {
        $text    = static fn (string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $details = (bool) \apply_filters('kaupang/retail-locations/show_view_details', true);
        $markers = [];
        foreach (Location::published($category) as $post) {
            $location = Location::of($post->ID);
            if (!$location->pin) {
                continue;
            }
            $categories = Location::terms($post->ID, Location::CATEGORY);
            $markers[]  = [
                'id'         => $post->ID,
                'title'      => $text(\get_the_title($post)),
                'lat'        => $location->pin->lat,
                'lng'        => $location->pin->lng,
                'address'    => $text($location->address),
                'place'      => $text($location->place()),
                'link'       => $details && Location::hasDetails($post->ID) ? \get_permalink($post) : '',
                'categories' => array_map(static fn (\WP_Term $term): string => $text($term->name), $categories),
                'slugs'      => array_column($categories, 'slug'),
                'hours'      => $location->hours,
            ];
        }

        return $markers;
    }
}
