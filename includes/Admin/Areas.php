<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations\Admin;

use Kaupang\RetailLocations\Pin;

defined('ABSPATH') || exit;

/** Where an area lies on the map: the point its title in the list moves the map to. */
final class Areas
{
    /** location_area_add_form_fields */
    public static function added(): void
    {
        foreach (self::fields(0) as $id => [$label, $input]) {
            printf('<div class="form-field"><label for="%s">%s</label>%s</div>', \esc_attr($id), \esc_html($label), $input);
        }
    }

    /** location_area_edit_form_fields */
    public static function edited(\WP_Term $term): void
    {
        foreach (self::fields($term->term_id) as $id => [$label, $input]) {
            printf('<tr class="form-field"><th><label for="%s">%s</label></th><td>%s</td></tr>', \esc_attr($id), \esc_html($label), $input);
        }
    }

    /** @return array<string, array{string, string}> id => [label, input] */
    private static function fields(int $termId): array
    {
        $text = static fn (string $id): string => sprintf('<input type="text" name="%1$s" id="%1$s" value="%2$s">', $id, \esc_attr((string) ($termId ? \get_term_meta($termId, $id, true) : '')));
        $zoom = (int) ($termId ? \get_term_meta($termId, 'area_zoom', true) : 0) ?: 12;

        return [
            'area_lat'  => [\__('Latitude', 'kaupang-retail-locations'), $text('area_lat')],
            'area_lng'  => [\__('Longitude', 'kaupang-retail-locations'), $text('area_lng')],
            'area_zoom' => [\__('Map Zoom', 'kaupang-retail-locations'), '<input type="number" name="area_zoom" id="area_zoom" value="' . $zoom . '" min="1" max="20">'],
        ];
    }

    /** created_location_area, edited_location_area: WordPress has checked the nonce and who may. */
    public static function save($termId): void
    {
        if (!isset($_POST['area_lat'], $_POST['area_lng'])) {
            return; // quick edit, or made from a location's own screen
        }
        $pin   = Pin::parse(\wp_unslash($_POST['area_lat']), \wp_unslash($_POST['area_lng']));
        $store = [
            'area_lat'  => $pin ? Pin::store($pin->lat) : '',
            'area_lng'  => $pin ? Pin::store($pin->lng) : '',
            'area_zoom' => min(20, max(1, (int) ($_POST['area_zoom'] ?? 12))),
        ];
        foreach ($store as $key => $value) {
            \update_term_meta((int) $termId, $key, $value);
        }
    }
}
