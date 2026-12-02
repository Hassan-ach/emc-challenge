(function () {
    function findInput(form, suffix) {
        return form.querySelector('input[name$="[' + suffix + ']"]');
    }

    function initCitySearch(root) {
        const url = root.getAttribute('data-city-search-url');
        const minLength = Number(root.getAttribute('data-city-search-min') || '3');
        const input = root.querySelector('.city-search-input');
        const list = root.querySelector('[data-city-search-results]');
        const form = root.closest('form');
        if (!url || !input || !list || !form) {
            return;
        }

        const nameInput = findInput(form, 'name');
        const regionInput = findInput(form, 'region');
        const latitudeInput = findInput(form, 'latitude');
        const longitudeInput = findInput(form, 'longitude');
        let debounceTimer = null;
        let controller = null;

        function clearResults() {
            list.innerHTML = '';
            list.hidden = true;
        }

        function fillFields(item) {
            if (nameInput) {
                nameInput.value = item.name || '';
            }
            if (regionInput) {
                regionInput.value = item.region || '';
            }
            if (latitudeInput) {
                latitudeInput.value = item.latitude || '';
            }
            if (longitudeInput) {
                longitudeInput.value = item.longitude || '';
            }
            input.value = item.label || item.name || '';
            clearResults();
        }

        function renderResults(items) {
            list.innerHTML = '';
            if (!items.length) {
                list.hidden = true;
                return;
            }
            items.forEach((item) => {
                const li = document.createElement('li');
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'city-search-result';
                button.textContent = item.label;
                button.addEventListener('click', () => fillFields(item));
                li.appendChild(button);
                list.appendChild(li);
            });
            list.hidden = false;
        }

        function search(query) {
            if (controller) {
                controller.abort();
            }
            controller = new AbortController();
            const searchUrl = url + (url.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(query);
            fetch(searchUrl, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((response) => (response.ok ? response.json() : { results: [] }))
                .then((payload) => renderResults(payload.results || []))
                .catch(() => clearResults());
        }

        input.addEventListener('input', () => {
            const query = input.value.trim();
            clearTimeout(debounceTimer);
            if (query.length < minLength) {
                clearResults();
                return;
            }
            debounceTimer = window.setTimeout(() => search(query), 400);
        });

        document.addEventListener('click', (event) => {
            if (!root.contains(event.target)) {
                clearResults();
            }
        });
    }

    document.querySelectorAll('[data-city-search]').forEach(initCitySearch);
})();