<style>
    #maritime-analysis [id] { scroll-margin-top: 6rem; }
    #analysis-navigation a { white-space: nowrap; }
    /* Kartu BBM aktif, toggle Grafik/Tabel, dan tombol Filter Warning yang aktif */
    #maritime-analysis [data-tile] { background: #f8fafc; transition: all 0.15s ease; }
    #maritime-analysis [data-tile]:hover { border-color: #94a3b8; }
    #maritime-analysis [data-tile][aria-pressed="true"] { background: #ffffff; border-color: #0284c7; box-shadow: 0 0 0 1px #0284c7; }
    #maritime-analysis [data-view-toggle][aria-pressed="true"],
    #maritime-analysis [data-slip-toggle][aria-pressed="true"] { background: #ffffff; color: #0f172a; box-shadow: 0 1px 2px rgba(15, 23, 42, .08); }
    #maritime-analysis [data-issue-filter][aria-pressed="true"] { background: #0284c7; border-color: #0284c7; color: #ffffff; }
    #maritime-analysis details[open] > summary .route-chevron { transform: rotate(90deg); }

    /* Dimensi inti seluruh grafik didefinisikan langsung di sini agar selalu tampil presisi dan tidak pernah kolaps 0px */
    #maritime-analysis .maritime-chart-wrap { position: relative; height: 344px; width: 100%; overflow: hidden; }
    #maritime-analysis .maritime-chart-plot { position: absolute; top: 3.5rem; bottom: 5.25rem; left: 3.5rem; right: 7rem; }
    #maritime-analysis .maritime-reefer-wrap { position: relative; height: 300px; width: 100%; overflow: hidden; }
    #maritime-analysis .maritime-reefer-plot { position: absolute; top: 2rem; bottom: 3.5rem; left: 3.5rem; right: 1.5rem; }
    #maritime-analysis .maritime-speed-wrap { position: relative; height: 244px; width: 100%; overflow: hidden; }
    #maritime-analysis .maritime-speed-plot { position: absolute; top: 3rem; bottom: 3.5rem; left: 1rem; right: 1rem; display: flex; border-bottom: 1px solid #d1d5db; }
    #maritime-analysis .maritime-trip-wrap { position: relative; height: 304px; width: 100%; overflow: hidden; }
    #maritime-analysis .maritime-trip-plot { position: absolute; top: 2.5rem; bottom: 3rem; left: 3.5rem; right: 2.5rem; }

    @media (max-width: 639px) {
        #maritime-analysis .maritime-chart-plot { right: 1rem; }
    }
    @media (max-width: 767px) {
        body:has(#maritime-analysis) > div.ml-64 { margin-left: 0; }
        body:has(#maritime-analysis) main { padding: 1rem; }
    }
</style>
