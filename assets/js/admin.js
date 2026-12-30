/** The location's editor: the map that shows and moves its pin, and the rows for contacts and hours. */
(function () {
    'use strict';

    const field = (name) => document.getElementById(`location_${name}`);
    const [address, lat, lng] = ['address', 'lat', 'lng'].map(field);
    const canvas = document.getElementById('location-map-preview');

    document.querySelectorAll('[data-add-row]').forEach((button) => {
        const rows = document.getElementById(button.dataset.addRow);
        let next = rows.children.length;
        button.addEventListener('click', () => {
            const row = document.getElementById(`${button.dataset.addRow}-row`).content.cloneNode(true);
            row.querySelectorAll('[name]').forEach((input) => { input.name = input.name.replace('[n]', `[${next}]`); });
            next += 1;
            rows.append(row);
            rows.lastElementChild.querySelector('input').focus();
        });
        rows.addEventListener('click', (event) => event.target.closest('.remove-row')?.parentElement.remove());
    });

    if (!canvas || typeof google === 'undefined') {
        return; // no key, or Google is down: the address is looked up when the location is saved
    }

    const typed = () => (lat.value && lng.value ? { lat: Number(lat.value.replace(',', '.')), lng: Number(lng.value.replace(',', '.')) } : null);
    const map = new google.maps.Map(canvas, { zoom: 14, center: typed() || { lat: 59.9139, lng: 10.7522 } });
    let marker = null;

    const place = (position) => {
        if (!marker) {
            marker = new google.maps.Marker({ map, position, draggable: true });
            marker.addListener('dragend', () => write(marker.getPosition()));
        }
        marker.setPosition(position);
        map.setCenter(position);
    };
    const write = (position) => {
        lat.value = position.lat().toFixed(6);
        lng.value = position.lng().toFixed(6);
        place(position);
    };
    const find = () => address.value.trim() && !typed() && new google.maps.Geocoder().geocode({ address: address.value }, (results, status) => {
        if (status === 'OK' && results[0] && !typed()) {
            write(results[0].geometry.location);
        }
    });

    typed() ? place(typed()) : find();
    map.addListener('click', (event) => write(event.latLng));
    address.addEventListener('blur', find);
    [lat, lng].forEach((input) => input.addEventListener('change', () => typed() && place(typed())));
}());
