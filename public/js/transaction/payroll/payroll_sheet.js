// /public/js/transaction/payroll/payroll_sheet.js
const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let payrollSheetTable = null;
let payrollSheetRequestSequence = 0;

$(document).ready(function () {
    initPayrollSheetSelect2();
    bindPayrollSheetEvents();
    applyPayrollSheetPermissions();

    if (PERMISSIONS.view) {
        loadPayrollSheet();
    } else {
        setPayrollSheetStatus('You do not have permission to view payroll sheet.', true);
        destroyPayrollSheetTable();
    }
});

function initPayrollSheetSelect2() {
    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if ($.fn.select2) {
        $('#psBranch').select2({ ...select2Config, placeholder: 'All Branch', allowClear: true });
        $('#psDept').select2({ ...select2Config, placeholder: 'All Department', allowClear: true });
        $('#psMonth').select2({ ...select2Config, minimumResultsForSearch: Infinity });
        $('#psYear').select2({ ...select2Config, minimumResultsForSearch: Infinity });
        $('#psCutoff').select2({ ...select2Config, minimumResultsForSearch: Infinity });
    }
}

function bindPayrollSheetEvents() {
    $('#psBranch, #psDept, #psMonth, #psYear, #psCutoff, #psOnHold').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        loadPayrollSheet();
    });

    $('#payrollSheetSearch').on('keyup', function () {
        if (payrollSheetTable) {
            payrollSheetTable.search(this.value).draw();
        }
    });

    $('#btnReleasePayrollSheet').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        payrollSheetAjax({
            method: 'POST',
            url: ROUTES.release,
            data: { ...getPayrollSheetFilters(), _token: CSRF },
            successCallback: function (response) {
                Swal.fire('Released', response.message || 'Payroll released successfully.', 'success');
                loadPayrollSheet();
            }
        });
    });

    $('#btnPrintPayrollSheet').on('click', function () {
        if (!PERMISSIONS.view || !ROUTES.print) {
            return;
        }

        window.open(`${ROUTES.print}?${$.param(getPayrollSheetFilters())}`, '_blank');
    });

    $(document).on('click', '.payroll-sheet-download', function (e) {
        e.preventDefault();

        if (!PERMISSIONS.download || !ROUTES.download) {
            return;
        }

        const type = $(this).data('type');
        const url = ROUTES.download.replace('__TYPE__', String(type));

        window.location.href = `${url}?${$.param(getPayrollSheetFilters())}`;
    });

    $('#payrollSheetTable').on('change', '.js-toggle-hold', function () {
        if (!PERMISSIONS.edit) {
            $(this).prop('checked', !$(this).is(':checked'));
            return;
        }

        const checkbox = $(this);
        const employeeId = checkbox.data('employee-id');

        payrollSheetAjax({
            method: 'POST',
            url: ROUTES.toggleHold,
            data: {
                _token: CSRF,
                employee_id: employeeId,
                month: $('#psMonth').val(),
                year: $('#psYear').val(),
                cutoff: $('#psCutoff').val(),
                on_hold: checkbox.is(':checked') ? 1 : 0
            },
            successCallback: function () {
                loadPayrollSheet();
            },
            errorCallback: function () {
                loadPayrollSheet();
            }
        });
    });

    $(window).on('resize', function () {
        if (payrollSheetTable) {
            payrollSheetTable.columns.adjust().draw(false);
        }
    });
}

function applyPayrollSheetPermissions() {
    $('#btnReleasePayrollSheet').toggle(!!PERMISSIONS.create);
    $('#payrollSheetDownloadGroup').toggle(!!PERMISSIONS.download);
    $('#btnPrintPayrollSheet').toggle(!!PERMISSIONS.view);
    $('#payrollSheetSearch').prop('disabled', !PERMISSIONS.view);
    $('#psBranch, #psDept, #psMonth, #psYear, #psCutoff, #psOnHold').prop('disabled', !PERMISSIONS.view);
}

function getPayrollSheetFilters() {
    return {
        branch: $('#psBranch').val(),
        department: $('#psDept').val(),
        month: $('#psMonth').val(),
        year: $('#psYear').val(),
        cutoff: $('#psCutoff').val(),
        on_hold: $('#psOnHold').is(':checked') ? 1 : 0
    };
}

function loadPayrollSheet() {
    payrollSheetRequestSequence += 1;
    const currentRequest = payrollSheetRequestSequence;

    setPayrollSheetStatus('Loading payroll sheet...', true);

    payrollSheetAjax({
        method: 'GET',
        url: ROUTES.load,
        data: getPayrollSheetFilters(),
        successCallback: function (response) {
            if (currentRequest !== payrollSheetRequestSequence) {
                return;
            }

            renderPayrollSheetTable((response && response.data) || {
                columns: [],
                rows: [],
                totals: {}
            });
        },
        errorCallback: function () {
            if (currentRequest !== payrollSheetRequestSequence) {
                return;
            }

            destroyPayrollSheetTable();
            setPayrollSheetStatus('Failed to load payroll sheet.', true);
        }
    });
}

function renderPayrollSheetTable(payload) {
    destroyPayrollSheetTable();

    const columns = payload.columns || [];
    const rows = payload.rows || [];
    const totals = payload.totals || {};

    $('#payrollSheetTable thead').html(buildPayrollSheetHeader(columns));
    $('#payrollSheetTable tbody').html(buildPayrollSheetRows(columns, rows));
    $('#payrollSheetTable tfoot').empty();

    payrollSheetTable = $('#payrollSheetTable').DataTable({
        destroy: true,
        paging: true,
        searching: true,
        ordering: false,
        info: true,
        autoWidth: false,
        responsive: false,
        processing: false,
        lengthChange: true,
        pageLength: 10,
        scrollX: true,
        scrollCollapse: true,
        fixedHeader: false,
        fixedColumns: {
            leftColumns: 6,
            rightColumns: 1
        },
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: {
            emptyTable: 'No payroll rows found for the selected filters.'
        },
        columnDefs: [
            { targets: 0, className: 'text-center', width: '60px' },
            { targets: 1, className: 'text-center', width: '70px' },
            { targets: 2, width: '110px' },
            { targets: 3, width: '140px' },
            { targets: 4, width: '220px' },
            { targets: 5, width: '125px' },
            { targets: -1, width: '140px' }
        ],
        drawCallback: function () {
            appendPayrollSheetTotalRow(columns, totals);
            $('#payrollSheetTable .js-toggle-hold').prop('disabled', !PERMISSIONS.edit);
        }
    });

    if ($('#payrollSheetSearch').val()) {
        payrollSheetTable.search($('#payrollSheetSearch').val()).draw();
    } else {
        appendPayrollSheetTotalRow(columns, totals);
    }

    payrollSheetTable.columns.adjust().draw(false);
    setPayrollSheetStatus('', false);
}

function destroyPayrollSheetTable() {
    if ($.fn.DataTable.isDataTable('#payrollSheetTable')) {
        $('#payrollSheetTable').DataTable().destroy();
    }

    payrollSheetTable = null;
    $('#payrollSheetTable thead').empty();
    $('#payrollSheetTable tbody').empty();
    $('#payrollSheetTable tfoot').empty();
}

function buildPayrollSheetHeader(columns) {
    let html = '<tr>'
        + '<th class="ps-col-no text-center">No.</th>'
        + '<th class="ps-col-hold text-center">Hold</th>'
        + '<th class="ps-col-id">ID</th>'
        + '<th class="ps-col-acct">Acct #</th>'
        + '<th class="ps-col-name">Name</th>';

    columns.forEach(function (column, index) {
        html += `<th class="text-end${getPayrollSheetAmountColumnClass(index)}">${escapePayrollSheetHtml(column.label)}</th>`;
    });

    html += '<th class="text-end">Total Deduction</th>'
        + '<th class="text-end ps-col-total">Total</th>'
        + '</tr>';

    return html;
}

function buildPayrollSheetRows(columns, rows) {
    return rows.map(function (row) {
        let html = '<tr>'
            + `<td class="text-center ps-col-no">${row.no || ''}</td>`
            + `<td class="text-center ps-col-hold"><input type="checkbox" class="form-check-input js-toggle-hold" data-employee-id="${row.employee_id || ''}" ${Number(row.hold) === 1 ? 'checked' : ''} ${PERMISSIONS.edit ? '' : 'disabled'}></td>`
            + `<td class="ps-col-id">${escapePayrollSheetHtml(row.employee_code || '')}</td>`
            + `<td class="ps-col-acct">${escapePayrollSheetHtml(row.acct_no || '')}</td>`
            + `<td class="ps-col-name">${escapePayrollSheetHtml(row.employee_name || '')}</td>`;

        columns.forEach(function (column, index) {
            const value = ((row.cells || {})[column.key] || 0);
            html += `<td class="text-end num${getPayrollSheetAmountColumnClass(index)}">${formatPayrollSheetMoney(value)}</td>`;
        });

        html += `<td class="text-end num">${formatPayrollSheetMoney(row.deduction_total || 0)}</td>`
            + `<td class="text-end num fw-semibold ps-col-total">${formatPayrollSheetMoney(row.total || 0)}</td>`
            + '</tr>';

        return html;
    }).join('');
}

function buildPayrollSheetTotalRow(columns, totals) {
    let html = '<tr class="total-row">'
        + '<td class="ps-col-no"></td>'
        + '<td class="ps-col-hold"></td>'
        + '<td class="ps-col-id"></td>'
        + '<td class="ps-col-acct"></td>'
        + '<td class="text-center ps-col-name">Total</td>';

    columns.forEach(function (column, index) {
        html += `<td class="text-end num${getPayrollSheetAmountColumnClass(index)}">${formatPayrollSheetMoney((totals || {})[column.key] || 0)}</td>`;
    });

    html += `<td class="text-end num">${formatPayrollSheetMoney((totals || {}).deduction_total || 0)}</td>`
        + `<td class="text-end num ps-col-total">${formatPayrollSheetMoney((totals || {}).total || 0)}</td>`
        + '</tr>';

    return html;
}

function appendPayrollSheetTotalRow(columns, totals) {
    $('#payrollSheetTable tbody tr.total-row').remove();
    $('#payrollSheetTable tbody').append(buildPayrollSheetTotalRow(columns, totals));
}

function getPayrollSheetAmountColumnClass(index) {
    return index === 0 ? ' ps-col-salary' : '';
}

function formatPayrollSheetMoney(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    const safe = Number.isNaN(number) ? 0 : number;

    return safe.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function setPayrollSheetStatus(message, visible) {
    $('#payrollSheetStatus').text(message);
    $('#payrollSheetStatus').toggleClass('is-visible', !!visible);
}

function escapePayrollSheetHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function payrollSheetAjax(options) {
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
                return;
            }

            Swal.fire('Error', 'Something went wrong.', 'error');
        }
    });
}