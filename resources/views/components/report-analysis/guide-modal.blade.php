<x-modal id="analysisGuideModal" title="Panduan Maritime Report Analysis" title-id="analysis-guide-title" icon="fa-book-open" max-width="36rem" close-label="Tutup panduan">
    <div class="space-y-3 overflow-y-auto bg-white p-5 text-xs leading-relaxed text-gray-700">
        <p class="font-semibold text-gray-900">Semua metrik utama dihitung dari laporan harian At Sea (satu laporan dihitung satu hari).</p>
        <ul class="list-disc space-y-1.5 pl-5">
            <li><strong>Pelayaran:</strong> laporan At Sea berurutan pada rute yang sama. Nilai tengah hari, jarak, dan BBM diambil dari pelayaran yang lengkap.</li>
            <li><strong>BBM M/E per NM:</strong> BBM mesin utama (MFO + HSD) dibagi jarak tempuh (NM) dari laporan sah.</li>
            <li><strong>MFO per 24 jam layar:</strong> pemakaian MFO per 24 jam berlayar (dirinci untuk M/E, A/E, dan boiler).</li>
            <li><strong>HSD per hari:</strong> pemakaian HSD mesin bantu (A/E, boiler, dan genset) dibagi jumlah laporan harian.</li>
            <li><strong>Propeller Slip &amp; Perbandingan Se-Fleet:</strong> perbandingan <em>BBM M/E per NM</em> dilakukan antar kapal sekelas dalam satu fleet (satu tipe sister atau daya mesin ±25% dengan jenis BBM sama, ambang ≥ +15%), sedangkan <em>Apparent Propeller Slip (%)</em> dibandingkan terhadap median fleet yang sama (ambang &gt; 15% dan ≥ +5 pt di atas median fleet).</li>
            <li><strong>Performa Mesin Utama &amp; Turbocharger:</strong> scatter plot <em>T/C RPM vs M/E Load (%)</em> dan <em>T/C RPM vs Scavenge Air Pressure (bar)</em> ditampilkan terpisah untuk T/C No. 1 dan T/C No. 2 (bila ada) lengkap dengan grafik rasio harian di bawahnya, serta <em>Tren M/E Exhaust Temp</em> (Min–Max °C per hari).</li>
            <li><strong>Kualitas data:</strong> laporan dengan isian tidak sah dikecualikan dari perhitungan rata-rata dan dapat ditinjau pada tab <em>Pemeriksaan data</em>.</li>
        </ul>
    </div>
</x-modal>
