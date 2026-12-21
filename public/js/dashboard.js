(function () {
    'use strict';

    const _charts = {
        mainMfo: null,
        mainHsd: null,
        mainYtd: null,
        mainTopVessel: null,
        allVessels: null,
        modalMfo: null,
        modalHsd: null,
        modalLine: null,
        sisterTypeMfo: null,
        sisterTypeHsd: null,
        sisterTypeTrend: null,
        sisterTypeVesselBar: null,
        sisterTypePropMfo: null,
        sisterTypePropHsd: null,
        sisterTypeTcRpm: null,
        sisterTypeScavPress: null,
        sisterTypeExhaustTemp: null,
    };

    const _sisterPalette = [
        '#0284C7', // sky-600 (Ocean Blue)
        '#F59E0B', // amber-500 (MFO Amber)
        '#10B981', // emerald-500
        '#2563EB', // blue-600
        '#7C3AED', // violet-600
        '#EA580C', // orange-600
        '#0D9488', // teal-600
        '#E11D48', // rose-600
        '#475569', // slate-600
        '#D97706', // amber-600
        '#059669', // emerald-600
        '#1D4ED8', // blue-700
    ];

    const _tooltipTheme = {
        backgroundColor: '#1E293B',
        titleColor: '#F8FAFC',
        bodyColor: '#E2E8F0',
        footerColor: '#94A3B8',
        borderColor: '#334155',
        borderWidth: 1,
        padding: 10,
        cornerRadius: 6,
        boxPadding: 4,
        titleFont: { size: 12, weight: '600' },
        bodyFont: { size: 11 },
        footerFont: { size: 11, weight: '500' },
    };

    // Cached locale formatters (avoids re-instantiating Intl.NumberFormat in Chart.js draw/tick loops)
    const _fmtCompact = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });
    const _fmtDec2 = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const _fmtNum = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    const _fmtInt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });

    function _hexToRgba(hex, alpha) {
        const clean = (hex || '#475569').replace('#', '');
        const bigint = parseInt(clean, 16);
        const r = (bigint >> 16) & 255;
        const g = (bigint >> 8) & 255;
        const b = bigint & 255;
        return `rgba(${r}, ${g}, ${b}, ${alpha})`;
    }

    function _createHatchPattern(hexColor) {
        const pCanvas = document.createElement('canvas');
        pCanvas.width = 8;
        pCanvas.height = 8;
        const pCtx = pCanvas.getContext('2d');
        if (!pCtx) return hexColor;

        pCtx.fillStyle = _hexToRgba(hexColor, 0.22);
        pCtx.fillRect(0, 0, 8, 8);
        pCtx.strokeStyle = _hexToRgba(hexColor, 0.78);
        pCtx.lineWidth = 1.6;
        pCtx.beginPath();
        pCtx.moveTo(-2, 8);
        pCtx.lineTo(8, -2);
        pCtx.moveTo(0, 10);
        pCtx.lineTo(10, 0);
        pCtx.stroke();

        return pCtx.createPattern(pCanvas, 'repeat') || hexColor;
    }

    function _formatCompactId(val) {
        const num = Number(val || 0);
        if (num >= 1000000) {
            const jt = num / 1000000;
            const formatted = jt.toFixed(1).replace(/\.0$/, '').replace('.', ',');
            return `${formatted} jt`;
        }
        if (num >= 1000) {
            const rb = num / 1000;
            const formatted = rb >= 10 ? Math.round(rb).toString() : rb.toFixed(1).replace(/\.0$/, '').replace('.', ',');
            return `${formatted} rb`;
        }
        return _fmtCompact.format(num);
    }

    function _formatCompactAxisId(val, unit) {
        const num = Number(val || 0);
        if (unit === 'bar') {
            return `${_fmtDec2.format(num)} bar`;
        }
        if (unit === '°C') {
            return `${_fmtInt.format(num)} °C`;
        }
        if (num === 0) return unit ? `0 ${unit}` : '0';
        const c = _formatCompactId(num);
        return unit ? `${c} ${unit}` : c;
    }

    function _buildCategoryAxis({ color = '#475569', fontSize = 10, fontWeight = undefined, stacked = undefined } = {}) {
        const font = fontWeight ? { size: fontSize, weight: fontWeight } : { size: fontSize };
        const axis = {
            border: { display: false },
            grid: { display: false },
            ticks: { color, font },
        };
        if (stacked !== undefined) axis.stacked = stacked;
        return axis;
    }

    function _buildValueAxis({ unit = 'L', maxTicksLimit = 4, suggestedMax = undefined, stacked = undefined, unitResolver = null } = {}) {
        const axis = {
            beginAtZero: true,
            border: { display: false },
            grid: { color: 'rgba(148, 163, 184, 0.16)' },
            ticks: {
                maxTicksLimit,
                color: '#64748B',
                font: { size: 10 },
                callback: (val) => _formatCompactAxisId(val, unitResolver ? unitResolver() : unit),
            },
        };
        if (suggestedMax !== undefined) axis.suggestedMax = suggestedMax;
        if (stacked !== undefined) axis.stacked = stacked;
        return axis;
    }

    const _crosshairPlugin = {
        id: 'dashboardCrosshair',
        afterDatasetsDraw(chart) {
            const active = chart.tooltip && chart.tooltip._active;
            if (!active || active.length === 0) return;

            const idx = active[0].index;
            const xScale = chart.scales?.x;
            if (!xScale) return;

            const x = xScale.getPixelForValue(idx);
            const { top, bottom } = chart.chartArea;
            const ctx = chart.ctx;

            ctx.save();
            ctx.beginPath();
            ctx.setLineDash([3, 3]);
            ctx.lineWidth = 1;
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.55)';
            ctx.moveTo(x, top);
            ctx.lineTo(x, bottom);
            ctx.stroke();
            ctx.restore();
        }
    };

    const _ytdBarAnnotationsPlugin = {
        id: 'ytdBarAnnotations',
        afterDatasetsDraw(chart) {
            const metaInfo = chart.options?.plugins?.ytdMeta;
            if (!metaInfo) return;

            const { partialFlags = [], projectedSeries = [] } = metaInfo;
            const ctx = chart.ctx;
            const yScale = chart.scales?.y;
            if (!yScale) return;

            ctx.save();
            chart.data.datasets.forEach((ds, dsIdx) => {
                const dsMeta = chart.getDatasetMeta(dsIdx);
                if (!dsMeta || dsMeta.hidden) return;

                const values = ds.data || [];
                let peakIdx = -1;
                let peakVal = 0;
                values.forEach((v, i) => {
                    const n = Number(v || 0);
                    if (n > peakVal) {
                        peakVal = n;
                        peakIdx = i;
                    }
                });

                const projArr = projectedSeries[dsIdx] || [];
                const baseColor = ds._baseColor || (Array.isArray(ds.borderColor) ? ds.borderColor[0] : ds.borderColor) || '#475569';

                dsMeta.data.forEach((bar, i) => {
                    const val = Number(values[i] || 0);
                    const isPartial = !!partialFlags[i];
                    const projVal = projArr[i] !== null && projArr[i] !== undefined ? Number(projArr[i]) : null;

                    if (isPartial && val > 0) {
                        const barWidth = bar.width;
                        const left = bar.x - barWidth / 2;
                        const height = Math.max(0, bar.base - bar.y);

                        ctx.save();
                        ctx.strokeStyle = baseColor;
                        ctx.lineWidth = 1.5;
                        ctx.setLineDash([4, 3]);
                        ctx.strokeRect(left, bar.y, barWidth, height);

                        if (projVal && projVal > val) {
                            const projY = yScale.getPixelForValue(projVal);
                            const projHeight = Math.max(0, bar.y - projY);
                            ctx.fillStyle = _hexToRgba(baseColor, 0.06);
                            ctx.fillRect(left, projY, barWidth, projHeight);
                            ctx.strokeStyle = _hexToRgba(baseColor, 0.7);
                            ctx.strokeRect(left, projY, barWidth, projHeight);

                            if (chart.data.datasets.length === 1 || dsIdx === 0) {
                                ctx.setLineDash([]);
                                ctx.font = '500 10px system-ui, -apple-system, sans-serif';
                                ctx.fillStyle = '#64748B';
                                ctx.textAlign = 'center';
                                ctx.textBaseline = 'bottom';
                                ctx.fillText(`~${_formatCompactId(projVal)}`, bar.x, Math.max(chart.chartArea.top + 10, projY - 3));
                            }
                        }
                        ctx.restore();
                    }

                    const shouldLabelPeak = (i === peakIdx && peakVal > 0);
                    const shouldLabelPartial = (isPartial && val > 0 && (!projVal || projVal <= val));

                    if (shouldLabelPeak || shouldLabelPartial) {
                        ctx.save();
                        ctx.font = '600 10px system-ui, -apple-system, sans-serif';
                        ctx.fillStyle = '#0F172A';
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'bottom';
                        const labelText = isPartial ? `${_formatCompactId(val)}*` : _formatCompactId(val);
                        const labelY = Math.max(chart.chartArea.top + 10, bar.y - 4);
                        ctx.fillText(labelText, bar.x, labelY);
                        ctx.restore();
                    }
                });
            });
            ctx.restore();
        }
    };

    const _topVesselEndLabelsPlugin = {
        id: 'topVesselEndLabels',
        afterDatasetsDraw(chart) {
            const ctx = chart.ctx;
            const meta = chart.getDatasetMeta(0);
            if (!meta || !meta.data) return;
            const unit = chart.options?.plugins?.topVesselMeta?.unit || 'L';

            ctx.save();
            meta.data.forEach((bar, i) => {
                const val = Number(chart.data.datasets[0].data[i] || 0);
                const text = unit === 'L/NM'
                    ? `${_fmtDec2.format(val)} ${unit}`
                    : _formatCompactAxisId(val, unit);
                ctx.font = i === 0 ? '700 11px system-ui, -apple-system, sans-serif' : '500 11px system-ui, -apple-system, sans-serif';
                ctx.fillStyle = i === 0 ? '#0F172A' : '#475569';
                ctx.textAlign = 'left';
                ctx.textBaseline = 'middle';
                ctx.fillText(text, bar.x + 8, bar.y);
            });
            ctx.restore();
        }
    };

    function monthPicker(initialYm) {
        const now = new Date();
        const match = /^(\d{4})-(\d{2})$/.exec(String(initialYm || '').trim());
        const initYear = match ? Number(match[1]) : now.getFullYear();
        const initMonth = match ? Math.min(12, Math.max(1, Number(match[2]))) : (now.getMonth() + 1);
        const supportsAnchor = typeof CSS !== 'undefined' && typeof CSS.supports === 'function' && CSS.supports('position-area: block-end');

        return {
            selectedYear: initYear,
            selectedMonthNum: initMonth,
            viewYear: initYear,
            currentYear: now.getFullYear(),
            currentMonthNum: now.getMonth() + 1,
            monthShortNames: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
            monthFullNames: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
            _repositionHandler: null,

            get selectedMonth() {
                return `${this.selectedYear}-${String(this.selectedMonthNum).padStart(2, '0')}`;
            },

            get formattedLabel() {
                return `${this.monthFullNames[this.selectedMonthNum - 1]} ${this.selectedYear}`;
            },

            isSelected(monthIndex) {
                return this.viewYear === this.selectedYear && (monthIndex + 1) === this.selectedMonthNum;
            },

            isCurrentMonth(monthIndex) {
                return this.viewYear === this.currentYear && (monthIndex + 1) === this.currentMonthNum;
            },

            prevYear() {
                this.viewYear = Math.max(2000, this.viewYear - 1);
            },

            nextYear() {
                this.viewYear = Math.min(2100, this.viewYear + 1);
            },

            selectMonth(monthIndex) {
                this.selectedYear = this.viewYear;
                this.selectedMonthNum = monthIndex + 1;
                this.closePopover();
            },

            selectCurrentMonth() {
                this.selectedYear = this.currentYear;
                this.selectedMonthNum = this.currentMonthNum;
                this.viewYear = this.currentYear;
                this.closePopover();
            },

            closePopover() {
                const pop = this.$refs.popover;
                if (pop && typeof pop.hidePopover === 'function') {
                    try {
                        pop.hidePopover();
                    } catch (_) {}
                }
            },

            _positionFallback() {
                if (supportsAnchor) return;
                const trigger = this.$refs.trigger;
                const pop = this.$refs.popover;
                if (!trigger || !pop) return;

                const rect = trigger.getBoundingClientRect();
                const popWidth = pop.offsetWidth || 288;
                const popHeight = pop.offsetHeight || 270;
                const gap = 6;
                const margin = 8;

                let top = rect.bottom + gap;
                if (top + popHeight > window.innerHeight - margin && rect.top - popHeight - gap >= margin) {
                    top = rect.top - popHeight - gap;
                }

                let left = rect.left;
                if (left + popWidth > window.innerWidth - margin) {
                    left = Math.max(margin, window.innerWidth - popWidth - margin);
                }
                left = Math.max(margin, left);

                pop.style.position = 'fixed';
                pop.style.inset = 'auto';
                pop.style.margin = '0';
                pop.style.top = `${Math.round(top)}px`;
                pop.style.left = `${Math.round(left)}px`;
            },

            onPopoverToggle(event) {
                if (event.newState === 'open') {
                    this.viewYear = this.selectedYear;
                    if (!supportsAnchor) {
                        this._positionFallback();
                        requestAnimationFrame(() => this._positionFallback());
                        if (!this._repositionHandler) {
                            this._repositionHandler = () => this._positionFallback();
                            window.addEventListener('resize', this._repositionHandler, { passive: true });
                            window.addEventListener('scroll', this._repositionHandler, { passive: true, capture: true });
                        }
                    }
                } else if (this._repositionHandler) {
                    window.removeEventListener('resize', this._repositionHandler);
                    window.removeEventListener('scroll', this._repositionHandler, { capture: true });
                    this._repositionHandler = null;
                }
            },
        };
    }

    function dashboardComponent() {
        const cfg = window.__DASHBOARD_CONFIG__ || {};
        const mainSummaryInit = cfg.mainSummary || {
            total_mfo: 0,
            total_hsd: 0,
            mfo_breakdown: { boiler: 0, me: 0, ae: 0 },
            hsd_breakdown: { boiler: 0, me: 0, ae: 0, genset: 0 },
        };

        return {
            activeTab: cfg.activeTab || 'monthly',
            chartsReady: false,
            search: '',
            modalOpen: false,
            loading: false,
            error: null,
            vesselId: '',
            canEdit: Boolean(cfg.canEdit),
            editingRowKey: null,
            editRowForm: {},
            editError: '',
            successMessage: '',
            fuelColumns: {
                'me_mfo': 'ME MFO',
                'me_hsd': 'ME HSD',
                'ae_mfo': 'AE MFO',
                'ae_hsd': 'AE HSD',
                'boiler_hsd': 'Boiler HSD',
                'boiler_mfo': 'Boiler MFO',
                'genset_consum_hsd': 'Genset Consumption'
            },
            dailyRows: [],
            totals: {},
            reportMonthLabel: '',

            // Main and Modal Summaries
            mainSummary: {
                total_mfo: mainSummaryInit.total_mfo || 0,
                total_hsd: mainSummaryInit.total_hsd || 0,
                mfo_breakdown: mainSummaryInit.mfo_breakdown || { boiler: 0, me: 0, ae: 0 },
                hsd_breakdown: mainSummaryInit.hsd_breakdown || { boiler: 0, me: 0, ae: 0, genset: 0 }
            },
            modalSummary: {
                total_mfo: 0,
                total_hsd: 0,
                mfo_breakdown: { boiler: 0, me: 0, ae: 0 },
                hsd_breakdown: { boiler: 0, me: 0, ae: 0, genset: 0 }
            },
            modalAverages: {
                total_steam_time: 0,
                total_steam_dist: 0,
                total_days: 0,
                total_me: 0,
                total_ae: 0,
                avg_me_per_hour: 0,
                avg_me_per_day: 0,
                avg_ae_per_day: 0,
                avg_l_nm: 0
            },

            // YTD and Top 5 Vessel Data
            ytdChartData: cfg.ytdChartData || {},
            ytdMetric: 'all',
            ytdFuelScope: 'all',
            ytdOpenMenu: null,
            ytdVesselModalOpen: false,
            ytdVesselMonthIdx: 0,
            ytdVesselModalTab: 'diff',
            ytdVesselSearch: '',
            ytdPrimaryMetrics: [
                { key: 'all', label: 'MFO & HSD', color: '#0284C7', unit: 'L', isVolume: true },
                { key: 'mfo', label: 'Total MFO', color: '#F59E0B', unit: 'L', isVolume: true },
                { key: 'hsd', label: 'Total HSD', color: '#0284C7', unit: 'L', isVolume: true },
            ],
            ytdDetailMfoMetrics: [
                { key: 'me_mfo', label: 'ME MFO', color: '#2563EB', unit: 'L', isVolume: true },
                { key: 'ae_mfo', label: 'AE MFO', color: '#10B981', unit: 'L', isVolume: true },
                { key: 'boiler_mfo', label: 'Boiler MFO', color: '#F59E0B', unit: 'L', isVolume: true },
            ],
            ytdDetailHsdMetrics: [
                { key: 'me_hsd', label: 'ME HSD', color: '#2563EB', unit: 'L', isVolume: true },
                { key: 'ae_hsd', label: 'AE HSD', color: '#10B981', unit: 'L', isVolume: true },
                { key: 'boiler_hsd', label: 'Boiler HSD', color: '#EA580C', unit: 'L', isVolume: true },
                { key: 'genset_consum_hsd', label: 'Genset', color: '#7C3AED', unit: 'L', isVolume: true },
            ],
            ytdRateMetrics: [
                { key: 'avg_me_per_hour', label: 'Avg ME (L/Jam)', color: '#2563EB', unit: 'L/hr', isVolume: false },
                { key: 'avg_ae_per_day', label: 'Avg AE (L/Hari)', color: '#10B981', unit: 'L/day', isVolume: false },
                { key: 'avg_l_nm', label: 'Avg L/NM', color: '#0284C7', unit: 'L/NM', isVolume: false },
            ],
            get ytdMetricOptions() {
                return [
                    ...this.ytdPrimaryMetrics,
                    ...this.ytdDetailMfoMetrics,
                    ...this.ytdDetailHsdMetrics,
                    ...this.ytdRateMetrics,
                ];
            },
            topVesselData: cfg.topVesselData || {},
            topVesselFuel: 'mfo',
            topVesselMenuOpen: false,
            allVesselsMenuOpen: false,
            topVesselRateMetrics: [
                { key: 'avg_me_per_hour', label: 'Avg ME (L/Jam)', color: '#2563EB', unit: 'L/hr', subtitle: 'Rata-rata tertinggi' },
                { key: 'avg_me_per_day', label: 'Avg ME (L/Day)', color: '#7C3AED', unit: 'L/day', subtitle: 'Rata-rata tertinggi' },
                { key: 'avg_ae_per_day', label: 'Avg AE (L/Day)', color: '#10B981', unit: 'L/day', subtitle: 'Rata-rata tertinggi' },
                { key: 'avg_l_nm', label: 'Avg L/NM', color: '#0284C7', unit: 'L/NM', subtitle: 'Rata-rata tertinggi' },
            ],
            get topVesselMetricOptions() {
                return [
                    { key: 'mfo', label: 'MFO', color: '#F59E0B', unit: 'L', subtitle: 'Konsumsi tertinggi' },
                    { key: 'hsd', label: 'HSD', color: '#0284C7', unit: 'L', subtitle: 'Konsumsi tertinggi' },
                    ...this.topVesselRateMetrics,
                ];
            },
            getTopVesselMetricConfig(metric) {
                return this.topVesselMetricOptions.find(m => m.key === metric) || this.topVesselMetricOptions[0];
            },
            isTopVesselRateActive() {
                return this.topVesselRateMetrics.some(m => m.key === this.topVesselFuel);
            },
            allVesselsModalOpen: false,
            allVesselsSearch: '',

            modalVesselYtd: null,
            modalLineMetric: 'mfo',

            // Sister Ship Analytics State
            sisterData: cfg.sisterData || { types: [], kpi: [], ytd_labels: [] },
            selectedSisterTypeId: null,
            sisterSelectorExpanded: true,
            sisterCardSearch: '',
            sisterCardCategory: 'all',
            sisterSelectedMfoProp: null,
            sisterSelectedHsdProp: null,
            sisterDetailMetric: 'mfo',
            sisterOpenMenu: null,
            sisterPrimaryMetrics: [
                { key: 'mfo', label: 'Total MFO', color: '#F59E0B' },
                { key: 'hsd', label: 'Total HSD', color: '#0284C7' },
            ],
            sisterDetailMfoMetrics: [
                { key: 'me_mfo', label: 'ME MFO', color: '#2563EB' },
                { key: 'ae_mfo', label: 'AE MFO', color: '#10B981' },
            ],
            sisterDetailHsdMetrics: [
                { key: 'me_hsd', label: 'ME HSD', color: '#2563EB' },
                { key: 'ae_hsd', label: 'AE HSD', color: '#10B981' },
            ],
            sisterRateMetrics: [
                { key: 'avg_me_per_hour', label: 'Avg ME (L/Jam)', color: '#2563EB' },
                { key: 'avg_ae_per_day', label: 'Avg AE (L/Hari)', color: '#10B981' },
                { key: 'avg_l_nm', label: 'Avg L/NM', color: '#0284C7' },
            ],
            sisterEngineMetrics: [
                { key: 'tc1_rpm', label: 'T/C 1 RPM', singleLabel: 'T/C RPM', color: '#0284C7' },
                { key: 'tc2_rpm', label: 'T/C 2 RPM', color: '#64748B' },
                { key: 'scav_air_press', label: 'Scav. Air Press (bar)', color: '#0284C7' },
                { key: 'exh_me_temp_max', label: 'M/E Exh. Temp Max (°C)', color: '#475569' },
            ],
            sisterDetailMetricOptions: [
                { key: 'mfo', label: 'Total MFO' },
                { key: 'hsd', label: 'Total HSD' },
                { key: 'me_mfo', label: 'ME MFO' },
                { key: 'ae_mfo', label: 'AE MFO' },
                { key: 'me_hsd', label: 'ME HSD' },
                { key: 'ae_hsd', label: 'AE HSD' },
                { key: 'avg_me_per_hour', label: 'Avg ME (L/Jam)' },
                { key: 'avg_ae_per_day', label: 'Avg AE (L/Hari)' },
                { key: 'avg_l_nm', label: 'Avg L/NM' },
                { key: 'tc1_rpm', label: 'T/C 1 RPM' },
                { key: 'tc2_rpm', label: 'T/C 2 RPM' },
                { key: 'scav_air_press', label: 'Scav. Air Press (bar)' },
                { key: 'exh_me_temp_max', label: 'M/E Exh. Temp Max (°C)' },
            ],

            isSisterDetailActive() {
                return ['me_mfo', 'ae_mfo', 'me_hsd', 'ae_hsd'].includes(this.sisterDetailMetric);
            },

            isSisterRateActive() {
                return ['avg_me_per_hour', 'avg_ae_per_day', 'avg_l_nm'].includes(this.sisterDetailMetric);
            },

            isSisterEngineActive() {
                return ['tc1_rpm', 'tc2_rpm', 'scav_air_press', 'exh_me_temp_max'].includes(this.sisterDetailMetric);
            },

            getAvailableSisterEngineMetrics() {
                const hasTc2 = Boolean(this.selectedSisterType?.has_tc2);
                return this.sisterEngineMetrics
                    .filter(m => hasTc2 || m.key !== 'tc2_rpm')
                    .map(m => ({
                        ...m,
                        label: (!hasTc2 && m.singleLabel) ? m.singleLabel : m.label,
                    }));
            },

            get selectedSisterType() {
                const types = this.sisterData?.types || [];
                if (!types.length) return null;
                return types.find(t => t.id === this.selectedSisterTypeId) || types[0];
            },

            init() {
                const types = this.sisterData?.types || [];
                if (types.length > 0) {
                    const firstActive = types.find(t => !t.is_non_sister && t.active_vessel_count > 0)
                        || types.find(t => !t.is_non_sister)
                        || types[0];
                    this.selectedSisterTypeId = firstActive.id;
                }

                this.chartsReady = true;
                this.$nextTick(() => {
                    this.renderMainCharts();
                    if (this.activeTab === 'sister') {
                        this.renderSisterAllCharts();
                    }
                });
            },

            switchMainTab(tab) {
                this.activeTab = tab;
                try {
                    const url = new URL(window.location.href);
                    if (tab === 'sister') {
                        url.searchParams.set('tab', 'sister');
                    } else {
                        url.searchParams.delete('tab');
                    }
                    window.history.replaceState({}, '', url.toString());
                } catch (_) {}

                this.$nextTick(() => {
                    if (tab === 'sister') {
                        this.renderSisterAllCharts();
                    } else {
                        this.renderMainCharts();
                    }
                });
            },

            openDailyModal(vessel) {
                this.vesselId = vessel;
                this.modalOpen = true;
                if (this.$refs.modalBody) this.$refs.modalBody.scrollTop = 0;
                this.loading = true;
                this.error = null;
                this.editError = '';
                this.editingRowKey = null;
                this.editRowForm = {};
                this.successMessage = '';
                this.dailyRows = [];
                this.totals = {};
                this.modalSummary = {
                    total_mfo: 0,
                    total_hsd: 0,
                    mfo_breakdown: { boiler: 0, me: 0, ae: 0 },
                    hsd_breakdown: { boiler: 0, me: 0, ae: 0, genset: 0 }
                };
                this.modalAverages = {
                    total_steam_time: 0,
                    total_steam_dist: 0,
                    total_days: 0,
                    total_me: 0,
                    total_ae: 0,
                    avg_me_per_hour: 0,
                    avg_me_per_day: 0,
                    avg_ae_per_day: 0,
                    avg_l_nm: 0
                };
                this.modalVesselYtd = null;
                this.modalLineMetric = 'mfo';

                axios.get(cfg.dailyDetailUrl || '', {
                    params: {
                        vessel_id: vessel,
                        report_month: cfg.reportMonth || ''
                    }
                })
                .then(res => {
                    this.dailyRows = res.data.daily_rows || [];
                    this.totals = res.data.totals || {};
                    if (res.data.summary) {
                        this.modalSummary = res.data.summary;
                    }
                    if (res.data.averages) {
                        this.modalAverages = res.data.averages;
                    }
                    if (res.data.vessel_ytd) {
                        this.modalVesselYtd = res.data.vessel_ytd;
                    }
                    this.reportMonthLabel = res.data.report_month_label || '';
                    this.loading = false;
                    this.$nextTick(() => {
                        this.renderModalCharts();
                    });
                })
                .catch(err => {
                    console.error('Gagal mengambil detail konsumsi harian:', err);
                    this.error = 'Gagal memuat data konsumsi harian. Silakan coba lagi.';
                    this.loading = false;
                });
            },

            closeDailyModal() {
                if (_charts.modalMfo) {
                    _charts.modalMfo.destroy();
                    _charts.modalMfo = null;
                }
                if (_charts.modalHsd) {
                    _charts.modalHsd.destroy();
                    _charts.modalHsd = null;
                }
                if (_charts.modalLine) {
                    _charts.modalLine.destroy();
                    _charts.modalLine = null;
                }

                this.modalOpen = false;
                this.editingRowKey = null;
                this.editRowForm = {};
                this.editError = '';
                this.successMessage = '';
                this.dailyRows = [];
            },

            getRowKey(row) {
                return row.id ? String(row.id) : (row.date + '-' + row.session_type);
            },

            startEdit(row) {
                this.editingRowKey = this.getRowKey(row);
                this.editRowForm = {
                    me_mfo: row.me_mfo ?? 0,
                    me_hsd: row.me_hsd ?? 0,
                    ae_mfo: row.ae_mfo ?? 0,
                    ae_hsd: row.ae_hsd ?? 0,
                    boiler_hsd: row.boiler_hsd ?? 0,
                    boiler_mfo: row.boiler_mfo ?? 0,
                    genset_consum_hsd: row.genset_consum_hsd ?? 0,
                    saving: false
                };
                this.editError = '';
                this.successMessage = '';
            },

            cancelEdit() {
                this.editingRowKey = null;
                this.editRowForm = {};
                this.editError = '';
            },

            saveRow(row) {
                const fuelKeys = ['me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_hsd', 'boiler_mfo', 'genset_consum_hsd'];
                this.editError = '';
                for (const k of fuelKeys) {
                    if (this.editRowForm[k] < 0) {
                        this.editError = 'Nilai konsumsi tidak boleh negatif.';
                        return;
                    }
                }

                this.editRowForm.saving = true;

                const payload = {
                    vessel_id: this.vesselId,
                    report_date: row.date,
                    session_type: row.session_type,
                    report_month: cfg.reportMonth || '',
                    me_mfo: this.editRowForm.me_mfo,
                    me_hsd: this.editRowForm.me_hsd,
                    ae_mfo: this.editRowForm.ae_mfo,
                    ae_hsd: this.editRowForm.ae_hsd,
                    boiler_hsd: this.editRowForm.boiler_hsd,
                    boiler_mfo: this.editRowForm.boiler_mfo,
                    genset_consum_hsd: this.editRowForm.genset_consum_hsd,
                };

                axios.post(cfg.dailyDetailUpdateUrl || '', payload)
                .then(res => {
                    for (const k of fuelKeys) {
                        row[k] = Number(this.editRowForm[k]) || 0;
                    }

                    if (res.data.totals) {
                        this.totals = res.data.totals;
                    }

                    if (res.data.averages) {
                        this.modalAverages = res.data.averages;
                    }

                    if (res.data.vessel_ytd) {
                        this.modalVesselYtd = res.data.vessel_ytd;
                    }

                    if (res.data.summary || res.data.vessel_ytd) {
                        this.renderModalCharts();
                    }

                    if (res.data.dashboard_vessel_totals) {
                        for (const k of fuelKeys) {
                            const cell = document.getElementById(`cell-${this.vesselId}-${k}`);
                            if (cell) {
                                const span = cell.querySelector('span') || cell;
                                span.textContent = this.formatNumber(res.data.dashboard_vessel_totals[k]);
                            }
                        }
                    }

                    if (res.data.dashboard_grand_totals) {
                        for (const k of fuelKeys) {
                            const footer = document.getElementById(`footer-total-${k}`);
                            if (footer) {
                                const span = footer.querySelector('span') || footer;
                                span.textContent = this.formatNumber(res.data.dashboard_grand_totals[k]);
                            }
                        }
                    }

                    if (res.data.ytd_chart_data) {
                        this.ytdChartData = res.data.ytd_chart_data;
                    }

                    if (res.data.dashboard_grand_summary) {
                        this.mainSummary = res.data.dashboard_grand_summary;
                        this.renderMainCharts();
                    } else if (res.data.ytd_chart_data) {
                        this.renderYtdBarChart();
                    }

                    if (res.data.sister_analysis_data) {
                        this.sisterData = res.data.sister_analysis_data;
                        if (this.activeTab === 'sister') {
                            this.$nextTick(() => {
                                this.renderSisterAllCharts();
                            });
                        }
                    }

                    this.successMessage = `Data konsumsi tanggal ${row.date_label} (${row.position_label}) berhasil disimpan.`;
                    this.editError = '';
                    this.editingRowKey = null;
                    this.editRowForm = {};

                    setTimeout(() => {
                        this.successMessage = '';
                    }, 4000);
                })
                .catch(err => {
                    console.error('Gagal menyimpan konsumsi harian:', err);
                    this.editError = err.response?.data?.message || 'Terjadi kesalahan saat menyimpan data.';
                    this.editRowForm.saving = false;
                });
            },

            formatNumber(val) {
                if (val === null || val === undefined || isNaN(val)) return '0';
                return _fmtNum.format(Number(val));
            },

            getPercentage(val, total) {
                if (!total || Number(total) <= 0.00001) return '0%';
                const pct = ((Number(val || 0) / Number(total)) * 100).toFixed(1);
                return pct + '%';
            },

            buildDoughnutChart(canvas, labels, data, colors) {
                const ctx = canvas.getContext('2d');
                if (!ctx) return null;

                const total = data.reduce((acc, curr) => acc + (Number(curr) || 0), 0);
                const isZero = total <= 0.00001;
                const chartData = isZero ? [1] : data;
                const chartLabels = isZero ? ['Tidak ada konsumsi'] : labels;
                const chartColors = isZero ? ['#E5E7EB'] : colors;

                return new Chart(ctx, {
                    type: 'doughnut',
                    data: {
                        labels: chartLabels,
                        datasets: [{
                            data: chartData,
                            backgroundColor: chartColors,
                            borderWidth: 2,
                            borderColor: '#ffffff',
                            hoverOffset: isZero ? 0 : 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '65%',
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                enabled: !isZero,
                                callbacks: {
                                    label: (context) => {
                                        const val = Number(context.raw || 0);
                                        const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0';
                                        return ` ${context.label}: ${this.formatNumber(val)} L (${pct}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
            },

            renderMainCharts() {
                this.$nextTick(() => {
                    const mfoCanvas = document.getElementById('mainMfoChart');
                    if (mfoCanvas) {
                        const mfoData = [
                            this.mainSummary.mfo_breakdown.boiler || 0,
                            this.mainSummary.mfo_breakdown.me || 0,
                            this.mainSummary.mfo_breakdown.ae || 0
                        ];

                        if (_charts.mainMfo) {
                            _charts.mainMfo.data.datasets[0].data = mfoData;
                            _charts.mainMfo.update();
                        } else {
                            const mfoLabels = ['Boiler MFO', 'ME MFO', 'AE MFO'];
                            const mfoColors = ['#F59E0B', '#2563EB', '#10B981'];
                            _charts.mainMfo = this.buildDoughnutChart(mfoCanvas, mfoLabels, mfoData, mfoColors);
                        }
                    }

                    const hsdCanvas = document.getElementById('mainHsdChart');
                    if (hsdCanvas) {
                        const hsdData = [
                            this.mainSummary.hsd_breakdown.boiler || 0,
                            this.mainSummary.hsd_breakdown.me || 0,
                            this.mainSummary.hsd_breakdown.ae || 0,
                            this.mainSummary.hsd_breakdown.genset || 0
                        ];

                        if (_charts.mainHsd) {
                            _charts.mainHsd.data.datasets[0].data = hsdData;
                            _charts.mainHsd.update();
                        } else {
                            const hsdLabels = ['Boiler HSD', 'ME HSD', 'AE HSD', 'Genset Consumption'];
                            const hsdColors = ['#EA580C', '#2563EB', '#10B981', '#7C3AED'];
                            _charts.mainHsd = this.buildDoughnutChart(hsdCanvas, hsdLabels, hsdData, hsdColors);
                        }
                    }

                    this.renderYtdBarChart();
                    this.renderTopVesselChart();
                });
            },

            getYtdMetricConfig(metric) {
                return this.ytdMetricOptions.find(m => m.key === metric) || this.ytdMetricOptions[0];
            },

            isYtdDetailActive() {
                return [...this.ytdDetailMfoMetrics, ...this.ytdDetailHsdMetrics].some(m => m.key === this.ytdMetric);
            },

            isYtdRateActive() {
                return this.ytdRateMetrics.some(m => m.key === this.ytdMetric);
            },

            getCurrentMonthVesselCount() {
                const counts = this.ytdChartData?.vessel_counts || [];
                if (!counts.length) return Number(cfg.defaultVesselCount || 0);
                return counts[counts.length - 1] ?? 0;
            },

            getCurrentMonthCutoffLabel() {
                const cutoffs = this.ytdChartData?.cutoff_labels || [];
                if (!cutoffs.length) return '';
                return cutoffs[cutoffs.length - 1] || '';
            },

            hasYtdChartData() {
                const counts = this.ytdChartData?.vessel_counts || [];
                return counts.some(c => Number(c) > 0);
            },

            hasTopVesselData() {
                const fuel = this.topVesselFuel;
                const items = (this.topVesselData && this.topVesselData[fuel]) ? this.topVesselData[fuel] : [];
                return items.some(i => Number(i.total || 0) > 0);
            },

            formatMoM(curr, prev) {
                const c = Number(curr || 0);
                const p = Number(prev || 0);
                if (p <= 0 || c <= 0) return null;
                const pct = ((c - p) / p) * 100;
                const sign = pct > 0 ? '+' : '';
                return `${sign}${pct.toFixed(1).replace('.', ',')}%`;
            },

            setYtdMetric(metric) {
                if (['all', 'mfo', 'hsd'].includes(metric)) {
                    this.ytdFuelScope = metric;
                }
                this.ytdMetric = metric;
                this.ytdOpenMenu = null;
                this.renderYtdBarChart();
            },

            get selectedYtdVesselMonth() {
                const details = this.ytdChartData?.vessel_details || [];
                if (!details.length) return null;
                return details[this.ytdVesselMonthIdx] || details[details.length - 1];
            },

            openYtdVesselModal(monthIndex = null) {
                const details = this.ytdChartData?.vessel_details || [];
                if (!details.length) return;
                const targetIdx = (monthIndex !== null && monthIndex !== undefined && details[monthIndex])
                    ? monthIndex
                    : details.length - 1;
                this.ytdVesselMonthIdx = targetIdx;
                this.ytdVesselModalTab = details[targetIdx]?.prev_month_short ? 'diff' : 'active';
                this.ytdVesselSearch = '';
                this.ytdVesselModalOpen = true;
            },

            selectYtdVesselMonth(monthIndex) {
                const details = this.ytdChartData?.vessel_details || [];
                if (!details[monthIndex]) return;
                this.ytdVesselMonthIdx = monthIndex;
                this.ytdVesselSearch = '';
                if (!details[monthIndex].prev_month_short && this.ytdVesselModalTab === 'diff') {
                    this.ytdVesselModalTab = 'active';
                }
            },

            closeYtdVesselModal() {
                this.ytdVesselModalOpen = false;
                this.ytdVesselSearch = '';
            },

            formatYtdVesselDiffLabel(detail) {
                if (!detail || !detail.prev_month_short || detail.prev_count === null || detail.prev_count === undefined) {
                    return '';
                }
                const diff = Number(detail.count || 0) - Number(detail.prev_count || 0);
                if (diff === 0) return `sama dengan ${detail.prev_month_short}`;
                return `${diff > 0 ? '+' : ''}${diff} vs ${detail.prev_month_short}`;
            },

            getFilteredYtdActiveVessels() {
                const list = this.selectedYtdVesselMonth?.active || [];
                const q = (this.ytdVesselSearch || '').trim().toLowerCase();
                if (!q) return list;
                return list.filter(v =>
                    (v.id || '').toLowerCase().includes(q) || (v.name || '').toLowerCase().includes(q)
                );
            },

            getFilteredYtdInactiveVessels() {
                const list = this.selectedYtdVesselMonth?.inactive_master || [];
                const q = (this.ytdVesselSearch || '').trim().toLowerCase();
                if (!q) return list;
                return list.filter(v =>
                    (v.id || '').toLowerCase().includes(q) || (v.name || '').toLowerCase().includes(q)
                );
            },

            renderYtdBarChart() {
                const canvas = document.getElementById('mainYtdBarChart');
                if (!canvas || !this.ytdChartData || !this.hasYtdChartData()) return;

                const rawLabels = this.ytdChartData.labels || [];
                const vesselCounts = this.ytdChartData.vessel_counts || [];
                const partialFlags = this.ytdChartData.partial_flags || [];
                const cutoffLabels = this.ytdChartData.cutoff_labels || [];
                const projectedMetrics = this.ytdChartData.projected_metrics || {};

                const labels = rawLabels.map((lbl, idx) => {
                    const line1 = partialFlags[idx] && cutoffLabels[idx] ? cutoffLabels[idx] : lbl;
                    const line2 = `${vesselCounts[idx] ?? 0} kapal`;
                    return [line1, line2];
                });

                const buildBarColors = (values, baseColor) => values.map((_, idx) =>
                    partialFlags[idx] ? _createHatchPattern(baseColor) : baseColor
                );

                let datasets = [];
                let projectedSeries = [];

                if (this.ytdMetric === 'all') {
                    const mfoData = this.ytdChartData.metrics?.mfo || this.ytdChartData.mfo || [];
                    const hsdData = this.ytdChartData.metrics?.hsd || this.ytdChartData.hsd || [];
                    const mfoProj = projectedMetrics.mfo || [];
                    const hsdProj = projectedMetrics.hsd || [];
                    projectedSeries = [mfoProj, hsdProj];

                    datasets = [
                        {
                            label: 'MFO',
                            data: mfoData,
                            _baseColor: '#F59E0B',
                            backgroundColor: buildBarColors(mfoData, '#F59E0B'),
                            borderColor: '#F59E0B',
                            borderWidth: 0,
                            borderRadius: 4,
                            maxBarThickness: 26,
                        },
                        {
                            label: 'HSD',
                            data: hsdData,
                            _baseColor: '#0284C7',
                            backgroundColor: buildBarColors(hsdData, '#0284C7'),
                            borderColor: '#0284C7',
                            borderWidth: 0,
                            borderRadius: 4,
                            maxBarThickness: 26,
                        }
                    ];
                } else {
                    const metricCfg = this.getYtdMetricConfig(this.ytdMetric);
                    const metricData = (this.ytdChartData.metrics && this.ytdChartData.metrics[this.ytdMetric])
                        ? this.ytdChartData.metrics[this.ytdMetric]
                        : [];
                    const metricProj = projectedMetrics[this.ytdMetric] || [];
                    projectedSeries = [metricProj];

                    datasets = [
                        {
                            label: metricCfg.label,
                            data: metricData,
                            _baseColor: metricCfg.color,
                            backgroundColor: buildBarColors(metricData, metricCfg.color),
                            borderColor: metricCfg.color,
                            borderWidth: 0,
                            borderRadius: 4,
                            maxBarThickness: 32,
                        }
                    ];
                }

                let maxAll = 0;
                datasets.forEach((ds, dsIdx) => {
                    (ds.data || []).forEach(v => {
                        if (Number(v || 0) > maxAll) maxAll = Number(v || 0);
                    });
                    (projectedSeries[dsIdx] || []).forEach(pv => {
                        if (pv !== null && pv !== undefined && Number(pv) > maxAll) maxAll = Number(pv);
                    });
                });
                const suggestedMax = maxAll > 0 ? maxAll * 1.16 : undefined;
                const unit = this.getYtdMetricConfig(this.ytdMetric).unit;

                if (_charts.mainYtd) {
                    _charts.mainYtd.data.labels = labels;
                    _charts.mainYtd.data.datasets = datasets;
                    _charts.mainYtd.options.plugins.ytdMeta = { partialFlags, projectedSeries, unit };
                    _charts.mainYtd.options.scales.y.suggestedMax = suggestedMax;
                    _charts.mainYtd.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.mainYtd = new Chart(ctx, {
                    type: 'bar',
                    plugins: [_crosshairPlugin, _ytdBarAnnotationsPlugin],
                    data: { labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { top: 14 } },
                        interaction: { intersect: false, mode: 'index' },
                        onClick: (e, elements) => {
                            if (elements && elements.length > 0) {
                                this.openYtdVesselModal(elements[0].index);
                            }
                        },
                        onHover: (event, elements) => {
                            const target = event?.native?.target;
                            if (target) {
                                target.style.cursor = (elements && elements.length > 0) ? 'pointer' : 'default';
                            }
                        },
                        plugins: {
                            ytdMeta: { partialFlags, projectedSeries, unit },
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    title: (tooltipItems) => {
                                        const idx = tooltipItems[0]?.dataIndex ?? 0;
                                        const mLabel = (this.ytdChartData?.labels || [])[idx] || '';
                                        const yr = this.ytdChartData?.year || '';
                                        const cutoff = (this.ytdChartData?.cutoff_labels || [])[idx];
                                        return cutoff
                                            ? `${mLabel} ${yr} (${cutoff})`.trim()
                                            : `${mLabel} ${yr}`.trim();
                                    },
                                    label: (ctx) => {
                                        const idx = ctx.dataIndex;
                                        const curUnit = this.getYtdMetricConfig(this.ytdMetric).unit;
                                        const isPartial = !!(this.ytdChartData?.partial_flags || [])[idx];
                                        let line = ` ${ctx.dataset.label}: ${this.formatNumber(ctx.raw)} ${curUnit}`;
                                        if (idx > 0) {
                                            const prevLabel = (this.ytdChartData?.labels || [])[idx - 1] || '';
                                            const prevVal = ctx.dataset.data[idx - 1];
                                            const mom = this.formatMoM(ctx.raw, prevVal);
                                            if (mom) {
                                                line += isPartial
                                                    ? ` (${mom} vs ${prevLabel}, parsial)`
                                                    : ` (${mom} vs ${prevLabel})`;
                                            }
                                        }
                                        return line;
                                    },
                                    afterBody: (tooltipItems) => {
                                        const idx = tooltipItems[0]?.dataIndex ?? 0;
                                        const isPartial = !!(this.ytdChartData?.partial_flags || [])[idx];
                                        if (!isPartial) return [];

                                        const curUnit = this.getYtdMetricConfig(this.ytdMetric).unit;
                                        const projMap = this.ytdChartData?.projected_metrics || {};
                                        const lines = [];
                                        if (this.ytdMetric === 'all') {
                                            const pMfo = projMap.mfo?.[idx];
                                            const pHsd = projMap.hsd?.[idx];
                                            if (pMfo) lines.push(` Proyeksi MFO: ~${_formatCompactAxisId(pMfo, curUnit)}`);
                                            if (pHsd) lines.push(` Proyeksi HSD: ~${_formatCompactAxisId(pHsd, curUnit)}`);
                                        } else {
                                            const pVal = projMap[this.ytdMetric]?.[idx];
                                            if (pVal) {
                                                let pLine = ` Proyeksi penuh: ~${_formatCompactAxisId(pVal, curUnit)}`;
                                                if (idx > 0) {
                                                    const prevLabel = (this.ytdChartData?.labels || [])[idx - 1] || '';
                                                    const prevVal = (this.ytdChartData?.metrics?.[this.ytdMetric] || [])[idx - 1];
                                                    const projMom = this.formatMoM(pVal, prevVal);
                                                    if (projMom) pLine += ` (${projMom} vs ${prevLabel})`;
                                                }
                                                lines.push(pLine);
                                            }
                                        }
                                        return lines;
                                    },
                                    footer: (tooltipItems) => {
                                        const idx = tooltipItems[0]?.dataIndex ?? 0;
                                        const counts = this.ytdChartData?.vessel_counts || [];
                                        const details = this.ytdChartData?.vessel_details || [];
                                        const detail = details[idx] || null;
                                        const vCount = counts[idx] ?? 0;
                                        const lines = [];

                                        if (idx > 0 && counts[idx - 1] > 0) {
                                            const diff = vCount - counts[idx - 1];
                                            const prevLabel = (this.ytdChartData?.labels || [])[idx - 1] || '';
                                            const diffStr = diff === 0 ? `sama dengan ${prevLabel}` : `${diff > 0 ? '+' : ''}${diff} vs ${prevLabel}`;
                                            lines.push(`Kapal aktif: ${vCount} kapal (${diffStr})`);

                                            if (detail) {
                                                const dropped = detail.dropped || [];
                                                const added = detail.added || [];
                                                if (dropped.length > 0) {
                                                    const preview = dropped.slice(0, 5).map(v => v.id).join(', ');
                                                    const extra = dropped.length > 5 ? ` +${dropped.length - 5} lainnya` : '';
                                                    lines.push(`Tidak aktif vs ${prevLabel} (${dropped.length}): ${preview}${extra}`);
                                                }
                                                if (added.length > 0) {
                                                    const preview = added.slice(0, 5).map(v => v.id).join(', ');
                                                    const extra = added.length > 5 ? ` +${added.length - 5} lainnya` : '';
                                                    lines.push(`Baru aktif vs ${prevLabel} (${added.length}): ${preview}${extra}`);
                                                }
                                            }
                                        } else {
                                            lines.push(`Kapal aktif: ${vCount} kapal`);
                                        }

                                        lines.push('Klik chart untuk rincian kapal');
                                        return lines;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis(),
                            y: _buildValueAxis({
                                suggestedMax,
                                unitResolver: () => this.getYtdMetricConfig(this.ytdMetric).unit,
                            }),
                        }
                    }
                });
            },

            renderTopVesselChart() {
                const canvas = document.getElementById('mainTopVesselChart');
                if (!canvas || !this.topVesselData || !this.hasTopVesselData()) return;

                const fuel = this.topVesselFuel;
                const metricCfg = this.getTopVesselMetricConfig(fuel);
                const items = (this.topVesselData && this.topVesselData[fuel]) ? this.topVesselData[fuel] : [];
                const sorted = [...items];
                const labels = sorted.map(i => {
                    const name = (i.vessel_name || i.vessel_id || '').trim();
                    return name.length > 22 ? name.slice(0, 21) + '…' : name;
                });
                const data = sorted.map(i => i.total);
                const barColors = sorted.map(() => metricCfg.color);

                if (_charts.mainTopVessel) {
                    _charts.mainTopVessel._vesselItems = sorted;
                    _charts.mainTopVessel.data.labels = labels;
                    _charts.mainTopVessel.data.datasets[0].data = data;
                    _charts.mainTopVessel.data.datasets[0].backgroundColor = barColors;
                    _charts.mainTopVessel.options.plugins.topVesselMeta = { unit: metricCfg.unit };
                    _charts.mainTopVessel.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.mainTopVessel = new Chart(ctx, {
                    type: 'bar',
                    plugins: [_topVesselEndLabelsPlugin],
                    data: {
                        labels,
                        datasets: [{
                            data,
                            backgroundColor: barColors,
                            borderRadius: 4,
                            maxBarThickness: 18,
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { right: 86 } },
                        plugins: {
                            topVesselMeta: { unit: metricCfg.unit },
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    title: (tooltipItems) => {
                                        const idx = tooltipItems[0]?.dataIndex ?? 0;
                                        const item = tooltipItems[0]?.chart?._vesselItems?.[idx];
                                        if (!item) return tooltipItems[0]?.label || '';
                                        return item.vessel_name && item.vessel_name !== item.vessel_id
                                            ? `${item.vessel_name} (${item.vessel_id})`
                                            : item.vessel_id;
                                    },
                                    label: (ctx) => {
                                        const activeCfg = this.getTopVesselMetricConfig(this.topVesselFuel);
                                        return ` ${activeCfg.label}: ${this.formatNumber(ctx.raw)} ${activeCfg.unit}`;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: _buildCategoryAxis({ color: '#0F172A', fontSize: 11, fontWeight: '500' }),
                            x: _buildValueAxis({
                                unitResolver: () => this.getTopVesselMetricConfig(this.topVesselFuel).unit,
                            }),
                        }
                    }
                });
                _charts.mainTopVessel._vesselItems = sorted;
            },

            setTopVesselFuel(fuel) {
                this.topVesselFuel = fuel;
                this.topVesselMenuOpen = false;
                this.allVesselsMenuOpen = false;
                this.renderTopVesselChart();
                if (this.allVesselsModalOpen) {
                    this.renderAllVesselsChart();
                }
            },

            renderModalCharts() {
                this.$nextTick(() => {
                    const mfoCanvas = document.getElementById('modalMfoChart');
                    if (mfoCanvas) {
                        const mfoData = [
                            this.modalSummary.mfo_breakdown.boiler || 0,
                            this.modalSummary.mfo_breakdown.me || 0,
                            this.modalSummary.mfo_breakdown.ae || 0
                        ];

                        if (_charts.modalMfo) {
                            _charts.modalMfo.data.datasets[0].data = mfoData;
                            _charts.modalMfo.update();
                        } else {
                            const mfoLabels = ['Boiler MFO', 'ME MFO', 'AE MFO'];
                            const mfoColors = ['#F59E0B', '#2563EB', '#10B981'];
                            _charts.modalMfo = this.buildDoughnutChart(mfoCanvas, mfoLabels, mfoData, mfoColors);
                        }
                    }

                    const hsdCanvas = document.getElementById('modalHsdChart');
                    if (hsdCanvas) {
                        const hsdData = [
                            this.modalSummary.hsd_breakdown.boiler || 0,
                            this.modalSummary.hsd_breakdown.me || 0,
                            this.modalSummary.hsd_breakdown.ae || 0,
                            this.modalSummary.hsd_breakdown.genset || 0
                        ];

                        if (_charts.modalHsd) {
                            _charts.modalHsd.data.datasets[0].data = hsdData;
                            _charts.modalHsd.update();
                        } else {
                            const hsdLabels = ['Boiler HSD', 'ME HSD', 'AE HSD', 'Genset Consumption'];
                            const hsdColors = ['#EA580C', '#2563EB', '#10B981', '#7C3AED'];
                            _charts.modalHsd = this.buildDoughnutChart(hsdCanvas, hsdLabels, hsdData, hsdColors);
                        }
                    }

                    this.renderModalLineChart();
                });
            },

            setModalLineMetric(metric) {
                this.modalLineMetric = metric;
                this.$nextTick(() => {
                    this.renderModalLineChart();
                });
            },

            renderModalLineChart() {
                const canvas = document.getElementById('modalYtdLineChart');
                if (!canvas || !this.modalVesselYtd) return;

                const metric = this.modalLineMetric;
                const metricConfigs = {
                    mfo: { label: 'Total MFO', color: '#F59E0B', bg: 'rgba(245, 158, 11, 0.12)' },
                    hsd: { label: 'Total HSD', color: '#0284C7', bg: 'rgba(2, 132, 199, 0.12)' },
                    me_mfo: { label: 'ME MFO', color: '#2563EB', bg: 'rgba(37, 99, 235, 0.12)' },
                    ae_mfo: { label: 'AE MFO', color: '#10B981', bg: 'rgba(16, 185, 129, 0.12)' },
                    me_hsd: { label: 'ME HSD', color: '#2563EB', bg: 'rgba(37, 99, 235, 0.12)' },
                    ae_hsd: { label: 'AE HSD', color: '#10B981', bg: 'rgba(16, 185, 129, 0.12)' },
                };

                const metricCfg = metricConfigs[metric] || metricConfigs.mfo;
                const labels = this.modalVesselYtd.labels || [];
                const data = (this.modalVesselYtd.metrics && this.modalVesselYtd.metrics[metric]) ? this.modalVesselYtd.metrics[metric] : [];

                if (_charts.modalLine) {
                    const ds = _charts.modalLine.data.datasets[0];
                    _charts.modalLine.data.labels = labels;
                    ds.label = metricCfg.label;
                    ds.data = data;
                    ds.borderColor = metricCfg.color;
                    ds.backgroundColor = metricCfg.bg;
                    ds.pointBackgroundColor = metricCfg.color;
                    _charts.modalLine.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.modalLine = new Chart(ctx, {
                    type: 'line',
                    plugins: [_crosshairPlugin],
                    data: {
                        labels,
                        datasets: [{
                            label: metricCfg.label,
                            data,
                            borderColor: metricCfg.color,
                            backgroundColor: metricCfg.bg,
                            fill: true,
                            tension: 0.3,
                            pointBackgroundColor: metricCfg.color,
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 1.5,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { intersect: false, mode: 'index' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    label: (context) => {
                                        const val = context.parsed.y !== null ? context.parsed.y : 0;
                                        return ` ${context.dataset.label}: ${this.formatNumber(val)} L`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis(),
                            y: _buildValueAxis({ unit: 'L' }),
                        }
                    }
                });
            },

            openAllVesselsModal() {
                this.allVesselsModalOpen = true;
                this.$nextTick(() => {
                    this.renderAllVesselsChart();
                });
            },

            closeAllVesselsModal() {
                if (_charts.allVessels) {
                    _charts.allVessels.stop();
                    _charts.allVessels.destroy();
                    _charts.allVessels = null;
                }
                this.allVesselsMenuOpen = false;
                this.allVesselsModalOpen = false;
            },

            getAllVesselsList() {
                const key = `all_${this.topVesselFuel}`;
                return (this.topVesselData && this.topVesselData[key]) ? this.topVesselData[key] : [];
            },

            renderAllVesselsChart() {
                const canvas = document.getElementById('allVesselsChart');
                if (!canvas || !this.topVesselData) return;

                const fuel = this.topVesselFuel;
                const metricCfg = this.getTopVesselMetricConfig(fuel);
                const key = `all_${fuel}`;
                const items = (this.topVesselData && this.topVesselData[key]) ? this.topVesselData[key] : [];
                if (items.length === 0) return;

                const sorted = [...items];
                const labels = sorted.map(i => {
                    const name = (i.vessel_name && i.vessel_name !== i.vessel_id)
                        ? `${i.vessel_name} (${i.vessel_id})`
                        : i.vessel_id;
                    return name.length > 28 ? name.slice(0, 27) + '…' : name;
                });
                const data = sorted.map(i => i.total);
                const barColors = sorted.map(() => metricCfg.color);

                if (_charts.allVessels) {
                    _charts.allVessels._vesselItems = sorted;
                    _charts.allVessels.data.labels = labels;
                    _charts.allVessels.data.datasets[0].data = data;
                    _charts.allVessels.data.datasets[0].backgroundColor = barColors;
                    _charts.allVessels.options.plugins.topVesselMeta = { unit: metricCfg.unit };
                    _charts.allVessels.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.allVessels = new Chart(ctx, {
                    type: 'bar',
                    plugins: [_topVesselEndLabelsPlugin],
                    data: {
                        labels,
                        datasets: [{
                            data,
                            backgroundColor: barColors,
                            borderRadius: 4,
                            maxBarThickness: 18,
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        layout: { padding: { right: 86 } },
                        onClick: (e, elements, chart) => {
                            if (elements && elements.length > 0) {
                                const index = elements[0].index;
                                const vesselId = chart._vesselItems?.[index]?.vessel_id;
                                if (vesselId) {
                                    this.closeAllVesselsModal();
                                    this.openDailyModal(vesselId);
                                }
                            }
                        },
                        plugins: {
                            topVesselMeta: { unit: metricCfg.unit },
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    title: (tooltipItems) => {
                                        const idx = tooltipItems[0]?.dataIndex ?? 0;
                                        const item = tooltipItems[0]?.chart?._vesselItems?.[idx];
                                        if (!item) return '';
                                        return item.vessel_name && item.vessel_name !== item.vessel_id
                                            ? `${item.vessel_name} (${item.vessel_id})`
                                            : item.vessel_id;
                                    },
                                    label: (ctx) => {
                                        const activeCfg = this.getTopVesselMetricConfig(this.topVesselFuel);
                                        return ` ${activeCfg.label}: ${this.formatNumber(ctx.raw)} ${activeCfg.unit} (Klik untuk detail)`;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: _buildCategoryAxis({ color: '#0F172A', fontSize: 11, fontWeight: '500' }),
                            x: _buildValueAxis({
                                maxTicksLimit: 5,
                                unitResolver: () => this.getTopVesselMetricConfig(this.topVesselFuel).unit,
                            }),
                        }
                    }
                });
                _charts.allVessels._vesselItems = sorted;
            },

            // =========================================================================
            // SISTER SHIP ANALYTICS METHODS
            // =========================================================================
            isRateMetric(metric) {
                return ['avg_me_per_hour', 'avg_ae_per_day', 'avg_l_nm'].includes(metric);
            },

            isTelemetryMetric(metric) {
                return ['tc1_rpm', 'tc2_rpm', 'scav_air_press', 'exh_me_temp_min', 'exh_me_temp_max', 'exh_me_temp_spread'].includes(metric);
            },

            isNeutralDeviationMetric(metric) {
                return ['tc1_rpm', 'tc2_rpm', 'scav_air_press'].includes(metric);
            },

            resolveSnapshotMetricKey(metric) {
                if (metric === 'mfo') return 'total_mfo';
                if (metric === 'hsd') return 'total_hsd';
                return metric;
            },

            getMetricLabel(metric) {
                const map = {
                    mfo: 'Total MFO',
                    hsd: 'Total HSD',
                    me_mfo: 'ME MFO',
                    ae_mfo: 'AE MFO',
                    me_hsd: 'ME HSD',
                    ae_hsd: 'AE HSD',
                    avg_me_per_hour: 'Avg ME (L/Jam)',
                    avg_ae_per_day: 'Avg AE+Genset (L/Hari)',
                    avg_l_nm: 'Avg L/NM',
                    tc1_rpm: this.selectedSisterType?.has_tc2 ? 'T/C 1 RPM' : 'T/C RPM',
                    tc2_rpm: 'T/C 2 RPM',
                    scav_air_press: 'Scavenge Air Pressure',
                    exh_me_temp_max: 'M/E Exhaust Temp Max',
                };
                return map[metric] || metric;
            },

            getMetricUnit(metric) {
                if (metric === 'avg_me_per_hour') return 'L/hr';
                if (metric === 'avg_ae_per_day') return 'L/day';
                if (metric === 'avg_l_nm') return 'L/NM';
                if (metric === 'tc1_rpm' || metric === 'tc2_rpm') return 'RPM';
                if (metric === 'scav_air_press') return 'bar';
                if (metric === 'exh_me_temp_max' || metric === 'exh_me_temp_min') return '°C';
                return 'L';
            },

            formatEngineMetric(val, metric) {
                if (val === null || val === undefined || val === '' || isNaN(val)) return '-';
                const num = Number(val);
                if (metric === 'scav_air_press') return _fmtDec2.format(num);
                if (['tc1_rpm', 'tc2_rpm', 'exh_me_temp_min', 'exh_me_temp_max', 'exh_me_temp_spread'].includes(metric)) {
                    return _fmtInt.format(Math.round(num));
                }
                return this.formatNumber(num);
            },

            formatExhaustRange(minVal, maxVal) {
                const hasMin = minVal !== null && minVal !== undefined && !isNaN(minVal);
                const hasMax = maxVal !== null && maxVal !== undefined && !isNaN(maxVal);
                if (!hasMin && !hasMax) return '-';
                if (hasMin && hasMax) {
                    const minNum = Math.round(Number(minVal));
                    const maxNum = Math.round(Number(maxVal));
                    if (minNum === maxNum) return `${_fmtInt.format(maxNum)} °C`;
                    return `${_fmtInt.format(minNum)}–${_fmtInt.format(maxNum)} °C`;
                }
                const val = hasMax ? Number(maxVal) : Number(minVal);
                return `${_fmtInt.format(Math.round(val))} °C`;
            },

            formatSisterTcSummary(averages, hasTc2) {
                if (!averages) return '-';
                const tc1 = averages.tc1_rpm;
                const tc2 = averages.tc2_rpm;
                const has1 = tc1 !== null && tc1 !== undefined && !isNaN(tc1);
                const has2 = hasTc2 && tc2 !== null && tc2 !== undefined && !isNaN(tc2);
                if (has1 && has2) {
                    return `${_fmtInt.format(Math.round(Number(tc1)))} / ${_fmtInt.format(Math.round(Number(tc2)))} RPM`;
                }
                if (has1) return `${_fmtInt.format(Math.round(Number(tc1)))} RPM`;
                if (has2) return `${_fmtInt.format(Math.round(Number(tc2)))} RPM`;
                return '-';
            },

            hasSisterEngineMetricData(kind) {
                const vessels = this.selectedSisterType?.vessels || [];
                if (kind === 'tc') {
                    return vessels.some(v =>
                        (v.metrics?.tc1_rpm !== null && v.metrics?.tc1_rpm !== undefined)
                        || (v.metrics?.tc2_rpm !== null && v.metrics?.tc2_rpm !== undefined)
                    );
                }
                return vessels.some(v => v.metrics?.[kind] !== null && v.metrics?.[kind] !== undefined);
            },

            formatDeviation(val) {
                if (val === null || val === undefined || isNaN(val)) return '-';
                const num = Number(val);
                const sign = num > 0 ? '+' : '';
                return `${sign}${num.toFixed(1)}%`;
            },

            getDeviationBadgeClass(val, metric = null) {
                if (val === null || val === undefined || isNaN(val)) {
                    return 'bg-gray-100 text-gray-500';
                }
                const num = Number(val);
                if (metric && this.isNeutralDeviationMetric(metric)) {
                    return 'bg-gray-100 text-gray-700 border border-gray-200';
                }
                if (num > 5) {
                    return 'bg-rose-100 text-rose-800 border border-rose-200';
                }
                if (num < -5) {
                    return 'bg-emerald-100 text-emerald-800 border border-emerald-200';
                }
                return 'bg-gray-100 text-gray-700 border border-gray-200';
            },

            getFilteredSisterCards() {
                const types = this.sisterData?.types || [];
                const q = (this.sisterCardSearch || '').trim().toLowerCase();

                return types.filter(t => {
                    if (this.sisterCardCategory === 'sister' && t.is_non_sister) return false;
                    if (this.sisterCardCategory === 'non-sister' && !t.is_non_sister) return false;

                    if (!q) return true;

                    const nameMatch = (t.name || '').toLowerCase().includes(q);
                    const vesselMatch = (t.vessels || []).some(v =>
                        (v.vessel_id || '').toLowerCase().includes(q)
                    );
                    return nameMatch || vesselMatch;
                });
            },

            selectSisterType(typeId) {
                this.selectedSisterTypeId = typeId;
                if (this.sisterDetailMetric === 'tc2_rpm' && !this.selectedSisterType?.has_tc2) {
                    this.sisterDetailMetric = 'tc1_rpm';
                }
                this.$nextTick(() => {
                    this.renderSisterDetailCharts();
                });
            },

            setSisterDetailMetric(metric) {
                this.sisterDetailMetric = metric;
                this.$nextTick(() => {
                    this.renderSisterTypeTrendChart();
                    this.renderSisterTypeVesselBarChart();
                });
            },

            renderSisterAllCharts() {
                this.$nextTick(() => {
                    this.renderSisterDetailCharts();
                });
            },

            renderSisterDetailCharts() {
                this.$nextTick(() => {
                    const sType = this.selectedSisterType;
                    if (!sType) return;

                    this.renderSisterTypeMfoBarChart();
                    this.renderSisterTypeHsdBarChart();
                    this.renderSisterTypeTrendChart();
                    this.renderSisterTypeVesselBarChart();
                    this.renderSisterPropDoughnutCharts();
                    this.renderSisterTypeTcRpmChart();
                    this.renderSisterTypeScavPressChart();
                    this.renderSisterTypeExhaustTempChart();
                });
            },

            getPropComponentConfig(compKey) {
                const map = {
                    boiler_mfo: { label: 'Boiler MFO', color: '#F59E0B' },
                    me_mfo: { label: 'ME MFO', color: '#2563EB' },
                    ae_mfo: { label: 'AE MFO', color: '#10B981' },
                    boiler_hsd: { label: 'Boiler HSD', color: '#EA580C' },
                    me_hsd: { label: 'ME HSD', color: '#2563EB' },
                    ae_hsd: { label: 'AE HSD', color: '#10B981' },
                    genset_consum_hsd: { label: 'Genset HSD', color: '#7C3AED' },
                };
                return map[compKey] || { label: compKey || '', color: '#0284C7' };
            },

            getSisterPropTotal(compKey) {
                if (!compKey || !this.selectedSisterType) return 0;
                return Number(this.selectedSisterType.totals?.[compKey] || 0);
            },

            selectSisterMfoProp(compKey) {
                this.sisterSelectedMfoProp = (this.sisterSelectedMfoProp === compKey) ? null : compKey;
            },

            selectSisterHsdProp(compKey) {
                this.sisterSelectedHsdProp = (this.sisterSelectedHsdProp === compKey) ? null : compKey;
            },

            buildInteractiveDoughnutChart(canvas, labels, data, colors, componentKeys, onSliceClick) {
                const ctx = canvas.getContext('2d');
                if (!ctx) return null;

                const total = data.reduce((acc, curr) => acc + (Number(curr) || 0), 0);
                const isZero = total <= 0.00001;
                const chartData = isZero ? [1] : data;
                const chartLabels = isZero ? ['Tidak ada konsumsi'] : labels;
                const chartColors = isZero ? ['#E2E8F0'] : colors;

                return new Chart(ctx, {
                    type: 'doughnut',
                    data: {
                        labels: chartLabels,
                        datasets: [{
                            data: chartData,
                            backgroundColor: chartColors,
                            borderWidth: 2,
                            borderColor: '#ffffff',
                            hoverOffset: isZero ? 0 : 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '65%',
                        onClick: (e, elements) => {
                            if (!isZero && elements && elements.length > 0) {
                                const idx = elements[0].index;
                                const key = componentKeys[idx];
                                if (key && typeof onSliceClick === 'function') {
                                    onSliceClick(key);
                                }
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                enabled: !isZero,
                                callbacks: {
                                    label: (context) => {
                                        const val = Number(context.raw || 0);
                                        const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0';
                                        return ` ${context.label}: ${this.formatNumber(val)} L (${pct}%) — Klik untuk porsi per kapal`;
                                    }
                                }
                            }
                        }
                    }
                });
            },

            renderSisterPropDoughnutCharts() {
                const sType = this.selectedSisterType;
                if (!sType) return;

                const propMfoCanvas = document.getElementById('sisterTypePropMfoChart');
                if (propMfoCanvas) {
                    const mfoData = [
                        sType.mfo_breakdown?.boiler || 0,
                        sType.mfo_breakdown?.me || 0,
                        sType.mfo_breakdown?.ae || 0
                    ];
                    if (_charts.sisterTypePropMfo) {
                        _charts.sisterTypePropMfo.stop();
                        _charts.sisterTypePropMfo.destroy();
                        _charts.sisterTypePropMfo = null;
                    }
                    _charts.sisterTypePropMfo = this.buildInteractiveDoughnutChart(
                        propMfoCanvas,
                        ['Boiler MFO', 'ME MFO', 'AE MFO'],
                        mfoData,
                        ['#F59E0B', '#2563EB', '#10B981'],
                        ['boiler_mfo', 'me_mfo', 'ae_mfo'],
                        (key) => this.selectSisterMfoProp(key)
                    );
                }

                const propHsdCanvas = document.getElementById('sisterTypePropHsdChart');
                if (propHsdCanvas) {
                    const hsdData = [
                        sType.hsd_breakdown?.boiler || 0,
                        sType.hsd_breakdown?.me || 0,
                        sType.hsd_breakdown?.ae || 0,
                        sType.hsd_breakdown?.genset || 0
                    ];
                    if (_charts.sisterTypePropHsd) {
                        _charts.sisterTypePropHsd.stop();
                        _charts.sisterTypePropHsd.destroy();
                        _charts.sisterTypePropHsd = null;
                    }
                    _charts.sisterTypePropHsd = this.buildInteractiveDoughnutChart(
                        propHsdCanvas,
                        ['Boiler HSD', 'ME HSD', 'AE HSD', 'Genset HSD'],
                        hsdData,
                        ['#EA580C', '#2563EB', '#10B981', '#7C3AED'],
                        ['boiler_hsd', 'me_hsd', 'ae_hsd', 'genset_consum_hsd'],
                        (key) => this.selectSisterHsdProp(key)
                    );
                }
            },

            renderSisterTypeMfoBarChart() {
                const canvas = document.getElementById('sisterTypeMfoChart');
                const sType = this.selectedSisterType;
                if (!canvas || !sType) return;

                const vessels = sType.vessels || [];
                const labels = vessels.map(v => v.vessel_id);

                const datasets = [
                    {
                        label: 'ME MFO',
                        data: vessels.map(v => Number(v.metrics?.me_mfo || 0)),
                        backgroundColor: '#2563EB',
                        borderRadius: 3,
                        maxBarThickness: 22,
                    },
                    {
                        label: 'AE MFO',
                        data: vessels.map(v => Number(v.metrics?.ae_mfo || 0)),
                        backgroundColor: '#10B981',
                        borderRadius: 3,
                        maxBarThickness: 22,
                    },
                    {
                        label: 'Boiler MFO',
                        data: vessels.map(v => Number(v.metrics?.boiler_mfo || 0)),
                        backgroundColor: '#F59E0B',
                        borderRadius: 3,
                        maxBarThickness: 22,
                    },
                ];

                if (_charts.sisterTypeMfo) {
                    _charts.sisterTypeMfo.data.labels = labels;
                    _charts.sisterTypeMfo.data.datasets = datasets;
                    _charts.sisterTypeMfo.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.sisterTypeMfo = new Chart(ctx, {
                    type: 'bar',
                    data: { labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    label: (ctx) => ` ${ctx.dataset.label}: ${this.formatNumber(ctx.raw)} L`,
                                    footer: (tooltipItems) => {
                                        const total = tooltipItems.reduce((sum, item) => sum + (Number(item.raw) || 0), 0);
                                        return `Total MFO: ${this.formatNumber(total)} L`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis({ fontSize: 11, fontWeight: '600', stacked: false }),
                            y: _buildValueAxis({ unit: 'L', stacked: false }),
                        }
                    }
                });
            },

            renderSisterTypeHsdBarChart() {
                const canvas = document.getElementById('sisterTypeHsdChart');
                const sType = this.selectedSisterType;
                if (!canvas || !sType) return;

                const vessels = sType.vessels || [];
                const labels = vessels.map(v => v.vessel_id);

                const datasets = [
                    {
                        label: 'ME HSD',
                        data: vessels.map(v => Number(v.metrics?.me_hsd || 0)),
                        backgroundColor: '#2563EB',
                        borderRadius: 3,
                        maxBarThickness: 22,
                    },
                    {
                        label: 'AE HSD',
                        data: vessels.map(v => Number(v.metrics?.ae_hsd || 0)),
                        backgroundColor: '#10B981',
                        borderRadius: 3,
                        maxBarThickness: 22,
                    },
                    {
                        label: 'Boiler HSD',
                        data: vessels.map(v => Number(v.metrics?.boiler_hsd || 0)),
                        backgroundColor: '#EA580C',
                        borderRadius: 3,
                        maxBarThickness: 22,
                    },
                    {
                        label: 'Genset',
                        data: vessels.map(v => Number(v.metrics?.genset_consum_hsd || 0)),
                        backgroundColor: '#7C3AED',
                        borderRadius: 3,
                        maxBarThickness: 22,
                    },
                ];

                if (_charts.sisterTypeHsd) {
                    _charts.sisterTypeHsd.data.labels = labels;
                    _charts.sisterTypeHsd.data.datasets = datasets;
                    _charts.sisterTypeHsd.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.sisterTypeHsd = new Chart(ctx, {
                    type: 'bar',
                    data: { labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    label: (ctx) => ` ${ctx.dataset.label}: ${this.formatNumber(ctx.raw)} L`,
                                    footer: (tooltipItems) => {
                                        const total = tooltipItems.reduce((sum, item) => sum + (Number(item.raw) || 0), 0);
                                        return `Total HSD: ${this.formatNumber(total)} L`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis({ fontSize: 11, fontWeight: '600', stacked: false }),
                            y: _buildValueAxis({ unit: 'L', stacked: false }),
                        }
                    }
                });
            },

            renderSisterTypeTrendChart() {
                const canvas = document.getElementById('sisterTypeTrendChart');
                const sType = this.selectedSisterType;
                if (!canvas || !sType) return;

                const labels = this.sisterData?.ytd_labels || [];
                const metric = this.sisterDetailMetric;
                const isTelemetry = this.isTelemetryMetric(metric);
                const vessels = sType.vessels || [];

                const datasets = vessels.map((v, idx) => {
                    const color = _sisterPalette[idx % _sisterPalette.length];
                    const series = (v.ytd && v.ytd[metric]) ? v.ytd[metric] : [];
                    return {
                        label: `${v.vessel_id} (${v.vessel_name})`,
                        data: series,
                        borderColor: color,
                        backgroundColor: color,
                        fill: false,
                        spanGaps: false,
                        tension: 0.3,
                        borderWidth: 2.25,
                        pointRadius: 3.5,
                        pointHoverRadius: 5.5,
                    };
                });

                const groupAvgSeries = (sType.ytd_group && sType.ytd_group.avg && sType.ytd_group.avg[metric])
                    ? sType.ytd_group.avg[metric]
                    : [];

                if (vessels.length > 1) {
                    datasets.push({
                        label: `Rata-rata ${sType.name}`,
                        data: groupAvgSeries,
                        borderColor: '#334155',
                        backgroundColor: '#334155',
                        borderDash: [6, 4],
                        fill: false,
                        spanGaps: false,
                        tension: 0.25,
                        borderWidth: 2,
                        pointRadius: 2.5,
                        pointStyle: 'rectRot',
                    });
                }

                if (_charts.sisterTypeTrend) {
                    _charts.sisterTypeTrend.data.labels = labels;
                    _charts.sisterTypeTrend.data.datasets = datasets;
                    _charts.sisterTypeTrend.options.scales.y.beginAtZero = !isTelemetry;
                    _charts.sisterTypeTrend.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                const yAxis = _buildValueAxis({
                    unitResolver: () => this.getMetricUnit(this.sisterDetailMetric),
                });
                yAxis.beginAtZero = !isTelemetry;

                _charts.sisterTypeTrend = new Chart(ctx, {
                    type: 'line',
                    plugins: [_crosshairPlugin],
                    data: { labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { intersect: false, mode: 'index' },
                        plugins: {
                            legend: {
                                display: true,
                                position: 'bottom',
                                labels: {
                                    boxWidth: 12,
                                    color: '#475569',
                                    font: { size: 11 }
                                }
                            },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    label: (ctx) => {
                                        const m = this.sisterDetailMetric;
                                        if (ctx.raw === null || ctx.raw === undefined) {
                                            return ` ${ctx.dataset.label}: Tidak ada data`;
                                        }
                                        const u = this.getMetricUnit(m);
                                        const formatted = this.isTelemetryMetric(m)
                                            ? this.formatEngineMetric(ctx.raw, m)
                                            : this.formatNumber(ctx.raw);
                                        return ` ${ctx.dataset.label}: ${formatted} ${u}`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis(),
                            y: yAxis,
                        }
                    }
                });
            },

            renderSisterTypeVesselBarChart() {
                const canvas = document.getElementById('sisterTypeVesselBarChart');
                const sType = this.selectedSisterType;
                if (!canvas || !sType) return;

                const metric = this.sisterDetailMetric;
                const snapKey = this.resolveSnapshotMetricKey(metric);
                const isTelemetry = this.isTelemetryMetric(metric);
                const isNeutral = this.isNeutralDeviationMetric(metric);
                const vessels = sType.vessels || [];
                const rawGroupAvg = sType.averages?.[snapKey];
                const groupAvg = (rawGroupAvg !== null && rawGroupAvg !== undefined && !isNaN(rawGroupAvg))
                    ? Number(rawGroupAvg)
                    : null;

                const labels = vessels.map(v => v.vessel_id);
                const barValues = vessels.map(v => {
                    const raw = v.metrics?.[snapKey];
                    if (isTelemetry) {
                        return (raw !== null && raw !== undefined && !isNaN(raw)) ? Number(raw) : null;
                    }
                    return Number(raw || 0);
                });
                const benchmarkLine = vessels.map(() => groupAvg);

                const barColors = barValues.map(val => {
                    if (val === null || val === undefined || val <= 0) return '#E2E8F0';
                    if (isNeutral) {
                        return 'rgba(2, 132, 199, 0.82)';
                    }
                    if (groupAvg !== null && groupAvg > 0 && val > groupAvg * 1.02) {
                        return 'rgba(225, 29, 72, 0.85)';
                    }
                    return 'rgba(16, 185, 129, 0.85)';
                });

                const datasets = [
                    {
                        type: 'bar',
                        label: this.getMetricLabel(metric),
                        data: barValues,
                        backgroundColor: barColors,
                        borderRadius: 4,
                        maxBarThickness: 38,
                        order: 2,
                    },
                ];

                if (groupAvg !== null && groupAvg > 0) {
                    datasets.push({
                        type: 'line',
                        label: `Benchmark Rata-rata ${sType.name}`,
                        data: benchmarkLine,
                        borderColor: '#334155',
                        borderDash: [5, 5],
                        borderWidth: 2,
                        pointRadius: 0,
                        fill: false,
                        order: 1,
                    });
                }

                if (_charts.sisterTypeVesselBar) {
                    _charts.sisterTypeVesselBar.data.labels = labels;
                    _charts.sisterTypeVesselBar.data.datasets = datasets;
                    _charts.sisterTypeVesselBar.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.sisterTypeVesselBar = new Chart(ctx, {
                    type: 'bar',
                    plugins: [_crosshairPlugin],
                    data: { labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { intersect: false, mode: 'index' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    label: (ctx) => {
                                        const m = this.sisterDetailMetric;
                                        if (ctx.raw === null || ctx.raw === undefined) {
                                            return ` ${ctx.dataset.label}: Tidak ada data`;
                                        }
                                        const u = this.getMetricUnit(m);
                                        const formatted = this.isTelemetryMetric(m)
                                            ? this.formatEngineMetric(ctx.raw, m)
                                            : this.formatNumber(ctx.raw);
                                        return ` ${ctx.dataset.label}: ${formatted} ${u}`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis({ fontSize: 11, fontWeight: '600' }),
                            y: _buildValueAxis({
                                unitResolver: () => this.getMetricUnit(this.sisterDetailMetric),
                            }),
                        }
                    }
                });
            },

            renderSisterTypeTcRpmChart() {
                const canvas = document.getElementById('sisterTypeTcRpmChart');
                const sType = this.selectedSisterType;
                if (!canvas || !sType || !this.hasSisterEngineMetricData('tc')) {
                    if (_charts.sisterTypeTcRpm) {
                        _charts.sisterTypeTcRpm.destroy();
                        _charts.sisterTypeTcRpm = null;
                    }
                    return;
                }

                const vessels = sType.vessels || [];
                const labels = vessels.map(v => v.vessel_id);
                const hasTc2 = Boolean(sType.has_tc2);

                const tc1Data = vessels.map(v => (v.metrics?.tc1_rpm !== null && v.metrics?.tc1_rpm !== undefined) ? Number(v.metrics.tc1_rpm) : null);
                const datasets = [
                    {
                        type: 'bar',
                        label: hasTc2 ? 'T/C 1 RPM' : 'T/C RPM',
                        data: tc1Data,
                        backgroundColor: 'rgba(2, 132, 199, 0.82)',
                        borderRadius: 4,
                        maxBarThickness: 28,
                        order: 2,
                    },
                ];

                if (hasTc2) {
                    const tc2Data = vessels.map(v => (v.metrics?.tc2_rpm !== null && v.metrics?.tc2_rpm !== undefined) ? Number(v.metrics.tc2_rpm) : null);
                    datasets.push({
                        type: 'bar',
                        label: 'T/C 2 RPM',
                        data: tc2Data,
                        backgroundColor: 'rgba(148, 163, 184, 0.88)',
                        borderRadius: 4,
                        maxBarThickness: 28,
                        order: 2,
                    });
                }

                const avgTc1 = sType.averages?.tc1_rpm;
                if (avgTc1 !== null && avgTc1 !== undefined && Number(avgTc1) > 0) {
                    datasets.push({
                        type: 'line',
                        label: hasTc2 ? 'Rata-rata T/C 1 Grup' : 'Rata-rata T/C Grup',
                        data: vessels.map(() => Number(avgTc1)),
                        borderColor: '#334155',
                        borderDash: [5, 5],
                        borderWidth: 2,
                        pointRadius: 0,
                        fill: false,
                        order: 1,
                    });
                }

                if (_charts.sisterTypeTcRpm) {
                    _charts.sisterTypeTcRpm.data.labels = labels;
                    _charts.sisterTypeTcRpm.data.datasets = datasets;
                    _charts.sisterTypeTcRpm.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.sisterTypeTcRpm = new Chart(ctx, {
                    type: 'bar',
                    plugins: [_crosshairPlugin],
                    data: { labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { intersect: false, mode: 'index' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    label: (ctx) => {
                                        if (ctx.raw === null || ctx.raw === undefined) {
                                            return ` ${ctx.dataset.label}: Tidak ada data`;
                                        }
                                        return ` ${ctx.dataset.label}: ${_fmtInt.format(Math.round(Number(ctx.raw)))} RPM`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis({ fontSize: 11, fontWeight: '600' }),
                            y: _buildValueAxis({ unit: 'RPM' }),
                        }
                    }
                });
            },

            renderSisterTypeScavPressChart() {
                const canvas = document.getElementById('sisterTypeScavPressChart');
                const sType = this.selectedSisterType;
                if (!canvas || !sType || !this.hasSisterEngineMetricData('scav_air_press')) {
                    if (_charts.sisterTypeScavPress) {
                        _charts.sisterTypeScavPress.destroy();
                        _charts.sisterTypeScavPress = null;
                    }
                    return;
                }

                const vessels = sType.vessels || [];
                const labels = vessels.map(v => v.vessel_id);
                const scavData = vessels.map(v => (v.metrics?.scav_air_press !== null && v.metrics?.scav_air_press !== undefined) ? Number(v.metrics.scav_air_press) : null);

                const datasets = [
                    {
                        type: 'bar',
                        label: 'Scav. Air Press',
                        data: scavData,
                        backgroundColor: 'rgba(2, 132, 199, 0.82)',
                        borderRadius: 4,
                        maxBarThickness: 32,
                        order: 2,
                    },
                ];

                const avgScav = sType.averages?.scav_air_press;
                if (avgScav !== null && avgScav !== undefined && Number(avgScav) > 0) {
                    datasets.push({
                        type: 'line',
                        label: 'Rata-rata Grup',
                        data: vessels.map(() => Number(avgScav)),
                        borderColor: '#334155',
                        borderDash: [5, 5],
                        borderWidth: 2,
                        pointRadius: 0,
                        fill: false,
                        order: 1,
                    });
                }

                if (_charts.sisterTypeScavPress) {
                    _charts.sisterTypeScavPress.data.labels = labels;
                    _charts.sisterTypeScavPress.data.datasets = datasets;
                    _charts.sisterTypeScavPress.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.sisterTypeScavPress = new Chart(ctx, {
                    type: 'bar',
                    plugins: [_crosshairPlugin],
                    data: { labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { intersect: false, mode: 'index' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    label: (ctx) => {
                                        if (ctx.raw === null || ctx.raw === undefined) {
                                            return ` ${ctx.dataset.label}: Tidak ada data`;
                                        }
                                        return ` ${ctx.dataset.label}: ${_fmtDec2.format(Number(ctx.raw))} bar`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis({ fontSize: 11, fontWeight: '600' }),
                            y: _buildValueAxis({ unit: 'bar' }),
                        }
                    }
                });
            },

            renderSisterTypeExhaustTempChart() {
                const canvas = document.getElementById('sisterTypeExhaustTempChart');
                const sType = this.selectedSisterType;
                if (!canvas || !sType || !this.hasSisterEngineMetricData('exh_me_temp_max')) {
                    if (_charts.sisterTypeExhaustTemp) {
                        _charts.sisterTypeExhaustTemp.destroy();
                        _charts.sisterTypeExhaustTemp = null;
                    }
                    return;
                }

                const vessels = sType.vessels || [];
                const labels = vessels.map(v => v.vessel_id);
                const avgMaxRaw = sType.averages?.exh_me_temp_max;
                const avgMax = (avgMaxRaw !== null && avgMaxRaw !== undefined && !isNaN(avgMaxRaw)) ? Number(avgMaxRaw) : null;

                let minAll = Infinity;
                let maxAll = -Infinity;

                const metaRows = vessels.map(v => {
                    const mn = v.metrics?.exh_me_temp_min;
                    const mx = v.metrics?.exh_me_temp_max;
                    const sp = v.metrics?.exh_me_temp_spread;
                    if (mn === null || mn === undefined || mx === null || mx === undefined) {
                        return null;
                    }
                    const minNum = Number(mn);
                    const maxNum = Number(mx);
                    if (minNum < minAll) minAll = minNum;
                    if (maxNum > maxAll) maxAll = maxNum;
                    return { min: minNum, max: maxNum, spread: sp !== null && sp !== undefined ? Number(sp) : (maxNum - minNum) };
                });

                const rangeData = metaRows.map(m => {
                    if (!m) return null;
                    return m.max > m.min ? [m.min, m.max] : [Math.max(0, m.max - 4), m.max];
                });

                const barColors = metaRows.map(m => {
                    if (!m) return '#E2E8F0';
                    if (avgMax !== null && avgMax > 0 && m.max > avgMax * 1.02) {
                        return 'rgba(225, 29, 72, 0.85)';
                    }
                    return 'rgba(71, 85, 105, 0.78)';
                });

                const datasets = [
                    {
                        type: 'bar',
                        label: 'M/E Exh. Temp (Min–Max)',
                        data: rangeData,
                        backgroundColor: barColors,
                        borderRadius: 4,
                        borderSkipped: false,
                        maxBarThickness: 32,
                        order: 2,
                    },
                ];

                if (avgMax !== null && avgMax > 0) {
                    if (avgMax > maxAll) maxAll = avgMax;
                    datasets.push({
                        type: 'line',
                        label: 'Rata-rata Max Grup',
                        data: vessels.map(() => avgMax),
                        borderColor: '#334155',
                        borderDash: [5, 5],
                        borderWidth: 2,
                        pointRadius: 0,
                        fill: false,
                        order: 1,
                    });
                }

                const suggestedMin = isFinite(minAll) ? Math.max(0, Math.floor((minAll - 30) / 10) * 10) : 0;
                const suggestedMax = isFinite(maxAll) ? Math.ceil((maxAll + 20) / 10) * 10 : undefined;

                if (_charts.sisterTypeExhaustTemp) {
                    _charts.sisterTypeExhaustTemp._exhMeta = metaRows;
                    _charts.sisterTypeExhaustTemp.data.labels = labels;
                    _charts.sisterTypeExhaustTemp.data.datasets = datasets;
                    _charts.sisterTypeExhaustTemp.options.scales.y.suggestedMin = suggestedMin;
                    _charts.sisterTypeExhaustTemp.options.scales.y.suggestedMax = suggestedMax;
                    _charts.sisterTypeExhaustTemp.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                const yAxis = _buildValueAxis({ unit: '°C', suggestedMax });
                yAxis.beginAtZero = false;
                yAxis.suggestedMin = suggestedMin;

                _charts.sisterTypeExhaustTemp = new Chart(ctx, {
                    type: 'bar',
                    plugins: [_crosshairPlugin],
                    data: { labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { intersect: false, mode: 'index' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                ..._tooltipTheme,
                                callbacks: {
                                    label: (ctx) => {
                                        if (ctx.dataset.type === 'line') {
                                            return ` ${ctx.dataset.label}: ${_fmtInt.format(Math.round(Number(ctx.raw)))} °C`;
                                        }
                                        const meta = ctx.chart._exhMeta?.[ctx.dataIndex];
                                        if (!meta) return ` ${ctx.dataset.label}: Tidak ada data`;
                                        if (meta.min === meta.max) {
                                            return ` M/E Exh. Temp: ${_fmtInt.format(Math.round(meta.max))} °C`;
                                        }
                                        return ` M/E Exh. Temp: ${_fmtInt.format(Math.round(meta.min))}–${_fmtInt.format(Math.round(meta.max))} °C (Spread ${_fmtInt.format(Math.round(meta.spread))} °C)`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: _buildCategoryAxis({ fontSize: 11, fontWeight: '600' }),
                            y: yAxis,
                        }
                    }
                });
                _charts.sisterTypeExhaustTemp._exhMeta = metaRows;
            }
        };
    }

    window.monthPicker = monthPicker;
    window.dashboardComponent = dashboardComponent;
})();
