<?php
/**
 * Boot: registers hooks and the content model, loads nothing else (conventions.md §5A, README "Load map").
 *
 * @package Kaupang\RetailLocations
 */

namespace Kaupang\RetailLocations;

defined('ABSPATH') || exit;

/**
 * A callback `[Plugin::class, 'x']` where `x` is not defined here forwards to the main class through
 * __callStatic, so includes/class-kaupang-retail-locations.php loads only when such a hook fires.
 */
final class Plugin
{
    const string POST_TYPE  = 'retail_location';
    const array TAXONOMIES = array('location_category', 'location_area');

    public static function boot(): void
    {
        \add_action('init', array(self::class, 'init'));
        \add_filter('kaupang/retail-locations/maps_api_key', array(self::class, 'defaultApiKey'), 5);

        // Pins fallback for maps without data-settings.markers (frozen contract), guests included.
        \add_action('wp_ajax_retail_locations_get_stores', array(self::class, 'ajax_get_stores'));
        \add_action('wp_ajax_nopriv_retail_locations_get_stores', array(self::class, 'ajax_get_stores'));

        if (\is_admin()) {
            self::admin();
        } else {
            \add_action('wp', array(self::class, 'relabel'));
        }
    }

    /** wp-admin, admin-ajax included: adding an area term (add-tag) and quick edit save through admin-ajax. */
    public static function admin(): void
    {
        \add_action('save_post_' . self::POST_TYPE, array(self::class, 'save_meta'));
        \add_action('created_location_area', array(self::class, 'save_area_meta'));
        \add_action('edited_location_area', array(self::class, 'save_area_meta'));

        if (\wp_doing_ajax()) {
            return;
        }
        \add_action('admin_init', array(self::class, 'upgrade'));
        \add_action('admin_init', array(self::class, 'register_settings'));
        \add_action('admin_init', array(self::class, 'handle_export_request'));
        \add_filter('wp_default_autoload_value', array(self::class, 'defaultAutoload'), 10, 2);
        \add_action('add_option_retail_locations_slug', array(self::class, 'scheduleRewriteFlush'));
        \add_action('update_option_retail_locations_slug', array(self::class, 'scheduleRewriteFlush'));
        \add_action('admin_menu', array(self::class, 'admin_menu'));
        \add_action('admin_enqueue_scripts', array(self::class, 'enqueue_admin'));
        \add_action('current_screen', array(self::class, 'registerEditorAssets'));
        \add_action('add_meta_boxes', array(self::class, 'add_meta_boxes'));
        \add_action('location_area_add_form_fields', array(self::class, 'area_add_fields'));
        \add_action('location_area_edit_form_fields', array(self::class, 'area_edit_fields'));
    }

    /** Everywhere: the CPT, taxonomies, blocks and shortcodes (kaupang-wholesale, REST and admin rely on them). */
    public static function init(): void
    {
        \load_plugin_textdomain('kaupang-retail-locations', false, dirname(\plugin_basename(KAUPANG_RETAIL_LOCATIONS_FILE)) . '/languages');

        // Translating labels loads the nb_NO catalogue. Guests outside wp-admin see them only on location
        // pages, so there they are translated on `wp` (relabel()) and stay core defaults elsewhere.
        $translate = \is_admin() || \is_user_logged_in() || (\defined('WP_CLI') && \WP_CLI);
        $slug      = \get_option('retail_locations_slug', 'location');

        \register_post_type(self::POST_TYPE, array(
            'labels'        => $translate ? self::postTypeLabels() : array(),
            'public'        => true,
            'has_archive'   => true,
            'show_in_rest'  => true,
            'menu_icon'     => 'dashicons-location',
            'menu_position' => 20,
            'supports'      => array('title', 'editor', 'thumbnail', 'excerpt'),
            'rewrite'       => array('slug' => $slug ?: 'location', 'with_front' => false),
        ));
        foreach (self::TAXONOMIES as $taxonomy) {
            \register_taxonomy($taxonomy, self::POST_TYPE, array(
                'labels'            => $translate ? self::taxonomyLabels($taxonomy) : array(),
                'hierarchical'      => true,
                'show_in_rest'      => true,
                'show_admin_column' => true,
                'rewrite'           => array('slug' => str_replace('_', '-', $taxonomy)),
            ));
        }

        // block.json: apiVersion 3; core enqueues `style` and `viewScript` only where a block renders. The
        // render callback registers those handles first (they need the Maps key), so nothing is registered elsewhere.
        \register_block_type(KAUPANG_RETAIL_LOCATIONS_DIR . 'blocks/map', array('render_callback' => array(self::class, 'render_map_block')));
        \register_block_type(KAUPANG_RETAIL_LOCATIONS_DIR . 'blocks/stores', array('render_callback' => array(self::class, 'render_stores_block')));
        // Shortcodes enqueue from their callbacks.
        \add_shortcode('retail_locations_map', array(self::class, 'shortcode_map'));
        \add_shortcode('retail_locations', array(self::class, 'shortcode_stores'));

        if (\get_option('kaupang_retail_locations_flush_rewrite')) {
            \flush_rewrite_rules();
            \delete_option('kaupang_retail_locations_flush_rewrite');
        }
        if (!\apply_filters('kaupang/retail-locations/enable_single_pages', true)) {
            \add_action('template_redirect', array(self::class, 'redirectSinglePages'));
        }
    }

    /** Guest page views: translate the labels where they show (archive and term titles, single pages). */
    public static function relabel(): void
    {
        if (!\is_singular(self::POST_TYPE) && !\is_post_type_archive(self::POST_TYPE) && !\is_tax(self::TAXONOMIES)) {
            return;
        }
        $type         = \get_post_type_object(self::POST_TYPE);
        $type->labels = self::postTypeLabels();
        $type->labels = \get_post_type_labels($type);
        $type->label  = $type->labels->name;
        foreach (self::TAXONOMIES as $taxonomy) {
            $tax         = \get_taxonomy($taxonomy);
            $tax->labels = self::taxonomyLabels($taxonomy);
            $tax->labels = \get_taxonomy_labels($tax);
            $tax->label  = $tax->labels->name;
        }
    }

    public static function postTypeLabels(): array
    {
        return array(
            'name'               => __('Retail Locations', 'kaupang-retail-locations'),
            'singular_name'      => __('Location', 'kaupang-retail-locations'),
            'menu_name'          => __('Retail Locations', 'kaupang-retail-locations'),
            'add_new'            => __('Add New', 'kaupang-retail-locations'),
            'add_new_item'       => __('Add New Location', 'kaupang-retail-locations'),
            'edit_item'          => __('Edit Location', 'kaupang-retail-locations'),
            'new_item'           => __('New Location', 'kaupang-retail-locations'),
            'view_item'          => __('View Location', 'kaupang-retail-locations'),
            'all_items'          => __('All Locations', 'kaupang-retail-locations'),
            'search_items'       => __('Search Locations', 'kaupang-retail-locations'),
            'not_found'          => __('No locations found.', 'kaupang-retail-locations'),
            'not_found_in_trash' => __('No locations found in Trash.', 'kaupang-retail-locations'),
        );
    }

    public static function taxonomyLabels(string $taxonomy): array
    {
        if ('location_category' === $taxonomy) {
            return array(
                'name'          => __('Categories', 'kaupang-retail-locations'),
                'singular_name' => __('Category', 'kaupang-retail-locations'),
                'search_items'  => __('Search Categories', 'kaupang-retail-locations'),
                'all_items'     => __('All Categories', 'kaupang-retail-locations'),
                'edit_item'     => __('Edit Category', 'kaupang-retail-locations'),
                'add_new_item'  => __('Add New Category', 'kaupang-retail-locations'),
            );
        }
        return array(
            'name'          => __('Areas', 'kaupang-retail-locations'),
            'singular_name' => __('Area', 'kaupang-retail-locations'),
            'search_items'  => __('Search Areas', 'kaupang-retail-locations'),
            'all_items'     => __('All Areas', 'kaupang-retail-locations'),
            'edit_item'     => __('Edit Area', 'kaupang-retail-locations'),
            'add_new_item'  => __('Add New Area', 'kaupang-retail-locations'),
        );
    }

    public static function redirectSinglePages(): void
    {
        // Keep single pages for locations that have details to show; send detail-less ones home.
        if (\is_singular(self::POST_TYPE) && !\kaupang_retail_locations()->location_has_details(\get_queried_object_id())) {
            \wp_redirect(\home_url(), 301);
            exit;
        }
    }

    /** A new URL slug only takes effect once rewrite rules are rebuilt (next init). */
    public static function scheduleRewriteFlush(): void
    {
        \update_option('kaupang_retail_locations_flush_rewrite', true, false);
    }

    /**
     * Provider for the key seam (kaupang-wholesale reads through it): a consumer that filters with an empty
     * value gets the stored key. Not autoloaded: only map renders, the location editor and geocoding read it.
     */
    public static function defaultApiKey($key)
    {
        return '' !== (string) $key ? $key : \get_option('retail_locations_api_key', '');
    }

    /** Settings saved through options.php: the slug is read on every request (CPT rewrite), the rest only on maps. */
    public static function defaultAutoload($autoload, $option)
    {
        if ('retail_locations_slug' === $option) {
            return true;
        }
        return in_array($option, array('retail_locations_api_key', 'retail_locations_map_id'), true) ? false : $autoload;
    }

    /** Upgrade on wp-admin loads (not REST/AJAX): a version bump takes effect on the next wp-admin page load. */
    public static function upgrade(): void
    {
        if (version_compare((string) \get_option('kaupang_retail_locations_version', '0'), KAUPANG_RETAIL_LOCATIONS_VERSION, '>=')) {
            return;
        }
        \wp_set_option_autoload_values(array('retail_locations_api_key' => false, 'retail_locations_map_id' => false));
        \update_option('kaupang_retail_locations_version', KAUPANG_RETAIL_LOCATIONS_VERSION, false);
    }

    /**
     * The blocks' editor handles (block.json editorScript/editorStyle) exist only in the post editor of the
     * post types that host them, so core loads them nowhere else.
     */
    public static function registerEditorAssets($screen): void
    {
        $types = (array) \apply_filters('kaupang/retail-locations/block_post_types', array('page', 'post'));
        if (!$screen instanceof \WP_Screen || 'post' !== $screen->base || !in_array($screen->post_type, $types, true)) {
            return;
        }
        $ver = static function (string $rel): string {
            return (string) filemtime(KAUPANG_RETAIL_LOCATIONS_DIR . $rel);
        };
        \wp_register_script(
            'kaupang-retail-locations-blocks',
            KAUPANG_RETAIL_LOCATIONS_URI . 'assets/js/blocks.js',
            array('wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n'),
            $ver('assets/js/blocks.js'),
            true
        );
        // Block editor labels translate via JSON in /languages (see make-json).
        \wp_set_script_translations('kaupang-retail-locations-blocks', 'kaupang-retail-locations', KAUPANG_RETAIL_LOCATIONS_DIR . 'languages');
        \wp_register_style('kaupang-retail-locations-blocks', KAUPANG_RETAIL_LOCATIONS_URI . 'assets/css/blocks.css', array(), $ver('assets/css/blocks.css'));
    }

    public static function __callStatic($method, $args)
    {
        return \kaupang_retail_locations()->$method(...$args);
    }
}
