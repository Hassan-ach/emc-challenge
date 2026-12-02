(function () {
    function i18n(name) {
        return document.documentElement.getAttribute('data-i18n-' + name) || '';
    }

    function parseJson(value) {
        if (value === null || value === undefined || value === '' || value === 'null') {
            return null;
        }
        try {
            return JSON.parse(value);
        } catch (error) {
            return null;
        }
    }

    function latLngsFromGeometry(geometry) {
        if (!geometry || !geometry.coordinates) {
            return [];
        }
        let pairs = geometry.coordinates;
        if (geometry.type === 'MultiLineString' || geometry.type === 'Polygon') {
            pairs = pairs[0] || [];
        }
        if (geometry.type === 'Feature' && geometry.geometry) {
            return latLngsFromGeometry(geometry.geometry);
        }
        return pairs
            .filter((pair) => Array.isArray(pair) && pair.length >= 2)
            .map((pair) => [Number(pair[1]), Number(pair[0])]);
    }

    function drawMap(element) {
        if (!window.L || element.dataset.mapReady === '1') {
            return;
        }
        if (element.offsetHeight < 80) {
            element.style.height = '320px';
        }

        const geometry = parseJson(element.getAttribute('data-map-geometry-value'));
        const stops = parseJson(element.getAttribute('data-map-stops-value')) || [];
        const map = window.L.map(element, { scrollWheelZoom: false });
        window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 18,
            attribution: '&copy; OpenStreetMap',
        }).addTo(map);

        const bounds = [];
        const line = latLngsFromGeometry(geometry);
        if (line.length > 0) {
            window.L.polyline(line, { color: '#2563eb', weight: 5, opacity: 0.9 }).addTo(map);
            line.forEach((point) => bounds.push(point));
        }
        stops.forEach((stop) => {
            const lat = Number(stop.lat);
            const lng = Number(stop.lng);
            if (Number.isNaN(lat) || Number.isNaN(lng)) {
                return;
            }
            const point = [lat, lng];
            window.L.circleMarker(point, {
                radius: 8,
                color: '#0f172a',
                weight: 2,
                fillColor: '#38bdf8',
                fillOpacity: 1,
            }).addTo(map).bindPopup(stop.name || '');
            bounds.push(point);
        });

        if (bounds.length > 0) {
            map.fitBounds(bounds, { padding: [28, 28] });
        } else {
            map.setView([31.8, -7.1], 6);
        }

        element._leafletMap = map;
        element.dataset.mapReady = '1';
        window.setTimeout(() => map.invalidateSize(), 80);
        window.setTimeout(() => map.invalidateSize(), 400);
    }

    function redrawMap(element, geometry, stops) {
        if (element._leafletMap) {
            element._leafletMap.remove();
            element._leafletMap = null;
            element.dataset.mapReady = '0';
        }
        if (geometry) {
            element.setAttribute('data-map-geometry-value', JSON.stringify(geometry));
        }
        if (stops) {
            element.setAttribute('data-map-stops-value', JSON.stringify(stops));
        }
        drawMap(element);
    }

    function initMaps() {
        document.querySelectorAll('[data-controller="map"]').forEach(drawMap);
    }

    function cityIdsFromPreview(form) {
        const departure = form.querySelector('[data-preview-target="departure"]');
        const arrival = form.querySelector('[data-preview-target="arrival"]');
        const intermediate = form.querySelector('[data-preview-target="intermediates"]');
        const values = [
            departure ? departure.value : '',
            ...Array.from(intermediate ? intermediate.querySelectorAll('select') : []).map((el) => el.value),
            arrival ? arrival.value : '',
        ];

        return values.filter((value) => value !== '');
    }

    async function refreshPreview(form) {
        const ids = cityIdsFromPreview(form);
        const status = form.parentElement.parentElement.querySelector('[data-preview-target="status"]')
            || document.querySelector('[data-preview-target="status"]');
        const suggestion = form.querySelector('[data-preview-target="suggestion"]')
            || document.querySelector('[data-preview-target="suggestion"]');
        const price = form.querySelector('[data-preview-target="price"]');
        const map = document.querySelector('[data-preview-target="map"]');
        if (ids.length < 2) {
            return;
        }
        if (status) {
            status.textContent = i18n('preview-loading');
        }
        const response = await fetch(form.getAttribute('data-preview-url-value'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': form.getAttribute('data-preview-csrf-value') || '',
            },
            body: JSON.stringify({ cityIds: ids }),
        });
        if (!response.ok) {
            if (status) {
                status.textContent = i18n('preview-unavailable');
            }
            return;
        }
        const payload = await response.json();
        if (suggestion) {
            suggestion.textContent = payload.suggestedPrice + ' MAD';
        }
        if (price && price.value === '') {
            price.value = String(payload.suggestedPrice);
        }
        if (status) {
            status.textContent = (payload.estimated
                ? i18n('preview-estimated')
                : i18n('preview-road')
            ).replace('%km%', String(payload.totalKm));
        }
        if (map) {
            redrawMap(map, payload.geometry, []);
        }
    }

    function addStop(form) {
        const holder = form.querySelector('[data-prototype]');
        const list = form.querySelector('[data-preview-target="intermediates"]');
        if (!holder || !list) {
            return;
        }
        const prototype = holder.getAttribute('data-prototype');
        if (!prototype) {
            return;
        }
        const wrap = document.createElement('div');
        wrap.innerHTML = prototype.replace(/__name__/g, String(Date.now()));
        list.append(wrap);
    }

    function initPreview() {
        const form = document.querySelector('[data-controller="preview"]');
        if (!form) {
            return;
        }
        form.addEventListener('change', () => refreshPreview(form));
        const addButton = form.querySelector('[data-action="preview#addStop"]');
        if (addButton) {
            addButton.addEventListener('click', (event) => {
                event.preventDefault();
                addStop(form);
            });
        }
        refreshPreview(form);
    }

    function initFlashes() {
        document.querySelectorAll('[data-flash]').forEach((el) => {
            window.setTimeout(() => el.remove(), 8000);
        });
    }

    function formatMad(cents) {
        const locale =
            document.documentElement.lang === 'ar'
                ? 'ar-MA'
                : document.documentElement.lang === 'en'
                  ? 'en-US'
                  : 'fr-FR';
        const amount = cents / 100;
        return new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount) + ' MAD';
    }

    function initQtySteppers() {
        document.querySelectorAll('[data-qty-stepper]').forEach((root) => {
            const input = root.querySelector('input');
            if (!input) {
                return;
            }
            const readBounds = () => ({
                min: Number(root.dataset.qtyMin || 1),
                max: Number(root.dataset.qtyMax || 4),
            });
            const apply = (delta) => {
                const bounds = readBounds();
                const current = Number(input.value || bounds.min);
                const next = Math.min(bounds.max, Math.max(bounds.min, current + delta));
                input.value = String(next);
                input.dispatchEvent(new Event('input', { bubbles: true }));
            };
            root.querySelector('[data-qty-minus]')?.addEventListener('click', () => apply(-1));
            root.querySelector('[data-qty-plus]')?.addEventListener('click', () => apply(1));
        });
    }

    function portionPriceCents(panel, from, to) {
        if (from >= to) {
            return 0;
        }
        let total = 0;
        for (let position = from; position < to; position += 1) {
            total += Number(panel.legCents[position] || 0);
        }
        return total;
    }

    function seatsAvailable(panel, from, to) {
        if (from >= to) {
            return 0;
        }
        let peak = 0;
        for (let segment = from; segment < to; segment += 1) {
            const used = Number(panel.segmentUsed[segment] || 0);
            peak = Math.max(peak, used);
        }
        return Math.max(0, panel.seatsOffered - peak);
    }

    function replaceSelectOptions(select, entries, preferred) {
        const previous = Number(select.value);
        select.replaceChildren();
        entries.forEach((entry) => {
            const option = document.createElement('option');
            option.value = String(entry.position);
            option.textContent = entry.name;
            select.appendChild(option);
        });
        const chosen = entries.some((entry) => entry.position === preferred)
            ? preferred
            : entries.some((entry) => entry.position === previous)
              ? previous
              : entries[0]?.position;
        if (chosen !== undefined) {
            select.value = String(chosen);
        }
    }

    function syncBookingStops(catalog, fromSelect, toSelect) {
        let from = Number(fromSelect.value);
        let to = Number(toSelect.value);
        if (Number.isNaN(from) || Number.isNaN(to)) {
            return;
        }
        if (from >= to) {
            if (fromSelect === document.activeElement) {
                const dropoff = catalog.filter((stop) => stop.position > from);
                if (dropoff.length > 0) {
                    to = dropoff[0].position;
                    toSelect.value = String(to);
                }
            } else {
                const boarding = catalog.filter((stop) => stop.position < to);
                if (boarding.length > 0) {
                    from = boarding[boarding.length - 1].position;
                    fromSelect.value = String(from);
                }
            }
        }
        const boarding = catalog.filter((stop) => stop.position < to);
        const dropoff = catalog.filter((stop) => stop.position > from);
        replaceSelectOptions(fromSelect, boarding, from);
        replaceSelectOptions(toSelect, dropoff, to);
    }

    function initBookingQuotes() {
        document.querySelectorAll('[data-booking-panel]').forEach((form) => {
            const panel = parseJson(form.getAttribute('data-booking-panel'));
            const catalog = parseJson(form.getAttribute('data-stop-catalog')) || [];
            if (!panel) {
                return;
            }
            const fromSelect = form.querySelector('[name$="[fromPosition]"]');
            const toSelect = form.querySelector('[name$="[toPosition]"]');
            const seatsInput = form.querySelector('[name$="[seats]"]');
            const seatsLeftEl = form.querySelector('[data-booking-seats-left]');
            const unitPriceEl = form.querySelector('[data-booking-unit-price]');
            const totalPriceEl = form.querySelector('[data-booking-total-price]');
            const submitButton = form.querySelector('[data-booking-submit]');
            const stepper = form.querySelector('[data-qty-stepper]');
            if (!fromSelect || !toSelect || !seatsInput) {
                return;
            }

            const refresh = () => {
                if (catalog.length > 0) {
                    syncBookingStops(catalog, fromSelect, toSelect);
                }
                const from = Number(fromSelect.value);
                const to = Number(toSelect.value);
                const portionValid = from < to;
                const unitCents = portionPriceCents(panel, from, to);
                const available = seatsAvailable(panel, from, to);
                const maxSeats = Math.min(4, Math.max(1, available || 1));
                let seats = Number(seatsInput.value || 1);
                if (stepper) {
                    stepper.dataset.qtyMax = String(maxSeats);
                    if (available === 0) {
                        stepper.dataset.qtyMax = '1';
                    }
                }
                seats = Math.min(maxSeats, Math.max(1, seats));
                seatsInput.value = String(seats);
                seatsInput.max = String(maxSeats);

                if (seatsLeftEl) {
                    seatsLeftEl.textContent = String(available);
                }
                if (unitPriceEl) {
                    unitPriceEl.textContent = portionValid ? formatMad(unitCents) : '—';
                }
                if (totalPriceEl) {
                    totalPriceEl.textContent = portionValid && available > 0 ? formatMad(unitCents * seats) : '—';
                }
                if (submitButton) {
                    submitButton.disabled = !portionValid || available < 1;
                }
            };

            fromSelect.addEventListener('change', refresh);
            toSelect.addEventListener('change', refresh);
            seatsInput.addEventListener('input', refresh);
            refresh();
        });
    }

    function boot() {
        initMaps();
        initPreview();
        initFlashes();
        initQtySteppers();
        initBookingQuotes();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
    window.addEventListener('load', initMaps);
})();
