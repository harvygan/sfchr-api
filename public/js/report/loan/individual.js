const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let loanTable;
let employeeTable;
let employeeModal;
let paymentModal;

$(document).ready(function () {
    initializeTables();
    initializeModals();
    initializeSelect2();
    applyPermissionUI();
    bindEvents();

    if (!PERMISSIONS.view) {
        renderEmployees([]);
        renderLoanHistory([]);
        renderPaymentHistoryRows([]);
    }
});

function initializeTables() {
    const loanDtDom = "<'dt-scroll'tr>";
    const modalDtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    loanTable = $('#loanHistoryTable').DataTable({
        processing: false,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: loanDtDom,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        language: {
            emptyTable: 'No loan history found.'
        },
        columnDefs: [
            {
                targets: [6, 7, 8],
                className: 'text-end',
                render: function (data) {
                    return money(data);
                }
            },
            {
                targets: [9],
                className: 'text-center',
                orderable: false,
                searchable: false
            }
        ]
    });

    window.LeaveCreditDataTableFooter?.bind(loanTable);

    employeeTable = $('#employeeTable').DataTable({
        processing: false,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: modalDtDom,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            {
                targets: -1,
                orderable: false,
                searchable: false,
                className: 'text-center'
            }
        ]
    });
}

function initializeModals() {
    employeeModal = new bootstrap.Modal(document.getElementById('employeeModal'));
    paymentModal = new bootstrap.Modal(document.getElementById('paymentHistoryModal'));
}

function initializeSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#employeeFilterBranch').select2({
        ...select2Config,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#employeeFilterDepartment').select2({
        ...select2Config,
        placeholder: 'All Department',
        allowClear: true
    });
}

function reinitializeEmployeeSelect2() {
    if (!$.fn.select2) {
        return;
    }

    if ($('#employeeFilterBranch').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterBranch').select2('destroy');
    }

    if ($('#employeeFilterDepartment').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterDepartment').select2('destroy');
    }

    initializeSelect2();
}

function applyPermissionUI() {
    if (!PERMISSIONS.view) {
        $('#btnOpenEmployeeModal').prop('disabled', true).addClass('disabled');
        $('#btnPrint').prop('disabled', true).addClass('disabled');
        $('#liSearch').prop('disabled', true);
        $('#employeeModalSearch').prop('disabled', true);
        $('#employeeFilterBranch, #employeeFilterDepartment').prop('disabled', true);
    }

    if (!PERMISSIONS.download) {
        $('#btnDownload').hide().prop('disabled', true);
    }
}

function bindEvents() {
    $('#liSearch').on('keyup', function () {
        loanTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function () {
        employeeTable.search(this.value).draw();
    });

    $('#btnOpenEmployeeModal').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        employeeModal.show();

        $('#employeeFilterBranch').val('').trigger('change.select2');
        $('#employeeFilterDepartment').val('').trigger('change.select2');

        loadEmployees();
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadEmployees();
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

        const employeeId = $('#employeeId').val();

        if (!employeeId) {
            alert('Please select an employee first.');
            return;
        }

        window.location.href = `${ROUTES.download}?${$.param({ employee_id: employeeId })}`;
    });

    $('#employeeTable tbody').on('click', 'button[data-pick="1"]', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        const id = $(this).data('id');
        const name = $(this).data('name');

        $('#employeeId').val(id);
        $('#employeeName').val(name);

        employeeModal.hide();
        loadLoanHistory();
    });

    $('#loanHistoryTable tbody').on('click', '.btn-payment-history', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        const employeeId = $('#employeeId').val();
        const fallbackEmployeeName = $('#employeeName').val();
        const loanId = $(this).data('loan-id');
        const fallbackLoanName = $(this).data('loan-name');

        if (!employeeId || !loanId) {
            alert('Unable to load payment history.');
            return;
        }

        $('#paymentEmployeeName').text(fallbackEmployeeName || '-');
        $('#paymentLoanName').text(fallbackLoanName || '-');
        $('#paymentHistoryBody').html(`
            <tr>
                <td colspan="14" class="text-center text-muted">Loading...</td>
            </tr>
        `);

        paymentModal.show();

        ajaxRequestSafe({
            method: 'GET',
            url: ROUTES.paymentHistory,
            data: {
                employee_id: employeeId,
                loan_id: loanId
            },
            successCallback: function (response) {
                $('#paymentEmployeeName').text(response.employee_name || fallbackEmployeeName || '-');
                $('#paymentLoanName').text(response.loan_name || fallbackLoanName || '-');
                renderPaymentHistoryRows(response.data || []);
            },
            errorCallback: function () {
                renderPaymentHistoryRows([]);
            }
        });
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

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function loadEmployees() {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.employeeList,
        data: {
            branch_id: $('#employeeFilterBranch').val(),
            department_id: $('#employeeFilterDepartment').val()
        },
        successCallback: function (response) {
            renderEmployees(response.data || []);
        },
        errorCallback: function () {
            renderEmployees([]);
        }
    });
}

function renderEmployees(rows) {
    employeeTable.clear();

    rows.forEach(function (row, index) {
        const employeeId = row.id ?? row.employee_id ?? '';
        const code = row.code ?? row.emp_code ?? row.id_number ?? '';
        const name = row.employee_name ?? row.name ?? '';
        const designation = row.designation ?? row.position ?? '';
        const department = row.department_name ?? row.department ?? '';
        const branch = row.branch_name ?? row.branch ?? '';

        if (branch && row.branch_id && !$('#employeeFilterBranch option[value="' + row.branch_id + '"]').length) {
            $('#employeeFilterBranch').append(new Option(branch, row.branch_id, false, false));
        }

        if (department && row.department_id && !$('#employeeFilterDepartment option[value="' + row.department_id + '"]').length) {
            $('#employeeFilterDepartment').append(new Option(department, row.department_id, false, false));
        }

        employeeTable.row.add([
            index + 1,
            code,
            name,
            designation,
            department,
            branch,
            `<button type="button"
                     class="btn btn-sm btn-outline-primary fw-semibold"
                     data-pick="1"
                     data-id="${employeeId}"
                     data-name="${escapeHtml(name)}">Select</button>`
        ]);
    });

    employeeTable.draw(false);
    reinitializeEmployeeSelect2();
}

function loadLoanHistory() {
    const employeeId = $('#employeeId').val();

    if (!employeeId) {
        loanTable.clear().draw(false);
        return;
    }

    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.history,
        data: { employee_id: employeeId },
        successCallback: function (response) {
            renderLoanHistory(response.data || []);
        },
        errorCallback: function () {
            renderLoanHistory([]);
        }
    });
}

function renderLoanHistory(rows) {
    loanTable.clear();

    rows.forEach(function (row, index) {
        const loanName = row.loan_name ?? row.loan ?? '';

        loanTable.row.add([
            row.no ?? (index + 1),
            row.date ?? row.trans_date ?? '',
            loanName,
            row.no_of_month ?? row.month_count ?? '',
            row.start ?? row.start_date ?? '',
            row.pay_end ?? row.end_date ?? '',
            toNum(row.loan_amount ?? 0),
            toNum(row.amount_paid ?? 0),
            toNum(row.balance ?? 0),
            `<button type="button"
                     class="btn btn-primary btn-sm btn-payment-history"
                     data-loan-id="${row.loan_id}"
                     data-loan-name="${escapeHtml(loanName)}">
                <i class="bi bi-upload"></i> Payment History
             </button>`
        ]);
    });

    loanTable.draw(false);
}

function renderPaymentHistoryRows(rows) {
    const $body = $('#paymentHistoryBody');
    $body.empty();

    if (!rows.length) {
        $body.html(`
            <tr>
                <td colspan="14" class="text-center text-muted">No payment history found.</td>
            </tr>
        `);
        return;
    }

    rows.forEach(function (row) {
        $body.append(`
            <tr>
                <td>${escapeHtml(row.year ?? '')}</td>
                <td>${money(row.jan ?? 0)}</td>
                <td>${money(row.feb ?? 0)}</td>
                <td>${money(row.mar ?? 0)}</td>
                <td>${money(row.apr ?? 0)}</td>
                <td>${money(row.may ?? 0)}</td>
                <td>${money(row.jun ?? 0)}</td>
                <td>${money(row.jul ?? 0)}</td>
                <td>${money(row.aug ?? 0)}</td>
                <td>${money(row.sep ?? 0)}</td>
                <td>${money(row.oct ?? 0)}</td>
                <td>${money(row.nov ?? 0)}</td>
                <td>${money(row.dec ?? 0)}</td>
                <td class="fw-semibold">${money(row.total ?? 0)}</td>
            </tr>
        `);
    });
}
