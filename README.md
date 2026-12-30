# Kaupang Retail Locations

**A minimal, business-focused WordPress plugin for real store locators.**

## Description

Retail Locations is a clean, professional store locator plugin designed for businesses that need to display their physical locations on an interactive Google Map. Built with simplicity and performance in mind, it provides all the essential features without bloat.

## Why Retail Locations?

Most store locator plugins are overcomplicated, slow, or designed for enterprise use cases. We built Retail Locations for **real businesses** who need:

- **Fast setup** - Add your Google Maps API key and start adding locations
- **Clean interface** - Intuitive admin UI that doesn't overwhelm
- **Flexible display** - Show locations as lists, grids, or on interactive maps
- **Smart organization** - Group by geographic area or business category
- **Modern blocks** - Full Gutenberg support with live previews
- **Mobile-ready** - Responsive design that works on all devices

## Features

### 📍 Location Management
- Custom post type for retail locations with full WordPress editor support
- Store address, coordinates (latitude/longitude), website, Instagram, a list of contacts (label + value), and business hours
- Featured images and rich descriptions
- Import and export of locations with WordPress' own XML

### 🗺️ Interactive Maps
- Google Maps integration with customizable appearance
- The pin is found from the address when a location is saved
- Info windows with location details
- Click-to-focus on geographic areas
- Configurable zoom levels and map controls
- Mobile-friendly touch interactions

### 🏷️ Organization & Filtering
- **Categories** - Organize by business type (cafes, retail, services, etc.)
- **Geographic Areas** - Group locations by city, region, or neighborhood
- Filter locations by category on maps and lists
- Hierarchical taxonomy support

### 🎨 Display Options
- **Gutenberg Blocks** - Locations Map and Locations List blocks with live preview
- **Shortcodes** - `[retail_locations_map]` and `[retail_locations]` for classic editor
- **Layout Options** - Full width, 2-column, 3-column, or 4-column grids
- **Sticky Maps** - Keep map visible while scrolling through location list
- **Grouped Display** - Group by category or area with collapsible sections
- **Customizable Fields** - Show/hide images, descriptions, hours, contact info

### 🔗 User Experience
- **Works without a script or Google** - The list is plain HTML; a shop's name leads to its own page when that says more,
  else to the shop on Google's map
- **Category Display** - Category chips (Butikk, Kafé, …) beside the location's name, outside the heading
- **Contact Links** - Website, Instagram, phone (`tel:`) and e-mail (`mailto:`) as icon links; the Website link
  carries `rel="nofollow"`
- **Area Focusing** - Click area headers to center map on that region
- **Responsive Design** - Mobile-first CSS with touch-friendly controls

## Installation

1. Upload the `kaupang-retail-locations` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to **Retail Locations → Settings**
4. Add your Google Maps API Key ([Get one here](https://developers.google.com/maps/documentation/javascript/get-api-key))
5. Enable the **Geocoding API** in your Google Cloud Console
6. Start adding locations!

### Google Maps API Setup

1. Visit [Google Cloud Console](https://console.cloud.google.com/)
2. Create a new project or select an existing one
3. Enable these APIs: Maps JavaScript API and Geocoding API
4. Create credentials (API Key)
5. Copy the API key to plugin settings
6. Optional: create a Map ID (Google Maps Platform → Map Management) and enter it as **Google Maps Map ID**. The pins
   are Advanced Markers, which need a Map ID; left blank, the plugin uses Google's rate-limited `DEMO_MAP_ID`.

## Quick Start

### Adding Your First Location

1. Go to **Retail Locations → Add New**
2. Enter the location name and description
3. Add the full address in the **Location Details** meta box
4. The map will auto-geocode and show a preview
5. Add contact info and business hours
6. Assign categories and areas
7. Publish!

### Displaying Locations

**Using Gutenberg Blocks:**
1. Add a **Locations Map** block for the interactive map
2. Add a **Locations List** block for the store listing
3. Configure options in the block sidebar
4. Enable "Sticky Position" on the map for side-by-side layouts

**Using Shortcodes:**
```
[retail_locations_map height="600px" category="cafes"]
[retail_locations layout="grid3" group_by_area="yes"]
```

## Shortcode Reference

### Map Shortcode
```
[retail_locations_map 
    category=""           // Filter by category slug
    width="100%"          // Map width
    height="500px"        // Map height
    map_controls="yes"    // Show map controls
    scrollwheel="no"      // Enable scroll zoom
    mobile_draggable="no" // Enable mobile drag
    sticky="no"           // Sticky positioning
]
```

### Stores List Shortcode
```
[retail_locations 
    category=""              // Filter by category slug
    posts_per_page="-1"      // Number of locations (-1 = all)
    layout="fullwidth"       // fullwidth, grid2, grid3, grid4
    show_hours="yes"         // Show business hours
    show_contact="yes"       // Show contact info
    show_description="yes"   // Show description
    show_image="yes"         // Show featured image
    group_by_category="no"   // Group by category
    group_by_area="no"       // Group by area
    collapsible="no"         // Groups that fold (with group_by_area or group_by_category)
    exclusive_accordion="no" // Opening one closes the others (with collapsible)
]
```

## Block Attributes

Both Gutenberg blocks support the same attributes as the shortcodes, configurable via the block sidebar inspector controls.

## Geographic Areas

Areas allow you to group locations by geography and enable map focusing:

1. Go to **Retail Locations → Areas**
2. Create an area (e.g., "Downtown Oslo", "Brooklyn")
3. Add latitude, longitude, and zoom level for map centering
4. Assign locations to areas
5. Use `group_by_area="yes"` to display grouped by area
6. Click area headers to focus the map on that region

## Hooks

| Filter | Default | What it does |
|---|---|---|
| `kaupang/retail-locations/maps_api_key` | the `retail_locations_api_key` option | The Maps key; a theme can give another |
| `kaupang/retail-locations/enable_single_pages` | `true` | `false` sends a location without body text home (301); a location with details keeps its single page |
| `kaupang/retail-locations/has_details` | `true` when the post has body text | Whether a location gets a "View Details" link |
| `kaupang/retail-locations/show_view_details` | `true` | Show the "View Details" link at all |
| `kaupang/retail-locations/block_post_types` | `['page', 'post']` | Post editors that load the blocks' editor script and style |

## For other plugins

`Kaupang\RetailLocations\Location` is the plugin's front, the only class another plugin names. kaupang-wholesale lets a reseller
write their own listing through it.

| | |
|---|---|
| `Location::of(int $id): ?Location` | `address`, `pin` (`lat`, `lng`, or null), `website`, `instagram`, `contacts`, `hours`; null for anything else than a location |
| `Location::save(int $id, array $fields): ?string` | Cleans and saves the fields that are given, unslashed, and leaves the others. Returns the address the location had when it has moved, else null |

What happens to the pin (`Pin::after()`): `lat` and `lng` that are given are kept, also when the address changes beside them;
given empty, the address is looked up. Not given, the pin stays until the location moves, and is then looked up at the new address.
An address Google doesn't know leaves the location without a pin. The same address written another way (case, commas, line breaks)
is not a move.

## Requirements

- WordPress 6.7 or higher
- PHP 8.5 or higher
- For the map: a Google Maps API key with the Maps JavaScript API, and the Geocoding API to find addresses. The list needs none.

## Frequently Asked Questions

**Do I need a Google Maps API key?**
For the map, yes. Without one the map isn't there, and the list is as it is.

**Can I import existing locations?**
Yes. Use WordPress's built-in XML import/export functionality.

**Does it work with page builders?**
Yes. Use the shortcodes in any page builder that supports them, or use the Gutenberg blocks.

**Does it load Google Maps on every page?**
No. The map's module (`assets/js/map.js`) is enqueued where a map is made, and loads Google's script. A list alone loads the
stylesheet and no script. Map pins ship inside the page, so a location edit shows up when the page cache expires. Check it with
`gp wp <site> eval-file /var/www/<site>/htdocs/wp-content/plugins/kaupang-retail-locations/tools/check.php`; the pin's rules
alone, in milliseconds, with `php8.5 tools/pure.php`.

**Can I customize the appearance?**
Yes. The plugin uses standard WordPress classes and can be styled with custom CSS.

**Is it translation-ready?**
Yes. The plugin uses the `kaupang-retail-locations` text domain and is fully translatable.

**Can I group locations by region?**
Yes. Use the Areas taxonomy to create geographic regions, then use `group_by_area="yes"` in the shortcode or enable it in the block settings.

**How do I make the map sticky?**
In the Gutenberg block, enable "Sticky Position" in the Map Settings panel. For shortcodes, add `sticky="yes"` to the `[retail_locations_map]` shortcode.

**Can I filter locations by category?**
Yes. Add `category="your-category-slug"` to either the map or stores shortcode/block.

## Screenshots

1. Location edit screen with map preview and geocoding
2. Locations Map block in Gutenberg editor
3. Locations List block with layout options
4. Frontend display with sticky map and grouped locations
5. Mobile-responsive location list
6. Settings page with Google Maps API configuration

## Upgrade Notice

### 2.0.0

Major update with new Gutenberg blocks, sticky maps, and improved UX.

## Support

For support, documentation, and updates:
- Website: [https://jellum.net](https://jellum.net)
- GitHub: [Report issues and contribute](https://github.com/nytafar/kaupang-retail-locations)

## Load map

Boot (`includes/Plugin.php`) registers hooks, the post type, the taxonomies, both blocks and the shortcodes on `init` in every
context, and loads nothing else.

| Context | PHP files | Assets | Autoloaded options |
|---|---|---|---|
| Guest page without a map or list | main, `Plugin` (2) | none | none (`retail_locations_slug` once the setting is saved: the rewrite slug, read on every `init`) |
| Guest page with the map or the list, as a block or a shortcode | + `Front/*`, `Location`, `Pin`, `Google`, nb_NO catalogue (10) | the style `retail-locations`, the icons in the footer; with a map the module `@kaupang/retail-locations/map`, which loads Google Maps | as above |
| Guest location archive, term archive or single | 2 + nb_NO catalogue (labels translated on `wp`; elsewhere guests keep core default labels, which they never see) | none | as above |
| wp-admin | + `Admin/Settings` on `admin_init` | location editor only: admin.js, admin.css, Maps. Post editor of `page`/`post` only (filter `kaupang/retail-locations/block_post_types`): the blocks' `editorScript`/`editorStyle` | — |
| admin-ajax | `Admin/Areas` or `Admin/Editor` when an area or a location is saved | — | — |
| REST, cron, CLI | 2 for guests; logged-in REST and CLI add the nb_NO catalogue (translated labels) | — | — |

`retail_locations_api_key` and `retail_locations_map_id` are not autoloaded (read where a map renders, in the location
editor, and when an address is looked up). Budget: `tools/load-budget.php`.

## Releasing

Suite kit: https://github.com/nytafar/kaupang-docs/tree/main/kit. The header `Version:` is the only version source; the
pre-commit hook syncs `KAUPANG_RETAIL_LOCATIONS_VERSION` and regenerates readme.txt (never edit it). Add lines under
`## [Unreleased]` in CHANGELOG.md, then release with `sudo -u myrvann tools/release patch|minor|major [--push]`.

## Credits

Developed by [Lasse Jellum](https://jellum.net)

## License

GPL v2 or later
