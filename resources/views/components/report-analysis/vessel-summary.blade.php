@props([
    'vessel',
    'vesselId',
    'vessels',
    'evidence',
    'start',
    'end',
    'period',
    'fleetFilter' => null,
])

@php
    use App\Services\VesselEvidence;
    use App\Support\MaritimeViewHelper as MVH;

    $h = $vessel['headline'];
    $latest = $vessel['latest'];
    $coverage = $h['rates']['coverage'];
    $validPct = $coverage['reports'] > 0 ? round(100 * $coverage['valid'] / $coverage['reports']) : 0;
    $lowData = $coverage['reports'] > 0 && $coverage['valid'] < 0.8 * $coverage['reports'];
    $hsdVessel = MVH::isHsdOnly($h['rates']);
    $colors = MVH::fuelColors();
    $pattern = $evidence['patterns'][0] ?? null;
    $patternSpeed = $pattern['speed'] ?? null;
    $patternText = $pattern === null ? null : 'BBM M/E ' . strtoupper($evidence['me_fuel']) . ' tetap ' . match ($pattern['code']) {
        'per_jam' => MVH::fmt($pattern['value'], fmod((float) $pattern['value'], 1) != 0 ? 1 : 0) . ' L per jam',
        'per_hari' => MVH::fmt($pattern['value'], 0) . ' L per hari',
        default => 'sekitar ' . MVH::fmt($pattern['value'], 2) . ' L per NM',
    } . ' di ' . round(100 * $pattern['share']) . '% dari ' . $pattern['days'] . ' laporan berlayar 20–25 jam' . match (true) {
        $patternSpeed === null => '',
        MVH::fmt($patternSpeed['low'], 1) === MVH::fmt($patternSpeed['high'], 1) => ', pada kecepatan yang sama, ' . MVH::fmt($patternSpeed['low'], 1) . ' knot',
        default => ', padahal kecepatannya berubah antara ' . MVH::fmt($patternSpeed['low'], 1) . ' dan ' . MVH::fmt($patternSpeed['high'], 1) . ' knot',
    } . '.';
    $vesselEndDate = ($latest !== [] && $latest[0]->report_date >= \Carbon\Carbon::parse($start)->toDateString())
        ? $latest[0]->report_date
        : $end;
@endphp

<section aria-labelledby="vessel-title" class="rounded-lg border border-gray-200 bg-white" data-vessel-header>
    <div class="space-y-2.5 border-b border-gray-200 bg-gray-50/70 px-5 py-4 rounded-t-lg print:space-y-0 print:py-2.5">
        <div class="flex items-center justify-between gap-3 print:hidden">
            <nav aria-label="Jejak halaman" class="flex items-center gap-1.5 text-xs text-gray-500">
                <a class="font-semibold text-brand-700 hover:underline" href="{{ route('report.analysis', $period + array_filter(['fleet' => $fleetFilter])) }}">Semua kapal</a>
                <span aria-hidden="true">/</span>
                <span class="font-medium text-gray-700">{{ $vessel['fleet'] ? 'Fleet ' . $vessel['fleet'] : 'Tanpa fleet' }}</span>
            </nav>
            <details class="relative" data-calc="vessel">
                <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Metodologi ringkasan performa kapal">
                    {{ MVH::infoIcon() }}<span class="sr-only">Metodologi ringkasan performa kapal</span>
                </summary>
                <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-2 pl-6">
                    <li><strong>Pelayaran ({{ MVH::fmt($h['passages'], 0) }}):</strong> Rangkaian laporan At Sea berurutan pada rute yang sama ({{ $h['complete_passages'] }} pelayaran lengkap).</li>
                    <li><strong>Hari di laut ({{ MVH::fmt($h['sea_days'], 0) }}):</strong> Jumlah laporan At Sea dalam periode terpilih (1 laporan mewakili 1 hari).</li>
                    <li><strong>Kecepatan:</strong> {{ $h['speed_values'] === [] ? 'Belum tersedia — memerlukan laporan berlayar 20–25 jam yang sah.' : 'Nilai tengah (median) ' . MVH::fmt($h['speed'], 2) . ' knot dari ' . count($h['speed_values']) . ' laporan berlayar 20–25 jam.' }}</li>
                    <li data-pattern-check>
                        <strong>Angka BBM M/E tetap:</strong>
                        @if($pattern)
                            {{ $patternText }}
                            <a class="font-semibold text-brand-700 underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period) }}#angka-kru">Lihat laporan aslinya di Pemeriksaan data</a>
                        @elseif($evidence['full_days'] < VesselEvidence::MIN_FULL_DAYS)
                            Belum cukup data (laporan berlayar 20–25 jam baru {{ $evidence['full_days'] }} (perlu {{ VesselEvidence::MIN_FULL_DAYS }})).
                        @else
                            Tidak ditemukan. Yang diperiksa {{ $evidence['full_days'] }} laporan berlayar 20–25 jam.
                        @endif
                    </li>
                </ul>
            </details>
        </div>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 print:hidden">
            <h2 id="vessel-title" class="text-xl font-bold tracking-tight text-gray-900">{{ $vessels[$vesselId] ?? $vesselId }}</h2>
            <span class="rounded-md border border-gray-300 bg-white px-2 py-0.5 font-mono text-xs font-semibold text-gray-700">{{ $vesselId }}</span>
            @if($hsdVessel)
                <span data-hsd-vessel title="Kapal ini hanya menggunakan bahan bakar HSD pada periode terpilih." class="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Kapal HSD</span>
            @endif
            <span class="text-xs text-gray-500" data-vessel-date-range>{{ MVH::day($start) }} – {{ MVH::day($vesselEndDate) }}</span>
        </div>

        <ul aria-label="Kualitas data" class="flex flex-wrap gap-2 text-xs">
            <li data-quality="valid"
                class="inline-flex h-6 items-center gap-1.5 rounded-md px-2.5 {{ $lowData ? 'bg-amber-100 font-semibold text-amber-800' : 'bg-emerald-50 font-medium text-emerald-800 border border-emerald-200' }}"
                title="Persentase laporan At Sea dengan data BBM dan jarak tempuh yang sah.">
                @unless($lowData)<i class="fas fa-check text-[10px] text-emerald-600" aria-hidden="true"></i>@endunless
                {{ $lowData ? 'Hanya ' . $validPct . '% laporan terpakai' : $validPct . '% laporan terpakai' }}
            </li>
            @if($h['incomplete'] > 0)
                <li data-quality="incomplete" class="inline-flex h-6 items-center rounded-md border border-gray-200 bg-white px-2.5 text-gray-600" title="Pelayaran yang terpotong batas periode atau jeda laporan harian.">
                    {{ MVH::fmt($h['incomplete'], 0) }} pelayaran tidak lengkap
                </li>
            @endif
            @if($h['noted_rows'] > 0)
                <li class="print:hidden">
                    <a data-quality="notes" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period) }}"
                       class="inline-flex h-6 items-center gap-1.5 rounded-md border border-brand-200 bg-brand-50 px-2.5 font-medium text-brand-700 hover:bg-brand-100 transition-colors"
                       title="Buka rincian laporan yang memiliki catatan pada halaman Pemeriksaan Data">
                        {{ MVH::fmt($h['noted_rows'], 0) }} laporan bercatatan &rarr;
                    </a>
                </li>
            @endif
        </ul>
    </div>

    <dl data-vessel-kpi-grid class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-[repeat(4,minmax(0,1fr))_minmax(0,1.4fr)]">
        <div class="rounded-lg border border-gray-200 border-l-4 border-l-slate-700 bg-slate-50/60 p-3.5">
            <dt class="text-xs font-medium text-slate-600">Pelayaran</dt>
            <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ MVH::fmt($h['passages'], 0) }}</dd>
            <dd class="mt-0.5 text-xs text-slate-500">di {{ MVH::fmt($h['routes'], 0) }} rute{{ $h['complete_passages'] < $h['passages'] ? ' · ' . $h['complete_passages'] . ' lengkap' : '' }}</dd>
        </div>

        <div class="rounded-lg border border-gray-200 border-l-4 border-l-sky-600 bg-sky-50/30 p-3.5" title="Jumlah hari pelaporan At Sea beserta akumulasi jam berlayar (steam time).">
            <dt class="text-xs font-medium text-sky-800">Hari di laut</dt>
            <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ MVH::fmt($h['sea_days'], 0) }}</dd>
            <dd class="mt-0.5 text-xs text-slate-500">
                {{ $h['sea_hours'] !== null ? MVH::fmt($h['sea_hours']) . ' jam berlayar' : ($h['hours_used_rows'] ? MVH::fmt($h['sea_hours_known']) . ' jam terbaca (' . $h['hours_used_rows'] . '/' . $h['sea_days'] . ')' : 'jam berlayar belum lengkap') }}
            </dd>
        </div>

        <div class="rounded-lg border border-gray-200 border-l-4 border-l-indigo-600 bg-indigo-50/30 p-3.5">
            <dt class="text-xs font-medium text-indigo-800">Jarak</dt>
            @if($h['distance_used_rows'] === 0)
                <dd class="mt-1 text-2xl font-bold text-slate-900">—</dd>
                <dd class="mt-0.5 text-xs text-slate-500">belum ada jarak sah</dd>
            @else
                <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900">
                    <span data-total="nm">{{ MVH::fmt($h['sea_nm_known'], 0) }}</span>
                    <span class="text-xs font-semibold text-slate-500">NM</span>
                </dd>
                <dd class="mt-0.5 text-xs text-slate-500">{{ $h['distance_used_rows'] < $h['sea_days'] ? $h['distance_used_rows'] . ' dari ' . $h['sea_days'] . ' laporan sah' : 'total jarak At Sea' }}</dd>
            @endif
        </div>

        <div class="rounded-lg border border-gray-200 border-l-4 border-l-emerald-600 bg-emerald-50/30 p-3.5">
            <dt class="text-xs font-medium text-emerald-800">Kecepatan</dt>
            <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900">
                {{ $h['speed'] === null ? '—' : MVH::fmt($h['speed']) }}
                @if($h['speed'] !== null)<span class="text-xs font-semibold text-slate-500">knot</span>@endif
            </dd>
            <dd class="mt-0.5 text-xs text-slate-500">{{ $h['speed'] === null ? 'belum ada kecepatan sah' : 'median dari ' . count($h['speed_values']) . ' laporan 20–25 jam' }}</dd>
        </div>

        <div class="rounded-lg border border-gray-200 bg-gray-50/60 p-3.5">
            @if($latest === [])
                <dt class="text-xs font-medium text-gray-500">Laporan terakhir</dt>
                <dd class="mt-1 text-sm text-gray-500">belum ada laporan</dd>
            @else
                <dt class="text-xs font-medium text-gray-500">Laporan terakhir · {{ MVH::day($latest[0]->report_date) }}</dt>
                @foreach($latest as $report)
                    <dd class="mt-1 text-sm font-semibold leading-snug text-gray-900">
                        {{ $report->session_type === 'sea' ? 'Di laut, ' . $report->departure . ' → ' . $report->destination : 'Di pelabuhan' . ($report->position ? ', ' . $report->position : '') }}
                    </dd>
                    <dd class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-700">
                        @foreach(($hsdVessel && (float) $report->rob_mfo <= 0 ? ['hsd' => 'Sisa HSD'] : ['mfo' => 'Sisa MFO', 'hsd' => 'HSD']) as $fuel => $label)
                            <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
                                <span aria-hidden="true" class="h-2 w-2 rounded-sm" style="background: {{ $colors[$fuel] }}"></span>
                                @if($report->{'rob_' . $fuel . '_odd'})
                                    {{ $label }} {{ MVH::fmt($report->{'rob_' . $fuel}) }}
                                    <span class="rounded bg-amber-100 px-1.5 text-[11px] font-semibold text-amber-800" title="Nilai berada jauh di luar pola sisa {{ strtoupper($fuel) }} normal kapal ini.">perlu dicek</span>
                                @else
                                    {{ $label }} <strong class="tabular-nums">{{ MVH::fmt($report->{'rob_' . $fuel}, 0) }}</strong> L
                                    @if($report->{'rob_' . $fuel . '_thousands'})
                                        <span class="rounded bg-brand-50 px-1 text-[11px] font-medium text-brand-700" title="Nilai asli ({{ MVH::fmt($report->{'rob_' . $fuel . '_written'}) }}) dikonversi dari satuan m³ ke liter (×1.000).">×1.000</span>
                                    @endif
                                @endif
                            </span>
                        @endforeach
                    </dd>
                @endforeach
            @endif
        </div>
    </dl>
</section>
