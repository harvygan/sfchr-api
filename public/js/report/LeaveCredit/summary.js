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
                targets: [3, 4, 5, 6, 7, 8, 9, 10],
                className: 'text-end lcs-num'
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

function loadSummary() {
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
            escapeHtml(row.employee_name ?? ''),
            `<div class="fw-semibold">${escapeHtml(row.status ?? 'Not Initialized')}</div>
             <small class="text-muted">${escapeHtml(row.source_display ?? row.source_label ?? row.policy_name_snapshot ?? '—')}</small>`,
            bucketCell(row.opening_vl, row.opening_sl, row.opening_sil, row.is_sil_aware),
            bucketCell(row.accrued_vl, row.accrued_sl, row.accrued_sil, row.is_sil_aware),
            bucketCell(row.adjustment_vl, row.adjustment_sl, row.adjustment_sil, row.is_sil_aware),
            bucketCell(row.earned_vl, row.earned_sl, row.earned_sil, row.is_sil_aware),
            bucketCell(row.consumed_vl, row.consumed_sl, row.consumed_sil, row.is_sil_aware),
            bucketCell(row.monetized_vl, row.monetized_sl, row.monetized_sil, row.is_sil_aware),
            bucketCell(row.remaining_vl, row.remaining_sl, row.remaining_sil, row.is_sil_aware),
            bucketCell(row.available_vl, row.available_sl, row.available_sil, row.is_sil_aware),
            `PHP ${toNum(row.remaining_leave_value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`,
            escapeHtml(row.as_of_date ?? '—')
        ]);
    });

    leaveCreditSummaryTable.draw(false);
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function displayNum(value) {
    return value === null || value === undefined || value === '' ? '—' : numFmt(value);
}

function pairCell(vl, sl) {
    return `<div>VL: ${displayNum(vl)}</div><div>SL: ${displayNum(sl)}</div>`;
}

function bucketCell(vl, sl, sil, isSilAware) {
    const legacy = pairCell(vl, sl);
    return isSilAware ? `${legacy}<div>SIL: ${displayNum(sil)}</div>` : legacy;
}
