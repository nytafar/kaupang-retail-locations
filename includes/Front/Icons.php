<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations\Front;

defined('ABSPATH') || exit;

/** The small icons in the list and the map's info window: drawn once in the footer, used by name. */
final class Icons
{
    private const array DRAWN = [
        'map' => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle>',
        'website' => '<circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>',
        'instagram' => '<rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>',
        'email' => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline>',
        'clock' => '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
        'apple' => '<path d="M17.8 19.3c-1 1.4-2 2.9-3.6 2.9-1.5 0-2-.9-3.7-.9-1.8 0-2.3.9-3.7.9-1.5 0-2.7-1.5-3.7-2.9-2-2.9-3.6-8.3-.9-11.9 1.3-1.8 3.7-2.9 5.8-2.9 1.5 0 2.9 1 3.8 1 .9 0 2.5-1.2 4.3-1.2 1.4 0 2.7.6 3.6 1.5-3.3 2-2.5 7 1 8.2-.7 1.9-1.7 3.8-3 5.3" /><path d="M12.9 4.3c.7-1 1.3-2.2 1.1-3.4-1.1.1-2.5.8-3.3 1.7-.6.9-1.2 2.2-1 3.3 1.3.1 2.6-.7 3.2-1.6" />',
    ];

    /** Two links have the icon of another. */
    private const array SAME = ['google-maps' => 'map', 'apple-maps' => 'apple'];

    public static function use(string $name): string
    {
        $drawn = self::SAME[$name] ?? $name;

        return "<svg class=\"retail-locations-icon retail-locations-icon--{$drawn}\" width=\"1em\" height=\"1em\" aria-hidden=\"true\"><use href=\"#retail-icon-{$drawn}\"></use></svg>";
    }

    /** wp_footer */
    public static function sprite(): void
    {
        $symbols = '';
        foreach (self::DRAWN as $name => $shape) {
            $paint    = $name === 'apple' ? 'fill="currentColor" stroke="none"' : 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';
            $symbols .= "<symbol id=\"retail-icon-{$name}\" viewBox=\"0 0 24 24\" {$paint}>{$shape}</symbol>";
        }
        echo '<svg style="display:none" aria-hidden="true" width="0" height="0"><defs>' . $symbols . '</defs></svg>';
    }
}
