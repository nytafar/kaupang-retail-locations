<?php
/**
 * Runnable check for Kaupang Retail Locations (conventions.md §5, §10). WRITES: one draft location and one area, deleted
 * again; Google is not asked. Exits non-zero on failure.
 *
 *   gp wp <site> eval-file /var/www/<site>/htdocs/wp-content/plugins/kaupang-retail-locations/tools/check.php
 *
 * With kaupang-assets active it also runs `wp kaupang-assets audit --plugins=kaupang-retail-locations --budget`
 * (guest loopback probes). No declare(strict_types=1): `wp eval-file` evals the source. $GLOBALS, not `global`:
 * eval-file runs this inside a method.
 */

use Kaupang\RetailLocations\Admin\Areas;
use Kaupang\RetailLocations\Admin\Editor;
use Kaupang\RetailLocations\Admin\Settings;
use Kaupang\RetailLocations\Front\Map;
use Kaupang\RetailLocations\Front\StoreList;
use Kaupang\RetailLocations\Location;
use Kaupang\RetailLocations\Plugin;

PHP_SAPI === 'cli' || exit;
defined('ABSPATH') || exit;

$GLOBALS['krl_fails'] = 0;

function krl_check($name, $ok, $detail = '')
{
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . (! $ok && '' !== $detail ? " -- {$detail}" : '') . "\n";
    $GLOBALS['krl_fails'] += $ok ? 0 : 1;
}

/** Fresh script/style queues, so each scenario sees only what it registers. */
function krl_fresh_queues()
{
    $GLOBALS['wp_scripts'] = new WP_Scripts();
    $GLOBALS['wp_styles']  = new WP_Styles();
}

/** This plugin's handles in the script and style queues. */
function krl_queued()
{
    return array_values(array_filter(
        array_merge(wp_scripts()->queue, wp_styles()->queue),
        function ($h) {
            return 0 === strpos($h, 'kaupang-retail-locations') || 0 === strpos($h, 'retail-locations');
        }
    ));
}

/** Calls only this plugin's callbacks on $hook (firing the whole action fatals under CLI on other plugins' handlers). */
function krl_call_own($hook, array $args)
{
    foreach ($GLOBALS['wp_filter'][$hook]->callbacks ?? array() as $cbs) {
        foreach ($cbs as $cb) {
            if (is_array($cb['function']) && is_string($cb['function'][0]) && str_starts_with($cb['function'][0], 'Kaupang\\RetailLocations\\')) {
                call_user_func_array($cb['function'], $args);
            }
        }
    }
}

echo "Kaupang Retail Locations check\n";

$dir = dirname(__DIR__) . '/';
preg_match('/^[ \t\/*#@]*Version:[ \t]*(\S+)/mi', (string) file_get_contents($dir . 'kaupang-retail-locations.php'), $hv);
krl_check('header Version = VERSION constant', ($hv[1] ?? null) === KAUPANG_RETAIL_LOCATIONS_VERSION);
krl_check('uninstall.php guarded', false !== strpos((string) @file_get_contents($dir . 'uninstall.php'), "defined('WP_UNINSTALL_PLUGIN') || exit"));

// --- Boot (5A): only the main file and Plugin, until a hook that needs more fires.
krl_check('boot loaded Plugin alone', 1 === count(array_filter(get_declared_classes(), static function ($c) {
    return str_starts_with($c, 'Kaupang\\RetailLocations\\');
})));
krl_check('nothing hooked on wp_enqueue_scripts (assets come from renders only)', ! array_filter(
    array_merge(...array_values($GLOBALS['wp_filter']['wp_enqueue_scripts']->callbacks ?? array(array()))),
    function ($cb) {
        return is_array($cb['function']) && Plugin::class === $cb['function'][0];
    }
));
// CPT, taxonomies and REST (kaupang-wholesale, the block editor and REST clients use them in every context).
$type = get_post_type_object(Plugin::POST_TYPE);
krl_check('retail_location registered with REST', $type && $type->show_in_rest);
$routes = rest_get_server()->get_routes();
foreach (array('/wp/v2/retail_location', '/wp/v2/location_category', '/wp/v2/location_area') as $route) {
    krl_check("REST route {$route}", isset($routes[$route]));
}

// Labels: translated in CLI/admin/logged-in contexts; a guest page view gets them on `wp` for location queries.
krl_check('CLI context registers translated labels', $type && Plugin::postTypeLabels()['name'] === $type->labels->name);
$type->labels = array();
$type->labels = get_post_type_labels($type);
$tax          = get_taxonomy('location_area');
$tax->labels  = array();
$tax->labels  = get_taxonomy_labels($tax);
$saved_query  = $GLOBALS['wp_query'];
$GLOBALS['wp_query'] = new WP_Query(array('post_type' => Plugin::POST_TYPE, 'posts_per_page' => 1));
Plugin::relabel();
krl_check('relabel() translates labels on a location archive',
    Plugin::postTypeLabels()['name'] === get_post_type_object(Plugin::POST_TYPE)->labels->name
    && Plugin::taxonomyLabels('location_area')['singular_name'] === get_taxonomy('location_area')->labels->singular_name);
$GLOBALS['wp_query'] = $saved_query;

// --- Blocks: block.json apiVersion 3; core enqueues the style only where a block renders.
foreach (array('retail-locations/map', 'retail-locations/stores') as $name) {
    $bt = WP_Block_Type_Registry::get_instance()->get_registered($name);
    krl_check("{$name}: apiVersion 3, dynamic, handles from block.json", $bt && 3 === (int) $bt->api_version && $bt->is_dynamic()
        && array('retail-locations') === $bt->style_handles
        && array() === $bt->view_script_handles
        && array('kaupang-retail-locations-blocks') === $bt->editor_script_handles
        && array('kaupang-retail-locations-blocks') === $bt->editor_style_handles);
}

$wpdb = $GLOBALS['wpdb'];
$with = (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type <> 'revision'
    AND post_content LIKE '%wp:retail-locations/%' LIMIT 1");
$has_key = '' !== (string) apply_filters('kaupang/retail-locations/maps_api_key', '');

if ($with) {
    $content = get_post_field('post_content', $with);
    // Saved markup: self-closing comments (dynamic, no saved HTML), so the apiVersion bump can't invalidate them.
    $bad = array();
    foreach (parse_blocks($content) as $b) {
        if (0 !== strpos((string) $b['blockName'], 'retail-locations/')) {
            continue;
        }
        $attrs = WP_Block_Type_Registry::get_instance()->get_registered($b['blockName'])->attributes;
        if ('' !== trim($b['innerHTML']) || array_diff_key($b['attrs'], $attrs)) {
            $bad[] = $b['blockName'];
        }
    }
    krl_check("page {$with}: saved blocks are self-closing with known attributes", ! $bad, implode(', ', $bad));

    krl_fresh_queues();
    $html = do_blocks($content);
    krl_check("page {$with}: blocks render the map and the list",
        false !== strpos($html, 'retail-locations-map') && false !== strpos($html, 'retail-location-item'));
    if ($has_key) {
        krl_check("page {$with}: rendering enqueues the style, and the map's module", wp_style_is('retail-locations', 'enqueued') && in_array('@kaupang/retail-locations/map', wp_script_modules()->get_queue(), true));
        $data = apply_filters('script_module_data_@kaupang/retail-locations/map', array());
        krl_check('the module gets Google\'s address, async and with the callback map.js defines', str_contains($data['google'], 'loading=async') && str_contains($data['google'], 'callback=kaupangMapsReady')
            && str_contains((string) file_get_contents($dir . 'assets/js/map.js'), 'window.kaupangMapsReady'));
    }
}

// --- The list: everything in it is there without a script, and without Google.
krl_fresh_queues();
foreach (wp_script_modules()->get_queue() as $id) {
    wp_dequeue_script_module($id);
}
$sc = do_shortcode('[retail_locations group_by_area="yes" collapsible="yes" exclusive_accordion="yes"]');
preg_match_all('/<details class="retail-locations-group" data-group="[^"]*" name="([^"]+)"><summary class="retail-locations-group-title"[^>]*>/', $sc, $m);
krl_check('groups that fold are <details> with one name', count($m[1]) > 0 && 1 === count(array_unique($m[1])) && count($m[1]) === substr_count($sc, '<details'));
krl_check('a list alone loads its style and no map', wp_style_is('retail-locations', 'enqueued') && ! array_filter(wp_script_modules()->get_queue(), static function ($id) {
    return str_starts_with($id, '@kaupang/retail-locations');
}));
krl_check('every published location is in it once', substr_count($sc, '<article class="retail-location-item">') === count(Location::published()));
krl_check('two lists don\'t share their name', ! str_contains(do_shortcode('[retail_locations group_by_area="yes" collapsible="yes" exclusive_accordion="yes"]'), 'name="' . ($m[1][0] ?? '-') . '"'));
$open = do_shortcode('[retail_locations group_by_category="yes"]');
krl_check('groups that don\'t fold have a heading', str_contains($open, '<h2 class="retail-locations-group-title">') && ! str_contains($open, '<details'));
krl_check('no key: the list is there, the map is not', (static function () {
    $none = static fn() => '';
    add_filter('kaupang/retail-locations/maps_api_key', $none, 99);
    $html = array(do_shortcode('[retail_locations_map]'), do_shortcode('[retail_locations]'));
    remove_filter('kaupang/retail-locations/maps_api_key', $none, 99);
    return '' === $html[0] && str_contains($html[1], 'retail-location-item');
})());

// --- Admin (Pattern E): register the admin hooks by hand (CLI is not admin), call only ours.
Plugin::admin();
$unresolved = array();
foreach ($GLOBALS['wp_filter'] as $hook => $wp_hook) {
    foreach ($wp_hook->callbacks as $cbs) {
        foreach ($cbs as $cb) {
            $fn = $cb['function'];
            if (is_array($fn) && is_string($fn[0]) && str_starts_with($fn[0], 'Kaupang\\RetailLocations\\') && ! is_callable($fn)) {
                $unresolved[] = "{$hook}:{$fn[1]}";
            }
        }
    }
}
krl_check('every callback of ours is one', ! $unresolved, implode(', ', $unresolved));
krl_check('area meta saves through admin-ajax too (add-tag)', false !== has_action('created_location_area', array(Areas::class, 'save')));

$saved_pt = $GLOBALS['post_type'] ?? null;
foreach (array(array('index.php', null), array('post.php', 'page'), array('edit.php', Location::TYPE)) as $case) {
    krl_fresh_queues();
    $GLOBALS['post_type'] = $case[1];
    krl_call_own('admin_enqueue_scripts', array($case[0]));
    krl_check("admin assets stay off {$case[0]}" . ($case[1] ? " ({$case[1]})" : ''), ! krl_queued(), implode(', ', krl_queued()));
}
krl_fresh_queues();
$GLOBALS['post_type'] = Plugin::POST_TYPE;
krl_call_own('admin_enqueue_scripts', array('post.php'));
krl_check('admin assets load on the location editor', wp_script_is('kaupang-retail-locations-admin', 'enqueued'));
$GLOBALS['post_type'] = $saved_pt;

foreach (array('dashboard' => false, Plugin::POST_TYPE => false, 'page' => true, 'post' => true) as $screen => $expect) {
    krl_fresh_queues();
    krl_call_own('current_screen', array(WP_Screen::get($screen)));
    krl_check("block editor handles " . ($expect ? 'exist' : 'absent') . " on screen {$screen}",
        $expect === (wp_script_is('kaupang-retail-locations-blocks', 'registered') && wp_style_is('kaupang-retail-locations-blocks', 'registered')));
}
krl_fresh_queues();

// --- Autoload (Track 4): the key is read only where a map renders.
krl_check('new settings rows: key + Map ID off autoload, slug on',
    false === Settings::autoload(null, 'retail_locations_api_key') && false === Settings::autoload(null, 'retail_locations_map_id')
    && true === Settings::autoload(null, 'retail_locations_slug') && null === Settings::autoload(null, 'blogname'));
$autoload = $wpdb->get_var("SELECT autoload FROM {$wpdb->options} WHERE option_name = 'retail_locations_api_key'");
krl_check('retail_locations_api_key is off autoload', ! in_array($autoload, wp_autoload_values_to_autoload(), true), "autoload={$autoload}");

// --- Pins: every published location that has one reaches the map, as plain text.
$markers = Map::markers();
$pinned  = array_filter(Location::published(), static fn($p) => null !== Location::of($p->ID)->pin);
krl_check(count($markers) . ' markers, one for each published location with a pin', array_column($markers, 'id') === array_column($pinned, 'ID'));
krl_check('marker text is plain (no HTML entities)', ! array_filter($markers, function ($m) {
    return preg_match('/&(#\d+|[a-z]+);/i', $m['title'] . $m['address'] . implode('', $m['categories']));
}));
Settings::register();
krl_check('slug setting sanitized to a slug', 'ut-salg' === sanitize_option('retail_locations_slug', 'Ut salg!'));

// --- A location's own screen: what is typed is what is read back, and shown, whatever is in it.
$asked  = 0;
$google = static function ($pre, $args, $url) use (&$asked) {
    if (! str_contains($url, 'maps.googleapis.com')) {
        return $pre;
    }
    $asked++;
    return array('headers' => array(), 'cookies' => array(), 'response' => array('code' => 200, 'message' => ''), 'body' => '{"status":"OK","results":[{"geometry":{"location":{"lat":60.39,"lng":5.32}}}]}');
};
add_filter('pre_http_request', $google, 10, 3);
$key = static fn() => 'check';
add_filter('kaupang/retail-locations/maps_api_key', $key, 99);
wp_set_current_user((int) (get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'))[0] ?? 0));
$shop = (int) wp_insert_post(array('post_type' => Location::TYPE, 'post_status' => 'draft', 'post_title' => 'KRL check'));
$term = wp_insert_term('KRL check ' . wp_rand(), Location::AREA);
try {
    $post_as_sent = $_POST;
    $type = static function (array $fields) use ($shop) {
        $_POST = wp_slash($fields) + array('kaupang_retail_location_nonce' => wp_create_nonce('kaupang_retail_location_meta'));
        Editor::save($shop);
        $_POST = array();
        return Location::of($shop);
    };
    $full = array(
        'location_address'   => "O'Neills \\ gate 1\n5014 Bergen",
        'location_lat'       => '',
        'location_lng'       => '',
        'location_website'   => 'https://example.com/?a=1&b=2',
        'location_instagram' => ' @kaffe.bar',
        'location_contacts'  => array(array('label' => 'Telefon', 'value' => '55 00 00 00', 'link' => 'tel:+4755000000'), array('label' => '', 'value' => '', 'link' => ''), array('label' => 'Spør', 'value' => 'Kari "K"', 'link' => '')),
        'location_hours'     => array(array('day' => 'Man–fre', 'open' => '10', 'close' => '18'), array('day' => '', 'open' => '9', 'close' => '')),
    );
    $l = $type($full);
    krl_check('everything typed is read back as it was written', $l->address === $full['location_address'] && $l->website === $full['location_website'] && 'kaffe.bar' === $l->instagram
        && 2 === count($l->contacts) && 'Kari "K"' === $l->contacts[1]['value'] && 1 === count($l->hours), wp_json_encode($l));
    krl_check('without a pin the address is looked up, once', 60.39 === $l->pin?->lat && 1 === $asked);
    $l = $type(array('location_lat' => '61,5', 'location_lng' => '6.25') + $full);
    krl_check('a pin set by hand is kept', 61.5 === $l->pin?->lat && 1 === $asked);
    $l = $type(array('location_address' => 'Et annet sted 4', 'location_lat' => '61.500000', 'location_lng' => '6.250000') + $full);
    krl_check('also when the address is corrected beside it', 61.5 === $l->pin?->lat && 1 === $asked);
    krl_check('the last contact taken away is gone', array() === $type(array_diff_key($full, array('location_contacts' => 1)))->contacts);
    krl_check('a save without the form changes nothing', (static function () use ($shop) {
        $was = Location::of($shop);
        wp_update_post(array('ID' => $shop, 'post_title' => 'KRL check 2'));
        return Location::of($shop) == $was;
    })());
    krl_check('what one doesn\'t give stays; moving says from where', null === Location::save($shop, array('website' => 'https://example.no/')) && Location::of($shop)->hours !== array()
        && $full['location_address'] === Location::save($shop, array('address' => 'Nygata 2')));
    krl_check('it is only for locations', null === Location::of((int) get_option('page_on_front')) && null === Location::save((int) get_option('page_on_front'), array('address' => 'x')) && '' === get_post_meta((int) get_option('page_on_front'), '_location_address', true));

    Location::save($shop, array('address' => '<b>x</b>"><script>1</script>', 'instagram' => '"><i>', 'contacts' => array(array('label' => '<u>', 'value' => '"><s>', 'link' => 'javascript:alert(1)'))));
    wp_update_post(array('ID' => $shop, 'post_status' => 'publish'));
    $html = StoreList::shortcode(array());
    krl_check('nothing typed becomes HTML in the list', ! preg_match('/<script|<u>|<s>|<i>|javascript:/', $html));
    ob_start();
    Editor::render(get_post($shop));
    $form = (string) ob_get_clean();
    krl_check('the form has its fields, and an empty row to add for each kind', str_contains($form, 'name="location_address"') && str_contains($form, '<template id="location-contacts-row">') && str_contains($form, 'name="location_hours[n][day]"') && ! str_contains($form, '<s>'));

    $_POST = array('area_lat' => '59,9', 'area_lng' => '10.7', 'area_zoom' => '99');
    Areas::save($term['term_id']);
    $_POST = array();
    Areas::save($term['term_id']); // quick edit sends none of them
    krl_check('an area\'s point is saved, and quick edit leaves it', array('59.900000', '10.700000', '20') === array_map(static fn($k) => get_term_meta($term['term_id'], $k, true), array('area_lat', 'area_lng', 'area_zoom')));
    wp_set_object_terms($shop, array((int) $term['term_id']), Location::AREA);
    krl_check('its title in the list has the point', str_contains(StoreList::shortcode(array('group_by_area' => 'yes')), ' data-lat="59.9" data-lng="10.7" data-zoom="20"'));
} finally {
    $_POST = $post_as_sent;
    wp_delete_post($shop, true);
    wp_delete_term($term['term_id'], Location::AREA);
    remove_filter('pre_http_request', $google, 10);
    remove_filter('kaupang/retail-locations/maps_api_key', $key, 99);
    wp_set_current_user(0);
}

// --- Storefront budget (guest probes).
if (class_exists('WP_CLI') && is_array(WP_CLI::get_runner()->find_command_to_run(array('kaupang-assets', 'audit')))) {
    $audit = WP_CLI::runcommand('kaupang-assets audit --plugins=kaupang-retail-locations --budget', array('return' => 'all', 'exit_error' => false));
    echo $audit->stdout . "\n";
    krl_check('kaupang-assets audit --plugins=kaupang-retail-locations --budget exits 0', 0 === $audit->return_code && '' !== $audit->stdout, trim($audit->stderr));
} else {
    echo "  skip storefront budget: `wp kaupang-assets audit` is not available here\n";
}

echo $GLOBALS['krl_fails'] ? "{$GLOBALS['krl_fails']} failure(s)\n" : "all good\n";
$GLOBALS['krl_fails'] && exit(1);
