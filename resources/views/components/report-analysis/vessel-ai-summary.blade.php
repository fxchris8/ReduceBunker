@props([
    'vesselId',
    'start',
    'end',
    'hsdParam' => null,
    'aiState' => null,
])

@php
    $state = $aiState['state'] ?? null;
    $summary = $aiState['summary'] ?? null;
    $data = is_array($summary['data'] ?? null) ? $summary['data'] : null;

    $statusMeta = [
        'normal' => ['label' => 'Normal', 'class' => 'border-emerald-200 bg-emerald-50 text-emerald-800'],
        'warning' => ['label' => 'Warning', 'class' => 'border-amber-200 bg-amber-50 text-amber-800'],
        'critical' => ['label' => 'Critical', 'class' => 'border-red-200 bg-red-50 text-red-800'],
    ];

    $statusBadge = $data !== null ? ($statusMeta[$data['status_keseluruhan'] ?? ''] ?? $statusMeta['warning']) : null;
    $titleText = is_string($data['judul_indikasi'] ?? null) && trim($data['judul_indikasi']) !== ''
        ? $data['judul_indikasi']
        : 'Kesimpulan AI';
    $windowText = is_string($aiState['observation_window'] ?? null) && trim($aiState['observation_window']) !== ''
        ? trim($aiState['observation_window'])
        : (is_string($data['periode_pengamatan'] ?? null) ? trim($data['periode_pengamatan']) : '');
    $generatedLabel = null;
    if (is_string($summary['generated_at'] ?? null)) {
        try {
            $generatedLabel = \Carbon\Carbon::parse($summary['generated_at'])->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y, H:i').' WIB';
        } catch (\Throwable) {
            $generatedLabel = null;
        }
    }
@endphp

@if($state !== null && $state !== 'insufficient_data')
    <section
        aria-labelledby="ai-summary-title"
        aria-busy="{{ $state === 'missing' ? 'true' : 'false' }}"
        class="rounded-lg border border-gray-200 bg-white"
        data-ai-summary
        data-ai-state="{{ $state }}"
        data-ai-autoload="{{ $state === 'missing' ? 'true' : 'false' }}"
        data-ai-endpoint="{{ route('report.analysis.ai-summary') }}"
        data-ai-vessel="{{ $vesselId }}"
        data-ai-start="{{ $start }}"
        data-ai-end="{{ $end }}"
        data-ai-hsd="{{ $hsdParam ?? '' }}">
        <div class="flex flex-wrap items-start justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
            <div class="min-w-0 space-y-0.5">
                <div class="flex items-center gap-2">
                    <i class="fas fa-wand-magic-sparkles text-xs text-brand-600" aria-hidden="true"></i>
                    <h2 id="ai-summary-title" data-ai-title class="text-sm font-semibold text-gray-900">{{ $titleText }}</h2>
                </div>
                <p data-ai-window @class(['text-xs text-gray-500', 'hidden' => $windowText === '']) @if($windowText === '') hidden @endif>
                    @if($windowText !== '')
                        Periode pengamatan: {{ $windowText }}
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2" data-ai-header-actions>
                <span
                    data-ai-status-badge
                    @class([
                        'inline-flex h-6 items-center rounded-md border px-2.5 text-xs font-semibold',
                        $statusBadge['class'] ?? '',
                        'hidden' => $statusBadge === null,
                    ])
                    @if($statusBadge === null) hidden @endif>
                    {{ $statusBadge['label'] ?? '' }}
                </span>

                <span
                    data-ai-stale-badge
                    @class([
                        'inline-flex h-6 items-center rounded-md border border-amber-200 bg-amber-50 px-2.5 text-xs font-medium text-amber-800 print:hidden',
                        'hidden' => $state !== 'stale',
                    ])
                    @if($state !== 'stale') hidden @endif>
                    Data diperbarui sejak analisis terakhir
                </span>

                <button
                    type="button"
                    data-ai-refresh
                    @class([
                        'inline-flex min-h-[28px] items-center gap-1.5 rounded-md border border-gray-300 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50 hover:text-brand-700 print:hidden',
                        'hidden' => $state !== 'stale',
                    ])
                    @if($state !== 'stale') hidden @endif>
                    <i class="fas fa-rotate-right text-[11px]" aria-hidden="true"></i>
                    <span>Perbarui</span>
                </button>
            </div>
        </div>

        <div class="p-5 space-y-4" aria-live="polite">
            <div data-ai-loading @class(['space-y-3 print:hidden', 'hidden' => $state !== 'missing']) @if($state !== 'missing') hidden @endif>
                <div class="flex items-center gap-2.5 text-xs font-medium text-gray-600">
                    <span class="inline-block h-3.5 w-3.5 animate-spin rounded-full border-2 border-gray-300 border-t-brand-600" aria-hidden="true"></span>
                    <span>Menyusun diagnosis performa mesin, propeller, dan efisiensi BBM…</span>
                </div>
                <div class="space-y-2 animate-pulse" aria-hidden="true">
                    <div class="h-3.5 w-11/12 rounded bg-gray-200"></div>
                    <div class="h-3.5 w-4/5 rounded bg-gray-200"></div>
                    <div class="h-14 rounded-md bg-gray-100"></div>
                </div>
            </div>

            <div data-ai-content @class(['space-y-4', 'hidden' => $data === null]) @if($data === null) hidden @endif>
                <div data-ai-findings-wrap @class(['space-y-2', 'hidden' => empty($data['temuan_utama'])]) @if(empty($data['temuan_utama'])) hidden @endif>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500">Temuan utama</h3>
                    <ul data-ai-findings class="flex flex-col gap-1.5 text-sm text-gray-800">
                        @foreach(($data['temuan_utama'] ?? []) as $finding)
                            <li class="flex items-start gap-2.5">
                                <span aria-hidden="true" class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-slate-500"></span>
                                <span class="leading-relaxed">{{ $finding }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div data-ai-analysis-wrap @class(['space-y-1.5', 'hidden' => empty($data['analisis'])]) @if(empty($data['analisis'])) hidden @endif>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500">Analisis</h3>
                    <p data-ai-analysis class="rounded-md border border-slate-200 bg-slate-50/70 px-4 py-3 text-sm leading-relaxed text-gray-800">{{ $data['analisis'] ?? '' }}</p>
                </div>

                <div data-ai-recommendations-wrap @class(['space-y-2', 'hidden' => empty($data['rekomendasi_tindakan'])]) @if(empty($data['rekomendasi_tindakan'])) hidden @endif>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500">Rekomendasi tindakan</h3>
                    <ol data-ai-recommendations class="flex flex-col gap-1.5 text-sm text-gray-800">
                        @foreach(($data['rekomendasi_tindakan'] ?? []) as $index => $rec)
                            <li class="flex items-start gap-2.5">
                                <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-brand-50 text-[11px] font-semibold tabular-nums text-brand-700 border border-brand-200">{{ $index + 1 }}</span>
                                <span class="leading-relaxed">{{ $rec }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>

                <p data-ai-limitation @class(['rounded-md border border-gray-200 bg-gray-50 px-3.5 py-2.5 text-xs leading-relaxed text-gray-600', 'hidden' => empty($data['catatan_keterbatasan'])]) @if(empty($data['catatan_keterbatasan'])) hidden @endif>
                    {{ $data['catatan_keterbatasan'] ?? '' }}
                </p>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-3 text-[11px] text-gray-500">
                    <span>Ringkasan disusun AI dari angka terhitung di halaman ini. Verifikasi pada grafik terkait sebelum tindakan perawatan.</span>
                    <span data-ai-meta class="tabular-nums">
                        @if($generatedLabel)
                            Diperbarui {{ $generatedLabel }}
                        @endif
                    </span>
                </div>
            </div>

            <div data-ai-error role="alert" class="hidden flex flex-wrap items-center justify-between gap-3 rounded-md border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs text-amber-900 print:hidden" hidden>
                <div class="flex items-start gap-2">
                    <i class="fas fa-circle-exclamation mt-0.5 text-amber-700" aria-hidden="true"></i>
                    <p data-ai-error-message class="leading-relaxed"></p>
                </div>
                <button
                    type="button"
                    data-ai-retry
                    class="inline-flex min-h-[30px] shrink-0 items-center gap-1.5 rounded-md border border-amber-300 bg-white px-3 py-1 text-xs font-semibold text-amber-900 transition-colors hover:bg-amber-100">
                    <i class="fas fa-rotate-right text-[11px]" aria-hidden="true"></i>
                    <span>Muat ulang</span>
                </button>
            </div>
        </div>
    </section>
@endif
