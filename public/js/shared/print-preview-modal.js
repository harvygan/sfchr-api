(function (window, document) {
    'use strict';

    const modalElement = document.getElementById('sharedPrintPreviewModal');
    const frame = document.getElementById('sharedPrintPreviewFrame');
    const loading = document.getElementById('sharedPrintPreviewLoading');
    const title = document.getElementById('sharedPrintPreviewTitle');
    const printButton = document.getElementById('sharedPrintPreviewPrint');
    const openTabButton = document.getElementById('sharedPrintPreviewOpenTab');
    let directUrl = '';

    function toUrl(url) {
        try {
            return new URL(String(url || ''), window.location.href);
        } catch (error) {
            return null;
        }
    }

    function isPrintableFormUrl(url) {
        const parsed = toUrl(url);

        if (!parsed || parsed.origin !== window.location.origin) {
            return false;
        }

        return /(?:\/print|field-work-print)\/?(?:\?|$)/i.test(parsed.pathname);
    }

    function previewUrl(url) {
        const parsed = toUrl(url);

        if (!parsed) {
            return String(url || '');
        }

        parsed.searchParams.set('preview', '1');
        return parsed.toString();
    }

    function showLoading() {
        loading?.classList.remove('is-hidden');
    }

    function hideLoading() {
        loading?.classList.add('is-hidden');
    }

    function fallbackOpen(url) {
        window.open(url, '_blank', 'noopener');
    }

    window.openPrintPreview = function (url, previewTitle) {
        if (!url) {
            return;
        }

        if (!modalElement || !frame || typeof bootstrap === 'undefined') {
            fallbackOpen(url);
            return;
        }

        directUrl = String(url);
        showLoading();

        if (title) {
            title.innerHTML = '<i class="bi bi-printer me-2"></i>' + (previewTitle || 'Print Preview');
        }

        frame.src = previewUrl(directUrl);
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    };

    document.addEventListener('click', function (event) {
        const link = event.target.closest('a[target="_blank"][href]');

        if (!link || link.dataset.printDirect === 'true' || !isPrintableFormUrl(link.href)) {
            return;
        }

        event.preventDefault();
        window.openPrintPreview(link.href, link.dataset.printPreviewTitle);
    });

    frame?.addEventListener('load', hideLoading);

    modalElement?.addEventListener('hidden.bs.modal', function () {
        directUrl = '';
        frame.src = 'about:blank';
        showLoading();
    });

    printButton?.addEventListener('click', function () {
        try {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        } catch (error) {
            if (directUrl) {
                fallbackOpen(directUrl);
            }
        }
    });

    openTabButton?.addEventListener('click', function () {
        if (directUrl) {
            fallbackOpen(directUrl);
        }
    });
})(window, document);
