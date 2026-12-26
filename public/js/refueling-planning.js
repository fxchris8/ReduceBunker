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
        ['rob_tanker_mfo', 'rob_tanker_hsd'].forEach((name) => {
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

    function fmtInt(v) {
        if (v === null || v === undefined || Number.isNaN(Number(v))) {
            return '-';
        }
        return Number(v).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
    }

    function fmtDec(v, decimals = 1) {
        if (v === null || v === undefined || Number.isNaN(Number(v))) {
            return '-';
        }
        return Number(v).toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    }

    function buildStatCard(title, rows, accentClass = 'border-l-slate-600 bg-slate-50/70', titleClass = 'text-slate-700') {
        const card = el('div', `rounded-lg border border-gray-200 border-l-4 p-4 ${accentClass}`);
        card.append(el('div', `text-xs font-semibold uppercase tracking-wide ${titleClass}`, title));

        const list = el('div', 'mt-2 space-y-1.5');
        rows.forEach((row) => {
            const rowEl = el('div', 'flex items-baseline justify-between gap-2');
            rowEl.append(
                el('span', 'text-xs text-gray-600', row.label),
                el('span', row.valueClass || 'text-sm font-semibold text-gray-900 tabular-nums', row.value)
            );
            list.append(rowEl);
        });

        card.append(list);
        return card;
    }

    function buildLegTable(legs, footerRows) {
        const wrap = el('div', 'overflow-x-auto rounded-lg border border-gray-200 bg-white');
        const table = el('table', 'w-full border-collapse text-left text-xs tabular-nums');

        const thead = el('thead', 'border-b border-gray-200 bg-gray-100 text-[11px] text-gray-700');
        const headTr = el('tr');
        [
            { text: 'Dari → Ke', cls: 'px-2.5 py-2 font-semibold whitespace-nowrap' },
            { text: 'Jarak (NM)', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'Speed', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'Est. Durasi', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'ME (L/NM)', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'AE (L/hr)', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'MFO (L)', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'HSD (L)', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'Sisa MFO', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'Sisa HSD', cls: 'px-2 py-2 text-right font-semibold whitespace-nowrap' },
            { text: 'Sumber', cls: 'px-2.5 py-2 font-semibold whitespace-nowrap' },
        ].forEach((col) => headTr.append(el('th', col.cls, col.text)));
        thead.append(headTr);

        const tbody = el('tbody', 'divide-y divide-gray-200');
        (legs || []).forEach((leg) => {
            const tr = el('tr', 'hover:bg-gray-50');
            const fromCode = leg.from_code || '-';
            const toCode = leg.to_code || '-';
            const fromName = leg.from_name && leg.from_name !== fromCode ? leg.from_name : '';
            const toName = leg.to_name && leg.to_name !== toCode ? leg.to_name : '';

            const routeTd = el('td', 'px-2.5 py-2 whitespace-nowrap');
            const codeLine = el('div', 'font-semibold text-gray-900', `${fromCode}${leg.is_dtg ? ' [DTG]' : ''} → ${toCode}`);
            routeTd.append(codeLine);
            if (fromName || toName) {
                routeTd.append(el('div', 'text-[11px] text-gray-500', `${fromName || fromCode} → ${toName || toCode}`));
            }

            const durTd = el('td', 'px-2 py-2 text-right whitespace-nowrap');
            if (leg.hours !== null && leg.hours !== undefined) {
                durTd.append(
                    el('div', 'text-gray-900', `${fmtDec(leg.hours, 1)} jam`),
                    el('div', 'text-[11px] text-gray-500', `${fmtDec(leg.days, 2)} hr`)
                );
            } else {
                durTd.textContent = '-';
            }

            tr.append(
                routeTd,
                el('td', `px-2 py-2 text-right whitespace-nowrap ${leg.distance === null ? 'font-semibold text-red-600' : ''}`, leg.distance !== null ? fmtDec(leg.distance, 1) : 'Missing'),
                el('td', 'px-2 py-2 text-right whitespace-nowrap', fmtDec(leg.speed, 1)),
                durTd,
                el('td', 'px-2 py-2 text-right whitespace-nowrap', fmtDec(leg.me_l_nm, 1)),
                el('td', 'px-2 py-2 text-right whitespace-nowrap', fmtInt(leg.hsd_per_day)),
                el('td', 'px-2 py-2 text-right font-semibold text-gray-900 whitespace-nowrap', fmtInt(leg.fuel_mfo)),
                el('td', 'px-2 py-2 text-right font-semibold text-gray-900 whitespace-nowrap', fmtInt(leg.fuel_hsd)),
                el('td', `px-2 py-2 text-right whitespace-nowrap ${leg.rob_mfo_after !== null && leg.rob_mfo_after < 0 ? 'font-bold text-red-700' : 'text-gray-700'}`, fmtInt(leg.rob_mfo_after)),
                el('td', `px-2 py-2 text-right whitespace-nowrap ${leg.rob_hsd_after !== null && leg.rob_hsd_after < 0 ? 'font-bold text-red-700' : 'text-gray-700'}`, fmtInt(leg.rob_hsd_after)),
                el('td', 'px-2.5 py-2 text-[11px] text-gray-600 whitespace-nowrap', leg.source_label || '-')
            );
            tbody.append(tr);
        });

        (footerRows || []).forEach((fRow) => {
            const tr = el('tr', fRow.rowClass || 'bg-gray-50 font-semibold');
            tr.append(el('td', 'px-2.5 py-2 text-right text-gray-800 whitespace-nowrap', fRow.label));
            tr.append(el('td', 'px-2 py-2 text-right whitespace-nowrap', fRow.distance || ''));
            tr.append(el('td', 'px-2 py-2', ''));
            tr.append(el('td', 'px-2 py-2 text-right whitespace-nowrap', fRow.duration || ''));
            const noteTd = el('td', 'px-2 py-2 text-left text-[11px] font-normal text-gray-600', fRow.note || '');
            noteTd.colSpan = 2;
            tr.append(noteTd);
            tr.append(el('td', `px-2 py-2 text-right whitespace-nowrap ${fRow.mfoClass || ''}`, fRow.mfo || ''));
            tr.append(el('td', `px-2 py-2 text-right whitespace-nowrap ${fRow.hsdClass || ''}`, fRow.hsd || ''));
            tr.append(el('td', 'px-2 py-2 text-right whitespace-nowrap', fRow.robMfo || ''));
            tr.append(el('td', 'px-2 py-2 text-right whitespace-nowrap', fRow.robHsd || ''));
            tr.append(el('td', 'px-2.5 py-2', ''));
            tbody.append(tr);
        });

        table.append(thead, tbody);
        wrap.append(table);
        return wrap;
    }

    function showLegDetail(detail) {
        const titleEl = document.getElementById('detail-title');
        const subtitleEl = document.getElementById('detail-subtitle');
        const bodyEl = document.getElementById('detail-body');
        if (!titleEl || !bodyEl) {
            return;
        }

        const vesselLabel = detail.vessel_name && detail.vessel_name !== detail.vessel_id
            ? `${detail.vessel_id} (${detail.vessel_name})`
            : (detail.vessel_id || '-');
        titleEl.textContent = `Detail Per Leg Voyage — ${vesselLabel}`;

        if (subtitleEl) {
            const period = detail.analysis_period || {};
            subtitleEl.textContent = `Voyage ${detail.voyage || '-'} · ETB: ${detail.etb || '-'} · ME: ${detail.me_fuel_type || 'MFO'} / AE: ${detail.ae_fuel_type || 'HSD'} · Analisis: ${period.start_date || '-'} s/d ${period.end_date || '-'}`;
        }

        const nodes = [];
        const current = detail.current_phase || {};
        const next = detail.next_phase || {};

        if ((current.legs || []).length > 0) {
            const heading1 = el('div', 'text-xs font-semibold uppercase tracking-wide text-gray-700', `Sisa Current Voyage (${current.route || '-'}) — ROB Sebelumnya: MFO ${fmtInt(current.rob_mfo_prev)} L · HSD ${fmtInt(current.rob_hsd_prev)} L`);
            nodes.push(heading1);
            nodes.push(buildLegTable(current.legs, [
                {
                    label: 'Total Sisa Current',
                    distance: current.distance_total !== null ? `${fmtDec(current.distance_total, 1)} NM` : '-',
                    mfo: `${fmtInt(current.total_mfo)} L`,
                    hsd: `${fmtInt(current.total_hsd)} L`,
                    robMfo: current.rob_mfo_arrival !== null ? `${fmtInt(current.rob_mfo_arrival)} L` : '-',
                    robHsd: current.rob_hsd_arrival !== null ? `${fmtInt(current.rob_hsd_arrival)} L` : '-',
                    rowClass: 'bg-gray-100 font-semibold',
                },
            ]));
        }

        const heading2 = el('div', 'text-xs font-semibold uppercase tracking-wide text-gray-700', `Next Voyage (${next.route || '-'}) — ROB Awal Next (Arrival + Isi): MFO ${fmtInt(next.rob_mfo_start)} L · HSD ${fmtInt(next.rob_hsd_start)} L`);
        nodes.push(heading2);

        if ((next.legs || []).length > 0) {
            nodes.push(buildLegTable(next.legs, [
                {
                    label: 'Total Konsumsi Next',
                    distance: next.distance_total !== null ? `${fmtDec(next.distance_total, 1)} NM` : '-',
                    duration: next.total_hours !== null ? `${fmtDec(next.total_hours, 1)} jam (${fmtDec(next.total_days, 2)} hr)` : '-',
                    mfo: `${fmtInt(next.total_mfo_raw)} L`,
                    hsd: `${fmtInt(next.total_hsd_raw)} L`,
                    rowClass: 'bg-gray-50 font-semibold',
                },
                {
                    label: 'Kebutuhan Next (Bulat 1.000 L)',
                    note: `Safety Stock: MFO ${fmtInt(next.safety_stock_mfo)} L · HSD ${fmtInt(next.safety_stock_hsd)} L`,
                    mfo: `${fmtInt(next.kebutuhan_mfo)} L`,
                    hsd: `${fmtInt(next.kebutuhan_hsd)} L`,
                    rowClass: 'bg-gray-100 font-semibold',
                },
                {
                    label: 'Rekomendasi Isi BBM',
                    note: 'ROB Akhir ≥ Safety Stock (kelipatan 1.000 L)',
                    mfo: `${fmtInt(next.isi_bbm_mfo)} L`,
                    hsd: `${fmtInt(next.isi_bbm_hsd)} L`,
                    mfoClass: Number(next.isi_bbm_mfo || 0) > 0 ? 'font-bold text-emerald-700' : '',
                    hsdClass: Number(next.isi_bbm_hsd || 0) > 0 ? 'font-bold text-emerald-700' : '',
                    rowClass: 'bg-emerald-50 font-bold',
                },
            ]));
        } else {
            nodes.push(el('p', 'text-xs text-gray-500', 'Tidak ada rute Next Voyage.'));
        }

        bodyEl.replaceChildren(...nodes);
        openDialog('detail-modal');
    }

    function showTankerDetail(detail) {
        const titleEl = document.getElementById('detail-title');
        const subtitleEl = document.getElementById('detail-subtitle');
        const bodyEl = document.getElementById('detail-body');
        if (!titleEl || !bodyEl) {
            return;
        }

        titleEl.textContent = `Detail Alokasi ROB Tanker — ${detail.vessel_id || '-'}`;
        if (subtitleEl) {
            subtitleEl.textContent = `Voyage ${detail.voyage || '-'} · ETB: ${detail.etb || '-'}`;
        }

        const t = detail.tanker || {};
        const hasPertamina = Number(t.beli_pertamina_mfo || 0) > 0 || Number(t.beli_pertamina_hsd || 0) > 0;

        const grid = el('div', 'grid grid-cols-1 gap-4 md:grid-cols-3');
        grid.append(
            buildStatCard('ROB Tanker Sebelum', [
                { label: 'MFO', value: `${fmtInt(t.tanker_mfo_before)} L` },
                { label: 'HSD', value: `${fmtInt(t.tanker_hsd_before)} L` },
            ]),
            buildStatCard(
                'Jumlah Diisi ke Kapal',
                [
                    { label: 'Isi MFO', value: `${fmtInt(t.isi_bbm_mfo)} L`, valueClass: 'text-sm font-bold text-emerald-700 tabular-nums' },
                    { label: 'Isi HSD', value: `${fmtInt(t.isi_bbm_hsd)} L`, valueClass: 'text-sm font-bold text-emerald-700 tabular-nums' },
                ],
                'border-l-emerald-600 bg-emerald-50/40',
                'text-emerald-800'
            ),
            buildStatCard('ROB Tanker Sesudah', [
                { label: 'MFO', value: `${fmtInt(t.tanker_mfo_after)} L` },
                { label: 'HSD', value: `${fmtInt(t.tanker_hsd_after)} L` },
            ], 'border-l-sky-600 bg-sky-50/40', 'text-sky-800')
        );

        const pertaminaCard = buildStatCard(
            'Kekurangan / Beli Pertamina (Liter)',
            hasPertamina
                ? [
                    { label: 'MFO dari Tanker / Beli Pertamina', value: `${fmtInt(t.dari_tanker_mfo)} L / ${fmtInt(t.beli_pertamina_mfo)} L`, valueClass: Number(t.beli_pertamina_mfo || 0) > 0 ? 'text-sm font-bold text-amber-800 tabular-nums' : 'text-sm font-semibold text-gray-800 tabular-nums' },
                    { label: 'HSD dari Tanker / Beli Pertamina', value: `${fmtInt(t.dari_tanker_hsd)} L / ${fmtInt(t.beli_pertamina_hsd)} L`, valueClass: Number(t.beli_pertamina_hsd || 0) > 0 ? 'text-sm font-bold text-amber-800 tabular-nums' : 'text-sm font-semibold text-gray-800 tabular-nums' },
                ]
                : [{ label: 'Status', value: 'Tidak perlu pembelian ke Pertamina', valueClass: 'text-xs font-medium text-emerald-700' }],
            hasPertamina ? 'border-l-amber-500 bg-amber-50/40' : 'border-l-gray-300 bg-gray-50',
            hasPertamina ? 'text-amber-800' : 'text-gray-600'
        );

        bodyEl.replaceChildren(grid, pertaminaCard);
        openDialog('detail-modal');
    }

    function initPortFilter() {
        const cbAll = document.getElementById('cb-all');
        const cbJkt = document.getElementById('cb-jkt');
        const cbSub = document.getElementById('cb-sub');
        const countEl = document.getElementById('port-row-count');
        if (!cbAll || !cbJkt || !cbSub) {
            return;
        }

        function applyFilter() {
            const showJkt = cbJkt.checked;
            const showSub = cbSub.checked;
            const rows = document.querySelectorAll('#main-table-body tr[data-port]');
            let visibleCount = 0;

            rows.forEach((row) => {
                const port = (row.dataset.port || '').toUpperCase();
                const isJkt = port.includes('IDJKT');
                const isSub = port.includes('IDSUB');
                const visible = (isJkt && showJkt) || (isSub && showSub);

                row.style.display = visible ? '' : 'none';
                if (visible) {
                    visibleCount++;
                }
            });

            if (countEl) {
                countEl.textContent = `Menampilkan ${visibleCount} dari ${rows.length} kapal`;
            }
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

    const detailsDataEl = document.getElementById('planning-details-data');
    let detailsByIndex = [];
    if (detailsDataEl) {
        try {
            detailsByIndex = JSON.parse(detailsDataEl.textContent || '[]');
        } catch (err) {
            console.error('Error parsing planning details data', err);
        }
    }

    function getDetailFromTrigger(button) {
        const idx = Number(button.dataset.detailIndex);
        if (!Number.isNaN(idx) && detailsByIndex[idx]) {
            return detailsByIndex[idx];
        }
        return null;
    }

    document.addEventListener('click', (e) => {
        const legBtn = e.target.closest('[data-show-leg-detail]');
        if (legBtn) {
            const detail = getDetailFromTrigger(legBtn);
            if (detail) {
                showLegDetail(detail);
            }
            return;
        }

        const tankerBtn = e.target.closest('[data-show-tanker-detail]');
        if (tankerBtn) {
            const detail = getDetailFromTrigger(tankerBtn);
            if (detail) {
                showTankerDetail(detail);
            }
        }
    });

    initPortFilter();
})();
