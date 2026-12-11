(function () {
    'use strict';

    const pageEl = document.getElementById('fuel-baselines-page');
    if (!pageEl) {
        return;
    }

    const indexUrl = pageEl.dataset.indexUrl || '';
    const previewUrl = pageEl.dataset.previewUrl || '';

    let debounceTimer = null;
    let allMaritimeFleetData = null;
    let currentFleetFilter = 'all';

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    function openDialog(id) {
        const dialog = document.getElementById(id);
        if (!dialog) {
            return;
        }
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) {
                dialog.showModal();
            }
        } else {
            dialog.setAttribute('open', '');
        }
    }

    function closeDialog(id) {
        const dialog = document.getElementById(id);
        if (!dialog) {
            return;
        }
        if (typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }

    function getParams(page) {
        const params = new URLSearchParams();
        const searchInput = document.getElementById('searchInput');
        const sortByInput = document.getElementById('sortByInput');
        const sortDirInput = document.getElementById('sortDirInput');
        const perPageSelect = document.querySelector('select[name="per_page"]');

        if (searchInput) {
            params.set('search', searchInput.value);
        }
        if (sortByInput) {
            params.set('sort_by', sortByInput.value);
        }
        if (sortDirInput) {
            params.set('sort_dir', sortDirInput.value);
        }
        if (perPageSelect) {
            params.set('per_page', perPageSelect.value);
        }
        if (page) {
            params.set('page', page);
        }
        return params;
    }

    function adoptChildren(target, source) {
        if (!target || !source) {
            return;
        }
        const nodes = Array.from(source.childNodes).map((node) => document.adoptNode(node));
        target.replaceChildren(...nodes);
    }

    function fetchTable(page) {
        const params = getParams(page);
        const url = `${indexUrl}?${params.toString()}`;
        const wrapper = document.getElementById('tableWrapper');

        if (wrapper) {
            wrapper.style.opacity = '0.4';
        }

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((res) => res.text())
            .then((html) => {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const newTable = doc.getElementById('tableWrapper');
                if (newTable && wrapper) {
                    adoptChildren(wrapper, newTable);
                    wrapper.style.opacity = '1';
                }

                adoptChildren(document.getElementById('dataInfo'), doc.getElementById('dataInfo'));
                adoptChildren(document.getElementById('paginationWrapper'), doc.getElementById('paginationWrapper'));

                window.history.replaceState(null, '', url);
            })
            .catch((err) => {
                console.error('Fetch error:', err);
                if (wrapper) {
                    wrapper.style.opacity = '1';
                }
            });
    }

    function toggleFilterDropdown() {
        const dropdown = document.getElementById('filterDropdown');
        if (dropdown) {
            dropdown.classList.toggle('hidden');
        }
    }

    function closeFilterDropdown() {
        const dropdown = document.getElementById('filterDropdown');
        if (dropdown) {
            dropdown.classList.add('hidden');
        }
    }

    function selectSort(value, label) {
        const sortByInput = document.getElementById('sortByInput');
        const sortLabel = document.getElementById('sortLabel');
        if (sortByInput) {
            sortByInput.value = value;
        }
        if (sortLabel) {
            sortLabel.textContent = label;
        }
        closeFilterDropdown();
        fetchTable();
    }

    function toggleSortDir() {
        const input = document.getElementById('sortDirInput');
        if (!input) {
            return;
        }
        input.value = input.value === 'asc' ? 'desc' : 'asc';
        const isAsc = input.value === 'asc';
        const ascIcon = document.querySelector('[data-sort-icon="asc"]');
        const descIcon = document.querySelector('[data-sort-icon="desc"]');
        if (ascIcon) {
            ascIcon.classList.toggle('hidden', !isAsc);
        }
        if (descIcon) {
            descIcon.classList.toggle('hidden', isAsc);
        }
        fetchTable();
    }

    function appendDeltaCell(td, currentVal, recVal, compEntry, highlightRec) {
        const displayRec = recVal !== null && recVal !== undefined ? recVal : '—';
        if (currentVal !== null && currentVal !== undefined) {
            td.append(
                el('span', 'text-gray-400', currentVal),
                document.createTextNode(' ➔ '),
                el('strong', highlightRec ? 'text-brand-700' : '', displayRec)
            );
            if (compEntry && compEntry.percent !== null && compEntry.percent !== undefined) {
                const sign = compEntry.percent > 0 ? '+' : '';
                const pctClass = compEntry.exceeds_tolerance ? 'text-amber-700 font-bold' : 'text-gray-500';
                td.append(document.createTextNode(' '), el('span', pctClass, `(${sign}${compEntry.percent}%)`));
            }
        } else {
            td.append(el('strong', highlightRec ? 'text-brand-700' : '', displayRec));
        }
    }

    function createReeferLine(prefix, currentVal, recVal, compEntry, topMargin) {
        const row = el('div', `text-[11px] leading-tight text-left${topMargin ? ' mt-0.5' : ''}`);
        row.append(el('span', 'text-gray-400', `${prefix}:`), document.createTextNode(' '));

        const displayRec = recVal !== null && recVal !== undefined ? recVal : '—';
        if (currentVal !== undefined) {
            row.append(
                document.createTextNode(`${currentVal} ➔ `),
                el('strong', 'text-brand-700', displayRec)
            );
            if (compEntry && compEntry.percent !== null && compEntry.percent !== undefined) {
                const sign = compEntry.percent > 0 ? '+' : '';
                const pctClass = compEntry.exceeds_tolerance ? 'text-amber-700 font-bold' : 'text-gray-500';
                row.append(document.createTextNode(' '), el('span', pctClass, `(${sign}${compEntry.percent}%)`));
            }
        } else {
            row.append(el('strong', 'text-brand-700', displayRec));
        }

        return row;
    }

    function renderFleetRows() {
        if (!allMaritimeFleetData || !allMaritimeFleetData.vessels) {
            return;
        }

        const tbody = document.getElementById('fleetTableBody');
        if (!tbody) {
            return;
        }

        const searchInput = document.getElementById('fleetSearchInput');
        const query = searchInput ? searchInput.value.trim().toLowerCase() : '';

        let vessels = allMaritimeFleetData.vessels;

        if (currentFleetFilter !== 'all') {
            vessels = vessels.filter((v) => v.status === currentFleetFilter);
        }

        if (query) {
            vessels = vessels.filter(
                (v) =>
                    (v.vessel_id && v.vessel_id.toLowerCase().includes(query)) ||
                    (v.vessel_name && v.vessel_name.toLowerCase().includes(query))
            );
        }

        if (vessels.length === 0) {
            const tr = el('tr');
            const td = el('td', 'px-4 py-8 text-center text-gray-400 text-xs', 'Tidak ada kapal yang sesuai dengan filter atau kata kunci.');
            td.colSpan = 8;
            tr.append(td);
            tbody.replaceChildren(tr);
            return;
        }

        const rows = vessels.map((v) => {
            const tr = el('tr', v.has_warning ? 'bg-amber-50/50 hover:bg-amber-100/50' : 'hover:bg-slate-50');
            const comp = v.comparison || {};
            const rec = v.recommended || {};
            const cur = v.current;

            const tdVessel = el('td', 'px-3 py-2 text-left border-r border-gray-100 whitespace-nowrap');
            tdVessel.append(
                el('span', 'font-bold text-gray-900', v.vessel_id || ''),
                el('span', 'text-gray-500 text-[11px] block truncate max-w-[140px]', v.vessel_name || '')
            );

            const tdStatus = el('td', 'px-3 py-2 border-r border-gray-100 whitespace-nowrap');
            if (v.status === 'warning') {
                tdStatus.append(el('span', 'inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-900 border border-amber-300', '⚠️ >15%'));
            } else if (v.status === 'normal') {
                tdStatus.append(el('span', 'inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-100 text-emerald-800', '✓ Normal'));
            } else {
                tdStatus.append(el('span', 'inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-brand-100 text-brand-800', 'Baru'));
            }

            const tdMe = el('td', 'px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums');
            appendDeltaCell(tdMe, cur ? cur.static_bl_me : null, rec.mePerHour, comp.static_bl_me, true);

            const tdAe = el('td', 'px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums');
            appendDeltaCell(tdAe, cur ? cur.static_bl_ae : null, rec.aePerHour, comp.static_bl_ae, true);

            const tdBl = el('td', 'px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums');
            appendDeltaCell(tdBl, cur ? cur.bl_l_nm : null, rec.blNm, null, false);

            const tdSpeed = el('td', 'px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums');
            appendDeltaCell(tdSpeed, cur ? cur.speed : null, rec.speed, null, false);

            const tdReefer = el('td', 'px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums');
            if (cur && (cur.bl_ae_1_reffer !== null || cur.ae_parallel_2 !== null)) {
                const r1Cur = cur.bl_ae_1_reffer !== null ? cur.bl_ae_1_reffer : '—';
                const r2Cur = cur.ae_parallel_2 !== null ? cur.ae_parallel_2 : '—';
                tdReefer.append(
                    createReeferLine('1 AE', r1Cur, rec.blAe1Reefer, comp.bl_ae_1_reffer, false),
                    createReeferLine('2 AE', r2Cur, rec.aeParallel2, comp.ae_parallel_2, true)
                );
            } else {
                tdReefer.append(
                    createReeferLine('1 AE', undefined, rec.blAe1Reefer, null, false),
                    createReeferLine('2 AE', undefined, rec.aeParallel2, null, true)
                );
            }

            const tdFuel = el('td', 'px-3 py-2 whitespace-nowrap text-gray-600', `${rec.meFuelType ?? 'MFO'} / ${rec.aeFuelType ?? 'HSD'}`);

            tr.append(tdVessel, tdStatus, tdMe, tdAe, tdBl, tdSpeed, tdReefer, tdFuel);
            return tr;
        });

        tbody.replaceChildren(...rows);
    }

    function updateConfirmButtonState() {
        const submitBtn = document.getElementById('pullMaritimeSubmitBtn');
        if (!submitBtn) {
            return;
        }

        const confirmContainer = document.getElementById('toleranceConfirmContainer');
        const hasToleranceWarning = confirmContainer && !confirmContainer.classList.contains('hidden');

        if (hasToleranceWarning) {
            const checkbox = document.getElementById('confirmToleranceCheckbox');
            const isConfirmed = Boolean(checkbox && checkbox.checked);
            submitBtn.disabled = !isConfirmed;
            submitBtn.classList.toggle('bg-amber-600', isConfirmed);
            submitBtn.classList.toggle('hover:bg-amber-700', isConfirmed);
            submitBtn.classList.toggle('bg-emerald-600', !isConfirmed);
            submitBtn.classList.toggle('hover:bg-emerald-700', !isConfirmed);
        } else {
            submitBtn.disabled = false;
            submitBtn.classList.remove('bg-amber-600', 'hover:bg-amber-700');
            submitBtn.classList.add('bg-emerald-600', 'hover:bg-emerald-700');
        }
    }

    function setFleetFilter(filter) {
        currentFleetFilter = filter;
        ['all', 'warning', 'normal', 'new'].forEach((f) => {
            const btn = document.getElementById(`tabBtn_${f}`);
            if (!btn) {
                return;
            }
            btn.className = f === filter
                ? 'px-3 py-1.5 rounded-lg font-semibold bg-emerald-600 text-white transition'
                : 'px-3 py-1.5 rounded-lg font-medium bg-gray-100 text-gray-700 hover:bg-gray-200 transition';
        });
        renderFleetRows();
    }

    function renderMaritimeFleetPreview(data) {
        const hiddenStart = document.getElementById('hiddenStartDate');
        const hiddenEnd = document.getElementById('hiddenEndDate');
        if (hiddenStart) {
            hiddenStart.value = data.start_date;
        }
        if (hiddenEnd) {
            hiddenEnd.value = data.end_date;
        }

        const counts = {
            all: data.total_vessels || 0,
            warning: data.warning_vessels_count || 0,
            normal: data.normal_vessels_count || 0,
            new: data.new_vessels_count || 0,
        };
        Object.entries(counts).forEach(([key, value]) => {
            const node = document.getElementById(`tabCount_${key}`);
            if (node) {
                node.textContent = String(value);
            }
        });

        const alertBox = document.getElementById('maritimeToleranceAlert');
        const warningListUl = document.getElementById('maritimeWarningList');
        const warningCountEl = document.getElementById('warningVesselCountText');
        const confirmContainer = document.getElementById('toleranceConfirmContainer');

        if (data.has_tolerance_warning && data.warning_vessels_count > 0) {
            if (warningCountEl) {
                warningCountEl.textContent = String(data.warning_vessels_count);
            }
            if (warningListUl) {
                const items = (data.warnings_summary || []).map((w) => el('li', '', w));
                warningListUl.replaceChildren(...items);
            }
            if (alertBox) {
                alertBox.classList.remove('hidden');
            }
            if (confirmContainer) {
                confirmContainer.classList.remove('hidden');
            }
        } else {
            if (alertBox) {
                alertBox.classList.add('hidden');
            }
            if (confirmContainer) {
                confirmContainer.classList.add('hidden');
            }
            const checkbox = document.getElementById('confirmToleranceCheckbox');
            if (checkbox) {
                checkbox.checked = false;
            }
        }

        const submitBtnText = document.getElementById('submitBtnText');
        if (submitBtnText) {
            submitBtnText.textContent = `Terapkan Baseline untuk Semua Kapal (${data.total_vessels || 0})`;
        }

        renderFleetRows();
        updateConfirmButtonState();

        const form = document.getElementById('pullMaritimeForm');
        if (form) {
            form.classList.remove('hidden');
        }
    }

    function fetchMaritimePreview() {
        const startDateInput = document.getElementById('maritimeStartDate');
        const endDateInput = document.getElementById('maritimeEndDate');
        if (!startDateInput || !endDateInput || !previewUrl) {
            return;
        }

        const loadingState = document.getElementById('maritimeLoadingState');
        const errorState = document.getElementById('maritimeErrorState');
        const form = document.getElementById('pullMaritimeForm');

        if (errorState) {
            errorState.classList.add('hidden');
        }
        if (form) {
            form.classList.add('hidden');
        }
        if (loadingState) {
            loadingState.classList.remove('hidden');
        }

        const params = new URLSearchParams({
            start_date: startDateInput.value,
            end_date: endDateInput.value,
        });

        fetch(`${previewUrl}?${params.toString()}`, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
        })
            .then((res) => {
                if (!res.ok) {
                    throw new Error('Gagal memuat data analisis maritim armada.');
                }
                return res.json();
            })
            .then((data) => {
                if (loadingState) {
                    loadingState.classList.add('hidden');
                }
                if (!data.success) {
                    const errorMsg = document.getElementById('maritimeErrorMessage');
                    if (errorMsg) {
                        errorMsg.textContent = data.message || 'Terjadi kesalahan saat memuat data armada.';
                    }
                    if (errorState) {
                        errorState.classList.remove('hidden');
                    }
                    return;
                }
                allMaritimeFleetData = data;
                renderMaritimeFleetPreview(data);
            })
            .catch((err) => {
                if (loadingState) {
                    loadingState.classList.add('hidden');
                }
                const errorMsg = document.getElementById('maritimeErrorMessage');
                if (errorMsg) {
                    errorMsg.textContent = err.message || 'Terjadi gangguan jaringan saat memuat data armada.';
                }
                if (errorState) {
                    errorState.classList.remove('hidden');
                }
            });
    }

    function openPullMaritimeModal() {
        openDialog('pullMaritimeModal');
        if (!allMaritimeFleetData) {
            fetchMaritimePreview();
        }
    }

    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => fetchTable(), 350);
        });
    }

    const perPageSelect = document.querySelector('select[name="per_page"]');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', () => fetchTable());
    }

    const fleetSearchInput = document.getElementById('fleetSearchInput');
    if (fleetSearchInput) {
        fleetSearchInput.addEventListener('input', renderFleetRows);
    }

    const confirmCheckbox = document.getElementById('confirmToleranceCheckbox');
    if (confirmCheckbox) {
        confirmCheckbox.addEventListener('change', updateConfirmButtonState);
    }

    document.addEventListener('click', (e) => {
        const sortDirBtn = e.target.closest('[data-toggle-sort-dir]');
        if (sortDirBtn) {
            e.stopPropagation();
            toggleSortDir();
            return;
        }

        const toggleDropdownBtn = e.target.closest('[data-toggle-filter-dropdown]');
        if (toggleDropdownBtn) {
            toggleFilterDropdown();
            return;
        }

        if (e.target.closest('[data-close-filter-dropdown]')) {
            closeFilterDropdown();
            return;
        }

        const sortOption = e.target.closest('[data-select-sort]');
        if (sortOption) {
            selectSort(sortOption.dataset.selectSort || 'updated_at', sortOption.dataset.sortLabel || 'Last Updated');
            return;
        }

        if (e.target.closest('[data-open-pull-maritime]')) {
            openPullMaritimeModal();
            return;
        }

        if (e.target.closest('[data-fetch-maritime-preview]')) {
            fetchMaritimePreview();
            return;
        }

        const fleetFilterBtn = e.target.closest('[data-fleet-filter]');
        if (fleetFilterBtn) {
            setFleetFilter(fleetFilterBtn.dataset.fleetFilter || 'all');
            return;
        }

        const pageLink = e.target.closest('#paginationWrapper a');
        if (pageLink) {
            e.preventDefault();
            const page = new URL(pageLink.href).searchParams.get('page');
            if (page) {
                fetchTable(page);
            }
            return;
        }

        const dropdown = document.getElementById('filterDropdown');
        if (dropdown && !dropdown.closest('.relative')?.contains(e.target)) {
            closeFilterDropdown();
        }
    });

    document.addEventListener('submit', (e) => {
        const form = e.target.closest('form[data-confirm]');
        if (form && !window.confirm(form.dataset.confirm)) {
            e.preventDefault();
        }
    });

    window.closeMissingVesselsModal = () => closeDialog('missingVesselsModal');
    window.closePullMaritimeModal = () => closeDialog('pullMaritimeModal');
})();
