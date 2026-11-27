{{-- Perilaku tabel Pemeriksaan data dan Data sumber: buka-tutup baris rincian, cari kolom di isi sumber, pilihan yang langsung diterapkan,
     dan tautan ke bagian yang terlipat. Dipasang sekali di dokumen (tetap jalan setelah pindah halaman tanpa muat ulang). --}}
<script>
(function () {
    if (window.maritimeTables) { return; }
    window.maritimeTables = true;
    document.addEventListener('click', function (event) {
        var toggle = event.target.closest && event.target.closest('[data-source-toggle]');
        // Klik di baris (bukan di tautan, tombol, atau isian) sama dengan menekan tombol rinciannya.
        var record = !toggle && event.target.closest && event.target.closest('tr');
        if (record && !event.target.closest('a, button, input, select, label, summary, details')
            && record.querySelector('[data-source-toggle]') && !window.getSelection().toString()) {
            toggle = record.querySelector('[data-source-toggle]');
        }
        if (toggle) {
            var row = document.getElementById(toggle.getAttribute('aria-controls'));
            var open = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (row) { row.hidden = !open; }
            return;
        }
        // Tautan ke bagian yang berupa <details> membukanya dulu, supaya isinya langsung terlihat.
        var jump = event.target.closest && event.target.closest('a[href^="#"]');
        var target = jump && jump.getAttribute('href').length > 1 && document.getElementById(jump.getAttribute('href').slice(1));
        if (target && target.tagName === 'DETAILS') { target.open = true; }
    });
    document.addEventListener('input', function (event) {
        var input = event.target.closest && event.target.closest('[data-source-search]');
        if (!input) { return; }
        var term = input.value.trim().toLowerCase();
        var panel = input.closest('[data-source-panel]');
        var shown = 0;
        panel.querySelectorAll('[data-source-field]').forEach(function (field) {
            var hit = term === '' || field.textContent.toLowerCase().indexOf(term) !== -1;
            field.hidden = !hit;
            shown += hit ? 1 : 0;
        });
        var empty = panel.querySelector('[data-source-empty]');
        if (empty) { empty.hidden = shown > 0; }
    });
    document.addEventListener('change', function (event) {
        if (event.target.matches && event.target.matches('[data-autosubmit]') && event.target.form) { event.target.form.requestSubmit(); }
    });
})();
</script>
