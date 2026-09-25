const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let monthlyTable;

$(document).ready(function () {
    initializeTable();
    initializeSelect2();
    applyPermissionUI();
    bindEvents();

    if (PERMISSIONS.view) {
        loadMonthly();
    } else {
        render([]);
    }
});

function initializeTable() {
    monthlyTable = $('#leaveCreditMonthlyTable').DataTable({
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
                targets: [2, 3, 4],
                className: 'text-end lcm-num',
                render: function (data) {
                    return numFmt(data);
                }
            }
        ]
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

    $('#filterDepartment').select2({
        ...select2Config,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#filterMonth').select2({
        ...select2Config,
        placeholder: 'All Month',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
        ...select2Config,
        placeholder: 'All Year',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.view) {
        $('#btnRefresh').prop('disabled', true).addClass('disabled');
        $('#filterDepartment').prop('disabled', true);
        $('#filterMonth').prop('disabled', true);
        $('#filterYear').prop('disabled', true);
        $('#lcmSearch').prop('disabled', true);
    }

    if (!PERMISSIONS.download) {
        $('#btnDownload').hide().prop('disabled', true);
    }
}

function bindEvents() {
    $('#lcmSearch').on('keyup', function () {
        monthlyTable.search(this.value).draw();
    });

    $('#filterDepartment, #filterMonth, #filterYear').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadMonthly();
    });

    $('#btnRefresh').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadMonthly();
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
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
    });
}

function currentFilters() {
    return {
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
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

function loadMonthly() {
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
    monthlyTable.clear();

    rows.forEach(function (row, index) {
        monthlyTable.row.add([
            index + 1,
            row.employee_name ?? '',
            toNum(row.vacation_leave ?? 0),
            toNum(row.sick_leave ?? 0),
            toNum(row.sil_leave ?? 0)
        ]);
    });

    monthlyTable.draw(false);
}
