<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations\Front;

use Kaupang\RetailLocations\Google;
use Kaupang\RetailLocations\Location;
use Kaupang\RetailLocations\Pin;

defined('ABSPATH') || exit;

/**
 * The list of shops, whole or in groups: plain HTML that needs neither a script nor Google.
 *
 * With a map on the page, map.js makes a shop and a group's title move it.
 */
final class StoreList
{
    private const array DEFAULTS = [
        'category'            => '',
        'posts_per_page'      => -1,
        'layout'              => 'fullwidth',
        'show_hours'          => 'yes',
        'show_contact'        => 'yes',
        'show_description'    => 'yes',
        'show_image'          => 'yes',
        'group_by_category'   => 'no',
        'group_by_area'       => 'no',
        'collapsible'         => 'no',
        'exclusive_accordion' => 'no',
    ];

    /** The block. Core puts its `style` on the page when this has registered it. */
    public static function block($attributes): string
    {
        Assets::registerStyle();

        return self::html((array) $attributes);
    }

    public static function shortcode($attributes): string
    {
        Assets::registerStyle();
        \wp_enqueue_style(Assets::STYLE);

        return self::html((array) $attributes);
    }

    private static function html(array $attributes): string
    {
        $a        = \shortcode_atts(self::DEFAULTS, $attributes);
        $yes      = array_map(static fn (mixed $value): bool => $value === 'yes', $a);
        $posts    = Location::published((string) $a['category'], (int) $a['posts_per_page'], $yes['show_image']);
        $taxonomy = match (true) {
            $yes['group_by_area']     => Location::AREA,
            $yes['group_by_category'] => Location::CATEGORY,
            default                   => '',
        };
        $class    = 'retail-locations-list layout-' . $a['layout'];
        if ($taxonomy === '') {
            return sprintf('<div class="%s">%s</div>', \esc_attr($class), self::items($posts, $yes));
        }

        $folds  = $yes['collapsible'];
        $name   = $folds && $yes['exclusive_accordion'] ? \wp_unique_id('retail-locations-') : '';
        $groups = '';
        foreach (self::grouped($posts, $taxonomy) as $slug => ['term' => $term, 'posts' => $members]) {
            $groups .= self::group((string) $slug, $term, self::items($members, $yes), $taxonomy === Location::AREA ? self::focus($term, $members) : '', $folds, $name);
        }

        return sprintf(
            '<div class="%s grouped-by-%s"%s>%s</div>',
            \esc_attr($class),
            $taxonomy === Location::AREA ? 'area' : 'category',
            $folds ? ' data-collapsible="yes"' : '',
            $groups
        );
    }

    /**
     * By each location's first term, in the order the terms come up; those without one last in their own group.
     *
     * @param list<\WP_Post> $posts
     * @return array<string, array{term: ?\WP_Term, posts: list<\WP_Post>}>
     */
    private static function grouped(array $posts, string $taxonomy): array
    {
        $groups = [];
        foreach ($posts as $post) {
            $term = Location::terms($post->ID, $taxonomy)[0] ?? null;
            $slug = $term->slug ?? 'uncategorized';
            $groups[$slug] ??= ['term' => $term, 'posts' => []];
            $groups[$slug]['posts'][] = $post;
        }

        return $groups;
    }

    /** A group that folds is a <details>: it opens without a script, and one name lets one be open at a time. */
    private static function group(string $slug, ?\WP_Term $term, string $items, string $focus, bool $folds, string $name): string
    {
        [$group, $title] = $folds ? ['details', 'summary'] : ['div', 'h2'];

        return sprintf(
            '<%1$s class="retail-locations-group" data-group="%2$s"%3$s><%4$s class="retail-locations-group-title"%5$s>%6$s</%4$s><div class="retail-locations-group-content">%7$s</div></%1$s>',
            $group,
            \esc_attr($slug),
            $name === '' ? '' : ' name="' . \esc_attr($name) . '"',
            $title,
            $focus,
            \esc_html($term->name ?? \__('Other', 'kaupang-retail-locations')),
            $items
        );
    }

    /** Where an area's title moves the map: the point set on the area, else around its own shops. */
    private static function focus(?\WP_Term $term, array $posts): string
    {
        $pin  = $term ? Pin::parse(\get_term_meta($term->term_id, 'area_lat', true), \get_term_meta($term->term_id, 'area_lng', true)) : null;
        $pins = array_values(array_filter(array_map(static fn (\WP_Post $post): ?Pin => Location::of($post->ID)?->pin, $posts)));
        $data = match (true) {
            $pin !== null => ['lat' => $pin->lat, 'lng' => $pin->lng, 'zoom' => (int) \get_term_meta($term->term_id, 'area_zoom', true) ?: 12],
            $pins !== []  => ['fit' => implode(',', [min(array_column($pins, 'lat')), min(array_column($pins, 'lng')), max(array_column($pins, 'lat')), max(array_column($pins, 'lng'))])],
            default       => [],
        };
        $html = '';
        foreach ($data as $key => $value) {
            $html .= sprintf(' data-%s="%s"', $key, \esc_attr((string) $value));
        }

        return $html;
    }

    private static function items(array $posts, array $yes): string
    {
        return implode('', array_map(static fn (\WP_Post $post): string => self::item($post, $yes), $posts));
    }

    private static function item(\WP_Post $post, array $yes): string
    {
        $location = Location::of($post->ID);
        $picture  = $yes['show_image'] ? \get_the_post_thumbnail($post, 'medium') : '';
        $more     = self::more($location);
        // Phone and mail are links like the website; what else there is to say stands under them.
        $linked = $yes['show_contact'] ? array_filter($location->contacts, self::isLink(...)) : [];
        $other  = $yes['show_contact'] ? array_filter($location->contacts, static fn (array $contact): bool => !self::isLink($contact)) : [];
        $tags   = implode('', array_map(static fn (\WP_Term $term): string => '<span class="retail-location-tag">' . \esc_html($term->name) . '</span>', Location::terms($post->ID, Location::CATEGORY)));

        return '<article class="retail-location-item">'
            . ($picture === '' ? '' : '<figure class="retail-location-image">' . ($more === '' ? $picture : '<a href="' . \esc_url($more) . '">' . $picture . '</a>') . '</figure>')
            . '<div class="retail-location-content"><div class="retail-location-header"><h3 class="retail-location-title">' . self::name($post, $location, $more) . '</h3>'
            . self::in('span', 'retail-location-tags', $tags) . '</div>'
            . ($location->address === '' ? '' : '<div class="retail-location-address">' . Icons::use('map') . '<span>' . \esc_html($location->address) . '</span></div>')
            . self::in('div', 'retail-location-links', self::links($location, $linked))
            . ($yes['show_description'] ? self::in('div', 'retail-location-description', (string) \apply_filters('the_excerpt', \get_the_excerpt($post))) : '')
            . self::in('div', 'retail-location-contacts', implode('', array_map(self::contact(...), $other)))
            . ($yes['show_hours'] ? self::hours($location->hours) : '')
            . '</div></article>';
    }

    /** The shop's own page when that says more, else the shop on Google's map: a link that leads somewhere, with a script or not. */
    private static function more(Location $location): string
    {
        return match (true) {
            \apply_filters('kaupang/retail-locations/show_view_details', true) && Location::hasDetails($location->id) => (string) \get_permalink($location->id),
            $location->place() !== '' => Google::searchUrl($location->place()),
            default                   => '',
        };
    }

    private static function name(\WP_Post $post, Location $location, string $more): string
    {
        $name = \get_the_title($post);

        return $more === '' ? $name : sprintf('<a href="%s" class="js-focus-location" data-id="%d">%s</a>', \esc_url($more), $location->id, $name);
    }

    private static function in(string $tag, string $class, string $html): string
    {
        return trim($html) === '' ? '' : "<{$tag} class=\"{$class}\">{$html}</{$tag}>";
    }

    /** @param array{label: string, value: string, link: string} $contact */
    private static function isLink(array $contact): bool
    {
        return $contact['value'] !== '' && preg_match('/^(tel|mailto):/i', $contact['link']) === 1;
    }

    private static function links(Location $location, array $contacts): string
    {
        $links = [];
        if ($location->address !== '') {
            $links[] = self::link('google-maps', Google::searchUrl($location->place()), '', \__('Open in Google Maps', 'kaupang-retail-locations'), 'noopener noreferrer');
            $links[] = self::link('apple-maps', Google::appleUrl($location->place()), '', \__('Open in Apple Maps', 'kaupang-retail-locations'), 'noopener noreferrer');
        }
        if ($location->website !== '') {
            $links[] = self::link('website', $location->website, \__('Website', 'kaupang-retail-locations'), '', 'nofollow noopener noreferrer');
        }
        if ($location->instagram !== '') {
            $links[] = self::link('instagram', 'https://instagram.com/' . rawurlencode($location->instagram), $location->instagram, '', 'noopener noreferrer');
        }
        foreach ($contacts as $contact) {
            $links[] = self::link(stripos($contact['link'], 'tel:') === 0 ? 'phone' : 'email', $contact['link'], $contact['value'], trim($contact['label'] . ' ' . $contact['value']));
        }

        return implode('', $links);
    }

    /** @param string $rel given for a link to another site, which opens in its own tab */
    private static function link(string $kind, string $url, string $text, string $label = '', string $rel = ''): string
    {
        return sprintf(
            '<a href="%s" class="retail-location-link retail-location-link--%s"%s%s>%s%s</a>',
            \esc_url($url),
            $kind,
            $rel === '' ? '' : ' target="_blank" rel="' . $rel . '"',
            $label === '' ? '' : ' aria-label="' . \esc_attr($label) . '"',
            Icons::use($kind),
            $text === '' ? '' : '<span>' . \esc_html($text) . '</span>'
        );
    }

    private static function contact(array $contact): string
    {
        $value = \esc_html($contact['value']);

        return '<div class="retail-location-contact"><span class="contact-label">' . \esc_html($contact['label']) . ':</span> '
            . ($contact['link'] === '' ? "<span class=\"contact-value\">{$value}</span>" : '<a href="' . \esc_url($contact['link']) . "\">{$value}</a>") . '</div>';
    }

    private static function hours(array $hours): string
    {
        $rows = implode('', array_map(static fn (array $hour): string => sprintf(
            '<div class="retail-location-hour"><span class="hour-day">%s</span> <span class="hour-time">%s</span></div>',
            \esc_html($hour['day']),
            \esc_html(implode(' – ', array_filter([$hour['open'], $hour['close']], static fn (string $time): bool => $time !== '')))
        ), $hours));

        return $rows === '' ? '' : '<div class="retail-location-hours">' . Icons::use('clock') . '<div class="retail-location-hours-list">' . $rows . '</div></div>';
    }
}
