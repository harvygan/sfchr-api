// /public/js/transaction/payroll/payroll_sheet_print.js
const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

$(document).ready(function () {
    if (CFG.autoPrint) {
        window.print();
    }
});