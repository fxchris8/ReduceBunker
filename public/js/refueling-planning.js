(function () {
    'use strict';

    const pageEl = document.getElementById('refueling-planning-page');
    if (!pageEl) {
        return;
    }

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

    function formatRibuan(input) {
        const raw = input.value.replace(/\./g, '').replace(/[^0-9]/g, '');
        input.value = raw ? parseInt(raw, 10).toLocaleString('id-ID') : '';
        input.dataset.raw = raw;
    }

    function getRawDigits(input) {
        return input.value.replace(/[^0-9]/g, '');
    }

    function prepareAndLockPlanningForm(form) {
        ['harga_mfo', 'harga_hsd', 'input_saldo_rp', 'rob_tanker_mfo', 'rob_tanker_hsd'].forEach((name) => {
            const input = form.querySelector(`[name="${name}"]`);
            if (input) {
                input.value = getRawDigits(input);
            }
        });

        const button = form.querySelector('button[type="submit"]');
        if (!button) {
            return;
        }
        button.disabled = true;
        button.textContent = button.dataset.loadingText || 'Loading...';
        button.classList.add('opacity-75', 'cursor-wait');
    }

    function fmt(v) {
        if (v === null || v === undefined) {
            return '-';
        }
        return Number(v).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
    }

    function fmtRp(v) {
        if (v === null || v === undefined) {
            return 'Rp 0';
        }
        return 'Rp ' + Number(v).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
    }

    function buildStatCard(title, rows, borderClass = 'border-gray-200', dividerClass = 'divide-gray-100', extraCardClass = '') {
        const card = el('div', `rounded-lg border ${borderClass} overflow-hidden ${extraCardClass}`.trim());
        const header = el('div', 'bg-gray-800 px-4 py-2');
        header.append(el('span', 'text-xs font-bold text-gray-200 uppercase tracking-wider', title));

        const body = el('div', `divide-y ${dividerClass}`);
        rows.forEach((row) => {
            const rowEl = el('div', `flex justify-between items-center px-4 py-2.5 ${row.rowClass || ''}`.trim());
            rowEl.append(
                el('span', row.labelClass || 'text-sm text-gray-500', row.label),
                el('span', row.valueClass || 'text-sm font-semibold text-gray-800 tabular-nums', row.value)
            );
            body.append(rowEl);
        });

        card.append(header, body);
        return card;
    }

    function showDetail(d, vessel) {
        const titleEl = document.getElementById('detail-title');
        const bodyEl = document.getElementById('detail-body');
        if (!titleEl || !bodyEl) {
            return;
        }

        titleEl.textContent = `Detail Bunkering - ${vessel}`;

        const row1 = el('div', 'grid grid-cols-1 md:grid-cols-3 gap-4');
        row1.append(
            buildStatCard('ROB Tanker Sebelum Diisi', [
                { label: 'MFO', value: `${fmt(d.tanker_mfo_before)} L` },
                { label: 'HSD', value: `${fmt(d.tanker_hsd_before)} L` },
            ]),
            buildStatCard('Jumlah Diisi', [
                { label: 'MFO', value: `${fmt(d.isi_bbm_mfo)} L` },
                { label: 'HSD', value: `${fmt(d.isi_bbm_hsd)} L` },
            ]),
            buildStatCard('ROB Tanker Sesudah Diisi', [
                { label: 'MFO', value: `${fmt(d.tanker_mfo_after)} L` },
                { label: 'HSD', value: `${fmt(d.tanker_hsd_after)} L` },
            ])
        );

        const row2 = el('div', 'flex flex-col md:flex-row gap-4 mt-4 items-stretch md:items-start');
        row2.append(
            buildStatCard(
                'Saldo',
                [{ label: 'Saldo Saat Ini', value: fmtRp(d.sisa_saldo) }],
                'border-gray-200',
                'divide-gray-100',
                'shrink-0 md:w-72'
            )
        );

        if (d.beli_pertamina_mfo > 0 || d.beli_pertamina_hsd > 0) {
            if (d.saldo_tidak_cukup) {
                const rows = [];
                if (d.beli_pertamina_mfo > 0) {
                    rows.push(
                        { label: 'Estimasi Beli MFO', value: `${fmt(d.beli_pertamina_mfo)} L`, rowClass: 'bg-red-100', labelClass: 'text-sm text-gray-800' },
                        { label: 'Estimasi Biaya MFO', value: fmtRp(d.biaya_mfo), rowClass: 'bg-red-100', labelClass: 'text-sm text-gray-800 font-bold', valueClass: 'text-sm font-bold text-red-600 tabular-nums' }
                    );
                }
                if (d.beli_pertamina_hsd > 0) {
                    rows.push(
                        { label: 'Estimasi Beli HSD', value: `${fmt(d.beli_pertamina_hsd)} L`, rowClass: 'bg-red-100', labelClass: 'text-sm text-gray-800' },
                        { label: 'Estimasi Biaya HSD', value: fmtRp(d.biaya_hsd), rowClass: 'bg-red-100', labelClass: 'text-sm text-gray-800 font-bold', valueClass: 'text-sm font-bold text-red-600 tabular-nums' }
                    );
                }
                rows.push(
                    { label: 'Total Dibutuhkan', value: fmtRp(d.biaya_mfo + d.biaya_hsd), rowClass: 'bg-red-400', labelClass: 'text-sm font-bold text-white', valueClass: 'text-sm font-bold text-white tabular-nums' },
                    { label: 'Kekurangan Saldo', value: fmtRp(d.biaya_mfo + d.biaya_hsd - d.sisa_saldo), rowClass: 'bg-red-400', labelClass: 'text-sm font-bold text-white', valueClass: 'text-sm font-bold text-white tabular-nums' }
                );
                row2.append(buildStatCard('Estimasi Pembelian dari Pertamina', rows, 'border-red-200', 'divide-red-100', 'flex-1'));
            } else {
                const rows = [
                    { label: 'Saldo Awal', value: fmtRp(d.saldo_sebelum), rowClass: 'bg-yellow-100', labelClass: 'text-sm text-gray-800' },
                ];
                if (d.beli_pertamina_mfo > 0) {
                    rows.push(
                        { label: 'MFO', value: `${fmt(d.beli_pertamina_mfo)} L`, rowClass: 'bg-yellow-100', labelClass: 'text-sm text-gray-800' },
                        { label: 'Biaya MFO', value: `- ${fmtRp(d.biaya_mfo)}`, rowClass: 'bg-yellow-100', labelClass: 'text-sm text-gray-800', valueClass: 'text-sm font-semibold text-red-600 tabular-nums' }
                    );
                }
                if (d.beli_pertamina_hsd > 0) {
                    rows.push(
                        { label: 'HSD', value: `${fmt(d.beli_pertamina_hsd)} L`, rowClass: 'bg-yellow-100', labelClass: 'text-sm text-gray-800' },
                        { label: 'Biaya HSD', value: `- ${fmtRp(d.biaya_hsd)}`, rowClass: 'bg-yellow-100', labelClass: 'text-sm text-gray-800', valueClass: 'text-sm font-semibold text-red-600 tabular-nums' }
                    );
                }
                rows.push(
                    { label: 'Total Biaya', value: `- ${fmtRp(d.biaya_mfo + d.biaya_hsd)}`, rowClass: 'bg-yellow-400', labelClass: 'text-sm font-bold text-gray-800', valueClass: 'text-sm font-bold text-gray-800 tabular-nums' },
                    { label: 'Saldo Akhir', value: fmtRp(d.sisa_saldo), rowClass: 'bg-yellow-400', labelClass: 'text-sm font-bold text-gray-800', valueClass: 'text-sm font-bold text-gray-800 tabular-nums' }
                );
                row2.append(buildStatCard('Pembelian dari Pertamina', rows, 'border-yellow-200', 'divide-yellow-100', 'flex-1'));
            }
        } else {
            const emptyCard = el('div', 'rounded-lg border border-gray-200 overflow-hidden flex-1');
            const header = el('div', 'bg-gray-800 px-4 py-2');
            header.append(el('span', 'text-xs font-bold text-gray-200 uppercase tracking-wider', 'Pembelian dari Pertamina'));
            const content = el('div', 'px-4 py-2.5');
            content.append(el('span', 'text-sm text-gray-400', 'Tidak ada pembelian'));
            emptyCard.append(header, content);
            row2.append(emptyCard);
        }

        bodyEl.replaceChildren(row1, row2);
        openDialog('detail-modal');
    }

    function showDistanceDetail(detail, vessel, route) {
        const titleEl = document.getElementById('detail-title');
        const bodyEl = document.getElementById('detail-body');
        if (!titleEl || !bodyEl) {
            return;
        }

        titleEl.textContent = `Detail Jarak Next Voyage - ${vessel}`;

        const routeBox = el('div', 'mb-4 bg-gray-50 p-3 rounded border border-gray-200 text-sm text-gray-700');
        routeBox.append(el('strong', '', 'Route: '), document.createTextNode(route || '-'));

        const tableWrap = el('div', 'overflow-hidden border rounded-lg shadow-sm');
        const table = el('table', 'w-full text-sm text-left border-collapse tabular-nums');

        const thead = el('thead', 'bg-gray-800 text-white');
        const headTr = el('tr');
        headTr.append(
            el('th', 'px-4 py-3 font-semibold text-xs uppercase tracking-wider', 'Dari'),
            el('th', 'px-4 py-3 font-semibold text-xs uppercase tracking-wider', 'Ke'),
            el('th', 'px-4 py-3 font-semibold text-xs uppercase tracking-wider text-right', 'Jarak (NM)')
        );
        thead.append(headTr);

        const tbody = el('tbody', 'divide-y divide-gray-200');
        let total = 0;

        (detail || []).forEach((item) => {
            const tr = el('tr', 'bg-white hover:bg-gray-50');
            const tdDist = el('td', 'px-4 py-2 text-right text-gray-600 font-medium');
            if (item.distance !== null && item.distance !== undefined) {
                total += Number(item.distance);
                tdDist.textContent = fmt(item.distance);
            } else {
                tdDist.append(el('span', 'text-red-500 font-semibold', 'Missing'));
            }
            tr.append(
                el('td', 'px-4 py-2 text-gray-800', item.from || ''),
                el('td', 'px-4 py-2 text-gray-800', item.to || ''),
                tdDist
            );
            tbody.append(tr);
        });

        const totalTr = el('tr', 'bg-gray-100');
        const tdLabel = el('td', 'px-4 py-3 text-right font-bold text-gray-800 uppercase tracking-wider text-xs', 'Total Jarak');
        tdLabel.colSpan = 2;
        totalTr.append(tdLabel, el('td', 'px-4 py-3 text-right font-bold text-brand-700 text-base', `${fmt(total)} NM`));
        tbody.append(totalTr);

        table.append(thead, tbody);
        tableWrap.append(table);
        bodyEl.replaceChildren(routeBox, tableWrap);
        openDialog('detail-modal');
    }

    function initPortFilter() {
        const cbAll = document.getElementById('cb-all');
        const cbJkt = document.getElementById('cb-jkt');
        const cbSub = document.getElementById('cb-sub');
        if (!cbAll || !cbJkt || !cbSub) {
            return;
        }

        function applyFilter() {
            const showJkt = cbJkt.checked;
            const showSub = cbSub.checked;

            ['main-table-body', 'rekom-table-body'].forEach((tbodyId) => {
                let visibleIndex = 0;
                document.querySelectorAll(`#${tbodyId} tr[data-port]`).forEach((row) => {
                    const port = (row.dataset.port || '').toUpperCase();
                    const isJkt = port.includes('IDJKT');
                    const isSub = port.includes('IDSUB');
                    const visible = (isJkt && showJkt) || (isSub && showSub);
                    const isRed = row.classList.contains('bg-red-200');

                    row.style.display = visible ? '' : 'none';

                    if (visible && !isRed) {
                        row.classList.remove('bg-white', 'bg-gray-200');
                        row.classList.add(visibleIndex % 2 === 0 ? 'bg-white' : 'bg-gray-200');
                        visibleIndex++;
                    }
                });
            });
        }

        cbAll.addEventListener('change', () => {
            cbJkt.checked = cbAll.checked;
            cbSub.checked = cbAll.checked;
            applyFilter();
        });

        function onSubChange() {
            cbAll.checked = cbJkt.checked && cbSub.checked;
            applyFilter();
        }

        cbJkt.addEventListener('change', onSubChange);
        cbSub.addEventListener('change', onSubChange);
        applyFilter();
    }

    const planningForm = document.getElementById('planning-form');
    if (planningForm) {
        planningForm.addEventListener('submit', () => {
            prepareAndLockPlanningForm(planningForm);
        });
    }

    document.addEventListener('input', (e) => {
        const input = e.target.closest('[data-format-ribuan]');
        if (input) {
            formatRibuan(input);
        }
    });

    document.addEventListener('change', (e) => {
        const strategySelect = e.target.closest('[data-strategy-select]');
        if (strategySelect && planningForm) {
            prepareAndLockPlanningForm(planningForm);
            planningForm.submit();
        }
    });

    document.addEventListener('click', (e) => {
        const distanceBtn = e.target.closest('[data-show-distance-detail]');
        if (distanceBtn) {
            try {
                const detail = JSON.parse(distanceBtn.dataset.distanceDetail || '[]');
                showDistanceDetail(detail, distanceBtn.dataset.vessel || '', distanceBtn.dataset.route || '');
            } catch (err) {
                console.error('Error parsing distance detail', err);
            }
            return;
        }

        const detailBtn = e.target.closest('[data-show-bunkering-detail]');
        if (detailBtn) {
            try {
                const detail = JSON.parse(detailBtn.dataset.bunkeringDetail || '{}');
                showDetail(detail, detailBtn.dataset.vessel || '');
            } catch (err) {
                console.error('Error parsing bunkering detail', err);
            }
        }
    });

    initPortFilter();
})();
