<?php
/**
 * Runnable check for Kaupang Retail Locations (conventions.md §10). Read-only: simulates page
 * queries in memory, writes nothing. Exits non-zero on failure.
 *
 *   gp wp <site> eval-file /var/www/<site>/htdocs/wp-content/plugins/kaupang-retail-locations/tools/check.php
 *
 * No declare(strict_types=1): `wp eval-file` evals the source. $GLOBALS, not `global`:
 * eval-file runs this inside a method.
 */

PHP_SAPI === 'cli' || exit;
defined('ABSPATH') || exit;

$GLOBALS['krl_fails'] = 0;

function krl_check($name, $ok, $detail = '')
{
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . (! $ok && '' !== $detail ? " -- {$detail}" : '') . "\n";
    $GLOBALS['krl_fails'] += $ok ? 0 : 1;
}

/** Pretend the front end is serving $post_id (or nothing), with fresh script/style queues. */
function krl_simulate_page($post_id)
{
    $GLOBALS['wp_scripts'] = new WP_Scripts();
    $GLOBALS['wp_styles']  = new WP_Styles();
    $GLOBALS['wp_query']   = new WP_Query(array('p' => $post_id, 'post_type' => 'any'));
    $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
    $GLOBALS['post'] = get_post($post_id);
    kaupang_retail_locations()->enqueue_frontend();
}

echo "Kaupang Retail Locations check\n";

$dir  = dirname(__DIR__) . '/';
$rl   = kaupang_retail_locations();
preg_match('/^[ \t\/*#@]*Version:[ \t]*(\S+)/mi', (string) file_get_contents($dir . 'kaupang-retail-locations.php'), $hv);

krl_check('header Version = VERSION constant', ($hv[1] ?? null) === KAUPANG_RETAIL_LOCATIONS_VERSION);
krl_check('uninstall.php guarded', false !== strpos((string) @file_get_contents($dir . 'uninstall.php'), "defined('WP_UNINSTALL_PLUGIN') || exit"));
krl_check('frozen AJAX action still registered', false !== has_action('wp_ajax_nopriv_retail_locations_get_stores', array($rl, 'ajax_get_stores')));

// Settings are sanitized (register_setting runs on admin_init; registering again is in-memory only).
$rl->register_settings();
krl_check('slug setting sanitized to a slug', 'ut-salg' === sanitize_option('retail_locations_slug', 'Ut salg!'));

$wpdb = $GLOBALS['wpdb'];
$with = (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type <> 'revision'
    AND (post_content LIKE '%wp:retail-locations/%' OR post_content LIKE '%[retail_locations%') LIMIT 1");
$without = (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page'
    AND post_content NOT LIKE '%retail-locations/%' AND post_content NOT LIKE '%[retail_locations%' LIMIT 1");

// The key invariant: nothing is enqueued on a page that doesn't need it (conventions.md §5).
if ($without) {
    krl_simulate_page($without);
    krl_check("page {$without} without a map/list enqueues nothing",
        ! wp_script_is('kaupang-retail-locations-google-maps', 'enqueued') && ! wp_script_is('retail-locations', 'enqueued') && ! wp_style_is('retail-locations', 'enqueued'));
}
krl_simulate_page(0);
krl_check('non-singular request enqueues nothing', ! wp_script_is('kaupang-retail-locations-google-maps', 'enqueued'));

if ('' === Kaupang_Retail_Locations::get_api_key()) {
    echo "  skip no Maps API key: nothing is registered, map assertions skipped\n";
} elseif ($with) {
    krl_simulate_page($with);
    krl_check("page {$with} with a map/list enqueues Maps, script and style",
        wp_script_is('kaupang-retail-locations-google-maps', 'enqueued') && wp_style_is('retail-locations', 'enqueued'));
    $maps = $GLOBALS['wp_scripts']->registered['kaupang-retail-locations-google-maps'] ?? null;
    $src  = $maps ? $maps->src : '';
    krl_check('Maps loads async with the boot callback',
        false !== strpos($src, 'loading=async') && false !== strpos($src, 'callback=RetailLocationsBoot')
        && 'async' === $GLOBALS['wp_scripts']->get_data('kaupang-retail-locations-google-maps', 'strategy'));
    krl_check('Maps loads no unused places library', false === strpos($src, 'places'));
    krl_check('Maps prints after frontend.js (boot callback defined first)', $maps && in_array('retail-locations', $maps->deps, true));
}

// Every published location with a pin or an address reaches the map, as plain text.
$markers = $rl->get_markers();
$ids     = wp_list_pluck($markers, 'id');
$missing = array();
foreach (get_posts(array('post_type' => 'retail_location', 'numberposts' => -1, 'fields' => 'ids')) as $id) {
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

echo $GLOBALS['krl_fails'] ? "{$GLOBALS['krl_fails']} failure(s)\n" : "all good\n";
$GLOBALS['krl_fails'] && exit(1);
