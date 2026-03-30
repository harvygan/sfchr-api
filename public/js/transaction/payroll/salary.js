// /public/js/transaction/payroll/salary.js
const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let salaryGenerateModal = null;
let salaryDetailModal = null;
let salaryDT = null;
let salaryLoadTimer = null;
let salaryRequestCounter = 0;
let salaryColumns = [];

$(document).ready(function () {
    salaryGenerateModal = new bootstrap.Modal(document.getElementById('salaryGenerateModal'));
    salaryDetailModal = new bootstrap.Modal(document.getElementById('salaryDetailModal'));

    initSelect2();
    initEvents();
    applyPermissionControls();
    syncGenerateModalWithMainFilters();
    syncBaseDates();

    if (PERMISSIONS.view) {
        viewPayrollSalary();
    } else {
        renderSalaryRows([], []);
    }
});

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = { width: 'resolve', dropdownAutoWidth: false };

    $('#payBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
    $('#payDept').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
    $('#payMonth, #payYear, #payCutoff').select2({ ...s2Base, minimumResultsForSearch: Infinity });

    $('#genPayBranch').select2({
        ...s2Base,
        dropdownParent: $('#salaryGenerateModal'),
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#genPayDept').select2({
        ...s2Base,
        dropdownParent: $('#salaryGenerateModal'),
        placeholder: 'All Department',
        allowClear: true
    });

    $('#genPayMonth, #genPayYear, #genPayCutoff').select2({
        ...s2Base,
        dropdownParent: $('#salaryGenerateModal'),
        minimumResultsForSearch: Infinity
    });
}

function initEvents() {
    $('#paySalarySearch').on('keyup', function () {
        if (salaryDT) {
            salaryDT.search(this.value).draw();
        }
    });

    $('#payBranch, #payDept, #payMonth, #payYear, #payCutoff, #payOnHold').on('change', function () {
        autoLoadPayrollSalary();
    });

    $('#genPayMonth, #genPayYear, #genPayCutoff').on('change', function () {
        syncBaseDates();
    });

    $('#btnOpenSalaryGenerateModal').on('click', function () {
        openSalaryGenerateModal();
    });

    $('#btnStorePayrollSalary').on('click', function () {
        storePayrollSalary();
    });

    $('#btnSalaryPrint').on('click', function () {
        printPayroll();
    });

    $(document).on('click', '.btn-salary-download', function () {
        downloadPayroll($(this).data('type'));
    });

    $(document).on('click', '.btn-open-salary-generate', function () {
        openSalaryGenerateModal($(this).data('employeeId'), $(this).data('employeeName'));
    });

    $(document).on('click', '.btn-open-salary-detail', function () {
        openSalaryDetail($(this).data('employeeId'), $(this).data('columnKey'));
    });

    $(window).on('resize', function () {
        if (salaryDT) {
            salaryDT.columns.adjust().draw(false);
        }
    });
}

function applyPermissionControls() {
    if (!PERMISSIONS.create) {
        $('#btnOpenSalaryGenerateModal').prop('disabled', true).addClass('disabled');
        $('#btnStorePayrollSalary').prop('disabled', true).addClass('disabled');
    }

    if (!PERMISSIONS.download) {
        $('#btnSalaryDownload').prop('disabled', true).addClass('disabled');
        $('#btnSalaryPrint').prop('disabled', true).addClass('disabled');
        $('.btn-salary-download').prop('disabled', true).addClass('disabled');
    }
}

function autoLoadPayrollSalary() {
    clearTimeout(salaryLoadTimer);
    salaryLoadTimer = setTimeout(function () {
        viewPayrollSalary();
    }, 180);
}

function getPayrollFilters() {
    return {
        branch: $('#payBranch').val() || '',
        department: $('#payDept').val() || '',
        month: $('#payMonth').val() || '',
        year: $('#payYear').val() || '',
        cutoff: $('#payCutoff').val() || '',
        on_hold: $('#payOnHold').is(':checked') ? 1 : 0
    };
}

function getGenerateFilters() {
    return {
        generate_branch: $('#genPayBranch').val() || '',
        generate_department: $('#genPayDept').val() || '',
        generate_employee_id: $('#genEmployeeId').val() || '',
        month: $('#genPayMonth').val() || '',
        year: $('#genPayYear').val() || '',
        cutoff: $('#genPayCutoff').val() || '',
        on_hold: $('#payOnHold').is(':checked') ? 1 : 0,
        base_date_from: $('#baseDateFrom').val() || '',
        base_date_to: $('#baseDateTo').val() || ''
    };
}

function syncGenerateModalWithMainFilters() {
    setSelectValue('#genPayBranch', $('#payBranch').val());
    setSelectValue('#genPayDept', $('#payDept').val());
    setSelectValue('#genPayMonth', $('#payMonth').val());
    setSelectValue('#genPayYear', $('#payYear').val());
    setSelectValue('#genPayCutoff', $('#payCutoff').val());
}

function syncBaseDates() {
    const month = parseInt($('#genPayMonth').val() || $('#payMonth').val(), 10);
    const year = parseInt($('#genPayYear').val() || $('#payYear').val(), 10);
    const cutoff = String($('#genPayCutoff').val() || $('#payCutoff').val() || '1');

    if (!month || !year) {
        return;
    }

    const monthPadded = String(month).padStart(2, '0');
    const daysInMonth = new Date(year, month, 0).getDate();

    let fromDate = '';
    let toDate = '';

    if (cutoff === '1') {
        fromDate = `${year}-${monthPadded}-01`;
        toDate = `${year}-${monthPadded}-15`;
    } else if (cutoff === '2') {
        fromDate = `${year}-${monthPadded}-16`;
        toDate = `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}`;
    } else {
        fromDate = `${year}-${monthPadded}-01`;
        toDate = `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}`;
    }

    $('#baseDateFrom').val(fromDate);
    $('#baseDateTo').val(toDate);
}

function openSalaryGenerateModal(employeeId = '', employeeName = '') {
    if (!PERMISSIONS.create) {
        showAlert('Error', 'You do not have permission to generate payroll.', 'error');
        return;
    }

    syncGenerateModalWithMainFilters();
    syncBaseDates();

    $('#genEmployeeId').val(employeeId || '');

    if (employeeId) {
        $('#salaryGenerateModalTitle').text('Generate Payroll');
        $('#generateSingleEmployeeWrap').show();
        $('#generateSingleEmployeeName').text(employeeName || 'Employee');
        $('#generateScopeFilters').hide();
    } else {
        $('#salaryGenerateModalTitle').text('Generate Payroll');
        $('#generateSingleEmployeeWrap').hide();
        $('#generateSingleEmployeeName').text('');
        $('#generateScopeFilters').show();
    }

    salaryGenerateModal.show();
}

function renderSalaryHead(columns) {
    salaryColumns = columns || [];

    let html = '<tr>';
    html += '<th class="col-no">No.</th>';
    html += '<th class="col-name">Name</th>';

    salaryColumns.forEach(function (column, index) {
        const extraClass = index === 0 ? ' col-salary' : '';
        html += `<th class="text-end${extraClass}">${escapeHtml(column.label || '')}</th>`;
    });

    html += '<th class="text-end col-total">Total</th>';
    html += '</tr>';

    $('#salaryTable thead').html(html);
}

function rebuildSalaryTable(columns) {
    if ($.fn.DataTable.isDataTable('#salaryTable')) {
        $('#salaryTable').DataTable().destroy();
    }

    salaryDT = null;

    $('#payrollsalary .DTFC_LeftWrapper').remove();
    $('#payrollsalary .DTFC_RightWrapper').remove();

    renderSalaryHead(columns || []);
    $('#salaryTable tbody').empty();

    const defs = [
        { targets: 0, className: 'text-center', width: '70px' },
        { targets: 1, width: '260px' }
    ];

    (columns || []).forEach(function (_column, index) {
        defs.push({
            targets: index + 2,
            className: 'num',
            width: index === 0 ? '150px' : '130px'
        });
    });

    defs.push({
        targets: (columns || []).length + 2,
        className: 'num fw-semibold',
        width: '150px'
    });

    salaryDT = $('#salaryTable').DataTable({
        destroy: true,
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        scrollCollapse: true,
        fixedHeader: false,
        fixedColumns: {
            leftColumns: 3,
            rightColumns: 1
        },
        pageLength: 10,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: {
            emptyTable: 'No employee salary rows found.'
        },
        columnDefs: defs
    });
}

function renderSalaryRows(columns, list) {
    rebuildSalaryTable(columns || []);
    salaryDT.clear();

    (list || []).forEach(function (row, idx) {
        salaryDT.row.add(buildSalaryRow(row, idx, columns || []));
    });

    salaryDT.draw(false);
    salaryDT.columns.adjust().draw(false);

    if ($('#paySalarySearch').val()) {
        salaryDT.search($('#paySalarySearch').val()).draw();
    }
}

function buildSalaryRow(row, idx, columns) {
    const cells = [];

    cells.push(escapeHtml(String(row.no ?? (idx + 1))));
    cells.push(buildEmployeeButton(row));

    (columns || []).forEach(function (column) {
        cells.push(renderAmountCell(row, column));
    });

    cells.push(`<span class="value-text">${escapeHtml(formatMoney(row.total ?? 0))}</span>`);

    return cells;
}

function buildEmployeeButton(row) {
    const employeeId = escapeHtml(String(row.employee_id ?? ''));
    const employeeName = escapeHtml(row.employee_name ?? '');

    if (!PERMISSIONS.create) {
        return `<span class="employee-pill">${employeeName}</span>`;
    }

    return `
        <button
            type="button"
            class="employee-pill btn-open-salary-generate"
            data-employee-id="${employeeId}"
            data-employee-name="${employeeName}"
        >
            ${employeeName}
        </button>
    `;
}

function renderAmountCell(row, column) {
    const cell = row.cells?.[column.key] || {};
    const amount = Number(cell.amount ?? row.amounts?.[column.key] ?? 0);
    const text = cell.text || formatMoney(amount);

    if (amount <= 0) {
        return `<span class="value-zero">${escapeHtml(text)}</span>`;
    }

    if (cell.clickable && PERMISSIONS.view) {
        return `
            <button
                type="button"
                class="value-pill btn-open-salary-detail"
                data-employee-id="${escapeHtml(String(row.employee_id || 0))}"
                data-column-key="${escapeHtml(column.key || '')}"
            >
                ${escapeHtml(text)}
            </button>
        `;
    }

    return `<span class="value-text">${escapeHtml(text)}</span>`;
}

function viewPayrollSalary() {
    if (!PERMISSIONS.view) {
        renderSalaryRows([], []);
        return;
    }

    const requestId = ++salaryRequestCounter;

    doAjaxRequest({
        method: 'GET',
        url: ROUTES.load,
        data: getPayrollFilters(),
        successCallback: function (res) {
            if (requestId !== salaryRequestCounter) {
                return;
            }

            renderSalaryRows(res?.data?.columns || [], res?.data?.list || []);
        },
        errorCallback: function (xhr) {
            if (requestId !== salaryRequestCounter) {
                return;
            }

            renderSalaryRows([], []);
            showAlert('Error', xhr?.responseJSON?.message || 'Failed to load salary rows.', 'error');
        }
    });
}

function storePayrollSalary() {
    if (!PERMISSIONS.create) {
        showAlert('Error', 'You do not have permission to generate payroll.', 'error');
        return;
    }

    doAjaxRequest({
        method: 'POST',
        url: ROUTES.store,
        data: {
            _token: CSRF,
            ...getGenerateFilters()
        },
        successCallback: function (res) {
            showAlert('Generated', res?.message || 'Payroll generated.', 'success');
            salaryGenerateModal.hide();

            if (!$('#genEmployeeId').val()) {
                setSelectValue('#payBranch', $('#genPayBranch').val());
                setSelectValue('#payDept', $('#genPayDept').val());
            }

            setSelectValue('#payMonth', $('#genPayMonth').val());
            setSelectValue('#payYear', $('#genPayYear').val());
            setSelectValue('#payCutoff', $('#genPayCutoff').val());

            viewPayrollSalary();
        },
        errorCallback: function (xhr) {
            const serverMessage = xhr?.responseJSON?.error || xhr?.responseJSON?.message || 'Payroll generation failed.';
            showAlert('Error', serverMessage, 'error');
        }
    });
}

function openSalaryDetail(employeeId, columnKey) {
    if (!PERMISSIONS.view) {
        showAlert('Error', 'You do not have permission to view payroll detail.', 'error');
        return;
    }

    doAjaxRequest({
        method: 'GET',
        url: ROUTES.detail,
        data: {
            ...getPayrollFilters(),
            employee_id: employeeId,
            column: columnKey
        },
        successCallback: function (res) {
            const data = res?.data || {};
            const list = data.list || [];

            $('#salaryDetailTitle').text((data.label || 'Salary') + ' Breakdown');
            $('#salaryDetailEmployee').text(data.employee_name || 'Employee');
            $('#salaryDetailTotal').text(data.total_text || '0.00');

            if (!list.length) {
                $('#salaryDetailTbody').html(`
                    <tr>
                        <td colspan="3" class="text-center text-muted">No detail available.</td>
                    </tr>
                `);
            } else {
                let html = '';

                list.forEach(function (row) {
                    html += `
                        <tr>
                            <td>${escapeHtml(String(row.no ?? ''))}</td>
                            <td>${escapeHtml(row.title ?? '')}</td>
                            <td class="text-end">${escapeHtml(row.amount_text ?? '0.00')}</td>
                        </tr>
                    `;
                });

                $('#salaryDetailTbody').html(html);
            }

            salaryDetailModal.show();
        },
        errorCallback: function (xhr) {
            showAlert('Error', xhr?.responseJSON?.message || 'Failed to load salary detail.', 'error');
        }
    });
}

function downloadPayroll(type) {
    if (!PERMISSIONS.download) {
        showAlert('Error', 'You do not have permission to download payroll.', 'error');
        return;
    }

    const query = new URLSearchParams(getPayrollFilters()).toString();
    const url = String(ROUTES.download || '').replace('__TYPE__', type);

    window.location.href = `${url}?${query}`;
}

function printPayroll() {
    if (!PERMISSIONS.download) {
        showAlert('Error', 'You do not have permission to print payroll.', 'error');
        return;
    }

    const query = new URLSearchParams(getPayrollFilters()).toString();
    window.open(`${ROUTES.print}?${query}`, '_blank');
}

function doAjaxRequest(options) {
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

function showAlert(title, text, icon) {
    if (typeof Swal !== 'undefined' && Swal.fire) {
        Swal.fire(title, text, icon);
        return;
    }

    alert(text || title);
}

function setSelectValue(selector, value) {
    $(selector).val(value || '');

    if ($(selector).hasClass('select2-hidden-accessible')) {
        $(selector).trigger('change.select2');
    }

    $(selector).trigger('change');
}

function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
