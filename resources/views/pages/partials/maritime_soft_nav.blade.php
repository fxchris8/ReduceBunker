{{-- Pindah antarhalaman analisis maritim tanpa memuat ulang seluruh halaman: tautan dan form GET ke /report-analysis diambil di latar
     belakang, lalu isi <main> diganti. Kartu, tampilan, dan posisi gulir tetap bila kapalnya sama. Tautan disiapkan saat kursor berhenti
     sebentar di atasnya. Gagal (bukan halaman maritim, sesi habis, galat) = muat halaman biasa. Halaman fitur lain tidak tersentuh. --}}
<style>
    main[aria-busy="true"] { opacity: .55; transition: opacity .15s ease; cursor: progress; }
    @media (prefers-reduced-motion: reduce) { main[aria-busy="true"] { transition: none; } }
</style>
<script>
(function () {
    if (window.maritimeNav) { return; }
    var base = new URL(@json(route('report.analysis')), location.href).pathname;
    var pages = new Map();
    var current = null;
    var hover = null;
    var shown = location.href;
    var settle = null;
    // Posisi gulir disimpan di entri riwayat, supaya tombol Back/Forward kembali ke posisi yang sama.
    history.scrollRestoration = 'manual';
    function remember() { history.replaceState(Object.assign({}, history.state, { maritime: true, y: window.scrollY }), ''); }

    function eligible(url) {
        return url.origin === location.origin && (url.pathname === base || url.pathname.indexOf(base + '/') === 0)
            && !/\/(export|api-status|sync-status)/.test(url.pathname);
    }
    // Hasil disimpan 30 detik, supaya tautan yang disiapkan saat hover langsung terpakai ketika diklik.
    function load(href) {
        var hit = pages.get(href);
        if (hit && Date.now() - hit.at < 30000) { return hit.promise; }
        var promise = fetch(href, { credentials: 'same-origin', headers: { 'X-Maritime-Nav': '1' } }).then(function (response) {
            if (!response.ok || !eligible(new URL(response.url))) { throw new Error('muat biasa'); }
            return response.text().then(function (html) { return { url: response.url, html: html }; });
        });
        pages.set(href, { at: Date.now(), promise: promise });
        promise.catch(function () { pages.delete(href); });
        return promise;
    }
    function viewState() {
        var tile = document.querySelector('[data-tile][aria-pressed="true"]');
        var view = document.querySelector('[data-view-toggle][aria-pressed="true"]');
        return { tile: tile && tile.dataset.tile, view: view && view.dataset.viewToggle };
    }
    function restoreView(state) {
        var tile = state.tile && document.querySelector('[data-tile="' + state.tile + '"]');
        if (tile && tile.getAttribute('aria-pressed') !== 'true') { tile.click(); }
        var view = state.view && document.querySelector('[data-view-toggle="' + state.view + '"]');
        if (view && view.getAttribute('aria-pressed') !== 'true') { view.click(); }
    }
    function runScripts(root) {
        root.querySelectorAll('script').forEach(function (old) {
            var script = document.createElement('script');
            Array.prototype.forEach.call(old.attributes, function (attribute) { script.setAttribute(attribute.name, attribute.value); });
            script.textContent = old.textContent;
            old.replaceWith(script);
        });
    }
    function navigate(href, push, backY) {
        var target = new URL(href, location.href);
        var main = document.querySelector('main');
        var sameVessel = target.pathname === location.pathname
            && target.searchParams.get('vessel_id') === new URLSearchParams(location.search).get('vessel_id');
        var state = viewState();
        var y = window.scrollY;
        if (window.maritimeSaveView) { window.maritimeSaveView(shown); }
        if (push) { remember(); }
        var token = current = {};
        var busy = setTimeout(function () { main.setAttribute('aria-busy', 'true'); }, 120);
        load(target.href).then(function (page) {
            if (current !== token) { return; }
            var next = new DOMParser().parseFromString(page.html, 'text/html');
            var curCss = document.querySelector('link[rel="stylesheet"][href*="tailwind.css"]');
            var nextCss = next.querySelector('link[rel="stylesheet"][href*="tailwind.css"]');
            if (curCss && nextCss && curCss.getAttribute('href') !== nextCss.getAttribute('href')) {
                throw new Error('muat css baru');
            }
            var nextMain = next.querySelector('main');
            if (!nextMain) { throw new Error('muat biasa'); }
            if (push) { history.pushState({ maritime: true, y: 0 }, '', page.url + target.hash); }
            shown = location.href;
            document.title = next.title;
            main.innerHTML = nextMain.innerHTML;
            runScripts(main);
            var anchor = target.hash && document.getElementById(decodeURIComponent(target.hash.slice(1)));
            if (sameVessel) { restoreView(state); }
            if (!push) { window.scrollTo(0, backY || 0); }
            else if (anchor) { anchor.scrollIntoView(); }
            else if (sameVessel) { window.scrollTo(0, y); }
            else { window.scrollTo(0, 0); }
        }).catch(function () {
            location.href = target.href;
        }).finally(function () {
            clearTimeout(busy);
            if (current === token) { main.removeAttribute('aria-busy'); }
        });
    }
    function sameDocument(url) {
        return url.pathname === location.pathname && url.search === location.search;
    }

    // Fase capture: berjalan sebelum skrip layout yang menampilkan layar "Loading..." pada setiap klik dan submit.
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
        var link = event.target.closest && event.target.closest('a[href]');
        if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')) { return; }
        var url = new URL(link.href, location.href);
        if (!eligible(url) || (sameDocument(url) && url.hash)) { return; }
        event.preventDefault();
        event.stopPropagation();
        navigate(url.href, true);
    }, true);
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') { return; }
        var url = new URL(form.action, location.href);
        if (!eligible(url)) { return; }
        var data = new FormData(form);
        if (event.submitter && event.submitter.name) { data.set(event.submitter.name, event.submitter.value); }
        url.search = new URLSearchParams(data).toString();
        event.preventDefault();
        event.stopPropagation();
        navigate(url.href, true);
    }, true);
    window.addEventListener('popstate', function (event) { navigate(location.href, false, event.state && event.state.y); });
    window.addEventListener('scroll', function () { clearTimeout(settle); settle = setTimeout(remember, 200); }, { passive: true });
    document.addEventListener('mouseover', function (event) {
        var link = event.target.closest && event.target.closest('a[href]');
        clearTimeout(hover);
        if (!link) { return; }
        hover = setTimeout(function () {
            var url = new URL(link.href, location.href);
            if (eligible(url) && !sameDocument(url)) { load(url.href).catch(function () {}); }
        }, 90);
    });
    remember();
    window.maritimeNav = navigate;
})();
</script>
