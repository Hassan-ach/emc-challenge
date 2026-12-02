import { Application, Controller } from 'https://unpkg.com/@hotwired/stimulus@3.2.2/dist/stimulus.js';

class MapController extends Controller {
    static values = { geometry: Object, stops: Array };

    connect() {
        if (!window.L) {
            const script = document.createElement('script');
            script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
            script.integrity = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
            script.crossOrigin = '';
            script.onload = () => this.draw();
            document.head.appendChild(script);
            return;
        }
        this.draw();
    }

    draw(geometry = this.hasGeometryValue ? this.geometryValue : null, stops = this.hasStopsValue ? this.stopsValue : []) {
        if (!window.L || this.map) {
            if (this.map) {
                this.map.remove();
                this.map = null;
            }
        }
        if (!window.L) {
            return;
        }

        this.map = window.L.map(this.element);
        window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap',
        }).addTo(this.map);

        const bounds = [];
        if (geometry && geometry.coordinates) {
            const latlngs = geometry.coordinates.map((pair) => [pair[1], pair[0]]);
            window.L.polyline(latlngs, { color: '#0d6e68', weight: 4 }).addTo(this.map);
            latlngs.forEach((point) => bounds.push(point));
        }
        stops.forEach((stop) => {
            if (!stop.lat || !stop.lng) {
                return;
            }
            const point = [Number(stop.lat), Number(stop.lng)];
            window.L.marker(point).addTo(this.map).bindPopup(stop.name ?? '');
            bounds.push(point);
        });
        if (bounds.length > 0) {
            this.map.fitBounds(bounds, { padding: [24, 24] });
        } else {
            this.map.setView([31.8, -7.1], 6);
        }
    }
}

class PreviewController extends Controller {
    static targets = ['departure', 'arrival', 'intermediates', 'price', 'suggestion', 'status', 'map', 'holder'];
    static values = { url: String, csrf: String };

    connect() {
        this.element.addEventListener('change', () => this.refresh());
        this.refresh();
    }

    addStop(event) {
        event.preventDefault();
        const prototype = this.element.querySelector('[data-prototype]')?.getAttribute('data-prototype');
        if (!prototype) {
            return;
        }
        const wrap = document.createElement('div');
        wrap.innerHTML = prototype.replace(/__name__/g, String(Date.now()));
        this.intermediatesTarget.append(wrap);
    }

    async refresh() {
        const ids = this.cityIds();
        if (ids.length < 2) {
            return;
        }
        this.statusTarget.textContent = 'Calcul de l’itinéraire…';
        const response = await fetch(this.urlValue, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': this.csrfValue,
            },
            body: JSON.stringify({ cityIds: ids }),
        });
        if (!response.ok) {
            this.statusTarget.textContent = 'Aperçu indisponible pour cette chaîne.';
            return;
        }
        const payload = await response.json();
        this.suggestionTarget.textContent = `${payload.suggestedPrice} MAD`;
        if (this.priceTarget.value === '') {
            this.priceTarget.value = String(payload.suggestedPrice);
        }
        this.statusTarget.textContent = payload.estimated
            ? `Distance estimée : ${payload.totalKm} km`
            : `Distance routière : ${payload.totalKm} km`;
        const mapController = this.application.getControllerForElementAndIdentifier(this.mapTarget, 'map');
        if (mapController) {
            const stops = ids.map((id, index) => {
                const select = this.element.querySelector(`option[value="${id}"]`);
                return { name: select ? select.textContent : `Stop ${index}`, lat: null, lng: null };
            });
            mapController.draw(payload.geometry, []);
        }
    }

    cityIds() {
        const values = [
            this.departureTarget.value,
            ...Array.from(this.element.querySelectorAll('[data-preview-target="intermediates"] select')).map((el) => el.value),
            this.arrivalTarget.value,
        ];
        return values.filter((value) => value !== '');
    }
}

class FlashController extends Controller {
    connect() {
        window.setTimeout(() => this.element.remove(), 8000);
    }
}

const application = Application.start();
application.register('map', MapController);
application.register('preview', PreviewController);
application.register('flash', FlashController);
