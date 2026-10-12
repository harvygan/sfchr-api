(function ($) {
    'use strict';

    const DEDUCTION_CFG = window.dtrPostDeductionSalaryConfig || {};
    const DEDUCTION_ROUTES = DEDUCTION_CFG.routes || {};
    const DEDUCTION_PERMISSIONS = DEDUCTION_CFG.permissions || {};
    const DEDUCTION_CSRF = DEDUCTION_CFG.csrfToken || '';

    let deductionTable = null;

    $(document).ready(function () {
        initSelect2();
        initDataTable();
        bindEvents();

        if (DEDUCTION_PERMISSIONS.view) {
            loadDeductions();
        } else {
            renderTable([]);
        }
    });

    function money(value) {
        const number = Number(String(value ?? 0).replace(/,/g, ''));
        return (isNaN(number) ? 0 : number).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function initSelect2() {
        const select2Config = {
            width: 'resolve',
            dropdownAutoWidth: false,
            minimumResultsForSearch: Infinity
        };

        if ($.fn.select2) {
            $('#filterMonth').select2(select2Config);
            $('#filterYear').select2(select2Config);
            $('#filterCutoff').select2(select2Config);
        }
    }

    function initDataTable() {
        deductionTable = $('#deductionTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: "<'dt-scroll'tr>",
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            columnDefs: [
                {
                    targets: [2],
                    className: 'text-end',
                    render: function (data) {
                        return money(data);
                    }
                }
            ]
        });

        window.LeaveCreditDataTableFooter?.bind(deductionTable);
    }

    function bindEvents() {
        $('#deductionSearch').on('keyup', function () {
            deductionTable.search(this.value).draw();
        });

        $('#btnPrint').on('click', function () {
            if (!DEDUCTION_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to print this report.', 'warning');
                } else {
                    alert('You do not have permission to print this report.');
                }
                return;
            }

            window.print();
        });

        $('#btnDownload').on('click', function () {
            if (!DEDUCTION_PERMISSIONS.download) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to download this report.', 'warning');
                } else {
                    alert('You do not have permission to download this report.');
                }
                return;
            }

            if (!DEDUCTION_ROUTES.download) {
                console.error('Deduction Salary download route is missing.');
                return;
            }

            const queryString = $.param({
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val()
            });

            window.location = `${DEDUCTION_ROUTES.download}?${queryString}`;
        });

        $('#filterMonth, #filterYear, #filterCutoff').on('change', function () {
            loadDeductions();
        });
    }

    function loadDeductions() {
        if (!DEDUCTION_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        if (!DEDUCTION_ROUTES.list) {
            console.error('Deduction Salary list route is missing.');
            renderTable([]);
            return;
        }

        $.ajax({
            url: DEDUCTION_ROUTES.list,
            type: 'GET',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': DEDUCTION_CSRF
            },
            data: {
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val()
            },
            success: function (response) {
                renderTable(response.data || []);
            },
            error: function (xhr) {
                console.log('LIST ERROR:', xhr.status, xhr.responseText);
                renderTable([]);
            }
        });
    }

    function renderTable(rows) {
        deductionTable.clear();

        rows.forEach(function (row, index) {
            deductionTable.row.add([
                index + 1,
                row.employee_name ?? '',
                row.amount ?? 0,
                row.deduction_name ?? ''
            ]);
        });

        deductionTable.draw();
    }

    window.loadDtrPostDeductionSalary = loadDeductions;

})(jQuery);
