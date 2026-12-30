<?php
/** What stands here is run by tools/pure.php, without WordPress. */
declare(strict_types=1);

use Kaupang\RetailLocations\Pin;

PHP_SAPI === 'cli' || exit;

$at = static fn (?Pin $pin): ?string => $pin ? Pin::store($pin->lat) . ' ' . Pin::store($pin->lng) : null;

echo "what is a place\n";
foreach ([
    'two numbers'            => ['59.9139', '10.7522', '59.913900 10.752200'],
    'with Norwegian commas'  => [' 59,9139 ', '10,7522', '59.913900 10.752200'],
    'south and west'         => ['-33.4', '-70.6', '-33.400000 -70.600000'],
    'on the equator'         => ['0', '10.5', '0.000000 10.500000'],
    'one of the two'         => ['59.9139', '', null],
    'nothing'                => ['', '', null],
    'zero and zero'          => ['0', '0', null],
    'swapped past the pole'  => ['110.7', '59.9', null],
    'words'                  => ['north', 'east', null],
    'a list'                 => [['1'], '2', null],
    'meta that isn\'t there' => [false, null, null],
] as $name => [$lat, $lng, $want]) {
    $is($name, $at(Pin::parse($lat, $lng)), $want);
}

echo "where the pin is after a save (null: look the address up)\n";
$old = Pin::parse('59', '10');
$new = Pin::parse('60', '5');
$is('not asked about, not moved: it stays', Pin::after($old, false, false), $old);
$is('not asked about, moved: it goes', Pin::after($old, false, true), null);
$is('not asked about, and there was none', Pin::after(null, false, false), null);
$is('set by hand: it is that, moved or not', [Pin::after($old, $new, false), Pin::after($old, $new, true)], [$new, $new]);
$is('left alone in the editor while the address changes: a checked pin stays', Pin::after($old, $old, true), $old);
$is('emptied by hand', Pin::after($old, null, false), null);

echo "the same address\n";
$is('line breaks, commas, spacing and case', Pin::samePlace("Storgata 1\r\n0155 Oslo", 'STORGATA 1, 0155  Oslo '), true);
$is('æ, ø and å in capitals', Pin::samePlace('Ågata 3, Tromsø', 'ÅGATA 3, TROMSØ'), true);
$is('another number', Pin::samePlace('Storgata 1, Oslo', 'Storgata 11, Oslo'), false);
