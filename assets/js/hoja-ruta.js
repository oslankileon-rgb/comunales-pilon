(function () {
    'use strict';

    var dataElement = document.getElementById('route-data');
    if (!dataElement) return;

    var routeData;
    try {
        routeData = JSON.parse(dataElement.textContent);
    } catch (error) {
        return;
    }

    var points = Array.isArray(routeData.points) ? routeData.points : [];
    var userId = routeData.user_id || 'anon';
    var storageKey = 'comunales_pilon_route_queue_v2_' + userId;
    var map = null;
    var markers = new Map();
    var bounds = [];
    var toastTimer = null;
    var flushing = false;

    var statusMeta = {
        RECOGIDO: { label: 'Recogido', badge: 'badge-recogido', marker: 'marker-green' },
        SIN_BASURA: { label: 'Sin basura', badge: 'badge-sin_basura', marker: 'marker-orange' },
        PENDIENTE: { label: 'Pendiente', badge: 'badge-pendiente', marker: 'marker-orange' },
        INCIDENCIA: { label: 'Incidencia', badge: 'badge-incidencia', marker: 'marker-red' }
    };

    function metaFor(status) {
        return statusMeta[status] || statusMeta.PENDIENTE;
    }

    function escapeHtml(value) {
        var div = document.createElement('div');
        div.textContent = String(value);
        return div.innerHTML;
    }

    function toast(message, isError, duration) {
        var element = document.querySelector('[data-sync-toast]');
        if (!element) return;
        element.textContent = message;
        element.classList.toggle('is-error', Boolean(isError));
        element.hidden = false;
        if (toastTimer) window.clearTimeout(toastTimer);
        if (duration !== 0) {
            toastTimer = window.setTimeout(function () {
                element.hidden = true;
            }, duration || 4200);
        }
    }

    function readQueue() {
        try {
            var raw = window.localStorage.getItem(storageKey);
            var parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    }

    function writeQueue(queue) {
        try {
            window.localStorage.setItem(storageKey, JSON.stringify(queue));
            return true;
        } catch (error) {
            return false;
        }
    }

    function enqueue(item) {
        var queue = readQueue().filter(function (queued) {
            return String(queued.contrato_id) !== String(item.contrato_id);
        });
        queue.push(item);
        if (!writeQueue(queue)) {
            toast('No se pudo guardar la marcación en este dispositivo.', true, 6000);
        }
    }

    function removeQueued(contractId) {
        var queue = readQueue().filter(function (queued) {
            return String(queued.contrato_id) !== String(contractId);
        });
        writeQueue(queue);
    }

    function buildPopup(point) {
        var wrapper = document.createElement('div');
        wrapper.className = 'map-popup';

        var title = document.createElement('strong');
        title.textContent = point.address;
        wrapper.appendChild(title);

        var between = document.createElement('div');
        between.textContent = 'e/ ' + (point.between || '—');
        wrapper.appendChild(between);

        var client = document.createElement('div');
        client.textContent = point.client || '';
        wrapper.appendChild(client);

        var statusLine = document.createElement('div');
        statusLine.className = 'map-popup-status';
        var meta = metaFor(point.status);
        var badge = document.createElement('span');
        badge.className = 'badge ' + meta.badge;
        badge.textContent = meta.label;
        statusLine.appendChild(badge);
        if (point.marked_at) {
            var time = document.createElement('small');
            time.textContent = ' ' + point.marked_at;
            statusLine.appendChild(time);
        }
        wrapper.appendChild(statusLine);

        if (point.phone) {
            var phone = document.createElement('a');
            phone.href = 'tel:+53' + String(point.phone).replace(/\D+/g, '');
            phone.textContent = 'Llamar al ' + point.phone;
            wrapper.appendChild(phone);
        }

        return wrapper;
    }

    function markerIcon(point) {
        var meta = metaFor(point.status);
        var label = point.number ? escapeHtml(point.number) : '•';
        return L.divIcon({
            className: 'stop-marker-wrapper',
            html: '<div class="stop-marker ' + meta.marker + '"><span>' + label + '</span></div>',
            iconSize: [27, 27],
            iconAnchor: [13, 27],
            popupAnchor: [0, -25]
        });
    }

    function initializeMap() {
        var mapElement = document.getElementById('mapa-ruta');
        if (!mapElement || typeof window.L === 'undefined') return;

        var center = routeData.center || { lat: 19.9058, lng: -77.3210 };
        map = L.map(mapElement, {
            center: [center.lat, center.lng],
            zoom: 15,
            zoomControl: true,
            preferCanvas: true,
            updateWhenIdle: true
        });

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            maxNativeZoom: 19,
            updateWhenIdle: true,
            keepBuffer: 1,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'
        }).addTo(map);

        points.forEach(function (point) {
            if (!isFinite(Number(point.lat)) || !isFinite(Number(point.lng))) return;
            var latLng = [Number(point.lat), Number(point.lng)];
            bounds.push(latLng);

            var marker = L.marker(latLng, { icon: markerIcon(point), title: point.address });
            marker.bindPopup(buildPopup(point), { maxWidth: 270, minWidth: 200 });
            marker.addTo(map);
            markers.set(String(point.id), marker);
        });

        fitMap();
    }

    function fitMap() {
        if (!map) return;
        if (bounds.length === 0) return;
        if (bounds.length === 1) {
            map.setView(bounds[0], 16);
        } else {
            map.fitBounds(bounds, { padding: [28, 28], maxZoom: 17 });
        }
    }

    function updateMarker(point) {
        var marker = markers.get(String(point.id));
        if (!marker) return;
        marker.setIcon(markerIcon(point));
        marker.setPopupContent(buildPopup(point));
    }

    function updateSummary() {
        var cards = document.querySelectorAll('[data-stop-card]');
        var counts = { total: cards.length, recogido: 0, pendiente: 0, incidencia: 0 };

        cards.forEach(function (card) {
            var status = card.getAttribute('data-status') || 'PENDIENTE';
            if (status === 'RECOGIDO') {
                counts.recogido++;
            } else if (status === 'INCIDENCIA') {
                counts.incidencia++;
            } else {
                counts.pendiente++;
            }
        });

        Object.keys(counts).forEach(function (key) {
            var value = document.querySelector('[data-summary="' + key + '"] span');
            if (value) value.textContent = String(counts[key]);
        });
    }

    function updateCard(contractId, status, timeLabel) {
        var card = document.querySelector('[data-stop-card][data-contract-id="' + String(contractId) + '"]');
        if (!card || !statusMeta[status]) return;

        var meta = metaFor(status);
        card.setAttribute('data-status', status);
        card.classList.toggle('is-recogido', status === 'RECOGIDO');
        card.classList.toggle('is-incidencia', status === 'INCIDENCIA');
        card.classList.toggle('is-pendiente', status === 'PENDIENTE' || status === 'SIN_BASURA');

        var statusContainer = card.querySelector('[data-stop-status]');
        if (statusContainer) {
            var badge = document.createElement('span');
            badge.className = 'badge ' + meta.badge;
            badge.textContent = meta.label;
            statusContainer.replaceChildren(badge);
        }

        card.querySelectorAll('.btn-mark').forEach(function (button) {
            button.classList.toggle('is-active', button.value === status);
        });

        var timeElement = card.querySelector('[data-mark-time]');
        if (timeElement && timeLabel) timeElement.textContent = timeLabel;

        var point = points.find(function (item) {
            return String(item.id) === String(contractId);
        });
        if (point) {
            point.status = status;
            var localTime = new Date().toLocaleTimeString('es-CU', { hour: 'numeric', minute: '2-digit' });
            point.marked_at = status === 'PENDIENTE' ? null : localTime;
            updateMarker(point);
        }

        updateSummary();
    }

    function applyQueuedOnLoad() {
        var queue = readQueue();
        if (!queue.length) return;
        queue.forEach(function (item) {
            if (!item || !item.contrato_id || !item.estado) return;
            updateCard(item.contrato_id, item.estado, 'Guardado en el teléfono · sin sincronizar');
        });
        toast(queue.length + ' marcación(es) guardada(s) en el teléfono. Se sincronizarán al recuperar la señal.', false, 6500);
    }

    async function sendMark(item) {
        var body = new URLSearchParams();
        body.set('_csrf', item.csrf || '');
        body.set('contrato_id', String(item.contrato_id));
        body.set('estado', item.estado);
        if (item.observaciones) body.set('observaciones', item.observaciones);

        var response;
        try {
            response = await fetch(item.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
                },
                body: body.toString()
            });
        } catch (error) {
            var networkError = new Error('Sin conexión con el servidor.');
            networkError.network = true;
            throw networkError;
        }

        var payload = null;
        try {
            payload = await response.json();
        } catch (error) {
            payload = null;
        }

        if (!response.ok || !payload || !payload.ok) {
            var requestError = new Error(payload && payload.message ? payload.message : 'No se pudo guardar la marcación.');
            requestError.status = response.status;
            requestError.network = false;
            throw requestError;
        }

        return payload;
    }

    async function flushQueue() {
        if (flushing || !navigator.onLine) return;
        var queue = readQueue();
        if (!queue.length) return;

        var validQueue = queue.filter(function (item) {
            return item && item.action && item.contrato_id && item.estado;
        });
        if (validQueue.length !== queue.length) {
            writeQueue(validQueue);
            queue = validQueue;
            if (!queue.length) return;
        }

        flushing = true;
        var synced = 0;
        toast('Sincronizando marcaciones guardadas…', false, 0);

        for (var index = 0; index < queue.length; index++) {
            var item = queue[index];

            try {
                var payload = await sendMark(item);
                removeQueued(item.contrato_id);
                updateCard(item.contrato_id, payload.estado, payload.marcado_label);
                synced++;
            } catch (error) {
                if (error.network) {
                    toast('Sigue sin conexión. Las marcas permanecen guardadas en el teléfono.', true, 5500);
                    flushing = false;
                    return;
                }

                if (error.status === 401 || error.status === 419) {
                    toast('La sesión expiró. Inicie sesión de nuevo para sincronizar las marcas guardadas.', true, 7000);
                    flushing = false;
                    return;
                }

                // Errores de validación o de ruta: no tiene sentido reintentar en bucle.
                removeQueued(item.contrato_id);
                toast(error.message || 'Una marcación no pudo sincronizarse.', true, 6500);
            }
        }

        flushing = false;
        if (synced > 0) {
            toast(synced + ' marcación(es) sincronizada(s) correctamente.', false, 4000);
        }
    }

    /* Estado inicial de las tarjetas */
    points.forEach(function (point) {
        var card = document.querySelector('[data-stop-card][data-contract-id="' + String(point.id) + '"]');
        if (card) card.setAttribute('data-status', point.status || 'PENDIENTE');
    });
    updateSummary();

    initializeMap();

    var recenterButton = document.querySelector('[data-map-recenter]');
    if (recenterButton) recenterButton.addEventListener('click', fitMap);

    document.querySelectorAll('form[data-mark-form]').forEach(function (form) {
        form.addEventListener('submit', async function (event) {
            var submitter = event.submitter;
            if (!submitter || !submitter.value || !statusMeta[submitter.value]) return;

            event.preventDefault();
            var contractId = form.getAttribute('data-contract-id') || form.querySelector('[name="contrato_id"]').value;
            var csrfInput = form.querySelector('[name="_csrf"]');
            var item = {
                action: form.action,
                contrato_id: contractId,
                estado: submitter.value,
                csrf: csrfInput ? csrfInput.value : '',
                observaciones: '',
                queued_at: Date.now()
            };

            if (!navigator.onLine) {
                enqueue(item);
                updateCard(contractId, item.estado, 'Guardado en el teléfono · sin sincronizar');
                toast('Sin conexión: la marcación quedó guardada y se enviará al recuperar la señal.', false, 5000);
                return;
            }

            removeQueued(contractId);
            form.classList.add('is-submitting');
            form.setAttribute('aria-busy', 'true');

            try {
                var payload = await sendMark(item);
                updateCard(contractId, payload.estado, payload.marcado_label);
                toast(payload.message || 'Parada actualizada.', false, 2800);
            } catch (error) {
                if (error.network) {
                    enqueue(item);
                    updateCard(contractId, item.estado, 'Guardado en el teléfono · sin sincronizar');
                    toast('No se pudo contactar al servidor. La marcación quedó guardada en el teléfono.', true, 5500);
                } else {
                    toast(error.message || 'No se pudo guardar la marcación.', true, 5500);
                }
            } finally {
                form.classList.remove('is-submitting');
                form.removeAttribute('aria-busy');
            }
        });
    });

    window.addEventListener('online', function () {
        toast('Conexión recuperada. Sincronizando…', false, 2500);
        flushQueue();
    });

    window.addEventListener('offline', function () {
        toast('Sin conexión. Las marcaciones se guardarán en el teléfono.', true, 5000);
    });

    applyQueuedOnLoad();
    if (navigator.onLine) {
        window.setTimeout(flushQueue, 600);
    }
})();
