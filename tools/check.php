<?php
/**
 * Runnable check for Kaupang Retail Locations (conventions.md §5, §10). Writes nothing to the database: renders
 * and registrations happen in memory. Exits non-zero on failure.
 *
 *   gp wp <site> eval-file /var/www/<site>/htdocs/wp-content/plugins/kaupang-retail-locations/tools/check.php
 *
 * With kaupang-assets active it also runs `wp kaupang-assets audit --plugins=kaupang-retail-locations --budget`
 * (guest loopback probes). No declare(strict_types=1): `wp eval-file` evals the source. $GLOBALS, not `global`:
 * eval-file runs this inside a method.
 */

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
            if (is_array($cb['function']) && Plugin::class === $cb['function'][0]) {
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

// --- Boot (5A): the main class stays unloaded until a hook that needs it fires.
krl_check('boot left the main class unloaded', ! class_exists('Kaupang_Retail_Locations', false));
krl_check('nothing hooked on wp_enqueue_scripts (assets come from renders only)', ! array_filter(
    array_merge(...array_values($GLOBALS['wp_filter']['wp_enqueue_scripts']->callbacks ?? array(array()))),
    function ($cb) {
        return is_array($cb['function']) && Plugin::class === $cb['function'][0];
    }
));
krl_check('AJAX pins fallback registered for guests and users',
    false !== has_action('wp_ajax_nopriv_retail_locations_get_stores', array(Plugin::class, 'ajax_get_stores'))
    && false !== has_action('wp_ajax_retail_locations_get_stores', array(Plugin::class, 'ajax_get_stores')));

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

// --- Blocks: block.json apiVersion 3; core enqueues style + viewScript only where a block renders.
foreach (array('retail-locations/map', 'retail-locations/stores') as $name) {
    $bt = WP_Block_Type_Registry::get_instance()->get_registered($name);
    krl_check("{$name}: apiVersion 3, dynamic, handles from block.json", $bt && 3 === (int) $bt->api_version && $bt->is_dynamic()
        && array('retail-locations') === $bt->style_handles
        && array('kaupang-retail-locations-google-maps') === $bt->view_script_handles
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
        krl_check("page {$with}: rendering enqueues Maps, frontend.js (dep) and the style",
            wp_script_is('kaupang-retail-locations-google-maps', 'enqueued') && wp_style_is('retail-locations', 'enqueued'));
        $maps = wp_scripts()->registered['kaupang-retail-locations-google-maps'] ?? null;
        $src  = $maps ? $maps->src : '';
        krl_check('Maps loads async with the boot callback',
            false !== strpos($src, 'loading=async') && false !== strpos($src, 'callback=RetailLocationsBoot')
            && 'async' === wp_scripts()->get_data('kaupang-retail-locations-google-maps', 'strategy'));
        krl_check('Maps loads no unused places library', false === strpos($src, 'places'));
        krl_check('Maps prints after frontend.js (boot callback defined first)', $maps && in_array('retail-locations', $maps->deps, true));
    }
}

krl_fresh_queues();
$sc = do_shortcode('[retail_locations layout="grid2"]');
krl_check('shortcode renders the list', false !== strpos($sc, 'retail-locations-list'));
if ($has_key) {
    krl_check('shortcode enqueues at render time', wp_style_is('retail-locations', 'enqueued') && wp_script_is('kaupang-retail-locations-google-maps', 'enqueued'));
} else {
    echo "  skip no Maps API key: nothing is registered, asset assertions skipped\n";
}

// --- Admin (Pattern E): register the admin hooks by hand (CLI is not admin), call only ours.
Plugin::admin();
$unresolved = array();
foreach ($GLOBALS['wp_filter'] as $hook => $wp_hook) {
    foreach ($wp_hook->callbacks as $cbs) {
        foreach ($cbs as $cb) {
            $fn = $cb['function'];
            if (is_array($fn) && Plugin::class === $fn[0] && ! method_exists(Plugin::class, $fn[1]) && ! method_exists('Kaupang_Retail_Locations', $fn[1])) {
                $unresolved[] = "{$hook}:{$fn[1]}";
            }
        }
    }
}
krl_check('every Plugin callback resolves to a method', ! $unresolved, implode(', ', $unresolved));
krl_check('area meta saves through admin-ajax too (add-tag)', false !== has_action('created_location_area', array(Plugin::class, 'save_area_meta')));

$saved_pt = $GLOBALS['post_type'] ?? null;
foreach (array(array('index.php', null), array('post.php', 'page'), array('edit.php', Plugin::POST_TYPE)) as $case) {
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
    false === Plugin::defaultAutoload(null, 'retail_locations_api_key') && false === Plugin::defaultAutoload(null, 'retail_locations_map_id')
    && true === Plugin::defaultAutoload(null, 'retail_locations_slug') && null === Plugin::defaultAutoload(null, 'blogname'));
$autoload = $wpdb->get_var("SELECT autoload FROM {$wpdb->options} WHERE option_name = 'retail_locations_api_key'");
if (null === $autoload) {
    echo "  skip no retail_locations_api_key row\n";
} elseif (version_compare((string) get_option('kaupang_retail_locations_version', '0'), KAUPANG_RETAIL_LOCATIONS_VERSION, '>=')) {
    krl_check('retail_locations_api_key off autoload after the upgrade', ! in_array($autoload, wp_autoload_values_to_autoload(), true), "autoload={$autoload}");
} else {
    echo "  skip upgrade not run yet (next wp-admin page load moves retail_locations_api_key off autoload)\n";
}

// --- Pins: every published location with a pin or an address reaches the map, as plain text.
$rl      = kaupang_retail_locations();
$markers = $rl->get_markers();
$ids     = wp_list_pluck($markers, 'id');
$missing = array();
foreach (get_posts(array('post_type' => Plugin::POST_TYPE, 'numberposts' => -1, 'fields' => 'ids')) as $id) {
    $placeable = (get_post_meta($id, '_location_lat', true) && get_post_meta($id, '_location_lng', true))
        || '' !== trim((string) get_post_meta($id, '_location_address', true));
    if ($placeable && ! in_array($id, $ids, true)) {
        $missing[] = $id;
    }
}
krl_check(count($markers) . ' markers; every placeable location included', ! $missing, 'missing ' . implode(',', $missing));
krl_check('address-only locations go out with null lat/lng', ! array_filter($markers, function ($m) {
    return (null === $m['lat']) !== (null === $m['lng']);
}));
krl_check('marker text is plain (no HTML entities)', ! array_filter($markers, function ($m) {
    return preg_match('/&(#\d+|[a-z]+);/i', $m['title'] . $m['address'] . implode('', $m['categories']));
}));

$rl->register_settings();
krl_check('slug setting sanitized to a slug', 'ut-salg' === sanitize_option('retail_locations_slug', 'Ut salg!'));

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
