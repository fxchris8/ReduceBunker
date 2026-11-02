<div class="mt-6 border-b border-gray-200">
    <nav class="-mb-px flex flex-wrap gap-2 sm:gap-6" aria-label="Tabs">
        <button type="button"
                @click="switchMainTab('monthly')"
                :class="activeTab === 'monthly'
                    ? 'border-blue-600 text-blue-600 bg-blue-50/50'
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                class="group inline-flex items-center gap-2.5 border-b-2 px-4 py-3 text-sm font-semibold transition-all rounded-t-lg">
            <i class="fas fa-chart-pie text-xs"
               :class="activeTab === 'monthly' ? 'text-blue-600' : 'text-gray-400 group-hover:text-gray-500'"></i>
            <span>Ringkasan Bulanan</span>
            <span class="rounded-full px-2 py-0.5 text-[11px] font-bold"
                  :class="activeTab === 'monthly' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600'">
                {{ $consumptions->count() }} Kapal
            </span>
        </button>

        <button type="button"
                @click="switchMainTab('sister')"
                :class="activeTab === 'sister'
                    ? 'border-indigo-600 text-indigo-600 bg-indigo-50/50'
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                class="group inline-flex items-center gap-2.5 border-b-2 px-4 py-3 text-sm font-semibold transition-all rounded-t-lg">
            <i class="fas fa-layer-group text-xs"
               :class="activeTab === 'sister' ? 'text-indigo-600' : 'text-gray-400 group-hover:text-gray-500'"></i>
            <span>Analisis Sister Ship</span>
            <span class="rounded-full px-2 py-0.5 text-[11px] font-bold"
                  :class="activeTab === 'sister' ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-600'"
                  x-text="(sisterData?.kpi?.total_sister_types || 0) + ' Tipe'">
            </span>
        </button>
    </nav>
</div>
