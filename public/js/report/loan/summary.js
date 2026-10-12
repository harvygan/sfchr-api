const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let loanSummaryTable;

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
    loanSummaryTable = $('#loanSummaryTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        language: {
            emptyTable: 'No loan summary found.'
        },
        columnDefs: [
            {
                targets: [2, 3, 4],
                className: 'text-end',
                render: function (data) {
                    return money(data);
                }
            }
        ]
    });

    window.LeaveCreditDataTableFooter?.bind(loanSummaryTable);
}

function initializeSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2 = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterBranch').select2({ ...s2, placeholder: 'All Branch', allowClear: true });
    $('#filterDepartment').select2({ ...s2, placeholder: 'All Department', allowClear: true });
    $('#filterLoan').select2({ ...s2, placeholder: 'All Loan', allowClear: true });
}

function applyPermissionUI() {
    if (!PERMISSIONS.view) {
        $('#btnPrint').prop('disabled', true).addClass('disabled');
        $('#lsSearch').prop('disabled', true);
        $('#filterBranch, #filterDepartment, #filterLoan').prop('disabled', true);
    }

    if (!PERMISSIONS.download) {
        $('#btnDownload').hide().prop('disabled', true);
    }
}

function bindEvents() {
    $('#lsSearch').on('keyup', function () {
        loanSummaryTable.search(this.value).draw();
    });

    $('#btnPrint').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        window.print();
    });

    $('#btnDownload').on('click', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        window.location.href = `${ROUTES.download}?${buildParams()}`;
    });

    $('#filterBranch, #filterDepartment, #filterLoan').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadSummary();
    });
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

function money(value) {
    const num = toNum(value);

    if (num === 0) {
        return '0';
    }

    return num.toLocaleString(undefined, {
        minimumFractionDigits: 3,
        maximumFractionDigits: 3
    });
}

function buildParams() {
    return $.param({
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        loan_id: $('#filterLoan').val()
    });
}

function currentFilters() {
    return {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        loan_id: $('#filterLoan').val()
    };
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
    loanSummaryTable.clear();

    rows.forEach(function (row, index) {
        loanSummaryTable.row.add([
            row.no ?? (index + 1),
            row.employee_name ?? row.name ?? '',
            toNum(row.loan_amount ?? 0),
            toNum(row.amount_paid ?? 0),
            toNum(row.balance ?? 0)
        ]);
    });

    loanSummaryTable.draw(false);
}
