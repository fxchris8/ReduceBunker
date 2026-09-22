@extends('layouts.app')

@section('title', 'Voyage Forecast')

@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Voyage & Fuel Forecast</h1>
            <p class="text-sm text-gray-600">Estimasi P10/P50/P90 berdasarkan histori voyage; P90 dipakai untuk rekomendasi pembelian yang konservatif.</p>
        </div>
        @can('admin-access')
        <div class="flex gap-2">
            <form method="POST" action="{{ route('forecast.train') }}">
                @csrf
                <button class="rounded bg-gray-800 px-4 py-2 text-white hover:bg-gray-700">Latih ulang model</button>
            </form>
            <form method="POST" action="{{ route('forecast.train') }}">
                @csrf
                <input type="hidden" name="scope" value="daily">
                <button class="rounded bg-gray-800 px-4 py-2 text-white hover:bg-gray-700">Latih model harian</button>
            </form>
        </div>
        @endcan
    </div>

    @if(session('success'))
        <div class="rounded bg-green-100 p-3 text-green-800">{{ session('success') }}</div>
    @endif
    @if($error || $errors->any())
        <div class="rounded bg-red-100 p-3 text-red-800">{{ $error ?: $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('forecast.index') }}" class="grid gap-4 rounded bg-white p-6 shadow md:grid-cols-3">
        @csrf
        <label class="text-sm font-medium">Kapal
            <select name="vessel_id" required class="mt-1 w-full rounded border p-2">
                <option value="">Pilih kapal</option>
                @foreach($vessels as $vessel)
                    <option @selected(old('vessel_id') === $vessel)>{{ $vessel }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-medium">Pelabuhan asal
            <input name="departure_port" value="{{ old('departure_port') }}" required class="mt-1 w-full rounded border p-2" list="departure-list">
        </label>
        <label class="text-sm font-medium">Pelabuhan tujuan
            <input name="destination" value="{{ old('destination') }}" required class="mt-1 w-full rounded border p-2" list="destination-list">
        </label>
        <label class="text-sm font-medium">Jarak (NM)
            <input type="number" step="0.01" min="0.01" name="distance_nm" value="{{ old('distance_nm') }}" required class="mt-1 w-full rounded border p-2">
        </label>
        <label class="text-sm font-medium">ROB MFO saat ini
            <input type="number" step="0.01" min="0" name="rob_mfo" value="{{ old('rob_mfo', 0) }}" class="mt-1 w-full rounded border p-2">
        </label>
        <label class="text-sm font-medium">ROB HSD saat ini
            <input type="number" step="0.01" min="0" name="rob_hsd" value="{{ old('rob_hsd', 0) }}" class="mt-1 w-full rounded border p-2">
        </label>
        <div class="md:col-span-3">
            <button class="rounded bg-red-600 px-5 py-2 text-white hover:bg-red-700">Hitung forecast</button>
        </div>
    </form>

    <datalist id="departure-list">@foreach($routes->pluck('departure_port')->unique() as $port)<option value="{{ $port }}">@endforeach</datalist>
    <datalist id="destination-list">@foreach($routes->pluck('destination')->unique() as $port)<option value="{{ $port }}">@endforeach</datalist>

    @if($prediction)
    <div class="overflow-hidden rounded bg-white shadow">
        <div class="border-b p-4 font-semibold">Hasil ({{ $prediction['route_samples'] }} sampel rute-kapal persis)</div>
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-50"><tr><th class="p-3">Target</th><th>P10</th><th>P50</th><th>P90</th></tr></thead>
            <tbody>
                <tr class="border-t"><td class="p-3">Durasi (jam)</td><td>{{ $prediction['duration_hours']['p10'] }}</td><td>{{ $prediction['duration_hours']['p50'] }}</td><td>{{ $prediction['duration_hours']['p90'] }}</td></tr>
                <tr class="border-t"><td class="p-3">MFO</td><td>{{ $prediction['total_mfo']['p10'] }}</td><td>{{ $prediction['total_mfo']['p50'] }}</td><td>{{ $prediction['total_mfo']['p90'] }}</td></tr>
                <tr class="border-t"><td class="p-3">HSD</td><td>{{ $prediction['total_hsd']['p10'] }}</td><td>{{ $prediction['total_hsd']['p50'] }}</td><td>{{ $prediction['total_hsd']['p90'] }}</td></tr>
            </tbody>
        </table>
        <div class="grid gap-3 bg-blue-50 p-4 md:grid-cols-2">
            <p><strong>Rekomendasi pembelian MFO:</strong> {{ number_format($prediction['recommended_mfo'], 0, ',', '.') }}</p>
            <p><strong>Rekomendasi pembelian HSD:</strong> {{ number_format($prediction['recommended_hsd'], 0, ',', '.') }}</p>
        </div>
    </div>
    @endif

    <div class="overflow-hidden rounded bg-white shadow">
        <div class="border-b p-4 font-semibold">100 rute dengan histori terbanyak</div>
        <div class="max-h-96 overflow-auto"><table class="w-full text-left text-sm">
            <thead class="sticky top-0 bg-gray-50"><tr><th class="p-3">Asal</th><th>Tujuan</th><th>Rata-rata NM</th><th>Sampel</th></tr></thead>
            <tbody>@foreach($routes as $route)<tr class="border-t"><td class="p-3">{{ $route->departure_port }}</td><td>{{ $route->destination }}</td><td>{{ $route->distance_nm }}</td><td>{{ $route->samples }}</td></tr>@endforeach</tbody>
        </table></div>
    </div>

    <form method="POST" action="{{ route('forecast.index') }}" class="grid gap-4 rounded bg-white p-6 shadow md:grid-cols-3">
        @csrf
        <input type="hidden" name="form" value="daily">
        <div class="md:col-span-3 font-semibold">Prediksi harian (per report at-sea, berbasis speed kapal)</div>
        <label class="text-sm font-medium">Kapal
            <select name="vessel_id" required class="mt-1 w-full rounded border p-2">
                <option value="">Pilih kapal</option>
                @foreach($vessels as $vessel)
                    <option @selected(old('vessel_id') === $vessel)>{{ $vessel }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-medium">Speed (knot)
            <input type="number" step="0.1" min="1" max="40" name="ship_speed" value="{{ old('ship_speed') }}" required class="mt-1 w-full rounded border p-2">
        </label>
        <label class="text-sm font-medium">Steam time (jam)
            <input type="number" step="0.1" min="0.1" max="48" name="steam_time" value="{{ old('steam_time') }}" required class="mt-1 w-full rounded border p-2">
        </label>
        <div class="md:col-span-3">
            <button class="rounded bg-red-600 px-5 py-2 text-white hover:bg-red-700">Hitung harian</button>
        </div>
    </form>

    @if($dailyPrediction)
    <div class="overflow-hidden rounded bg-white shadow">
        <div class="border-b p-4 font-semibold">Hasil harian</div>
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-50"><tr><th class="p-3">Target</th><th>P10</th><th>P50</th><th>P90</th></tr></thead>
            <tbody>
                <tr class="border-t"><td class="p-3">MFO harian</td><td>{{ $dailyPrediction['mfo']['p10'] }}</td><td>{{ $dailyPrediction['mfo']['p50'] }}</td><td>{{ $dailyPrediction['mfo']['p90'] }}</td></tr>
                <tr class="border-t"><td class="p-3">HSD harian</td><td>{{ $dailyPrediction['hsd']['p10'] }}</td><td>{{ $dailyPrediction['hsd']['p50'] }}</td><td>{{ $dailyPrediction['hsd']['p90'] }}</td></tr>
            </tbody>
        </table>
    </div>
    @endif

    <div class="overflow-hidden rounded bg-white shadow">
        <div class="border-b p-4 font-semibold">Analisis report: 15 kapal dengan konsumsi at-sea terbesar</div>
        <div class="max-h-96 overflow-auto"><table class="w-full text-left text-sm">
            <thead class="sticky top-0 bg-gray-50"><tr><th class="p-3">Kapal</th><th class="p-3">Voyage</th><th class="p-3">Hari sea</th><th class="p-3">Hari port</th><th class="p-3">MFO sea</th><th class="p-3">HSD sea</th><th class="p-3">Rata-rata knot</th></tr></thead>
            <tbody>@foreach($reportAnalysis as $row)<tr class="border-t"><td class="p-3">{{ $row->vessel_id }}</td><td>{{ $voyageCounts[$row->vessel_id] ?? 0 }}</td><td>{{ $row->sea_days }}</td><td>{{ $row->port_days }}</td><td>{{ number_format($row->sea_mfo, 0, ',', '.') }}</td><td>{{ number_format($row->sea_hsd, 0, ',', '.') }}</td><td>{{ $row->avg_speed ?? '-' }}</td></tr>@endforeach</tbody>
        </table></div>
    </div>
</div>
@endsection
