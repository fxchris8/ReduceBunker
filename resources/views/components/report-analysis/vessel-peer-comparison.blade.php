@props([
    'vessel',
    'vesselId',
    'period',
    'fleetFilter' => null,
])

@php
    use App\Services\VesselEvidence;
    use App\Support\MaritimeViewHelper as MVH;

    $pc = $vessel['peer_comparison'] ?? null;
    $status = $pc['status'] ?? null;
    $powerKw = $pc['power_kw'] ?? null;
    $dwt = $pc['dwt'] ?? null;
    $meFuel = strtoupper((string) ($pc['me_fuel'] ?? 'mfo'));
    $matchedSpecPeers = $pc['matched_spec_peers'] ?? [];
    $fb = $pc['benchmark'] ?? null;
    $peers = $fb['peers'] ?? [];
    $hasPeers = $status === 'ok' && $fb !== null && count($peers) >= 2;
    $tol = VesselEvidence::PEER_SPEC_TOLERANCE;
    $kwMin = $powerKw !== null ? $powerKw * (1.0 - $tol) : null;
    $kwMax = $powerKw !== null ? $powerKw * (1.0 + $tol) : null;
    $dwtMin = $dwt !== null ? $dwt * (1.0 - $tol) : null;
    $dwtMax = $dwt !== null ? $dwt * (1.0 + $tol) : null;
    $peerLink = static fn (string $peerId): string => route('report.analysis', ['vessel_id' => $peerId] + $period + array_filter(['fleet' => $fleetFilter]));
    $fmtSignedPct = static fn (?float $val, int $dec = 1): string => $val === null ? '—' : (($val >= 0 ? '+' : '−') . MVH::fmt(abs($val), $dec) . '%');
    $fmtSignedPt = static fn (?float $val, int $dec = 1): string => $val === null ? '—' : (($val >= 0 ? '+' : '−') . MVH::fmt(abs($val), $dec) . ' pt');
@endphp

@if($pc !== null && $status !== 'excluded')
    <section id="perbandingan-kapal-serupa" aria-labelledby="peer-comparison-title" class="rounded-lg border border-gray-200 bg-white" data-peer-comparison>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                <h2 id="peer-comparison-title" class="text-sm font-semibold text-gray-900">Perbandingan Kapal Spesifikasi Serupa</h2>
                @if($powerKw !== null && $dwt !== null)
                    <span class="rounded border border-gray-200 bg-white px-2 py-0.5 text-[11px] font-medium tabular-nums text-gray-600"
                          title="Kriteria pembanding: kapal lintas fleet dengan daya mesin (kW) dan DWT dalam rentang ±10% dari kapal ini">
                        {{ MVH::fmt($powerKw, 0) }} kW · {{ MVH::fmt($dwt, 0) }} DWT (±10%)
                    </span>
                @else
                    <span class="text-xs text-gray-500">kW &amp; DWT ±10%</span>
                @endif
            </div>
            <details class="relative print:hidden" data-calc="peer-comparison">
                <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Metodologi perbandingan kapal spesifikasi serupa">
                    {{ MVH::infoIcon() }}<span class="sr-only">Metodologi perbandingan kapal spesifikasi serupa</span>
                </summary>
                <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-2 pl-6">
                    <li><strong>Kriteria pembanding:</strong> Kapal dikelompokkan sebagai pembanding apabila daya mesin (<strong>kW</strong>) dan kapasitas angkut (<strong>DWT</strong>) keduanya berada dalam rentang <strong>±10%</strong> dari kapal ini, berlaku lintas fleet.</li>
                    <li><strong>BBM M/E per NM:</strong> Dibandingkan terhadap median kapal serupa berbahan bakar utama sama ({{ $meFuel }}) dengan minimal {{ VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS }} laporan sah. Ditandai peringatan bila lebih boros ≥ +{{ (int) VesselEvidence::FLEET_SEA_MARGIN_PCT }}%.</li>
                    <li><strong>Propeller Slip (%):</strong> Dibandingkan terhadap median kapal serupa dengan minimal {{ VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS }} laporan slip sah. Ditandai peringatan bila slip melebihi {{ (int) VesselEvidence::FLEET_DESIGN_SLIP_MAX_PCT }}% dan lebih tinggi ≥ +{{ (int) VesselEvidence::FLEET_LRM_SLIP_PT }} pt dari median.</li>
                </ul>
            </details>
        </div>

        <div class="p-5">
            @if($hasPeers)
                @php
                    $fuelMed = $fb['fuel_fleet_median'] ?? null;
                    $fuelVal = $fb['fuel_value'] ?? null;
                    $fuelPct = $fb['fuel_pct'] ?? null;
                    $fuelHigh = !empty($fb['fuel_high']);
                    $fuelCount = (int) ($fb['fuel_peer_count'] ?? 0);

                    $slipMed = $fb['fleet_slip_median'] ?? null;
                    $slipVal = $fb['slip_median'] ?? null;
                    $slipDiff = $fb['slip_diff_pt'] ?? null;
                    $slipHigh = !empty($fb['slip_high']);
                    $slipCount = (int) ($fb['slip_peer_count'] ?? 0);
                @endphp

                <dl class="grid grid-cols-1 gap-3 pb-4 border-b border-gray-100 sm:grid-cols-2">
                    <div class="rounded-md border px-3.5 py-2.5 {{ $fuelHigh ? 'border-orange-200 bg-orange-50/70' : 'border-gray-200 bg-gray-50/60' }}" data-peer-summary="fuel">
                        <dt class="text-xs font-medium {{ $fuelHigh ? 'text-orange-800' : 'text-gray-500' }}">BBM M/E per NM ({{ $meFuel }})</dt>
                        @if($fuelMed !== null && $fuelVal !== null)
                            <dd class="mt-1 flex flex-wrap items-baseline justify-between gap-2">
                                <span class="text-lg font-bold tabular-nums text-gray-900">
                                    {{ MVH::fmt($fuelVal, 1) }} <span class="text-xs font-normal text-gray-500">L/NM</span>
                                </span>
                                <span class="rounded px-2 py-0.5 text-xs font-semibold tabular-nums {{ $fuelHigh ? 'bg-orange-100 text-orange-800' : 'bg-white text-gray-700 border border-gray-200' }}">
                                    {{ $fmtSignedPct($fuelPct, 0) }} dari median {{ MVH::fmt($fuelMed, 1) }} L/NM
                                </span>
                            </dd>
                            <dd class="mt-1 text-xs text-gray-500">Nilai tengah dari {{ $fuelCount }} kapal serupa berbahan bakar {{ $meFuel }} (minimal {{ VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS }} laporan sah).</dd>
                        @else
                            <dd class="mt-1 text-sm font-medium text-gray-600">Pembanding BBM belum cukup</dd>
                            <dd class="mt-0.5 text-xs text-gray-500">Butuh minimal 2 kapal serupa berbahan bakar {{ $meFuel }} dengan minimal {{ VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS }} laporan sah.</dd>
                        @endif
                    </div>

                    <div class="rounded-md border px-3.5 py-2.5 {{ $slipHigh ? 'border-orange-200 bg-orange-50/70' : 'border-gray-200 bg-gray-50/60' }}" data-peer-summary="slip">
                        <dt class="text-xs font-medium {{ $slipHigh ? 'text-orange-800' : 'text-gray-500' }}">Propeller Slip</dt>
                        @if($slipMed !== null && $slipVal !== null)
                            <dd class="mt-1 flex flex-wrap items-baseline justify-between gap-2">
                                <span class="text-lg font-bold tabular-nums text-gray-900">
                                    {{ MVH::fmt($slipVal, 1) }}%
                                </span>
                                <span class="rounded px-2 py-0.5 text-xs font-semibold tabular-nums {{ $slipHigh ? 'bg-orange-100 text-orange-800' : 'bg-white text-gray-700 border border-gray-200' }}">
                                    {{ $fmtSignedPt($slipDiff, 1) }} dari median {{ MVH::fmt($slipMed, 1) }}%
                                </span>
                            </dd>
                            <dd class="mt-1 text-xs text-gray-500">Nilai tengah dari {{ $slipCount }} kapal serupa (minimal {{ VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS }} laporan slip sah).</dd>
                        @else
                            <dd class="mt-1 text-sm font-medium text-gray-600">Pembanding Slip belum cukup</dd>
                            <dd class="mt-0.5 text-xs text-gray-500">Butuh minimal 2 kapal serupa dengan minimal {{ VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS }} laporan propeller slip sah.</dd>
                        @endif
                    </div>
                </dl>

                <div tabindex="0" role="region" aria-labelledby="peer-table-caption" class="mt-4 overflow-x-auto rounded-lg border border-gray-200">
                    <table class="w-full min-w-[680px] text-left text-xs tabular-nums" data-peer-table>
                        <caption id="peer-table-caption" class="sr-only">Daftar kapal pembanding dengan spesifikasi serupa berdasarkan kW dan DWT ±10%</caption>
                        <thead class="border-b border-gray-200 bg-gray-50 text-[11px] font-semibold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th scope="col" class="px-3.5 py-2.5">Kapal</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Daya Mesin (kW)</th>
                                <th scope="col" class="px-3 py-2.5 text-right">DWT</th>
                                <th scope="col" class="px-3 py-2.5 text-right">BBM M/E per NM (L)</th>
                                <th scope="col" class="px-3.5 py-2.5 text-right">Propeller Slip (%)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($peers as $peer)
                                <tr class="{{ $peer['is_self'] ? 'bg-brand-50/50 font-medium' : 'hover:bg-gray-50/80' }}" data-peer-row="{{ $peer['id'] }}">
                                    <th scope="row" class="px-3.5 py-2.5 font-normal text-left">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @if($peer['is_self'])
                                                <span class="font-semibold text-gray-900">{{ $peer['name'] }}</span>
                                                <span class="rounded border border-brand-200 bg-brand-50 px-1.5 py-0.5 text-[10px] font-semibold text-brand-700">Kapal ini</span>
                                            @else
                                                <a href="{{ $peerLink($peer['id']) }}" class="font-semibold text-brand-700 hover:underline">{{ $peer['name'] }}</a>
                                            @endif
                                        </div>
                                        <span class="mt-0.5 block text-[11px] text-gray-500">
                                            <span class="font-mono">{{ $peer['id'] }}</span>
                                            · {{ $peer['fleet'] ? 'Fleet ' . $peer['fleet'] : 'Tanpa fleet' }}
                                            @if(strtoupper($peer['me_fuel']) !== $meFuel)
                                                · <span class="text-amber-700">BBM {{ strtoupper($peer['me_fuel']) }}</span>
                                            @endif
                                        </span>
                                    </th>
                                    <td class="px-3 py-2.5 text-right">
                                        <span class="font-semibold text-gray-900">{{ MVH::fmt($peer['power_kw'], 0) }}</span>
                                        @unless($peer['is_self'])
                                            <span class="block text-[11px] text-gray-500">{{ $fmtSignedPct($peer['kw_diff_pct'], 1) }}</span>
                                        @endunless
                                    </td>
                                    <td class="px-3 py-2.5 text-right">
                                        <span class="font-semibold text-gray-900">{{ MVH::fmt($peer['dwt'], 0) }}</span>
                                        @unless($peer['is_self'])
                                            <span class="block text-[11px] text-gray-500">{{ $fmtSignedPct($peer['dwt_diff_pct'], 1) }}</span>
                                        @endunless
                                    </td>
                                    <td class="px-3 py-2.5 text-right">
                                        @if($peer['me_nm'] !== null)
                                            <span class="font-semibold {{ $peer['in_fuel_benchmark'] ? 'text-gray-900' : 'text-gray-400' }}">{{ MVH::fmt($peer['me_nm'], 1) }}</span>
                                            @if(!$peer['in_fuel_benchmark'])
                                                <span class="block text-[11px] text-gray-400">
                                                    {{ strtoupper($peer['me_fuel']) !== $meFuel ? 'Bahan bakar berbeda' : ($peer['me_reports'] < VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS ? 'Belum cukup data (' . $peer['me_reports'] . '/' . VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS . ' laporan)' : 'Tidak masuk median') }}
                                                </span>
                                            @else
                                                <span class="block text-[11px] text-gray-500">{{ $peer['me_reports'] }} laporan</span>
                                            @endif
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-3.5 py-2.5 text-right">
                                        @if($peer['slip_median'] !== null)
                                            <span class="font-semibold {{ $peer['in_slip_benchmark'] ? 'text-gray-900' : 'text-gray-400' }}">{{ MVH::fmt($peer['slip_median'], 1) }}%</span>
                                            <span class="block text-[11px] text-gray-500">{{ $peer['slip_reports'] }} laporan</span>
                                        @else
                                            <span class="text-gray-400">—</span>
                                            @if($peer['slip_reports'] > 0 && $peer['slip_reports'] < VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS)
                                                <span class="block text-[11px] text-gray-400">{{ $peer['slip_reports'] }} laporan (min. {{ VesselEvidence::MIN_FLEET_BENCHMARK_REPORTS }})</span>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="border-t border-gray-200 bg-gray-50 font-semibold text-gray-800">
                            <tr>
                                <td colspan="3" class="px-3.5 py-2">
                                    Nilai Tengah (Median)
                                    @if($kwMin !== null && $dwtMin !== null)
                                        <span class="ml-1 font-normal text-gray-500">(rentang {{ MVH::fmt($kwMin, 0) }}–{{ MVH::fmt($kwMax, 0) }} kW · {{ MVH::fmt($dwtMin, 0) }}–{{ MVH::fmt($dwtMax, 0) }} DWT)</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ $fuelMed !== null ? MVH::fmt($fuelMed, 1) . ' L/NM' : '—' }}
                                </td>
                                <td class="px-3.5 py-2 text-right">
                                    {{ $slipMed !== null ? MVH::fmt($slipMed, 1) . '%' : '—' }}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @else
                <div class="rounded-md border border-dashed border-gray-300 bg-gray-50 px-4 py-3.5 text-xs text-gray-600" data-peer-empty>
                    @if($status === 'missing_spec')
                        @php
                            $missingParts = array_values(array_filter([
                                $powerKw === null ? 'daya mesin (kW)' : null,
                                $dwt === null ? 'DWT' : null,
                            ]));
                        @endphp
                        Kapal ini belum dapat dibandingkan karena data <strong>{{ implode(' dan ', $missingParts) }}</strong> belum tercatat.
                    @elseif($status === 'no_spec_peers')
                        Belum ada kapal lain pada armada yang memiliki spesifikasi dalam rentang <strong>{{ MVH::fmt($kwMin, 0) }}–{{ MVH::fmt($kwMax, 0) }} kW</strong> dan <strong>{{ MVH::fmt($dwtMin, 0) }}–{{ MVH::fmt($dwtMax, 0) }} DWT</strong> (±10% dari {{ MVH::fmt($powerKw, 0) }} kW / {{ MVH::fmt($dwt, 0) }} DWT).
                    @else
                        Kapal dengan spesifikasi serupa (kW &amp; DWT ±10%): <strong class="font-mono text-gray-800">{{ implode(', ', $matchedSpecPeers) }}</strong> — belum memiliki laporan At Sea yang cukup pada periode terpilih.
                    @endif
                </div>
            @endif
        </div>
    </section>
@endif
