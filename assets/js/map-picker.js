(function () {
    'use strict';

    var mapElement = document.getElementById('map-picker');
    if (!mapElement || typeof window.L === 'undefined') return;

    var latitudeInput = document.getElementById('latitud');
    var longitudeInput = document.getElementById('longitud');
    var output = document.getElementById('coordenadas-salida');
    var geolocateButton = document.querySelector('[data-geolocate]');

    var defaultLat = parseFloat(mapElement.getAttribute('data-center-lat')) || 19.9058;
    var defaultLng = parseFloat(mapElement.getAttribute('data-center-lng')) || -77.3210;
    var defaultZoom = parseInt(mapElement.getAttribute('data-zoom'), 10) || 15;

    var map = L.map(mapElement, {
        center: [defaultLat, defaultLng],
        zoom: defaultZoom,
        zoomControl: true,
        preferCanvas: true
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        maxNativeZoom: 19,
        updateWhenIdle: true,
        keepBuffer: 1,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'
    }).addTo(map);

    var marker = null;

    function readable(value) {
        return Number(value).toFixed(7);
    }

    function setLocation(lat, lng, recenter) {
        var latitude = Number(lat);
        var longitude = Number(lng);
        if (!isFinite(latitude) || !isFinite(longitude)) return;

        if (latitudeInput) latitudeInput.value = readable(latitude);
        if (longitudeInput) longitudeInput.value = readable(longitude);
        if (output) output.textContent = readable(latitude) + ', ' + readable(longitude);

        if (!marker) {
            marker = L.marker([latitude, longitude], { draggable: true }).addTo(map);
            marker.on('dragend', function () {
                var position = marker.getLatLng();
                setLocation(position.lat, position.lng, false);
            });
        } else {
            marker.setLatLng([latitude, longitude]);
        }

        if (recenter) map.setView([latitude, longitude], Math.max(map.getZoom(), 16));
    }

    map.on('click', function (event) {
        setLocation(event.latlng.lat, event.latlng.lng, false);
    });

    var initialLat = latitudeInput ? parseFloat(latitudeInput.value) : NaN;
    var initialLng = longitudeInput ? parseFloat(longitudeInput.value) : NaN;
    if (isFinite(initialLat) && isFinite(initialLng)) {
        setLocation(initialLat, initialLng, true);
    }

    if (geolocateButton) {
        geolocateButton.addEventListener('click', function () {
            if (!navigator.geolocation) {
                if (output) output.textContent = 'Este dispositivo no permite geolocalización. Toque el mapa.';
                return;
            }

            var previousLabel = geolocateButton.textContent;
            geolocateButton.disabled = true;
            geolocateButton.textContent = 'Buscando…';
            if (output) output.textContent = 'Obteniendo ubicación del dispositivo…';

            navigator.geolocation.getCurrentPosition(function (position) {
                setLocation(position.coords.latitude, position.coords.longitude, true);
                geolocateButton.disabled = false;
                geolocateButton.textContent = previousLabel;
            }, function () {
                if (output) output.textContent = 'No se pudo obtener la ubicación. Toque el mapa para seleccionarla.';
                geolocateButton.disabled = false;
                geolocateButton.textContent = previousLabel;
            }, {
                enableHighAccuracy: false,
                timeout: 12000,
                maximumAge: 60000
            });
        });
    }
})();
