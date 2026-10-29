@php
    $s = $assessment['summary'];
    $rules = $assessment['rules'];
    $names = array_column($analysis['vessels'], 'name', 'id');
    $query = array_filter($resumeFilters, fn ($value) => $value !== null);
    $int = static fn ($value) => number_format($value, 0, ',', '.');
    $top = static fn (array $vessels) => implode(', ', array_map(fn ($vessel, $count) => $vessel.' ('.$count.')',
        array_keys(array_slice($vessels, 0, 5, true)), array_slice($vessels, 0, 5, true)))
        .(count($vessels) > 5 ? ', dan '.(count($vessels) - 5).' kapal lain' : '');
    // Jenis anomali dikelompokkan menurut akibatnya pada hitungan, lalu dari kejadian terbanyak; batang membandingkan dengan jenis terbanyak.
    $byCode = collect($s['by_code'])->sortByDesc('findings')->all();
    $groupNames = ['dibetulkan' => 'Dibetulkan otomatis', 'tidak_dipakai' => 'Tidak dipakai di hitungan',
        'speed' => 'Hanya speed yang tidak dipakai', 'catatan' => 'Catatan saja (tetap dihitung)'];
    $byGroup = collect($byCode)->groupBy(fn ($found, $code) => $rules[$code]['group'], true);
    $mostFindings = max([1, ...array_column($s['by_code'], 'findings')]);
@endphp
<section id="uncounted-title" class="rounded border border-gray-200 bg-white p-5" aria-labelledby="resume-title">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="resume-title" class="text-lg font-bold">Resume anomali laporan At Sea</h2>
        <a class="rounded bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800" href="{{ route('report.analysis.checks.export', $query) }}">Unduh Excel</a>
    </div>
    <p class="mt-2 text-sm text-gray-700">
        <strong>{{ $int($s['rows_with_finding']) }}</strong> dari {{ $int($s['rows_scanned']) }} laporan At Sea punya catatan, dari <strong>{{ $int($s['vessels_affected']) }}</strong> kapal.
        Catatan dikelompokkan menurut akibatnya pada hitungan. Setiap laporan tetap dihitung satu hari di laut, dan angka aslinya tidak diubah.
    </p>

    @if($s['by_code'] === [])
        <p class="mt-4 text-sm text-gray-600">Aturan pemeriksaan saat ini tidak menemukan anomali pada pilihan ini.</p>
    @else
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b bg-gray-50"><tr><th class="p-2">Jenis anomali</th><th class="p-2">Artinya untuk hitungan</th><th class="p-2 text-right">Kejadian</th><th class="p-2 text-right">Laporan terkait</th><th class="p-2 text-right">Kapal</th><th class="p-2">Kapal terbanyak (jumlah laporan)</th></tr></thead>
                @foreach($groupNames as $group => $groupName)
                    @continue(! isset($byGroup[$group]))
                    <tbody data-anomaly-group="{{ $group }}">
                        <tr><th colspan="6" scope="colgroup" class="border-b border-gray-300 px-2 pb-1.5 pt-4 text-left text-sm font-semibold text-gray-900">{{ $groupName }}</th></tr>
                        @foreach($byGroup[$group] as $code => $found)
                            <tr class="border-b align-top" data-anomaly-type="{{ $code }}" data-findings="{{ $found['findings'] }}" data-reports="{{ $found['reports'] }}" data-vessels="{{ count($found['vessels']) }}">
                                <td class="p-2"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.checks', ['finding_code' => $code] + $query) }}#daftar-temuan">{{ $rules[$code]['label'] }}</a>
                                    <details class="mt-1 text-xs text-gray-600"><summary class="cursor-pointer">Arti dan perlakuan</summary><p class="mt-1">{{ $rules[$code]['meaning'] }}</p><p class="mt-1"><strong>Perlakuan:</strong> {{ $rules[$code]['treatment'] }}</p></details></td>
                                <td class="p-2 text-gray-700">{{ $rules[$code]['effect'] }}</td>
                                <td class="p-2"><div class="flex items-center justify-end gap-2"><span aria-hidden="true" class="inline-block h-2 w-20 rounded-sm bg-gray-100"><span class="block h-2 rounded-sm bg-[#2a78d6]" data-bar="{{ round(100 * $found['findings'] / $mostFindings) }}" style="width: {{ round(100 * $found['findings'] / $mostFindings) }}%"></span></span><span class="w-12 text-right font-semibold tabular-nums">{{ $int($found['findings']) }}</span></div></td>
                                <td class="p-2 text-right">{{ $int($found['reports']) }}</td>
                                <td class="p-2 text-right">{{ count($found['vessels']) }}</td>
                                <td class="p-2">{{ $top($found['vessels']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
        <p class="mt-2 text-xs leading-relaxed text-gray-600">
            Kecepatan memakai {{ $int($s['speed_used']) }} laporan, dan {{ $int($s['speed_held']) }} laporan tidak dipakai. Satu kejadian bisa melibatkan beberapa laporan. Semua batas angka masih aturan pemeriksaan sementara.
        </p>

        <details class="mt-3 text-sm">
            <summary class="cursor-pointer font-semibold">Rincian per kapal ({{ count($s['by_vessel']) }} kapal)</summary>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b bg-gray-50"><tr><th class="p-2">Kapal</th><th class="p-2 text-right">Laporan At Sea</th><th class="p-2 text-right">Bercatatan</th>
                        @foreach($byCode as $code => $found)<th class="p-2 text-right">{{ $rules[$code]['short'] }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                        @foreach($s['by_vessel'] as $vessel => $group)
                            <tr class="border-b" data-vessel-summary="{{ $vessel }}" data-reports="{{ $group['reports'] }}" data-flagged="{{ $group['flagged'] }}">
                                <td class="p-2"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vessel] + $query) }}">{{ $names[$vessel] ?? $vessel }}</a> <span class="text-gray-500">({{ $vessel }})</span>@unless(isset($masterVessels[$vessel]))<span class="block text-xs text-gray-500">belum ada di daftar kapal</span>@endunless</td>
                                <td class="p-2 text-right">{{ $int($group['reports']) }}</td>
                                <td class="p-2 text-right font-semibold">{{ $int($group['flagged']) }}</td>
                                @foreach($byCode as $code => $found)<td class="p-2 text-right">{{ $group['codes'][$code] ?? '' }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    <h3 id="daftar-temuan" class="mt-5 font-bold">Daftar temuan{{ $resumeFilters['finding_code'] ? ' · '.$rules[$resumeFilters['finding_code']]['label'] : '' }} ({{ $int($findings->total()) }})</h3>
    <div class="mt-3 space-y-2">
        @foreach($findings as $finding)
            <details class="rounded border p-3" data-finding-code="{{ $finding['code'] }}" data-finding-id="{{ $finding['id'] }}">
                <summary class="cursor-pointer text-sm"><strong>{{ $finding['vessel_id'] }} · {{ $finding['date'] }}</strong> · {{ $rules[$finding['code']]['label'] }}</summary>
                <p class="mt-2 text-sm text-gray-700">{{ $finding['message'] }}</p>
                <div class="mt-3 overflow-x-auto"><table class="min-w-full text-xs"><thead><tr class="border-b text-left"><th class="p-2">Laporan</th><th class="p-2">Rute tertulis</th><th class="p-2 text-right">Jam</th><th class="p-2 text-right">NM</th><th class="p-2 text-right">Speed tertulis</th><th class="p-2 text-right">Pembanding: jarak ÷ jam</th><th class="p-2">Dipakai di hitungan?</th></tr></thead><tbody>
                    @foreach($finding['related_row_ids'] as $id)
                        @if(isset($assessment['rows_by_id'][$id]))
                            @php($row = $assessment['rows_by_id'][$id])
                            <tr class="border-b align-top"><td class="p-2 whitespace-nowrap"><a class="text-red-700 underline" href="{{ route('report.analysis.data', ['type' => 'sea', 'vessel_id' => $row['vessel_id'], 'start_date' => $row['date'], 'end_date' => $row['date'], 'assessment_start_date' => $resumeFilters['start_date'], 'assessment_end_date' => $resumeFilters['end_date']]) }}">{{ $row['date'] }}</a>@if(!$row['in_period'])<span class="block text-gray-600">Di luar rentang tanggal, hanya untuk konteks</span>@endif</td>
                                <td class="p-2">{{ $row['source_departure'] }} → {{ $row['source_destination'] }}</td><td class="p-2 text-right">{{ $fmt($row['hours']) }}</td><td class="p-2 text-right">{{ $fmt($row['nm']) }}</td><td class="p-2 text-right">{{ $fmt($row['speed'], 2) }}</td><td class="p-2 text-right">{{ $fmt($row['derived_speed'], 2) }}</td>
                                <td class="p-2">{{ $row['usage'] ?: 'Semua dipakai.' }}@if($row['incomplete']) Pelayarannya terpotong, jadi tidak ikut nilai tengah hari, jarak, dan BBM.@endif</td></tr>
                        @endif
                    @endforeach
                </tbody></table></div>
                @if(!empty($finding['evidence']['deltas']))
                    <p class="mt-3 text-xs text-gray-700">Kenaikan dari satu laporan ke laporan berikutnya. Kalau diisi per hari, jam di setiap laporan sekitar 24 dan tidak terus bertambah.</p>
                    <div class="mt-2 overflow-x-auto"><table class="min-w-full text-xs"><thead><tr class="border-b text-left"><th class="p-2">Dari → ke</th><th class="p-2 text-right">Kenaikan jam</th><th class="p-2 text-right">Kenaikan jarak (NM)</th><th class="p-2 text-right">Kenaikan jarak ÷ kenaikan jam (knot)</th></tr></thead><tbody>
                        @foreach($finding['evidence']['deltas'] as $delta)
                            <tr class="border-b"><td class="p-2">{{ $assessment['rows_by_id'][$delta['from_row_id']]['date'] ?? '' }} → {{ $assessment['rows_by_id'][$delta['to_row_id']]['date'] ?? '' }}</td><td class="p-2 text-right">{{ $fmt($delta['hours']) }}</td><td class="p-2 text-right">{{ $fmt($delta['nm']) }}</td><td class="p-2 text-right">{{ $fmt($delta['derived_speed'], 2) }}</td></tr>
                        @endforeach
                    </tbody></table></div>
                @endif
                @if(!empty($finding['evidence']['operational_events']))
                    <ul class="mt-2 list-disc pl-5 text-xs text-gray-600">
                        @foreach($finding['evidence']['operational_events'] as $event)
                            <li>{{ ['port' => 'Laporan di pelabuhan', 'arrival' => 'Laporan tiba', 'departure' => 'Laporan berangkat'][$event['type']] ?? $event['type'] }}: {{ $event['at'] ?? $event['date'] }}</li>
                        @endforeach
                    </ul>
                @endif
            </details>
        @endforeach
    </div>
    <div class="mt-4">{{ $findings->links() }}</div>
</section>
