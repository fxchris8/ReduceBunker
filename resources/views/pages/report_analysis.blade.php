@extends('layouts.app')

@section('title', 'Analisis Laporan Maritim')

@section('content')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
@php
    $s = $analysis['summary'];
    $q = $analysis['quality'];
    $scope = $analysis['scope'];
@endphp
<div class="mx-auto max-w-7xl space-y-5 text-gray-800">
    <header class="border-b border-gray-300 pb-4">
        <h1 class="text-2xl font-bold text-gray-900">Analisis Laporan Maritim</h1>
        <p class="mt-1 text-sm text-gray-600">
            Angka voyage di halaman ini disusun dari laporan Arrival (13) yang dipasangkan dengan laporan
            Departure (12) untuk kapal dan tujuan yang sama, dengan batas waktu paling lama 45 hari.
            Pasangan hanya diterima bila durasinya masuk akal terhadap jam berlayar yang dilaporkan kapal;
            laporan Arrival tidak menyimpan nomor voyage, sehingga pasangan tidak bisa diverifikasi lebih
            jauh dari itu. Voyage tanpa laporan Departure sumber dikecualikan. Laporan At Sea (16) dan
            In Port (14) dihitung terpisah agar konsumsi tidak terhitung dua kali.
        </p>
        <a href="{{ route('report.analysis.data') }}" class="mt-3 inline-block rounded bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">Lihat seluruh data dan penanda anomali</a>
        <p class="mt-2 flex items-center gap-1 text-xs text-gray-600">
            <span id="api-status-dot" class="inline-block h-2 w-2 rounded-full bg-gray-400"></span>
            <span id="api-status-text">Memeriksa koneksi ke server SPIL…</span>
        </p>
        @if(isset($syncStatus) && count($syncStatus))
            <p class="mt-2 text-xs text-gray-600">Sinkron API terakhir:
                @foreach($syncStatus as $sync)
                    {{ $sync->sync_type === 'daily' ? 'Harian' : 'Noon' }} {{ $sync->target_date }}: {{ $sync->status }}{{ $sync->message ? ' ('.$sync->message.')' : '' }}{{ $loop->last ? '.' : ';' }}
                @endforeach
            </p>
        @endif
    </header>

    @if(session('success'))
        <p class="rounded border border-green-300 bg-green-50 p-3 text-sm text-green-800">{{ session('success') }}</p>
    @endif

    @can('admin-access')
        <details class="rounded border border-gray-200 bg-white p-5" open>
            <summary class="cursor-pointer text-lg font-bold">Perbarui Data Laporan</summary>
            <p class="mt-1 text-sm text-gray-600">Tarik keempat laporan sekaligus: kedatangan, keberangkatan, laporan harian di laut, dan laporan harian di pelabuhan. Butuh koneksi ke server SPIL.</p>
            <form method="POST" action="{{ route('report.analysis.sync-all') }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                <div class="flex flex-wrap gap-2">
                    <span class="text-sm font-semibold">Periode cepat:</span>
                    @foreach([7 => '7 hari', 14 => '2 minggu', 30 => '1 bulan'] as $days => $label)
                        <button type="button" data-preset="{{ $days }}" class="preset-btn rounded border border-gray-300 bg-white px-3 py-2 text-sm hover:bg-gray-50">{{ $label }}</button>
                    @endforeach
                </div>
                <label class="block text-sm font-semibold">Dari
                    <input type="date" id="sync-from" name="from" value="{{ today('Asia/Jakarta')->subDays(6)->toDateString() }}" required class="mt-1 rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">Sampai
                    <input type="date" id="sync-to" name="to" value="{{ today('Asia/Jakarta')->toDateString() }}" required class="mt-1 rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <button class="rounded bg-red-700 px-5 py-2 font-semibold text-white hover:bg-red-800">Perbarui Semua Data</button>
            </form>
            <p class="mt-2 text-xs text-gray-600">Maksimal 30 hari setiap kali menekan tombol. Untuk lebih panjang, tekan berulang atau hubungi administrator.</p>
        </details>
    @endcan

    @if(session('sync_report'))
        @php $sr = session('sync_report'); @endphp
        <section class="rounded border border-green-300 bg-white p-5" aria-labelledby="sync-result-title">
            <h2 id="sync-result-title" class="text-lg font-bold">Hasil Pengambilan Data</h2>
            <p class="mt-1 text-sm text-gray-600">
                Periode {{ \Carbon\Carbon::parse($sr['from'])->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($sr['to'])->translatedFormat('d M Y') }} ({{ $sr['days'] }} hari).
                @if($sr['total_failed'] > 0)<span class="font-semibold text-red-700">Sebagian gagal ({{ $sr['total_failed'] }}).</span>@endif
            </p>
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
            <p class="mt-2 text-xs text-gray-600">"Baru" = data yang belum pernah tersimpan. "Diperbarui" = isi laporan direvisi. "Tetap sama" = data sudah sesuai, tidak ada perubahan. "Dilewati" = baris tidak lengkap atau tidak punya kode kapal.</p>
        </section>
    @endif

    <nav class="flex flex-wrap gap-2" aria-label="Jenis analisis">
        @foreach(['overall' => 'Keseluruhan', 'vessel' => 'Per kapal', 'route' => 'Per rute'] as $key => $label)
            <a href="{{ route('report.analysis', ['scope' => $key, 'start_date' => $analysis['start_date'], 'end_date' => $analysis['end_date']]) }}"
               class="rounded border px-4 py-2 text-sm font-semibold {{ $scope === $key ? 'border-red-700 bg-red-700 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">
                {{ $label }}
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('report.analysis') }}" class="grid gap-4 rounded border border-gray-200 bg-white p-5 md:grid-cols-4">
        <input type="hidden" name="scope" value="{{ $scope }}">
        @if($scope === 'vessel' && ($analysis['latest'] ?? null))
            <label class="block text-sm font-semibold">Kapal
                <select name="vessel_id" class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                    @foreach($analysis['vessels'] as $v)
                        <option value="{{ $v['id'] }}" @selected($analysis['vessel_id'] === $v['id'])>{{ $v['name'] }} ({{ $v['id'] }})</option>
                    @endforeach
                </select>
            </label>
        @elseif($scope === 'route')
            <label class="block text-sm font-semibold md:col-span-2">Rute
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
        $distanceThousands = ($headline['total_nm'] ?? null) === null ? null : $headline['total_nm'] / 1000;
        $fuelMillions = ($headline['total_fuel_l'] ?? null) === null ? null : $headline['total_fuel_l'] / 1000000;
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
        // "Paling boros" memakai intensitas (liter per mil laut), bukan total —
        // total hanya won by banyak perjalanan, bukan efisiensi.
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
            $findings[] = ['label' => 'Rute paling boros per mil laut', 'lines' => [[
                'text' => 'Rute '.$routeName.' memakai '.$fmt($heaviestRoute['avg_l_per_nm'] ?? null, 1).' liter per mil laut — tertinggi di antara rute dengan minimal 3 perjalanan ('.$fmt($heaviestRoute['voyages'] ?? null, 0).' perjalanan).',
            ]]];
        }
        if ($efficientRoute && $heaviestRoute && $efficientRoute['origin'] !== $heaviestRoute['origin']) {
            $routeName = ($efficientRoute['origin'] ?? '—').' → '.($efficientRoute['destination'] ?? '—');
            $findings[] = ['label' => 'Rute paling hemat per mil laut', 'lines' => [[
                'text' => 'Rute '.$routeName.' paling hemat: rata-rata '.$fmt($efficientRoute['avg_l_per_nm'] ?? null, 1).' liter per mil laut ('.$fmt($efficientRoute['voyages'] ?? null, 0).' perjalanan). Bandingkan dengan rute di atas — muatan dan cuaca juga memengaruhi.',
            ]]];
        }
        $operationalFindings = [];
        if ($longestPort) {
            $operationalFindings[] = ['label' => 'Pelabuhan terlama', 'text' => 'Kapal rata-rata '.$fmt($longestPort['avg_days'] ?? null, 1).' hari di '.($longestPort['port'] ?? '—').' ('.$fmt($longestPort['calls'] ?? null, 0).' kunjungan).'];
        }
        if ($worstVessel) {
            $operationalFindings[] = ['label' => 'Kapal di atas rata-rata', 'text' => 'Kapal '.($worstVessel['vessel_id'] ?? '—').' memakai '.$fmt($worstVessel['vs_fleet_pct'] ?? null, 1).'% lebih banyak dari rata-rata Armada. Periksa ukuran, rute, dan muatannya sebelum menyimpulkan.'];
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
        <h2 id="management-summary-title" class="text-lg font-bold">Ringkasan untuk Manajemen</h2>
        <p class="mt-1 text-sm text-gray-600">
            Cakupan:
            <strong>{{ ($insights['scope']['type'] ?? 'fleet') === 'vessel' ? 'Kapal '.$insights['scope']['vessel_id'] : 'Seluruh armada' }}</strong>
            — {{ $scope === 'route' ? 'difilter rute '.$scope : 'tanpa filter rute' }}.
        </p>
        <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded border border-gray-200 bg-white p-5">
                <p class="text-sm text-gray-600">Total Leg</p>
                <p class="mt-2 text-3xl font-bold">{{ $fmt($voyageCount, 0) }}</p>
                <p class="text-xs text-gray-600">
                    API memberi satu laporan per leg. Satu trip bisa beberapa leg —
                    lihat bagian "Trip terbaru".
                </p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-5">
                <p class="text-sm text-gray-600">Total Jarak (ribu NM)</p>
                <p class="mt-2 text-3xl font-bold">{{ $unit($distanceThousands, 'ribu NM', 1) }}</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-5">
                <p class="text-sm text-gray-600">Rata-rata Kecepatan (knot)</p>
                <p class="mt-2 text-3xl font-bold">{{ $unit($headline['avg_speed_knots'] ?? null, 'knot', 1) }}</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-5">
                <p class="text-sm text-gray-600">Total Bahan Bakar (juta L)</p>
                <p class="mt-2 text-3xl font-bold">{{ $unit($fuelMillions, 'juta L', 1) }}</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-5">
                <p class="text-sm text-gray-600">Rata-rata Konsumsi</p>
                <p class="mt-2 text-3xl font-bold">{{ $unit($headline['avg_l_per_nm'] ?? null, 'liter per mil laut', 1) }}</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-5">
                <p class="text-sm text-gray-600">Waktu di Perjalanan (%)</p>
                <p class="mt-2 text-3xl font-bold">{{ $timeAtSeaPct === null ? '—' : $fmt($timeAtSeaPct, 1).'%' }}</p>
                <p class="mt-1 text-xs text-gray-600">
                    Porsi waktu kalender yang dihabiskan di voyage, dibandingkan dengan waktu voyage
                    ditambah lama berlabuh yang teramati. Angka ini <strong>bukan</strong> waktu di laut:
                    menunggu jangkar, menunggu pilot, dan antrean kapal ikut terhitung.
                </p>
            </div>
        </div>
        @if((int) $voyageCount === 0)
            <p class="mt-4 text-sm font-semibold text-red-700">Belum ada perjalanan pada periode ini.</p>
        @endif
        <p class="mt-4 text-sm text-gray-600">
            @if($seaFuelPct === null)
                Belum ada data bahan bakar untuk membandingkan kegiatan di laut dan di pelabuhan.
            @else
                {{ $fmt($seaFuelPct, 1) }}% bahan bakar dibakar di laut; sisanya dibakar di pelabuhan
                (dari {{ number_format(($fuelAtSea['reports'] ?? 0) + ($fuelInPort['reports'] ?? 0), 0, ',', '.') }} laporan harian).
            @endif
        </p>
        <div class="mt-5 rounded border border-gray-200 bg-gray-50 p-5">
            <p class="text-sm font-semibold text-gray-600">Perubahan dibanding periode sebelumnya</p>
            @if($changePct === null)
                <p class="mt-2 text-2xl font-bold text-gray-600">Belum bisa dibandingkan</p>
                <p class="mt-1 text-xs text-gray-600">{{ $trend['note'] ?? 'Periode sebelumnya belum terisi penuh, jadi perubahan belum bisa dinilai.' }}</p>
            @elseif((float) $changePct < 0)
                <p class="mt-2 text-2xl font-bold text-green-700">Konsumsi turun {{ $fmt(abs((float) $changePct), 1) }}%</p>
                <p class="mt-1 text-xs text-gray-600">Penurunan belum tentu berarti hemat: kapal dan rute yang dipakai mungkin berbeda dari periode sebelumnya.</p>
            @elseif((float) $changePct > 0)
                <p class="mt-2 text-2xl font-bold text-red-700">Konsumsi naik {{ $fmt((float) $changePct, 1) }}%</p>
                <p class="mt-1 text-xs text-gray-600">Kenaikan belum tentu berarti boros: kapal dan rute yang dipakai mungkin berbeda dari periode sebelumnya.</p>
            @else
                <p class="mt-2 text-2xl font-bold text-gray-600">Konsumsi tetap sama</p>
            @endif
            <p class="mt-2 text-sm text-gray-600">Perjalanan periode ini: <strong>{{ $fmt($voyagesNow, 0) }}</strong> · periode sebelumnya: <strong>{{ $fmt($voyagesPrevious, 0) }}</strong></p>
        </div>
    </section>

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

    @if (($management['quality']['total'] ?? 0) > 0)
        <section class="rounded border border-amber-300 bg-amber-50 p-5" aria-labelledby="data-confidence-title">
            <h2 id="data-confidence-title" class="text-lg font-bold">Keyakinan data</h2>
            <p class="mt-1 text-sm text-gray-700">
                Dari <strong>{{ number_format($management['quality']['total'], 0, ',', '.') }}</strong> laporan kedatangan pada periode ini,
                <strong>{{ number_format($management['quality']['used'], 0, ',', '.') }}</strong>
                ({{ $management['quality']['used_pct'] }}%) dipakai untuk hitungan. Sisanya tidak bisa dipercaya dan sengaja tidak dihitung.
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
        <h2 id="pairing-title" class="text-lg font-bold">Penyatuan laporan</h2>
        <p class="mt-1 text-sm text-gray-600">
            Laporan Kedatangan (13) dipasangkan dengan laporan Keberangkatan (12) memakai aturan selang waktu:
            kedatangan pasti milik keberangkatan terakhir sebelum dirinya, selama keberangkatan berikutnya belum
            terjadi. Tidak ada tebakan. Leg yang belum bisa dipastikan ditandai, bukan dipaksakan jadi angka.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($management['pairing']['groups'] as $group)
                <div class="rounded border p-3 {{ $group['status'] === 'terverifikasi' ? 'border-green-300 bg-green-50' : ($group['status'] === 'perlu_ditinjau' ? 'border-amber-300 bg-amber-50' : 'border-gray-200') }}">
                    <p class="text-sm text-gray-600">{{ $group['label'] }}</p>
                    <p class="mt-1 text-2xl font-bold">{{ number_format($group['count'], 0, ',', '.') }}</p>
                    @if ($group['note'] && $group['status'] !== 'terverifikasi')
                        <p class="mt-1 text-xs text-gray-600">{{ $group['note'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>

        <p class="mt-3 text-sm text-gray-700">
            <strong>{{ $management['pairing']['verified'] }}</strong> dari
            {{ number_format($management['pairing']['total'], 0, ',', '.') }} leg sudah terverifikasi.
        </p>

        @if ($management['pairing']['voyage_numbers'] !== [])
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-semibold text-gray-700">
                    Nomor voyage yang terbaca ({{ count($management['pairing']['voyage_numbers']) }})
                </summary>
                <table class="mt-2 min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-2 pr-3">Seb di API</th>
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
        <h2 id="daily-anomaly-title" class="text-lg font-bold">Pemeriksaan dokumen harian</h2>
        <p class="mt-1 text-sm text-gray-600">
            Pemeriksaan voyage di atas hanya menelaah dokumen noon 12 dan 13. Bagian ini memindai
            {{ $dailyAnomalies['documents'] }} secara terpisah, karena penyimpangan yang paling
            mudah terlihat justru ada di laporan harian.
        </p>

        <div class="mt-3 flex flex-wrap gap-4 text-sm">
            <span><strong>{{ number_format($dailyAnomalies['rows_scanned'], 0, ',', '.') }}</strong> laporan dipindai</span>
            <span><strong>{{ number_format($dailyAnomalies['rows_with_finding'], 0, ',', '.') }}</strong> laporan bermasalah</span>
            <span><strong>{{ number_format($dailyAnomalies['total_findings'], 0, ',', '.') }}</strong> temuan</span>
        </div>

        @if ($dailyAnomalies['counts'] !== [])
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($dailyAnomalies['counts'] as $code => $n)
                    <span class="rounded border border-gray-300 bg-gray-50 px-2 py-1 text-xs">
                        {{ $code }}: <strong>{{ $n }}</strong>
                    </span>
                @endforeach
            </div>
        @endif

        <p class="mt-3 rounded border border-amber-300 bg-amber-50 p-3 text-xs text-gray-700">
            <strong>Keterbatasan:</strong> {{ $dailyAnomalies['coverage_gap']['field'] }} —
            {{ $dailyAnomalies['coverage_gap']['issue'] }}
            {{ $dailyAnomalies['coverage_gap']['consequence'] }}
        </p>

        @if ($dailyAnomalies['findings'] !== [])
            <details class="mt-3">
                <summary class="cursor-pointer font-semibold text-red-700">
                    Buka daftar temuan ({{ number_format($dailyAnomalies['total_findings'], 0, ',', '.') }})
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
                            @foreach ($dailyAnomalies['findings'] as $finding)
                                <tr class="border-b align-top">
                                    <td class="py-2 pr-3 whitespace-nowrap">{{ $finding['date'] }}</td>
                                    <td class="py-2 pr-3 font-medium">{{ $finding['vessel_id'] }}</td>
                                    <td class="py-2 pr-3">{{ $finding['session'] === 'sea' ? 'Di laut' : 'Di pelabuhan' }}</td>
                                    <td class="py-2 pr-3 whitespace-nowrap">{{ $finding['code'] }}</td>
                                    <td class="py-2">{{ $finding['message'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="wastage-title">
        <h2 id="wastage-title" class="text-lg font-bold">Bahan bakar yang bisa dihemat</h2>
        <p class="mt-1 text-sm text-gray-600">Bagian terbesar dari pemakaian biasanya bukan di laut, tetapi di pelabuhan.</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Mesin utama nyala di pelabuhan</p>
                <p class="mt-1 text-2xl font-bold">{{ $fmt($management['wastage']['me_in_port_pct'], 1) }}%</p>
                <p class="text-xs text-gray-600">
                    {{ number_format($management['wastage']['me_in_port_l'], 0, ',', '.') }} L dari total
                    {{ number_format($management['wastage']['port_fuel_l'], 0, ',', '.') }} L konsumsi pelabuhan.
                    API tidak punya kolom status mesin, jadi "menganggur" hanya indikasi: pada
                    {{ number_format($management['wastage']['idle_port_days'], 0, ',', '.') }} hari powerhouse
                    mesin utama menyala dengan konsumsi di bawah 20% rata-rata hari laut.
                </p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Excess (API)</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['wastage']['excess_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">
                    Total excess MFO + HSD auxiliary + MFO. Negatif berarti surplus.
                    Konvensi tanda belum dikonfirmasi pemilik data — jangan dipakai untuk keputusan sebelum itu.
                </p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Genset, bukan listrik darat</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['wastage']['genset_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">liter HSD di {{ number_format($management['wastage']['genset_days'], 0, ',', '.') }} hari pelabuhan.</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Konsumsi saat manuver</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['wastage']['manoeuvre_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">liter di {{ number_format($management['wastage']['manoeuvre_days'], 0, ',', '.') }} hari. Manuver memang tak bisa dihapus, tapi bisa dipangkas.</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Selisih pembukuan (selisih)</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['wastage']['selisih_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">
                    Diisi API. Pada seluruh data sekarang, nilainya sama dengan
                    <em>bl_me_hsd − me_manuev_consum</em>, jadi ini <strong>bukan</strong> selisih antara sounding dan
                    pembukuan. Rekonsiliasi inventaris belum bisa dihitung karena ROB harian tidak tersimpan sebagai kolom.
                </p>
            </div>
        </div>
        @if (($management['pareto']['top10_pct'] ?? null) !== null)
            <p class="mt-4 rounded border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">
                <strong>{{ $management['pareto']['top10_pct'] }}%</strong> dari seluruh bahan bakar
                ({{ number_format($management['pareto']['top10_l'], 0, ',', '.') }} L) diserap oleh
                <strong>{{ number_format($management['pareto']['top10_days'], 0, ',', '.') }} laporan terburuk</strong>
                dari {{ number_format($management['pareto']['days'], 0, ',', '.') }} laporan harian
                (setiap laporan adalah satu kapal satu hari). Memperbaiki 10% terburuk
                memberi dampak paling besar dibanding membenahi sisanya.
            </p>
        @endif
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="spine-title">
        <h2 id="spine-title" class="text-lg font-bold">Sumbu hari operasional</h2>
        <p class="mt-1 text-sm text-gray-600">
            Satu baris per kapal per hari, menyatukan laporan harian 14 dan 16 lalu menandai voyage mana
            yang memuatnya. Laporan noon dan laporan harian adalah pengukuran berbeda, jadi total keduanya
            tidak dijumlahkan.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Kapal-hari tercatat</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($spine['days_total'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">dari {{ number_format($spine['vessels'], 0, ',', '.') }} kapal</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Hari yang tercakup voyage</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($spine['days_in_leg'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">
                    {{ number_format($spine['days_without_leg'], 0, ',', '.') }} hari di luar voyage
                </p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Voyage tanpa laporan harian</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($spine['legs_with_no_days'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">dari {{ number_format($spine['legs_total'], 0, ',', '.') }} voyage</p>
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
                                <th class="py-2">Voyage</th>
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
                                    <td class="py-2">{{ $day['leg_route'] ?? 'di luar voyage' }}</td>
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
        <h2 id="inventory-title" class="text-lg font-bold">Rekonsiliasi inventaris</h2>
        <p class="mt-1 text-sm text-gray-600">{{ $spine['inventory']['note'] }}</p>

        @if ($spine['inventory']['vessels_with_data'] === 0)
            <p class="mt-3 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-gray-700">
                Belum bisa dihitung. Data saat ini hanya memuat
                <strong>{{ $spine['inventory']['distinct_dates'] }}</strong> tanggal laporan, sedangkan
                rekonsiliasi butuh minimal dua tanggal berurutan untuk membandingkan saldo.
            </p>
        @else
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div class="rounded border border-gray-200 p-3">
                    <p class="text-sm font-semibold">Saldo bertambah tanpa keterangan</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @forelse ($spine['inventory']['largest_positive'] as $row)
                            <li>{{ $row['vessel_id'] }}: {{ number_format($row['unexplained_l'], 0, ',', '.') }} L
                                dari {{ $row['comparable_days'] }} hari pembanding</li>
                        @empty
                            <li class="text-gray-600">Tidak ada dalam ambang pembulatan.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="rounded border border-gray-200 p-3">
                    <p class="text-sm font-semibold">Saldo berkurang tanpa keterangan</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @forelse ($spine['inventory']['largest_negative'] as $row)
                            <li>{{ $row['vessel_id'] }}: {{ number_format($row['unexplained_l'], 0, ',', '.') }} L
                                dari {{ $row['comparable_days'] }} hari pembanding</li>
                        @empty
                            <li class="text-gray-600">Tidak ada dalam ambang pembulatan.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        @endif
        <p class="mt-2 text-xs text-gray-600">Ambang pembulatan pengukuran: {{ $spine['inventory']['noise_threshold_l'] }} liter.</p>
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="remarks-title">
        <h2 id="remarks-title" class="text-lg font-bold">Isi catatan lapangan (REMARKS)</h2>
        <p class="mt-1 text-sm text-gray-600">
            Kolom REMARKS ditulis manusia dan formatnya berubah-ubah. Yang sudah pasti maknanya diuraikan;
            sisanya ditampilkan apa adanya supaya bisa ditanyakan ke pihak yang mengisi laporan.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Tahap labuh yang terbaca</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['remarks']['legs_with_events'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">dari {{ number_format($management['remarks']['legs_with_remarks'], 0, ',', '.') }} voyage bercatatan</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Koreksi ROB manual</p>
                <p class="mt-1 text-2xl font-bold">{{ count($management['remarks']['rob_revisions']) }}</p>
                <p class="text-xs text-gray-600">Menjelaskan sebagian selisih inventaris.</p>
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
            <div class="mt-4 rounded border border-amber-300 bg-amber-50 p-3">
                <p class="text-sm font-semibold">Kode event yang maknanya belum dikonfirmasi</p>
                <p class="mt-1 text-xs text-gray-700">{{ $management['remarks']['note'] }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($management['remarks']['unknown_codes'] as $unknown)
                        <span class="rounded border border-amber-300 bg-white px-2 py-1 text-xs">
                            {{ $unknown['code'] }}: <strong>{{ $unknown['count'] }}</strong>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="operations-title">
        <h2 id="operations-title" class="text-lg font-bold">Ukuran operasi</h2>
        <p class="mt-1 text-sm text-gray-600">
            L/NM belum menangkap beban-tonase, beban mesin, dan kegiatan kargo. Tiga kelompok ini melengkapinya.
        </p>
        <div class="mt-4 grid gap-3 lg:grid-cols-3">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm font-semibold">Intensitas ton-mile</p>
                <p class="mt-1 text-2xl font-bold">
                    {{ $fmt($management['operations']['ton_mile']['litres_per_ton_mile'], 4) }}
                </p>
                <p class="text-xs text-gray-600">liter per ton-mile. Dari
                    {{ number_format($management['operations']['ton_mile']['voyages_with_tonnage'], 0, ',', '.') }}
                    voyage yang mencantumkan tonase
                    (dari {{ number_format($management['operations']['ton_mile']['voyages_total'], 0, ',', '.') }} voyage).
                </p>
                <p class="mt-1 text-xs text-gray-500">{{ $management['operations']['ton_mile']['note'] }}</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm font-semibold">Beban mesin utama</p>
                <p class="mt-1 text-2xl font-bold">
                    {{ $management['operations']['engine_load']['load_pct'] !== null ? $fmt($management['operations']['engine_load']['load_pct'], 1).'%' : '—' }}
                </p>
                <p class="text-xs text-gray-600">
                    Daya rata-rata {{ $fmt($management['operations']['engine_load']['mean_output_kw'], 0) }} kW
                    terhadap daya terpasang {{ $fmt($management['operations']['engine_load']['rated_power_kw'], 0) }} kW.
                    Putaran rata-rata {{ $fmt($management['operations']['engine_load']['mean_rpm'], 0) }} rpm
                    dari {{ number_format($management['operations']['engine_load']['sea_days'], 0, ',', '.') }} hari di laut.
                </p>
                <p class="mt-1 text-xs text-gray-500">{{ $management['operations']['engine_load']['note'] }}</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm font-semibold">Konsumsi terkait kargo</p>
                <p class="mt-1 text-2xl font-bold">
                    {{ $fmt($management['operations']['cargo']['reefer_share_pct'], 1) }}%
                </p>
                <p class="text-xs text-gray-600">
                    Porsi HSD auxiliary untuk reefer
                    ({{ number_format($management['operations']['cargo']['reefer_fuel_l'], 0, ',', '.') }} L untuk
                    {{ number_format($management['operations']['cargo']['reefer_units'], 0, ',', '.') }} unit reefer).
                    Crane {{ $fmt($management['operations']['cargo']['crane_hours'], 1) }} jam
                    ({{ $fmt($management['operations']['cargo']['crane_hours_per_day'], 2) }} jam per hari laporan).
                </p>
                <p class="mt-1 text-xs text-gray-500">{{ $management['operations']['cargo']['note'] }}</p>
            </div>
        </div>
    </section>

    @if ($management['efficiency'] !== [])
        <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="efficiency-title">
            <h2 id="efficiency-title" class="text-lg font-bold">Efisiensi per kapal (dinormalisasi daya mesin)</h2>
            <p class="mt-1 text-sm text-gray-600">
                Membandingkan L/NM mentah tidak adil: kapal 1 MW dan 4 MW punya kebutuhan berbeda.
                Angka di bawah dinormalkan ke L/NM per kW, dengan median armada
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
                            <th class="py-2 pr-3">L/NM/kW</th>
                            <th class="py-2">vs median</th>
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
                                        <span class="text-red-700">+{{ $fmt($row['vs_fleet_pct'], 1) }}%</span>
                                    @else
                                        <span class="text-green-700">{{ $fmt($row['vs_fleet_pct'], 1) }}%</span>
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
        <h2 id="recent-trips-title" class="text-lg font-bold">Trip terbaru</h2>
        <p class="mt-1 text-sm text-gray-600">
            API hanya memberi laporan per leg, jadi satu trip bisa terdiri beberapa leg. Trip diurutkan dari yang terbaru.
        </p>
        @if ($management['recent_trips'] === [])
            <p class="mt-3 text-sm text-gray-600">Belum ada trip yang lengkap pada periode ini.</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-2 pr-3">Mulai</th>
                            <th class="py-2 pr-3">Kapal</th>
                            <th class="py-2 pr-3">Rute</th>
                            <th class="py-2 pr-3">Leg</th>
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

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="charts-title">
        <h2 id="charts-title" class="text-lg font-bold">Grafik</h2>
        <div class="mt-4 grid gap-6 lg:grid-cols-2">
            <div>
                <p class="text-sm font-semibold">Tren konsumsi per mil laut</p>
                <p class="text-xs text-gray-600">Tren bulanan, dihitung dari laporan yang lolos validasi.</p>
                <div class="relative mt-2 h-48 w-full">
                    <canvas id="chartMonthlyLnm"></canvas>
                </div>
            </div>
            <div>
                <p class="text-sm font-semibold">Kecepatan vs bahan bakar per hari laut</p>
                <p class="text-xs text-gray-600">Rata-rata bulanan. Kapal lebih lambat biasanya memakai lebih banyak L/NM.</p>
                <div class="relative mt-2 h-48 w-full">
                    <canvas id="chartSpeedFuel"></canvas>
                </div>
            </div>
            <div>
                <p class="text-sm font-semibold">Konsumsi menurut daya mesin</p>
                <p class="text-xs text-gray-600">L/NM naik seiring ukuran kapal — inilah alasan ranking harus dinormalkan.</p>
                <div class="relative mt-2 h-48 w-full">
                    <canvas id="chartPowerBands"></canvas>
                </div>
            </div>
            <div>
                <p class="text-sm font-semibold">Bahan bakar menurut tujuan</p>
                <p class="text-xs text-gray-600">Berlayar vs manuver vs pemakaian saat berlabuh. Laporan noon dan laporan harian adalah sumber berbeda, jadi grafik ini tidak dijumlahkan menjadi angka headline.</p>
                <div class="relative mt-2 h-64 w-full">
                    <canvas id="chartFuelPurpose"></canvas>
                </div>
            </div>
        </div>
    </section>

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="detail-summary-title">
        <h2 id="detail-summary-title" class="text-lg font-bold">Rincian</h2>
        <p class="mt-1 text-sm text-gray-600">Rincian perhitungan tersedia di bawah ini.</p>
        <details class="mt-4">
            <summary class="cursor-pointer text-lg font-bold text-red-700">Buka rincian</summary>
            <div class="mt-4 space-y-5">
                <section class="rounded border border-gray-200 bg-white p-5">
                    <h3 class="text-lg font-bold">Rata-rata Durasi Per Rute</h3>
                    <p class="mt-1 text-sm text-gray-600">Rute dengan jumlah perjalanan terbanyak, hingga 20 rute.</p>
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
                    <p class="mt-1 text-sm text-gray-600">Rata-rata lama kapal berada di pelabuhan.</p>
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
                    <p class="mt-1 text-sm text-gray-600">Persentase dihitung dari total bahan bakar pada kedua kegiatan.</p>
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
                    <h3 class="text-lg font-bold">Perkapal terhadap Rata-rata Armada</h3>
                    <p class="mt-1 text-sm text-gray-600">Perbedaan konsumsi tiap kapal dibandingkan dengan rata-rata Armada.</p>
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
        <p class="mt-3 text-sm text-gray-600">Semua temuan dapat ditelusuri ke daftar voyage di bawah. Pola konsumsi bukan diagnosis penyebab operasional.</p>
    </section>

    @if(!empty($reconciliation))
    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="reconciliation-title">
        <h2 id="reconciliation-title" class="text-lg font-bold">Rekonsiliasi voyage vs harian</h2>
        <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div><p class="text-sm text-gray-600">Voyage dibandingkan</p><p class="text-2xl font-bold">{{ number_format($reconciliation['compared'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Selaras</p><p class="text-2xl font-bold">{{ number_format($reconciliation['selaras'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Perlu ditinjau</p><p class="text-2xl font-bold">{{ number_format($reconciliation['ditinjau'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Tanpa data harian</p><p class="text-2xl font-bold">{{ number_format($reconciliation['tanpa_data'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Data harian tidak lengkap</p><p class="text-2xl font-bold">{{ number_format($reconciliation['data_tidak_lengkap'] ?? 0, 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Speed tak wajar</p><p class="text-2xl font-bold">{{ number_format($reconciliation['tidak_dinilai'], 0, ',', '.') }}</p></div>
        </div>
        <p class="mt-3 text-sm text-gray-600">{{ $reconciliation['note'] }}</p>
        @if(count($reconciliation['examples']))
            <ul class="mt-2 space-y-1 text-sm">
                @foreach(array_slice($reconciliation['examples'], 0, 3) as $ex)
                    <li><a href="{{ route('report.analysis.voyage', $ex['id']) }}" class="font-semibold text-red-700 hover:underline">Voyage #{{ $ex['id'] }}</a> · {{ $ex['vessel'] }} · {{ $ex['route'] }} · selisih {{ number_format($ex['selisih_pct'], 1, ',', '.') }}%</li>
                @endforeach
            </ul>
        @endif
    </section>
    @endif

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="summary-title">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
            <h2 id="summary-title" class="text-lg font-bold">Ringkasan {{ ['overall' => 'armada', 'vessel' => 'kapal', 'route' => 'rute'][$scope] }}</h2>
            <span class="text-sm text-gray-600">{{ \Carbon\Carbon::parse($analysis['start_date'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($analysis['end_date'])->format('d/m/Y') }}</span>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><p class="text-sm text-gray-600">Voyage lengkap</p><p class="text-2xl font-bold">{{ number_format($s['voyages'], 0, ',', '.') }}</p></div>
            <div><p class="text-sm text-gray-600">Jarak tempuh</p><p class="text-2xl font-bold">{{ number_format($s['distance_nm'], 0, ',', '.') }} <span class="text-base font-normal">NM</span></p></div>
            <div><p class="text-sm text-gray-600">MFO saat voyage</p><p class="text-2xl font-bold">{{ number_format($s['mfo_l'], 0, ',', '.') }} <span class="text-base font-normal">L</span></p></div>
            <div><p class="text-sm text-gray-600">HSD saat voyage</p><p class="text-2xl font-bold">{{ number_format($s['hsd_l'], 0, ',', '.') }} <span class="text-base font-normal">L</span></p></div>
            <div><p class="text-sm text-gray-600">Durasi pelayaran</p><p class="text-xl font-bold">{{ number_format($s['duration_hours'] / 24, 1, ',', '.') }} hari</p></div>
            <div><p class="text-sm text-gray-600">Kecepatan efektif voyage</p><p class="text-xl font-bold">{{ $s['speed_knots'] === null ? '—' : number_format($s['speed_knots'], 1, ',', '.') . ' knot' }}</p></div>
            <div><p class="text-sm text-gray-600">Konsumsi per mil laut</p><p class="text-xl font-bold">{{ $s['liters_per_nm'] === null ? '—' : number_format($s['liters_per_nm'], 1, ',', '.') . ' L/NM' }}</p></div>
            <div><p class="text-sm text-gray-600">Kapal dalam pilihan</p><p class="text-xl font-bold">{{ count($analysis['by_vessel']) }}</p></div>
        </div>
        @if($s['voyages'] === 0)
            <p class="mt-4 border-t pt-3 text-sm text-gray-600">Tidak ada voyage lengkap dan layak dalam filter ini. Periksa penyesuaian batas dan kualitas data di bawah.</p>
        @endif
    </section>

    @if($analysis['monthly'])
        @php $maxMonthlyRate = max(1, max(array_column($analysis['monthly'], 'liters_per_nm'))); @endphp
        <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="trend-chart-title">
            <h2 id="trend-chart-title" class="text-lg font-bold">Grafik tren konsumsi per bulan</h2>
            <p class="mt-1 text-sm text-gray-600">Panjang batang = total MFO + HSD dibagi total NM voyage yang tiba pada bulan itu. Angka di kanan adalah L/NM; jumlah voyage menunjukkan besar sampelnya. Bulan parsial ditandai dan tidak dipakai untuk perbandingan ringkasan keputusan.</p>
            <div class="mt-4 space-y-3" role="img" aria-label="Grafik batang konsumsi liter per mil laut per bulan">
                @foreach($analysis['monthly'] as $month)
                    <div class="grid grid-cols-[5rem_minmax(0,1fr)_7rem] items-center gap-3 text-sm">
                        <span class="font-semibold">{{ $month['month'] }}@if($month['partial_period']) <span class="block text-xs font-normal text-gray-600">parsial</span>@endif</span>
                        <div class="h-7 rounded bg-gray-100"><div class="h-7 rounded bg-red-700" style="width: {{ 100 * $month['liters_per_nm'] / $maxMonthlyRate }}%"></div></div>
                        <span class="text-right"><strong>{{ number_format($month['liters_per_nm'], 1, ',', '.') }}</strong> L/NM<br><span class="text-xs text-gray-600">{{ $month['voyages'] }} voyage</span></span>
                    </div>
                @endforeach
            </div>
            @if($scope === 'overall')<p class="mt-3 text-xs text-gray-600">Perubahan komposisi kapal dan rute bisa mengubah rata-rata armada; jangan mengartikan tren ini sebagai efisiensi kapal tertentu.</p>@endif
            @php
                $fullMonths = array_values(array_filter($analysis['monthly'], fn ($m) => !$m['partial_period'] && $m['voyages'] >= 5));
                usort($fullMonths, fn ($a, $b) => $b['liters_per_nm'] <=> $a['liters_per_nm']);
            @endphp
            @if($fullMonths)<p class="mt-2 text-sm">Bulan lengkap paling boros: <strong>{{ $fullMonths[0]['month'] }}</strong> ({{ number_format($fullMonths[0]['liters_per_nm'], 1, ',', '.') }} L/NM, {{ $fullMonths[0]['voyages'] }} voyage). Ini deskripsi, bukan vonis efisiensi.</p>@endif
        </section>
    @endif

    @if($scope !== 'route' && $analysis['by_route'])
        @php $topRoutes = array_slice($analysis['by_route'], 0, 8); $maxRouteVoyages = max(1, $topRoutes[0]['voyages']); @endphp
        <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="route-chart-title">
            <h2 id="route-chart-title" class="text-lg font-bold">Grafik rute tersibuk</h2>
            <p class="mt-1 text-sm text-gray-600">Delapan rute dengan voyage lengkap terbanyak dalam periode pilihan.</p>
            <div class="mt-4 space-y-3">
                @foreach($topRoutes as $r)
                    <div class="grid gap-1 text-sm sm:grid-cols-[14rem_minmax(0,1fr)_5rem] sm:items-center sm:gap-3">
                        <span class="truncate" title="{{ $r['origin'] }} → {{ $r['destination'] }}">{{ $r['origin'] }} → {{ $r['destination'] }}</span>
                        <div class="h-6 rounded bg-gray-100"><div class="h-6 rounded bg-gray-600" style="width: {{ 100 * $r['voyages'] / $maxRouteVoyages }}%"></div></div>
                        <strong class="sm:text-right">{{ $r['voyages'] }} voyage</strong>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-sm">Rute tersibuk: <strong>{{ $topRoutes[0]['origin'] }} → {{ $topRoutes[0]['destination'] }}</strong> ({{ $topRoutes[0]['voyages'] }} voyage, {{ number_format($topRoutes[0]['liters_per_nm'], 1, ',', '.') }} L/NM). Klik nama rute pada tabel rincian untuk melihat kapal apa saja yang melewatinya.</p>
        </section>
    @endif

    <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="quality-title">
        <h2 id="quality-title" class="text-lg font-bold">Cakupan dan kualitas data</h2>
        <p class="mt-2 rounded bg-gray-50 p-3 text-sm">Asal data perjalanan yang masuk ringkasan:
            @forelse($analysis['source_counts'] as $source => $count)<strong>{{ $source === 'api' ? 'Data dari server SPIL' : 'Data historis' }}: {{ number_format($count, 0, ',', '.') }}</strong>{{ $loop->last ? '.' : '; ' }}
            @empty belum ada perjalanan dalam filter.
            @endforelse
        </p>
        <p class="mt-1 text-sm text-gray-600">Kecepatan perjalanan dihitung dari jarak dibagi lama perjalanan. Angka ini bisa lebih kecil daripada kecepatan sebenarnya karena masih Includes waktu menunggu di pelabuhan. Kecepatan Armada dihitung dari total jarak dibagi total waktu, bukan rata-rata per perjalanan.</p>
        <p class="mt-1 text-xs text-gray-600">Kecepatan harian yang tersimpan bisa berasal dari data lama yang dihitung dari jarak dan waktu, sedangkan data terbaru memakai angka yang dilaporkan kapal. Bila keduanya berbeda, yang dihitung ulang dari jarak dan waktu lebih bisa dipercaya.</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Terpotong di awal</span><strong class="text-xl">{{ $q['clipped_start'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Terpotong di akhir</span><strong class="text-xl">{{ $q['clipped_end'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Arrival di masa depan</span><strong class="text-xl">{{ $q['future_arrival'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Waktu tidak lengkap / tidak urut</span><strong class="text-xl">{{ $q['missing_departure'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Jarak / kecepatan tidak wajar</span><strong class="text-xl">{{ $q['invalid_speed'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Konsumsi sama dengan ROB</span><strong class="text-xl">{{ $q['suspect_rob_copy'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">MFO hampir nol</span><strong class="text-xl">{{ $q['low_mfo'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Konsumsi perlu ditinjau</span><strong class="text-xl">{{ $q['fuel_outlier'] }}</strong></p>
            <p class="rounded border border-gray-200 p-3"><span class="block text-sm text-gray-600">Speed At Sea perlu ditinjau</span><strong class="text-xl">{{ $q['daily_speed'] }}</strong></p>
        </div>
        @if(array_sum($q) > 0)
            @php
                $issueLabels = [
                    'clipped_start' => 'Batas awal', 'clipped_end' => 'Batas akhir',
                    'future_arrival' => 'Arrival masa depan', 'missing_departure' => 'Waktu tidak lengkap',
                    'invalid_speed' => 'Jarak / speed voyage', 'suspect_rob_copy' => 'Konsumsi = ROB',
                    'low_mfo' => 'MFO hampir nol',
                    'fuel_outlier' => 'Konsumsi',
                    'daily_speed' => 'Speed At Sea',
                ];
                $maxIssue = max($q);
            @endphp
            <div class="mt-5 border-t pt-4">
                <h3 class="font-bold">Grafik jenis temuan</h3>
                <p class="mt-1 text-xs text-gray-600">Batang abu-abu adalah batas periode, bukan kesalahan data. Merah adalah catatan yang perlu verifikasi.</p>
                <div class="mt-3 space-y-2">
                    @foreach($issueLabels as $key => $label)
                        <div class="grid grid-cols-[9rem_minmax(0,1fr)_3rem] items-center gap-3 text-sm sm:grid-cols-[13rem_minmax(0,1fr)_3rem]">
                            <span>{{ $label }}</span>
                            <div class="h-5 rounded bg-gray-100"><div class="h-5 rounded {{ str_starts_with($key, 'clipped_') ? 'bg-gray-500' : 'bg-red-700' }}" style="width: {{ 100 * $q[$key] / $maxIssue }}%"></div></div>
                            <strong class="text-right">{{ $q[$key] }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
        <p class="mt-3 text-sm text-gray-600">Voyage terpotong, speed di luar 1–25 knot, dan konsumsi HSD mesin utama ≥10.000 L yang persis sama dengan ROB HSD Arrival dikeluarkan dari ringkasan sampai diverifikasi. MFO ≤100 L untuk voyage ≥100 NM ditandai bila ≥90% dari minimal 20 laporan At Sea kapal mencatat MFO >100 L; ini belum pasti salah dan tetap dihitung. Konsumsi tidak biasa lainnya: L/NM di bawah 0,5× atau di atas 1,75× median minimal 5 voyage kapal pada rute sama; catatan ini juga tetap dihitung. Muatan, cuaca, dan operasi mungkin menjelaskan selisih, tetapi penyebab belum diketahui. Speed At Sea di luar 1–25 knot atau berbeda >2 knot dari ship_speed tersimpan juga ditandai.</p>
        <p class="mt-2 text-sm font-semibold">Cakupan pemeriksaan konsumsi: {{ number_format($analysis['fuel_assessment']['assessed'], 0, ',', '.') }} voyage dapat dibandingkan; {{ number_format($analysis['fuel_assessment']['not_assessed'], 0, ',', '.') }} voyage belum dapat dinilai karena kurang dari 5 pembanding kapal-rute atau median konsumsi nol. “Tidak ditandai” pada kelompok ini bukan berarti normal.</p>
        <details id="anomaly-list" class="mt-4 border-t pt-3">
            <summary class="cursor-pointer text-base font-semibold text-red-700">Lihat seluruh {{ count($analysis['anomalies']) }} catatan dan alasan per voyage</summary>
            @if($analysis['anomalies'])
                <div class="mt-3 max-h-[36rem] overflow-auto"><table class="w-full min-w-[1250px] text-left text-sm">
                    <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-2">ID</th><th class="p-2">Jenis</th><th class="p-2">Sumber</th><th class="p-2">Kapal</th><th class="p-2">Rute / posisi</th><th class="p-2">Departure / tanggal</th><th class="p-2">Arrival</th><th class="p-2 text-right">NM</th><th class="p-2 text-right">Jam</th><th class="p-2 text-right">Knot</th><th class="p-2">Alasan / yang perlu diperiksa</th></tr></thead>
                    <tbody>@foreach($analysis['anomalies'] as $a)
                        <tr class="border-b align-top"><td class="p-2">{{ $a['id'] }}</td><td class="p-2 font-semibold">{{ $a['type'] }}</td><td class="p-2">{{ $a['source'] === 'api' ? 'Server SPIL' : ($a['source'] === 'DB harian' ? 'Laporan harian' : 'Data historis') }}</td><td class="p-2">{{ $a['vessel'] }}</td><td class="p-2">{{ $a['route'] }}</td><td class="p-2">{{ $a['departure'] ?? '—' }}</td><td class="p-2">{{ $a['arrival'] ?? '—' }}</td><td class="p-2 text-right">{{ $a['distance_nm'] === null ? '—' : number_format($a['distance_nm'], 1, ',', '.') }}</td><td class="p-2 text-right">{{ $a['hours'] === null ? '—' : number_format($a['hours'], 1, ',', '.') }}</td><td class="p-2 text-right">{{ $a['speed'] === null ? '—' : number_format($a['speed'], 1, ',', '.') }}</td><td class="p-2">{{ $a['reason'] }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @else
                <p class="mt-2 text-sm text-gray-600">Tidak ada catatan dalam filter ini.</p>
            @endif
        </details>
    </section>

    @if($scope === 'vessel' && ($analysis['latest'] ?? null))
        @if(in_array($analysis['vessel_id'], array_column($analysis['hsd_only'], 'id')))
            <p class="rounded border border-gray-300 bg-gray-50 p-4 text-sm text-gray-700"><strong>Kapal HSD-only.</strong> Jenis kapal ini tidak memakai MFO — konsumsi MFO ≈ 0 L di sini bukan anomali melainkan karakteristik kapal. Penilaian konsumsi memakai total per engine (ME/AE).</p>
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
                    <p class="mt-2 text-sm">Voyage lengkap terakhir: <strong>{{ $last->departure_port }} → {{ $last->destination }}</strong>, tiba {{ \Carbon\Carbon::parse($last->arrival_at)->format('d/m/Y H:i') }}.</p>
                    <p class="mt-2 text-sm">Pemakaian voyage tersebut: <strong>{{ number_format($last->total_mfo, 0, ',', '.') }} L MFO</strong> dan <strong>{{ number_format($last->total_hsd, 0, ',', '.') }} L HSD</strong>.</p>
                @else
                    <p class="mt-2 text-sm text-gray-600">Belum ada voyage lengkap dalam periode ini.</p>
                @endif
                <p class="mt-3 border-t pt-3 text-sm">ROB terakhir tercatat pada {{ $analysis['latest']['rob_date'] ? \Carbon\Carbon::parse($analysis['latest']['rob_date'])->format('d/m/Y H:i') : '—' }}:
                    <strong>MFO {{ $analysis['latest']['rob_mfo'] === null ? '—' : number_format($analysis['latest']['rob_mfo'], 0, ',', '.') . ' L' }}</strong>,
                    <strong>HSD {{ $analysis['latest']['rob_hsd'] === null ? '—' : number_format($analysis['latest']['rob_hsd'], 0, ',', '.') . ' L' }}</strong>.
                </p>
                <p class="mt-1 text-xs text-gray-600">ROB berasal dari Arrival terakhir; bisa lebih lama daripada laporan harian terbaru.</p>
                @if($analysis['latest']['rob_history'])
                    <h3 class="mt-4 font-bold">Riwayat ROB (10 tiba terakhir s.d. akhir periode)</h3>
                    <table class="mt-2 w-full text-left text-sm">
                        <thead class="border-b bg-gray-50"><tr><th class="p-2">Tiba</th><th class="p-2">Tujuan</th><th class="p-2 text-right">MFO (L)</th><th class="p-2 text-right">HSD (L)</th></tr></thead>
                        <tbody>@foreach($analysis['latest']['rob_history'] as $robRow)
                            <tr class="border-b"><td class="p-2">{{ \Carbon\Carbon::parse($robRow->arrival_at)->format('d/m/Y') }}</td><td class="p-2">{{ $robRow->destination }}</td><td class="p-2 text-right">{{ $robRow->rob_mfo === null ? '—' : number_format($robRow->rob_mfo, 0, ',', '.') }}</td><td class="p-2 text-right">{{ $robRow->rob_hsd === null ? '—' : number_format($robRow->rob_hsd, 0, ',', '.') }}</td></tr>
                        @endforeach</tbody>
                    </table>
                    <p class="mt-1 text-xs text-gray-600">ROB = sisa stok saat tiba. Penurunan tajam antar tiba berurutan menandakan pemakaian/bunkering besar; kenaikan menandakan pengisian.</p>
                @endif
            </div>
            <div class="rounded border border-gray-200 bg-white p-5">
                <h2 class="text-lg font-bold">Kapal yang dipilih</h2>
                @if($analysis['ship_spec'])
                    <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-gray-600">Nama</dt><dd class="font-semibold">{{ $analysis['ship_spec']['name'] }}</dd></div>
                        <div><dt class="text-gray-600">Tipe ID</dt><dd class="font-semibold">{{ $analysis['ship_spec']['type'] }}</dd></div>
                        <div><dt class="text-gray-600">Gross tonnage</dt><dd class="font-semibold">{{ number_format($analysis['ship_spec']['gt'], 0, ',', '.') }} GT</dd></div>
                        <div><dt class="text-gray-600">Daya mesin utama</dt><dd class="font-semibold">{{ number_format($analysis['ship_spec']['power_kw'], 0, ',', '.') }} kW</dd></div>
                    </dl>
                @else
                    <p class="mt-2 text-sm text-gray-600">Spesifikasi kapal belum tersedia pada ship-particular.csv.</p>
                @endif
            </div>
        </section>
    @endif

    @if($scope === 'vessel' && $analysis['timeline'])
        @php $t = $analysis['timeline']; @endphp
        <section class="rounded border border-gray-200 bg-white p-5">
            <h2 class="text-lg font-bold">Alur perjalanan</h2>
            <p class="mt-1 text-sm text-gray-600">Total berlayar <strong>{{ number_format($t['at_sea_hours'], 0, ',', '.') }} jam</strong> · total hari laporan In Port <strong>{{ $t['at_port_days'] }} hari</strong>. Segmen tanpa laporan tidak disimpulkan.</p>
            @isset($t['current'])
                <p class="mt-2 rounded border border-gray-200 bg-gray-50 p-3 text-sm"><strong>Lokasi terkini</strong> (per {{ $t['current']['date'] }}): {{ $t['current']['label'] }}{{ $t['current']['ship_speed'] === null ? '' : ' · speed tersimpan '.number_format($t['current']['ship_speed'], 1, ',', '.').' knot' }}.</p>
            @endisset
            <ol class="mt-3 space-y-2">
                @forelse($t['segments'] as $seg)
                    <li class="flex gap-3 text-sm">
                        <span class="mt-1 inline-block h-3 w-3 shrink-0 rounded-full {{ $seg['kind'] === 'sail' ? 'bg-red-700' : ($seg['kind'] === 'port' ? 'bg-gray-400' : 'bg-amber-400') }}"></span>
                        <div>
                            <p class="font-semibold">{{ $seg['kind'] === 'sail' ? 'Berlayar' : ($seg['kind'] === 'port' ? 'Di pelabuhan' : 'Tidak ada laporan') }}: {{ $seg['label'] }}</p>
                            <p class="text-gray-600">{{ $seg['detail'] }}</p>
                            <p class="text-xs text-gray-500">{{ $seg['from'] }} → {{ $seg['to'] }}
                                @if($seg['voyage_id']) · <a href="{{ route('report.analysis.voyage', $seg['voyage_id']) }}" class="font-semibold text-red-700 hover:underline">Buka detail voyage</a>@endif
                            </p>
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-gray-600">Belum ada voyage maupun laporan harian kapal dalam periode ini.</li>
                @endforelse
            </ol>
            @if($t['truncated'])<p class="mt-2 text-xs text-gray-600">Menampilkan 60 segmen terakhir.</p>@endif
        </section>
    @endif

    @if($analysis['daily'] !== null)
        <section class="rounded border border-gray-200 bg-white p-5">
            <h2 class="text-lg font-bold">Laporan kondisi harian</h2>
            <p class="mt-1 text-sm text-gray-600">Ringkasan At Sea dan In Port dalam periode filter. Angka ini merupakan sumber laporan harian dan tidak dijumlahkan dengan angka voyage di atas.</p>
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
            <p class="mt-1 text-sm text-gray-600">Urutan berdasarkan jumlah voyage lengkap. L/NM adalah total MFO dan HSD dibagi total jarak pada rute tersebut.</p>
            <div class="mt-3 max-h-[32rem] overflow-auto"><table class="w-full min-w-[680px] text-left text-sm">
                <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-3">Rute</th><th class="p-3 text-right">Voyage</th><th class="p-3 text-right">Jarak (NM)</th><th class="p-3 text-right">Durasi rata-rata (jam)</th><th class="p-3 text-right">L/NM</th></tr></thead>
                <tbody>@forelse($analysis['by_route'] as $r)
                    <tr class="border-b"><td class="p-3"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis', ['scope' => 'route', 'route_key' => $r['key'], 'start_date' => $analysis['start_date'], 'end_date' => $analysis['end_date']]) }}">{{ $r['origin'] }} → {{ $r['destination'] }}</a></td><td class="p-3 text-right">{{ $r['voyages'] }}</td><td class="p-3 text-right">{{ number_format($r['distance_nm'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($r['duration_hours'] / $r['voyages'], 1, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($r['liters_per_nm'], 1, ',', '.') }}</td></tr>
                @empty<tr><td colspan="5" class="p-4 text-center text-gray-600">Belum ada rute yang memenuhi filter.</td></tr>@endforelse</tbody>
            </table></div>
        </details>
    @endif

    @if($scope !== 'vessel')
        <details class="rounded border border-gray-200 bg-white p-5">
            <summary class="cursor-pointer text-lg font-bold">Buka rincian kapal {{ $scope === 'route' ? 'pada rute ini' : 'dalam armada' }} ({{ count($analysis['by_vessel']) }})</summary>
            <p class="mt-1 text-sm text-gray-600">Konsumsi per NM hanya dapat dibandingkan langsung bila rute, muatan, dan kondisi operasinya sebanding.</p>
            <div class="mt-3 max-h-[32rem] overflow-auto"><table class="w-full min-w-[680px] text-left text-sm">
                <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-3">Kapal</th><th class="p-3 text-right">Voyage</th><th class="p-3 text-right">Jarak (NM)</th><th class="p-3 text-right">MFO (L)</th><th class="p-3 text-right">HSD (L)</th><th class="p-3 text-right">ME (L)</th><th class="p-3 text-right">AE (L)</th><th class="p-3 text-right">L/NM</th>@if($scope === 'route')<th class="p-3">Pola</th>@endif</tr></thead>
                <tbody>@forelse($analysis['by_vessel'] as $v)
                    <tr class="border-b"><td class="p-3"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis', ['scope' => 'vessel', 'vessel_id' => $v['id'], 'start_date' => $analysis['start_date'], 'end_date' => $analysis['end_date']]) }}">{{ $v['name'] }} ({{ $v['id'] }})</a></td><td class="p-3 text-right">{{ $v['voyages'] }}</td><td class="p-3 text-right">{{ number_format($v['distance_nm'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['mfo_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['hsd_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['me_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['ae_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v['liters_per_nm'], 1, ',', '.') }}</td>@if($scope === 'route')<td class="p-3 text-sm">{{ $v['voyages'] >= 5 ? 'Dinilai' : 'Pola belum dinilai (<5 voyage)' }}</td>@endif</tr>
                @empty<tr><td colspan="6" class="p-4 text-center text-gray-600">Belum ada kapal yang memenuhi filter.</td></tr>@endforelse</tbody>
            </table></div>
        </details>
    @endif

    @if($scope === 'vessel' && ($analysis['latest'] ?? null))
        <section class="rounded border border-gray-200 bg-white p-5">
            <h2 class="text-lg font-bold">Perbandingan kapal sebanding</h2>
            <p class="mt-1 text-sm text-gray-600">Hanya kapal dengan tipe sama, GT dan daya mesin dalam ±20%, serta minimal dua voyage pada rute yang sama. L/NM pembanding ditimbang mengikuti jarak kapal terpilih pada tiap rute bersama. Selisih konsumsi merupakan pengamatan, bukan diagnosis kerusakan.</p>
            @if($analysis['similar_ships'])
                <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="border-b bg-gray-50"><tr><th class="p-3">Kapal pembanding</th><th class="p-3 text-right">GT</th><th class="p-3 text-right">kW</th><th class="p-3 text-right">Rute sama</th><th class="p-3 text-right">Voyage pembanding</th><th class="p-3 text-right">Kapal dipilih L/NM</th><th class="p-3 text-right">Pembanding L/NM</th></tr></thead>
                    <tbody>@foreach($analysis['similar_ships'] as $peer)
                        <tr class="border-b"><td class="p-3">{{ $peer['name'] }} ({{ $peer['id'] }})</td><td class="p-3 text-right">{{ number_format($peer['gt'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($peer['power_kw'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ $peer['shared_routes'] }}</td><td class="p-3 text-right">{{ $peer['peer_voyages'] }}</td><td class="p-3 text-right">{{ number_format($peer['selected']['liters_per_nm'], 1, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($peer['peer_liters_per_nm'], 1, ',', '.') }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @else
                <p class="mt-3 text-sm text-gray-600">Belum ada kapal dengan spesifikasi dan histori rute bersama yang cukup untuk dibandingkan.</p>
            @endif
        </section>
    @endif

    <details class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Buka tabel tren bulanan voyage lengkap</summary>
        <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[650px] text-left text-sm">
            <thead class="border-b bg-gray-50"><tr><th class="p-3">Bulan tiba</th><th class="p-3 text-right">Voyage</th><th class="p-3 text-right">Jarak (NM)</th><th class="p-3 text-right">MFO (L)</th><th class="p-3 text-right">HSD (L)</th><th class="p-3 text-right">L/NM</th></tr></thead>
            <tbody>@forelse($analysis['monthly'] as $month)
                <tr class="border-b"><td class="p-3">{{ $month['month'] }}</td><td class="p-3 text-right">{{ $month['voyages'] }}</td><td class="p-3 text-right">{{ number_format($month['distance_nm'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($month['mfo_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($month['hsd_l'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($month['liters_per_nm'], 1, ',', '.') }}</td></tr>
            @empty<tr><td colspan="6" class="p-4 text-center text-gray-600">Belum ada data bulanan.</td></tr>@endforelse</tbody>
        </table></div>
    </details>

    <details class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Buka 50 voyage terbaru dalam pilihan</summary>
        <div class="mt-3 max-h-[32rem] overflow-auto"><table class="w-full min-w-[850px] text-left text-sm">
            <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-3">Tiba</th><th class="p-3">Kapal</th><th class="p-3">Rute</th><th class="p-3 text-right">NM</th><th class="p-3 text-right">Jam</th><th class="p-3 text-right">Knot</th><th class="p-3 text-right">MFO (L)</th><th class="p-3 text-right">HSD (L)</th><th class="p-3 text-right">L/NM</th><th class="p-3">Detail</th></tr></thead>
            <tbody>@forelse($analysis['voyages'] as $v)
                @php $vRate = $v->distance_nm > 0 ? ((float) $v->total_mfo + (float) $v->total_hsd) / $v->distance_nm : null; @endphp
                <tr class="border-b"><td class="p-3">{{ \Carbon\Carbon::parse($v->arrival_at)->format('d/m/Y') }}</td><td class="p-3">{{ $v->vessel_id }}</td><td class="p-3">{{ $v->departure_port }} → {{ $v->destination }}</td><td class="p-3 text-right">{{ number_format($v->distance_nm, 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v->duration_hours, 1, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v->average_speed_knots, 1, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v->total_mfo, 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($v->total_hsd, 0, ',', '.') }}</td><td class="p-3 text-right">{{ $vRate === null ? '—' : number_format($vRate, 1, ',', '.') }}</td><td class="p-3"><a href="{{ route('report.analysis.voyage', $v->id) }}" class="font-semibold text-red-700 hover:underline">Buka</a></td></tr>
            @empty<tr><td colspan="10" class="p-4 text-center text-gray-600">Tidak ada voyage lengkap.</td></tr>@endforelse</tbody>
        </table></div>
        <p class="mt-2 text-xs text-gray-600">Menampilkan hingga 50 voyage terbaru; angka ringkasan menggunakan seluruh voyage yang lolos filter.</p>
    </details>
</div>
<script>
(function () {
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
            if (!hasAny(config.data.datasets[0].data)) return;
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
            options: Object.assign({}, baseOpts, { plugins: { legend: { display: false } } })
        });

        draw('chartSpeedFuel', {
            type: 'bar',
            data: {
                labels: chartData.speed_vs_fuel.labels,
                datasets: [
                    { label: 'Liter per hari laut', data: numList(chartData.speed_vs_fuel.fuel_l), backgroundColor: '#f59e0b' },
                    { type: 'line', label: 'Kecepatan (knot)', data: numList(chartData.speed_vs_fuel.speed),
                        borderColor: '#1d4ed8', backgroundColor: '#1d4ed8', yAxisID: 'y1', tension: .3 }
                ]
            },
            options: Object.assign({}, baseOpts, {
                scales: {
                    y: { beginAtZero: true, grid: grid, title: { display: true, text: 'Liter' } },
                    y1: { position: 'right', beginAtZero: true, grid: { display: false }, title: { display: true, text: 'Knot' } },
                    x: { grid: { display: false } }
                }
            })
        });

        draw('chartPowerBands', {
            type: 'bar',
            data: {
                labels: chartData.power_bands.labels,
                datasets: [{ label: 'L/NM rata-rata', data: numList(chartData.power_bands.median_l_per_nm), backgroundColor: '#0f766e' }]
            },
            options: Object.assign({}, baseOpts, { plugins: { legend: { display: false } } })
        });

        draw('chartFuelPurpose', {
            type: 'doughnut',
            data: {
                labels: chartData.fuel_by_purpose.labels,
                datasets: [{ data: numList(chartData.fuel_by_purpose.values),
                    backgroundColor: ['#1d4ed8', '#f59e0b', '#94a3b8', '#cbd5e1'] }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } }
            }
        });
    }

    // Tombol periode cepat: mengisi tanggal otomatis lalu langsung mengirim.
    var fromInput = document.getElementById('sync-from');
    var toInput = document.getElementById('sync-to');
    document.querySelectorAll('.preset-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            var to = new Date();
            var from = new Date();
            from.setDate(to.getDate() - (parseInt(button.dataset.preset, 10) - 1));
            var iso = function (d) { return d.toISOString().slice(0, 10); };
            fromInput.value = iso(from);
            toInput.value = iso(to);
            if (fromInput.form) fromInput.form.submit();
        });
    });
})();
</script>
@endsection
