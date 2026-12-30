<?php
declare(strict_types=1);

namespace Kaupang\RetailLocations;

defined('ABSPATH') || exit;

/** A place on the map, and the rule for what happens to it when a location is saved. */
final readonly class Pin
{
    private function __construct(public float $lat, public float $lng)
    {
    }

    /** What was typed or stored; null for anything that isn't a place on earth. */
    public static function parse(mixed $lat, mixed $lng): ?self
    {
        [$lat, $lng] = array_map(static fn (mixed $v): string => str_replace(',', '.', trim(is_scalar($v) ? (string) $v : '')), [$lat, $lng]);
        if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180 || ((float) $lat === 0.0 && (float) $lng === 0.0)) {
            return null;
        }

        return new self((float) $lat, (float) $lng);
    }

    /**
     * Where the pin is after a save; null: look the address up.
     *
     * A pin somebody has set stays, also when the address is written another way. It goes only when the location moves and
     * whoever saves says nothing about the pin, or takes it away.
     *
     * @param self|false|null $given the pin that came with the save; null: none did, and it stands empty; false: it wasn't asked about
     */
    public static function after(?self $was, self|false|null $given, bool $moved): ?self
    {
        return $given === false ? ($moved ? null : $was) : $given;
    }

    /** Two ways to write one address: line breaks, commas, spacing and case don't move a shop. */
    public static function samePlace(string $one, string $other): bool
    {
        $plain = static fn (string $address): string => mb_strtolower(trim((string) preg_replace('/[\s,]+/u', ' ', $address)));

        return $plain($one) === $plain($other);
    }

    /** As stored: six decimals, a decimetre. */
    public static function store(float $degrees): string
    {
        return number_format($degrees, 6, '.', '');
    }
}
