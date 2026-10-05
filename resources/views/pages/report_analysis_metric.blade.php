@extends('layouts.app')
@section('title', 'Rincian Angka Maritim')
@section('content')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<div id="maritime-analysis" class="mx-auto max-w-7xl rounded border border-gray-200 bg-white p-5 text-gray-800">
    <a href="{{ route('report.analysis', request()->only('scope', 'vessel_id', 'route_key', 'start_date', 'end_date')) }}" class="mb-4 inline-block text-sm font-semibold text-red-700 underline">Kembali ke analisis</a>
    @include('pages.partials.maritime_metric')
</div>
<script>
document.querySelectorAll('[data-stat-chart]').forEach(function (canvas) {
    if (!window.Chart) return;
    var stats = JSON.parse(canvas.dataset.statChart);
    new Chart(canvas.getContext('2d'), {
        type: 'bar', data: {labels: stats.labels, datasets: [{label: 'Jumlah perjalanan', data: stats.counts, backgroundColor: '#b91c1c'}]},
        options: {responsive: true, maintainAspectRatio: false, plugins: {legend: {display: false}}, scales: {y: {beginAtZero: true, ticks: {precision: 0}}, x: {title: {display: true, text: stats.unit}}}}
    });
});
</script>
@include('pages.partials.maritime_page_styles')
@endsection
