@extends('layouts.app')

@section('title', 'Analisis Laporan Maritim')

@section('content')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
@php
    $s = $analysis['summary'];
    $q = $analysis['quality'];
    $scope = $analysis['scope'];
@endphp
<div id="maritime-analysis" class="mx-auto max-w-7xl space-y-5 text-gray-800">
    <header class="border-b border-gray-300 pb-4">
        <h1 class="text-2xl font-bold text-gray-900">Analisis Laporan Maritim</h1>
        <p class="mt-1 text-sm text-gray-600">Lihat perjalanan, pemakaian BBM, dan pola kapal atau rute yang ingin Anda periksa. Mulai dari ringkasan; tekan angkanya untuk membuka penjelasan dan data sumber.</p>
        @if($syncRun && $syncRun->active_key)<p class="mt-2 text-sm text-red-700">Pengambilan data sedang berjalan. <a data-analysis-jump href="#sync-tools" class="font-semibold underline">Lihat progres</a></p>@endif
        <details class="mt-2 text-sm text-gray-600"><summary class="cursor-pointer font-semibold">Bagaimana laporan dihitung?</summary>
            <p class="mt-2">Satu perjalanan berarti satu asal → tujuan, misalnya Surabaya → Makassar. Laporan tiba (Arrival) dipasangkan dengan laporan berangkat (Departure) kapal yang sama. Pasangan ini mengikuti waktu dan rute yang tersedia; belum dikonfirmasi oleh mentor. Perjalanan tanpa laporan berangkat tidak masuk ringkasan.</p>
            <p class="mt-2">Laporan di laut (At Sea) dan di pelabuhan (In Port) dihitung terpisah dari total perjalanan, agar BBM tidak dihitung dua kali. Untuk kapal, tanggal, dan kondisi yang sama, hanya versi terbaru yang dipakai. Versi sebelumnya tetap dapat dibuka di data sumber.</p>
        </details>
        @if(count($dailyAnomalies['revisions'] ?? []) > 0)
            <details data-report-revision="information" class="mt-3 rounded border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">
                <summary class="cursor-pointer font-semibold">{{ count($dailyAnomalies['revisions']) }} laporan memiliki versi sebelumnya · versi terbaru sudah dipakai</summary>
                <p class="mt-2">Ini riwayat perubahan, bukan kesalahan data. Versi tidak dijumlahkan. Buka sumber bila ingin membandingkan isian lama dan terbaru.</p>
                <ul class="mt-2 space-y-1">@foreach($dailyAnomalies['revisions'] as $revision)
                    <li><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.data', ['type' => $revision['session'], 'vessel_id' => $revision['vessel_id'], 'start_date' => $revision['date'], 'end_date' => $revision['date']]) }}">{{ $revision['vessel_id'] }} · {{ $revision['date'] }} · {{ $revision['session'] === 'sea' ? 'Di laut' : 'Di pelabuhan' }}</a>: perubahan pada {{ implode(', ', array_map(fn ($field) => ['rob_hsd' => 'sisa stok HSD (rob_hsd)', 'rob_mfo' => 'sisa stok MFO (rob_mfo)'][$field] ?? 'kolom sumber '.$field, $revision['changed_fields'])) }}.</li>
                @endforeach</ul>
            </details>
        @endif
        <a href="{{ route('report.analysis.data') }}" class="mt-3 inline-block rounded bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">Lihat seluruh data dan penanda anomali</a>
        @can('admin-access')<a href="{{ route('report.analysis.names') }}" class="ml-3 inline-block text-sm font-semibold text-red-700 underline">Periksa nama pelabuhan</a>@endcan
        <p class="mt-2 flex items-center gap-1 text-xs text-gray-600">
            <span id="api-status-dot" class="inline-block h-2 w-2 rounded-full bg-gray-400"></span>
            <span id="api-status-text">Memeriksa koneksi ke server SPIL…</span>
        </p>
        @if(isset($syncStatus) && count($syncStatus))
            <details class="mt-2 text-xs text-gray-600">
                <summary class="cursor-pointer">Pengambilan data terakhir (buka rincian)</summary>
                <ul class="mt-2 max-h-40 space-y-1 overflow-auto">
                @foreach($syncStatus as $sync)
                    <li>{{ ['daily' => 'Harian', 'unified' => 'Empat laporan', 'summary' => 'Noon'][$sync->sync_type] ?? $sync->sync_type }} {{ $sync->target_date }}: {{ $sync->status }}{{ $sync->message ? ' ('.$sync->message.')' : '' }}</li>
                @endforeach
                </ul>
            </details>
        @endif
    </header>

    @if(session('success'))
        <p class="rounded border border-green-300 bg-green-50 p-3 text-sm text-green-800">{{ session('success') }}</p>
    @endif


    <nav class="flex flex-wrap gap-2" aria-label="Jenis analisis">
        @foreach(['overall' => 'Keseluruhan', 'vessel' => 'Per kapal', 'route' => 'Per rute'] as $key => $label)
            <a href="{{ route('report.analysis', ['scope' => $key, 'start_date' => $analysis['start_date'], 'end_date' => $analysis['end_date']]) }}"
               class="rounded border px-4 py-2 text-sm font-semibold {{ $scope === $key ? 'border-red-700 bg-red-700 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">
                {{ $label }}
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('report.analysis') }}" class="grid grid-cols-2 gap-4 rounded border border-gray-200 bg-white p-5 md:grid-cols-4">
        <input type="hidden" name="scope" value="{{ $scope }}">
        @if($scope === 'vessel' && ($analysis['latest'] ?? null))
            <label class="col-span-2 block text-sm font-semibold md:col-span-1">Kapal
                <select name="vessel_id" class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                    @foreach($analysis['vessels'] as $v)
                        <option value="{{ $v['id'] }}" @selected($analysis['vessel_id'] === $v['id'])>{{ $v['name'] }} ({{ $v['id'] }})</option>
                    @endforeach
                </select>
            </label>
        @elseif($scope === 'route')
            <label class="col-span-2 block text-sm font-semibold">Rute
                <select name="route_key" class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                    @foreach($analysis['routes'] as $r)
                        <option value="{{ $r['key'] }}" @selected($analysis['route_key'] === $r['key'])>{{ $r['label'] }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label class="block text-sm font-semibold">Dari tanggal
            <input type="date" name="start_date" value="{{ $analysis['start_date'] }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
        </label>
        <label class="block text-sm font-semibold">Sampai tanggal
            <input type="date" name="end_date" value="{{ $analysis['end_date'] }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
        </label>
        <div class="flex items-end"><button type="submit" class="w-full rounded bg-red-700 px-4 py-2 text-base font-semibold text-white hover:bg-red-800">Tampilkan</button></div>
    </form>

    @if($errors->any())
        <p class="rounded border border-red-300 bg-white p-3 text-red-700">{{ $errors->first() }}</p>
    @endif

    <nav id="analysis-navigation" class="sticky top-0 z-20 flex gap-2 overflow-x-auto rounded border border-gray-200 bg-white p-3 shadow-sm" aria-label="Lompat ke bagian analisis">
        @foreach(['management-summary-title' => 'Ringkasan', 'charts-title' => 'Grafik', 'recent-trips-title' => 'Perjalanan', 'daily-activity' => 'Aktivitas & stok', 'data-checks' => 'Pemeriksaan data', 'analysis-glossary' => 'Arti istilah'] as $target => $label)
            <a data-analysis-jump href="#{{ $target }}" class="shrink-0 rounded border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700 hover:border-red-700 hover:text-red-700">{{ $label }}</a>
        @endforeach
        @if($scope === 'vessel' && ($analysis['latest'] ?? null))<a data-analysis-jump href="#vessel-status" class="rounded border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700 hover:text-red-700">Status kapal</a>@endif
        @can('admin-access')<a data-analysis-jump href="#sync-tools" class="shrink-0 rounded border border-gray-300 px-3 py-2 text-sm font-semibold text-red-700">Tarik data</a>@endcan
    </nav>
    @if($scope === 'vessel' && ($analysis['latest'] ?? null))
        <p id="selected-vessel-context" class="rounded border border-gray-200 bg-white p-4 text-sm">
            <strong>{{ $analysis['ship_spec']['name'] ?? $analysis['vessel_id'] }} ({{ $analysis['vessel_id'] }})</strong> · Semua bagian di bawah mengikuti kapal dan tanggal yang Anda pilih.
            @if($analysis['latest']['voyage']) · Perjalanan terakhir tercatat: <strong>{{ $analysis['latest']['voyage']->departure_port }} → {{ $analysis['latest']['voyage']->destination }}</strong>.@endif
            <a data-analysis-jump href="#vessel-status" class="font-semibold text-red-700 underline">Lihat laporan dan stok terakhir</a>
        </p>
    @endif

    @php
        $headline = (array) ($insights['headline'] ?? []);
        $fuelSplit = (array) ($insights['fuel_split'] ?? []);
        $timeSplit = (array) ($insights['time_split'] ?? []);
        $trend = (array) ($insights['trend'] ?? []);
        $routeRows = (array) ($insights['routes'] ?? []);
        $portRows = (array) ($insights['ports'] ?? []);
        $efficiencyRows = (array) ($insights['efficiency'] ?? []);
        $fuelAtSea = (array) ($fuelSplit['at_sea'] ?? []);
        $fuelInPort = (array) ($fuelSplit['in_port'] ?? []);
        $fuelGrandTotal = (float) ($fuelAtSea['total'] ?? 0) + (float) ($fuelInPort['total'] ?? 0);
        $seaFuelPct = $insights['fuel_split']['sea_pct'] ?? null;
        $timeAtSeaPct = $timeSplit['voyage_pct'] ?? null;
        $voyageCount = $headline['voyages'] ?? null;
        $changePct = $trend['change_pct'] ?? null;
        $voyagesNow = $trend['voyages_now'] ?? null;
        $voyagesPrevious = $trend['voyages_previous'] ?? null;
        $fmt = static function ($value, $decimals = 1) {
            return $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
        };
        $unit = static function ($value, $suffix, $decimals = 1) use ($fmt) {
            return $value === null ? '—' : $fmt($value, $decimals).' '.$suffix;
        };
        $signedPct = static function ($value) use ($fmt) {
            if ($value === null) {
                return '—';
            }
            return ((float) $value > 0 ? '+' : '').$fmt((float) $value, 1).'%';
        };
        $range = static function ($min, $max) use ($fmt) {
            return ($min === null && $max === null)
                ? '—'
                : ($min === null ? '—' : $fmt($min, 1)).'–'.($max === null ? '—' : $fmt($max, 1));
        };
        $qualifyingRoutes = array_values(array_filter($routeRows, fn ($route) => (int) ($route['voyages'] ?? 0) >= 3));
        // Intensitas teramati, bukan ranking efisiensi yang mengontrol ukuran/rute/muatan.
        $heaviestRoute = collect($qualifyingRoutes)
            ->filter(fn ($route) => ($route['avg_l_per_nm'] ?? null) !== null)
            ->sortByDesc(fn ($route) => (float) $route['avg_l_per_nm'])
            ->first();
        $efficientRoute = collect($qualifyingRoutes)
            ->filter(fn ($route) => ($route['avg_l_per_nm'] ?? null) !== null)
            ->sortBy(fn ($route) => (float) $route['avg_l_per_nm'])
            ->first();
        $longestPort = collect($portRows)
            ->filter(fn ($port) => (int) ($port['calls'] ?? 0) >= 3)
            ->sortByDesc(fn ($port) => (float) ($port['avg_days'] ?? 0))
            ->first();
        $worstVessel = collect($efficiencyRows)
            ->filter(fn ($row) => ($row['vs_fleet_pct'] ?? null) !== null && (float) $row['vs_fleet_pct'] > 0)
            ->last();
        $findings = [];
        if ($heaviestRoute) {
            $routeName = ($heaviestRoute['origin'] ?? '—').' → '.($heaviestRoute['destination'] ?? '—');
            $findings[] = ['label' => 'Rute dengan BBM per jarak paling besar', 'lines' => [[
                'text' => 'Rute '.$routeName.' memakai '.$fmt($heaviestRoute['avg_l_per_nm'] ?? null, 1).' liter per mil laut — tertinggi di antara rute dengan minimal 3 perjalanan ('.$fmt($heaviestRoute['voyages'] ?? null, 0).' perjalanan).',
            ]]];
        }
        if ($efficientRoute && $heaviestRoute && $efficientRoute['origin'] !== $heaviestRoute['origin']) {
            $routeName = ($efficientRoute['origin'] ?? '—').' → '.($efficientRoute['destination'] ?? '—');
            $findings[] = ['label' => 'Rute dengan BBM per jarak paling kecil', 'lines' => [[
                'text' => 'Rute '.$routeName.' mencatat '.$fmt($efficientRoute['avg_l_per_nm'] ?? null, 1).' liter per mil laut ('.$fmt($efficientRoute['voyages'] ?? null, 0).' perjalanan). Belum tentu lebih hemat: jenis kapal, muatan, dan kegiatan di perjalanan bisa berbeda.',
            ]]];
        }
        $operationalFindings = [];
        if ($longestPort) {
            $operationalFindings[] = ['label' => 'Pelabuhan terlama', 'text' => 'Kapal rata-rata '.$fmt($longestPort['avg_days'] ?? null, 1).' hari di '.($longestPort['port'] ?? '—').' ('.$fmt($longestPort['calls'] ?? null, 0).' kunjungan).'];
        }
        if ($worstVessel) {
            $operationalFindings[] = ['label' => 'BBM per jarak kapal di atas rata-rata', 'text' => 'L/NM kapal '.($worstVessel['vessel_id'] ?? '—').' tercatat '.$fmt($worstVessel['vs_fleet_pct'] ?? null, 1).'% di atas rata-rata pilihan ini. Ini belum berarti boros; ukuran kapal, rute, muatan, dan cuaca bisa berbeda.'];
        }
        $remainingFindings = 3 - count($findings);
        if (count($operationalFindings) <= $remainingFindings) {
            foreach ($operationalFindings as $operationalFinding) {
                $findings[] = ['label' => $operationalFinding['label'], 'lines' => [['text' => $operationalFinding['text']]]];
            }
        } elseif ($operationalFindings) {
            $findings[] = ['label' => 'Temuan operasional', 'lines' => array_map(fn ($item) => ['text' => $item['label'].': '.$item['text']], $operationalFindings)];
        }
        $findings = array_slice($findings, 0, 3);
    @endphp

    <section class="rounded border border-gray-200 bg-white p-6" aria-labelledby="management-summary-title">
        <h2 id="management-summary-title" class="text-lg font-bold">Ringkasan perjalanan dan BBM</h2>
        <p class="mt-1 text-sm text-gray-600">
            Cakupan: <strong>{{ $insights['scope']['text'] ?? 'Seluruh armada' }}</strong>
            ({{ \Carbon\Carbon::parse($analysis['start_date'], 'Asia/Jakarta')->format('d M Y') }}
            s/d {{ \Carbon\Carbon::parse($analysis['end_date'], 'Asia/Jakarta')->format('d M Y') }}).
        </p>
        @php
            $metricParams = ['scope' => $scope, 'start_date' => $analysis['start_date'], 'end_date' => $analysis['end_date']];
            if($scope === 'vessel') $metricParams['vessel_id'] = $analysis['vessel_id'];
            if($scope === 'route') $metricParams['route_key'] = $analysis['route_key'];
            $metricCards = [
                'journeys' => ['Perjalanan antarpelabuhan', $fmt($voyageCount, 0), 'Satu asal → tujuan. Contoh: Surabaya → Makassar dihitung satu perjalanan.'],
                'distance' => ['Total jarak', $unit($headline['total_nm'] ?? null, 'NM', 1), 'Jumlah jarak yang dicatat saat tiba (Arrival). NM berarti mil laut.'],
                'average_distance' => ['Rata-rata jarak satu perjalanan', $unit($headline['avg_distance_nm'] ?? null, 'NM/perjalanan', 1), $scope === 'vessel' ? 'Dihitung dari perjalanan kapal ini; perjalanan pendek dan panjang bisa tercampur.' : 'Dihitung dari semua perjalanan pada pilihan ini. Rata-rata masing-masing kapal ada tepat di bawah kartu.'],
                'speed' => ['Kecepatan dari jarak ÷ waktu', $unit($headline['avg_speed_knots'] ?? null, 'knot', 1), ($headline['avg_speed_knots'] ?? null) === null ? 'Belum cukup jarak dan waktu untuk dihitung.' : 'Setara sekitar '.$fmt($headline['avg_speed_knots'], 1).' mil laut per jam. '.$fmt($headline['speed_fallback_legs'] ?? 0, 0).' perjalanan memakai waktu berangkat–tiba, yang bisa termasuk menunggu. Bukan angka kecepatan yang ditulis kru.'],
                'fuel' => ['Total BBM perjalanan', $unit($headline['total_fuel_l'] ?? null, 'L', 0), 'BBM yang dipakai selama perjalanan, termasuk manuver saat berangkat. Bukan sisa stok.'],
                'consumption' => ['BBM per mil laut (L/NM)', $unit($headline['avg_l_per_nm'] ?? null, 'liter per mil laut', 1), ($headline['avg_l_per_nm'] ?? null) === null ? 'Belum ada perjalanan yang bisa dipakai untuk menghitung BBM per jarak.' : 'Setara '.$fmt($headline['avg_l_per_nm'] * 100, 0).' liter untuk setiap 100 mil laut pada perjalanan yang sudah terjadi. Bukan jumlah pasti untuk rencana pembelian.'],
                'time' => ['Waktu perjalanan vs jeda pelabuhan', $timeAtSeaPct === null ? 'Belum cukup data' : $fmt($timeAtSeaPct, 1).'%', $timeAtSeaPct === null ? 'Belum ada jeda pelabuhan yang bisa dibandingkan; bukan berarti kapal selalu berlayar.' : 'Dari setiap 100 jam yang bisa dibandingkan, sekitar '.$fmt($timeAtSeaPct, 1).' jam antara berangkat–tiba dan '.$fmt(100 - $timeAtSeaPct, 1).' jam di antara tiba–berangkat berikutnya. Bukan jam mesin menyala.'],
            ];
        @endphp
        <p class="mt-3 text-xs text-gray-600">Tekan kartu untuk melihat penjelasan dan laporan yang dipakai menghitungnya.</p>
        <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($metricCards as $metricKey => [$metricLabel, $metricValue, $metricNote])
                <a data-metric-link href="{{ route('report.analysis.metric', $metricParams + ['metric' => $metricKey]) }}" aria-haspopup="dialog" class="block rounded border border-gray-200 bg-white p-5 hover:border-red-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700">
                    <p class="text-sm text-gray-600">{{ $metricLabel }}</p>
                    <p class="mt-2 break-words text-2xl font-bold">{{ $metricValue }}</p>
                    <p class="mt-1 text-xs text-gray-600">{{ $metricNote }}</p>
                    <span class="mt-2 inline-block text-xs font-semibold text-red-700">Lihat rincian →</span>
                </a>
            @endforeach
        </div>
        @if($scope !== 'vessel')
            <div id="average-distance-by-vessel" class="mt-5 rounded border border-gray-200 bg-gray-50 p-4">
                <h3 class="text-base font-bold">Rata-rata jarak perjalanan tiap kapal {{ $scope === 'route' ? 'di rute ini' : 'di semua rute' }}</h3>
                <p class="mt-1 text-sm text-gray-600">Untuk setiap kapal: total jarak ÷ jumlah perjalanannya pada pilihan tanggal{{ $scope === 'route' ? ' dan rute' : '' }}. Contoh, 300 NM dalam 2 perjalanan berarti rata-rata 150 NM sekali jalan.</p>
                @if($scope === 'overall')
                    <a class="mt-2 inline-block text-sm font-semibold text-red-700 underline" href="{{ route('report.analysis', ['scope' => 'route', 'start_date' => $analysis['start_date'], 'end_date' => $analysis['end_date']]) }}">Pilih rute untuk melihat rata-rata tiap kapal pada rute itu →</a>
                @endif
                <div class="mt-3 max-h-[24rem] overflow-auto rounded border border-gray-200 bg-white">
                    <table class="w-full min-w-[570px] text-left text-sm">
                        <thead class="sticky top-0 bg-gray-100"><tr><th class="p-3">Kapal</th><th class="p-3 text-right">Perjalanan</th><th class="p-3 text-right">Total jarak</th><th class="p-3 text-right">Rata-rata sekali jalan</th></tr></thead>
                        <tbody>
                            @forelse($analysis['by_vessel'] as $v)
                                <tr data-vessel-distance-row="{{ $v['id'] }}" class="border-t border-gray-100"><td class="p-3">{{ $v['name'] }} ({{ $v['id'] }})</td><td class="p-3 text-right">{{ $fmt($v['voyages'], 0) }}</td><td class="p-3 text-right">{{ $unit($v['distance_nm'], 'NM', 1) }}</td><td class="p-3 text-right font-semibold">{{ $unit($v['avg_distance_nm'], 'NM/perjalanan', 1) }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="p-3 text-center text-gray-600">Belum ada perjalanan kapal yang bisa dihitung pada pilihan ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
        @if((int) $voyageCount === 0)
            <p class="mt-4 text-sm font-semibold text-red-700">Belum ada perjalanan pada periode ini.</p>
        @endif
        <p class="mt-4 text-sm text-gray-600">
            @if($seaFuelPct === null)
                Belum ada data bahan bakar untuk membandingkan kegiatan di laut dan di pelabuhan.
            @else
                Dari setiap 100 liter pada laporan harian, sekitar {{ $fmt($seaFuelPct, 1) }} liter tercatat di laut dan {{ $fmt(100 - $seaFuelPct, 1) }} liter di pelabuhan
                ({{ number_format(($fuelAtSea['reports'] ?? 0) + ($fuelInPort['reports'] ?? 0), 0, ',', '.') }} laporan). Ini sumber harian, tidak ditambahkan ke total BBM perjalanan di atas.
                @if($scope === 'route')Pada tanggal kapal berganti rute, laporan harian bisa mencakup rute lain juga.@endif
            @endif
            <a data-metric-link aria-haspopup="dialog" href="{{ route('report.analysis.metric', $metricParams + ['metric' => 'fuel_split']) }}" class="font-semibold text-red-700 underline">Rincian harian</a>
        </p>
        <div class="mt-5 rounded border border-gray-200 bg-gray-50 p-5">
            <p class="text-sm font-semibold text-gray-600">Perubahan dibanding periode sebelumnya</p>
            @if($changePct === null)
                <p class="mt-2 text-2xl font-bold text-gray-600">Belum bisa dibandingkan</p>
                <p class="mt-1 text-xs text-gray-600">Perjalanan periode sebelumnya belum cukup untuk menilai perubahan pemakaian BBM.</p>
            @elseif((float) $changePct < 0)
                <p class="mt-2 text-2xl font-bold text-gray-800">BBM per jarak turun {{ $fmt(abs((float) $changePct), 1) }}%</p>
                <p class="mt-1 text-xs text-gray-600">Penurunan belum tentu berarti hemat: kapal dan rute yang dipakai mungkin berbeda dari periode sebelumnya.</p>
            @elseif((float) $changePct > 0)
                <p class="mt-2 text-2xl font-bold text-gray-800">BBM per jarak naik {{ $fmt((float) $changePct, 1) }}%</p>
                <p class="mt-1 text-xs text-gray-600">Kenaikan belum tentu berarti boros: kapal dan rute yang dipakai mungkin berbeda dari periode sebelumnya.</p>
            @else
                <p class="mt-2 text-2xl font-bold text-gray-600">BBM per jarak tidak berubah</p>
            @endif
            @if($changePct !== null)<p class="mt-2 text-sm">Setara {{ $fmt($trend['l_per_nm_now'] * 100, 0) }} liter untuk 100 mil laut, dibanding {{ $fmt($trend['l_per_nm_previous'] * 100, 0) }} liter sebelumnya. Yang dibandingkan bukan total BBM.</p>@endif
            <p class="mt-2 text-sm text-gray-600">Perjalanan periode ini: <strong>{{ $fmt($voyagesNow, 0) }}</strong> · periode sebelumnya: <strong>{{ $fmt($voyagesPrevious, 0) }}</strong></p>
            @php $matched = $insights['advanced']['matched']; @endphp
            @include('pages.partials.maritime_matched', ['matched' => $matched])
            <a data-metric-link aria-haspopup="dialog" href="{{ route('report.analysis.metric', $metricParams + ['metric' => 'trend']) }}" class="mt-2 inline-block text-sm font-semibold text-red-700 underline">Lihat perjalanan yang dibandingkan</a>
        </div>
        <details class="mt-4" data-summary-distributions>
            <summary class="cursor-pointer text-sm font-semibold text-red-700">Apakah satu angka rata-rata sudah cukup menggambarkan perjalanan ini?</summary>
            <p class="mt-2 text-sm text-gray-600">Belum tentu. Perjalanan pendek dan panjang, muatan, atau kondisi berbeda bisa tercampur. Berikut perbedaan yang terlihat pada pilihan Anda.</p>
            <div class="mt-3 grid gap-3 lg:grid-cols-3">
                @foreach($insights['advanced']['distributions'] as $distribution)
                    @if(in_array($distribution['label'], ['Jarak (NM)', 'Durasi kalender (jam)', 'Intensitas per perjalanan (L/NM)'], true))
                        @include('pages.partials.maritime_distribution', ['distribution' => $distribution])
                    @endif
                @endforeach
            </div>
        </details>
    </section>

    <dialog id="metric-dialog" aria-labelledby="metric-detail-title" class="w-[96vw] max-w-6xl rounded border border-gray-200 bg-white p-0 text-gray-800 shadow-xl" style="max-height:90vh">
        <div class="sticky top-0 z-10 flex justify-end border-b border-gray-200 bg-white p-3">
            <button type="button" id="metric-close" class="rounded border border-gray-300 px-3 py-1 text-sm font-semibold hover:bg-gray-50" autofocus>Tutup ✕</button>
        </div>
        <div id="metric-content" class="p-5" aria-live="polite"></div>
    </dialog>
    <style>#metric-dialog::backdrop { background: rgba(17, 24, 39, .45); }</style>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="key-findings-title">
        <h2 id="key-findings-title" class="text-lg font-bold">Temuan Penting</h2>
        @if($findings)
            <ul class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($findings as $finding)
                    <li class="rounded border border-gray-200 p-4">
                        <p class="text-sm font-semibold text-red-700">{{ $finding['label'] }}</p>
                        @foreach($finding['lines'] as $line)
                            <p class="mt-1 text-sm leading-relaxed">{{ $line['text'] }}</p>
                        @endforeach
                    </li>
                @endforeach
            </ul>
            @if(count($findings) < 2)
                <p class="mt-3 text-sm text-gray-600">Belum cukup data untuk membandingkan.</p>
            @endif
        @else
            <p class="mt-3 text-sm text-gray-600">Belum cukup data untuk membandingkan.</p>
        @endif
    </section>

    @php
        $detailRoutes = array_slice($routeRows, 0, 20);
        $fuelRows = [
            ['label' => 'Di Laut', 'data' => $fuelAtSea],
            ['label' => 'Di Pelabuhan', 'data' => $fuelInPort],
        ];
    @endphp

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="charts-title">
        <h2 id="charts-title" class="text-lg font-bold">Grafik · lihat pola pemakaian BBM</h2>
        <div class="mt-4 grid gap-6 lg:grid-cols-2">
            <div>
                <h3 class="text-sm font-semibold">Bagaimana BBM per jarak berubah tiap bulan?</h3>
                <p class="text-xs text-gray-600">Garis yang naik berarti lebih banyak BBM untuk jarak yang sama, bukan selalu lebih banyak total BBM. Satu titik merangkum perjalanan yang tiba pada bulan itu. Bulan yang belum seluruhnya masuk tanggal pilihan diberi label “sebagian bulan”.</p>
                <div class="relative mt-2 h-48 w-full">
                    <canvas id="chartMonthlyLnm"></canvas>
                </div>
                @if($scope === 'overall')<p class="mt-2 text-xs text-gray-600">Kapal dan rute bisa berganti tiap bulan. Jadi garis armada yang turun belum membuktikan satu kapal makin hemat.</p>@endif
                @php
                    $fullMonths = array_values(array_filter($analysis['monthly'], fn ($m) => !$m['partial_period'] && $m['voyages'] >= 5));
                    usort($fullMonths, fn ($a, $b) => $b['liters_per_nm'] <=> $a['liters_per_nm']);
                @endphp
                @if($fullMonths)<p class="mt-2 text-xs text-gray-600">BBM per jarak paling besar pada bulan lengkap: <strong>{{ $fullMonths[0]['month'] }}</strong> ({{ number_format($fullMonths[0]['liters_per_nm'], 1, ',', '.') }} L/NM, {{ $fullMonths[0]['voyages'] }} perjalanan). Belum berarti boros; muatan, rute, dan kegiatan bisa berbeda.</p>@endif
                <a href="#monthly-data" onclick="document.getElementById('monthly-data').open = true" class="mt-2 inline-block text-xs text-red-700 underline">Lihat angka dan jumlah perjalanan per bulan</a>
            </div>
            <div>
                <p class="text-sm font-semibold">Saat kapal lebih cepat, apakah BBM mesin utama juga lebih besar?</p>
                <p class="text-xs text-gray-600">Bandingkan batang BBM dengan garis kecepatan: apakah keduanya naik atau turun bersamaan? Titik adalah rata-rata bulanan dari laporan dengan kecepatan positif. Pola yang bergerak bersamaan belum membuktikan kecepatan penyebabnya; ini juga bukan total semua mesin.</p>
                <div class="relative mt-2 h-48 w-full">
                    <canvas id="chartSpeedFuel"></canvas>
                </div>
            </div>
            <div>
                <p class="text-sm font-semibold">Apakah kapal bermesin besar memakai lebih banyak BBM per jarak?</p>
                <p class="text-xs text-gray-600">Batang yang tinggi berarti lebih banyak liter per mil laut pada kelompok kapasitas mesin itu. Kelompok memakai data kapasitas kapal, bukan daya yang sedang dipakai. Asumsi satuannya kW; rute dan muatan bisa berbeda, jadi ini bukan urutan kapal boros.</p>
                <div class="relative mt-2 h-48 w-full">
                    <canvas id="chartPowerBands"></canvas>
                </div>
            </div>
            <div>
                <p class="text-sm font-semibold">BBM tercatat saat berlayar, manuver, atau di pelabuhan?</p>
                <p class="text-xs text-gray-600">Tiga batang “Perjalanan” membagi total BBM perjalanan. Batang “Harian” menunjukkan laporan pelabuhan dari sumber lain. Bandingkan kegiatannya, tetapi jangan jumlahkan kedua sumber: pemakaian yang sama bisa tercatat lagi.</p>
                <div class="relative mt-2 h-64 w-full">
                    <canvas id="chartFuelPurpose"></canvas>
                </div>
            </div>
        </div>
    </section>

    @if($scope === 'vessel' && ($analysis['latest'] ?? null))
        <details id="vessel-status" class="rounded border border-gray-200 bg-white p-5">
            <summary class="cursor-pointer text-lg font-bold">Status terbaru kapal, stok BBM, dan riwayat</summary>
            <div class="mt-4 space-y-4">
        @if(in_array($analysis['vessel_id'], array_column($analysis['hsd_only'], 'id')))
            <p class="rounded border border-gray-300 bg-gray-50 p-4 text-sm text-gray-700"><strong>MFO jarang tercatat pada riwayat kapal ini.</strong> Sebagian besar laporan yang diperiksa mencatat MFO nol atau kecil. Itu sendiri bukan tanda masalah, tetapi juga belum memastikan mesin kapal hanya memakai HSD. Baca MFO bersama HSD dan kegiatan kapal.</p>
        @endif
        <section class="grid gap-5 lg:grid-cols-2">
            <div class="rounded border border-gray-200 bg-white p-5">
                <h2 class="text-lg font-bold">Status terbaru kapal</h2>
                @foreach($analysis['latest']['reports'] as $report)
                    <p class="mt-2 text-sm">Laporan {{ $report->session_type === 'sea' ? 'At Sea' : 'In Port' }} pada <strong>{{ \Carbon\Carbon::parse($report->report_date)->format('d/m/Y') }}</strong>:
                        MFO {{ number_format($report->me_mfo + $report->ae_mfo + $report->boiler_mfo, 0, ',', '.') }} L,
                        HSD {{ number_format($report->me_hsd + $report->ae_hsd + $report->boiler_hsd + $report->genset_consum_hsd, 0, ',', '.') }} L.
                    </p>
                    @if($report->position)<p class="mt-1 text-sm">Posisi tercatat: {{ $report->position }}</p>@endif
                    @if($report->remarks && $report->remarks !== '-')<p class="mt-1 text-sm">Catatan kondisi: {{ $report->remarks }}</p>@endif
                @endforeach
                @if($analysis['latest']['sea_speed'])
                    @php $sea = $analysis['latest']['sea_speed']; @endphp
                    <p class="mt-1 text-sm">Speed At Sea terakhir pada {{ \Carbon\Carbon::parse($sea->report_date)->format('d/m/Y') }}: ship_speed tersimpan <strong>{{ $sea->ship_speed === null ? 'tidak ada' : number_format($sea->ship_speed, 1, ',', '.') . ' knot' }}</strong>;
                        hasil jarak/waktu <strong>{{ $sea->steam_time > 0 ? number_format($sea->steam_dist / $sea->steam_time, 1, ',', '.') . ' knot' : 'tidak dapat dihitung' }}</strong>
                        ({{ number_format($sea->steam_dist, 1, ',', '.') }} NM ÷ {{ number_format($sea->steam_time, 1, ',', '.') }} jam).</p>
                @endif
                @if($analysis['latest']['voyage'])
                    @php $last = $analysis['latest']['voyage']; @endphp
                    <p class="mt-2 text-sm">Perjalanan terakhir yang masuk hitungan: <strong>{{ $last->departure_port }} → {{ $last->destination }}</strong>, tiba {{ \Carbon\Carbon::parse($last->arrival_at)->format('d/m/Y H:i') }}.</p>
                    <p class="mt-2 text-sm">BBM yang dipakai pada perjalanan itu: <strong>{{ number_format($last->total_mfo, 0, ',', '.') }} L MFO</strong> dan <strong>{{ number_format($last->total_hsd, 0, ',', '.') }} L HSD</strong>.</p>
                @else
                    <p class="mt-2 text-sm text-gray-600">Belum ada perjalanan lengkap pada periode ini.</p>
                @endif
                <p class="mt-3 border-t pt-3 text-sm">Sisa stok (ROB) pada laporan tiba terakhir, {{ $analysis['latest']['rob_date'] ? \Carbon\Carbon::parse($analysis['latest']['rob_date'])->format('d/m/Y H:i') : '—' }}:
                    <strong>MFO {{ $analysis['latest']['rob_mfo'] === null ? '—' : number_format($analysis['latest']['rob_mfo'], 0, ',', '.') . ' L' }}</strong>,
                    <strong>HSD {{ $analysis['latest']['rob_hsd'] === null ? '—' : number_format($analysis['latest']['rob_hsd'], 0, ',', '.') . ' L' }}</strong>.
                </p>
                <p class="mt-1 text-xs text-gray-600">ROB berasal dari Arrival terakhir; bisa lebih lama daripada laporan harian terbaru.</p>
                @if($analysis['latest']['rob_history'])
                    <h3 class="mt-4 font-bold">Sisa stok pada 10 laporan tiba terakhir sampai akhir tanggal pilihan</h3>
                    <table class="mt-2 w-full text-left text-sm">
                        <thead class="border-b bg-gray-50"><tr><th class="p-2">Tiba</th><th class="p-2">Tujuan</th><th class="p-2 text-right">MFO (L)</th><th class="p-2 text-right">HSD (L)</th></tr></thead>
                        <tbody>@foreach($analysis['latest']['rob_history'] as $robRow)
                            <tr class="border-b"><td class="p-2">{{ \Carbon\Carbon::parse($robRow->arrival_at)->format('d/m/Y') }}</td><td class="p-2">{{ $robRow->destination }}</td><td class="p-2 text-right">{{ $robRow->rob_mfo === null ? '—' : number_format($robRow->rob_mfo, 0, ',', '.') }}</td><td class="p-2 text-right">{{ $robRow->rob_hsd === null ? '—' : number_format($robRow->rob_hsd, 0, ',', '.') }}</td></tr>
                        @endforeach</tbody>
                    </table>
                    <p class="mt-1 text-xs text-gray-600">ROB = sisa stok saat tiba. Perubahan stok bisa berasal dari pemakaian, pengisian, atau koreksi. Tanpa catatan pengisian, kenaikan belum membuktikan pembelian BBM.</p>
                @endif
            </div>
            <div class="rounded border border-gray-200 bg-white p-5">
                <h2 class="text-lg font-bold">Kapal yang dipilih</h2>
                @if($analysis['ship_spec'])
                    <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-gray-600">Nama</dt><dd class="font-semibold">{{ $analysis['ship_spec']['name'] }}</dd></div>
                        <div><dt class="text-gray-600">Kode jenis kapal</dt><dd class="font-semibold">{{ $analysis['ship_spec']['type'] }}</dd></div>
                        <div><dt class="text-gray-600">Ukuran ruang kapal (GT, bukan ton muatan)</dt><dd class="font-semibold">{{ number_format($analysis['ship_spec']['gt'], 0, ',', '.') }} GT</dd></div>
                        <div><dt class="text-gray-600">Daya mesin utama</dt><dd class="font-semibold">{{ number_format($analysis['ship_spec']['power_kw'], 0, ',', '.') }} kW</dd></div>
                    </dl>
                @else
                    <p class="mt-2 text-sm text-gray-600">Spesifikasi kapal belum tersedia pada ship-particular.csv.</p>
                @endif
            </div>
        </section>
    @if($analysis['timeline'])
        @php $t = $analysis['timeline']; @endphp
        <section class="rounded border border-gray-200 bg-white p-5">
            <h2 class="text-lg font-bold">Alur perjalanan</h2>
            <p class="mt-1 text-sm text-gray-600">Total waktu berangkat–tiba <strong>{{ number_format($t['at_sea_hours'], 0, ',', '.') }} jam</strong> · ada laporan di pelabuhan pada <strong>{{ $t['at_port_days'] }} tanggal</strong>. Jam perjalanan bisa termasuk menunggu; jumlah tanggal laporan bukan durasi tinggal yang diukur. Keduanya tidak dijumlahkan. Saat laporan belum ada, kegiatan kapal belum bisa disimpulkan.</p>
            @isset($t['current'])
                <p class="mt-2 rounded border border-gray-200 bg-gray-50 p-3 text-sm"><strong>Lokasi terakhir yang dilaporkan</strong> (per {{ $t['current']['date'] }}): {{ $t['current']['label'] }}{{ $t['current']['ship_speed'] === null ? '' : ' · speed tersimpan '.number_format($t['current']['ship_speed'], 1, ',', '.').' knot' }}.</p>
            @endisset
            <ol class="mt-3 max-h-96 space-y-2 overflow-y-auto" tabindex="0" aria-label="Riwayat perjalanan kapal">
                @forelse($t['segments'] as $seg)
                    <li class="flex gap-3 text-sm">
                        <span class="mt-1 inline-block h-3 w-3 shrink-0 rounded-full {{ $seg['kind'] === 'sail' ? 'bg-red-700' : ($seg['kind'] === 'port' ? 'bg-gray-400' : 'bg-amber-400') }}"></span>
                        <div>
                            <p class="font-semibold">{{ $seg['kind'] === 'sail' ? 'Berlayar' : ($seg['kind'] === 'port' ? 'Di pelabuhan' : 'Tidak ada laporan') }}: {{ $seg['label'] }}</p>
                            <p class="text-gray-600">{{ $seg['detail'] }}</p>
                            <p class="text-xs text-gray-500">{{ $seg['from'] }} → {{ $seg['to'] }}
                                @if($seg['voyage_id']) · <a href="{{ route('report.analysis.voyage', $seg['voyage_id']) }}" class="font-semibold text-red-700 hover:underline">Buka detail perjalanan</a>@endif
                            </p>
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-gray-600">Belum ada perjalanan atau laporan harian kapal pada periode ini.</li>
                @endforelse
            </ol>
            @if($t['truncated'])<p class="mt-2 text-xs text-gray-600">Menampilkan 60 bagian riwayat terbaru.</p>@endif
        </section>
    @endif
            </div>
        </details>
    @endif

    <details id="data-checks" class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Pemeriksaan data · laporan yang dipakai dan yang perlu dilihat lagi</summary>
        <p class="mt-2 text-sm text-gray-600">Lihat apakah laporan berangkat dan tiba sudah tersambung, serta alasan sebagian laporan belum masuk hitungan. Penanda bukan bukti kapal bermasalah.</p>
        <div class="mt-4 space-y-4">
    @if (($management['quality']['total'] ?? 0) > 0)
        <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="data-confidence-title">
            <h2 id="data-confidence-title" class="text-lg font-bold">Berapa laporan yang masuk hitungan?</h2>
            <p class="mt-1 text-sm text-gray-700">
                Dari <strong>{{ number_format($management['quality']['total'], 0, ',', '.') }}</strong> laporan kedatangan pada periode ini,
                <strong>{{ number_format($management['quality']['used'], 0, ',', '.') }}</strong>
                ({{ $management['quality']['used_pct'] }}%) dipakai untuk hitungan. Sisanya belum memenuhi aturan ringkasan sementara dan perlu ditinjau; bukan berarti laporannya salah.
            </p>
            <ul class="mt-3 space-y-1 text-sm text-gray-700">
                @foreach ($management['quality']['reasons'] as $reason)
                    <li>• {{ $reason['label'] }}: <strong>{{ number_format($reason['count'], 0, ',', '.') }}</strong> laporan</li>
                @endforeach
            </ul>            <p class="mt-3 text-xs text-gray-600">
                Sumber data: @foreach ($management['quality']['sources'] as $source => $count) {{ $source }} ({{ $count }})@if (!$loop->last), @endif @endforeach
            </p>
        </section>
    @endif

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="pairing-title">
        <h2 id="pairing-title" class="text-lg font-bold">Apakah laporan berangkat dan tiba sudah tersambung?</h2>
        <p class="mt-1 text-sm text-gray-600">
            Untuk setiap laporan tiba, sistem mencari laporan berangkat kapal yang sama berdasarkan waktu dan rute.
            “Cocok” berarti memenuhi aturan pencarian, belum berarti perjalanan sudah dikonfirmasi mentor.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($management['pairing']['groups'] as $group)
                <div class="rounded border border-gray-200 p-3">
                    <p class="text-sm text-gray-600">{{ $group['label'] }}</p>
                    <p class="mt-1 text-2xl font-bold">{{ number_format($group['count'], 0, ',', '.') }}</p>
                    @if ($group['note'] && $group['status'] !== 'terverifikasi')
                        <details class="mt-1 text-xs text-gray-600"><summary class="cursor-pointer">Contoh catatan pencarian pasangan</summary><p class="mt-1">{{ $group['note'] }}</p></details>
                    @endif
                </div>
            @endforeach
        </div>

        <p class="mt-3 text-sm text-gray-700">
            <strong>{{ $management['pairing']['verified'] }}</strong> dari
            {{ number_format($management['pairing']['total'], 0, ',', '.') }} perjalanan antarpelabuhan memiliki kandidat cocok menurut aturan; bukan verifikasi mentor.
        </p>

        @if ($management['pairing']['voyage_numbers'] !== [])
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-semibold text-gray-700">
                    Nomor voyage yang terbaca ({{ count($management['pairing']['voyage_numbers']) }})
                </summary>
                <table class="mt-2 min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-2 pr-3">Nomor yang ditulis pada laporan</th>
                            <th class="py-2 pr-3">Urutan</th>
                            <th class="py-2">Tahun</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($management['pairing']['voyage_numbers'] as $vn)
                            <tr class="border-b">
                                <td class="py-2 pr-3 font-mono">{{ $vn['raw'] }}</td>
                                <td class="py-2 pr-3">{{ $vn['seq'] ?? '—' }}</td>
                                <td class="py-2">{{ $vn['year'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="mt-2 text-xs text-gray-600">{{ $management['pairing']['voyage_number_note'] }}</p>
            </details>
        @endif
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="daily-anomaly-title">
        <h2 id="daily-anomaly-title" class="text-lg font-bold">Isian harian yang perlu diperiksa</h2>
        <p class="mt-1 text-sm text-gray-600">
            Bagian ini memeriksa laporan di laut dan di pelabuhan, bukan total perjalanan. Misalnya, jam layar lebih dari 24 jam perlu dicek apakah meliputi satu hari atau beberapa hari. Ini belum berarti isian salah.
        </p>

        <div class="mt-3 flex flex-wrap gap-4 text-sm">
            <span><strong>{{ number_format($dailyAnomalies['rows_scanned'], 0, ',', '.') }}</strong> laporan diperiksa</span>
            <span><strong>{{ number_format($dailyAnomalies['rows_with_finding'], 0, ',', '.') }}</strong> laporan perlu dilihat lagi</span>
            <span><strong>{{ number_format($dailyAnomalies['total_findings'], 0, ',', '.') }}</strong> temuan</span>
        </div>

        <p class="mt-3 text-xs text-gray-600">
            Catatan biasa, tidak ditandai sebagai masalah: {{ $dailyAnomalies['observations']['stationary_reports'] }} laporan At Sea dengan speed dan jarak nol;
            {{ $dailyAnomalies['observations']['zero_fuel_reports'] }} total konsumsi nol/tidak tersedia;
            {{ $dailyAnomalies['observations']['missing_port_position'] }} In Port tanpa posisi.
            Slip dan catatan kru tidak otomatis ditandai.
        </p>

        @if ($dailyAnomalies['counts'] !== [])
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($dailyAnomalies['counts'] as $code => $n)
                    <span class="rounded border border-gray-300 bg-gray-50 px-2 py-1 text-xs">
                        {{ ['steam_time' => 'Jam layar perlu dicek', 'kecepatan_tidak_konsisten' => 'Kecepatan dan jarak ÷ waktu berbeda', 'nilai_negatif' => 'Isian bertanda minus'][$code] ?? $code }}: <strong>{{ $n }}</strong>
                    </span>
                @endforeach
            </div>
        @endif

        <p class="mt-3 rounded border border-gray-200 bg-gray-50 p-3 text-xs text-gray-700">
            <strong>Sisa stok:</strong> perbandingan stok tersedia di bagian <a data-analysis-jump href="#inventory-title" class="font-semibold underline">Aktivitas &amp; stok BBM</a>.
            Stok perlu sedikitnya dua waktu pengukuran untuk dibandingkan.
            Tanpa catatan pengisian, selisih stok belum bisa dipastikan sebagai BBM yang hilang.
        </p>

        @if ($dailyAnomalies['findings'] !== [])
            <details class="mt-3">
                <summary class="cursor-pointer font-semibold text-gray-700">
                    Cuplikan {{ min(30, count($dailyAnomalies['findings'])) }} dari {{ number_format($dailyAnomalies['total_findings'], 0, ',', '.') }} catatan harian
                </summary>
                <div class="mt-3 max-h-96 overflow-y-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left">
                                <th class="py-2 pr-3">Tanggal</th>
                                <th class="py-2 pr-3">Kapal</th>
                                <th class="py-2 pr-3">Sesi</th>
                                <th class="py-2 pr-3">Jenis</th>
                                <th class="py-2">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_slice($dailyAnomalies['findings'], 0, 30) as $finding)
                                <tr class="border-b align-top">
                                    <td class="py-2 pr-3 whitespace-nowrap">{{ $finding['date'] }}</td>
                                    <td class="py-2 pr-3 font-medium">{{ $finding['vessel_id'] }}</td>
                                    <td class="py-2 pr-3">{{ $finding['session'] === 'sea' ? 'Di laut' : 'Di pelabuhan' }}</td>
                                    <td class="py-2 pr-3">{{ ['steam_time' => 'Jam layar', 'kecepatan_tidak_konsisten' => 'Kecepatan', 'nilai_negatif' => 'Isian bertanda minus'][$finding['code']] ?? $finding['code'] }}</td>
                                    <td class="py-2">{{ $finding['message'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
        <p class="mt-3 text-sm text-gray-600">Seluruh penanda tersedia di <a href="{{ route('report.analysis.data', ['type' => 'sea', 'flagged_only' => 1]) }}" class="font-semibold text-red-700 underline">tabel At Sea</a> dan <a href="{{ route('report.analysis.data', ['type' => 'port', 'flagged_only' => 1]) }}" class="font-semibold text-red-700 underline">tabel In Port</a>. Atur filter kapal/tanggal di tabel tersebut.</p>
    </section>

        </div>
    </details>

    <details id="daily-activity" class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Aktivitas harian & stok BBM</summary>
        <p class="mt-2 text-sm text-gray-600">Untuk mengetahui BBM dipakai saat kegiatan apa, sisa stoknya, dan catatan kru. Ini bukan daftar pemborosan.</p>
        <div class="mt-4 space-y-4">
    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="wastage-title">
        <h2 id="wastage-title" class="text-lg font-bold">BBM dipakai untuk kegiatan apa?</h2>
        <p class="mt-1 text-sm text-gray-600">Pemakaian di pelabuhan dan manuver dapat diperlukan untuk operasi. Tidak otomatis berarti pemborosan atau volume yang bisa dihemat.</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Bagian BBM mesin utama saat di pelabuhan</p>
                <p class="mt-1 text-2xl font-bold">{{ $fmt($management['wastage']['me_in_port_pct'], 1) }}%</p>
                <p class="text-xs text-gray-600">
                    {{ number_format($management['wastage']['me_in_port_l'], 0, ',', '.') }} L dari total
                    {{ number_format($management['wastage']['port_fuel_l'], 0, ',', '.') }} L konsumsi pelabuhan.
                    Angka ini tidak memberi tahu apakah mesin diam atau dipakai untuk manuver; perlu melihat kegiatan kapal.
                </p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Kolom excess dari sumber</p>
                <p class="mt-1 text-lg font-bold">Belum bisa diartikan</p><details class="mt-2 text-xs"><summary class="cursor-pointer text-red-700">Lihat angka sumber</summary><p class="mt-1">Jumlah isian excess: {{ number_format($management['wastage']['excess_l'], 0, ',', '.') }}. Satuan dan arti tanda plus/minus perlu dikonfirmasi; bukan penghematan yang sudah terbukti.</p></details>
                <p class="text-xs text-gray-600">
                    Nama kolomnya belum cukup untuk memastikan ini BBM yang berlebih.
                    Perlu penjelasan pemilik data sebelum angka ini dipakai untuk keputusan.
                </p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">BBM pembangkit listrik saat di pelabuhan</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['wastage']['genset_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">liter HSD pada {{ number_format($management['wastage']['genset_days'], 0, ',', '.') }} laporan In Port. Ketersediaan listrik darat belum diketahui.</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Konsumsi saat manuver</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['wastage']['manoeuvre_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">liter pada {{ number_format($management['wastage']['manoeuvre_days'], 0, ',', '.') }} laporan. Belum ada bukti volume ini dapat dikurangi.</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Kolom selisih dari sumber</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['wastage']['selisih_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">
                    Arti kolom ini belum dikonfirmasi. Pada sampel sebelumnya, nilainya mengikuti
                    <em>bl_me_hsd − me_manuev_consum</em>. Jangan anggap sebagai selisih antara hasil ukur tangki dan
                    catatan pemakaian. Untuk membandingkan sisa stok, lihat bagian stok BBM di bawah.
                </p>
            </div>
        </div>
        @if (($management['pareto']['top10_pct'] ?? null) !== null)
            <p class="mt-4 rounded border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">
                <strong>{{ $management['pareto']['top10_pct'] }}%</strong> dari seluruh bahan bakar
                ({{ number_format($management['pareto']['top10_l'], 0, ',', '.') }} L) diserap oleh
                <strong>{{ number_format($management['pareto']['top10_days'], 0, ',', '.') }} laporan ber-volume tertinggi</strong>
                dari {{ number_format($management['pareto']['days'], 0, ',', '.') }} laporan harian
                (satu laporan per kapal, tanggal, dan kondisi; satu tanggal bisa punya laporan di laut dan di pelabuhan).
                Ini membantu memilih laporan yang paling berpengaruh untuk diperiksa dulu. Volume tinggi bisa sesuai kebutuhan operasi; seluruh volume itu belum tentu bisa dihemat.
            </p>
        @endif
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="spine-title">
        <h2 id="spine-title" class="text-lg font-bold">Ringkasan kegiatan per hari</h2>
        <p class="mt-1 text-sm text-gray-600">
            Satu baris merangkum satu kapal pada satu hari. Laporan di laut dan di pelabuhan digabung, lalu dicari perjalanan yang mungkin sesuai
            dari tanggalnya. Saat kapal tiba lalu berangkat lagi pada hari yang sama, BBM harian belum bisa dibagi ke salah satu perjalanan.
            Laporan total perjalanan dan laporan harian bisa mencatat pemakaian yang sama, jadi keduanya
            tidak dijumlahkan.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Hari laporan yang tercatat</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($spine['days_total'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">dari {{ number_format($spine['vessels'], 0, ',', '.') }} kapal. Satu kapal yang melapor selama 3 hari dihitung 3.</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Hari dengan satu kandidat perjalanan</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($spine['days_in_leg'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">
                    {{ number_format($spine['days_without_leg'], 0, ',', '.') }} hari tanpa kandidat ·
                    {{ number_format($spine['days_ambiguous'], 0, ',', '.') }} hari mencakup beberapa perjalanan (belum dialokasikan)
                </p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Perjalanan tanpa laporan harian</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($spine['legs_with_no_days'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">dari {{ number_format($spine['legs_total'], 0, ',', '.') }} perjalanan</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Konsumsi harian terukur</p>
                <p class="mt-1 text-2xl font-bold">
                    {{ number_format($spine['fuel']['at_sea_l'] + $spine['fuel']['in_port_l'], 0, ',', '.') }}
                </p>
                <p class="text-xs text-gray-600">
                    laut {{ number_format($spine['fuel']['at_sea_l'], 0, ',', '.') }} L ·
                    pelabuhan {{ number_format($spine['fuel']['in_port_l'], 0, ',', '.') }} L
                </p>
            </div>
        </div>

        @if ($spine['recent'] !== [])
            <details class="mt-4">
                <summary class="cursor-pointer text-sm font-semibold text-gray-700">
                    Lihat 30 hari operasional terakhir
                </summary>
                <div class="mt-2 max-h-96 overflow-y-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left">
                                <th class="py-2 pr-3">Tanggal</th>
                                <th class="py-2 pr-3">Kapal</th>
                                <th class="py-2 pr-3">Keadaan</th>
                                <th class="py-2 pr-3">L/NM</th>
                                <th class="py-2 pr-3">Kecepatan</th>
                                <th class="py-2 pr-3">Jarak</th>
                                <th class="py-2 pr-3">Bahan bakar</th>
                                <th class="py-2">Perjalanan yang mungkin terkait</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($spine['recent'] as $day)
                                <tr class="border-b">
                                    <td class="py-2 pr-3 whitespace-nowrap">{{ $day['date'] }}</td>
                                    <td class="py-2 pr-3 font-medium">{{ $day['vessel_id'] }}</td>
                                    <td class="py-2 pr-3">{{ ['di_laut' => 'Di laut', 'di_pelabuhan' => 'Di pelabuhan', 'campuran' => 'Campuran'][ $day['state'] ] ?? $day['state'] }}</td>
                                    <td class="py-2 pr-3">{{ $fmt($day['l_per_nm'], 1) }}</td>
                                    <td class="py-2 pr-3">{{ $day['speed'] !== null ? $fmt($day['speed'], 1).' kn' : '—' }}</td>
                                    <td class="py-2 pr-3">{{ $fmt($day['steam_dist'], 1).' NM' }}</td>
                                    <td class="py-2 pr-3">{{ number_format($day['total'], 0, ',', '.').' L' }}</td>
                                    <td class="py-2">{{ $day['leg_assignment'] === 'ambiguous_day_boundary' ? count($day['leg_candidates']).' perjalanan mungkin terkait; BBM belum bisa dibagi' : ($day['leg_route'] ?? 'belum ditemukan perjalanan yang sesuai tanggalnya') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif

        <p class="mt-3 text-xs text-gray-600">{{ $spine['fuel']['note'] }}</p>
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="inventory-title">
        <h2 id="inventory-title" class="text-lg font-bold">Apakah sisa stok BBM sesuai pemakaian?</h2>
        <p class="mt-1 text-sm text-gray-600">Sisa yang diharapkan = stok sebelumnya − BBM yang dipakai. Lalu dibandingkan dengan stok yang dilaporkan (ROB). Selisih bisa disebabkan pengisian, koreksi, atau waktu ukur yang berbeda; bukan bukti kehilangan BBM.</p>
        <details class="mt-2 text-xs text-gray-600"><summary class="cursor-pointer">Asumsi perhitungan stok</summary><p class="mt-2">{{ $spine['inventory']['note'] }}</p></details>

        @if ($spine['inventory']['vessels_with_data'] === 0)
            <p class="mt-3 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-gray-700">
                Belum bisa dihitung. Data saat ini hanya memuat
                <strong>{{ $spine['inventory']['distinct_dates'] }}</strong> tanggal laporan, sedangkan
                perbandingan butuh sedikitnya dua waktu pengukuran stok yang bisa dipakai pada kapal dan jenis BBM yang sama.
            </p>
        @else
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div class="rounded border border-gray-200 p-3">
                    <p class="text-sm font-semibold">Stok lebih besar daripada hasil hitung</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @forelse ($spine['inventory']['largest_positive'] as $row)
                            <li>{{ $row['vessel_id'] }}@if (!empty($row['fuel'])) ({{ $row['fuel'] }})@endif: {{ number_format(abs($row['unexplained_l']), 0, ',', '.') }} L
                                total selisih dari {{ $row['comparable_days'] }} hari yang bisa dibandingkan, bukan satu kejadian</li>
                        @empty
                            <li class="text-gray-600">Tidak ada total selisih yang melewati batas 50 liter.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="rounded border border-gray-200 p-3">
                    <p class="text-sm font-semibold">Stok lebih kecil daripada hasil hitung</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @forelse ($spine['inventory']['largest_negative'] as $row)
                            <li>{{ $row['vessel_id'] }}@if (!empty($row['fuel'])) ({{ $row['fuel'] }})@endif: {{ number_format(abs($row['unexplained_l']), 0, ',', '.') }} L
                                total selisih dari {{ $row['comparable_days'] }} hari yang bisa dibandingkan, bukan satu kejadian</li>
                        @empty
                            <li class="text-gray-600">Tidak ada total selisih yang melewati batas 50 liter.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        @endif
        <p class="mt-2 text-xs text-gray-600">Ambang pembulatan pengukuran: {{ $spine['inventory']['noise_threshold_l'] }} liter.</p>
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="remarks-title">
        <h2 id="remarks-title" class="text-lg font-bold">Catatan kru (REMARKS)</h2>
        <p class="mt-1 text-sm text-gray-600">
            Catatan kru membantu menjelaskan kegiatan kapal. Catatan itu sendiri bukan tanda kapal bermasalah.
            Ringkasan hanya mengambil bagian yang bisa dikenali. Catatan lengkap bisa dibaca pada laporan sumber.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Tahap labuh yang terbaca</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['remarks']['legs_with_events'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">dari {{ number_format($management['remarks']['legs_with_remarks'], 0, ',', '.') }} perjalanan yang punya catatan</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Koreksi ROB manual</p>
                <p class="mt-1 text-2xl font-bold">{{ count($management['remarks']['rob_revisions']) }}</p>
                <p class="text-xs text-gray-600">Catatan kru tentang perubahan stok; belum otomatis mengubah hitungan stok.</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Pengisian oli mesin tercatat</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['remarks']['oil_topups_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">liter oli dari catatan "tambah LO".</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Pemeriksaan suhu bantalan</p>
                <p class="mt-1 text-2xl font-bold">{{ count($management['remarks']['bearing_temperatures']) }}</p>
                <p class="text-xs text-gray-600">catatan yang memuat suhu main bearing.</p>
            </div>
        </div>

        @if ($management['remarks']['phases'] !== [])
            <div class="mt-4">
                <p class="text-sm font-semibold">Tahap labuh yang berhasil dibaca</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($management['remarks']['phases'] as $phase)
                        <span class="rounded border border-gray-300 bg-gray-50 px-3 py-1 text-xs">
                            {{ $phase['label'] }}: <strong>{{ $phase['count'] }}</strong>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($management['remarks']['rob_revisions'] !== [])
            <div class="mt-4 overflow-x-auto">
                <p class="text-sm font-semibold">Koreksi ROB yang dicatat manual</p>
                <table class="mt-2 min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-2 pr-3">Kapal</th>
                            <th class="py-2 pr-3">Rute</th>
                            <th class="py-2 pr-3">Jenis</th>
                            <th class="py-2 pr-3">Tanggal acuan</th>
                            <th class="py-2">Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($management['remarks']['rob_revisions'] as $revision)
                            <tr class="border-b">
                                <td class="py-2 pr-3 font-medium">{{ $revision['vessel_id'] }}</td>
                                <td class="py-2 pr-3">{{ $revision['route'] }}</td>
                                <td class="py-2 pr-3">{{ $revision['fuel'] }}</td>
                                <td class="py-2 pr-3">{{ $revision['date'] ?? 'tidak dicatat' }}</td>
                                <td class="py-2">{{ number_format($revision['value'], 0, ',', '.') }} L</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($management['remarks']['bearing_temperatures'] !== [])
            <div class="mt-4">
                <p class="text-sm font-semibold">Suhu bantalan mesin tercatat</p>
                <ul class="mt-2 space-y-1 text-sm text-gray-700">
                    @foreach ($management['remarks']['bearing_temperatures'] as $bearing)
                        <li>
                            {{ $bearing['vessel_id'] }} · {{ $bearing['route'] }} ·
                            {{ implode(', ', $bearing['values']) }} °C
                            (tertinggi {{ $fmt($bearing['max'], 0) }} °C)
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($management['remarks']['unknown_codes'] !== [])
            <div class="mt-4 rounded border border-gray-200 bg-gray-50 p-3" data-crew-notes="information">
                <p class="text-sm font-semibold">Singkatan kru yang belum dikenali — bukan penanda kesalahan</p>
                <p class="mt-1 text-xs text-gray-700">{{ $management['remarks']['note'] }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($management['remarks']['unknown_codes'] as $unknown)
                        <span class="rounded border border-gray-300 bg-white px-2 py-1 text-xs">
                            {{ $unknown['code'] }}: <strong>{{ $unknown['count'] }}</strong>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="operations-title">
        <h2 id="operations-title" class="text-lg font-bold">Muatan dan kegiatan mesin: apa hubungannya dengan BBM?</h2>
        <p class="mt-1 text-sm text-gray-600">Dua kapal bisa memakai BBM berbeda karena membawa muatan berbeda, menjalankan mesin, atau memberi listrik ke kontainer berpendingin. Data berikut membantu membaca konteksnya, bukan menentukan kapal boros.</p>
        <div class="mt-4 grid gap-3 lg:grid-cols-3">
            <div class="rounded border border-gray-200 p-4">
                <h3 class="text-sm font-semibold">BBM dibanding berat muatan</h3>
                <p class="mt-2 text-lg font-bold text-gray-700">Belum bisa dihitung</p>
                <p class="mt-2 text-sm text-gray-600">Kita perlu berat muatan yang jelas dalam ton. Kolom TOTAL WBT ada, tetapi belum dipastikan berarti berat muatan.</p>
                <p class="mt-2 text-xs text-gray-600">Contoh ton-mil laut: 10 ton dibawa sejauh 100 NM = 1.000 ton-mil laut. Ukuran ini membantu membandingkan BBM untuk pekerjaan angkut yang sama.</p>
                <details class="mt-3 text-xs"><summary class="cursor-pointer font-semibold text-red-700">Lihat kolom sumber dan keterbatasan</summary><p class="mt-2">{{ number_format($management['operations']['ton_mile']['reported_wbt_rows'], 0, ',', '.') }} dari {{ number_format($management['operations']['ton_mile']['voyages_total'], 0, ',', '.') }} perjalanan punya TOTAL WBT positif. {{ $management['operations']['ton_mile']['note'] }}</p></details>
            </div>
            <div class="rounded border border-gray-200 p-4">
                <h3 class="text-sm font-semibold">Pemakaian daya mesin utama</h3>
                @php $load = $management['operations']['engine_load']; @endphp
                @if($scope !== 'vessel')
                    <p class="mt-2 text-lg font-bold text-gray-700">Pilih satu kapal dulu</p>
                    <p class="mt-2 text-sm text-gray-600">Setiap kapal punya kapasitas mesin berbeda. Persentase gabungan armada tidak memakai satu kapasitas mesin yang sama.</p>
                @elseif($load['load_pct'] === null)
                    <p class="mt-2 text-lg font-bold text-gray-700">Data daya belum lengkap</p>
                    <p class="mt-2 text-sm text-gray-600">Perlu daya mesin yang dilaporkan dan kapasitas mesin kapal ini untuk membuat perbandingan.</p>
                @else
                    <p class="mt-2 text-2xl font-bold">{{ $fmt($load['load_pct'], 1) }}% <span class="text-xs font-normal">perbandingan sementara</span></p>
                    <p class="mt-2 text-sm text-gray-600">Daya yang dilaporkan {{ $fmt($load['mean_output_kw'], 0) }} dibanding kapasitas {{ $fmt($load['rated_power_kw'], 0) }} kW. Misalnya 50% berarti setengah kapasitas, jika kedua angka memang memakai satuan dan arti yang sama.</p>
                @endif
                <details class="mt-3 text-xs"><summary class="cursor-pointer font-semibold text-red-700">Lihat isian mesin dan asumsi</summary>
                    <p class="mt-2">Rata-rata isian daya_me_kw: {{ $fmt($load['mean_output_kw'], 0) }}. Rata-rata isian me_rpm: {{ $fmt($load['mean_rpm'], 0) }}. Ada {{ number_format($load['sea_days'], 0, ',', '.') }} laporan At Sea; rata-rata hanya memakai isian positif yang tersedia, bukan semua laporan.</p>
                    <p class="mt-2">RPM berarti putaran mesin per menit. Angka sumber tetap ditampilkan, tanpa menebak koreksi atau membuang nilai ekstrem. {{ $load['note'] }}</p>
                </details>
            </div>
            <div class="rounded border border-gray-200 p-4">
                <h3 class="text-sm font-semibold">Kontainer berpendingin dan bongkar muat</h3>
                <p class="mt-2 text-lg font-bold text-gray-700">BBM reefer belum bisa dihitung</p>
                <p class="mt-2 text-sm text-gray-600">Reefer adalah kontainer berpendingin yang memakai listrik. Angka bertanda minus pada kolom sumber belum dapat diartikan sebagai BBM yang dipakai atau dihemat.</p>
                <p class="mt-2 text-sm">Crane (derek bongkar muat) tercatat beroperasi {{ $fmt($management['operations']['cargo']['crane_hours'], 1) }} jam dari seluruh laporan pilihan.</p>
                <details class="mt-3 text-xs"><summary class="cursor-pointer font-semibold text-red-700">Lihat angka reefer asli</summary>
                    <p class="mt-2">Jumlah isian l_ae_rf: {{ $fmt($management['operations']['cargo']['reported_l_ae_rf'], 2) }}; l_ae_rf_h: {{ $fmt($management['operations']['cargo']['reported_l_ae_rf_h'], 2) }}. Kedua kolom tidak dijumlahkan menjadi konsumsi.</p>
                    <p class="mt-2">Akumulasi isian total_rf: {{ $fmt($management['operations']['cargo']['reefer_units'], 0) }}; bukan jumlah kontainer unik. {{ $management['operations']['cargo']['note'] }}</p>
                </details>
            </div>
        </div>
    </section>
        </div>
    </details>

    <details id="journey-history" class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Riwayat perjalanan & pembanding kapal</summary>
        <div class="mt-4 space-y-4">

    @if ($management['efficiency'] !== [])
        <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="efficiency-title">
            <h2 id="efficiency-title" class="text-lg font-bold">BBM per jarak dan ukuran mesin tiap kapal</h2>
            <p class="mt-1 text-sm text-gray-600">
                Angka lebih besar berarti lebih banyak BBM per jarak setelah dibagi ukuran mesin. Ini belum berarti kapal lebih boros: ukuran mesin saja tidak menyamakan rute, muatan, dan kegiatan.
                Rincian teknis: asumsi kapasitas mesin dalam kW; angka pembagi ukuran mesin = (L/NM) × 1.000 / kW. Nilai tengah pada
                {{ ($insights['scope']['type'] ?? 'fleet') === 'route' ? 'rute ini' : ' armada ini' }}
                {{ $fmt($management['fleet_ranking']['median_l_per_nm_per_kw'], 2) }}.
            </p>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-2 pr-3">Kapal</th>
                            <th class="py-2 pr-3">Perjalanan</th>
                            <th class="py-2 pr-3">L/NM</th>
                            <th class="py-2 pr-3">Daya (kW)</th>
                            <th class="py-2 pr-3">BBM per jarak ÷ kapasitas mesin</th>
                            <th class="py-2">Beda dari nilai tengah</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($management['efficiency'] as $row)
                            <tr class="border-b">
                                <td class="py-2 pr-3 font-medium">{{ $row['vessel_id'] }}</td>
                                <td class="py-2 pr-3">{{ number_format($row['voyages'], 0, ',', '.') }}</td>
                                <td class="py-2 pr-3">{{ $fmt($row['l_per_nm'], 2) }}</td>
                                <td class="py-2 pr-3">{{ $row['main_power_kw'] !== null ? number_format($row['main_power_kw'], 0, ',', '.') : '—' }}</td>
                                <td class="py-2 pr-3">{{ $fmt($row['l_per_nm_per_kw'], 2) }}</td>
                                <td class="py-2">
                                    @if ($row['vs_fleet_pct'] === null)
                                        <span class="text-gray-500">tidak bisa dinilai</span>
                                    @elseif ($row['vs_fleet_pct'] > 0)
                                        <span class="text-gray-700">+{{ $fmt($row['vs_fleet_pct'], 1) }}%</span>
                                    @else
                                        <span class="text-gray-700">{{ $fmt($row['vs_fleet_pct'], 1) }}%</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($management['fleet_ranking']['missing_power'] !== [])
                <p class="mt-3 text-xs text-gray-600">
                    Belum bisa dinilai: {{ implode(', ', $management['fleet_ranking']['missing_power']) }} — data daya mesin belum ada di master kapal.
                </p>
            @endif
            <p class="mt-2 text-xs text-gray-600">
                Hanya kapal dengan minimal 5 perjalanan ditampilkan. Selisih konsumsi belum tentu berarti
                boros: ukuran kapal, rute, muatan, dan cuaca ikut memengaruhi.
            </p>
        </section>
    @endif

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="recent-trips-title">
        <h2 id="recent-trips-title" class="text-lg font-bold">Rangkaian perjalanan terbaru (perkiraan)</h2>
        <p class="mt-1 text-sm text-gray-600">
            Contoh Surabaya → Makassar → Timika terdiri dari 2 perjalanan antarpelabuhan.
            Perjalanan berurutan digabung sementara bila pelabuhannya tersambung dan jedanya maksimal 72 jam.
            Ini perkiraan rangkaian rute, bukan nomor voyage resmi; diurutkan dari yang terbaru.
        </p>
        @if ($management['recent_trips'] === [])
            <p class="mt-3 text-sm text-gray-600">Belum ada rangkaian perjalanan pada periode ini.</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-2 pr-3">Mulai</th>
                            <th class="py-2 pr-3">Kapal</th>
                            <th class="py-2 pr-3">Rute</th>
                            <th class="py-2 pr-3">Jumlah perjalanan</th>
                            <th class="py-2 pr-3">Jarak</th>
                            <th class="py-2 pr-3">Bahan bakar</th>
                            <th class="py-2">L/NM</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($management['recent_trips'] as $trip)
                            <tr class="border-b">
                                <td class="py-2 pr-3">{{ \Illuminate\Support\Carbon::parse($trip['started_at'])->format('d-m-Y H:i') }}</td>
                                <td class="py-2 pr-3 font-medium">{{ $trip['vessel_id'] }}</td>
                                <td class="py-2 pr-3">{{ $trip['route_chain'] ?? '—' }}</td>
                                <td class="py-2 pr-3">{{ $trip['leg_count'] }}</td>
                                <td class="py-2 pr-3">{{ number_format($trip['total_nm'], 0, ',', '.') }} NM</td>
                                <td class="py-2 pr-3">{{ number_format($trip['total_fuel_l'], 0, ',', '.') }} L</td>
                                <td class="py-2">{{ $fmt($trip['l_per_nm'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>


        </div>
    </details>

    <details id="more-analysis" class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Tabel dan perhitungan lanjutan</summary>
        <div class="mt-4 space-y-4">
    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="detail-summary-title">
        <h2 id="detail-summary-title" class="text-lg font-bold">Rincian</h2>
        <p class="mt-1 text-sm text-gray-600">Rincian perhitungan tersedia di bawah ini.</p>
        <details class="mt-4">
            <summary class="cursor-pointer text-lg font-bold text-red-700">Buka rincian</summary>
            <div class="mt-4 space-y-5">
                <section class="rounded border border-gray-200 bg-white p-5">
                    <h3 class="text-lg font-bold">Rata-rata Durasi Per Rute</h3>
                    <p class="mt-1 text-sm text-gray-600">Rute dengan perjalanan terbanyak, hingga 20 rute. Jam menunjukkan lama berangkat–tiba; rentang terkecil–terbesar membantu melihat apakah tiap perjalanan mirip. Kecepatan adalah hasil hitung, bukan angka asli kru.</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[760px] text-left text-sm">
                            <thead class="border-b bg-gray-50">
                                <tr>
                                    <th class="p-3">Rute</th>
                                    <th class="p-3 text-right">Perjalanan</th>
                                    <th class="p-3 text-right">Rata-rata jam</th>
                                    <th class="p-3 text-right">Min–Max jam</th>
                                    <th class="p-3 text-right">Rata-rata knot</th>
                                    <th class="p-3 text-right">Rata-rata liter per mil laut</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($detailRoutes as $route)
                                    <tr class="border-b">
                                        <td class="p-3">{{ $route['origin'] ?? '—' }} → {{ $route['destination'] ?? '—' }}</td>
                                        <td class="p-3 text-right">{{ $fmt($route['voyages'] ?? null, 0) }}</td>
                                        <td class="p-3 text-right">{{ $fmt($route['avg_hours'] ?? null, 1) }}</td>
                                        <td class="p-3 text-right">{{ $range($route['min_hours'] ?? null, $route['max_hours'] ?? null) }}</td>
                                        <td class="p-3 text-right">{{ $fmt($route['avg_speed_knots'] ?? null, 1) }}</td>
                                        <td class="p-3 text-right">{{ $fmt($route['avg_l_per_nm'] ?? null, 1) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="p-4 text-center text-gray-600">Belum ada data rute.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded border border-gray-200 bg-white p-5">
                    <h3 class="text-lg font-bold">Lama Berlabuh per Pelabuhan</h3>
                    <p class="mt-1 text-sm text-gray-600">Waktu dari tiba sampai keberangkatan berikutnya yang bisa disambungkan. Tidak membedakan bongkar muat, antrean, atau berlabuh; kunjungan yang belum punya keberangkatan berikutnya belum bisa dihitung.</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[620px] text-left text-sm">
                            <thead class="border-b bg-gray-50">
                                <tr>
                                    <th class="p-3">Pelabuhan</th>
                                    <th class="p-3 text-right">Kunjungan</th>
                                    <th class="p-3 text-right">Rata-rata hari</th>
                                    <th class="p-3 text-right">Rata-rata jam</th>
                                    <th class="p-3 text-right">Terlama</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($portRows as $port)
                                    <tr class="border-b">
                                        <td class="p-3">{{ $port['port'] ?? '—' }}</td>
                                        <td class="p-3 text-right">{{ $fmt($port['calls'] ?? null, 0) }}</td>
                                        <td class="p-3 text-right">{{ $fmt($port['avg_days'] ?? null, 1) }}</td>
                                        <td class="p-3 text-right">{{ $fmt($port['avg_hours'] ?? null, 1) }}</td>
                                        <td class="p-3 text-right">{{ $unit($port['max_hours'] ?? null, 'jam', 1) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="p-4 text-center text-gray-600">Belum ada data pelabuhan.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded border border-gray-200 bg-white p-5">
                    <h3 class="text-lg font-bold">Konsumsi: di Laut vs di Pelabuhan</h3>
                    <p class="mt-1 text-sm text-gray-600">Contoh 70% di laut berarti 70 dari setiap 100 liter pada laporan harian tercatat saat di laut. Ini bukan 70% waktu kapal berlayar. Semua angka BBM di tabel ini dalam liter.</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead class="border-b bg-gray-50">
                                <tr>
                                    <th class="p-3">Kegiatan</th>
                                    <th class="p-3 text-right">MFO</th>
                                    <th class="p-3 text-right">HSD</th>
                                    <th class="p-3 text-right">Total</th>
                                    <th class="p-3 text-right">%</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($fuelRows as $fuelRow)
                                    @php $fuelData = (array) $fuelRow['data']; @endphp
                                    <tr class="border-b">
                                        <td class="p-3">{{ $fuelRow['label'] }}</td>
                                        <td class="p-3 text-right">{{ $fmt($fuelData['mfo'] ?? null, 0) }}</td>
                                        <td class="p-3 text-right">{{ $fmt($fuelData['hsd'] ?? null, 0) }}</td>
                                        <td class="p-3 text-right">{{ $fmt($fuelData['total'] ?? null, 0) }}</td>
                                        <td class="p-3 text-right">{{ $fuelGrandTotal > 0 && ($fuelData['total'] ?? null) !== null ? $fmt((float) $fuelData['total'] / $fuelGrandTotal * 100, 1).'%' : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded border border-gray-200 bg-white p-5">
                    <h3 class="text-lg font-bold">BBM per jarak tiap kapal dibanding pilihan ini</h3>
                    <p class="mt-1 text-sm text-gray-600">Selisih +20% berarti BBM per mil laut 20% lebih besar daripada rata-rata pilihan ini, bukan 20% BBM terbuang. Rute, ukuran kapal, muatan, dan cuaca bisa berbeda.</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead class="border-b bg-gray-50">
                                <tr>
                                    <th class="p-3">Kapal</th>
                                    <th class="p-3 text-right">Perjalanan</th>
                                    <th class="p-3 text-right">Liter per mil laut</th>
                                    <th class="p-3 text-right">Selisih terhadap Armada</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($efficiencyRows as $vessel)
                                    <tr class="border-b">
                                        <td class="p-3">{{ $vessel['vessel_id'] ?? '—' }}</td>
                                        <td class="p-3 text-right">{{ $fmt($vessel['voyages'] ?? null, 0) }}</td>
                                        <td class="p-3 text-right">{{ $fmt($vessel['l_per_nm'] ?? null, 1) }}</td>
                                        <td class="p-3 text-right">{{ $signedPct($vessel['vs_fleet_pct'] ?? null) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="p-4 text-center text-gray-600">Belum ada data perkapal.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </details>
    </section>

    <section class="rounded border-l-4 border-red-700 bg-white p-5" aria-labelledby="executive-title">
        <h2 id="executive-title" class="text-xl font-bold">Ringkasan untuk keputusan</h2>
        <ul class="mt-3 space-y-2 text-base leading-relaxed">
            @foreach($analysis['executive'] as $point)<li>{{ $point }}</li>@endforeach
        </ul>
        <p class="mt-3 text-sm text-gray-600">Buka rincian perjalanan atau tabel sumber untuk menelusuri catatan ini. Pola BBM belum menjelaskan penyebabnya.</p>
    </section>

    @if(!empty($reconciliation))
    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="reconciliation-title">
        <h2 id="reconciliation-title" class="text-lg font-bold">Apakah total perjalanan cocok dengan laporan harian?</h2>
        <p class="mt-2 text-sm text-gray-600">Total saat tiba dibandingkan dengan laporan harian selama perjalanan yang sama. Nilainya bisa berbeda bila jam pelaporan atau laporan yang tersedia berbeda. Keduanya tidak dijumlahkan.</p>
        <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div><p class="text-sm text-gray-600">Perjalanan yang diperiksa</p><p class="text-2xl font-bold">{{ number_format($reconciliation['compared'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Selisih dalam batas sementara</p><p class="text-2xl font-bold">{{ number_format($reconciliation['selaras'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Perlu ditinjau</p><p class="text-2xl font-bold">{{ number_format($reconciliation['ditinjau'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Tanpa data harian</p><p class="text-2xl font-bold">{{ number_format($reconciliation['tanpa_data'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Data harian tidak lengkap</p><p class="text-2xl font-bold">{{ number_format($reconciliation['data_tidak_lengkap'] ?? 0, 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Belum dinilai</p><p class="text-2xl font-bold">{{ number_format($reconciliation['tidak_dinilai'], 0, ',', '.') }}</p></div>
        </div>
        <p class="mt-3 text-sm text-gray-600">Perbandingan memakai paling banyak {{ $reconciliation['limit_applied'] }} perjalanan terbaru. “Selisih dalam batas” berarti selisih tidak melebihi 30% dari total yang lebih besar dan semua tanggal punya laporan di laut. Itu batas pemeriksaan sementara, bukan kepastian laporannya benar. Tanggal laporan dan manuver bisa menjelaskan perbedaannya.</p>
        @if(count($reconciliation['examples']))
            <ul class="mt-2 space-y-1 text-sm">
                @foreach(array_slice($reconciliation['examples'], 0, 3) as $ex)
                    <li><a href="{{ route('report.analysis.voyage', $ex['id']) }}" class="font-semibold text-red-700 hover:underline">Perjalanan #{{ $ex['id'] }}</a> · {{ $ex['vessel'] }} · {{ $ex['route'] }} · selisih {{ number_format($ex['selisih_pct'], 1, ',', '.') }}%</li>
                @endforeach
            </ul>
        @endif
    </section>
    @endif

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="summary-title">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
            <h2 id="summary-title" class="text-lg font-bold">Rincian BBM dan durasi kalender</h2>
            <span class="text-sm text-gray-600">{{ \Carbon\Carbon::parse($analysis['start_date'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($analysis['end_date'])->format('d/m/Y') }}</span>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><p class="text-sm text-gray-600">MFO saat perjalanan</p><p class="text-2xl font-bold">{{ number_format($s['mfo_l'], 0, ',', '.') }} <span class="text-base font-normal">L</span></p></div>
            <div><p class="text-sm text-gray-600">HSD saat perjalanan</p><p class="text-2xl font-bold">{{ number_format($s['hsd_l'], 0, ',', '.') }} <span class="text-base font-normal">L</span></p></div>
            <div><p class="text-sm text-gray-600">Total durasi kalender perjalanan</p><p class="text-xl font-bold">{{ number_format($s['duration_hours'] / 24, 1, ',', '.') }} hari</p></div>
            <div><p class="text-sm text-gray-600">Kapal dalam pilihan</p><p class="text-xl font-bold">{{ count($analysis['by_vessel']) }}</p></div>
        </div>
        @if($s['voyages'] === 0)
            <p class="mt-4 border-t pt-3 text-sm text-gray-600">Tidak ada perjalanan lengkap dan layak dalam filter ini. Periksa penyesuaian batas dan kualitas data di bawah.</p>
        @endif
    </section>

    @if($scope !== 'route' && $analysis['by_route'])
        @php $topRoutes = array_slice($analysis['by_route'], 0, 8); $maxRouteVoyages = max(1, $topRoutes[0]['voyages']); @endphp
        <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="route-chart-title">
            <h2 id="route-chart-title" class="text-lg font-bold">Grafik rute tersibuk</h2>
            <p class="mt-1 text-sm text-gray-600">Delapan rute dengan perjalanan lengkap terbanyak dalam periode pilihan.</p>
            <div class="mt-4 space-y-3">
                @foreach($topRoutes as $r)
                    <div class="grid gap-1 text-sm sm:grid-cols-[14rem_minmax(0,1fr)_5rem] sm:items-center sm:gap-3">
                        <span class="truncate" title="{{ $r['origin'] }} → {{ $r['destination'] }}">{{ $r['origin'] }} → {{ $r['destination'] }}</span>
                        <div class="h-6 rounded bg-gray-100"><div class="h-6 rounded bg-gray-600" style="width: {{ 100 * $r['voyages'] / $maxRouteVoyages }}%"></div></div>
                        <strong class="sm:text-right">{{ $r['voyages'] }} perjalanan</strong>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-sm">Rute tersibuk: <strong>{{ $topRoutes[0]['origin'] }} → {{ $topRoutes[0]['destination'] }}</strong> ({{ $topRoutes[0]['voyages'] }} perjalanan, {{ number_format($topRoutes[0]['liters_per_nm'], 1, ',', '.') }} L/NM). Klik nama rute pada tabel rincian untuk melihat kapal apa saja yang melewatinya.</p>
        </section>
    @endif

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="quality-title">
        <h2 id="quality-title" class="text-lg font-bold">Cakupan dan kualitas data</h2>
        <p class="mt-2 rounded bg-gray-50 p-3 text-sm">Asal data perjalanan yang masuk ringkasan:
            @forelse($analysis['source_counts'] as $source => $count)<strong>{{ $source === 'api' ? 'Ingest JSON/API (termasuk ekspor lokal)' : 'Sumber '.$source }}: {{ number_format($count, 0, ',', '.') }}</strong>{{ $loop->last ? '.' : '; ' }}
            @empty belum ada perjalanan dalam filter.
            @endforelse
        </p>
        <p class="mt-1 text-sm text-gray-600">Periode ringkasan mengikuti tanggal Arrival: seluruh perjalanan dihitung, termasuk jika keberangkatannya sebelum awal filter. Angka ini bukan konsumsi yang dialokasikan per hari kalender.</p>
        <p class="mt-1 text-sm text-gray-600">Kecepatan ringkasan = total TOTAL STEAM. DIST. dibagi total jam yang dipakai. DURATION AT SEA (HOURS) dipakai bila positif dan menghasilkan 1–25 knot menurut batas tinjauan sementara; jika tidak, digunakan durasi kalender Departure → Arrival. Durasi kalender dapat mencakup waktu tunggu. Ini bukan rata-rata sederhana kecepatan tiap perjalanan.</p>
        <p class="mt-1 text-xs text-gray-600">ship_speed adalah angka asli laporan At Sea; steam_dist ÷ steam_time adalah angka turunan. Perbedaan keduanya tidak otomatis membuktikan salah satu salah atau lebih terpercaya, karena jendela dan dasar pengukurannya perlu dikonfirmasi.</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Arrival di masa depan</span><strong class="text-xl">{{ $q['future_arrival'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Waktu tidak lengkap / tidak urut</span><strong class="text-xl">{{ $q['missing_departure'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Jam kejadian belum terukur</span><strong class="text-xl">{{ $q['unmeasured_time'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Jarak / kecepatan tidak wajar</span><strong class="text-xl">{{ $q['invalid_speed'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Konsumsi sama dengan ROB</span><strong class="text-xl">{{ $q['suspect_rob_copy'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Konsumsi positif belum tersedia (bukan bukti salah)</span><strong class="text-xl">{{ $q['zero_fuel'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">MFO hampir nol</span><strong class="text-xl">{{ $q['low_mfo'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Konsumsi perlu ditinjau</span><strong class="text-xl">{{ $q['fuel_outlier'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Speed At Sea perlu ditinjau</span><strong class="text-xl">{{ $q['daily_speed'] }}</strong></p>
        </div>
        @if(array_sum($q) > 0)
            @php
                $issueLabels = [
                    'future_arrival' => 'Arrival masa depan', 'missing_departure' => 'Waktu tidak lengkap',
                    'unmeasured_time' => 'Jam belum terukur',
                    'invalid_speed' => 'Jarak / speed voyage', 'suspect_rob_copy' => 'Konsumsi = ROB',
                    'low_mfo' => 'MFO hampir nol',
                    'zero_fuel' => 'Konsumsi belum positif',
                    'fuel_outlier' => 'Konsumsi',
                    'daily_speed' => 'Speed At Sea',
                ];
                $maxIssue = max($q);
            @endphp
            <div class="mt-5 border-t pt-4">
                <h3 class="font-bold">Grafik jenis temuan</h3>
                <p class="mt-1 text-xs text-gray-600">Jumlah catatan untuk pemeriksaan sumber, bukan jumlah kesalahan yang terbukti. Satu laporan dapat memiliki lebih dari satu catatan.</p>
                <div class="mt-3 space-y-2">
                    @foreach($issueLabels as $key => $label)
                        <div class="grid grid-cols-[9rem_minmax(0,1fr)_3rem] items-center gap-3 text-sm sm:grid-cols-[13rem_minmax(0,1fr)_3rem]">
                            <span>{{ $label }}</span>
                            <div class="h-5 rounded bg-gray-100"><div class="h-5 rounded bg-gray-500" style="width: {{ 100 * $q[$key] / $maxIssue }}%"></div></div>
                            <strong class="text-right">{{ $q[$key] }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
        <p class="mt-3 text-sm text-gray-600">Ringkasan sementara menahan laporan tanpa pasangan Departure, Arrival setelah waktu sekarang, jarak atau total konsumsi yang tidak positif, speed kalender di luar 1–25 knot, atau HSD mesin utama ≥10.000 L yang persis sama dengan ROB HSD Arrival. Ini kebijakan tinjauan, bukan vonis laporan salah. MFO ≤100 L untuk perjalanan ≥100 NM hanya dicatat bila ≥90% dari minimal 20 laporan At Sea kapal mencatat MFO >100 L; angkanya tetap dihitung. L/NM di luar 0,5×–1,75× median minimal 5 perjalanan kapal pada rute sama juga tetap dihitung. Muatan, cuaca, dan operasi dapat menjelaskan selisih. Speed At Sea positif yang berbeda >3 knot dari jarak ÷ jam layar perlu konfirmasi kesamaan jendela; speed nol tidak otomatis ditandai.</p>
        <p class="mt-2 text-sm font-semibold">Seberapa banyak perjalanan yang punya pembanding? {{ number_format($analysis['fuel_assessment']['assessed'], 0, ',', '.') }} perjalanan bisa dibandingkan; {{ number_format($analysis['fuel_assessment']['not_assessed'], 0, ',', '.') }} perjalanan belum cukup datanya. Perlu sedikitnya 5 perjalanan kapal yang sama pada rute yang sama dengan pemakaian BBM positif. “Tidak ditandai” pada kelompok ini bukan berarti normal.</p>
        <details id="anomaly-list" class="mt-4 border-t pt-3">
            <summary class="cursor-pointer text-base font-semibold text-gray-700">Cuplikan {{ min(30, count($analysis['anomalies'])) }} dari {{ count($analysis['anomalies']) }} catatan untuk verifikasi</summary>
            @if($analysis['anomalies'])
                <div class="mt-3 max-h-[36rem] overflow-auto"><table class="w-full min-w-[1250px] text-left text-sm">
                    <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-2">ID</th><th class="p-2">Jenis</th><th class="p-2">Sumber</th><th class="p-2">Kapal</th><th class="p-2">Rute / posisi</th><th class="p-2">Departure / tanggal</th><th class="p-2">Arrival</th><th class="p-2 text-right">NM</th><th class="p-2 text-right">Jam</th><th class="p-2 text-right">Knot</th><th class="p-2">Alasan / yang perlu diperiksa</th></tr></thead>
                    <tbody>@foreach(array_slice($analysis['anomalies'], 0, 30) as $a)
                        <tr class="border-b align-top"><td class="p-2">{{ $a['id'] }}</td><td class="p-2 font-semibold">{{ $a['type'] }}</td><td class="p-2">{{ $a['source'] === 'api' ? 'Server SPIL' : ($a['source'] === 'DB harian' ? 'Laporan harian' : 'Data historis') }}</td><td class="p-2">{{ $a['vessel'] }}</td><td class="p-2">{{ $a['route'] }}</td><td class="p-2">{{ $a['departure'] ?? '—' }}</td><td class="p-2">{{ $a['arrival'] ?? '—' }}</td><td class="p-2 text-right">{{ $a['distance_nm'] === null ? '—' : number_format($a['distance_nm'], 1, ',', '.') }}</td><td class="p-2 text-right">{{ $a['hours'] === null ? '—' : number_format($a['hours'], 1, ',', '.') }}</td><td class="p-2 text-right">{{ $a['speed'] === null ? '—' : number_format($a['speed'], 1, ',', '.') }}</td><td class="p-2">{{ $a['reason'] }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @else
                <p class="mt-2 text-sm text-gray-600">Tidak ada catatan dalam filter ini.</p>
            @endif
        </details>
        <p class="mt-3 text-sm text-gray-600">Untuk seluruh data dan alasan per laporan, buka <a href="{{ route('report.analysis.data') }}" class="font-semibold text-red-700 underline">tabel sumber berpaginasi</a>. Cuplikan di sini tidak membatasi perhitungan ringkasan.</p>
    </section>


    @if($analysis['daily'] !== null)
        <section class="rounded border border-gray-200 bg-white p-5">
            <h2 class="text-lg font-bold">Laporan kondisi harian</h2>
            <p class="mt-1 text-sm text-gray-600">Ringkasan At Sea dan In Port dalam periode filter. Angka ini merupakan sumber laporan harian dan tidak dijumlahkan dengan angka perjalanan di atas.</p>
            <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[480px] text-left text-sm">
                <thead class="border-b bg-gray-50"><tr><th class="p-3">Kondisi</th><th class="p-3 text-right">Laporan</th><th class="p-3 text-right">MFO (L)</th><th class="p-3 text-right">HSD (L)</th></tr></thead>
                <tbody>
                    @foreach(['sea' => 'At Sea', 'port' => 'In Port'] as $key => $label)
                        @php $d = $analysis['daily'][$key] ?? ['reports' => 0, 'mfo_l' => 0, 'hsd_l' => 0]; @endphp
                        <tr class="border-b"><td class="p-3">{{ $label }}</td><td class="p-3 text-right">{{ number_format($d['reports'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($d['mfo_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($d['hsd_l'], 0, ',', '.') }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </section>
    @endif

    @if($scope !== 'route')
        <details class="rounded border border-gray-200 bg-white p-5">
            <summary class="cursor-pointer text-lg font-bold">Buka rincian rute dalam pilihan ({{ count($analysis['by_route']) }})</summary>
            <p class="mt-1 text-sm text-gray-600">Urutan berdasarkan jumlah perjalanan lengkap. L/NM adalah total MFO dan HSD dibagi total jarak pada rute tersebut. Pilih satu rute untuk melihat rata-rata perjalanan setiap kapalnya.</p>
            <div class="mt-3 max-h-[32rem] overflow-auto"><table class="w-full min-w-[680px] text-left text-sm">
                <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-3">Rute</th><th class="p-3 text-right">Perjalanan</th><th class="p-3 text-right">Jarak (NM)</th><th class="p-3 text-right">Durasi rata-rata (jam)</th><th class="p-3 text-right">L/NM</th></tr></thead>
                <tbody>@forelse($analysis['by_route'] as $r)
                    <tr class="border-b"><td class="p-3"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis', ['scope' => 'route', 'route_key' => $r['key'], 'start_date' => $analysis['start_date'], 'end_date' => $analysis['end_date']]) }}">{{ $r['origin'] }} → {{ $r['destination'] }}</a></td><td class="p-3 text-right">{{ $r['voyages'] }}</td><td class="p-3 text-right">{{ number_format($r['distance_nm'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($r['duration_hours'] / $r['voyages'], 1, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($r['liters_per_nm'], 1, ',', '.') }}</td></tr>
                @empty<tr><td colspan="5" class="p-4 text-center text-gray-600">Belum ada rute yang memenuhi filter.</td></tr>@endforelse</tbody>
            </table></div>
        </details>
    @endif

    @if($scope !== 'vessel')
        <details class="rounded border border-gray-200 bg-white p-5">
            <summary class="cursor-pointer text-lg font-bold">Buka rincian kapal {{ $scope === 'route' ? 'pada rute ini' : 'dalam armada' }} ({{ count($analysis['by_vessel']) }})</summary>
            <p class="mt-1 text-sm text-gray-600">Rata-rata jarak tiap kapal sudah terlihat di ringkasan atas. Di sini tersedia rincian BBM; konsumsi per NM hanya dapat dibandingkan langsung bila rute, muatan, dan kondisi operasinya sebanding.</p>
            <div class="mt-3 max-h-[32rem] overflow-auto"><table class="w-full min-w-[680px] text-left text-sm">
                <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-3">Kapal</th><th class="p-3 text-right">Perjalanan</th><th class="p-3 text-right">Jarak (NM)</th><th class="p-3 text-right">MFO (L)</th><th class="p-3 text-right">HSD (L)</th><th class="p-3 text-right">ME (L)</th><th class="p-3 text-right">AE (L)</th><th class="p-3 text-right">L/NM</th>@if($scope === 'route')<th class="p-3">Pola</th>@endif</tr></thead>
                <tbody>@forelse($analysis['by_vessel'] as $v)
                    <tr class="border-b"><td class="p-3"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis', ['scope' => 'vessel', 'vessel_id' => $v['id'], 'start_date' => $analysis['start_date'], 'end_date' => $analysis['end_date']]) }}">{{ $v['name'] }} ({{ $v['id'] }})</a></td><td class="p-3 text-right">{{ $v['voyages'] }}</td><td class="p-3 text-right">{{ number_format($v['distance_nm'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['mfo_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['hsd_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['me_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['ae_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['liters_per_nm'], 1, ',', '.') }}</td>@if($scope === 'route')<td class="p-3 text-sm">{{ $v['voyages'] >= 5 ? 'Dinilai' : 'Pola belum dinilai (kurang dari 5 perjalanan)' }}</td>@endif</tr>
                @empty<tr><td colspan="{{ $scope === 'route' ? 9 : 8 }}" class="p-4 text-center text-gray-600">Belum ada kapal yang memenuhi filter.</td></tr>@endforelse</tbody>
            </table></div>
        </details>
    @endif

    @if($scope === 'vessel' && ($analysis['latest'] ?? null))
        <section class="rounded border border-gray-200 bg-white p-5">
            <h2 class="text-lg font-bold">Perbandingan kapal sebanding</h2>
            <p class="mt-1 text-sm text-gray-600">Pembanding memakai kapal sejenis dengan ukuran ruang kapal (GT, bukan berat muatan) dan kapasitas mesin yang mirip, serta sedikitnya dua perjalanan pada rute yang sama. Angka BBM dibandingkan untuk jarak yang sama pada rute bersama; rute lain tidak ikut. Selisih belum menunjukkan kerusakan atau pemborosan.</p>
            @if($analysis['similar_ships'])
                <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="border-b bg-gray-50"><tr><th class="p-3">Kapal pembanding</th><th class="p-3 text-right">GT</th><th class="p-3 text-right">kW</th><th class="p-3 text-right">Rute sama</th><th class="p-3 text-right">Perjalanan pembanding</th><th class="p-3 text-right">Kapal dipilih L/NM</th><th class="p-3 text-right">Pembanding L/NM</th></tr></thead>
                    <tbody>@foreach($analysis['similar_ships'] as $peer)
                        <tr class="border-b"><td class="p-3">{{ $peer['name'] }} ({{ $peer['id'] }})</td><td class="p-3 text-right">{{ number_format($peer['gt'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($peer['power_kw'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ $peer['shared_routes'] }}</td><td class="p-3 text-right">{{ $peer['peer_voyages'] }}</td><td class="p-3 text-right">{{ number_format($peer['selected']['liters_per_nm'], 1, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($peer['peer_liters_per_nm'], 1, ',', '.') }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @else
                <p class="mt-3 text-sm text-gray-600">Belum ada kapal dengan spesifikasi dan histori rute bersama yang cukup untuk dibandingkan.</p>
            @endif
        </section>
    @endif

    <details id="monthly-data" class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Buka tabel tren bulanan perjalanan lengkap</summary>
        <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[650px] text-left text-sm">
            <thead class="border-b bg-gray-50"><tr><th class="p-3">Bulan tiba</th><th class="p-3 text-right">Perjalanan</th><th class="p-3 text-right">Jarak (NM)</th><th class="p-3 text-right">MFO (L)</th><th class="p-3 text-right">HSD (L)</th><th class="p-3 text-right">L/NM</th></tr></thead>
            <tbody>@forelse($analysis['monthly'] as $month)
                <tr class="border-b"><td class="p-3">{{ $month['month'] }}{{ $month['partial_period'] ? ' (sebagian bulan)' : '' }}</td><td class="p-3 text-right">{{ $month['voyages'] }}</td><td class="p-3 text-right">{{ number_format($month['distance_nm'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($month['mfo_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($month['hsd_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($month['liters_per_nm'], 1, ',', '.') }}</td></tr>
            @empty<tr><td colspan="6" class="p-4 text-center text-gray-600">Belum ada data bulanan.</td></tr>@endforelse</tbody>
        </table></div>
    </details>

        </div>
    </details>

    @can('admin-access')
        <details id="sync-tools" class="rounded border border-gray-200 bg-white p-5" @if($syncRun && $syncRun->active_key) open @endif>
            <summary class="cursor-pointer text-lg font-bold">Perbarui Data Laporan</summary>
            <p class="mt-1 text-sm text-gray-600">Tarik keempat laporan sekaligus: kedatangan, keberangkatan, laporan harian di laut, dan laporan harian di pelabuhan. Butuh koneksi ke server SPIL.</p>
            <form method="POST" action="{{ route('report.analysis.sync-all') }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                <label class="block text-sm font-semibold">Periode
                    <select id="sync-period" class="mt-1 rounded border border-gray-300 px-3 py-2 text-base">
                        <option value="7">7 hari terakhir</option>
                        <option value="14">14 hari terakhir</option>
                        <option value="30">30 hari terakhir</option>
                        <option value="custom">Tanggal pilihan</option>
                    </select>
                </label>
                <label class="block text-sm font-semibold">Dari
                    <input type="date" id="sync-from" name="from" value="{{ today('Asia/Jakarta')->subDays(6)->toDateString() }}" required class="mt-1 rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">Sampai
                    <input type="date" id="sync-to" name="to" value="{{ today('Asia/Jakarta')->toDateString() }}" required class="mt-1 rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <button id="sync-submit" @disabled($syncRun && $syncRun->active_key) class="rounded bg-red-700 px-5 py-2 font-semibold text-white hover:bg-red-800 disabled:opacity-50">Perbarui Semua Data</button>
            </form>
            <p class="mt-2 text-xs text-gray-600">Maksimal 30 hari setiap kali menekan tombol. Untuk lebih panjang, tekan berulang atau hubungi administrator.</p>
            @if($syncRun)
                <div id="sync-run" data-url="{{ route('report.analysis.sync-status', $syncRun->id) }}" data-active="{{ $syncRun->active_key ? '1' : '0' }}" class="mt-3 rounded border border-gray-200 bg-gray-50 p-3 text-sm" role="status" aria-live="polite">
                    <p>Pengambilan {{ $syncRun->from_date }} s/d {{ $syncRun->to_date }} · <span id="sync-state">{{ ['queued' => 'Menunggu giliran', 'running' => 'Sedang mengambil data', 'done' => 'Selesai', 'partial' => 'Selesai, sebagian belum berhasil', 'failed' => 'Berhenti; periksa keterangan'][$syncRun->status] ?? $syncRun->status }}</span></p>
                    <p id="sync-message" class="mt-1">{{ $syncRun->message }}</p>
                    <progress id="sync-progress" class="mt-2 w-full" value="{{ $syncRun->processed_documents }}" max="{{ (\Carbon\Carbon::parse($syncRun->from_date)->diffInDays(\Carbon\Carbon::parse($syncRun->to_date)) + 1) * 4 }}"></progress>
                    <p class="mt-1 text-xs text-gray-600">Progres menghitung laporan yang diperiksa, termasuk yang gagal. Hasil di bawah membedakan berhasil/gagal. Bila masih menunggu, worker mungkin sedang tidak berjalan.</p>
                </div>
            @endif
        </details>
    @endcan

    @php $sr = $syncRun && !$syncRun->active_key ? json_decode($syncRun->result ?? 'null', true) : null; @endphp
    @if($sr)
        <details id="sync-results" class="rounded border border-green-300 bg-white p-5" @if($syncRun->status === 'failed' || $sr['total_failed'] > 0) open @endif>
            <summary id="sync-result-title" class="cursor-pointer text-lg font-bold">Hasil Pengambilan Data · {{ $sr['total_new'] }} baru · {{ $sr['total_failed'] }} gagal</summary>
            <p class="mt-1 text-sm text-gray-600">
                Periode {{ \Carbon\Carbon::parse($sr['from'])->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($sr['to'])->translatedFormat('d M Y') }} ({{ $sr['days'] }} hari).
                @if($sr['total_failed'] > 0)<span class="font-semibold text-red-700">Sebagian gagal ({{ $sr['total_failed'] }}).</span>@endif
            </p>
            @if($syncRun->status === 'failed')<p class="mt-2 text-sm text-red-700">Proses berhenti sebelum seluruh rentang selesai. Hasil ini hanya mencakup {{ $syncRun->completed_days }} hari yang selesai diperiksa; laporan yang sempat tersimpan pada hari berikutnya belum tercakup dalam penghitung ini.</p>@endif
            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="border-b bg-gray-50">
                        <tr><th class="p-2">Jenis Laporan</th><th class="p-2 text-right">Data Ditarik</th><th class="p-2 text-right">Baru</th><th class="p-2 text-right">Diperbarui</th><th class="p-2 text-right">Tetap Sama</th><th class="p-2 text-right">Dilewati</th><th class="p-2">Keterangan</th></tr>
                    </thead>
                    <tbody>
                        @foreach($sr['documents'] as $doc)
                            <tr class="border-b">
                                <td class="p-2 font-semibold">{{ $doc['label'] }}</td>
                                <td class="p-2 text-right">{{ number_format($doc['fetched'], 0, ',', '.') }}</td>
                                <td class="p-2 text-right font-semibold text-green-700">{{ number_format($doc['new'], 0, ',', '.') }}</td>
                                <td class="p-2 text-right">{{ number_format($doc['updated'], 0, ',', '.') }}</td>
                                <td class="p-2 text-right">{{ number_format($doc['unchanged'], 0, ',', '.') }}</td>
                                <td class="p-2 text-right">{{ number_format($doc['skipped'], 0, ',', '.') }}</td>
                                <td class="p-2 text-sm text-gray-600">{{ $doc['error'] ?? 'Berhasil' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 bg-gray-50 font-semibold">
                        <tr><td class="p-2">Total</td><td class="p-2 text-right">{{ number_format($sr['total_fetched'], 0, ',', '.') }}</td><td class="p-2 text-right">{{ number_format($sr['total_new'], 0, ',', '.') }}</td><td class="p-2 text-right">{{ number_format($sr['total_updated'], 0, ',', '.') }}</td><td class="p-2 text-right">{{ number_format($sr['total_unchanged'], 0, ',', '.') }}</td><td class="p-2 text-right">{{ number_format($sr['total_skipped'], 0, ',', '.') }}</td><td></td></tr>
                    </tfoot>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-600">"Baru" = data yang belum pernah tersimpan. "Diperbarui" = isi laporan direvisi. "Tetap sama" = data sudah sesuai, tidak ada perubahan. "Dilewati" = baris tidak lengkap, tidak punya kode kapal, atau versi harian tambahan yang tidak dihitung sebagai laporan harian terpisah.</p>
        </details>
    @endif

    <details id="analysis-glossary" class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Arti istilah · panduan membaca angka</summary>
        <dl class="mt-4 grid gap-4 text-sm md:grid-cols-2">
            @foreach([
                'NM / mil laut' => 'Satuan jarak pelayaran. 1 NM = 1,852 km. Steaming distance adalah jarak yang dilaporkan ditempuh kapal, bukan jarak lurus di peta.',
                'Knot' => 'Satuan kecepatan: 1 knot = 1 NM per jam. Misalnya 240 NM dalam 24 jam = 10 knot. ship_speed adalah angka dari laporan; jarak ÷ waktu adalah hasil hitung.',
                'L/NM / BBM per mil laut' => 'Liter BBM dibagi jarak dalam mil laut. Contoh 2.000 liter ÷ 100 NM = 20 L/NM. Bandingkan kapal dan rute yang serupa, bukan semua kapal sekaligus.',
                'ROB / sisa stok' => 'Bahan bakar yang masih ada di kapal saat diukur. ROB bukan BBM yang sudah dipakai dan bukan catatan pembelian.',
                'MFO dan HSD' => 'Dua jenis bahan bakar yang dicatat terpisah. MFO adalah bahan bakar minyak untuk kapal; HSD adalah solar. MFO nol bisa sesuai jenis mesin atau operasi kapal.',
                'M/E dan A/E' => 'M/E adalah mesin utama untuk penggerak kapal. A/E adalah mesin bantu, misalnya untuk menghasilkan listrik. Keduanya dapat memakai BBM saat kapal berada di pelabuhan.',
                'Arrival, Departure, At Sea, In Port' => 'Arrival mencatat saat tiba; Departure saat berangkat. At Sea adalah laporan harian di laut, In Port laporan harian di pelabuhan. Total perjalanan dan laporan harian bisa saling mencakup, jadi tidak dijumlahkan.',
                'Manuver' => 'Gerakan kapal saat berangkat, mendekat pelabuhan, atau bersandar. Pemakaian mesin saat manuver bisa diperlukan; bukan otomatis pemborosan.',
                'Jam layar dan waktu berangkat–tiba' => 'Jam layar berasal dari isian laporan. Waktu berangkat–tiba dihitung dari dua waktu kejadian dan dapat mencakup menunggu. Keduanya belum tentu sama.',
                'Versi terbaru' => 'Isian terakhir untuk kapal, tanggal, dan kondisi yang sama menggantikan versi sebelumnya. Semua versi sumber disimpan, tetapi tidak dijumlahkan. Revisi tidak otomatis diberi penanda kesalahan.',
                'Median dan rata-rata' => 'Rata-rata adalah jumlah angka dibagi banyaknya data. Median adalah nilai tengah setelah data diurutkan. Contoh 10, 11, 100: rata-rata 40,33 tetapi median 11; median tidak banyak berubah karena satu angka yang sangat besar.',
                'P10–P90 / rentang historis' => 'P10 adalah batas bawah sekitar 10% data; P90 batas sekitar 90%. Rentang keduanya mencakup sekitar 80% tengah data masa lalu, bukan jaminan perjalanan berikutnya.',
                'IQR, SD, dan CV / variasi angka' => 'IQR menunjukkan lebar separuh tengah data. SD menunjukkan seberapa jauh angka menyebar dari rata-rata; CV membandingkan SD dengan rata-rata dalam persen. Variasi tinggi belum berarti data salah.',
                'Histogram / grafik sebaran' => 'Mengelompokkan angka ke rentang, lalu menghitung berapa perjalanan ada pada tiap rentang. Batang tinggi berarti rentang itu lebih sering muncul.',
                'Reefer dan crane' => 'Reefer adalah kontainer berpendingin; crane adalah derek untuk bongkar muat. Kegiatan keduanya bisa memakai energi, tetapi kolom yang artinya belum jelas tidak dianggap sebagai liter BBM.',
            ] as $term => $meaning)
                <div class="rounded border border-gray-200 p-3"><dt class="font-semibold">{{ $term }}</dt><dd class="mt-1 leading-relaxed text-gray-600">{{ $meaning }}</dd></div>
            @endforeach
        </dl>
    </details>
</div>
@include('pages.partials.maritime_page_styles')
<script>
(function () {
    document.querySelectorAll('[data-analysis-jump]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            var target = document.getElementById(link.hash.slice(1));
            if (!target) return;
            event.preventDefault();
            for (var el = target; el; el = el.parentElement) {
                if (el.tagName === 'DETAILS') el.open = true;
            }
            target.scrollIntoView({block: 'start'});
            var focusTarget = target.tagName === 'DETAILS' ? target.querySelector('summary') : target;
            focusTarget.setAttribute('tabindex', '-1');
            focusTarget.focus({preventScroll: true});
            history.replaceState(null, '', link.hash);
        });
    });
    var dialog = document.getElementById('metric-dialog');
    var metricContent = document.getElementById('metric-content');
    var detailRequest = 0;
    var detailCharts = [];
    function loadMetric(url) {
        var requestNumber = ++detailRequest;
        detailCharts.forEach(function (chart) { chart.destroy(); });
        detailCharts = [];
        metricContent.innerHTML = '<h2 id="metric-detail-title" class="font-bold">Memuat rincian…</h2>';
        axios.get(url, {timeout: 30000, headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (response) {
            if (requestNumber !== detailRequest || !dialog.open) return;
            metricContent.innerHTML = response.data;
            metricContent.querySelectorAll('[data-stat-chart]').forEach(function (canvas) {
                if (!window.Chart) return;
                var stats = JSON.parse(canvas.dataset.statChart);
                detailCharts.push(new Chart(canvas.getContext('2d'), {
                    type: 'bar', data: {labels: stats.labels, datasets: [{label: 'Jumlah perjalanan', data: stats.counts, backgroundColor: '#b91c1c'}]},
                    options: {responsive: true, maintainAspectRatio: false, plugins: {legend: {display: false}}, scales: {y: {beginAtZero: true, ticks: {precision: 0}}, x: {title: {display: true, text: stats.unit}}}}
                }));
            });
        }).catch(function () {
            if (requestNumber !== detailRequest || !dialog.open) return;
            metricContent.innerHTML = '<h2 id="metric-detail-title" class="font-bold">Rincian belum dapat dimuat</h2><p class="mt-2 text-sm">Periksa koneksi atau sesi login, lalu coba lagi.</p>';
            var link = document.createElement('a');
            link.href = url;
            link.className = 'mt-3 inline-block font-semibold text-red-700 underline';
            link.textContent = 'Buka rincian sebagai halaman';
            metricContent.appendChild(link);
        });
    }
    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-metric-link], [data-metric-page]');
        if (!link || !dialog || typeof dialog.showModal !== 'function' || event.button !== 0) return;
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            event.stopPropagation();
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        if (!dialog.open) dialog.showModal();
        loadMetric(link.href);
    }, true);
    document.getElementById('metric-close').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('close', function () {
        // A queued close event may arrive after a rapid reopen. Do not destroy
        // the new chart/request belonging to the currently open dialog.
        if (dialog.open) return;
        detailRequest++;
        detailCharts.forEach(function (chart) { chart.destroy(); });
        detailCharts = [];
    });
    var dot = document.getElementById('api-status-dot');
    var text = document.getElementById('api-status-text');
    if (!dot || !text) return;
    function check() {
        axios.get('{{ route('report.analysis.api-status') }}', { timeout: 15000 }).then(function (res) {
            var d = res.data || {};
            var colors = { ok: 'bg-green-600', slow: 'bg-amber-500', degraded: 'bg-amber-500', offline: 'bg-gray-400' };
            dot.className = 'inline-block h-2 w-2 rounded-full ' + (colors[d.state] || 'bg-gray-400');
            text.textContent = d.message || 'Status koneksi tidak diketahui.';
        }).catch(function () {
            dot.className = 'inline-block h-2 w-2 rounded-full bg-gray-400';
            text.textContent = 'Status koneksi tidak dapat diperiksa. Periksa wifi atau VPN perusahaan.';
        });
    }
    check();
    setInterval(check, 60000);

    // Grafik manajemen. Chart.js sudah dipakai di dashboard dan baseline,
    // jadi tidak ditambah dependensi baru.
    var chartData = @json($management['charts']);
    chartData.monthly.labels = @json(array_map(fn ($month) => $month['month'] . ($month['partial_period'] ? ' (sebagian bulan)' : ''), $analysis['monthly']));
    var num = function (v) { return typeof v === 'number' ? v : null; };
    var numList = function (arr) { return (arr || []).map(num); };
    var hasAny = function (arr) { return (arr || []).some(function (v) { return v !== null; }); };

    function draw(id, config) {
        var el = document.getElementById(id);
        if (!el) return;
        if (window.__maritimeCharts && window.__maritimeCharts[id]) {
            window.__maritimeCharts[id].destroy();
        }
        if (config.type === 'bar' || config.type === 'line') {
            if (!hasAny(config.data.datasets[0].data)) {
                el.hidden = true;
                var message = document.createElement('p');
                message.className = 'p-3 text-sm text-gray-600';
                message.textContent = 'Belum ada data pada pilihan ini untuk menggambar pola. Ini bukan berarti angkanya nol.';
                el.parentElement.appendChild(message);
                return;
            }
        }
        window.__maritimeCharts = window.__maritimeCharts || {};
        window.__maritimeCharts[id] = new Chart(el.getContext('2d'), config);
    }

    var grid = { color: '#e5e7eb' };
    var baseOpts = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { labels: { boxWidth: 12, font: { size: 11 } } } },
        scales: { y: { beginAtZero: true, grid: grid }, x: { grid: { display: false } } }
    };

    if (window.Chart) {
        draw('chartMonthlyLnm', {
            type: 'line',
            data: {
                labels: chartData.monthly.labels,
                datasets: [{
                    label: 'L/NM', data: numList(chartData.monthly.l_per_nm),
                    borderColor: '#b91c1c', backgroundColor: 'rgba(185,28,28,.1)', fill: true, tension: .3
                }]
            },
            options: Object.assign({}, baseOpts, { plugins: { legend: { display: false } },
                scales: {y: {beginAtZero: true, grid: grid, title: {display: true, text: 'Liter per mil laut'}}, x: {grid: {display: false}}} })
        });

        draw('chartSpeedFuel', {
            type: 'bar',
            data: {
                labels: chartData.speed_vs_fuel.labels,
                datasets: [
                    { label: 'Liter mesin utama per laporan di laut', data: numList(chartData.speed_vs_fuel.fuel_l), backgroundColor: '#f59e0b' },
                    { type: 'line', label: 'Kecepatan (knot)', data: numList(chartData.speed_vs_fuel.speed),
                        borderColor: '#1d4ed8', backgroundColor: '#1d4ed8', yAxisID: 'y1', tension: .3 }
                ]
            },
            options: Object.assign({}, baseOpts, {
                scales: {
                    y: { beginAtZero: true, grid: grid, title: { display: true, text: 'Liter per laporan di laut' } },
                    y1: { position: 'right', beginAtZero: true, grid: { display: false }, title: { display: true, text: 'Mil laut per jam (knot)' } },
                    x: { grid: { display: false } }
                }
            })
        });

        draw('chartPowerBands', {
            type: 'bar',
            data: {
                labels: chartData.power_bands.labels,
                datasets: [{ label: 'Liter per mil laut', data: numList(chartData.power_bands.l_per_nm), backgroundColor: '#0f766e' }]
            },
            options: Object.assign({}, baseOpts, { plugins: { legend: { display: false } },
                scales: {y: {beginAtZero: true, grid: grid, title: {display: true, text: 'Liter per mil laut'}}, x: {grid: {display: false}}} })
        });

        draw('chartFuelPurpose', {
            type: 'bar',
            data: {
                labels: chartData.fuel_by_purpose.labels,
                datasets: [{ label: 'Liter', data: numList(chartData.fuel_by_purpose.values),
                    backgroundColor: ['#1d4ed8', '#f59e0b', '#94a3b8', '#cbd5e1'] }]
            },
            options: Object.assign({}, baseOpts, { plugins: { legend: { display: false } },
                scales: {y: {beginAtZero: true, grid: grid, title: {display: true, text: 'Liter'}}, x: {grid: {display: false}}} })
        });
    }

    // Choosing dates never starts an import; only one explicit submit action.
    var fromInput = document.getElementById('sync-from');
    var toInput = document.getElementById('sync-to');
    var period = document.getElementById('sync-period');
    if (period) {
        period.addEventListener('change', function () {
            if (period.value === 'custom') return;
            var to = '{{ today('Asia/Jakarta')->toDateString() }}';
            var from = new Date(to + 'T12:00:00Z');
            from.setUTCDate(from.getUTCDate() - (Number(period.value) - 1));
            fromInput.value = from.toISOString().slice(0, 10);
            toInput.value = to;
        });
        [fromInput, toInput].forEach(function (input) {
            input.addEventListener('change', function () { period.value = 'custom'; });
        });
        fromInput.form.addEventListener('submit', function () {
            document.getElementById('sync-submit').disabled = true;
        });
    }
    var run = document.getElementById('sync-run');
    if (run && run.dataset.active === '1') {
        var poll = function () {
            axios.get(run.dataset.url, {timeout: 10000}).then(function (response) {
                var status = response.data;
                var stateLabels = {queued: 'Menunggu giliran', running: 'Sedang mengambil data', done: 'Selesai', partial: 'Selesai, sebagian belum berhasil', failed: 'Berhenti; periksa keterangan'};
                document.getElementById('sync-state').textContent = stateLabels[status.status] || status.status;
                document.getElementById('sync-message').textContent = status.message;
                document.getElementById('sync-progress').value = status.processed;
                if (['done', 'partial', 'failed'].includes(status.status)) {
                    window.location.reload();
                } else {
                    setTimeout(poll, 4000);
                }
            }).catch(function () {
                document.getElementById('sync-message').textContent = 'Progres belum dapat diperiksa. Mencoba lagi; jangan kirim ulang dulu.';
                setTimeout(poll, 10000);
            });
        };
        poll();
    }
})();
</script>
@endsection
