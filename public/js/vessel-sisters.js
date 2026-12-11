(function () {
    'use strict';

    const pageEl = document.getElementById('vessel-sisters-page');
    if (!pageEl) {
        return;
    }

    const isAdmin = pageEl.dataset.isAdmin === '1';
    const moveUrlTemplate = pageEl.dataset.moveUrlTemplate || '';
    const unassignUrlTemplate = pageEl.dataset.unassignUrlTemplate || '';
    const updateTypeUrlTemplate = pageEl.dataset.updateTypeUrlTemplate || '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let currentCategoryFilter = 'all';
    let draggedVesselEl = null;
    let sourceDropzoneEl = null;
    let toastTimer = null;

    function openDialog(id) {
        const dialog = document.getElementById(id);
        if (!dialog) {
            return;
        }
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) {
                dialog.showModal();
            }
        } else {
            dialog.setAttribute('open', '');
        }
    }

    function showSisterToast(message, isError = false) {
        const toast = document.getElementById('sisterToast');
        const icon = document.getElementById('sisterToastIcon');
        const text = document.getElementById('sisterToastText');
        if (!toast || !text || !icon) {
            return;
        }

        clearTimeout(toastTimer);
        text.textContent = message;

        toast.className = 'fixed top-5 right-5 z-50 max-w-sm rounded-lg shadow-lg border px-4 py-3 text-sm font-medium transition-all duration-200 flex items-center gap-2.5 ' +
            (isError
                ? 'bg-red-50 border-red-200 text-red-800'
                : 'bg-gray-900 border-gray-800 text-white');

        icon.className = isError
            ? 'fas fa-exclamation-circle text-red-600 text-base'
            : 'fas fa-check-circle text-emerald-400 text-base';

        toastTimer = setTimeout(() => {
            toast.classList.add('hidden');
        }, 2800);
    }

    function refreshCardCountsAndStats() {
        let totalSisterVessels = 0;
        let totalNonSisterVessels = 0;

        document.querySelectorAll('[data-sister-card]').forEach((card) => {
            const typeId = card.getAttribute('data-type-id');
            const isNonSister = card.getAttribute('data-is-non-sister') === '1';
            const vessels = card.querySelectorAll('[data-vessel-item]');
            const count = vessels.length;

            const badge = card.querySelector(`[data-count-for="${typeId}"]`);
            if (badge) {
                badge.textContent = String(count);
            }

            const placeholder = card.querySelector('.empty-drop-placeholder');
            if (placeholder) {
                placeholder.classList.toggle('hidden', count > 0);
                placeholder.classList.toggle('flex', count === 0);
            }

            if (isNonSister) {
                totalNonSisterVessels += count;
            } else {
                totalSisterVessels += count;
            }
        });

        const sisterStat = document.getElementById('statTotalSisterVessels');
        const nonSisterStat = document.getElementById('statTotalNonSisterVessels');
        if (sisterStat) {
            sisterStat.textContent = String(totalSisterVessels);
        }
        if (nonSisterStat) {
            nonSisterStat.textContent = String(totalNonSisterVessels);
        }
    }

    function sortDropzoneVessels(dropzone) {
        const items = Array.from(dropzone.querySelectorAll('[data-vessel-item]'));
        items.sort((a, b) => {
            const nameA = a.getAttribute('data-vessel-name') || '';
            const nameB = b.getAttribute('data-vessel-name') || '';
            return nameA.localeCompare(nameB);
        });
        const placeholder = dropzone.querySelector('.empty-drop-placeholder');
        items.forEach((item) => dropzone.insertBefore(item, placeholder));
    }

    function applySearchAndCategoryFilter() {
        const searchInput = document.getElementById('sisterSearchInput');
        const query = (searchInput?.value || '').trim().toLowerCase();
        const clearBtn = document.getElementById('clearSearchBtn');
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', query.length === 0);
        }

        let visibleCards = 0;

        document.querySelectorAll('[data-sister-card]').forEach((card) => {
            const isNonSister = card.getAttribute('data-is-non-sister') === '1';
            const typeName = card.getAttribute('data-type-name') || '';
            const typeMatches = query !== '' && typeName.includes(query);

            if (currentCategoryFilter === 'sister' && isNonSister) {
                card.classList.add('hidden');
                return;
            }
            if (currentCategoryFilter === 'non-sister' && !isNonSister) {
                card.classList.add('hidden');
                return;
            }

            const vesselItems = card.querySelectorAll('[data-vessel-item]');
            let matchingVesselsCount = 0;

            vesselItems.forEach((item) => {
                const code = (item.getAttribute('data-vessel-id') || '').toLowerCase();
                const name = (item.getAttribute('data-vessel-name') || '').toLowerCase();
                const vesselMatch = query === '' || typeMatches || code.includes(query) || name.includes(query);

                if (vesselMatch) {
                    matchingVesselsCount++;
                    item.classList.remove('hidden');
                    if (query !== '' && !typeMatches && (code.includes(query) || name.includes(query))) {
                        item.classList.add('ring-2', 'ring-brand-400', 'bg-brand-50/40');
                    } else {
                        item.classList.remove('ring-2', 'ring-brand-400', 'bg-brand-50/40');
                    }
                } else {
                    item.classList.add('hidden');
                    item.classList.remove('ring-2', 'ring-brand-400', 'bg-brand-50/40');
                }
            });

            const shouldShowCard = query === '' || typeMatches || matchingVesselsCount > 0;
            card.classList.toggle('hidden', !shouldShowCard);
            if (shouldShowCard) {
                visibleCards++;
            }
        });

        const emptyState = document.getElementById('noSearchResultsState');
        if (emptyState) {
            emptyState.classList.toggle('hidden', visibleCards > 0);
        }
    }

    function setSisterCategoryFilter(category) {
        currentCategoryFilter = category;
        document.querySelectorAll('.sister-filter-btn').forEach((btn) => {
            const active = btn.getAttribute('data-filter-tab') === category;
            btn.className = active
                ? 'sister-filter-btn px-3 py-1 rounded bg-white text-gray-800 shadow-sm transition'
                : 'sister-filter-btn px-3 py-1 rounded text-gray-600 hover:text-gray-900 transition';
        });
        applySearchAndCategoryFilter();
    }

    function clearSisterSearch() {
        const input = document.getElementById('sisterSearchInput');
        if (input) {
            input.value = '';
        }
        applySearchAndCategoryFilter();
    }

    function bindDraggableVessel(item) {
        item.addEventListener('dragstart', (e) => {
            draggedVesselEl = item;
            sourceDropzoneEl = item.closest('.vessel-dropzone');
            item.classList.add('opacity-50', 'scale-[0.98]');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', item.getAttribute('data-vessel-id') || '');
        });

        item.addEventListener('dragend', () => {
            item.classList.remove('opacity-50', 'scale-[0.98]');
            document.querySelectorAll('[data-sister-card]').forEach((c) => {
                c.classList.remove('ring-2', 'ring-brand-500', 'bg-brand-50/20');
            });
            draggedVesselEl = null;
            sourceDropzoneEl = null;
        });
    }

    function initDragAndDrop() {
        if (!isAdmin) {
            return;
        }

        document.querySelectorAll('[data-vessel-item]').forEach(bindDraggableVessel);

        document.querySelectorAll('.vessel-dropzone').forEach((dropzone) => {
            const card = dropzone.closest('[data-sister-card]');
            if (!card) {
                return;
            }

            card.addEventListener('dragover', (e) => {
                if (!draggedVesselEl) {
                    return;
                }
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                card.classList.add('ring-2', 'ring-brand-500', 'bg-brand-50/20');
            });

            card.addEventListener('dragleave', (e) => {
                if (!card.contains(e.relatedTarget)) {
                    card.classList.remove('ring-2', 'ring-brand-500', 'bg-brand-50/20');
                }
            });

            card.addEventListener('drop', (e) => {
                e.preventDefault();
                card.classList.remove('ring-2', 'ring-brand-500', 'bg-brand-50/20');

                if (!draggedVesselEl) {
                    return;
                }

                const targetTypeId = dropzone.getAttribute('data-dropzone-type-id');
                const currentTypeId = draggedVesselEl.getAttribute('data-current-type-id');
                const vesselId = draggedVesselEl.getAttribute('data-vessel-id');
                const targetTypeLabel = card.getAttribute('data-type-label') || 'Tipe tujuan';

                if (targetTypeId === currentTypeId || !vesselId || !targetTypeId) {
                    return;
                }

                const previousDropzone = sourceDropzoneEl;
                const vesselEl = draggedVesselEl;

                const placeholder = dropzone.querySelector('.empty-drop-placeholder');
                dropzone.insertBefore(vesselEl, placeholder);
                vesselEl.setAttribute('data-current-type-id', targetTypeId);
                sortDropzoneVessels(dropzone);
                refreshCardCountsAndStats();

                const url = moveUrlTemplate.replace('__VESSEL_ID__', encodeURIComponent(vesselId));

                window.axios
                    .patch(
                        url,
                        { sister_type_id: targetTypeId },
                        { headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' } }
                    )
                    .then((response) => {
                        showSisterToast(response.data?.message || `Kapal ${vesselId} dipindahkan ke ${targetTypeLabel}.`);
                    })
                    .catch((error) => {
                        if (previousDropzone) {
                            const prevPlaceholder = previousDropzone.querySelector('.empty-drop-placeholder');
                            previousDropzone.insertBefore(vesselEl, prevPlaceholder);
                            vesselEl.setAttribute('data-current-type-id', currentTypeId || '');
                            sortDropzoneVessels(previousDropzone);
                            refreshCardCountsAndStats();
                        }
                        const errMsg = error.response?.data?.message || 'Gagal memindahkan kapal. Silakan coba lagi.';
                        showSisterToast(errMsg, true);
                    });
            });
        });
    }

    function unassignVesselFromCard(vesselId, btnEl) {
        if (!isAdmin || !vesselId) {
            return;
        }
        const chip = btnEl.closest('[data-vessel-item]');
        const card = btnEl.closest('[data-sister-card]');
        const typeLabel = card?.getAttribute('data-type-label') || 'tipe ini';
        const rawName = chip?.getAttribute('data-vessel-raw-name') || vesselId;

        if (!window.confirm(`Lepas kapal "${rawName}" (${vesselId}) dari ${typeLabel}?`)) {
            return;
        }

        const url = unassignUrlTemplate.replace('__VESSEL_ID__', encodeURIComponent(vesselId));

        window.axios
            .delete(url, {
                headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
            })
            .then((response) => {
                if (chip) {
                    chip.remove();
                }
                refreshCardCountsAndStats();
                const unassignedEl = document.getElementById('statTotalUnassignedVessels');
                if (unassignedEl) {
                    unassignedEl.textContent = String(parseInt(unassignedEl.textContent || '0', 10) + 1);
                }
                showSisterToast(response.data?.message || `Kapal ${vesselId} berhasil dilepas.`);
            })
            .catch((error) => {
                showSisterToast(error.response?.data?.message || 'Gagal melepas kapal.', true);
            });
    }

    function openEditTypeModal(id, name, description) {
        const form = document.getElementById('editTypeForm');
        const nameInput = document.getElementById('editTypeName');
        const descInput = document.getElementById('editTypeDescription');
        if (!form || !nameInput || !descInput) {
            return;
        }

        form.action = updateTypeUrlTemplate.replace('__TYPE_ID__', String(id));
        nameInput.value = name || '';
        descInput.value = description || '';
        openDialog('editTypeModal');
        nameInput.focus();
    }

    function switchVesselModalMode(mode) {
        const modeInput = document.getElementById('vesselAddModeInput');
        const panelExisting = document.getElementById('panelExistingVessel');
        const panelNew = document.getElementById('panelNewVessel');
        const tabExisting = document.getElementById('tabModeExisting');
        const tabNew = document.getElementById('tabModeNew');
        const existingSelect = document.getElementById('existingVesselSelect');
        const newIdInput = document.getElementById('newVesselIdInput');
        const newNameInput = document.getElementById('newVesselNameInput');

        if (!modeInput || !panelExisting || !panelNew || !tabExisting || !tabNew) {
            return;
        }
        modeInput.value = mode;

        if (mode === 'new') {
            panelExisting.classList.add('hidden');
            panelNew.classList.remove('hidden');
            tabNew.className = 'py-1.5 px-3 rounded bg-white text-brand-600 shadow-sm transition';
            tabExisting.className = 'py-1.5 px-3 rounded text-gray-600 hover:text-gray-900 transition';
            if (existingSelect) {
                existingSelect.required = false;
            }
            if (newIdInput) {
                newIdInput.required = true;
            }
            if (newNameInput) {
                newNameInput.required = true;
            }
            newIdInput?.focus();
        } else {
            panelNew.classList.add('hidden');
            panelExisting.classList.remove('hidden');
            tabExisting.className = 'py-1.5 px-3 rounded bg-white text-brand-600 shadow-sm transition';
            tabNew.className = 'py-1.5 px-3 rounded text-gray-600 hover:text-gray-900 transition';
            if (existingSelect) {
                existingSelect.required = true;
            }
            if (newIdInput) {
                newIdInput.required = false;
            }
            if (newNameInput) {
                newNameInput.required = false;
            }
        }
    }

    function openAddVesselModal(defaultTypeId) {
        if (defaultTypeId) {
            const select = document.getElementById('modalSisterTypeSelect');
            if (select) {
                select.value = String(defaultTypeId);
            }
        }
        switchVesselModalMode('existing');
        openDialog('addVesselModal');
    }

    function filterExistingVesselOptions(keyword) {
        const select = document.getElementById('existingVesselSelect');
        if (!select) {
            return;
        }
        const q = (keyword || '').trim().toLowerCase();
        select.querySelectorAll('option').forEach((opt) => {
            const text = opt.textContent.toLowerCase();
            opt.hidden = q !== '' && !text.includes(q);
        });
    }

    const searchInput = document.getElementById('sisterSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', applySearchAndCategoryFilter);
    }

    const existingVesselFilterInput = document.getElementById('existingVesselFilterInput');
    if (existingVesselFilterInput) {
        existingVesselFilterInput.addEventListener('input', (e) => {
            filterExistingVesselOptions(e.target.value);
        });
    }

    document.addEventListener('click', (e) => {
        const filterTabBtn = e.target.closest('[data-filter-tab]');
        if (filterTabBtn) {
            setSisterCategoryFilter(filterTabBtn.dataset.filterTab || 'all');
            return;
        }

        if (e.target.closest('[data-clear-sister-search]')) {
            clearSisterSearch();
            return;
        }

        const openAddVesselBtn = e.target.closest('[data-open-add-vessel]');
        if (openAddVesselBtn) {
            openAddVesselModal(openAddVesselBtn.dataset.openAddVessel || null);
            return;
        }

        const openEditTypeBtn = e.target.closest('[data-open-edit-type]');
        if (openEditTypeBtn) {
            openEditTypeModal(
                openEditTypeBtn.dataset.openEditType,
                openEditTypeBtn.dataset.typeName || '',
                openEditTypeBtn.dataset.typeDescription || ''
            );
            return;
        }

        const unassignBtn = e.target.closest('[data-unassign-vessel]');
        if (unassignBtn) {
            unassignVesselFromCard(unassignBtn.dataset.unassignVessel, unassignBtn);
            return;
        }

        const modeTabBtn = e.target.closest('[data-vessel-modal-mode]');
        if (modeTabBtn) {
            switchVesselModalMode(modeTabBtn.dataset.vesselModalMode || 'existing');
        }
    });

    document.addEventListener('submit', (e) => {
        const form = e.target.closest('form[data-confirm]');
        if (form && !window.confirm(form.dataset.confirm)) {
            e.preventDefault();
        }
    });

    initDragAndDrop();
})();
