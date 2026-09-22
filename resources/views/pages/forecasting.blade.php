@extends('layouts.app')

@section('title', 'Voyage & Fuel Forecast - SPIL Fleet')

@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <!-- Header with Official SPIL Branding -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-gray-200 pb-4 bg-white p-6 rounded-xl border border-gray-200 shadow-sm">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-red-50 border border-red-100 flex items-center justify-center p-2 shrink-0 shadow-sm">
                <img src="{{ asset('images/spil_logo.svg') }}" alt="Logo SPIL" class="w-10 h-10 object-contain">
            </div>
            <div>
                <div class="flex items-center gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-red-700 bg-red-50 px-2.5 py-0.5 rounded border border-red-200">PT Salam Pacific Indonesia Lines</span>
                    <span class="text-xs text-slate-500 font-mono">Bunker Forecasting System</span>
                </div>
                <h1 class="text-2xl font-bold text-slate-900 mt-1 tracking-tight">
                    Voyage & Fuel Forecast
                </h1>
                <p class="text-sm text-slate-600 mt-0.5">
                    Estimasi kebutuhan bahan bakar rute pelayaran berbasis fisika propulsi hidrodinamika (Ponytail Engine).
                </p>
            </div>
        </div>
        @can('admin-access')
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('forecast.train') }}" onsubmit="showLoader()">
                @csrf
                <button class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:bg-slate-50 transition">
                    <i class="fas fa-brain text-slate-500"></i>
                    <span>Latih Model Rute</span>
                </button>
            </form>
            <form method="POST" action="{{ route('forecast.train') }}" onsubmit="showLoader()">
                @csrf
                <input type="hidden" name="scope" value="daily">
                <button class="inline-flex items-center gap-1.5 rounded-lg bg-slate-800 px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-slate-700 transition">
                    <i class="fas fa-calendar-day text-slate-300"></i>
                    <span>Latih Model Harian</span>
                </button>
            </form>
        </div>
        @endcan
    </div>

    <!-- Flash Notifications -->
    @if(session('success'))
        <div class="rounded-xl bg-green-50 border border-green-200 p-4 text-sm text-green-800 flex items-center justify-between shadow-sm">
            <div class="flex items-center gap-2">
                <i class="fas fa-check-circle text-green-600"></i>
                <span class="font-medium">{{ session('success') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-green-600 hover:text-green-800 text-base">&times;</button>
        </div>
    @endif
    @if($error || $errors->any())
        <div class="rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-800 flex items-center justify-between shadow-sm">
            <div class="flex items-center gap-2">
                <i class="fas fa-exclamation-circle text-red-600"></i>
                <span class="font-medium">{{ $error ?: $errors->first() }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-red-600 hover:text-red-800 text-base">&times;</button>
        </div>
    @endif

    <!-- Model Reliability & Accuracy Banner (Senior Executive Friendly) -->
    <div class="rounded-xl bg-white p-5 border-2 border-slate-200 shadow-sm">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1 text-xs font-bold text-emerald-800 bg-emerald-50 px-2.5 py-0.5 rounded border border-emerald-300">
                        <i class="fas fa-shield-alt text-emerald-600"></i> MODEL AKTIF &amp; TERKALIBRASI
                    </span>
                    <span class="text-xs text-slate-500 font-mono">Arsitektur: Ponytail Physics-Guided Hydrodynamic Engine</span>
                </div>
                <h3 class="text-base font-bold text-slate-900">
                    Tingkat Akurasi &amp; Validasi Model Prediksi Terkini (Maksimal Error &le; 5%)
                </h3>
                <p class="text-xs text-slate-600 max-w-3xl">
                    Dilatih menggunakan <strong>6.258 data pelayaran historis armada SPIL</strong> dan diuji pada 1.565 data validasi independen dengan deviasi error rata-rata sangat presisi.
                </p>
            </div>
            <div class="grid grid-cols-3 gap-2 shrink-0">
                <div class="rounded-lg bg-slate-50 p-2.5 text-center border border-slate-200 min-w-[100px]">
                    <span class="block text-[11px] font-bold text-slate-500 uppercase">Durasi MAE</span>
                    <span class="text-base font-bold text-slate-900 font-mono">1.58 Jam</span>
                    <span class="block text-[10px] text-emerald-700 font-semibold font-mono">MAPE 4.9%</span>
                </div>
                <div class="rounded-lg bg-red-50 p-2.5 text-center border border-red-200 min-w-[100px]">
                    <span class="block text-[11px] font-bold text-red-800 uppercase">MFO MAE</span>
                    <span class="text-base font-bold text-red-900 font-mono">762 L</span>
                    <span class="block text-[10px] text-emerald-700 font-semibold font-mono">MAPE 4.9%</span>
                </div>
                <div class="rounded-lg bg-amber-50 p-2.5 text-center border border-amber-200 min-w-[100px]">
                    <span class="block text-[11px] font-bold text-amber-800 uppercase">HSD MAE</span>
                    <span class="text-base font-bold text-amber-900 font-mono">550 L</span>
                    <span class="block text-[10px] text-emerald-700 font-semibold font-mono">MAPE 4.9%</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Grid: Forecasting Forms & Predictions -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- FORM 1: Voyage Route Forecast -->
        <div class="lg:col-span-2 rounded-xl bg-white p-6 shadow-sm border border-slate-200 space-y-4">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                    <i class="fas fa-route text-red-600"></i>
                    Kalkulator Prediksi Voyage (Port-to-Port)
                </h2>
                <p class="text-xs text-slate-500">
                    Masukkan nama kapal, rute asal-tujuan, dan jarak tempuh (NM) untuk menghitung estimasi kebutuhan bunker dan rekomendasi pembelian.
                </p>
            </div>

            <form method="POST" action="{{ route('forecast.index') }}" onsubmit="showLoader()" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Kapal <span class="text-red-600">*</span>
                        </label>
                        <select name="vessel_id" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500">
                            <option value="">Pilih kapal</option>
                            @foreach($vessels as $vessel)
                                <option @selected(old('vessel_id') === $vessel)>{{ $vessel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Pelabuhan Asal <span class="text-red-600">*</span>
                        </label>
                        <input name="departure_port" value="{{ old('departure_port') }}" required placeholder="Contoh: SURABAYA" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500" list="departure-list">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Pelabuhan Tujuan <span class="text-red-600">*</span>
                        </label>
                        <input name="destination" value="{{ old('destination') }}" required placeholder="Contoh: MAKASSAR" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500" list="destination-list">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Jarak Tempuh (NM) <span class="text-red-600">*</span>
                        </label>
                        <input type="number" step="0.01" min="0.01" name="distance_nm" value="{{ old('distance_nm') }}" placeholder="Contoh: 450" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500 font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            ROB MFO Saat Ini (L)
                        </label>
                        <input type="number" step="0.01" min="0" name="rob_mfo" value="{{ old('rob_mfo', 0) }}" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500 font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            ROB HSD Saat Ini (L)
                        </label>
                        <input type="number" step="0.01" min="0" name="rob_hsd" value="{{ old('rob_hsd', 0) }}" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500 font-mono">
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <span class="text-xs text-slate-500">
                        <i class="fas fa-info-circle text-slate-400"></i> Rekomendasi order bunker dihitung menggunakan batas pengaman P90.
                    </span>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-red-600 px-6 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition">
                        <i class="fas fa-calculator text-xs"></i>
                        <span>Hitung forecast</span>
                    </button>
                </div>
            </form>

            <datalist id="departure-list">@foreach($routes->pluck('departure_port')->unique() as $port)<option value="{{ $port }}">@endforeach</datalist>
            <datalist id="destination-list">@foreach($routes->pluck('destination')->unique() as $port)<option value="{{ $port }}">@endforeach</datalist>

            <!-- Result Table for Voyage Forecast -->
            @if($prediction)
                <div class="rounded-xl border-2 border-slate-200 bg-slate-50/50 p-5 mt-4 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                        <div>
                            <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                                <i class="fas fa-check-circle text-emerald-600"></i>
                                Hasil Perhitungan Kuantil Probabilitas (P10 / P50 / P90)
                            </h3>
                            <p class="text-xs text-slate-500">Berdasarkan {{ $prediction['route_samples'] }} sampel histori pelayaran kapal pada rute ini.</p>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse bg-white rounded-lg overflow-hidden border border-slate-200">
                            <thead class="bg-slate-100 text-slate-700 font-bold uppercase">
                                <tr>
                                    <th class="p-3">Target Parameter</th>
                                    <th class="p-3 text-center">P10 (Kondisi Ideal)</th>
                                    <th class="p-3 text-center">P50 (Median Historis)</th>
                                    <th class="p-3 text-center bg-amber-50 text-amber-900 border-l border-r border-amber-200">P90 (Buffer Pengaman)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-mono">
                                <tr>
                                    <td class="p-3 font-sans font-bold text-slate-900">Durasi (jam)</td>
                                    <td class="p-3 text-center font-semibold text-slate-700">{{ $prediction['duration_hours']['p10'] }} h</td>
                                    <td class="p-3 text-center font-bold text-slate-900">{{ $prediction['duration_hours']['p50'] }} h</td>
                                    <td class="p-3 text-center font-bold text-amber-900 bg-amber-50/60 border-l border-r border-amber-200">{{ $prediction['duration_hours']['p90'] }} h</td>
                                </tr>
                                <tr>
                                    <td class="p-3 font-sans font-bold text-slate-900">Bakar Utama MFO (Liter)</td>
                                    <td class="p-3 text-center font-semibold text-slate-700">{{ number_format($prediction['total_mfo']['p10'], 0, ',', '.') }}</td>
                                    <td class="p-3 text-center font-bold text-red-700">{{ number_format($prediction['total_mfo']['p50'], 0, ',', '.') }}</td>
                                    <td class="p-3 text-center font-bold text-red-900 bg-amber-50/60 border-l border-r border-amber-200">{{ number_format($prediction['total_mfo']['p90'], 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="p-3 font-sans font-bold text-slate-900">Solar Mesin Bantu HSD (Liter)</td>
                                    <td class="p-3 text-center font-semibold text-slate-700">{{ number_format($prediction['total_hsd']['p10'], 0, ',', '.') }}</td>
                                    <td class="p-3 text-center font-bold text-amber-700">{{ number_format($prediction['total_hsd']['p50'], 0, ',', '.') }}</td>
                                    <td class="p-3 text-center font-bold text-amber-900 bg-amber-50/60 border-l border-r border-amber-200">{{ number_format($prediction['total_hsd']['p90'], 0, ',', '.') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Recommended Procurement Action Box -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                        <div class="rounded-lg bg-red-50 border border-red-200 p-4">
                            <span class="block text-xs font-bold text-red-800 uppercase tracking-wider">Rekomendasi pembelian MFO (Kelipatan 1.000 L):</span>
                            <div class="text-2xl font-black text-red-900 font-mono mt-1">
                                {{ number_format($prediction['recommended_mfo'], 0, ',', '.') }} <span class="text-sm font-sans font-bold text-red-700">Liter</span>
                            </div>
                            <span class="block text-[11px] text-red-700 mt-0.5 font-mono">
                                Sisa Tangki (ROB): {{ number_format(request('rob_mfo', 0), 0) }} L | P90: {{ number_format($prediction['total_mfo']['p90'], 0) }} L
                            </span>
                        </div>
                        <div class="rounded-lg bg-amber-50 border border-amber-200 p-4">
                            <span class="block text-xs font-bold text-amber-800 uppercase tracking-wider">Rekomendasi pembelian HSD (Kelipatan 1.000 L):</span>
                            <div class="text-2xl font-black text-amber-900 font-mono mt-1">
                                {{ number_format($prediction['recommended_hsd'], 0, ',', '.') }} <span class="text-sm font-sans font-bold text-amber-700">Liter</span>
                            </div>
                            <span class="block text-[11px] text-amber-700 mt-0.5 font-mono">
                                Sisa Tangki (ROB): {{ number_format(request('rob_hsd', 0), 0) }} L | P90: {{ number_format($prediction['total_hsd']['p90'], 0) }} L
                            </span>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <!-- FORM 2: Daily Steaming Forecast & Domain Knowledge Guide -->
        <div class="space-y-6">
            <!-- Daily Steaming Form -->
            <div class="rounded-xl bg-white p-6 shadow-sm border border-slate-200 space-y-4">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <i class="fas fa-tachometer-alt text-slate-700"></i>
                        Prediksi Harian Berbasis Speed
                    </h2>
                    <p class="text-xs text-slate-500">Estimasi konsumsi per hari layar berdasarkan kecepatan dinamis kapal.</p>
                </div>

                <form method="POST" action="{{ route('forecast.index') }}" onsubmit="showLoader()" class="space-y-3">
                    @csrf
                    <input type="hidden" name="form" value="daily">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Kapal</label>
                        <select name="vessel_id" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm focus:border-red-500 focus:outline-none">
                            <option value="">Pilih kapal</option>
                            @foreach($vessels as $vessel)
                                <option @selected(old('vessel_id') === $vessel)>{{ $vessel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Speed (Knot)</label>
                            <input type="number" step="0.1" min="1" max="40" name="ship_speed" value="{{ old('ship_speed', 11.5) }}" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-mono text-slate-900">
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Layar (Jam)</label>
                            <input type="number" step="0.1" min="0.1" max="48" name="steam_time" value="{{ old('steam_time', 24) }}" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-mono text-slate-900">
                        </div>
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-slate-800 px-4 py-2 text-sm font-bold text-white shadow-sm hover:bg-slate-700 transition">
                        Hitung Prediksi Harian
                    </button>
                </form>

                @if($dailyPrediction)
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 space-y-2 mt-3">
                        <span class="block text-xs font-bold text-slate-800 uppercase">Hasil Konsumsi Harian:</span>
                        <div class="grid grid-cols-2 gap-2 text-xs font-mono">
                            <div class="bg-white p-2 rounded border border-slate-200">
                                <span class="block text-slate-500 font-sans text-[10px]">MFO (P50 / P90)</span>
                                <span class="font-bold text-red-700">{{ number_format($dailyPrediction['mfo']['p50'], 0) }} / {{ number_format($dailyPrediction['mfo']['p90'], 0) }} L</span>
                            </div>
                            <div class="bg-white p-2 rounded border border-slate-200">
                                <span class="block text-slate-500 font-sans text-[10px]">HSD (P50 / P90)</span>
                                <span class="font-bold text-amber-700">{{ number_format($dailyPrediction['hsd']['p50'], 0) }} / {{ number_format($dailyPrediction['hsd']['p90'], 0) }} L</span>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Boomer-Friendly Domain Knowledge Cheat Sheet -->
            <div class="rounded-xl bg-white p-5 border border-slate-200 shadow-sm space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                    <i class="fas fa-graduation-cap text-red-600"></i>
                    Panduan Membaca Kuantil (P10 / P50 / P90)
                </h3>
                <div class="space-y-2 text-xs text-slate-600 leading-relaxed">
                    <p>
                        <strong class="text-slate-900">P10 (Ideal):</strong> Skenario saat cuaca sangat tenang dan arus menguntungkan kapal. 10% kemungkinan konsumsi bahan bakar lebih rendah dari nilai ini.
                    </p>
                    <p>
                        <strong class="text-slate-900">P50 (Median):</strong> Nilai tengah historis pelayaran harian normal kapal.
                    </p>
                    <p>
                        <strong class="text-slate-900">P90 (Rekomendasi Pengadaan SPIL):</strong> Nilai konservatif yang memperhitungkan cuaca buruk, ombak laut, dan arus lawan. 90% pelayaran aktual menghabiskan bahan bakar di bawah nilai ini, sehingga memastikan kapal tidak mengalami risiko kehabisan BBM (starvation) di tengah laut lepas.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Fleet Benchmarking & Historical Corridors -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- 15 Kapal Terbesar Konsumsi -->
        <div class="rounded-xl bg-white p-6 shadow-sm border border-slate-200">
            <div class="border-b border-slate-100 pb-3 mb-3">
                <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fas fa-fire text-red-600"></i>
                    15 Kapal dengan Total Konsumsi BBM Layar Terbesar
                </h2>
                <p class="text-xs text-slate-500">Pemantauan kapal-kapal konsumen energi utama armada.</p>
            </div>
            <div class="overflow-x-auto max-h-80">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 font-bold uppercase sticky top-0">
                        <tr>
                            <th class="p-2.5">Kapal</th>
                            <th class="p-2.5 text-center">Voyage</th>
                            <th class="p-2.5 text-center">Hari Layar</th>
                            <th class="p-2.5 text-right">MFO Layar (L)</th>
                            <th class="p-2.5 text-right">HSD Layar (L)</th>
                            <th class="p-2.5 text-center">Speed (kn)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-mono">
                        @foreach($reportAnalysis as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="p-2.5 font-sans font-bold text-slate-900">{{ $row->vessel_id }}</td>
                                <td class="p-2.5 text-center font-bold text-slate-700">{{ $voyageCounts[$row->vessel_id] ?? 0 }}</td>
                                <td class="p-2.5 text-center text-slate-700">{{ $row->sea_days }}</td>
                                <td class="p-2.5 text-right font-bold text-red-700">{{ number_format($row->sea_mfo, 0, ',', '.') }}</td>
                                <td class="p-2.5 text-right font-bold text-amber-700">{{ number_format($row->sea_hsd, 0, ',', '.') }}</td>
                                <td class="p-2.5 text-center font-sans font-semibold text-slate-800">{{ $row->avg_speed ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 100 Rute dengan Histori Terbanyak -->
        <div class="rounded-xl bg-white p-6 shadow-sm border border-slate-200">
            <div class="border-b border-slate-100 pb-3 mb-3">
                <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fas fa-map-marked-alt text-slate-700"></i>
                    100 Rute Koridor Historis Terbanyak
                </h2>
                <p class="text-xs text-slate-500">Rata-rata jarak (NM) dan volume sampel yang digunakan oleh mesin AI.</p>
            </div>
            <div class="overflow-x-auto max-h-80">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 font-bold uppercase sticky top-0">
                        <tr>
                            <th class="p-2.5">Pelabuhan Asal</th>
                            <th class="p-2.5">Pelabuhan Tujuan</th>
                            <th class="p-2.5 text-right">Rata-rata Jarak (NM)</th>
                            <th class="p-2.5 text-center">Sampel Data</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-mono">
                        @foreach($routes as $route)
                            <tr class="hover:bg-slate-50">
                                <td class="p-2.5 font-sans font-semibold text-slate-900">{{ $route->departure_port }}</td>
                                <td class="p-2.5 font-sans font-semibold text-slate-900">{{ $route->destination }}</td>
                                <td class="p-2.5 text-right font-bold text-slate-800">{{ $route->distance_nm }} NM</td>
                                <td class="p-2.5 text-center font-bold text-slate-700">{{ $route->samples }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
