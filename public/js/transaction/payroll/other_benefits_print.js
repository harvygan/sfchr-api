const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

$(document).ready(function () {
    $('#btnPrintNow').on('click', function () {
        window.print();
    });
});