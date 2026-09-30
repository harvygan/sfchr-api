const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let loanBranchTable;

$(document).ready(function () {
    initializeTable();
    initializeSelect2();
    applyPermissionUI();
    bindEvents();

    if (PERMISSIONS.view) {
        loadLoanOptions();
    } else {
        renderLoanOptions([]);
        render([]);
    }
});

function initializeTable() {
    loanBranchTable = $('#loanBranchTable').DataTable({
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
            emptyTable: 'No branch totals found.'
        },
        rowCallback: function (row, data) {
            if (String(data[1] ?? '').trim().toUpperCase() === 'T O T A L') {
                $(row).addClass('lb-total-row');
            } else {
                $(row).removeClass('lb-total-row');
            }
        },
        columnDefs: [
            {
                targets: 2,
                className: 'text-end lb-amt',
                render: function (data) {
                    return money(data);
                }
            }
        ]
    });

    window.LeaveCreditDataTableFooter?.bind(loanBranchTable);
}

function initializeSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterLoan').select2({
        ...select2Config,
        placeholder: 'All',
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

    $('#filterCutoff').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });
}

function reinitializeLoanSelect2() {
    if (!$.fn.select2) {
        return;
    }

    if ($('#filterLoan').hasClass('select2-hidden-accessible')) {
        $('#filterLoan').select2('destroy');
    }

    $('#filterLoan').select2({
        width: 'resolve',
        dropdownAutoWidth: false,
        placeholder: 'All',
        allowClear: true
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.view) {
        $('#btnView').prop('disabled', true).addClass('disabled');
        $('#btnPrint').prop('disabled', true).addClass('disabled');
        $('#btnDownload').prop('disabled', true).addClass('disabled');
        $('#lbSearch').prop('disabled', true);
        $('#filterLoan, #filterMonth, #filterYear, #filterCutoff').prop('disabled', true);
    }

    if (!PERMISSIONS.download) {
        $('#btnDownload').hide().prop('disabled', true);
    }
}

function bindEvents() {
    $('#lbSearch').on('keyup', function () {
        loanBranchTable.search(this.value).draw();
    });

    $('#btnView').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadLoanBranch();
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

    $('#filterLoan, #filterMonth, #filterYear, #filterCutoff').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadLoanBranch();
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
        loan_id: $('#filterLoan').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val()
    });
}

function currentFilters() {
    return {
        loan_id: $('#filterLoan').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val()
    };
}

function loadLoanOptions() {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.loans,
        data: {},
        successCallback: function (response) {
            renderLoanOptions(response.data || []);
            loadLoanBranch();
        },
        errorCallback: function () {
            renderLoanOptions([]);
            loadLoanBranch();
        }
    });
}

function renderLoanOptions(rows) {
    const $loan = $('#filterLoan');

    $loan.empty().append('<option value="">All</option>');

    rows.forEach(function (row) {
        $loan.append(
            $('<option>', {
                value: row.id,
                text: row.name
            })
        );
    });

    $loan.val('');
    reinitializeLoanSelect2();
}

function loadLoanBranch() {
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
    loanBranchTable.clear();

    rows.forEach(function (row, index) {
        loanBranchTable.row.add([
            row.no ?? (index + 1),
            row.branch_name ?? row.branch ?? '',
            toNum(row.amount ?? 0)
        ]);
    });

    loanBranchTable.draw(false);
}
