@props([
    'syncNotice' => null,
    'syncRun' => null,
])

@php
    use App\Support\MaritimeViewHelper as MVH;

    $syncChecksQuery = array_filter([
        'start_date' => $syncNotice['start_date'] ?? null,
        'end_date' => $syncNotice['end_date'] ?? null,
    ]);
@endphp

@if($syncRun && $syncRun->active_key)
    @php
        $syncStateLabels = MVH::syncStateLabels();
        $syncTotalDocs = (\Carbon\Carbon::parse($syncRun->from_date)->diffInDays(\Carbon\Carbon::parse($syncRun->to_date)) + 1) * 4;
    @endphp
    <div id="sync-run"
         data-sync-active
         data-url="{{ route('report.analysis.sync-status', $syncRun->id) }}"
         data-active="1"
         class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-900"
         role="status"
         aria-live="polite">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="font-semibold text-sky-900 flex items-center gap-1.5">
                <i class="fas fa-arrows-rotate fa-spin text-sky-600" aria-hidden="true"></i>
                <span>
                    Pengambilan data {{ MVH::day($syncRun->from_date) }} s/d {{ MVH::day($syncRun->to_date) }} ·
                    <span id="sync-state">{{ $syncStateLabels[$syncRun->status] ?? $syncRun->status }}</span>
                </span>
            </p>
            <a href="{{ route('report.analysis.checks', $syncChecksQuery) }}#sync-tools"
               class="font-semibold text-sky-700 underline hover:text-sky-900">
                Lihat progres di Pemeriksaan data &rarr;
            </a>
        </div>
        <p id="sync-message" class="mt-1 text-sky-800">{{ $syncRun->message }}</p>
        <progress id="sync-progress" class="mt-2 h-2 w-full" value="{{ $syncRun->processed_documents }}" max="{{ $syncTotalDocs }}"></progress>
    </div>
@elseif(!empty($syncNotice['unsynced']))
    @php
        $unsyncedRuns = $syncNotice['unsynced'];
        $latestDate = $syncNotice['latest_date'];
        $endDate = $syncNotice['end_date'];
        $startDate = $syncNotice['start_date'];
        $quickSync = $syncNotice['quick_sync'];
        $shownRuns = count($unsyncedRuns) > 4 ? array_slice($unsyncedRuns, -3) : $unsyncedRuns;
        $hiddenRunsCount = count($unsyncedRuns) - count($shownRuns);
        $runsSummary = implode(', ', array_map(
            static fn (array $run): string => MVH::dateRange($run) . ' (' . $run['days'] . ' hari)',
            $shownRuns
        ));
    @endphp
    <div data-sync-warning
         class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900"
         role="status">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1 space-y-1">
                <p class="font-semibold text-amber-900 flex items-center gap-1.5">
                    <i class="fas fa-exclamation-triangle text-amber-600 shrink-0" aria-hidden="true"></i>
                    <span>
                        @if($latestDate === null)
                            Belum ada data laporan yang ter-sync pada periode {{ MVH::day($startDate) }} – {{ MVH::day($endDate) }}.
                        @elseif($latestDate < $endDate)
                            Data laporan belum ter-sync sampai {{ MVH::day($endDate) }} (data terakhir tercatat: {{ MVH::day($latestDate) }}).
                        @else
                            Terdapat {{ $syncNotice['unsynced_days'] }} hari pada periode ini yang belum di-sync (data terakhir tercatat: {{ MVH::day($latestDate) }}).
                        @endif
                    </span>
                </p>
                <p class="text-amber-800">
                    Belum di-sync: {{ $runsSummary }}@if($hiddenRunsCount > 0) dan {{ $hiddenRunsCount }} rentang lainnya @endif. Pada tanggal ini belum ada laporan dari kapal mana pun di data lokal.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @can('admin-access')
                    @if($quickSync)
                        <form method="POST" action="{{ route('report.analysis.sync-all') }}" class="inline">
                            @csrf
                            <input type="hidden" name="from" value="{{ $quickSync['from'] }}">
                            <input type="hidden" name="to" value="{{ $quickSync['to'] }}">
                            <button type="submit"
                                    data-quick-sync
                                    class="inline-flex items-center gap-1.5 rounded-md bg-amber-500 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-amber-600 transition-colors">
                                <i class="fas fa-arrows-rotate text-[11px]" aria-hidden="true"></i>
                                <span>{{ $quickSync['capped'] ? 'Sync 30 Hari Terakhir' : 'Sync Sekarang' }} ({{ MVH::dateRange($quickSync) }})</span>
                            </button>
                        </form>
                    @endif
                @endcan
                <a href="{{ route('report.analysis.checks', $syncChecksQuery) }}#data-coverage"
                   class="inline-flex items-center gap-1 rounded-md border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100 transition-colors">
                    <span>Pemeriksaan data</span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>
        </div>
    </div>
@endif
