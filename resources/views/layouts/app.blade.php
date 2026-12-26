<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard')</title>
    <link rel="icon" href="{{ asset('images/logo.svg') }}">
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"
          integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0"
          crossorigin="anonymous"
          referrerpolicy="no-referrer">
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') }}?v={{ filemtime(public_path('css/tailwind.css')) }}">
    <script>
        try {
            if (window.localStorage.getItem('sidebar_collapsed') === '1') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        } catch (e) {}
    </script>
    <script defer
            src="https://cdn.jsdelivr.net/npm/axios@1.7.9/dist/axios.min.js"
            integrity="sha384-jLwhcmGu/RL8PSTUEl/559f8QVLL4QqM+HBvoZlt4F7XCdsdoDGAwW4nPFfoM7lU"
            crossorigin="anonymous"
            referrerpolicy="no-referrer"></script>
</head>
<body class="bg-gray-100">

    @if (View::hasSection('loader'))
        @yield('loader')
    @else
        <div id="loader" class="fixed inset-0 bg-white bg-opacity-90 flex flex-col items-center justify-center z-50 hidden">
            <div class="w-16 h-16 border-4 border-gray-300 border-t-brand-600 rounded-full animate-spin"></div>
            <p class="mt-4 text-brand-600 font-semibold">Loading...</p>
        </div>
    @endif

    <aside id="app-sidebar" class="hidden md:flex fixed top-0 left-0 w-64 h-screen bg-gray-200 flex-col py-6 overflow-y-auto overflow-x-hidden z-40">
        <!-- Logo & Collapse Toggle -->
        <div class="sidebar-header flex items-center justify-between gap-2 px-6 mb-8">
            <a href="{{ route('dashboard') }}" title="SPIL Fleet Portal" class="sidebar-brand-link flex items-center gap-3 min-w-0 flex-1 overflow-hidden">
                <div class="w-10 h-10 rounded-xl bg-red-50 border border-red-100 flex items-center justify-center p-1.5 shrink-0 shadow-sm">
                    <img src="{{ asset('images/spil_logo.svg') }}" alt="Logo SPIL" width="28" height="28" class="w-7 h-7 object-contain">
                </div>
                <div class="sidebar-label min-w-0">
                    <span class="text-sm font-bold text-slate-900 block truncate">SPIL Fleet Portal</span>
                    <span class="text-[11px] text-slate-500 block truncate font-medium">Bunker &amp; Maritime</span>
                </div>
            </a>
            <button type="button"
                    id="sidebarToggleBtn"
                    aria-controls="app-sidebar"
                    aria-expanded="true"
                    aria-label="Sidebar navigasi"
                    title="Toggle sidebar"
                    class="inline-flex min-h-[32px] min-w-[32px] shrink-0 items-center justify-center rounded-md border border-gray-300 bg-white/80 text-gray-600 transition-colors hover:bg-white hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                <i class="sidebar-toggle-icon fas fa-angles-left text-xs transition-transform duration-200" aria-hidden="true"></i>
            </button>
        </div>

        <!-- Menu -->
        @php
            $sidebarLinks = [
                ['route' => 'dashboard', 'pattern' => 'dashboard', 'icon' => 'fa-tachometer-alt', 'label' => 'Home / Dashboard'],
                ['route' => 'consumption.index', 'pattern' => 'consumption.*', 'icon' => 'fa-chart-line', 'label' => 'Consumption Analysis'],
                ['route' => 'refueling-planning.index', 'pattern' => 'refueling-planning.*', 'icon' => 'fa-gas-pump', 'label' => 'Refueling Planning'],
                ['route' => 'report.analysis', 'pattern' => 'report.analysis*', 'icon' => 'fa-ship', 'label' => 'Maritime Report Analysis'],
                ['route' => 'fuel-baseline.index', 'pattern' => 'fuel-baseline.*', 'icon' => 'fa-gauge', 'label' => 'Baseline Management'],
                ['route' => 'baseline-analysis.index', 'pattern' => 'baseline-analysis.*', 'icon' => 'fa-balance-scale', 'label' => 'Baseline Analysis'],
                ['route' => 'vessel-sisters.index', 'pattern' => 'vessel-sisters.*', 'icon' => 'fa-layer-group', 'label' => 'Vessel Sister Management'],
            ];
        @endphp
        <nav aria-label="Menu utama" class="sidebar-nav flex-1 px-6 space-y-4">
            <p class="sidebar-label text-sm text-gray-500 uppercase">Menu</p>

            @foreach ($sidebarLinks as $item)
                @php $isActive = request()->routeIs($item['pattern']); @endphp
                <a href="{{ route($item['route']) }}"
                   title="{{ $item['label'] }}"
                   @if($isActive) aria-current="page" @endif
                   class="sidebar-link flex items-center gap-2.5 text-gray-500 py-2 leading-snug hover:underline {{ $isActive ? 'font-bold underline' : '' }}">
                    <i class="fas {{ $item['icon'] }} w-5 shrink-0 text-center" aria-hidden="true"></i>
                    <span class="sidebar-label">{{ $item['label'] }}</span>
                </a>
            @endforeach

            @can('admin-access')
                @php $isUsersActive = request()->routeIs('users.index'); @endphp
                <a href="{{ route('users.index') }}"
                   title="User Management"
                   @if($isUsersActive) aria-current="page" @endif
                   class="sidebar-link flex items-center gap-2.5 text-gray-500 py-2 leading-snug hover:underline {{ $isUsersActive ? 'font-bold underline' : '' }}">
                    <i class="fas fa-users w-5 shrink-0 text-center" aria-hidden="true"></i>
                    <span class="sidebar-label">User Management</span>
                </a>
            @endcan
        </nav>

        <!-- Logout -->
        <div class="sidebar-footer px-6 mt-6">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                    title="Logout"
                    class="sidebar-logout w-full flex items-center gap-2.5 py-2 text-gray-500 hover:text-red-600 hover:underline">
                    <i class="fas fa-sign-out-alt w-5 shrink-0 text-center" aria-hidden="true"></i>
                    <span class="sidebar-label">Logout</span>
                </button>   
            </form>
        </div>
    </aside>

    <!-- Main Layout -->
    <div id="app-shell" class="min-h-screen flex flex-col md:ml-64">
        <!-- Content -->
        <main id="main-content" class="flex-1 p-4 md:p-6">
            @yield('content')
        </main>

        <!-- Footer -->
        <footer class="bg-gray-200 text-center py-4 text-gray-600 mt-auto">
            &copy; {{ date('Y') }} Bunker App. All Rights Reserved.
        </footer>
    </div>

    {{-- Script Loader Global (bfcache-safe) --}}
    <script>
        function showLoader() {
            var el = document.getElementById("loader");
            if (el) {
                el.classList.remove("hidden");
                el.classList.add("flex");
            }
        }
        function hideLoader() {
            var el = document.getElementById("loader");
            if (el) {
                el.classList.add("hidden");
                el.classList.remove("flex");
            }
        }

        window.addEventListener("load", hideLoader);
        window.addEventListener("pageshow", hideLoader);

        document.addEventListener("DOMContentLoaded", function() {
            var toggleBtn = document.getElementById("sidebarToggleBtn");
            if (toggleBtn) {
                var syncSidebarAria = function() {
                    var collapsed = document.documentElement.classList.contains("sidebar-collapsed");
                    toggleBtn.setAttribute("aria-expanded", collapsed ? "false" : "true");
                    toggleBtn.setAttribute("title", collapsed ? "Perluas sidebar" : "Ciutkan sidebar");
                };
                syncSidebarAria();

                toggleBtn.addEventListener("click", function() {
                    document.documentElement.classList.add("sidebar-animated");
                    var collapsed = document.documentElement.classList.toggle("sidebar-collapsed");
                    syncSidebarAria();
                    try {
                        window.localStorage.setItem("sidebar_collapsed", collapsed ? "1" : "0");
                    } catch (err) {}
                    window.setTimeout(function() {
                        window.dispatchEvent(new Event("resize"));
                    }, 220);
                });
            }

            document.addEventListener("click", function(e) {
                if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                    return;
                }
                var link = e.target.closest && e.target.closest("a[href]");
                if (!link) return;
                var href = link.getAttribute("href") || "";
                if (link.target === "_blank" || link.hasAttribute("download") || href.startsWith("#") || link.hostname !== window.location.hostname) {
                    return;
                }
                showLoader();
            });

            document.addEventListener("submit", function(e) {
                if (e.defaultPrevented) return;
                var form = e.target;
                if (!form
                    || (form.getAttribute("method") || "").toLowerCase() === "dialog"
                    || form.hasAttribute("data-no-loader")
                    || form.target === "_blank") {
                    return;
                }
                showLoader();
            });
        });
    </script>

    <!-- Feature-detected progressive enhancement fallbacks -->
    <script type="module">
        // 1. Invoker Commands (command / commandfor) fallback for older Chrome/Firefox ESR
        if (!('commandForElement' in HTMLButtonElement.prototype)) {
            import('https://esm.run/invokers-polyfill').catch(() => {
                document.addEventListener('click', (event) => {
                    const btn = event.target.closest?.('button[command][commandfor]');
                    if (!btn) return;
                    const target = document.getElementById(btn.getAttribute('commandfor'));
                    if (!target) return;
                    const cmd = btn.getAttribute('command');
                    if (cmd === 'show-modal' && typeof target.showModal === 'function') {
                        if (!target.open) target.showModal();
                    } else if (cmd === 'close' && typeof target.close === 'function') {
                        target.close();
                    }
                });
            });
        }

        // 2. Popover API fallback for very old browsers
        if (!Object.hasOwn(HTMLElement.prototype, 'popover')) {
            import('https://unpkg.com/@oddbird/popover-polyfill@0.6.1/dist/popover.min.js').catch(() => {});
        }

        // 3. Light-dismiss fallback for <dialog closedby="any"> when closedBy is unsupported
        const isOutsideDialog = (e, dialog) => {
            const r = dialog.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };

        // 4. Top-layer exit transition support probe
        let supportsDisplayTransition;
        function canTransitionDisplay() {
            if (supportsDisplayTransition !== undefined) return supportsDisplayTransition;
            if (!window.CSS?.supports?.('transition-behavior', 'allow-discrete') || !document.body) {
                return false;
            }
            const probe = document.createElement('div');
            probe.style.cssText = 'transition: display 1s allow-discrete !important; display: block;';
            document.body.appendChild(probe);
            getComputedStyle(probe).display;
            probe.style.display = 'none';
            supportsDisplayTransition = getComputedStyle(probe).display === 'block';
            probe.remove();
            return supportsDisplayTransition;
        }

        function supportsTopLayerExit() {
            return Boolean(window.CSS?.supports?.('overlay', 'auto')) && canTransitionDisplay();
        }

        async function closeModernDialog(dialog) {
            if (!dialog?.open) return;
            if (!supportsTopLayerExit()) {
                dialog.setAttribute('data-closing', '');
                const animations = dialog.getAnimations({ subtree: true });
                if (animations.length > 0) {
                    await Promise.race([
                        Promise.allSettled(animations.map((a) => a.finished)),
                        new Promise((r) => setTimeout(r, 350)),
                    ]);
                }
                if (!dialog.hasAttribute('data-closing')) return;
                dialog.removeAttribute('data-closing');
            }
            dialog.close();
        }

        if (!('closedBy' in HTMLDialogElement.prototype)) {
            let pressedOutsideDialog = null;
            document.addEventListener('pointerdown', (e) => {
                const dialog = e.target instanceof HTMLDialogElement && e.target.matches('dialog[closedby="any"]') ? e.target : null;
                pressedOutsideDialog = dialog && isOutsideDialog(e, dialog) ? dialog : null;
            });
            document.addEventListener('pointerup', (e) => {
                if (pressedOutsideDialog && e.target === pressedOutsideDialog && isOutsideDialog(e, pressedOutsideDialog)) {
                    closeModernDialog(pressedOutsideDialog);
                }
                pressedOutsideDialog = null;
            });
        }

        // Route native Esc / cancel and declarative close commands
        document.addEventListener('cancel', (event) => {
            const dialog = event.target;
            if (!(dialog instanceof HTMLDialogElement) || !dialog.classList.contains('modern-dialog')) return;
            if (supportsTopLayerExit()) return;
            event.preventDefault();
            closeModernDialog(dialog);
        }, true);

        document.addEventListener('command', (event) => {
            const dialog = event.target;
            if (!(dialog instanceof HTMLDialogElement) || !dialog.classList.contains('modern-dialog')) return;
            if (event.command !== 'close' || supportsTopLayerExit()) return;
            event.preventDefault();
            closeModernDialog(dialog);
        }, true);
    </script>
    <script defer src="{{ asset('js/app-helpers.js') }}?v={{ @filemtime(public_path('js/app-helpers.js')) }}"></script>
    @stack('scripts')
    <script defer
            src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"
            integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb"
            crossorigin="anonymous"
            referrerpolicy="no-referrer"></script>
</body>
</html>
