<style>
    #maritime-analysis [id] { scroll-margin-top: 6rem; }
    #analysis-navigation a { white-space: nowrap; }
    /* Kartu BBM yang grafiknya sedang tampil, tombol Grafik/Tabel, dan saringan "Perlu dicek" yang aktif. */
    #maritime-analysis [data-tile] { background: #f9fafb; }
    #maritime-analysis [data-tile][aria-pressed="true"] { background: #fff; border-color: #111827; box-shadow: 0 0 0 1px #111827; }
    #maritime-analysis [data-view-toggle][aria-pressed="true"],
    #maritime-analysis [data-slip-toggle][aria-pressed="true"] { background: #fff; box-shadow: 0 1px 2px rgba(17, 24, 39, .1); }
    #maritime-analysis [data-issue-filter][aria-pressed="true"] { background: #111827; border-color: #111827; color: #fff; }
    #maritime-analysis details[open] > summary .route-chevron { transform: rotate(90deg); }
    @media (max-width: 767px) {
        body:has(#maritime-analysis) > div.ml-64 { margin-left: 0; }
        body:has(#maritime-analysis) main { padding: 1rem; }
    }
</style>
