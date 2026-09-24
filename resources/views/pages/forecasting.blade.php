@extends('layouts.app')

@section('title', 'Forecast Voyage dan BBM')

@section('content')
@php $monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']; @endphp
<div class="mx-auto max-w-6xl space-y-5 text-gray-800">
    <header class="border-b border-gray-300 pb-4">
        <h1 class="text-2xl font-bold text-gray-900">Forecast Voyage dan BBM</h1>
        <p class="mt-1 text-sm text-gray-600">Dua tingkat analisis: voyage historis untuk kebutuhan rute, dan laporan At Sea untuk konsumsi harian. Semua angka diuji pada periode waktu yang lebih baru.</p>
    </header>

    <section class="rounded border-l-4 border-red-700 bg-white p-5 text-sm" aria-label="Batas penggunaan forecast">
        <h2 class="text-lg font-bold">Sebelum membeli BBM</h2>
        <p class="mt-2">Periksa ROB aktual, kebutuhan cadangan, rute dan jarak final, jadwal pelabuhan, serta kondisi cuaca. Basis data belum menyimpan cuaca, gelombang, arus, muatan, dan draft secara konsisten; model tidak menghitung pengaruhnya. Data At Sea baru mencakup sekitar satu tahun, sehingga efek musim belum teruji lintas tahun. Angka di bawah bukan perintah pembelian otomatis.</p>
    </section>

    @if(session('success'))<p class="rounded border border-gray-300 bg-white p-3 text-sm">{{ session('success') }}</p>@endif
    @if($error || $errors->any())<p class="rounded border border-red-300 bg-white p-3 text-sm text-red-700">{{ $error ?: $errors->first() }}</p>@endif

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded border border-gray-200 bg-white p-5">
            <h2 class="text-lg font-bold">Perkiraan satu voyage</h2>
            <p class="mt-1 text-sm text-gray-600">Isi kapal, rute, jarak, dan ROB terverifikasi. Durasi memakai median jam/NM dari kapal+rute, kapal, atau armada. MFO dan HSD memakai CatBoost dengan kapal, pelabuhan asal/tujuan, dan jarak; tidak menganggap bulan sebagai efek musim.</p>
            <form method="POST" action="{{ route('forecast.index') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf
                <label class="block text-sm font-semibold">Kapal
                    <select name="vessel_id" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                        <option value="">Pilih kapal</option>
                        @foreach($vessels as $vessel)<option value="{{ $vessel }}" @selected(old('vessel_id') === $vessel)>{{ $vessel }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-sm font-semibold">Jarak (NM)
                    <input type="number" name="distance_nm" step="0.1" min="0.1" max="20000" value="{{ old('distance_nm') }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">Speed rencana (knot)
                    <input type="number" name="planned_speed" step="0.1" min="6" max="20" value="{{ old('planned_speed', 11) }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">Bulan rencana
                    <select name="planned_month" class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                        @foreach($monthNames as $number => $name)<option value="{{ $number }}" @selected((int) old('planned_month', request('planned_month', now()->month)) === $number)>{{ $name }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-sm font-semibold">Pelabuhan asal
                    <input name="departure_port" list="departure-ports" value="{{ old('departure_port') }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">Pelabuhan tujuan
                    <input name="destination" list="destination-ports" value="{{ old('destination') }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">ROB MFO (L)
                    <input type="number" name="rob_mfo" step="1" min="0" value="{{ old('rob_mfo') }}" class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">ROB HSD (L)
                    <input type="number" name="rob_hsd" step="1" min="0" value="{{ old('rob_hsd') }}" class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <div class="sm:col-span-2"><button class="rounded bg-red-700 px-5 py-2 text-base font-semibold text-white hover:bg-red-800">Hitung forecast</button></div>
            </form>
            <datalist id="departure-ports">@foreach($routes->pluck('departure_port')->unique() as $port)<option value="{{ $port }}">@endforeach</datalist>
            <datalist id="destination-ports">@foreach($routes->pluck('destination')->unique() as $port)<option value="{{ $port }}">@endforeach</datalist>

            @if($prediction)
                <div class="mt-5 border-t pt-4">
                    <h3 class="font-bold">Hasil voyage</h3>
                    <p class="mt-1 text-sm text-gray-600">Basis durasi: <strong>{{ $prediction['basis'] }}</strong> dari {{ $prediction['basis_samples'] }} voyage historis. Konsumsi MFO/HSD diprediksi oleh model terpisah; semua hasil dibandingkan dengan voyage pada periode uji yang lebih baru.</p>
                    @if($prediction['distance_warning'])<p class="mt-2 rounded border border-red-300 p-3 text-red-700">Jarak yang dimasukkan berbeda lebih dari 30% dari jarak tipikal rute ini ({{ number_format($prediction['typical_distance_nm'], 0, ',', '.') }} NM). Periksa rute dan jarak sebelum memakai hasil.</p>@endif
                    @if(!$prediction['purchase_ready'])
                        <p class="mt-3 rounded border border-red-300 bg-red-50 p-3 font-semibold text-red-800">Belum layak sebagai dasar pembelian otomatis. Galat validasi voyage masih tinggi; angka P90 dan kekurangan ROB di bawah hanya skenario untuk ditinjau manual.</p>
                    @endif
                    <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[450px] text-left text-sm">
                        <thead class="border-b bg-gray-50"><tr><th class="p-3">Parameter</th><th class="p-3 text-right">P10</th><th class="p-3 text-right">P50</th><th class="p-3 text-right">P90</th></tr></thead>
                        <tbody>
                            <tr class="border-b"><td class="p-3">Durasi (jam)</td><td class="p-3 text-right">{{ number_format($prediction['duration_hours']['p10'], 1, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($prediction['duration_hours']['p50'], 1, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($prediction['duration_hours']['p90'], 1, ',', '.') }}</td></tr>
                            <tr class="border-b"><td class="p-3">MFO (L)</td><td class="p-3 text-right">{{ number_format($prediction['total_mfo']['p10'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($prediction['total_mfo']['p50'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($prediction['total_mfo']['p90'], 0, ',', '.') }}</td></tr>
                            <tr class="border-b"><td class="p-3">HSD (L)</td><td class="p-3 text-right">{{ number_format($prediction['total_hsd']['p10'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($prediction['total_hsd']['p50'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($prediction['total_hsd']['p90'], 0, ',', '.') }}</td></tr>
                        </tbody>
                    </table></div>
                    @if(($prediction['engine_reference']['samples'] ?? 0) > 0)
                        @php $ref = $prediction['engine_reference']; @endphp
                        <p class="mt-3 text-sm text-gray-600"><strong>Acuan historis per engine</strong> — rata-rata per voyage dari {{ $ref['samples'] }} voyage kapal-rute ini (maks 200 terbaru, tanpa arrival masa depan; bukan prediksi): ME {{ number_format($ref['me'], 0, ',', '.') }} L · AE {{ number_format($ref['ae'], 0, ',', '.') }} L · boiler+genset {{ number_format($ref['other'], 0, ',', '.') }} L. ME = mesin induk, AE = mesin bantu.</p>
                    @endif
                    @php $validation = $prediction['metadata']; @endphp
                    <div class="mt-4 rounded bg-gray-50 p-3 text-sm">
                        <p class="font-semibold">Bukti validasi pada {{ $validation['validation_rows'] }} voyage berikutnya ({{ $validation['validated_from'] }} sampai {{ substr($validation['validated_until'], 0, 10) }})</p>
                        <p class="mt-1">Galat total relatif / WAPE: MFO <strong>{{ number_format($validation['metrics']['total_mfo']['wape'], 1, ',', '.') }}%</strong>, HSD <strong>{{ number_format($validation['metrics']['total_hsd']['wape'], 1, ',', '.') }}%</strong>, durasi <strong>{{ number_format($validation['metrics']['duration_hours']['wape'], 1, ',', '.') }}%</strong>.</p>
                        <p class="mt-1">Rentang P10–P90 memuat aktual pada {{ number_format($validation['metrics']['total_mfo']['p10_p90_coverage'], 1, ',', '.') }}% kasus MFO dan {{ number_format($validation['metrics']['total_hsd']['p10_p90_coverage'], 1, ',', '.') }}% kasus HSD; ini pengamatan historis, bukan jaminan voyage berikutnya.</p>
                        <p class="mt-1">Batas atas P90 mencakup konsumsi aktual pada {{ number_format($validation['metrics']['total_mfo']['p90_upper_coverage'] ?? 0, 1, ',', '.') }}% kasus MFO dan {{ number_format($validation['metrics']['total_hsd']['p90_upper_coverage'] ?? 0, 1, ',', '.') }}% kasus HSD di periode uji.</p>
                        @if($prediction['vessel_validation'] ?? null)
                            <p class="mt-1">Khusus kapal {{ $prediction['vessel_id'] }} ({{ $prediction['vessel_validation']['validation_rows'] }} voyage uji): WAPE MFO {{ $prediction['vessel_validation']['mfo_wape'] === null ? 'tidak terukur' : number_format($prediction['vessel_validation']['mfo_wape'], 1, ',', '.') . '%' }}, HSD {{ $prediction['vessel_validation']['hsd_wape'] === null ? 'tidak terukur' : number_format($prediction['vessel_validation']['hsd_wape'], 1, ',', '.') . '%' }}.</p>
                        @else
                            <p class="mt-1">Kapal ini belum memiliki minimal 5 voyage pada periode uji untuk menghitung galat spesifiknya.</p>
                        @endif
                        <p class="mt-1">Sumber voyage latih:
                            @foreach(($validation['source_counts'] ?? []) as $source => $count) {{ strtoupper($source) }} {{ number_format($count, 0, ',', '.') }}{{ $loop->last ? '.' : ';' }} @endforeach
                            @if(($validation['validation_source_counts']['api'] ?? 0) < 30) Model belum tervalidasi pada data voyage API yang memadai.@endif
                        </p>
                    </div>
                    @if($prediction['sea_crosscheck'])
                        @php $crosscheck = $prediction['sea_crosscheck']; @endphp
                        <div class="mt-4 rounded border border-gray-300 p-4 text-sm">
                            <h4 class="font-bold">Pemeriksaan silang dari laporan At Sea</h4>
                            <p class="mt-1">Untuk rencana bulan {{ $monthNames[$crosscheck['planned_month']] }} pada speed {{ number_format($crosscheck['planned_speed'], 1, ',', '.') }} knot, perkiraan waktu layar murni {{ number_format($crosscheck['sea_hours'], 1, ',', '.') }} jam. Model harian yang diskalakan dari laporan 24 jam memperkirakan MFO <strong>{{ number_format($crosscheck['mfo_p50'], 0, ',', '.') }} L</strong> dan HSD <strong>{{ number_format($crosscheck['hsd_p50'], 0, ',', '.') }} L</strong> (nilai tengah).</p>
                            @if($crosscheck['mfo_p50'] > 0 && $prediction['total_mfo']['p50'] > 0)
                                @php $differenceRatio = max($crosscheck['mfo_p50'], $prediction['total_mfo']['p50']) / min($crosscheck['mfo_p50'], $prediction['total_mfo']['p50']); @endphp
                                @if($differenceRatio >= 1.5)<p class="mt-2 font-semibold text-red-700">Dua sumber berbeda {{ number_format($differenceRatio, 1, ',', '.') }}× untuk MFO. Periksa definisi konsumsi dan sumber laporan sebelum memakai angka pembelian.</p>@endif
                            @endif
                            @if($crosscheck['hsd_p50'] > 0 && $prediction['total_hsd']['p50'] > 0)
                                @php $hsdDifference = max($crosscheck['hsd_p50'], $prediction['total_hsd']['p50']) / min($crosscheck['hsd_p50'], $prediction['total_hsd']['p50']); @endphp
                                @if($hsdDifference >= 1.5)<p class="mt-2 font-semibold text-red-700">Dua sumber berbeda {{ number_format($hsdDifference, 1, ',', '.') }}× untuk HSD. Verifikasi komponen konsumsi HSD sebelum membeli.</p>@endif
                            @endif
                            <p class="mt-2 text-xs text-gray-600">Bulan hanya dipakai pada pemeriksaan silang MFO, bukan median voyage; data belum membuktikan efek musim. Ini hanya konsumsi At Sea, bukan total voyage; tidak mencakup manuver, pelabuhan, atau cadangan. Penskalaan hari belum divalidasi terhadap konsumsi voyage aktual. Jangan jumlahkan dua estimasi ini.</p>
                        </div>
                    @else
                        <p class="mt-3 text-sm text-gray-600">Pemeriksaan silang At Sea tidak tersedia untuk kapal ini.</p>
                    @endif
                    @if($prediction['additional_mfo_p90'] !== null || $prediction['additional_hsd_p90'] !== null)
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            @if($prediction['additional_mfo_p90'] !== null)<p class="rounded border border-gray-200 p-3">Kekurangan ROB terhadap skenario P90 MFO<br><strong class="text-xl">{{ number_format($prediction['additional_mfo_p90'], 0, ',', '.') }} L</strong></p>@endif
                            @if($prediction['additional_hsd_p90'] !== null)<p class="rounded border border-gray-200 p-3">Kekurangan ROB terhadap skenario P90 HSD<br><strong class="text-xl">{{ number_format($prediction['additional_hsd_p90'], 0, ',', '.') }} L</strong></p>@endif
                        </div>
                    @else
                        <p class="mt-3 text-sm text-gray-600">ROB belum diisi; kekurangan terhadap skenario P90 belum dapat dihitung. Kosong tidak dianggap 0 L.</p>
                    @endif
                    <p class="mt-2 text-xs text-gray-600">P50 durasi berasal dari median historis; P50 BBM berasal dari CatBoost. P10/P90 memakai galat per NM pada periode kalibrasi terpisah. Bila ROB diisi, kekurangan dihitung dari P90 dikurangi ROB tersebut, dibulatkan ke 1.000 L; tidak mencakup cadangan operasional.</p>
                </div>
            @endif
        </section>

        <section class="rounded border border-gray-200 bg-white p-5">
            <h2 class="text-lg font-bold">Perkiraan laporan harian At Sea</h2>
            <p class="mt-1 text-sm text-gray-600">Rentang 6–20 knot dan 5–48 jam mengikuti cakupan data latih. Model memakai kapal, speed, jarak, dan waktu; bulan kalender dipakai hanya untuk MFO setelah uji perbandingan fitur, belum membuktikan efek musim.</p>
            <form method="POST" action="{{ route('forecast.index') }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="form" value="daily">
                <label class="block text-sm font-semibold">Kapal
                    <select name="vessel_id" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                        <option value="">Pilih kapal</option>
                        @foreach($vessels as $vessel)<option value="{{ $vessel }}" @selected(old('vessel_id') === $vessel)>{{ $vessel }}</option>@endforeach
                    </select>
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-semibold">Kecepatan (knot)
                        <input type="number" name="ship_speed" step="0.1" min="6" max="20" value="{{ old('ship_speed', 11) }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                    </label>
                    <label class="block text-sm font-semibold">Lama layar (jam)
                        <input type="number" name="steam_time" step="0.1" min="5" max="48" value="{{ old('steam_time', 24) }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                    </label>
                    <label class="block text-sm font-semibold">Bulan rencana
                        <select name="planned_month" class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
                            @foreach($monthNames as $number => $name)<option value="{{ $number }}" @selected((int) old('planned_month', request('planned_month', now()->month)) === $number)>{{ $name }}</option>@endforeach
                        </select>
                    </label>
                </div>
                <button class="rounded bg-red-700 px-5 py-2 text-base font-semibold text-white hover:bg-red-800">Hitung konsumsi harian</button>
            </form>
            @if($dailyPrediction)
                <div class="mt-5 border-t pt-4">
                    <h3 class="font-bold">Hasil harian</h3>
                    <p class="mt-1 text-sm text-gray-600">Rencana bulan {{ $monthNames[$dailyPrediction['planned_month']] }}. Bulan dipakai model MFO saja dan belum membuktikan efek musim.</p>
                    <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm">
                        <thead class="border-b bg-gray-50"><tr><th class="p-3">BBM</th><th class="p-3 text-right">P50 (L)</th><th class="p-3 text-right">P90 (L)</th></tr></thead>
                        <tbody>
                            <tr class="border-b"><td class="p-3">MFO</td><td class="p-3 text-right">{{ number_format($dailyPrediction['mfo']['p50'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($dailyPrediction['mfo']['p90'], 0, ',', '.') }}</td></tr>
                            <tr class="border-b"><td class="p-3">HSD</td><td class="p-3 text-right">{{ number_format($dailyPrediction['hsd']['p50'], 0, ',', '.') }}</td><td class="p-3 text-right">{{ number_format($dailyPrediction['hsd']['p90'], 0, ',', '.') }}</td></tr>
                        </tbody>
                    </table></div>
                    @if(isset($dailyPrediction['metadata']))
                        @php $dailyValidation = $dailyPrediction['metadata']; @endphp
                        <p class="mt-3 text-sm text-gray-600">Uji pada periode berikutnya: WAPE MFO {{ number_format($dailyValidation['metrics']['mfo']['wape'], 1, ',', '.') }}% ({{ $dailyValidation['metrics']['mfo']['validation_rows'] }} laporan &gt;100 L), HSD {{ number_format($dailyValidation['metrics']['hsd']['wape'], 1, ',', '.') }}% ({{ $dailyValidation['metrics']['hsd']['validation_rows'] }} laporan &gt;10 L). Batas P90 mencakup aktual MFO {{ number_format($dailyValidation['metrics']['mfo']['p90_upper_coverage'] ?? 0, 1, ',', '.') }}% dan HSD {{ number_format($dailyValidation['metrics']['hsd']['p90_upper_coverage'] ?? 0, 1, ',', '.') }}%. Laporan nol/kecil belum tercakup oleh metrik tersebut; angka ini belum cukup untuk pembelian otomatis, khususnya HSD.</p>
                        <p class="mt-2 text-sm text-gray-600">Seluruh {{ $dailyValidation['metrics']['mfo']['all_validation_rows'] }} laporan, termasuk {{ $dailyValidation['metrics']['mfo']['small_or_zero_rows'] }} MFO dan {{ $dailyValidation['metrics']['hsd']['small_or_zero_rows'] }} HSD nol/kecil: WAPE MFO {{ number_format($dailyValidation['metrics']['mfo']['all_wape'], 1, ',', '.') }}%, HSD {{ number_format($dailyValidation['metrics']['hsd']['all_wape'], 1, ',', '.') }}%. Cakupan batas atas P90 pada semua laporan: MFO {{ number_format($dailyValidation['metrics']['mfo']['all_p90_upper_coverage'], 1, ',', '.') }}%, HSD {{ number_format($dailyValidation['metrics']['hsd']['all_p90_upper_coverage'], 1, ',', '.') }}%. Ini belum cukup sebagai dasar pembelian otomatis.</p>
                    @endif
                </div>
            @endif
        </section>
    </div>

    @can('admin-access')
        <details class="rounded border border-gray-200 bg-white p-5">
            <summary class="cursor-pointer font-semibold">Pemeliharaan model (admin)</summary>
            <p class="mt-2 text-sm text-gray-600">Latih ulang kedua model setelah data voyage dan At Sea terbaru masuk ke database.</p>
            <div class="mt-3 flex flex-wrap gap-3">
                <form method="POST" action="{{ route('forecast.train') }}">@csrf<button class="rounded border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Latih ulang dan validasi model</button></form>
            </div>
        </details>
    @endcan
</div>
@endsection
