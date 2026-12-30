# Changelog

All notable changes to Kaupang Retail Locations are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- `Location`, the plugin's front: `Location::of()` reads a location, `Location::save()` cleans and writes it. kaupang-wholesale
  uses it for its resellers' own listings (needs the version of kaupang-wholesale released with this one).
- The pin is found on the server when a location is saved without one, from its address. A pin that is set stays.

### Changed
- Requires PHP 8.5 and WordPress 6.7.
- The groups that fold are `<details>`/`<summary>`, which open without a script; `exclusive_accordion` is their shared `name`.
  A theme that styled `.is-collapsed` styles `.retail-locations-group[open]`, and `h2.retail-locations-group-title` is a
  `summary` there. `data-exclusive`, `data-area` and `data-category` are gone (`data-group`).
- The map is a script module, `@kaupang/retail-locations/map` (was `frontend.js` with jQuery), and loads Google itself. A list
  without a map loads neither. The handle `kaupang-retail-locations-google-maps` is gone; the style `retail-locations` stays.
- The whole card of a shop moves the map, when there is one on the page (it was in the myrvann theme).
- A shop's name links to its own page when that says more than the list, else to the shop on Google's map. It was a page that
  sent the visitor home.
- The list keeps its look without a Maps key.

### Removed
- Retail Locations → Export: export and import of categories and areas (it lost a parent that came after its child, and left
  existing areas as they were).
- The AJAX action `retail_locations_get_stores` for pages cached before 3.1.0, looking addresses up in the visitor's browser,
  the body class `has-apple-maps`, and the functions `kaupang_retail_locations()` and `kaupang_retail_locations_icon_*()`.

### Fixed
- With Google Maps blocked, down or out of quota, no area in the list opened and no shop could be read.
- On a page with a list and no map, a click on a shop's name did nothing.
- The buttons for a new contact or opening hours made fields with English names.

## [3.3.0] - 2026-11-26

### Changed
- The category chips (Butikk, Kafé, …) sit beside the name in a new `.retail-location-header` row, outside the
  `<h3>`: the heading holds the store's name only. A theme that styled `.retail-location-title` as the flex row moves
  that to `.retail-location-header`.
- A `tel:` or `mailto:` contact renders in the links row as an icon link (`.retail-location-link--phone`/`--email`),
  like Website and Instagram, with its label as the `aria-label`. Other contacts keep the "Label: value" list.
- The Website link carries `rel="nofollow"`: a retailer's site is not an endorsement to pass ranking to.

## [3.2.0] - 2026-11-26

### Changed
- Both blocks moved to `blocks/<name>/block.json`, apiVersion 3 (WP 7.1 deprecation, iframed editor), with `version`;
  the editor wraps them in `useBlockProps`. Saved content is unchanged (dynamic, self-closing). Core enqueues
  `frontend.css`, `frontend.js` and Maps where a block renders; shortcodes enqueue from their callbacks. The
  `has_block`/`has_shortcode` check on every page is gone.
- Boot is `Kaupang\RetailLocations\Plugin`: a guest page without a map loads 2 PHP files (was 4); the main class and
  icons load on first use. Guests' CPT/taxonomy labels are translated only on location pages, so the nb_NO catalogue
  no longer loads on every page.
- `retail_locations_api_key` and `retail_locations_map_id` are no longer autoloaded (migrated on the next wp-admin
  load; new rows written with explicit autoload).
- Admin assets load only on the location editor; the blocks' editor script and style only in the post editor of
  `page` and `post` (filter `kaupang/retail-locations/block_post_types`).

### Added
- `tools/load-budget.php` and a README "Load map"; `tools/check.php` covers boot, blocks, REST, admin screens and the
  budget.

## [3.1.0] - 2026-10-22

### Changed
- Google Maps, `frontend.js`, `frontend.css` and the SVG icon sprite load only on pages whose content holds a map/list
  block or shortcode (render callbacks enqueue as a fallback for templates). They used to load on every front-end page:
  ~410 KB and a ~140 ms long task on pages with no map.
- Maps loads async (`loading=async` + `RetailLocationsBoot` callback, handle `kaupang-retail-locations-google-maps`)
  and without the unused `places` library; the admin loads it only on the location editor (handle
  `kaupang-retail-locations-admin-google-maps`).
- Map pins ship with the page in `data-settings.markers` instead of an uncached admin-ajax POST per view
  (300–390 ms each). The `retail_locations_get_stores` action stays as the fallback.
- Marker clicks use `gmp-click`; `RetailLocations.markersMap[id].open()` opens a pin's info window.
- `localize` data no longer carries the unused `apiKey`.

### Fixed
- Locations with an address but no coordinates appear on the map again (the browser geocodes them); they were dropped
  server-side, so their list links did nothing.
- Info window text is escaped, and titles with `&` or `’` no longer show as HTML entities.
- Changing the URL slug setting rebuilds rewrite rules; the slug, API key and Map ID settings are sanitized.
- The taxonomy export checks `manage_options`, not only the nonce.
- The location list primes thumbnails in one query.

### Added
- `uninstall.php` (removes the slug, Map ID and flush flag; keeps the API key, which kaupang-wholesale reads, and all
  content) and `tools/check.php`, which asserts nothing is enqueued on a page without a map.

## [3.0.0] - 2026-09-29

Renamed Retail Locations → **Kaupang Retail Locations**. Never deployed to production (libraluxe.soppify.no is retired), so
identity moved with no back-compat aliases; the content and front-end contract stays frozen. The myrvann theme already
listens on the new hook name; kaupang-wholesale already reads the key through the new seam.

### Added
- Filter `kaupang/retail-locations/maps_api_key`: the one place the plugin reads its Google Maps key, the seam
  kaupang-wholesale reads it through, and the plugin provides the stored `retail_locations_api_key` to any consumer that
  filters with an empty value.

### Changed
- **Breaking — moved:** folder/main file/text domain `kaupang-retail-locations` (languages files renamed, block-editor JSON
  regenerated), constants `KAUPANG_RETAIL_LOCATIONS_*`, class `Kaupang_Retail_Locations` (`includes/class-kaupang-retail-locations.php`),
  functions `kaupang_retail_locations()` and `kaupang_retail_locations_{render_svg_symbols,get_icon_markup,icon_*}()`,
  public hooks `retail_locations_{enable_single_pages,has_details,show_view_details}` → `kaupang/retail-locations/*`,
  admin nonces `kaupang_retail_locations_{export,import}_taxonomies` and `kaupang_retail_location_meta`/`_nonce`,
  admin handles `kaupang-retail-locations-{admin,blocks}`, internal flag `kaupang_retail_locations_flush_rewrite`
  (activation deletes the old `retail_locations_flush_rewrite` row). Header per suite standard (GitHub Plugin URI,
  `@package Kaupang\RetailLocations`); no WooCommerce headers, the plugin is Woo-independent.
- **Kept (frozen contract):** block names `retail-locations/{map,stores}`, shortcodes `[retail_locations_map]`/`[retail_locations]`,
  nopriv AJAX `retail_locations_get_stores`, options `retail_locations_{api_key,slug,map_id}` and settings group `retail_locations`,
  CPT `retail_location`, taxonomies, `_location_*` meta, URL slugs, front-end handle `retail-locations` and localized
  `retailLocations`, `window.RetailLocations`, `.retail-locations-*`/`.retail-location-*`/`--rl-*` CSS, `#retail-icon-*` symbols,
  admin page slugs `retail-locations-{settings,export}`.

## [2.2.3] - 2026-09-29

### Added
- Translatable plugin with POT and Norwegian (nb_NO) translations.
- Per-category map pins (store vs café), with a distinct pin for store + café locations.
- Conditional single-page display for locations.

### Changed
- Location links restructured as explicit Google Maps and Apple Maps buttons; the info window shows them as "Kart: Google  Apple".
- "View Details" only shows when a location has details.
- The selected pin drops below the map centre so its info window fits.
- Admin styles follow the admin palette: `--rl-*` tokens read `--hat-*` with today's colours as fallbacks; the map preview background moved from an inline style to admin.css.
- Frontend CSS updates; sepia filter removed from the map canvas.
- Docs use the `retail_locations_` shortcode prefix (was `tsl_`).
- Adopted suite kit v2: version synced from the header, generated readme.txt, `tools/release`; standard header (GitHub Plugin URI, License GPL-2.0-or-later).
- Suite kit v2.1 (tooling, generated readme.txt); no runtime change.

### Fixed
- Clicking an area label focuses the map again (auto-fit fallback).

### Removed
- Experimental fullscreen map page template.
- Tracked `.DS_Store` files.

## [2.2.2] - 2026-01-23

### Added
- Directions link in the info window; clicking a location title opens its pin.
- Client-side geocoding for address-only locations.
- Apple Maps links on iPhone, iPad and Mac, with robust Apple device detection.

### Changed
- Markers use `AdvancedMarkerElement` and the modern Maps loader.
- SVG icons are symbols; simpler CSS.
- Compact links; the Instagram handle drops its "@"; clicking a title focuses the map.

### Fixed
- Clicking an area header always focuses the map, also when collapsing its accordion.

## [2.2.1] - 2026-01-23

### Fixed
- Map markers failed to load because of the data structure (hours and categories are now always arrays).

## [2.2.0] - 2026-01-23

### Fixed
- Map markers failed to load because of the data structure.
- Compatibility with non-sequential category IDs.
- UI and alignment bugs, and a PHP fatal error.

## [2.1.0] - 2026-01-23

### Added
- Collapsible accordion groups.

## [2.0.0]

### Changed
- Complete rebuild focused on simplicity and business needs.
- Added Gutenberg blocks with live preview.
- Added sticky map positioning option.
- Added clickable Google Maps links for addresses.
- Added category display in location listings.
- Fixed phantom item bug in grouped displays.
- Improved asset cache busting for instant updates.
- Enhanced mobile responsiveness.
- Streamlined admin interface.
- Performance optimizations.

## [1.4.0]

### Changed
- Fixed post type and taxonomy registration.
- Improved admin menu structure.
- Standardized text domain to retail-locations.
- Added comprehensive testing.

## [1.3.0]

### Added
- Geographic area taxonomy.
- Area-based grouping.
- Map focusing on area click.
- Enhanced store display templates.
