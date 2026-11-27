@php
    $syncDateFmt = static fn (string $date): string => \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('j M Y');
    $syncRangeFmt = static function (array $run): string {
        [$from, $to] = [\Carbon\Carbon::parse($run['from'])->locale('id'), \Carbon\Carbon::parse($run['to'])->locale('id')];

        return match (true) {
            $run['days'] === 1 => $from->translatedFormat('j M Y'),
            $from->format('Y-m') === $to->format('Y-m') => $from->format('j').'–'.$to->translatedFormat('j M Y'),
            $from->year === $to->year => $from->translatedFormat('j M').' – '.$to->translatedFormat('j M Y'),
            default => $from->translatedFormat('j M Y').' – '.$to->translatedFormat('j M Y'),
        };
    };
    $syncChecksQuery = array_filter([
        'start_date' => $syncNotice['start_date'] ?? null,
        'end_date' => $syncNotice['end_date'] ?? null,
    ]);
@endphp

@if($syncRun && $syncRun->active_key)
    @php
        $syncStateLabels = [
            'queued' => 'Menunggu giliran',
            'running' => 'Sedang mengambil data',
            'done' => 'Selesai',
            'partial' => 'Selesai, sebagian belum berhasil',
            'failed' => 'Berhenti, lihat keterangan',
        ];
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
                <i class="fas fa-arrows-rotate fa-spin text-sky-600"></i>
                <span>Pengambilan data {{ $syncDateFmt($syncRun->from_date) }} s/d {{ $syncDateFmt($syncRun->to_date) }} · <span id="sync-state">{{ $syncStateLabels[$syncRun->status] ?? $syncRun->status }}</span></span>
            </p>
            <a href="{{ route('report.analysis.checks', $syncChecksQuery) }}#sync-tools"
               class="font-semibold text-sky-700 underline hover:text-sky-900">
                Lihat progres di Pemeriksaan data &rarr;
            </a>
        </div>
        <p id="sync-message" class="mt-1 text-sky-800">{{ $syncRun->message }}</p>
        <progress id="sync-progress" class="mt-2 h-2 w-full" value="{{ $syncRun->processed_documents }}" max="{{ $syncTotalDocs }}"></progress>
    </div>
    <script>
        (function () {
            var run = document.getElementById('sync-run');
            if (!run || run.dataset.active !== '1' || run.dataset.polling === '1') { return; }
            run.dataset.polling = '1';
            var stateLabels = {
                queued: 'Menunggu giliran',
                running: 'Sedang mengambil data',
                done: 'Selesai',
                partial: 'Selesai, sebagian belum berhasil',
                failed: 'Berhenti, lihat keterangan'
            };
            var poll = function () {
                if (!document.body.contains(run)) { return; }
                axios.get(run.dataset.url, { timeout: 10000 }).then(function (response) {
                    var status = response.data || {};
                    var stateEl = document.getElementById('sync-state');
                    var msgEl = document.getElementById('sync-message');
                    var progEl = document.getElementById('sync-progress');
                    if (stateEl) { stateEl.textContent = stateLabels[status.status] || status.status; }
                    if (msgEl) { msgEl.textContent = status.message || ''; }
                    if (progEl && typeof status.processed === 'number') { progEl.value = status.processed; }
                    if (['done', 'partial', 'failed'].includes(status.status)) {
                        window.location.reload();
                    } else {
                        setTimeout(poll, 4000);
                    }
                }).catch(function () {
                    var msgEl = document.getElementById('sync-message');
                    if (msgEl) { msgEl.textContent = 'Progres belum bisa diperiksa. Sistem mencoba lagi.'; }
                    setTimeout(poll, 10000);
                });
            };
            poll();
        })();
    </script>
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
            static fn (array $run) => $syncRangeFmt($run).' ('.$run['days'].' hari)',
            $shownRuns
        ));
    @endphp
    <div data-sync-warning
         class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900"
         role="status">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1 space-y-1">
                <p class="font-semibold text-amber-900 flex items-center gap-1.5">
                    <i class="fas fa-exclamation-triangle text-amber-600 shrink-0"></i>
                    <span>
                        @if($latestDate === null)
                            Belum ada data laporan yang ter-sync pada periode {{ $syncDateFmt($startDate) }} – {{ $syncDateFmt($endDate) }}.
                        @elseif($latestDate < $endDate)
                            Data laporan belum ter-sync sampai {{ $syncDateFmt($endDate) }} (data terakhir tercatat: {{ $syncDateFmt($latestDate) }}).
                        @else
                            Terdapat {{ $syncNotice['unsynced_days'] }} hari pada periode ini yang belum di-sync (data terakhir tercatat: {{ $syncDateFmt($latestDate) }}).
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
                                <i class="fas fa-arrows-rotate text-[11px]"></i>
                                <span>{{ $quickSync['capped'] ? 'Sync 30 Hari Terakhir' : 'Sync Sekarang' }} ({{ $syncRangeFmt($quickSync) }})</span>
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
