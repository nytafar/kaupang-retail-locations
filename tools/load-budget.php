<?php
// Read by `wp kaupang-assets audit --budget`. Unlisted page types fall back to '*', then to the default (2 files, nothing else).
// Guest pages without a map or list load the main file and Plugin only (README "Load map").
return [
    'autoload' => [
        'retail_locations_slug' => 'Plugin::init, every request: the retail_location rewrite slug (row exists only once the setting is saved)',
    ],
    'pages'    => [
        '*'       => ['files' => 2, 'handles' => [], 'modules' => []],
        // The map and the list, with the nb_NO catalogue. Google Maps itself is off-site, so not counted.
        'locator' => ['files' => 10, 'handles' => ['retail-locations'], 'modules' => ['@kaupang/retail-locations/map']],
    ],
];
