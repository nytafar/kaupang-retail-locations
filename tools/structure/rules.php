<?php
/**
 * The structure check's rules for this plugin (kaupang-docs kit/README.md, "The structure check").
 */

return [
    'ns'             => 'Kaupang\\RetailLocations\\',
    'scope'          => ['includes', 'blocks', 'kaupang-retail-locations.php'],
    'sql_homes'      => [],
    'error_log_home' => [],

    'wiring' => ['kaupang-retail-locations.php', 'includes/Plugin.php'],
    // A location and its pin; Google; then the two surfaces.
    'layers' => ['Plugin' => 'free', 'Pin' => 0, 'Google' => 1, 'Location' => 2, 'Front' => 3, 'Admin' => 4],
];
