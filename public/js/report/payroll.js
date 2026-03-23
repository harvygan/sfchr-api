const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let payrollTable = null;
let payrollColumns = [];
let payrollTotals = {};

$(document).ready(function () {
    initPayrollPage();
});

function initPayrollPage() {
    initSelect2();
    initPayrollTable();
    bindPayrollEvents();
    applyPermissionUI();

    if (!PERMISSIONS.view) {
        renderPayrollTable([], [], {});
        renderExpenseSummary([]);
        return;
    }

    loadPeriods();
}

function initSelect2() {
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

function bindPayrollEvents() {
    $('#payrollSearch').on('keyup', function () {
        if (payrollTable) {
            payrollTable.search(this.value).draw();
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

        window.print();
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

        window.location.href = ROUTES.download + '?' + buildPayrollParams();
    });

    $('#filterBranch, #filterDepartment, #filterOnHold').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        loadPayroll();
    });

    $('#filterMonth, #filterYear').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        loadPeriods();
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.download) {
        $('#btnDownload').hide();
    }

    if (!PERMISSIONS.view) {
        $('#btnPrintPage').hide();
        $('#payrollSearch').prop('disabled', true);
        $('#filterBranch').prop('disabled', true).trigger('change.select2');
        $('#filterDepartment').prop('disabled', true).trigger('change.select2');
        $('#filterMonth').prop('disabled', true).trigger('change.select2');
        $('#filterYear').prop('disabled', true).trigger('change.select2');
        $('#filterPeriod').prop('disabled', true).trigger('change.select2');
        $('#filterOnHold').prop('disabled', true);
    }
}

function buildPayrollParams() {
    return $.param({
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        period_id: $('#filterPeriod').val(),
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    });
}

function initPayrollTable() {
    payrollTable = $('#payrollTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        scrollCollapse: true,
        fixedColumns: {
            leftColumns: 5,
            rightColumns: 2
        },
        dom: "<'dt-scroll'tr>" +
             "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: {
            emptyTable: 'No data available in table'
        },
        columnDefs: [
            { targets: [4, 5, 6], className: 'text-end' }
        ]
    });
}

function rebuildPayrollTable(columns) {
    if ($.fn.DataTable.isDataTable('#payrollTable')) {
        payrollTable.destroy();
    }

    payrollColumns = Array.isArray(columns) ? columns : [];

    const $thead = $('#payrollTable thead');
    const $tbody = $('#payrollTable tbody');
    const $tfoot = $('#payrollTable tfoot');

    $tbody.empty();
    $tfoot.empty();

    if (!payrollColumns.length) {
        $thead.html(`
            <tr>
                <th width="70">No.</th>
                <th width="120">ID</th>
                <th width="180">Acct #</th>
                <th width="320">Name</th>
                <th width="160" class="text-end">Salary</th>
                <th width="160" class="text-end">Total Deduction</th>
                <th width="150" class="text-end">Total</th>
            </tr>
        `);
    } else {
        $thead.html(`
            <tr>
                <th width="70">No.</th>
                <th width="120">ID</th>
                <th width="180">Acct #</th>
                <th width="320">Name</th>
                ${payrollColumns.map(col => `<th class="text-end">${escapeHtml(col.name || '')}</th>`).join('')}
            </tr>
        `);
    }

    payrollTable = $('#payrollTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        scrollCollapse: true,
        fixedColumns: {
            leftColumns: 5,
            rightColumns: 2
        },
        dom: "<'dt-scroll'tr>" +
             "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: {
            emptyTable: 'No data available in table'
        },
        columnDefs: [
            {
                targets: payrollColumns.length
                    ? [...Array(payrollColumns.length).keys()].map(index => index + 4)
                    : [4, 5, 6],
                className: 'text-end'
            }
        ]
    });

    const searchValue = $('#payrollSearch').val();
    if (searchValue) {
        payrollTable.search(searchValue).draw();
    }
}

function loadPeriods() {
    payrollAjax({
        method: 'GET',
        url: ROUTES.periods,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val()
        },
        successCallback: function (response) {
            const rows = Array.isArray(response?.data) ? response.data : [];
            renderPeriods(rows);
        },
        errorCallback: function (xhr) {
            renderPeriods([]);
            renderPayrollTable([], [], {});
            renderExpenseSummary([]);
            handlePayrollAjaxError(xhr);
        }
    });
}

function renderPeriods(rows) {
    const $period = $('#filterPeriod');
    const previousValue = $period.val();

    if ($period.hasClass('select2-hidden-accessible')) {
        $period.select2('destroy');
    }

    $period.off('change.payrollPeriod select2:select.payrollPeriod');
    $period.empty();

    if (!Array.isArray(rows) || !rows.length) {
        $period.append('<option value="">No period</option>');
    } else {
        rows.forEach(function (row, index) {
            const selected = previousValue
                ? String(previousValue) === String(row.id)
                : index === 0;

            $period.append(
                $('<option>', {
                    value: row.id,
                    text: row.title,
                    selected: selected
                })
            );
        });
    }

    $period.select2({
        width: 'resolve',
        dropdownAutoWidth: false,
        minimumResultsForSearch: Infinity
    });

    $period.on('change.payrollPeriod select2:select.payrollPeriod', function () {
        loadPayroll();
    });

    loadPayroll();
}

function loadPayroll() {
    const periodId = $('#filterPeriod').val();

    if (!periodId) {
        renderPayrollTable([], [], {});
        renderExpenseSummary([]);
        return;
    }

    payrollAjax({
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
            const ok = response?.success === true || response?.status === true;

            if (!ok) {
                renderPayrollTable([], [], {});
                renderExpenseSummary([]);
                return;
            }

            const payload = response?.data || {};

            renderPayrollTable(
                payload.columns || [],
                payload.rows || [],
                payload.totals || {}
            );

            renderExpenseSummary(
                payload.expenses ||
                payload.expense_summary ||
                payload.expenseSummary ||
                payload.summary ||
                []
            );
        },
        errorCallback: function (xhr) {
            renderPayrollTable([], [], {});
            renderExpenseSummary([]);
            handlePayrollAjaxError(xhr);
        }
    });
}

function renderPayrollTable(columns, rows, totals) {
    const normalizedColumns = Array.isArray(columns) ? columns : [];
    const normalizedRows = Array.isArray(rows) ? rows : [];

    payrollTotals = totals || {};

    const existingColumnKeys = payrollColumns.map(item => item.key || item.name || item);
    const incomingColumnKeys = normalizedColumns.map(item => item.key || item.name || item);

    const needsRebuild = JSON.stringify(existingColumnKeys) !== JSON.stringify(incomingColumnKeys)
        || !$.fn.DataTable.isDataTable('#payrollTable');

    if (needsRebuild) {
        rebuildPayrollTable(normalizedColumns);
    }

    payrollTable.clear();

    if (!normalizedColumns.length) {
        normalizedRows.forEach(function (row, index) {
            payrollTable.row.add([
                row.no ?? (index + 1),
                escapeHtml(row.employee_code ?? ''),
                escapeHtml(row.acct_no ?? ''),
                escapeHtml(row.employee_name ?? ''),
                formatMoney(row.salary ?? row?.cells?.salary ?? 0),
                formatMoney(row.total_deduction ?? row?.cells?.total_deduction ?? 0),
                formatMoney(row.total ?? row?.cells?.total ?? 0)
            ]);
        });

        payrollTable.row.add([
            '',
            '',
            '',
            'TOTAL',
            formatMoney(payrollTotals.salary ?? 0),
            formatMoney(payrollTotals.total_deduction ?? 0),
            formatMoney(payrollTotals.total ?? 0)
        ]);
    } else {
        normalizedRows.forEach(function (row, index) {
            const cells = normalizedColumns.map(function (column) {
                let value = row?.cells?.[column.key];

                if (value === undefined || value === null) {
                    value = row?.[column.key];
                }

                if ((value === undefined || value === null) && column.key === 'total_deduction') {
                    value = row.total_deduction;
                }

                if ((value === undefined || value === null) && column.key === 'total') {
                    value = row.total;
                }

                return formatMoney(value ?? 0);
            });

            payrollTable.row.add([
                row.no ?? (index + 1),
                escapeHtml(row.employee_code ?? ''),
                escapeHtml(row.acct_no ?? ''),
                escapeHtml(row.employee_name ?? ''),
                ...cells
            ]);
        });

        payrollTable.row.add([
            '',
            '',
            '',
            'TOTAL',
            ...normalizedColumns.map(column => formatMoney(payrollTotals?.[column.key] ?? 0))
        ]);
    }

    payrollTable.draw(false);
    $('#payrollTable tbody tr:last').addClass('total-row');
}

function renderExpenseSummary(items) {
    const $box = $('#expenseSummary');
    const rows = Array.isArray(items) ? items : [];

    $box.empty();

    if (!rows.length) {
        $box.hide();
        return;
    }

    rows.forEach(function (item) {
        $box.append(`
            <div class="expense-row">
                <div class="label">${escapeHtml(item.label ?? item.name ?? item.title ?? '')}</div>
                <div class="amount">${formatMoney(item.amount ?? item.total ?? item.value ?? 0)}</div>
            </div>
        `);
    });

    $box.show();
}

function payrollAjax(options) {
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

function handlePayrollAjaxError(xhr) {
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

    alert('An error occurred while loading payroll data.');
}

function toNumber(value) {
    const normalized = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(normalized) ? 0 : normalized;
}

function formatMoney(value) {
    return toNumber(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}