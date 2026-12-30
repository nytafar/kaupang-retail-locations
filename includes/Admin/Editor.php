<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations\Admin;

use Kaupang\RetailLocations\Front\Assets;
use Kaupang\RetailLocations\Google;
use Kaupang\RetailLocations\Location;
use Kaupang\RetailLocations\Pin;

defined('ABSPATH') || exit;

/** "Location Details" on a location's own screen. */
final class Editor
{
    private const string NONCE = 'kaupang_retail_location_nonce';
    private const string SAVE  = 'kaupang_retail_location_meta';

    /** admin_enqueue_scripts */
    public static function assets($hook): void
    {
        if (!in_array($hook, ['post.php', 'post-new.php'], true) || ($GLOBALS['post_type'] ?? '') !== Location::TYPE) {
            return;
        }
        $key = Google::key();
        if ($key !== '') {
            \wp_enqueue_script('kaupang-retail-locations-admin-google-maps', 'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode($key), [], null, true);
        }
        \wp_enqueue_script('kaupang-retail-locations-admin', KAUPANG_RETAIL_LOCATIONS_URI . 'assets/js/admin.js', [], Assets::version('assets/js/admin.js'), true);
        \wp_enqueue_style('kaupang-retail-locations-admin', KAUPANG_RETAIL_LOCATIONS_URI . 'assets/css/admin.css', [], Assets::version('assets/css/admin.css'));
    }

    /** add_meta_boxes_retail_location */
    public static function box(): void
    {
        \add_meta_box('retail_location_details', \__('Location Details', 'kaupang-retail-locations'), [self::class, 'render'], Location::TYPE, 'normal', 'high');
    }

    public static function render(\WP_Post $post): void
    {
        $location = Location::of($post->ID);
        \wp_nonce_field(self::SAVE, self::NONCE);
        ?>
        <div class="retail-location-meta">
            <p>
                <label for="location_address"><strong><?php \esc_html_e('Address', 'kaupang-retail-locations'); ?></strong></label>
                <textarea id="location_address" name="location_address" rows="3"><?php echo \esc_textarea($location->address); ?></textarea>
            </p>
            <?php
            self::input('lat', \__('Latitude', 'kaupang-retail-locations'), $location->pin ? Pin::store($location->pin->lat) : '');
            self::input('lng', \__('Longitude', 'kaupang-retail-locations'), $location->pin ? Pin::store($location->pin->lng) : '');
            ?>
            <div id="location-map-preview" style="height:300px;margin:10px 0;"></div>

            <h4><?php \esc_html_e('Links', 'kaupang-retail-locations'); ?></h4>
            <?php
            self::input('website', \__('Website URL', 'kaupang-retail-locations'), $location->website, 'url', 'https://');
            self::input('instagram', \__('Instagram Handle', 'kaupang-retail-locations'), $location->instagram, 'text', '@username');
            ?>
            <p class="description"><?php \esc_html_e('Enter with or without @', 'kaupang-retail-locations'); ?></p>

            <h4><?php \esc_html_e('Contact Info', 'kaupang-retail-locations'); ?></h4>
            <?php
            self::rows('contacts', \__('+ Add Contact', 'kaupang-retail-locations'), $location->contacts, [
                'label' => \__('Label', 'kaupang-retail-locations'),
                'value' => \__('Value', 'kaupang-retail-locations'),
                'link'  => \__('Link (optional)', 'kaupang-retail-locations'),
            ]);
            ?>
            <h4><?php \esc_html_e('Business Hours', 'kaupang-retail-locations'); ?></h4>
            <?php
            self::rows('hours', \__('+ Add Hours', 'kaupang-retail-locations'), $location->hours, [
                'day'   => \__('Day', 'kaupang-retail-locations'),
                'open'  => \__('Open', 'kaupang-retail-locations'),
                'close' => \__('Close', 'kaupang-retail-locations'),
            ]);
            ?>
        </div>
        <?php
    }

    private static function input(string $name, string $label, string $value, string $type = 'text', string $hint = ''): void
    {
        printf(
            '<p><label for="location_%1$s"><strong>%2$s</strong></label><input type="%3$s" id="location_%1$s" name="location_%1$s" value="%4$s" class="regular-text" placeholder="%5$s"></p>',
            \esc_attr($name),
            \esc_html($label),
            \esc_attr($type),
            \esc_attr($value),
            \esc_attr($hint)
        );
    }

    /** The rows there are, and an empty one in a <template> for the button to add. */
    private static function rows(string $name, string $add, array $rows, array $columns): void
    {
        $row = static function (int|string $n, array $values) use ($name, $columns): string {
            $inputs = '';
            foreach ($columns as $column => $label) {
                $inputs .= sprintf(
                    '<input type="text" name="location_%s[%s][%s]" value="%s" placeholder="%5$s" aria-label="%5$s">',
                    $name,
                    $n,
                    $column,
                    \esc_attr($values[$column] ?? ''),
                    \esc_attr($label)
                );
            }

            return "<div class=\"{$name}-row\">{$inputs}<button type=\"button\" class=\"button remove-row\" aria-label=\"" . \esc_attr__('Remove', 'kaupang-retail-locations') . '">&times;</button></div>';
        };
        printf(
            '<div id="location-%1$s">%2$s</div><template id="location-%1$s-row">%3$s</template><button type="button" class="button" data-add-row="location-%1$s">%4$s</button>',
            \esc_attr($name),
            implode('', array_map($row, array_keys($rows), $rows)),
            $row('n', []),
            \esc_html($add)
        );
    }

    /** save_post_retail_location */
    public static function save($postId): void
    {
        $postId = (int) $postId;
        if (!\wp_verify_nonce((string) ($_POST[self::NONCE] ?? ''), self::SAVE) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !\current_user_can('edit_post', $postId)) {
            return;
        }
        $given = [];
        foreach (['address', 'lat', 'lng', 'website', 'instagram', 'contacts', 'hours'] as $field) {
            // Without a row left, the form sends nothing for contacts or hours.
            $given[$field] = \wp_unslash($_POST["location_{$field}"] ?? (in_array($field, ['contacts', 'hours'], true) ? [] : null));
        }
        Location::save($postId, $given);
    }
}
