<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations;

defined('ABSPATH') || exit;

/**
 * A shop that sells the goods: what is stored about it, and the one place that writes it.
 *
 * This is the plugin's front: kaupang-wholesale reads and saves its resellers' listings through it. The name, the text and
 * the picture are the post's own.
 */
final readonly class Location
{
    public const string TYPE     = 'retail_location';
    public const string CATEGORY = 'location_category';
    public const string AREA     = 'location_area';

    /**
     * @param list<array{label: string, value: string, link: string}> $contacts
     * @param list<array{day: string, open: string, close: string}>   $hours
     */
    private function __construct(
        public int $id,
        public string $address,
        public ?Pin $pin,
        public string $website,
        public string $instagram,
        public array $contacts,
        public array $hours,
    ) {
    }

    public static function of(int $id): ?self
    {
        if (\get_post_type($id) !== self::TYPE) {
            return null;
        }
        $read = static fn (string $field): mixed => \get_post_meta($id, "_location_{$field}", true);

        return new self(
            $id,
            (string) $read('address'),
            Pin::parse($read('lat'), $read('lng')),
            (string) $read('website'),
            (string) $read('instagram'),
            self::contacts($read('contacts')),
            self::hours($read('hours')),
        );
    }

    /**
     * Published locations, newest first.
     *
     * @return list<\WP_Post>
     */
    public static function published(string $category = '', int $limit = -1, bool $pictures = false): array
    {
        $query = new \WP_Query([
            'post_type'      => self::TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'no_found_rows'  => true,
        ] + ($category === '' ? [] : ['tax_query' => [['taxonomy' => self::CATEGORY, 'field' => 'slug', 'terms' => $category]]]));
        if ($pictures) {
            \update_post_thumbnail_cache($query); // one query for all, not one for each
        }

        return $query->posts;
    }

    /**
     * Save what is given, as it was written and not slashed; a field that isn't given stays as it is.
     *
     * `lat` and `lng` go together: given and empty, the address is looked up. Without them a pin stays until the location
     * moves, and is then looked up.
     *
     * @param array<string, mixed> $fields address, lat, lng, website, instagram, contacts, hours
     * @return string|null the address it had, when it has moved from one; null otherwise
     */
    public static function save(int $id, array $fields): ?string
    {
        $was = self::of($id);
        if ($was === null) {
            return null;
        }
        $address = isset($fields['address']) ? \sanitize_textarea_field((string) $fields['address']) : $was->address;
        $moved   = !Pin::samePlace($was->address, $address);
        $given   = isset($fields['lat'], $fields['lng']) ? Pin::parse($fields['lat'], $fields['lng']) : false;
        $pin     = Pin::after($was->pin, $given, $moved) ?? Google::find($address);

        $write = [
            'address' => $address,
            'lat'     => $pin ? Pin::store($pin->lat) : null,
            'lng'     => $pin ? Pin::store($pin->lng) : null,
        ];
        foreach (['website' => \esc_url_raw(...), 'instagram' => self::instagram(...), 'contacts' => self::contacts(...), 'hours' => self::hours(...)] as $field => $clean) {
            if (isset($fields[$field])) {
                $write[$field] = $clean($fields[$field]);
            }
        }
        foreach ($write as $field => $value) {
            $value === null ? \delete_post_meta($id, "_location_{$field}") : \update_post_meta($id, "_location_{$field}", \wp_slash($value));
        }

        return $moved && $was->address !== '' ? $was->address : null;
    }

    /** What to look for on a map: the address, or the pin when there is none. */
    public function place(): string
    {
        return $this->address !== '' || !$this->pin ? $this->address : "{$this->pin->lat},{$this->pin->lng}";
    }

    /** Whether its own page says more than the list does. */
    public static function hasDetails(int $id): bool
    {
        $has = trim(\wp_strip_all_tags((string) \get_post_field('post_content', $id))) !== '';

        return (bool) \apply_filters('kaupang/retail-locations/has_details', $has, $id);
    }

    /** @return list<\WP_Term> */
    public static function terms(int $id, string $taxonomy): array
    {
        $terms = \get_the_terms($id, $taxonomy);

        return is_array($terms) ? array_values($terms) : [];
    }

    private static function instagram(mixed $name): string
    {
        return ltrim(\sanitize_text_field((string) $name), '@');
    }

    /** A row needs a label or a value. */
    private static function contacts(mixed $rows): array
    {
        $rows = self::rows($rows, ['label', 'value', 'link']);

        return array_values(array_map(
            static fn (array $row): array => ['link' => \esc_url_raw($row['link'])] + $row,
            array_filter($rows, static fn (array $row): bool => $row['label'] . $row['value'] !== '')
        ));
    }

    /** A row needs a day. */
    private static function hours(mixed $rows): array
    {
        return array_values(array_filter(self::rows($rows, ['day', 'open', 'close']), static fn (array $row): bool => $row['day'] !== ''));
    }

    private static function rows(mixed $rows, array $keys): array
    {
        return array_map(
            static fn (array $row): array => array_combine($keys, array_map(static fn (string $key): string => \sanitize_text_field((string) ($row[$key] ?? '')), $keys)),
            array_filter(is_array($rows) ? $rows : [], is_array(...))
        );
    }
}
