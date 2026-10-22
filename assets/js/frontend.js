(function ($) {
    'use strict';

    window.RetailLocations = {
        maps: [],
        markers: [],
        markersMap: {},
        geocoder: null,
        geocodeQueue: [],
        isGeocoding: false,
        mapId: null, // Will be set from localized data
        initialized: false,

        // Escape plain text for the info window HTML (the server sends text, not HTML).
        esc: function (value) {
            return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
                return '&#' + c.charCodeAt(0) + ';';
            });
        },

        init: function () {
            if (this.initialized) return;
            this.initialized = true;
            this.mapId = retailLocations.mapId || 'DEMO_MAP_ID';

            // Detect Apple devices (iPhone, iPad, Mac) and add class
            var isApple = /iPhone|iPod|iPad|Mac/.test(navigator.userAgent);

            // Checking platform for more robust Mac detection (e.g. if UA is generic)
            if (!isApple && navigator.platform) {
                isApple = /Mac|iPhone|iPod|iPad/.test(navigator.platform);
            }

            if (isApple && !window.MSStream) {
                document.body.classList.add('has-apple-maps');
            }

            this.initMaps();
            this.bindEvents();
        },

        initMaps: function () {
            var self = this;
            var $maps = $('.retail-locations-map');

            if (!$maps.length) return;

            $maps.each(function () {
                var $container = $(this);
                if ($container.data('initialized')) return;

                var settings = $container.data('settings') || {};
                var $canvas = $container.find('.retail-locations-map-canvas');

                if (!$canvas.length) return;

                var mapOptions = {
                    zoom: 12,
                    center: { lat: 59.9139, lng: 10.7522 },
                    disableDefaultUI: !settings.mapControls,
                    scrollwheel: settings.scrollwheel,
                    draggable: self.isMobile() ? settings.mobileDraggable : true,
                    mapId: self.mapId, // Required for AdvancedMarkerElement
                };

                try {
                    var map = new google.maps.Map($canvas[0], mapOptions);
                    self.maps.push(map);
                    $container.data('map', map);
                    $container.data('initialized', true);

                    if (settings.markers) {
                        self.addMarkers(map, settings.markers);
                    } else {
                        self.loadMarkers(map, settings.category);
                    }
                } catch (error) {
                    console.error('Failed to initialize map:', error);
                }
            });
        },

        loadMarkers: function (map, category) {
            var self = this;

            $.ajax({
                url: retailLocations.ajaxurl,
                type: 'POST',
                data: {
                    action: 'retail_locations_get_stores',
                    category: category || ''
                },
                success: function (response) {
                    if (response.success && response.data.markers) {
                        self.addMarkers(map, response.data.markers);
                    }
                }
            });
        },

        addMarkers: function (map, markersData) {
            var self = this;
            var bounds = new google.maps.LatLngBounds();
            var hasBounds = false;

            markersData.forEach(function (data) {
                // Determine position or queue for geocoding
                if (data.lat && data.lng) {
                    self.createMarker(map, data, bounds);
                    hasBounds = true;
                } else if (data.address) {
                    // No coords, but address exists. Queue it.
                    self.queueGeocode(map, data);
                }
            });

            if (hasBounds) {
                map.fitBounds(bounds);
                // Avoid too much zoom if only one marker
                var listener = google.maps.event.addListener(map, "idle", function () {
                    if (map.getZoom() > 15) map.setZoom(15);
                    google.maps.event.removeListener(listener);
                });
            }
        },

        // Resolve a location's categories to a pin type. A place tagged as both
        // a store (Butikk) and a café (Kafé) is special and gets its own pin.
        // Matches on slug so it survives label/translation edits.
        pinType: function (slugs) {
            slugs = slugs || [];
            var isStore = slugs.indexOf('butikk') !== -1;
            var isCafe = slugs.indexOf('kafe') !== -1;
            if (isStore && isCafe) return 'both';
            if (isStore) return 'store';
            if (isCafe) return 'cafe';
            return 'default';
        },

        // Build the AdvancedMarkerElement content: a teardrop pin (coloured via
        // CSS, currentColor) with a category glyph. Colours come from the
        // theme's brand custom properties, with standalone fallbacks.
        buildPin: function (slugs) {
            var type = this.pinType(slugs);
            var BAG = '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>';
            var CUP = '<path d="M18 8h1a4 4 0 0 1 0 8h-1"/><path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/>';
            var STROKE = ' fill="none" stroke-linecap="round" stroke-linejoin="round"';
            var inner;

            if (type === 'both') {
                // Both glyphs side by side, a touch smaller, in one larger pin.
                inner = '<g class="pin-glyph" stroke-width="3"' + STROKE + '>' +
                    '<g transform="translate(4.4 7.4) scale(0.3)">' + BAG + '</g>' +
                    '<g transform="translate(12.4 7.4) scale(0.3)">' + CUP + '</g>' +
                    '</g>';
            } else if (type === 'store' || type === 'cafe') {
                inner = '<g class="pin-glyph" transform="translate(5.5 5.5) scale(0.54)" stroke-width="2.2"' + STROKE + '>' +
                    (type === 'store' ? BAG : CUP) + '</g>';
            } else {
                inner = '<circle class="pin-glyph pin-glyph--dot" cx="12" cy="12" r="3.4"/>';
            }

            var el = document.createElement('div');
            el.className = 'retail-locations-pin retail-locations-pin--' + type;
            el.innerHTML =
                '<svg class="pin-svg" viewBox="0 0 24 34" width="30" height="42" aria-hidden="true">' +
                '<path class="pin-body" d="M12 1C5.9 1 1 5.9 1 12c0 7.7 11 21 11 21s11-13.3 11-21C23 5.9 18.1 1 12 1Z"/>' +
                inner +
                '</svg>';
            return el;
        },

        createMarker: function (map, data, bounds) {
            var self = this;
            var esc = self.esc;
            var position = { lat: parseFloat(data.lat), lng: parseFloat(data.lng) };

            // AdvancedMarkerElement usage — custom SVG pin keyed to category
            var marker = new google.maps.marker.AdvancedMarkerElement({
                map: map,
                position: position,
                title: data.title,
                content: self.buildPin(data.categorySlugs),
                gmpClickable: true,
            });

            // Build category tags
            var categoryHtml = '';
            if (data.categories && data.categories.length > 0) {
                categoryHtml = '<div class="retail-locations-info-tags">';
                data.categories.forEach(function (cat) {
                    categoryHtml += '<span class="retail-locations-info-tag">' + esc(cat) + '</span>';
                });
                categoryHtml += '</div>';
            }

            // Build hours
            var hoursHtml = '';
            if (data.hours && data.hours.length > 0) {
                hoursHtml = '<div class="retail-locations-info-hours">';
                data.hours.forEach(function (hour) {
                    if (hour.day || hour.open) {
                        hoursHtml += '<div class="retail-locations-info-hour">' +
                            '<span class="hour-day">' + esc(hour.day) + '</span> ' +
                            '<span class="hour-time">' + esc(hour.open) + ' – ' + esc(hour.close) + '</span>' +
                            '</div>';
                    }
                });
                hoursHtml += '</div>';
            }

            // Directions link
            var directionsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(data.address || (data.lat + ',' + data.lng));
            var googleMapsUrl = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(data.address || (data.lat + ',' + data.lng));
            var appleMapsUrl = 'https://maps.apple.com/?q=' + encodeURIComponent(data.address || (data.lat + ',' + data.lng));

            // Translatable strings (provided via wp_localize_script), with
            // English fallbacks if the localized data is ever missing.
            var t = retailLocations.i18n || {};

            // Map links: "Kart: (icon) Google  (icon) Apple"
            var mapIconsHtml = '<div class="retail-locations-info-map-links">' +
                '<span class="retail-locations-info-map-label">' + (t.mapLabel || 'Map:') + '</span>' +
                '<a href="' + esc(googleMapsUrl) + '" class="retail-locations-info-map-icon" target="_blank" rel="noopener noreferrer" aria-label="' + esc(t.openInGoogleMaps || 'Open in Google Maps') + '">' +
                '<svg class="retail-locations-icon retail-locations-icon--google-maps" width="1em" height="1em" aria-hidden="true"><use href="#retail-icon-google-maps"></use></svg>' +
                '<span>Google</span>' +
                '</a>' +
                '<a href="' + esc(appleMapsUrl) + '" class="retail-locations-info-map-icon" target="_blank" rel="noopener noreferrer" aria-label="' + esc(t.openInAppleMaps || 'Open in Apple Maps') + '">' +
                '<svg class="retail-locations-icon retail-locations-icon--apple" width="1em" height="1em" aria-hidden="true"><use href="#retail-icon-apple"></use></svg>' +
                '<span>Apple</span>' +
                '</a>' +
                '</div>';

            // View Details only when the location actually has details (a
            // single-page body) and the global toggle is on. Note: wp_localize_script
            // casts booleans to strings ("1"/""), so test truthiness, not !== false.
            var showViewDetails = !!retailLocations.showViewDetails && retailLocations.showViewDetails !== '0';
            var viewDetailsLink = (showViewDetails && data.hasDetails && data.link) ? ' <a href="' + esc(data.link) + '" class="retail-locations-info-link-secondary" style="margin-left:8px;font-size:0.9em;">' + esc(t.viewDetails || 'View Details') + '</a>' : '';

            var infoContent = '<div class="retail-locations-info">' +
                '<h4>' + esc(data.title) + '</h4>' +
                categoryHtml +
                (data.address ? '<p class="retail-locations-info-address">' + esc(data.address) + '</p>' : '') +
                hoursHtml +
                mapIconsHtml +
                '<div class="retail-locations-info-actions">' +
                '<a href="' + esc(directionsUrl) + '" class="retail-locations-info-link" target="_blank" rel="noopener noreferrer">' + esc(t.getDirections || 'Get Directions') + '</a>' +
                viewDetailsLink +
                '</div>' +
                '</div>';

            var infoWindow = new google.maps.InfoWindow({
                content: infoContent,
                maxWidth: 320,
                ariaLabel: data.title
            });

            var open = function () {
                self.closeAllInfoWindows();
                infoWindow.open({
                    anchor: marker,
                    map: map,
                });
            };
            marker.addEventListener('gmp-click', open);

            self.markers.push({ marker: marker, infoWindow: infoWindow, open: open });

            // Store by ID for external access
            if (data.id) {
                self.markersMap[data.id] = { marker: marker, infoWindow: infoWindow, open: open };
            }

            if (bounds) {
                bounds.extend(position);
            }
        },

        queueGeocode: function (map, data) {
            this.geocodeQueue.push({ map: map, data: data });
            this.processGeocodeQueue();
        },

        processGeocodeQueue: function () {
            var self = this;
            if (self.isGeocoding || self.geocodeQueue.length === 0) return;

            self.isGeocoding = true;
            var item = self.geocodeQueue.shift();

            if (!self.geocoder) {
                self.geocoder = new google.maps.Geocoder();
            }

            self.geocoder.geocode({ 'address': item.data.address }, function (results, status) {
                if (status === 'OK') {
                    var location = results[0].geometry.location;
                    item.data.lat = location.lat();
                    item.data.lng = location.lng();

                    // Create marker seamlessly
                    self.createMarker(item.map, item.data, null);
                } else {
                    console.warn('Geocode was not successful for the following reason: ' + status);
                }

                // Rate limiting - wait a bit before next request
                setTimeout(function () {
                    self.isGeocoding = false;
                    self.processGeocodeQueue();
                }, 600);
            });
        },

        closeAllInfoWindows: function () {
            this.markers.forEach(function (item) {
                item.infoWindow.close();
            });
        },

        focusArea: function (lat, lng, zoom) {
            if (this.maps.length > 0) {
                var map = this.maps[0];
                map.setCenter({ lat: parseFloat(lat), lng: parseFloat(lng) });
                map.setZoom(parseInt(zoom) || 12);
            }
        },

        // Fit the map to a "swLat,swLng,neLat,neLng" bounding box (derived
        // server-side from an area's store pins when it has no saved coords).
        focusBounds: function (fit) {
            if (this.maps.length === 0 || !fit) return;
            var p = ('' + fit).split(',').map(parseFloat);
            if (p.length !== 4 || p.some(isNaN)) return;
            var map = this.maps[0];
            // Single pin (or a tiny spread) would zoom to max — center instead.
            if (Math.abs(p[2] - p[0]) < 0.002 && Math.abs(p[3] - p[1]) < 0.002) {
                map.setCenter({ lat: (p[0] + p[2]) / 2, lng: (p[1] + p[3]) / 2 });
                map.setZoom(13);
                return;
            }
            map.fitBounds(new google.maps.LatLngBounds(
                { lat: p[0], lng: p[1] },
                { lat: p[2], lng: p[3] }
            ), 48);
        },

        // Fraction of the map height to drop the selected pin below centre,
        // leaving room above it for the info window that opens on selection.
        pinOffsetRatio: 0.22,

        openMarker: function (id) {
            var item = this.markersMap[id];
            if (item) {
                var map = item.marker.map; // AdvancedMarkerElement property
                map.setZoom(15);
                map.panTo(item.marker.position); // AdvancedMarkerElement position property
                // Nudge the view up so the pin sits below centre. panBy's y axis
                // runs north->south, so a negative y shifts the pin downward.
                map.panBy(0, -Math.round(map.getDiv().offsetHeight * this.pinOffsetRatio));
                item.open();
            }
        },

        isMobile: function () {
            return /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
        },

        animateAccordion: function ($content, expanding, callback) {
            if (expanding) {
                $content.css('height', '0');
                var currentStyle = $content.attr('style');
                $content.css({ position: 'absolute', visibility: 'hidden', height: 'auto', display: 'block' });
                var targetHeight = $content.outerHeight();
                $content.attr('style', currentStyle || '');
                $content.css('height', '0');
                $content[0].offsetHeight;
                $content.css('height', targetHeight + 'px');
                setTimeout(function () {
                    $content.css('height', 'auto');
                    if (callback) callback();
                }, 350);
            } else {
                var currentHeight = $content.outerHeight();
                $content.css('height', currentHeight + 'px');
                $content[0].offsetHeight;
                $content.css('height', 0);
                setTimeout(function () {
                    if (callback) callback();
                }, 350);
            }
        },

        bindEvents: function () {
            var self = this;

            $(document).on('click', '.retail-locations-group-title[data-lat], .retail-locations-group-title[data-fit], .js-focus-location', function (e) {
                var $el = $(this);
                var $list = $el.closest('.retail-locations-list');

                if ($el.hasClass('retail-locations-group-title') && $list.attr('data-collapsible') === 'yes') {
                    return;
                }

                e.preventDefault();

                var id = $el.data('id');
                if (id && self.markersMap[id]) {
                    self.openMarker(id);
                } else if ($el.data('lat') && $el.data('lng')) {
                    self.focusArea($el.data('lat'), $el.data('lng'), $el.data('zoom'));
                } else if ($el.data('fit')) {
                    self.focusBounds($el.data('fit'));
                } else if ($el.data('address')) {
                    // Start geocode process handled in addMarkers queue?
                    // If it's in the list, it's already queued. 
                    // We can just wait a bit or alert user?
                    // Silently try to find it after a delay.
                    if (id) {
                        $el.css('opacity', '0.5'); // visual feedback?
                        var check = setInterval(function () {
                            if (self.markersMap[id]) {
                                clearInterval(check);
                                $el.css('opacity', '1');
                                self.openMarker(id);
                            }
                        }, 500);
                        // timeout after 5s
                        setTimeout(function () { clearInterval(check); $el.css('opacity', '1'); }, 5000);
                    }
                }
            });

            $(document).on('click keydown', '.retail-locations-list[data-collapsible="yes"] .retail-locations-group-title', function (e) {
                if (e.type === 'keydown' && e.keyCode !== 13 && e.keyCode !== 32) return;
                if (e.type === 'keydown') e.preventDefault();

                var $title = $(this);
                var $group = $title.closest('.retail-locations-group');
                var $content = $group.find('.retail-locations-group-content');
                var $list = $group.closest('.retail-locations-list');
                var isExclusive = $list.attr('data-exclusive') === 'yes';
                var isCollapsed = $group.hasClass('is-collapsed');
                var willExpand = isCollapsed;

                if (isExclusive && willExpand) {
                    $list.find('.retail-locations-group').not($group).each(function () {
                        var $otherGroup = $(this);
                        if (!$otherGroup.hasClass('is-collapsed')) {
                            self.animateAccordion($otherGroup.find('.retail-locations-group-content'), false, function () {
                                $otherGroup.addClass('is-collapsed');
                            });
                            $otherGroup.find('.retail-locations-group-title').attr('aria-expanded', 'false');
                        }
                    });
                }

                // Always focus map if coordinates exist, regardless of expand/collapse state
                if ($title.data('lat') && $title.data('lng')) {
                    self.focusArea($title.data('lat'), $title.data('lng'), $title.data('zoom'));
                } else if ($title.data('fit')) {
                    self.focusBounds($title.data('fit'));
                }

                if (willExpand) {
                    $group.removeClass('is-collapsed');
                    $title.attr('aria-expanded', 'true');
                    self.animateAccordion($content, true);
                } else {
                    $title.attr('aria-expanded', 'false');
                    self.animateAccordion($content, false, function () {
                        $group.addClass('is-collapsed');
                    });
                }
            });
        }
    };

    // Maps loads async (loading=async) and calls this when ready. Import the
    // libraries we use so google.maps.Map/Geocoder/marker are all populated.
    window.RetailLocationsBoot = function () {
        var libs = ['maps', 'marker', 'geocoding'];
        var ready = google.maps.importLibrary
            ? Promise.all(libs.map(function (lib) { return google.maps.importLibrary(lib); }))
            : Promise.resolve();
        ready.then(function () {
            $(function () { RetailLocations.init(); });
        }, function (error) {
            console.error('Failed to load Google Maps libraries:', error);
        });
    };

    // Maps already present (loaded by someone else): start on DOM ready.
    $(function () {
        if (typeof google !== 'undefined' && google.maps && google.maps.Map) {
            RetailLocations.init();
        }
    });

})(jQuery);
