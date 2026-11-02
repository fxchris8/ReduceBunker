<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const _charts = {
        mainMfo: null,
        mainHsd: null,
        mainYtd: null,
        mainTopVessel: null,
        allVessels: null,
        modalMfo: null,
        modalHsd: null,
        modalLine: null,
        sisterOverviewBar: null,
        sisterOverviewTrend: null,
        sisterTypeMfo: null,
        sisterTypeHsd: null,
        sisterTypeTrend: null,
        sisterTypeVesselBar: null,
        sisterTypePropMfo: null,
        sisterTypePropHsd: null,
        sisterTypePropDrilldown: null,
    };

    const _sisterPalette = [
        '#2563EB', // blue-600
        '#F59E0B', // amber-500
        '#10B981', // emerald-500
        '#8B5CF6', // violet-500
        '#EC4899', // pink-500
        '#06B6D4', // cyan-500
        '#EA580C', // orange-600
        '#DC2626', // red-600
        '#4F46E5', // indigo-600
        '#0D9488', // teal-600
        '#65A30D', // lime-600
        '#D97706', // amber-600
    ];

    function dashboardComponent() {
        return {
            activeTab: @js($activeTab ?? 'monthly'),
            search: '',
            modalOpen: false,
            loading: false,
            error: null,
            vesselId: '',
            canEdit: {{ auth()->check() && auth()->user()->can('admin-access') ? 'true' : 'false' }},
            editingRowKey: null,
            editRowForm: {},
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
                total_mfo: @js($totalMfo),
                total_hsd: @js($totalHsd),
                mfo_breakdown: @js($mfoBreakdown),
                hsd_breakdown: @js($hsdBreakdown)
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
            ytdChartData: @js($ytdChartData),
            topVesselData: @js($topVesselData),
            topVesselFuel: 'mfo',
            allVesselsModalOpen: false,
            allVesselsSearch: '',

            modalVesselYtd: null,
            modalLineMetric: 'mfo',
            tableHeaderTranslateY: 0,

            // Sister Ship Analytics State
            sisterData: @js($sisterAnalysisData ?? ['types' => [], 'kpi' => [], 'ytd_labels' => []]),
            selectedSisterTypeId: null,
            sisterSelectorExpanded: true,
            sisterCardSearch: '',
            sisterCardCategory: 'all',
            sisterSelectedMfoProp: null,
            sisterSelectedHsdProp: null,
            sisterDetailMetric: 'mfo',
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
            ],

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
                } catch (e) {}

                this.$nextTick(() => {
                    if (tab === 'sister') {
                        this.renderSisterAllCharts();
                    } else {
                        this.renderMainCharts();
                    }
                });
            },

            handleModalScroll(e) {
                if (!this.$refs.tableWrapper) return;
                const tableTop = this.$refs.tableWrapper.offsetTop;
                const maxTranslate = Math.max(0, this.$refs.tableWrapper.offsetHeight - 55);
                const st = e.target.scrollTop;
                if (st > tableTop) {
                    this.tableHeaderTranslateY = Math.min(st - tableTop, maxTranslate);
                } else {
                    this.tableHeaderTranslateY = 0;
                }
            },

            openDailyModal(vessel) {
                this.vesselId = vessel;
                this.modalOpen = true;
                this.tableHeaderTranslateY = 0;
                if (this.$refs.modalBody) this.$refs.modalBody.scrollTop = 0;
                this.loading = true;
                this.error = null;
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

                const reportMonth = '{{ $reportMonth }}';
                axios.get('{{ route("dashboard.daily-detail") }}', {
                    params: {
                        vessel_id: vessel,
                        report_month: reportMonth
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
                this.tableHeaderTranslateY = 0;
                this.editingRowKey = null;
                this.editRowForm = {};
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
                this.successMessage = '';
            },

            cancelEdit() {
                this.editingRowKey = null;
                this.editRowForm = {};
            },

            saveRow(row) {
                const fuelKeys = ['me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_hsd', 'boiler_mfo', 'genset_consum_hsd'];
                for (const k of fuelKeys) {
                    if (this.editRowForm[k] < 0) {
                        alert('Nilai konsumsi tidak boleh negatif.');
                        return;
                    }
                }

                this.editRowForm.saving = true;
                const reportMonth = '{{ $reportMonth }}';

                const payload = {
                    vessel_id: this.vesselId,
                    report_date: row.date,
                    session_type: row.session_type,
                    report_month: reportMonth,
                    me_mfo: this.editRowForm.me_mfo,
                    me_hsd: this.editRowForm.me_hsd,
                    ae_mfo: this.editRowForm.ae_mfo,
                    ae_hsd: this.editRowForm.ae_hsd,
                    boiler_hsd: this.editRowForm.boiler_hsd,
                    boiler_mfo: this.editRowForm.boiler_mfo,
                    genset_consum_hsd: this.editRowForm.genset_consum_hsd,
                };

                axios.post('{{ route("dashboard.daily-detail.update") }}', payload)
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

                    if (res.data.dashboard_grand_summary) {
                        this.mainSummary = res.data.dashboard_grand_summary;
                        this.renderMainCharts();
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
                    this.editingRowKey = null;
                    this.editRowForm = {};

                    setTimeout(() => {
                        this.successMessage = '';
                    }, 4000);
                })
                .catch(err => {
                    console.error('Gagal menyimpan konsumsi harian:', err);
                    const msg = err.response?.data?.message || 'Terjadi kesalahan saat menyimpan data.';
                    alert(msg);
                    this.editRowForm.saving = false;
                });
            },

            formatNumber(val) {
                if (val === null || val === undefined || isNaN(val)) return '0';
                return Number(val).toLocaleString('id-ID', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 2
                });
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
                            legend: {
                                display: false
                            },
                            tooltip: {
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

            renderYtdBarChart() {
                const canvas = document.getElementById('mainYtdBarChart');
                if (!canvas || !this.ytdChartData) return;

                const labels = this.ytdChartData.labels || [];
                const mfoData = this.ytdChartData.mfo || [];
                const hsdData = this.ytdChartData.hsd || [];

                // Update data in-place if chart exists
                if (_charts.mainYtd) {
                    _charts.mainYtd.data.labels = labels;
                    _charts.mainYtd.data.datasets[0].data = mfoData;
                    _charts.mainYtd.data.datasets[1].data = hsdData;
                    _charts.mainYtd.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.mainYtd = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                label: 'MFO',
                                data: mfoData,
                                backgroundColor: '#F59E0B',
                                borderRadius: 4,
                                maxBarThickness: 28,
                            },
                            {
                                label: 'HSD',
                                data: hsdData,
                                backgroundColor: '#2563EB',
                                borderRadius: 4,
                                maxBarThickness: 28,
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            intersect: false,
                            mode: 'index',
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => ` ${ctx.dataset.label}: ${this.formatNumber(ctx.raw)} L`
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: { size: 11 }
                                }
                            },
                            y: {
                                beginAtZero: true,
                                grid: {
                                    color: '#F3F4F6'
                                },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M L';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k L';
                                        return val + ' L';
                                    }
                                }
                            }
                        }
                    }
                });
            },

            renderTopVesselChart() {
                const canvas = document.getElementById('mainTopVesselChart');
                if (!canvas || !this.topVesselData) return;

                const fuel = this.topVesselFuel;
                const items = (this.topVesselData && this.topVesselData[fuel]) ? this.topVesselData[fuel] : [];
                const sorted = [...items];
                const labels = sorted.map(i => i.vessel_id);
                const data = sorted.map(i => i.total);
                const barColor = fuel === 'mfo' ? '#F59E0B' : '#2563EB';

                // Update data in-place if chart exists to avoid animation frame race
                if (_charts.mainTopVessel) {
                    _charts.mainTopVessel.data.labels = labels;
                    _charts.mainTopVessel.data.datasets[0].data = data;
                    _charts.mainTopVessel.data.datasets[0].backgroundColor = barColor;
                    _charts.mainTopVessel.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.mainTopVessel = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: data,
                            backgroundColor: barColor,
                            borderRadius: 4,
                            maxBarThickness: 18,
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => ` ${this.topVesselFuel.toUpperCase()}: ${this.formatNumber(ctx.raw)} L`
                                }
                            }
                        },
                        scales: {
                            y: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: { size: 11, weight: '600' }
                                }
                            },
                            x: {
                                beginAtZero: true,
                                grid: {
                                    color: '#F3F4F6'
                                },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M L';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k L';
                                        return val + ' L';
                                    }
                                }
                            }
                        }
                    }
                });
            },

            setTopVesselFuel(fuel) {
                this.topVesselFuel = fuel;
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
                    hsd: { label: 'Total HSD', color: '#2563EB', bg: 'rgba(37, 99, 235, 0.12)' },
                    me_mfo: { label: 'ME MFO', color: '#D97706', bg: 'rgba(217, 119, 6, 0.12)' },
                    ae_mfo: { label: 'AE MFO', color: '#059669', bg: 'rgba(5, 150, 105, 0.12)' },
                    me_hsd: { label: 'ME HSD', color: '#1D4ED8', bg: 'rgba(29, 78, 216, 0.12)' },
                    ae_hsd: { label: 'AE HSD', color: '#0D9488', bg: 'rgba(13, 148, 136, 0.12)' },
                };

                const cfg = metricConfigs[metric] || metricConfigs.mfo;
                const labels = this.modalVesselYtd.labels || [];
                const data = (this.modalVesselYtd.metrics && this.modalVesselYtd.metrics[metric]) ? this.modalVesselYtd.metrics[metric] : [];

                // If chart already exists, update data in-place instead of destroy/recreate.
                // Destroying while an animation frame is pending causes "t is null" crash.
                if (_charts.modalLine) {
                    const ds = _charts.modalLine.data.datasets[0];
                    _charts.modalLine.data.labels = labels;
                    ds.label = cfg.label;
                    ds.data = data;
                    ds.borderColor = cfg.color;
                    ds.backgroundColor = cfg.bg;
                    ds.pointBackgroundColor = cfg.color;
                    _charts.modalLine.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.modalLine = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: cfg.label,
                            data: data,
                            borderColor: cfg.color,
                            backgroundColor: cfg.bg,
                            fill: true,
                            tension: 0.3,
                            pointBackgroundColor: cfg.color,
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 1.5,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            borderWidth: 2.5
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            intersect: false,
                            mode: 'index',
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: (context) => {
                                        const val = context.parsed.y !== null ? context.parsed.y : 0;
                                        return `${context.dataset.label}: ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(val)} L`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: { size: 10 }
                                }
                            },
                            y: {
                                beginAtZero: true,
                                grid: {
                                    color: 'rgba(0, 0, 0, 0.05)'
                                },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k';
                                        return val;
                                    }
                                }
                            }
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
                // Destroy chart BEFORE hiding the modal
                if (_charts.allVessels) {
                    _charts.allVessels.stop();
                    _charts.allVessels.destroy();
                    _charts.allVessels = null;
                }
                this.allVesselsModalOpen = false;
            },

            getAllVesselsList() {
                const key = this.topVesselFuel === 'mfo' ? 'all_mfo' : 'all_hsd';
                return (this.topVesselData && this.topVesselData[key]) ? this.topVesselData[key] : [];
            },

            renderAllVesselsChart() {
                const canvas = document.getElementById('allVesselsChart');
                if (!canvas || !this.topVesselData) return;

                const fuel = this.topVesselFuel;
                const key = fuel === 'mfo' ? 'all_mfo' : 'all_hsd';
                const items = (this.topVesselData && this.topVesselData[key]) ? this.topVesselData[key] : [];
                const sorted = [...items];
                const labels = sorted.map(i => i.vessel_id);
                const data = sorted.map(i => i.total);
                const barColor = fuel === 'mfo' ? '#F59E0B' : '#2563EB';

                // Update data in-place if chart exists to avoid animation frame race
                if (_charts.allVessels) {
                    _charts.allVessels.data.labels = labels;
                    _charts.allVessels.data.datasets[0].data = data;
                    _charts.allVessels.data.datasets[0].backgroundColor = barColor;
                    _charts.allVessels.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.allVessels = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: data,
                            backgroundColor: barColor,
                            borderRadius: 4,
                            maxBarThickness: 18,
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        onClick: (e, elements, chart) => {
                            if (elements && elements.length > 0) {
                                const index = elements[0].index;
                                const vesselId = chart.data.labels[index];
                                if (vesselId) {
                                    this.closeAllVesselsModal();
                                    this.openDailyModal(vesselId);
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => ` ${this.topVesselFuel.toUpperCase()}: ${this.formatNumber(ctx.raw)} L (Klik untuk detail)`
                                }
                            },
                            dataLabels: {
                                anchor: 'end',
                                align: 'end',
                                color: '#000',
                                font: { size: 11, weight: '600' },
                                formatter: (value) => `${this.formatNumber(value)} L`
                            }
                        },
                        scales: {
                            y: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: { size: 11, weight: '600' }
                                }
                            },
                            x: {
                                beginAtZero: true,
                                grid: {
                                    color: '#F3F4F6'
                                },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M L';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k L';
                                        return val + ' L';
                                    }
                                }
                            }
                        }
                    }
                });
            },

            // =========================================================================
            // SISTER SHIP ANALYTICS METHODS
            // =========================================================================
            isRateMetric(metric) {
                return ['avg_me_per_hour', 'avg_ae_per_day', 'avg_l_nm'].includes(metric);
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
                };
                return map[metric] || metric;
            },

            getMetricUnit(metric) {
                if (metric === 'avg_me_per_hour') return 'L/hr';
                if (metric === 'avg_ae_per_day') return 'L/day';
                if (metric === 'avg_l_nm') return 'L/NM';
                return 'L';
            },

            formatDeviation(val) {
                if (val === null || val === undefined || isNaN(val)) return '-';
                const num = Number(val);
                const sign = num > 0 ? '+' : '';
                return `${sign}${num.toFixed(1)}%`;
            },

            getDeviationBadgeClass(val) {
                if (val === null || val === undefined || isNaN(val)) {
                    return 'bg-gray-100 text-gray-500';
                }
                const num = Number(val);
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
                return map[compKey] || { label: compKey || '', color: '#4F46E5' };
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
                    data: {
                        labels: labels,
                        datasets: datasets,
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        onClick: (e, elements, chart) => {
                            if (elements && elements.length > 0) {
                                const idx = elements[0].index;
                                const vesselId = chart.data.labels[idx];
                                if (vesselId) {
                                    this.openDailyModal(vesselId);
                                }
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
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
                            x: {
                                stacked: false,
                                grid: { display: false },
                                ticks: { font: { size: 11, weight: '600' } }
                            },
                            y: {
                                stacked: false,
                                beginAtZero: true,
                                grid: { color: '#F3F4F6' },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k';
                                        return val;
                                    }
                                }
                            }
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
                    data: {
                        labels: labels,
                        datasets: datasets,
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        onClick: (e, elements, chart) => {
                            if (elements && elements.length > 0) {
                                const idx = elements[0].index;
                                const vesselId = chart.data.labels[idx];
                                if (vesselId) {
                                    this.openDailyModal(vesselId);
                                }
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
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
                            x: {
                                stacked: false,
                                grid: { display: false },
                                ticks: { font: { size: 11, weight: '600' } }
                            },
                            y: {
                                stacked: false,
                                beginAtZero: true,
                                grid: { color: '#F3F4F6' },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k';
                                        return val;
                                    }
                                }
                            }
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
                        borderColor: '#111827',
                        backgroundColor: '#111827',
                        borderDash: [6, 4],
                        fill: false,
                        tension: 0.25,
                        borderWidth: 2,
                        pointRadius: 2.5,
                        pointStyle: 'rectRot',
                    });
                }

                if (_charts.sisterTypeTrend) {
                    _charts.sisterTypeTrend.data.labels = labels;
                    _charts.sisterTypeTrend.data.datasets = datasets;
                    _charts.sisterTypeTrend.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.sisterTypeTrend = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: datasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            intersect: false,
                            mode: 'index',
                        },
                        plugins: {
                            legend: {
                                display: true,
                                position: 'bottom',
                                labels: {
                                    boxWidth: 12,
                                    font: { size: 11 }
                                }
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => {
                                        const u = this.getMetricUnit(this.sisterDetailMetric);
                                        return ` ${ctx.dataset.label}: ${this.formatNumber(ctx.raw)} ${u}`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: { font: { size: 10 } }
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: '#F3F4F6' },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k';
                                        return val;
                                    }
                                }
                            }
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
                const vessels = sType.vessels || [];
                const groupAvg = Number(sType.averages?.[snapKey] || 0);

                const labels = vessels.map(v => v.vessel_id);
                const barValues = vessels.map(v => Number(v.metrics?.[snapKey] || 0));
                const benchmarkLine = vessels.map(() => groupAvg);

                const barColors = barValues.map(val => {
                    if (val <= 0) return '#E5E7EB';
                    if (groupAvg > 0 && val > groupAvg * 1.02) {
                        return 'rgba(244, 63, 94, 0.82)'; // rose-500 (above sister average)
                    }
                    return 'rgba(16, 185, 129, 0.82)'; // emerald-500 (at or below sister average)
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
                    {
                        type: 'line',
                        label: `Benchmark Rata-rata ${sType.name}`,
                        data: benchmarkLine,
                        borderColor: '#1E293B',
                        borderDash: [5, 5],
                        borderWidth: 2,
                        pointRadius: 0,
                        fill: false,
                        order: 1,
                    }
                ];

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
                    data: {
                        labels: labels,
                        datasets: datasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        onClick: (e, elements, chart) => {
                            if (elements && elements.length > 0) {
                                const idx = elements[0].index;
                                const vesselId = chart.data.labels[idx];
                                if (vesselId) {
                                    this.openDailyModal(vesselId);
                                }
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => {
                                        const u = this.getMetricUnit(this.sisterDetailMetric);
                                        return ` ${ctx.dataset.label}: ${this.formatNumber(ctx.raw)} ${u}`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: { font: { size: 11, weight: '600' } }
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: '#F3F4F6' },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k';
                                        return val;
                                    }
                                }
                            }
                        }
                    }
                });
            }
        };
    }
</script>
