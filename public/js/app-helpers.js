(function () {
    'use strict';

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    function openDialog(id) {
        const dialog = document.getElementById(id);
        if (!dialog || typeof dialog.showModal !== 'function') {
            return;
        }
        if (!dialog.open) {
            dialog.showModal();
        }
    }

    function closeDialog(id) {
        const dialog = document.getElementById(id);
        if (!dialog || typeof dialog.close !== 'function') {
            return;
        }
        if (dialog.open) {
            dialog.close();
        }
    }

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function formatNumberId(value, minDecimals = 0, maxDecimals = minDecimals) {
        if (value === null || value === undefined || Number.isNaN(Number(value))) {
            return '-';
        }
        return Number(value).toLocaleString('id-ID', {
            minimumFractionDigits: minDecimals,
            maximumFractionDigits: maxDecimals,
        });
    }

    window.AppHelpers = Object.freeze({
        el,
        openDialog,
        closeDialog,
        getCsrfToken,
        formatNumberId,
    });
})();
