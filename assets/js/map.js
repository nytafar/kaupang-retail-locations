/**
 * The map: Google's script, the pins that stand in the page, and the list beside it that moves them.
 *
 * Without Google (blocked, down, out of quota) nothing here is bound, and the list stays a list with working links.
 */
const data = JSON.parse(document.getElementById('wp-script-module-data-@kaupang/retail-locations/map')?.textContent || '{}');
const text = data.text || {};
const OSLO = { lat: 59.9139, lng: 10.7522 };
const NEAR = 15; // the zoom for one shop
const DROP = 0.22; // how far below the middle a chosen pin lands, of the map's height: room for its window above it

const el = (tag, attributes = {}, ...children) => {
    const node = document.createElement(tag);
    Object.entries(attributes).forEach(([name, value]) => node.setAttribute(name, value));
    node.append(...children.filter(Boolean));
    return node;
};

const icon = (name) => {
    const NS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(NS, 'svg');
    Object.entries({ class: `retail-locations-icon retail-locations-icon--${name}`, width: '1em', height: '1em', 'aria-hidden': 'true' })
        .forEach(([key, value]) => svg.setAttribute(key, value));
    svg.append(document.createElementNS(NS, 'use'));
    svg.firstChild.setAttribute('href', `#retail-icon-${name}`);
    return svg;
};

const SHAPES = {
    bag: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
    cup: '<path d="M18 8h1a4 4 0 0 1 0 8h-1"/><path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/>',
};
const LINE = 'fill="none" stroke-linecap="round" stroke-linejoin="round"';
const one = (shape) => `<g class="pin-glyph" transform="translate(5.5 5.5) scale(0.54)" stroke-width="2.2" ${LINE}>${shape}</g>`;
const PINS = {
    store: one(SHAPES.bag),
    cafe: one(SHAPES.cup),
    // Both, a touch smaller, side by side in one larger pin.
    both: `<g class="pin-glyph" stroke-width="3" ${LINE}><g transform="translate(4.4 7.4) scale(0.3)">${SHAPES.bag}</g><g transform="translate(12.4 7.4) scale(0.3)">${SHAPES.cup}</g></g>`,
    default: '<circle class="pin-glyph pin-glyph--dot" cx="12" cy="12" r="3.4"/>',
};

/** By the category's slug, which outlives a new name or a translation. */
const kind = (slugs) => {
    const store = slugs.includes('butikk');
    const cafe = slugs.includes('kafe');
    return store && cafe ? 'both' : store ? 'store' : cafe ? 'cafe' : 'default';
};

const pin = (slugs) => {
    const type = kind(slugs);
    const node = el('div', { class: `retail-locations-pin retail-locations-pin--${type}` });
    node.innerHTML = '<svg class="pin-svg" viewBox="0 0 24 34" width="30" height="42" aria-hidden="true">'
        + `<path class="pin-body" d="M12 1C5.9 1 1 5.9 1 12c0 7.7 11 21 11 21s11-13.3 11-21C23 5.9 18.1 1 12 1Z"/>${PINS[type]}</svg>`;
    return node;
};

const away = { target: '_blank', rel: 'noopener noreferrer' };

/** What the window over a pin says. Built as nodes, so a shop's name is text and never HTML. */
const card = (shop) => {
    const place = encodeURIComponent(shop.place);
    const part = (name) => `retail-locations-info-${name}`;
    const service = (href, name, drawn, label) => el('a', { href, class: part('map-icon'), 'aria-label': label, ...away }, icon(drawn), el('span', {}, name));

    return el('div', { class: 'retail-locations-info' },
        el('h4', {}, shop.title),
        shop.categories.length && el('div', { class: part('tags') }, ...shop.categories.map((name) => el('span', { class: part('tag') }, name))),
        shop.address && el('p', { class: part('address') }, shop.address),
        shop.hours.length && el('div', { class: part('hours') }, ...shop.hours.map((hour) => el('div', { class: part('hour') },
            el('span', { class: 'hour-day' }, hour.day), ' ', el('span', { class: 'hour-time' }, [hour.open, hour.close].filter(Boolean).join(' – '))))),
        el('div', { class: part('map-links') },
            el('span', { class: part('map-label') }, text.map),
            service(`https://www.google.com/maps/search/?api=1&query=${place}`, 'Google', 'map', text.google),
            service(`https://maps.apple.com/?q=${place}`, 'Apple', 'apple', text.apple)),
        el('div', { class: part('actions') },
            el('a', { href: `https://www.google.com/maps/dir/?api=1&destination=${place}`, class: part('link'), ...away }, text.directions),
            shop.link && el('a', { href: shop.link, class: part('link-secondary') }, text.details)),
    );
};

/** One map on the page. */
const draw = (container, { Map, InfoWindow }, { AdvancedMarkerElement }) => {
    const settings = JSON.parse(container.dataset.settings || '{}');
    const canvas = container.querySelector('.retail-locations-map-canvas');
    const map = new Map(canvas, {
        zoom: 12,
        center: OSLO,
        disableDefaultUI: !settings.mapControls,
        scrollwheel: settings.scrollwheel,
        draggable: settings.mobileDraggable || !matchMedia('(pointer: coarse)').matches,
        mapId: data.mapId,
    });
    const info = new InfoWindow({ maxWidth: 320 });
    const shops = new globalThis.Map();
    const bounds = new google.maps.LatLngBounds();

    settings.markers.forEach((shop) => {
        const marker = new AdvancedMarkerElement({ map, position: { lat: shop.lat, lng: shop.lng }, title: shop.title, content: pin(shop.slugs), gmpClickable: true });
        const open = () => {
            info.setOptions({ content: card(shop), ariaLabel: shop.title });
            info.open({ anchor: marker, map });
        };
        marker.addEventListener('gmp-click', open);
        shops.set(String(shop.id), { marker, open });
        bounds.extend(marker.position);
    });
    if (shops.size) {
        map.fitBounds(bounds);
        google.maps.event.addListenerOnce(map, 'idle', () => map.getZoom() > NEAR && map.setZoom(NEAR));
    }

    return {
        /** A shop in the list was chosen; false when it has no pin here. */
        show(id) {
            const shop = shops.get(id);
            if (!shop) {
                return false;
            }
            map.setZoom(NEAR);
            map.panTo(shop.marker.position);
            map.panBy(0, -Math.round(canvas.offsetHeight * DROP));
            shop.open();
            return true;
        },
        /** An area's title: the point set on it, or the corners around its own shops. */
        area({ lat, lng, zoom, fit }) {
            if (lat && lng) {
                map.setCenter({ lat: Number(lat), lng: Number(lng) });
                map.setZoom(Number(zoom) || 12);
                return;
            }
            const [south, west, north, east] = fit.split(',').map(Number);
            if (north - south < 0.002 && east - west < 0.002) { // one shop: its corners would zoom all the way in
                map.setCenter({ lat: (south + north) / 2, lng: (west + east) / 2 });
                map.setZoom(13);
                return;
            }
            map.fitBounds(new google.maps.LatLngBounds({ lat: south, lng: west }, { lat: north, lng: east }), 48);
        },
    };
};

/** The lists on the page move the maps: a click anywhere on a shop, unless it is on another link, and on an area's title. */
const bind = (maps) => {
    document.querySelectorAll('.retail-locations-list').forEach((list) => {
        list.classList.add('has-map');
        const titles = list.querySelectorAll('.retail-locations-group-title:is([data-lat], [data-fit])');
        titles.forEach((title) => title.setAttribute('title', text.focus));
        list.addEventListener('click', (event) => {
            const title = event.target.closest('.retail-locations-group-title');
            if (title) {
                (title.dataset.lat || title.dataset.fit) && maps.forEach((map) => map.area(title.dataset));
                return;
            }
            const link = event.target.closest('a');
            if (event.ctrlKey || event.metaKey || event.shiftKey || (link && !link.matches('.js-focus-location'))) {
                return;
            }
            const shop = link || event.target.closest('.retail-location-item')?.querySelector('.js-focus-location');
            if (shop && maps.map((map) => map.show(shop.dataset.id)).some(Boolean)) {
                event.preventDefault();
            }
        });
    });
};

const load = () => new Promise((resolve, reject) => {
    if (window.google?.maps?.importLibrary) {
        resolve();
        return;
    }
    window.kaupangMapsReady = resolve; // Google calls it by name: the `callback` in the address
    const script = el('script', { src: data.google, async: '' });
    script.addEventListener('error', () => reject(new Error('Google Maps did not load')));
    document.head.append(script);
});

const containers = [...document.querySelectorAll('.retail-locations-map')];
if (containers.length && data.google) {
    load()
        .then(() => Promise.all(['maps', 'marker'].map((library) => google.maps.importLibrary(library))))
        .then((libraries) => bind(containers.map((container) => draw(container, ...libraries))))
        .catch((error) => console.warn(error));
}
