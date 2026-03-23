const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let leaveCreditSummaryTable;

$(document).ready(function () {
    initializeTable();
    initializeSelect2();
    applyPermissionUI();
    bindEvents();

    if (PERMISSIONS.view) {
        loadSummary();
    } else {
        render([]);
    }
});

function initializeTable() {
    leaveCreditSummaryTable = $('#leaveCreditSummaryTable').DataTable({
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
                targets: [2, 3, 4, 5, 6, 7, 8, 9, 10],
                className: 'text-end lcs-num',
                render: function (data) {
                    return numFmt(data);
                }
            },
            {
                targets: [0],
                className: 'text-start'
            },
            {
                targets: [1],
                className: 'text-start'
            }
        ],
        drawCallback: function () {
            $('#leaveCreditSummaryTable tbody tr.total-row').remove();

            const api = this.api();
            const sumTotal = api.column(7, { page: 'current' }).data()
                .reduce(function (a, b) {
                    return toNum(a) + toNum(b);
                }, 0);

            $(api.table().body()).append(`
                <tr class="total-row">
                    <td></td>
                    <td class="text-center fw-semibold">TOTAL</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td class="text-end fw-semibold">${numFmt(sumTotal)}</td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            `);
        }
    });
}

function initializeSelect2() {
    if (!$.fn.select2) {
        return;
    }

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

    $('#filterYear').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.view) {
        $('#btnRefresh').prop('disabled', true).addClass('disabled');
        $('#filterBranch').prop('disabled', true);
        $('#filterDepartment').prop('disabled', true);
        $('#filterYear').prop('disabled', true);
        $('#lcsSearch').prop('disabled', true);
    }

    if (!PERMISSIONS.download) {
        $('#btnDownload').hide().prop('disabled', true);
    }
}

function bindEvents() {
    $('#lcsSearch').on('keyup', function () {
        leaveCreditSummaryTable.search(this.value).draw();
    });

    $('#filterBranch, #filterDepartment, #filterYear').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadSummary();
    });

    $('#btnRefresh').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadSummary();
    });

    $('#btnDownload').on('click', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        window.location.href = `${ROUTES.download}?${buildParams()}`;
    });
}

function buildParams() {
    return $.param({
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        year: $('#filterYear').val()
    });
}

function currentFilters() {
    return {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        year: $('#filterYear').val()
    };
}

function ajaxRequestSafe(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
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

function toNum(value) {
    const num = Number(String(value ?? 0).replace(/,/g, ''));
    return isNaN(num) ? 0 : num;
}

function numFmt(value) {
    const num = toNum(value);

    if (num === 0) {
        return '0';
    }

    return num.toLocaleString(undefined, {
        minimumFractionDigits: 3,
        maximumFractionDigits: 3
    });
}

function updateYearHeaders() {
    const year = Number($('#filterYear').val());

    $('#thPrevRemVl').html((year - 1) + '<br>Rem.<br>VL');
    $('#thPrevRemSl').html((year - 1) + '<br>Rem.<br>SL');
}

function loadSummary() {
    updateYearHeaders();

    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.list,
        data: currentFilters(),
        successCallback: function (response) {
            render(response.data || []);
        },
        errorCallback: function () {
            render([]);
        }
    });
}

function render(rows) {
    leaveCreditSummaryTable.clear();

    rows.forEach(function (row, index) {
        leaveCreditSummaryTable.row.add([
            index + 1,
            row.employee_name ?? '',
            toNum(row.prev_rem_vl ?? 0),
            toNum(row.prev_rem_sl ?? 0),
            toNum(row.monthly_vl ?? 0),
            toNum(row.monthly_sl ?? 0),
            toNum(row.annually ?? 0),
            toNum(row.total ?? 0),
            toNum(row.used_vl ?? 0),
            toNum(row.used_sl ?? 0),
            toNum(row.rem_leave ?? 0)
        ]);
    });

    leaveCreditSummaryTable.draw(false);
}