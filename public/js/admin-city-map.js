(function () {
    function findInput(form, suffix) {
        return form.querySelector('input[name$="[' + suffix + ']"]');
    }

    function resolveEntityForm(root) {
        const parent = root.parentElement;
        if (parent) {
            const cityForm = parent.querySelector('form.ea-new-form, form.ea-edit-form, form[name="City"]');
            if (cityForm) {
                return cityForm;
            }
        }

        return document.querySelector('form.ea-new-form, form.ea-edit-form, form#new-City-form, form[id^="edit-City-form"]');
    }

    function parseCoord(value) {
        const parsed = Number(value);
        if (Number.isNaN(parsed)) {
            return null;
        }

        return parsed;
    }

    function formatCoord(value) {
        return Number(value).toFixed(6);
    }

    function signalField(input) {
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function whenLeafletReady(callback) {
        if (window.L) {
            callback();
            return;
        }
        let attempts = 0;
        const timer = window.setInterval(() => {
            attempts += 1;
            if (window.L || attempts > 40) {
                window.clearInterval(timer);
                if (window.L) {
                    callback();
                }
            }
        }, 50);
    }

    function initCityMap(root) {
        const searchUrl = root.getAttribute('data-city-map-search-url');
        const reverseUrl = root.getAttribute('data-city-map-reverse-url');
        const resolveUrl = root.getAttribute('data-city-map-resolve-url');
        const minLength = Number(root.getAttribute('data-city-map-min') || '3');
        const defaultLat = parseCoord(root.getAttribute('data-city-map-default-lat') || '30.427753');
        const defaultLng = parseCoord(root.getAttribute('data-city-map-default-lng') || '-9.598107');
        const defaultZoom = Number(root.getAttribute('data-city-map-default-zoom') || '11');
        const searchInput = root.querySelector('.city-map-search');
        const canvas = root.querySelector('[data-city-map-canvas]');
        const list = root.querySelector('[data-city-map-results]');
        const status = root.querySelector('[data-city-map-status]');
        if (!searchUrl || !reverseUrl || !searchInput || !canvas || !list || defaultLat === null || defaultLng === null) {
            return;
        }

        const msgSearching = root.getAttribute('data-city-map-msg-searching') || '';
        const msgEmpty = root.getAttribute('data-city-map-msg-empty') || '';
        const msgPin = root.getAttribute('data-city-map-msg-pin') || '';

        let debounceTimer = null;
        let reverseTimer = null;
        let searchController = null;
        let reverseController = null;
        let resolveController = null;
        let marker = null;
        let accuracyDot = null;
        let map = null;

        whenLeafletReady(() => {
            const initialLat = parseCoord(root.getAttribute('data-city-map-initial-lat'));
            const initialLng = parseCoord(root.getAttribute('data-city-map-initial-lng'));
            map = window.L.map(canvas, { scrollWheelZoom: true });
            window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap',
            }).addTo(map);

            function formFields() {
                const form = resolveEntityForm(root);
                if (!form) {
                    return null;
                }

                return {
                    form,
                    nameInput: findInput(form, 'name'),
                    regionInput: findInput(form, 'region'),
                    latitudeInput: findInput(form, 'latitude'),
                    longitudeInput: findInput(form, 'longitude'),
                };
            }

            function writeCoordinateStrings(latText, lngText) {
                const fields = formFields();
                if (!fields) {
                    return;
                }
                if (fields.latitudeInput) {
                    fields.latitudeInput.value = latText;
                    signalField(fields.latitudeInput);
                }
                if (fields.longitudeInput) {
                    fields.longitudeInput.value = lngText;
                    signalField(fields.longitudeInput);
                }
            }

            function writeCoordinates(lat, lng) {
                writeCoordinateStrings(formatCoord(lat), formatCoord(lng));
            }

            function writeTextMetadata(name, region) {
                const fields = formFields();
                if (!fields) {
                    return;
                }
                if (fields.nameInput && typeof name === 'string' && name !== '') {
                    fields.nameInput.value = name;
                    signalField(fields.nameInput);
                }
                if (fields.regionInput && typeof region === 'string' && region !== '') {
                    fields.regionInput.value = region;
                    signalField(fields.regionInput);
                }
            }

            function updateMapPosition(lat, lng, fly, zoomLevel) {
                const point = [lat, lng];
                if (marker) {
                    marker.setLatLng(point);
                } else {
                    marker = window.L.marker(point, {
                        draggable: true,
                        autoPan: true,
                    }).addTo(map);
                    marker.on('dragend', () => {
                        const position = marker.getLatLng();
                        placePin(position.lat, position.lng, false);
                    });
                }
                if (accuracyDot) {
                    accuracyDot.setLatLng(point);
                } else {
                    accuracyDot = window.L.circleMarker(point, {
                        radius: 7,
                        weight: 2,
                        color: '#1d4ed8',
                        fillColor: '#60a5fa',
                        fillOpacity: 0.95,
                    }).addTo(map);
                }
                if (fly) {
                    map.setView(point, zoomLevel);
                }
                window.setTimeout(() => map.invalidateSize(), 60);
            }

            function commitPlace(lat, lng, meta, fly) {
                const latText = typeof meta.latitude === 'string' ? meta.latitude : formatCoord(lat);
                const lngText = typeof meta.longitude === 'string' ? meta.longitude : formatCoord(lng);
                writeTextMetadata(meta.name || '', meta.region || '');
                writeCoordinateStrings(latText, lngText);
                const mapLat = parseCoord(latText);
                const mapLng = parseCoord(lngText);
                if (mapLat !== null && mapLng !== null) {
                    updateMapPosition(mapLat, mapLng, fly, 14);
                }
                if (status) {
                    status.textContent = msgPin;
                }
            }

            function placePin(lat, lng, fly) {
                writeCoordinates(lat, lng);
                updateMapPosition(lat, lng, fly, Math.max(map.getZoom(), 14));
                applyReverse(lat, lng);
            }

            function applySelection(item) {
                clearResults();
                if (status) {
                    status.textContent = msgSearching;
                }

                const finish = (resolved) => {
                    const target = resolved || item;
                    const lat = parseCoord(target.latitude);
                    const lng = parseCoord(target.longitude);
                    if (lat === null || lng === null) {
                        if (status) {
                            status.textContent = msgEmpty;
                        }
                        return;
                    }
                    commitPlace(lat, lng, target, true);
                };

                if (item.osm_key && resolveUrl) {
                    if (resolveController) {
                        resolveController.abort();
                    }
                    resolveController = new AbortController();
                    const url =
                        resolveUrl +
                        (resolveUrl.indexOf('?') >= 0 ? '&' : '?') +
                        'osm=' +
                        encodeURIComponent(item.osm_key);
                    fetch(url, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: resolveController.signal,
                    })
                        .then((response) => (response.ok ? response.json() : { result: null }))
                        .then((payload) => finish(payload.result || item))
                        .catch(() => finish(item));
                    return;
                }

                finish(item);
            }

            function clearResults() {
                list.innerHTML = '';
                list.hidden = true;
            }

            function renderResults(items) {
                list.innerHTML = '';
                if (!items.length) {
                    list.hidden = true;
                    if (status) {
                        status.textContent = msgEmpty;
                    }
                    return;
                }
                items.forEach((item) => {
                    const li = document.createElement('li');
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'city-map-result';
                    button.textContent = item.label;
                    button.addEventListener('click', () => applySelection(item));
                    li.appendChild(button);
                    list.appendChild(li);
                });
                list.hidden = false;
            }

            function search(query) {
                if (searchController) {
                    searchController.abort();
                }
                searchController = new AbortController();
                if (status) {
                    status.textContent = msgSearching;
                }
                const url = searchUrl + (searchUrl.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(query);
                fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: searchController.signal,
                })
                    .then((response) => (response.ok ? response.json() : { results: [] }))
                    .then((payload) => renderResults(payload.results || []))
                    .catch(() => {
                        clearResults();
                        if (status) {
                            status.textContent = msgEmpty;
                        }
                    });
            }

            function applyReverse(lat, lng) {
                clearTimeout(reverseTimer);
                reverseTimer = window.setTimeout(() => {
                    if (reverseController) {
                        reverseController.abort();
                    }
                    reverseController = new AbortController();
                    const url =
                        reverseUrl +
                        (reverseUrl.indexOf('?') >= 0 ? '&' : '?') +
                        'lat=' +
                        encodeURIComponent(formatCoord(lat)) +
                        '&lon=' +
                        encodeURIComponent(formatCoord(lng));
                    fetch(url, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: reverseController.signal,
                    })
                        .then((response) => (response.ok ? response.json() : { result: null }))
                        .then((payload) => {
                            if (payload.result) {
                                writeTextMetadata(payload.result.name || '', payload.result.region || '');
                            }
                            writeCoordinates(lat, lng);
                            if (status) {
                                status.textContent = msgPin;
                            }
                        })
                        .catch(() => {
                            if (status) {
                                status.textContent = msgPin;
                            }
                        });
                }, 400);
            }

            if (initialLat !== null && initialLng !== null) {
                map.setView([initialLat, initialLng], 12);
                commitPlace(initialLat, initialLng, { latitude: formatCoord(initialLat), longitude: formatCoord(initialLng) }, false);
            } else {
                map.setView([defaultLat, defaultLng], defaultZoom);
                updateMapPosition(defaultLat, defaultLng, false, defaultZoom);
            }

            searchInput.addEventListener('input', () => {
                const query = searchInput.value.trim();
                clearTimeout(debounceTimer);
                if (query.length < minLength) {
                    clearResults();
                    if (status) {
                        status.textContent = msgPin;
                    }
                    return;
                }
                debounceTimer = window.setTimeout(() => search(query), 450);
            });

            map.on('click', (event) => {
                placePin(event.latlng.lat, event.latlng.lng, false);
            });

            document.addEventListener('click', (event) => {
                if (!root.contains(event.target)) {
                    clearResults();
                }
            });

            window.setTimeout(() => map.invalidateSize(), 120);
            window.setTimeout(() => map.invalidateSize(), 500);
        });
    }

    function boot() {
        document.querySelectorAll('[data-city-map]').forEach(initCityMap);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();