const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};

let complianceTable = null;

$(document).ready(function () {
    initComplianceSelect2();
    initComplianceTable();
    bindComplianceEvents();
    applyCompliancePermissions();

    if (PERMISSIONS.view) {
        loadCompliancePreview();
    }
});

function initComplianceSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const config = {
        width: '100%',
        dropdownAutoWidth: false
    };

    $('#pcMonth, #pcYear, #pcPeriod, #pcBranch, #pcDepartment, #pcEmployee, #pcEmployeeType, #pcWorkCategory, #pcEmploymentStatus').select2(config);
}

function initComplianceTable() {
    complianceTable = $('#payrollComplianceTable').DataTable({
        processing: false,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: {
            emptyTable: 'No generated payroll compliance records found.'
        },
        columnDefs: [
            { targets: [4, 5, 6, 7], className: 'text-end' }
        ]
    });
}

function bindComplianceEvents() {
    $('#payrollComplianceSearch').on('keyup', function () {
        complianceTable?.search(this.value).draw();
    });

    $('#btnPayrollCompliancePreview').on('click', function () {
        loadCompliancePreview();
    });

    $('#btnPayrollComplianceExport').on('click', function () {
        if (!PERMISSIONS.export) {
            return;
        }

        window.location.href = `${ROUTES.export}?${$.param(getComplianceFilters())}`;
    });

    $('#pcMonth, #pcYear, #pcPeriod, #pcBranch, #pcDepartment, #pcEmployee, #pcEmployeeType, #pcWorkCategory, #pcEmploymentStatus, #pcDateFrom, #pcDateTo').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadCompliancePreview();
    });
}

function applyCompliancePermissions() {
    if (!PERMISSIONS.view) {
        $('#btnPayrollCompliancePreview').hide();
        $('#payrollComplianceSearch').prop('disabled', true);
        $('#pcMonth, #pcYear, #pcPeriod, #pcBranch, #pcDepartment, #pcEmployee, #pcEmployeeType, #pcWorkCategory, #pcEmploymentStatus, #pcDateFrom, #pcDateTo')
            .prop('disabled', true);
    }

    if (!PERMISSIONS.export) {
        $('#btnPayrollComplianceExport').hide();
    }
}

function getComplianceFilters() {
    return {
        month: $('#pcMonth').val(),
        year: $('#pcYear').val(),
        period_id: $('#pcPeriod').val(),
        date_from: $('#pcDateFrom').val(),
        date_to: $('#pcDateTo').val(),
        branch_id: $('#pcBranch').val(),
        department_id: $('#pcDepartment').val(),
        employee_id: $('#pcEmployee').val(),
        employee_type: $('#pcEmployeeType').val(),
        work_category: $('#pcWorkCategory').val(),
        employment_status: $('#pcEmploymentStatus').val()
    };
}

function loadCompliancePreview() {
    if (!PERMISSIONS.view) {
        renderComplianceRows([]);
        return;
    }

    $('#btnPayrollCompliancePreview').prop('disabled', true);

    $.ajax({
        method: 'GET',
        url: ROUTES.preview,
        data: getComplianceFilters(),
        headers: {
            Accept: 'application/json'
        },
        success: function (response) {
            renderComplianceRows(response?.data?.preview || []);
        },
        error: function (xhr) {
            renderComplianceRows([]);
            showComplianceError(xhr?.responseJSON?.message || 'Failed to load compliance preview.');
        },
        complete: function () {
            $('#btnPayrollCompliancePreview').prop('disabled', false);
        }
    });
}

function renderComplianceRows(rows) {
    complianceTable.clear();

    rows.forEach(function (row) {
        complianceTable.row.add([
            escapeComplianceHtml(row.employee_id || ''),
            escapeComplianceHtml(row.employee_name || ''),
            escapeComplianceHtml(row.department || ''),
            escapeComplianceHtml(row.payroll_period || ''),
            formatComplianceMoney(row.basic_salary || 0),
            formatComplianceMoney(row.gross_pay || 0),
            formatComplianceMoney(row.total_deductions || 0),
            formatComplianceMoney(row.net_pay || 0)
        ]);
    });

    complianceTable.draw(false);
    complianceTable.columns.adjust().draw(false);
}

function formatComplianceMoney(value) {
    const numeric = Number(value || 0);
    return numeric.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function escapeComplianceHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function showComplianceError(message) {
    if (typeof Swal !== 'undefined') {
        Swal.fire('Failed', message, 'error');
        return;
    }

    alert(message);
}
