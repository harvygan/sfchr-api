window.travelOrderPrint = (function () {
    const CFG = window.pageConfig || {};
    const ROUTES = CFG.routes || {};

    function routeWithId(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function openPrintFrame(url) {
        let iframe = document.getElementById('travelPrintFrame');

        if (!iframe) {
            iframe = document.createElement('iframe');
            iframe.id = 'travelPrintFrame';
            iframe.style.position = 'fixed';
            iframe.style.right = '0';
            iframe.style.bottom = '0';
            iframe.style.width = '0';
            iframe.style.height = '0';
            iframe.style.border = '0';
            iframe.style.visibility = 'hidden';
            document.body.appendChild(iframe);
        }

        iframe.onload = function () {
            try {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            } catch (e) {
                if (window.Swal) {
                    Swal.fire('Error', 'Unable to open print dialog.', 'error');
                }
            }
        };

        iframe.src = url + '?t=' + new Date().getTime();
    }

    function open(id) {
        const url = routeWithId(ROUTES.print, id);
        openPrintFrame(url);
    }

    return { open };
})();