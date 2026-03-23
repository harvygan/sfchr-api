const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let payslipTable = null;

$(document).ready(function () {
    initPayslipPage();
});

function initPayslipPage() {
    initPayslipTable();
    initPayslipSelect2();
    bindPayslipEvents();
    applyPayslipPermissions();

    if (!PERMISSIONS.view) {
        renderPayslipTable([]);
        return;
    }

    loadPayslipPeriods();
}

function initPayslipTable() {
    payslipTable = $('#payslipTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        columnDefs: [
            {
                targets: [3, 4, 5, 6, 7],
                className: 'text-end',
                render: function (data) {
                    return formatPayslipMoney(data);
                }
            },
            {
                targets: 8,
                orderable: false,
                searchable: false,
                className: 'text-center'
            }
        ],
        drawCallback: function () {
            const api = this.api();
            const sum = api.column(7, { page: 'current' }).data().reduce(function (a, b) {
                return toPayslipNumber(a) + toPayslipNumber(b);
            }, 0);

            const $tfoot = $(api.table().footer());
            const $cells = $tfoot.find('tr.total-row td');
            $cells.eq(7).html(formatPayslipMoney(sum));
        }
    });
}

function initPayslipSelect2() {
    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterBranch').select2({
        ...select2Config,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#filterDepartment').select2({
        ...select2Config,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#filterMonth').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterPeriod').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });
}

function bindPayslipEvents() {
    $('#payslipSearch').on('keyup', function () {
        if (payslipTable) {
            payslipTable.search(this.value).draw();
        }
    });

    $('#btnPrintPage').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        const periodId = $('#filterPeriod').val();
        if (!periodId) {
            alert('Please select a payroll period first.');
            return;
        }

        window.open(ROUTES.printAll + '?' + buildPayslipParams(), '_blank');
    });

    $('#btnDownload').on('click', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        const periodId = $('#filterPeriod').val();
        if (!periodId) {
            alert('Please select a payroll period first.');
            return;
        }

        window.location.href = ROUTES.download + '?' + buildPayslipParams();
    });

    $('#filterBranch, #filterDepartment, #filterOnHold').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        loadPayslips();
    });

    $('#filterMonth, #filterYear').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        loadPayslipPeriods();
    });

    $('#filterPeriod').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        loadPayslips();
    });

    $(document).on('click', '.btn-print-payslip', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        const employeeId = $(this).data('id') || 0;
        printPayslip(employeeId);
    });
}

function applyPayslipPermissions() {
    if (!PERMISSIONS.download) {
        $('#btnDownload').hide();
    }

    if (!PERMISSIONS.view) {
        $('#btnPrintPage').hide();
        $('#payslipSearch').prop('disabled', true);
        $('#filterBranch').prop('disabled', true).trigger('change.select2');
        $('#filterDepartment').prop('disabled', true).trigger('change.select2');
        $('#filterMonth').prop('disabled', true).trigger('change.select2');
        $('#filterYear').prop('disabled', true).trigger('change.select2');
        $('#filterPeriod').prop('disabled', true).trigger('change.select2');
        $('#filterOnHold').prop('disabled', true);
    }
}

function buildPayslipParams() {
    return $.param({
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        period_id: $('#filterPeriod').val(),
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    });
}

function loadPayslipPeriods() {
    requestPayslipAjax({
        method: 'GET',
        url: ROUTES.periods,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val()
        },
        successCallback: function (response) {
            renderPayslipPeriods(response?.data || []);
            loadPayslips();
        },
        errorCallback: function (xhr) {
            renderPayslipPeriods([]);
            renderPayslipTable([]);
            handlePayslipAjaxError(xhr);
        }
    });
}

function renderPayslipPeriods(rows) {
    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false,
        minimumResultsForSearch: Infinity
    };

    const $period = $('#filterPeriod');
    const previous = $period.val();

    if ($period.hasClass('select2-hidden-accessible')) {
        $period.select2('destroy');
    }

    $period.empty();

    if (!Array.isArray(rows) || !rows.length) {
        $period.append('<option value="">No period</option>');
    } else {
        rows.forEach(function (row, index) {
            const selected = previous ? String(previous) === String(row.id) : index === 0;

            $period.append(
                $('<option>', {
                    value: row.id,
                    text: row.title,
                    selected: selected
                })
            );
        });
    }

    $period.select2(select2Config);
}

function loadPayslips() {
    const periodId = $('#filterPeriod').val();

    if (!periodId) {
        renderPayslipTable([]);
        return;
    }

    requestPayslipAjax({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            period_id: periodId,
            on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
        },
        successCallback: function (response) {
            renderPayslipTable(response?.data || []);
        },
        errorCallback: function (xhr) {
            renderPayslipTable([]);
            handlePayslipAjaxError(xhr);
        }
    });
}

function renderPayslipTable(rows) {
    const data = Array.isArray(rows) ? rows : [];

    payslipTable.clear();

    data.forEach(function (row, index) {
        const accountNo = row.acct_no ?? 'N/A';
        const employeeName = row.employee_name ?? 'Unknown';
        const actionHtml = PERMISSIONS.view
            ? `
                <div class="d-flex justify-content-center">
                    <button class="btn btn-sm btn-success ps-action-btn btn-print-payslip" data-id="${row.id ?? 0}">
                        <i class="bi bi-printer"></i> Print
                    </button>
                </div>
            `
            : '';

        payslipTable.row.add([
            index + 1,
            escapePayslipHtml(accountNo),
            escapePayslipHtml(employeeName),
            toPayslipNumber(row.salary),
            toPayslipNumber(row.overtime),
            toPayslipNumber(row.benefits),
            toPayslipNumber(row.deduction),
            toPayslipNumber(row.total),
            actionHtml
        ]);
    });

    payslipTable.draw(false);
}

function printPayslip(employeeId) {
    const periodId = $('#filterPeriod').val();

    if (!periodId) {
        alert('Please select a payroll period first.');
        return;
    }

    const printUrl = String(ROUTES.print || '').replace('__EMPLOYEE_ID__', employeeId);
    window.open(printUrl + '?' + buildPayslipParams(), '_blank');
}

function requestPayslipAjax(options) {
    if (typeof ajaxRequest === 'function') {
        ajaxRequest(options);
        return;
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
        success: function (response) {
            if (typeof options.successCallback === 'function') {
                options.successCallback(response);
            }
        },
        error: function (xhr) {
            if (typeof options.errorCallback === 'function') {
                options.errorCallback(xhr);
            }
        }
    });
}

function handlePayslipAjaxError(xhr) {
    if (xhr && xhr.status === 401) {
        alert('Your session has expired. Please log in again.');
        window.location.reload();
        return;
    }

    if (xhr && xhr.status === 403) {
        alert('You are not authorized to access this report.');
        return;
    }

    if (xhr && xhr.status === 422) {
        return;
    }

    alert('An error occurred while loading payslip data.');
}

function toPayslipNumber(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(number) ? 0 : number;
}

function formatPayslipMoney(value) {
    return toPayslipNumber(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function escapePayslipHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}