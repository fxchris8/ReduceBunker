(function () {
    'use strict';

    const pageEl = document.getElementById('consumption-page');
    if (!pageEl) {
        return;
    }

    const successEmail = pageEl.dataset.successEmail || '';
    if (successEmail) {
        window.addEventListener('load', () => {
            window.alert(successEmail);
        });
    }

    const colorNames = {
        green: 'Blok Hijau (Baseline)',
        red: 'Blok Merah (Kritis/Defisit)',
        yellow: 'Blok Kuning (Peringatan)',
        blue: 'Blok Biru (Info Pararel)',
    };

    const colorStyles = {
        green: 'text-green-700 bg-green-100',
        red: 'text-red-700 bg-red-100',
        yellow: 'text-yellow-700 bg-yellow-100',
        blue: 'text-blue-700 bg-blue-100',
    };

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

    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) {
            el.textContent = value;
        }
        return el;
    }

    function fmt(val) {
        const num = parseFloat(val) || 0;
        const isInt = Number.isInteger(num);
        return (
            num.toLocaleString('id-ID', {
                minimumFractionDigits: isInt ? 0 : 2,
                maximumFractionDigits: isInt ? 0 : 2,
            }) + ' L'
        );
    }

    function fmtNum(val, suffix = '') {
        const num = parseFloat(val) || 0;
        const isInt = Number.isInteger(num);
        return (
            num.toLocaleString('id-ID', {
                minimumFractionDigits: isInt ? 0 : 2,
                maximumFractionDigits: isInt ? 0 : 2,
            }) + (suffix ? ' ' + suffix : '')
        );
    }

    function switchTab(tab) {
        ['me', 'ae', 'genset'].forEach((t) => {
            const content = document.getElementById('tab-content-' + t);
            const btn = document.getElementById('tab-' + t);
            if (content) {
                content.classList.add('hidden');
            }
            if (btn) {
                btn.classList.remove('border-brand-600', 'text-brand-600');
                btn.classList.add('border-transparent', 'text-gray-500');
            }
        });

        const activeContent = document.getElementById('tab-content-' + tab);
        const activeBtn = document.getElementById('tab-' + tab);
        if (activeContent) {
            activeContent.classList.remove('hidden');
        }
        if (activeBtn) {
            activeBtn.classList.add('border-brand-600', 'text-brand-600');
            activeBtn.classList.remove('border-transparent', 'text-gray-500');
        }
    }

    function toggleCollapsible(detailId, arrowId) {
        const detail = document.getElementById(detailId);
        const arrow = document.getElementById(arrowId);
        if (detail) {
            detail.classList.toggle('hidden');
        }
        if (arrow) {
            arrow.classList.toggle('rotate-90');
        }
    }

    function renderAnomaliesInto(container, anomalies, options) {
        container.replaceChildren();
        let hasItems = false;

        if (typeof anomalies === 'object' && anomalies !== null) {
            for (const [colorKey, messages] of Object.entries(anomalies)) {
                if (messages && messages.length > 0) {
                    hasItems = true;

                    const header = document.createElement('h4');
                    header.className = `${options.headerBase} ${colorStyles[colorKey] || 'bg-gray-200 text-gray-800'}`;
                    header.textContent = colorNames[colorKey] || colorKey;

                    if (container.children.length === 0 && options.removeFirstMargin) {
                        header.classList.remove(options.removeFirstMargin);
                    }

                    container.appendChild(header);

                    const ul = document.createElement('ul');
                    ul.className = options.listClass;
                    messages.forEach((msg) => {
                        const li = document.createElement('li');
                        li.textContent = msg;
                        ul.appendChild(li);
                    });

                    container.appendChild(ul);
                }
            }
        }

        return hasItems;
    }

    function showDetailModal(trigger) {
        let data = {};
        try {
            const raw = trigger.getAttribute('data-detail') || '{}';
            data = JSON.parse(raw);
        } catch (err) {
            console.error('Error parsing detail data', err);
            data = {};
        }

        const vesselId = data.vesselId || '';
        const vesselType = data.vesselType || '';
        const meMfo = parseFloat(data.meMfo) || 0;
        const meHsd = parseFloat(data.meHsd) || 0;
        const aeMfo = parseFloat(data.aeMfo) || 0;
        const aeHsd = parseFloat(data.aeHsd) || 0;
        const gensetHsd = parseFloat(data.gensetHsd) || 0;
        const reefer20 = parseFloat(data.reefer20) || 0;
        const reefer40 = parseFloat(data.reefer40) || 0;
        const blMfo = parseFloat(data.blMfo) || 0;
        const blHsd = parseFloat(data.blHsd) || 0;
        const blReffer = parseFloat(data.blReffer) || 0;
        const maneuvTime = parseFloat(data.maneuvTime) || 0;
        const steamTime = parseFloat(data.steamTime) || 0;
        const propSlip = parseFloat(data.propSlip) || 0;
        const craneDur = parseFloat(data.craneDur) || 0;
        const craneQty = parseFloat(data.craneQty) || 0;
        const loadAe1 = parseFloat(data.loadAe1) || 0;
        const loadAe2 = parseFloat(data.loadAe2) || 0;
        const loadAe3 = parseFloat(data.loadAe3) || 0;
        const loadAe4 = parseFloat(data.loadAe4) || 0;
        const aePararelDur = parseFloat(data.aePararelDur) || 0;
        const blLNm = parseFloat(data.blLNm) || 0;
        const lnmAktual = parseFloat(data.lnmAktual) || 0;
        const lnmExceed = parseFloat(data.lnmExceed) || 0;
        const shipSpeed = parseFloat(data.shipSpeed) || 0;
        const steamDist = parseFloat(data.steamDist) || 0;
        const idealDynamic = parseFloat(data.idealDynamic) || 0;
        const meExcess = parseFloat(data.excessMe) || 0;
        const aeExcess = parseFloat(data.excessAe) || 0;
        const aeExcessTolerance = parseFloat(data.excessAeTolerance) || 0;

        const meTotal = meMfo + meHsd;
        const blMeLHour = blMfo;
        const blMeLDay = blMfo * 24;
        const idealCost = meExcess + meTotal;

        const aeTotal = aeMfo + aeHsd + gensetHsd;
        const blAeLHour = blHsd;
        const blAeLDay = blHsd * 24;

        setText('modal-vessel-id', vesselId);
        setText('modal-vessel-type', vesselType);

        let extraLine2 = '';
        if (vesselType.includes('Port') && data.position) {
            extraLine2 = data.position;
        } else if (vesselType.includes('Sea') && (data.departurePort || data.destination)) {
            extraLine2 = `${data.departurePort || '-'} to ${data.destination || '-'}`;
        }

        const extraInfoEl = document.getElementById('modal-extra-info');
        if (extraInfoEl) {
            const nodes = [];
            if (data.tanggal) {
                nodes.push(document.createTextNode(String(data.tanggal)));
            }
            if (data.tanggal && extraLine2) {
                nodes.push(document.createElement('br'));
            }
            if (extraLine2) {
                nodes.push(document.createTextNode(String(extraLine2)));
            }
            extraInfoEl.replaceChildren(...nodes);
        }

        setText('me-bl-lhour', fmtNum(blMeLHour, 'L/H'));
        setText('me-bl-lday', fmtNum(blMeLDay, 'L/Day'));
        setText('me-bl-lnm', fmtNum(blLNm, 'L/Nm'));
        setText('ae-bl-lnm', fmtNum(blLNm, 'L/Nm'));
        setText('me-steam-time', fmtNum(steamTime, 'H'));
        setText('me-manuev-time', fmtNum(maneuvTime, 'H'));

        const shipSpeedRow = document.getElementById('me-ship-speed-row');
        const idealDynamicRow = document.getElementById('me-ideal-dynamic-row');
        if (shipSpeedRow) {
            const isPort = vesselType === 'At Port';
            shipSpeedRow.classList.toggle('hidden', isPort);
            shipSpeedRow.classList.toggle('flex', !isPort);
            if (idealDynamicRow) {
                idealDynamicRow.classList.toggle('hidden', isPort);
                idealDynamicRow.classList.toggle('flex', !isPort);
            }
            setText('me-ship-speed', fmtNum(shipSpeed, 'Knot'));
        }

        setText('me-steam-dist', fmtNum(steamDist, 'Nm'));
        setText('me-lnm-bl', fmtNum(blLNm, 'L/Nm'));
        setText('me-lnm-aktual', fmtNum(lnmAktual, 'L/Nm'));

        const meFuelName = meMfo > 0 ? 'ME MFO' : 'ME HSD';
        const meFuelVal = meMfo > 0 ? meMfo : meHsd;
        setText('me-lnm-formula', `${meFuelName} / Steam Distance`);
        setText('me-lnm-calc', `${fmt(meFuelVal)} / ${fmtNum(steamDist, 'Nm')} = ${fmtNum(lnmAktual, 'L/Nm')}`);

        document.getElementById('me-lnm-detail')?.classList.add('hidden');
        document.getElementById('me-lnm-arrow')?.classList.remove('rotate-90');
        document.getElementById('me-lnm-card')?.classList.toggle('hidden', vesselType !== 'At Sea');

        const lnmExceedEl = setText('me-lnm-exceed', fmtNum(lnmExceed, '%'));
        if (lnmExceedEl) {
            lnmExceedEl.className = 'text-sm font-semibold ' + (lnmExceed < 0 ? 'text-red-600 font-bold' : 'text-green-600');
        }

        const lnmExceedAbs = blLNm - lnmAktual;
        const lnmExceedAbsEl = setText('me-lnm-exceed-abs', fmtNum(lnmExceedAbs, 'L/Nm'));
        if (lnmExceedAbsEl) {
            lnmExceedAbsEl.className = 'text-sm font-semibold ' + (lnmExceedAbs < 0 ? 'text-red-600 font-bold' : 'text-green-600');
        }

        const mePropSlipEl = setText('me-prop-slip', fmtNum(propSlip, '%'));
        if (mePropSlipEl) {
            mePropSlipEl.className = 'text-sm font-semibold ' + (Math.abs(propSlip) >= 15 ? 'text-red-600 font-bold' : 'text-gray-800');
        }

        setText('me-mfo', fmt(meMfo));
        setText('me-hsd', fmt(meHsd));
        setText('me-total', fmt(meTotal));
        setText('me-ideal-cost', fmt(idealCost));
        setText('me-ideal-dynamic', fmt(idealDynamic));

        const totalTime = steamTime + maneuvTime;
        setText('me-ideal-calc', `${fmtNum(blMeLHour)} x (${fmtNum(steamTime)} + ${fmtNum(maneuvTime)}) = ${fmt(idealCost)}`);

        const blMeDynamicLHour = totalTime > 0 ? idealDynamic / totalTime : 0;
        setText('me-ideal-dynamic-calc', `${fmtNum(blMeDynamicLHour)} x (${fmtNum(steamTime)} + ${fmtNum(maneuvTime)}) = ${fmt(idealDynamic)}`);

        document.getElementById('me-ideal-detail')?.classList.add('hidden');
        document.getElementById('me-ideal-arrow')?.classList.remove('rotate-90');
        document.getElementById('me-ideal-dynamic-detail')?.classList.add('hidden');
        document.getElementById('me-ideal-dynamic-arrow')?.classList.remove('rotate-90');
        document.getElementById('ae-tolerance-detail')?.classList.add('hidden');
        document.getElementById('ae-tolerance-arrow')?.classList.remove('rotate-90');

        setText(
            'ae-tolerance-calc',
            `${fmt(blAeLDay)} + (${fmtNum(aePararelDur, 'H')} x ${fmt(blAeLHour)}) - ${fmt(aeTotal)} = ${fmt(blAeLDay + aePararelDur * blAeLHour - aeTotal)}`
        );

        const meExcessEl = setText('me-excess', fmt(meExcess));
        if (meExcessEl) {
            meExcessEl.className = 'text-sm font-semibold ' + (meExcess < 0 ? 'text-red-600' : 'text-green-600');
        }

        setText('ae-bl-lhour', fmtNum(blAeLHour, 'L/H'));
        setText('ae-bl-lday', fmtNum(blAeLDay, 'L/Day'));
        setText('ae-bl-reffer', Math.round(blReffer).toLocaleString('id-ID'));
        setText('ae-bl-parallel2', Math.round(parseFloat(data.blAeParallel2) || 0).toLocaleString('id-ID'));
        setText('ae-mfo', fmt(aeMfo));
        setText('ae-hsd', fmt(aeHsd));
        setText('ae-total', fmt(aeTotal));
        setText('ae-crane-dur', fmtNum(craneDur, 'H'));
        setText('ae-crane-qty', fmtNum(craneQty));
        setText('ae-manuev-time', fmtNum(maneuvTime, 'H'));
        setText('ae-pararel-dur', fmtNum(aePararelDur, 'H'));
        setText('ae-load1', fmtNum(loadAe1, 'KW'));
        setText('ae-load2', fmtNum(loadAe2, 'KW'));
        setText('ae-load3', fmtNum(loadAe3, 'KW'));
        setText('ae-load4', fmtNum(loadAe4, 'KW'));
        setText('ae-reefer20', Math.round(reefer20).toLocaleString('id-ID'));
        setText('ae-reefer40', Math.round(reefer40).toLocaleString('id-ID'));
        setText('ae-reefer-total', Math.round(reefer20 + reefer40).toLocaleString('id-ID'));

        const aeExcessEl = setText('ae-excess', fmt(aeExcess));
        if (aeExcessEl) {
            aeExcessEl.className = 'text-sm font-semibold ' + (aeExcess < 0 ? 'text-red-600' : 'text-green-600');
        }

        const aeExcessToleranceEl = setText('ae-excess-tolerance', fmt(aeExcessTolerance));
        if (aeExcessToleranceEl) {
            aeExcessToleranceEl.className = 'text-sm font-semibold ' + (aeExcessTolerance < 0 ? 'text-red-600' : 'text-green-600');
        }

        setText('genset-hsd', fmt(gensetHsd));
        setText('modal-remarks', data.remarks || '-');
        setText('modal-deck-work', data.deckWork || '-');
        setText('modal-engine-work', data.engineWork || '-');

        const anomaliesWrapper = document.getElementById('anomalies-section-wrapper');
        const anomaliesContent = document.getElementById('anomalies-content');
        const anomaliesIcon = document.getElementById('anomalies-toggle-icon');

        if (anomaliesContent && anomaliesWrapper && anomaliesIcon) {
            anomaliesContent.classList.add('hidden');
            anomaliesIcon.classList.remove('rotate-180');
            const hasItems = renderAnomaliesInto(anomaliesContent, data.anomalies, {
                headerBase: 'font-bold text-xs px-2 py-1 rounded inline-block mt-2 mb-1',
                removeFirstMargin: 'mt-2',
                listClass: 'list-disc pl-6 space-y-1 text-xs text-gray-300',
            });
            anomaliesWrapper.classList.toggle('hidden', !hasItems);
        }

        switchTab('me');
        openDialog('detailModal');
    }

    function showInfoModal(trigger) {
        const vesselId = trigger.getAttribute('data-vessel') || '';
        let anomalies = {};
        try {
            anomalies = JSON.parse(trigger.getAttribute('data-anomalies') || '{}');
        } catch (err) {
            console.error('Error parsing anomalies data', err);
            anomalies = {};
        }

        setText('modal-info-vessel', vesselId);
        const container = document.getElementById('info-container');
        if (container) {
            const hasItems = renderAnomaliesInto(container, anomalies, {
                headerBase: 'font-bold text-sm px-2 py-1 rounded inline-block mt-3 mb-2',
                removeFirstMargin: 'mt-3',
                listClass: 'list-disc pl-6 space-y-1 text-sm text-gray-700',
            });

            if (!hasItems) {
                const empty = document.createElement('p');
                empty.className = 'text-sm text-gray-500';
                empty.textContent = 'Tidak ada pesan.';
                container.replaceChildren(empty);
            }
        }

        openDialog('infoModal');
    }

    document.addEventListener('click', (e) => {
        const detailBtn = e.target.closest('[data-show-detail]');
        if (detailBtn) {
            showDetailModal(detailBtn);
            return;
        }

        const infoBtn = e.target.closest('[data-show-info]');
        if (infoBtn) {
            showInfoModal(infoBtn);
            return;
        }

        const tabBtn = e.target.closest('[data-consumption-tab]');
        if (tabBtn) {
            switchTab(tabBtn.dataset.consumptionTab || 'me');
            return;
        }

        if (e.target.closest('[data-toggle-anomalies]')) {
            const content = document.getElementById('anomalies-content');
            const icon = document.getElementById('anomalies-toggle-icon');
            if (content && icon) {
                content.classList.toggle('hidden');
                icon.classList.toggle('rotate-180');
            }
            return;
        }

        const collapsibleBtn = e.target.closest('[data-toggle-detail]');
        if (collapsibleBtn) {
            const key = collapsibleBtn.dataset.toggleDetail;
            if (key === 'me-ideal') {
                toggleCollapsible('me-ideal-detail', 'me-ideal-arrow');
            } else if (key === 'me-ideal-dynamic') {
                toggleCollapsible('me-ideal-dynamic-detail', 'me-ideal-dynamic-arrow');
            } else if (key === 'me-lnm') {
                toggleCollapsible('me-lnm-detail', 'me-lnm-arrow');
            } else if (key === 'ae-tolerance') {
                toggleCollapsible('ae-tolerance-detail', 'ae-tolerance-arrow');
            }
        }
    });
})();
