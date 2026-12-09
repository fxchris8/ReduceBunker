(function () {
    'use strict';

    const SYNC_STATE_LABELS = {
        queued: 'Menunggu giliran',
        running: 'Sedang mengambil data',
        done: 'Selesai',
        partial: 'Selesai, sebagian belum berhasil',
        failed: 'Berhenti, lihat keterangan',
    };

    function initDocumentDelegation() {
        if (window.maritimeTables) {
            return;
        }
        window.maritimeTables = true;

        document.addEventListener('click', (event) => {
            // 1. Expandable source detail rows in checks & data tables
            let toggle = event.target.closest?.('[data-source-toggle]');
            const record = !toggle && event.target.closest?.('tr');
            if (
                record &&
                !event.target.closest('a, button, input, select, label, summary, details') &&
                record.querySelector('[data-source-toggle]') &&
                !window.getSelection().toString()
            ) {
                toggle = record.querySelector('[data-source-toggle]');
            }
            if (toggle) {
                const row = document.getElementById(toggle.getAttribute('aria-controls'));
                const open = toggle.getAttribute('aria-expanded') !== 'true';
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (row) {
                    row.hidden = !open;
                }
                return;
            }

            // 2. Port alias suggestion click in names.blade.php
            const aliasBtn = event.target.closest?.('[data-alias][data-canonical]');
            if (aliasBtn) {
                const aliasInput = document.getElementById('port-alias');
                const canonicalInput = document.getElementById('port-canonical');
                if (aliasInput && canonicalInput) {
                    aliasInput.value = aliasBtn.dataset.alias;
                    canonicalInput.value = aliasBtn.dataset.canonical;
                    aliasInput.focus();
                }
                return;
            }

            // 3. Anchor links targeting collapsed <details> automatically open them
            const jump = event.target.closest?.('a[href^="#"]');
            const href = jump?.getAttribute('href');
            const target = href && href.length > 1 ? document.getElementById(href.slice(1)) : null;
            if (target && target.tagName === 'DETAILS') {
                target.open = true;
            }
        });

        document.addEventListener('input', (event) => {
            const input = event.target.closest?.('[data-source-search]');
            if (!input) {
                return;
            }
            const term = input.value.trim().toLowerCase();
            const panel = input.closest('[data-source-panel]');
            if (!panel) {
                return;
            }
            let shown = 0;
            panel.querySelectorAll('[data-source-field]').forEach((field) => {
                const hit = term === '' || field.textContent.toLowerCase().includes(term);
                field.hidden = !hit;
                if (hit) {
                    shown += 1;
                }
            });
            const empty = panel.querySelector('[data-source-empty]');
            if (empty) {
                empty.hidden = shown > 0;
            }
        });

        document.addEventListener('change', (event) => {
            if (event.target.matches?.('[data-autosubmit]') && event.target.form) {
                event.target.form.requestSubmit();
            }
        });
    }

    function initFleetFilter(root) {
        const buttons = root.querySelectorAll('[data-issue-filter]');
        const clear = root.querySelector('[data-issue-clear]');
        const note = root.querySelector('[data-table-note]');
        if (!buttons.length || !note) {
            return;
        }

        const allNote = note.textContent;
        const apply = (key) => {
            let shown = 0;
            root.querySelectorAll('[data-fleet-table] tbody').forEach((group) => {
                let visible = 0;
                group.querySelectorAll('tr[data-issues]').forEach((row) => {
                    const on = !key || (` ${row.dataset.issues} `).includes(` ${key} `);
                    row.hidden = !on;
                    if (on) {
                        visible += 1;
                    }
                });
                const label = group.querySelector('[data-group-label]');
                if (label) {
                    label.textContent = `${label.dataset.groupLabel} · ${key ? `${visible} dari ${label.dataset.groupCount}` : label.dataset.groupCount} kapal`;
                }
                group.hidden = visible === 0;
                shown += visible;
            });

            buttons.forEach((button) => {
                const on = button.dataset.issueFilter === key;
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
                button.textContent = on ? 'Reset' : 'Filter';
            });
            if (clear) {
                clear.hidden = !key;
            }
            note.textContent = key ? `${shown} dari ${note.dataset.total} kapal` : allNote;
        };

        buttons.forEach((button) => {
            button.addEventListener('click', () => {
                apply(button.getAttribute('aria-pressed') === 'true' ? null : button.dataset.issueFilter);
            });
        });

        if (clear) {
            clear.addEventListener('click', () => apply(null));
        }
    }

    function initVesselControls(root) {
        const tiles = root.querySelectorAll('[data-tile]');
        const toggles = root.querySelectorAll('[data-view-toggle]');
        const slipToggles = root.querySelectorAll('[data-slip-toggle]');
        const engineCharts = root.querySelectorAll('[data-engine-chart]');
        const more = root.querySelector('[data-more-routes]');
        if (!tiles.length && !toggles.length && !slipToggles.length && !engineCharts.length && !more) {
            return;
        }

        tiles.forEach((tile) => {
            tile.addEventListener('click', () => {
                tiles.forEach((other) => {
                    other.setAttribute('aria-pressed', other === tile ? 'true' : 'false');
                    const chart = root.querySelector(`[data-month-chart="${other.dataset.tile}"]`);
                    if (chart) {
                        chart.hidden = other !== tile;
                    }
                });
            });
        });

        toggles.forEach((button) => {
            button.addEventListener('click', () => {
                const view = button.dataset.viewToggle;
                toggles.forEach((other) => {
                    other.setAttribute('aria-pressed', other.dataset.viewToggle === view ? 'true' : 'false');
                });
                root.querySelectorAll('[data-view]').forEach((part) => {
                    part.hidden = part.dataset.view !== view;
                });
            });
        });

        slipToggles.forEach((button) => {
            button.addEventListener('click', () => {
                const view = button.dataset.slipToggle;
                slipToggles.forEach((other) => {
                    other.setAttribute('aria-pressed', other.dataset.slipToggle === view ? 'true' : 'false');
                });
                root.querySelectorAll('[data-slip-view]').forEach((part) => {
                    part.hidden = part.dataset.slipView !== view;
                });
            });
        });

        engineCharts.forEach((chart) => {
            const buttons = chart.querySelectorAll('[data-engine-toggle]');
            buttons.forEach((button) => {
                button.addEventListener('click', () => {
                    const view = button.dataset.engineToggle;
                    buttons.forEach((other) => {
                        other.setAttribute('aria-pressed', other.dataset.engineToggle === view ? 'true' : 'false');
                    });
                    chart.querySelectorAll('[data-engine-view]').forEach((part) => {
                        part.hidden = part.dataset.engineView !== view;
                    });
                });
            });
        });

        if (more) {
            const extra = root.querySelectorAll('[data-extra-route]');
            const show = (open) => {
                extra.forEach((route) => {
                    route.hidden = !open;
                });
                more.setAttribute('aria-expanded', open ? 'true' : 'false');
                more.textContent = open ? more.dataset.openLabel : more.dataset.closedLabel;
            };
            show(false);
            more.addEventListener('click', () => show(more.getAttribute('aria-expanded') !== 'true'));
        }

        const params = new URLSearchParams(location.search);
        params.delete('hsd');
        params.sort();
        const stateKey = `maritim:${params.toString()}`;
        let saved = {};
        try {
            saved = JSON.parse(sessionStorage.getItem(stateKey)) || {};
        } catch (_) {
            saved = {};
        }

        const savedTile = saved.tile && root.querySelector(`[data-tile="${saved.tile}"]`);
        if (savedTile) {
            savedTile.click();
        }
        const savedView = saved.view && root.querySelector(`[data-view-toggle="${saved.view}"]`);
        if (savedView) {
            savedView.click();
        }
        const savedSlipView = saved.slipView && root.querySelector(`[data-slip-toggle="${saved.slipView}"]`);
        if (savedSlipView) {
            savedSlipView.click();
        }
        if (saved.engineViews && typeof saved.engineViews === 'object') {
            Object.entries(saved.engineViews).forEach(([chartKey, view]) => {
                const btn = root.querySelector(`[data-engine-chart="${chartKey}"] [data-engine-toggle="${view}"]`);
                if (btn) {
                    btn.click();
                }
            });
        }
        if (more && saved.more) {
            more.click();
        }
        if (!location.hash && saved.y) {
            window.scrollTo(0, saved.y);
        }

        window.maritimeSaveView = (fromUrl) => {
            const now = new URL(fromUrl || location.href).searchParams;
            now.delete('hsd');
            now.sort();
            const tile = document.querySelector('[data-tile][aria-pressed="true"]');
            const view = document.querySelector('[data-view-toggle][aria-pressed="true"]');
            const slipView = document.querySelector('[data-slip-toggle][aria-pressed="true"]');
            const engineViews = {};
            document.querySelectorAll('[data-engine-chart]').forEach((chart) => {
                const active = chart.querySelector('[data-engine-toggle][aria-pressed="true"]');
                if (active) {
                    engineViews[chart.dataset.engineChart] = active.dataset.engineToggle;
                }
            });
            const moreNow = document.querySelector('[data-more-routes]');
            try {
                sessionStorage.setItem(`maritim:${now.toString()}`, JSON.stringify({
                    tile: tile?.dataset.tile,
                    view: view?.dataset.viewToggle,
                    slipView: slipView?.dataset.slipToggle,
                    engineViews,
                    more: Boolean(moreNow) && moreNow.getAttribute('aria-expanded') === 'true',
                    y: window.scrollY,
                }));
            } catch (_) {}
        };

        if (!window.maritimeSaveBound) {
            window.maritimeSaveBound = true;
            window.addEventListener('pagehide', () => {
                if (window.maritimeSaveView) {
                    window.maritimeSaveView();
                }
            });
        }
    }

    function initChecksTools(root) {
        const dot = root.querySelector('#api-status-dot');
        const text = root.querySelector('#api-status-text');
        const statusUrl = dot?.dataset.apiStatusUrl;
        if (dot && text && statusUrl) {
            const check = () => {
                fetch(statusUrl, {
                    headers: { Accept: 'application/json' },
                    signal: AbortSignal.timeout(15000),
                })
                    .then((res) => {
                        if (!res.ok) {
                            throw new Error(`HTTP ${res.status}`);
                        }
                        return res.json();
                    })
                    .then((d) => {
                        const data = d || {};
                        const colors = { ok: 'bg-green-600', slow: 'bg-amber-500', degraded: 'bg-amber-500', offline: 'bg-gray-400' };
                        dot.className = `inline-block h-2 w-2 rounded-full ${colors[data.state] || 'bg-gray-400'}`;
                        text.textContent = data.message || 'Status koneksi tidak diketahui.';
                    })
                    .catch(() => {
                        dot.className = 'inline-block h-2 w-2 rounded-full bg-gray-400';
                        text.textContent = 'Status koneksi tidak bisa diperiksa. Cek Wi-Fi atau VPN kantor.';
                    });
            };

            check();
            const timer = setInterval(() => {
                if (!document.body.contains(dot)) {
                    clearInterval(timer);
                    return;
                }
                check();
            }, 60000);
        }

        const fromInput = root.querySelector('#sync-from');
        const toInput = root.querySelector('#sync-to');
        const period = root.querySelector('#sync-period');
        if (period && fromInput && toInput) {
            period.addEventListener('change', () => {
                if (period.value === 'custom') {
                    return;
                }
                const to = period.dataset.latestDate;
                if (!to) {
                    return;
                }
                const from = new Date(`${to}T12:00:00Z`);
                from.setUTCDate(from.getUTCDate() - (Number(period.value) - 1));
                fromInput.value = from.toISOString().slice(0, 10);
                toInput.value = to;
            });
            [fromInput, toInput].forEach((input) => {
                input.addEventListener('change', () => {
                    period.value = 'custom';
                });
            });
            if (fromInput.form) {
                fromInput.form.addEventListener('submit', () => {
                    const submitBtn = document.getElementById('sync-submit');
                    if (submitBtn) {
                        submitBtn.disabled = true;
                    }
                });
            }
        }
    }

    function initSyncPolling(root) {
        const run = root.querySelector('#sync-run');
        if (!run || run.dataset.active !== '1' || run.dataset.polling === '1') {
            return;
        }
        run.dataset.polling = '1';

        const poll = () => {
            if (!document.body.contains(run)) {
                return;
            }
            fetch(run.dataset.url, {
                headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout(10000),
            })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}`);
                    }
                    return response.json();
                })
                .then((status) => {
                    const data = status || {};
                    const stateEl = document.getElementById('sync-state');
                    const msgEl = document.getElementById('sync-message');
                    const progEl = document.getElementById('sync-progress');
                    if (stateEl) {
                        stateEl.textContent = SYNC_STATE_LABELS[data.status] || data.status;
                    }
                    if (msgEl) {
                        msgEl.textContent = data.message || '';
                    }
                    if (progEl && typeof data.processed === 'number') {
                        progEl.value = data.processed;
                    }
                    if (['done', 'partial', 'failed'].includes(data.status)) {
                        window.location.reload();
                    } else {
                        setTimeout(poll, 4000);
                    }
                })
                .catch(() => {
                    const msgEl = document.getElementById('sync-message');
                    if (msgEl) {
                        msgEl.textContent = 'Progres belum bisa diperiksa. Sistem mencoba lagi.';
                    }
                    setTimeout(poll, 10000);
                });
        };

        poll();
    }

    function initActiveTabScroll(root) {
        const active = root.querySelector('nav[aria-label="Jenis laporan"] [aria-current="page"]');
        if (active && active.parentElement) {
            active.parentElement.scrollLeft = active.offsetLeft - active.parentElement.offsetLeft - 16;
        }
    }

    function initSoftNav() {
        if (window.maritimeNav) {
            return;
        }
        const container = document.getElementById('maritime-analysis');
        const baseAttr = container?.dataset.maritimeBase;
        if (!baseAttr) {
            return;
        }

        const base = new URL(baseAttr, location.href).pathname;
        const pages = new Map();
        let current = null;
        let hover = null;
        let shown = location.href;
        let settle = null;

        history.scrollRestoration = 'manual';
        const remember = () => {
            history.replaceState(Object.assign({}, history.state, { maritime: true, y: window.scrollY }), '');
        };

        const eligible = (url) =>
            url.origin === location.origin &&
            (url.pathname === base || url.pathname.startsWith(`${base}/`)) &&
            !/\/(export|api-status|sync-status)/.test(url.pathname);

        const load = (href) => {
            const hit = pages.get(href);
            if (hit && Date.now() - hit.at < 30000) {
                return hit.promise;
            }
            const promise = fetch(href, {
                credentials: 'same-origin',
                headers: { 'X-Maritime-Nav': '1' },
            }).then((response) => {
                if (!response.ok || !eligible(new URL(response.url))) {
                    throw new Error('muat biasa');
                }
                return response.text().then((html) => ({ url: response.url, html }));
            });
            pages.set(href, { at: Date.now(), promise });
            promise.catch(() => pages.delete(href));
            return promise;
        };

        const viewState = () => {
            const tile = document.querySelector('[data-tile][aria-pressed="true"]');
            const view = document.querySelector('[data-view-toggle][aria-pressed="true"]');
            return { tile: tile?.dataset.tile, view: view?.dataset.viewToggle };
        };

        const restoreView = (state) => {
            const tile = state.tile && document.querySelector(`[data-tile="${state.tile}"]`);
            if (tile && tile.getAttribute('aria-pressed') !== 'true') {
                tile.click();
            }
            const view = state.view && document.querySelector(`[data-view-toggle="${state.view}"]`);
            if (view && view.getAttribute('aria-pressed') !== 'true') {
                view.click();
            }
        };

        const navigate = (href, push, backY) => {
            const target = new URL(href, location.href);
            const main = document.querySelector('main');
            if (!main) {
                location.href = target.href;
                return;
            }
            const sameVessel =
                target.pathname === location.pathname &&
                target.searchParams.get('vessel_id') === new URLSearchParams(location.search).get('vessel_id');
            const state = viewState();
            const y = window.scrollY;
            if (window.maritimeSaveView) {
                window.maritimeSaveView(shown);
            }
            if (push) {
                remember();
            }
            const token = (current = {});
            const busy = setTimeout(() => main.setAttribute('aria-busy', 'true'), 120);

            load(target.href)
                .then((page) => {
                    if (current !== token) {
                        return;
                    }
                    const next = new DOMParser().parseFromString(page.html, 'text/html');
                    const curCss = document.querySelector('link[rel="stylesheet"][href*="tailwind.css"]');
                    const nextCss = next.querySelector('link[rel="stylesheet"][href*="tailwind.css"]');
                    if (curCss && nextCss && curCss.getAttribute('href') !== nextCss.getAttribute('href')) {
                        throw new Error('muat css baru');
                    }
                    const nextMain = next.querySelector('main');
                    if (!nextMain) {
                        throw new Error('muat biasa');
                    }
                    if (push) {
                        history.pushState({ maritime: true, y: 0 }, '', page.url + target.hash);
                    }
                    shown = location.href;
                    document.title = next.title;
                    const nextNodes = Array.from(nextMain.childNodes).map((node) => document.adoptNode(node));
                    main.replaceChildren(...nextNodes);
                    window.MaritimeAnalysis.init(main);

                    const anchor = target.hash && document.getElementById(decodeURIComponent(target.hash.slice(1)));
                    if (sameVessel) {
                        restoreView(state);
                    }
                    if (!push) {
                        window.scrollTo(0, backY || 0);
                    } else if (anchor) {
                        anchor.scrollIntoView();
                    } else if (sameVessel) {
                        window.scrollTo(0, y);
                    } else {
                        window.scrollTo(0, 0);
                    }
                })
                .catch(() => {
                    location.href = target.href;
                })
                .finally(() => {
                    clearTimeout(busy);
                    if (current === token) {
                        main.removeAttribute('aria-busy');
                    }
                });
        };

        const sameDocument = (url) => url.pathname === location.pathname && url.search === location.search;

        document.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            const link = event.target.closest?.('a[href]');
            if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')) {
                return;
            }
            const url = new URL(link.href, location.href);
            if (!eligible(url) || (sameDocument(url) && url.hash)) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            navigate(url.href, true);
        }, true);

        document.addEventListener('submit', (event) => {
            const form = event.target;
            if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') {
                return;
            }
            const url = new URL(form.action, location.href);
            if (!eligible(url)) {
                return;
            }
            const data = new FormData(form);
            if (event.submitter && event.submitter.name) {
                data.set(event.submitter.name, event.submitter.value);
            }
            url.search = new URLSearchParams(data).toString();
            event.preventDefault();
            event.stopPropagation();
            navigate(url.href, true);
        }, true);

        window.addEventListener('popstate', (event) => {
            navigate(location.href, false, event.state?.y);
        });

        window.addEventListener('scroll', () => {
            clearTimeout(settle);
            settle = setTimeout(remember, 200);
        }, { passive: true });

        document.addEventListener('mouseover', (event) => {
            const link = event.target.closest?.('a[href]');
            clearTimeout(hover);
            if (!link) {
                return;
            }
            hover = setTimeout(() => {
                const url = new URL(link.href, location.href);
                if (eligible(url) && !sameDocument(url)) {
                    load(url.href).catch(() => {});
                }
            }, 90);
        });

        remember();
        window.maritimeNav = navigate;
    }

    window.MaritimeAnalysis = {
        init(root = document) {
            initDocumentDelegation();
            initSoftNav();
            initFleetFilter(root);
            initVesselControls(root);
            initChecksTools(root);
            initSyncPolling(root);
            initActiveTabScroll(root);
        },
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => window.MaritimeAnalysis.init(document));
    } else {
        window.MaritimeAnalysis.init(document);
    }
})();
