<div class="mt-6 border-b border-gray-200">
    <nav class="-mb-px flex flex-wrap gap-6" aria-label="Tabs">
        <button type="button"
                @click="switchMainTab('monthly')"
                :class="activeTab === 'monthly'
                    ? 'border-brand-600 text-brand-700'
                    : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-gray-300'"
                class="inline-flex items-baseline gap-2 border-b-2 px-1 py-3 text-sm font-semibold transition-colors">
            <span>Ringkasan Bulanan</span>
            <span class="text-xs font-normal tabular-nums text-slate-400">
                {{ $consumptions->count() }} kapal
            </span>
        </button>

        <button type="button"
                @click="switchMainTab('sister')"
                :class="activeTab === 'sister'
                    ? 'border-brand-600 text-brand-700'
                    : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-gray-300'"
                class="inline-flex items-baseline gap-2 border-b-2 px-1 py-3 text-sm font-semibold transition-colors">
            <span>Analisis Sister Ship</span>
            <span class="text-xs font-normal tabular-nums text-slate-400"
                  x-text="(sisterData?.kpi?.total_sister_types || 0) + ' tipe'">
            </span>
        </button>
    </nav>
</div>
