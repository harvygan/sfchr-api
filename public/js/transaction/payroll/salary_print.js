// /public/js/transaction/payroll/salary_print.js
$(document).ready(function () {
    if (window.salaryPrintConfig && window.salaryPrintConfig.autoPrint) {
        window.print();
    }
});