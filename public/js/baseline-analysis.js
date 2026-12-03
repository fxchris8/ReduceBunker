(function () {
    'use strict';

    function adoptChildren(target, source) {
        if (!target || !source) {
            return;
        }
        const nodes = Array.from(source.childNodes).map((node) => document.adoptNode(node));
        target.replaceChildren(...nodes);
    }

    function initIndexPage() {
        const pageEl = document.getElementById('baseline-analysis-page');
        if (!pageEl) {
            return;
        }

        const indexUrl = pageEl.dataset.indexUrl || '';
        let debounceTimer = null;

        function getParams(page) {
            const params = new URLSearchParams();
            const searchInput = document.getElementById('searchInput');
            if (searchInput && searchInput.value) {
                params.set('search', searchInput.value);
            }
            const perPageSelect = document.querySelector('select[name="per_page"]');
            if (perPageSelect && perPageSelect.value) {
                params.set('per_page', perPageSelect.value);
            }
            const densityInput = document.getElementById('density');
            if (densityInput && densityInput.value) {
                params.set('density', densityInput.value);
            }
            if (page) {
                params.set('page', page);
            }
            return params;
        }

        function fetchTable(page) {
            const params = getParams(page);
            const url = `${indexUrl}?${params.toString()}`;
            const tableWrapper = document.getElementById('tableWrapper');

            if (tableWrapper) {
                tableWrapper.style.opacity = '0.4';
            }

            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then((res) => res.text())
                .then((html) => {
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const newTable = doc.getElementById('tableWrapper');
                    if (newTable && tableWrapper) {
                        adoptChildren(tableWrapper, newTable);
                        tableWrapper.style.opacity = '1';
                    }

                    adoptChildren(document.getElementById('dataInfo'), doc.getElementById('dataInfo'));
                    window.history.replaceState(null, '', url);
                })
                .catch((err) => {
                    console.error('Fetch error:', err);
                    if (tableWrapper) {
                        tableWrapper.style.opacity = '1';
                    }
                });
        }

        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => fetchTable(), 350);
            });
        }

        const densityInput = document.getElementById('density');
        if (densityInput) {
            densityInput.addEventListener('input', () => {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => fetchTable(), 350);
            });
        }

        const perPageSelect = document.querySelector('select[name="per_page"]');
        if (perPageSelect) {
            perPageSelect.addEventListener('change', () => fetchTable());
        }

        document.addEventListener('click', (e) => {
            const link = e.target.closest('#paginationWrapper a');
            if (!link) {
                return;
            }
            e.preventDefault();
            const page = new URL(link.href).searchParams.get('page');
            if (page) {
                fetchTable(page);
            }
        });
    }

    function initDetailPage() {
        const pageEl = document.getElementById('baseline-analysis-detail-page');
        if (!pageEl) {
            return;
        }

        const detailUrlTemplate = pageEl.dataset.detailUrlTemplate || '';
        const selectedVessel = pageEl.dataset.selectedVessel || '';

        const vesselSelect = document.getElementById('vessel');
        const densityInput = document.getElementById('density');
        const powerInput = document.getElementById('power_kw');
        const steamTimeInput = document.getElementById('steam_time');

        function navigateDetail(vessel, includeParams) {
            const baseUrl = detailUrlTemplate.replace('__VESSEL__', encodeURIComponent(vessel));
            const params = new URLSearchParams();
            if (densityInput) {
                params.set('density', densityInput.value);
            }
            if (includeParams) {
                if (powerInput) {
                    params.set('power_kw', powerInput.value);
                }
                if (steamTimeInput) {
                    params.set('steam_time', steamTimeInput.value);
                }
            }
            window.location.href = `${baseUrl}?${params.toString()}`;
        }

        if (vesselSelect) {
            vesselSelect.addEventListener('change', () => {
                navigateDetail(vesselSelect.value, false);
            });
        }

        [densityInput, powerInput, steamTimeInput].forEach((input) => {
            if (input) {
                input.addEventListener('change', () => {
                    navigateDetail(selectedVessel, true);
                });
            }
        });

        const configEl = document.getElementById('baseline-detail-config');
        if (!configEl || typeof window.Chart !== 'function') {
            return;
        }

        let config = null;
        try {
            config = JSON.parse(configEl.textContent || '{}');
        } catch (err) {
            console.error('Error parsing baseline detail config', err);
            return;
        }

        function toFiniteNumber(value) {
            if (value === null || value === undefined || value === '') {
                return undefined;
            }
            const parsed = Number(value);
            return Number.isFinite(parsed) ? parsed : undefined;
        }

        function formatAxisTick(value) {
            const parsed = Number(value);
            if (!Number.isFinite(parsed)) {
                return value;
            }
            return parsed.toLocaleString('en-US', { maximumFractionDigits: 2 });
        }

        const bhpCanvas = document.getElementById('grafikKurvaBHP');
        if (bhpCanvas && config.bhp && Array.isArray(config.bhp.data) && config.bhp.data.length > 0) {
            new window.Chart(bhpCanvas.getContext('2d'), {
                type: 'line',
                data: {
                    datasets: [
                        {
                            label: config.bhp.label,
                            data: config.bhp.data,
                            borderColor: 'rgba(255, 99, 132, 1)',
                            backgroundColor: 'rgba(255, 99, 132, 0.2)',
                            fill: false,
                            tension: 0.1,
                            pointRadius: 0,
                        },
                    ],
                },
                options: {
                    scales: {
                        x: {
                            min: toFiniteNumber(config.bhp.xMin),
                            max: toFiniteNumber(config.bhp.xMax),
                            type: 'linear',
                            ticks: { callback: formatAxisTick },
                            title: { display: true, text: 'BHP' },
                        },
                        y: {
                            min: toFiniteNumber(config.bhp.yMin),
                            max: toFiniteNumber(config.bhp.yMax),
                            title: { display: true, text: 'g/BHP/hr' },
                        },
                    },
                    plugins: { legend: { display: true } },
                },
            });
        }

        const kwCanvas = document.getElementById('grafikKurvaKW');
        if (kwCanvas && config.kw && Array.isArray(config.kw.data) && config.kw.data.length > 0) {
            new window.Chart(kwCanvas.getContext('2d'), {
                type: 'line',
                data: {
                    datasets: [
                        {
                            label: config.kw.label,
                            data: config.kw.data,
                            borderColor: 'rgba(54, 162, 235, 1)',
                            backgroundColor: 'rgba(54, 162, 235, 0.2)',
                            fill: false,
                            tension: 0.1,
                            pointRadius: 0,
                        },
                    ],
                },
                options: {
                    scales: {
                        x: {
                            min: toFiniteNumber(config.kw.xMin),
                            max: toFiniteNumber(config.kw.xMax),
                            type: 'linear',
                            ticks: { callback: formatAxisTick },
                            title: { display: true, text: 'kW' },
                        },
                        y: {
                            min: toFiniteNumber(config.kw.yMin),
                            max: toFiniteNumber(config.kw.yMax),
                            title: { display: true, text: 'L/kW/hr' },
                        },
                    },
                    plugins: { legend: { display: true } },
                },
            });
        }
    }

    initIndexPage();
    initDetailPage();
})();
