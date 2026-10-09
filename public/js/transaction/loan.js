const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let EMPLOYEE_MODAL_ROWS = [];
let loanDT = null;
let employeeDT = null;
let loanTimer = null;

function ajaxRequestCompat(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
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

function money(n) {
    const x = parseFloat(n ?? 0);
    return x.toLocaleString(undefined, {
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

function escapeJs(str) {
    return String(str ?? '')
        .replaceAll('\\', '\\\\')
        .replaceAll("'", "\\'");
}

function handleAjaxValidation(xhr, fallbackMessage) {
    if (xhr?.status === 422) {
        let msg = '';
        Object.values(xhr.responseJSON?.errors || {}).forEach(function (arr) {
            msg += (arr?.[0] || '') + '<br>';
        });

        Swal.fire('Validation Error', msg || fallbackMessage, 'error');
        return;
    }

    Swal.fire('Error', xhr?.responseJSON?.message ?? fallbackMessage, 'error');
}

function initDataTables() {
    loanDT = $('#loanTable').DataTable({
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        layout: {
            topStart: null,
            topEnd: null,
            bottomStart: null,
            bottomEnd: null
        },
        pageLength: 25,
        language: {
            emptyTable: 'No loan records found.'
        }
    });

    window.LeaveCreditDataTableFooter?.bind(loanDT);

    employeeDT = $('#employeeTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: -1, orderable: false, searchable: false, className: 'text-center' }
        ]
    });
}

function initLoanSelect2() {
    if (!$.fn.select2) return;

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if (!$('#loanDeduction').hasClass('select2-hidden-accessible')) {
        $('#loanDeduction').select2({
            ...s2Base,
            placeholder: 'All',
            allowClear: true
        });
    }

    if (!$('#m_deduction').hasClass('select2-hidden-accessible')) {
        $('#m_deduction').select2({
            ...s2Base,
            dropdownParent: $('#loanModal')
        });
    }

    if (!$('#m_status').hasClass('select2-hidden-accessible')) {
        $('#m_status').select2({
            ...s2Base,
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#loanModal')
        });
    }

    if (!$('#e_deduction').hasClass('select2-hidden-accessible')) {
        $('#e_deduction').select2({
            ...s2Base,
            dropdownParent: $('#editLoanModal')
        });
    }

    if (!$('#e_status').hasClass('select2-hidden-accessible')) {
        $('#e_status').select2({
            ...s2Base,
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#editLoanModal')
        });
    }

    if (!$('#selloancoverage').hasClass('select2-hidden-accessible')) {
        $('#selloancoverage').select2({
            ...s2Base,
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#deductionScheduleModal')
        });
    }

    if (!$('#employeeFilterBranch').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterBranch').select2({
            ...s2Base,
            placeholder: 'All Branch',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });
    }

    if (!$('#employeeFilterDepartment').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterDepartment').select2({
            ...s2Base,
            placeholder: 'All Department',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });
    }
}

function filters() {
    return {
        deduction_id: $('#loanDeduction').val(),
        date_from: $('#loanDateFrom').val(),
        date_to: $('#loanDateTo').val()
    };
}

function loanAutoLoad() {
    clearTimeout(loanTimer);
    loanTimer = setTimeout(function () {
        loadLoans();
    }, 150);
}

function loadDeductionOptions() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.deductions,
        successCallback: function (res) {
            const list = res.data?.list || [];
            const optFilter = ['<option value="">All</option>']
                .concat(list.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`))
                .join('');

            $('#loanDeduction').html(optFilter).trigger('change.select2');

            const optModal = ['<option value=""></option>']
                .concat(list.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`))
                .join('');

            $('#m_deduction').html(optModal).trigger('change.select2');
            $('#e_deduction').html(optModal).trigger('change.select2');
        },
        errorCallback: function () {
            Swal.fire('Error', 'Failed to load deductions.', 'error');
        }
    });
}

function buildLoanActionButtons(row) {
    const buttons = [];

    if (PERMISSIONS.edit) {
        buttons.push(`
            <button
                class="btn btn-sm btn-outline-success table-action btn-edit-loan"
                type="button"
                title="Edit"
                data-id="${escapeHtml(row.lid ?? '')}">
                <i class="fas fa-edit"></i>
            </button>
        `);

        buttons.push(`
            <button
                class="btn btn-sm btn-outline-warning table-action btn-schedule-loan"
                type="button"
                title="Deduction Schedule"
                data-id="${escapeHtml(row.lid ?? '')}">
                <i class="fas fa-calendar-week"></i>
            </button>
        `);
    }

    if (PERMISSIONS.delete) {
        buttons.push(`
            <button
                class="btn btn-sm btn-outline-danger table-action btn-delete-loan"
                type="button"
                title="Delete"
                data-id="${escapeHtml(row.lid ?? '')}">
                <i class="fas fa-trash"></i>
            </button>
        `);
    }

    if (!buttons.length) {
        return `<span class="text-muted small">No Access</span>`;
    }

    return `<div class="d-inline-flex gap-1">${buttons.join('')}</div>`;
}

function loadLoans() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.load,
        data: filters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map((r, idx) => {
                const remMonths = Number(r.rem_months ?? 0);
                const remHtml = remMonths < 0
                    ? `<div class="num rem-neg">${escapeHtml(remMonths)}</div>`
                    : `<div class="num">${escapeHtml(remMonths)}</div>`;

                return [
                    idx + 1,
                    escapeHtml(r.name ?? ''),
                    escapeHtml(r.account_no ?? ''),
                    `<div class="num">${money(r.amount ?? 0)}</div>`,
                    `<div class="num">${escapeHtml(r.no_months ?? 0)}</div>`,
                    escapeHtml(r.start_month ?? ''),
                    escapeHtml(r.end_month ?? ''),
                    remHtml,
                    buildLoanActionButtons(r)
                ];
            });

            loanDT.clear().rows.add(rows).draw(false);
        },
        errorCallback: function () {
            loanDT.clear().draw(false);
            Swal.fire('Error', 'Unable to load loans.', 'error');
        }
    });
}

function hydrateEmployeeFilters() {
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDept = $('#employeeFilterDepartment').val();

    const branchMap = new Map();
    const deptMap = new Map();

    EMPLOYEE_MODAL_ROWS.forEach(function (r) {
        const branchId = String(r.branch_id ?? '');
        const branchName = r.branch ?? '';
        if (branchId && branchName) {
            branchMap.set(branchId, branchName);
        }

        const deptId = String(r.department_id ?? '');
        const deptName = r.department ?? '';
        if (deptId && deptName) {
            deptMap.set(deptId, deptName);
        }
    });

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    Array.from(branchMap.entries())
        .sort((a, b) => a[1].localeCompare(b[1]))
        .forEach(([id, name]) => {
            $('#employeeFilterBranch').append(new Option(name, id, false, false));
        });

    Array.from(deptMap.entries())
        .sort((a, b) => a[1].localeCompare(b[1]))
        .forEach(([id, name]) => {
            $('#employeeFilterDepartment').append(new Option(name, id, false, false));
        });

    if (currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length) {
        $('#employeeFilterBranch').val(currentBranch);
    } else {
        $('#employeeFilterBranch').val('');
    }

    if (currentDept && $('#employeeFilterDepartment option[value="' + currentDept + '"]').length) {
        $('#employeeFilterDepartment').val(currentDept);
    } else {
        $('#employeeFilterDepartment').val('');
    }

    $('#employeeFilterBranch').trigger('change.select2');
    $('#employeeFilterDepartment').trigger('change.select2');
}

function renderEmployeeModalRows(rows) {
    employeeDT.clear();

    rows.forEach(function (e, idx) {
        const actionHtml = PERMISSIONS.create ? `
            <button
                type="button"
                class="btn btn-sm btn-outline-primary fw-semibold btn-pick-employee"
                data-id="${e.id ?? ''}"
                data-name="${escapeHtml(e.name ?? '')}">
                Select
            </button>
        ` : `<span class="text-muted small">No Access</span>`;

        employeeDT.row.add([
            idx + 1,
            e.emp_id_no ?? 'none',
            escapeHtml(e.name ?? ''),
            escapeHtml(e.designation ?? ''),
            escapeHtml(e.department ?? ''),
            escapeHtml(e.branch ?? ''),
            actionHtml
        ]);
    });

    employeeDT.draw(false);
    employeeDT.columns.adjust().draw(false);
}

function loadEmployees() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.employees,
        data: {
            q: $('#employeeModalSearch').val(),
            branch_id: $('#employeeFilterBranch').val(),
            department_id: $('#employeeFilterDepartment').val()
        },
        successCallback: function (res) {
            const list = res.data?.list || [];
            EMPLOYEE_MODAL_ROWS = list;
            hydrateEmployeeFilters();
            renderEmployeeModalRows(list);
            employeeDT.search($('#employeeModalSearch').val()).draw();
        },
        errorCallback: function () {
            EMPLOYEE_MODAL_ROWS = [];
            renderEmployeeModalRows([]);
            Swal.fire('Error', 'Failed to load employee list.', 'error');
        }
    });
}

function resetLoanModal() {
    $('#loanForm')[0].reset();
    $('#m_id').val('');
    $('#m_emp_id').val('');
    $('#m_emp_name').val('');
    $('#m_account_no').val('');
    $('#m_amount').val('');
    $('#m_no_months').val('');
    $('#m_rem_months').val(0);
    $('#loanModalTitle').text('Add Loan');
    $('#loanSaveBtn').html('<i class="fas fa-save me-1" aria-hidden="true"></i> Save Loan');
    $('#m_loan_date').val(new Date().toISOString().slice(0, 10));

    $('#m_deduction').val('').trigger('change.select2');
    $('#m_status').val('').trigger('change.select2');
}

function openLoanModal() {
    if (!PERMISSIONS.create) return;

    resetLoanModal();
    initLoanSelect2();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('loanModal')).show();
}

function saveLoan() {
    if (!PERMISSIONS.create) return;

    const payload = {
        _token: CSRF,
        deduction_id: $('#m_deduction').val(),
        emp_id: $('#m_emp_id').val(),
        status: $('#m_status').val(),
        account_no: $('#m_account_no').val(),
        amount: $('#m_amount').val(),
        no_months: $('#m_no_months').val(),
        loan_date: $('#m_loan_date').val()
    };

    if (!payload.emp_id) {
        Swal.fire('Oops', 'Please select an employee name.', 'warning');
        return;
    }

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.store,
        data: payload,
        successCallback: function (res) {
            Swal.fire('Saved', res.message ?? 'Loan saved.', 'success');
            bootstrap.Modal.getInstance(document.getElementById('loanModal'))?.hide();
            loadLoans();
        },
        errorCallback: function (xhr) {
            handleAjaxValidation(xhr, 'Save failed.');
        }
    });
}

function editLoan(lid) {
    if (!PERMISSIONS.edit) return;

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.get,
        data: { id: lid },
        successCallback: function (res) {
            const loan = res.data?.[0];
            if (!loan) {
                Swal.fire('Error', 'Loan record not found.', 'error');
                return;
            }

            initLoanSelect2();

            $('#e_id').val(loan.lid);
            $('#e_deduction').val(String(loan.deduction_id ?? '')).trigger('change.select2');
            $('#e_emp_id').val(loan.em_id);
            $('#e_emp_name').val(loan.name ?? '');
            $('#e_account_no').val(loan.account_no ?? '');
            $('#e_amount').val(loan.amount ?? '');
            $('#e_no_months').val(loan.no_months ?? '');
            $('#e_rem_months').val(loan.rem_months ?? 0);
            $('#e_status').val(String(loan.status ?? '')).trigger('change.select2');
            $('#e_loan_date').val(loan.loan_date ?? '');

            bootstrap.Modal.getOrCreateInstance(document.getElementById('editLoanModal')).show();
        },
        errorCallback: function (xhr) {
            handleAjaxValidation(xhr, 'Failed to fetch loan data.');
        }
    });
}

function updateLoan() {
    if (!PERMISSIONS.edit) return;

    const payload = {
        _token: CSRF,
        id: $('#e_id').val(),
        deduction_id: $('#e_deduction').val(),
        emp_id: $('#e_emp_id').val(),
        status: $('#e_status').val(),
        account_no: $('#e_account_no').val(),
        amount: $('#e_amount').val(),
        no_months: $('#e_no_months').val(),
        loan_date: $('#e_loan_date').val()
    };

    if (!payload.id) {
        Swal.fire('Oops', 'No loan selected.', 'warning');
        return;
    }

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.update,
        data: payload,
        successCallback: function (res) {
            Swal.fire('Updated', res.message ?? 'Loan updated.', 'success');
            bootstrap.Modal.getInstance(document.getElementById('editLoanModal'))?.hide();
            loadLoans();
        },
        errorCallback: function (xhr) {
            handleAjaxValidation(xhr, 'Update failed.');
        }
    });
}

function pickEmployee(id, name) {
    $('#m_emp_id').val(id);
    $('#m_emp_name').val($('<div>').html(name).text());
    bootstrap.Modal.getInstance(document.getElementById('employeeModal'))?.hide();
}

const LOAN_SCHEDULE_PERIODS = {
    cutoff: [
        { value: 1, label: '15th Cut-off', shortLabel: '15th', tone: 'primary' },
        { value: 2, label: '30th Cut-off', shortLabel: '30th', tone: 'success' }
    ],
    weekly: [
        { value: 1, label: '1st Week', shortLabel: '1st Week', tone: 'weekly' },
        { value: 2, label: '2nd Week', shortLabel: '2nd Week', tone: 'weekly' },
        { value: 3, label: '3rd Week', shortLabel: '3rd Week', tone: 'weekly' },
        { value: 4, label: '4th Week', shortLabel: '4th Week', tone: 'weekly' }
    ]
};

let ACTIVE_SCHEDULE_CONFIG = {
    coverageType: 'cutoff',
    selectedPeriods: [1, 2]
};

function schedulePeriodDefinitions(coverageType = ACTIVE_SCHEDULE_CONFIG.coverageType, selectedPeriods = ACTIVE_SCHEDULE_CONFIG.selectedPeriods) {
    const values = Array.isArray(selectedPeriods) && selectedPeriods.length
        ? selectedPeriods.map(Number).filter(Number.isFinite)
        : LOAN_SCHEDULE_PERIODS[coverageType].map((period) => period.value);

    return LOAN_SCHEDULE_PERIODS[coverageType].filter((period) => values.includes(period.value));
}

function scheduleStoragePeriod(coverageType, displayPeriod) {
    return coverageType === 'weekly' ? Number(displayPeriod) + 3 : Number(displayPeriod);
}

function scheduleDisplayPeriod(coverageType, storagePeriod) {
    return coverageType === 'weekly' ? Number(storagePeriod) - 3 : Number(storagePeriod);
}

function scheduleAmountForPeriod(row, period) {
    if (row?.deductions && Object.prototype.hasOwnProperty.call(row.deductions, String(period))) {
        return Number(row.deductions[String(period)]) || 0;
    }

    if (Number(period) === 1) return Number(row?.deduction_15) || 0;
    if (Number(period) === 2) return Number(row?.deduction_30) || 0;
    return 0;
}

function allocateScheduleAmount(amount, count) {
    const totalCents = Math.round((Number(amount) || 0) * 100);
    if (!count || totalCents <= 0) return [];

    const baseCents = Math.floor(totalCents / count);
    const allocations = Array.from({ length: count }, () => baseCents);
    allocations[allocations.length - 1] += totalCents - (baseCents * count);

    return allocations.map((cents) => cents / 100);
}

function selectedSchedulePeriods() {
    return $('#schedPeriodOptions input[name="sched_period"]:checked')
        .map(function () { return Number($(this).val()); })
        .get()
        .filter(Number.isFinite)
        .sort((a, b) => a - b);
}

function renderSchedulePeriodOptions(coverageType, selectedPeriods) {
    const definitions = LOAN_SCHEDULE_PERIODS[coverageType] || LOAN_SCHEDULE_PERIODS.cutoff;
    const selected = (selectedPeriods?.length ? selectedPeriods : definitions.map((period) => period.value))
        .map(Number);

    $('#schedPeriodOptions').html(definitions.map((period) => `
        <label class="sched-period-option">
            <input type="checkbox" name="sched_period" value="${period.value}" ${selected.includes(period.value) ? 'checked' : ''}>
            <span>${escapeHtml(period.label)}</span>
        </label>
    `).join(''));
}

function renderScheduleSummary(schedule) {
    const definitions = schedulePeriodDefinitions();
    const totals = {};

    definitions.forEach((period) => {
        totals[period.value] = (schedule || []).reduce(
            (sum, row) => sum + scheduleAmountForPeriod(row, period.value),
            0
        );
    });

    $('#schedPeriodSummary').html(definitions.map((period) => `
        <div class="sched-inline-card ${period.tone}">
            <div class="label">${escapeHtml(period.label)}</div>
            <div class="value">${money(totals[period.value])}</div>
        </div>
    `).join(''));
}

function renderScheduleTableHeader() {
    const definitions = schedulePeriodDefinitions();
    const actionHeader = $('#btnDeleteAllSchedule').length
        ? $('#btnDeleteAllSchedule').prop('outerHTML')
        : 'Delete All';

    $('#reclistamorHead').html(`
        <tr>
            <th style="width:70px">No.</th>
            <th>Month</th>
            ${definitions.map((period) => `<th class="text-center">${escapeHtml(period.shortLabel)}</th>`).join('')}
            <th style="width:140px" class="text-center">${actionHeader}</th>
        </tr>
    `);
}

function renderSchedule(schedule) {
    const definitions = schedulePeriodDefinitions();
    const colspan = definitions.length + 3;
    renderScheduleTableHeader();
    renderScheduleSummary(schedule);

    if (!schedule.length) {
        $('#reclistamor tbody').html(`
            <tr>
                <td colspan="${colspan}" class="text-center text-muted">No schedule generated</td>
            </tr>
        `);
        return;
    }

    const loanId = $('#txtloanid').val();
    const html = schedule.map((row, idx) => {
        const actionHtml = PERMISSIONS.edit
            ? `
                <button
                    type="button"
                    class="btn btn-sm btn-outline-danger btn-delete-schedule-row"
                    data-loan-id="${escapeHtml(loanId)}"
                    data-month="${escapeHtml(row.month)}"
                    title="Delete month"
                    aria-label="Delete ${escapeHtml(row.month)}">
                    <i class="fas fa-trash"></i>
                </button>
              `
            : `<span class="text-muted small">No Access</span>`;

        return `
            <tr>
                <td>${idx + 1}</td>
                <td>${escapeHtml(row.month)}</td>
                ${definitions.map((period) => `<td class="text-end">${money(scheduleAmountForPeriod(row, period.value))}</td>`).join('')}
                <td class="text-center">${actionHtml}</td>
            </tr>
        `;
    }).join('');

    $('#reclistamor tbody').html(html);
}

function deductionSchedule(loanId) {
    if (!PERMISSIONS.edit) return;

    $('#txtloanid').val(loanId);

    bootstrap.Modal.getOrCreateInstance(document.getElementById('deductionScheduleModal')).show();

    $('#reclistamor tbody').html(`
        <tr>
            <td colspan="${schedulePeriodDefinitions().length + 3}" class="text-center text-muted">Loading...</td>
        </tr>
    `);

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.scheduleLoad,
        data: { loan_id: loanId },
        successCallback: function (res) {
            const loan = res.data?.loan;
            const schedule = res.data?.schedule || [];

            if (!loan) {
                renderSchedule([]);
                return;
            }

            $('#txtschedname').val(loan.name ?? '');
            $('#txtschedloan').val(money(loan.amount ?? 0));
            $('#txtdeductotal').val(loan.monthly_amortization ?? 0);
            $('#txtschedsdate').val(loan.start_month ?? '');
            $('#txtschededate').val(loan.end_month ?? '');
            const coverageType = loan.coverage_type === 'weekly'
                ? 'weekly'
                : 'cutoff';
            const fallbackPeriods = coverageType === 'weekly'
                ? [1, 2, 3, 4]
                : (Number(loan.lperiod) === 1 ? [1] : Number(loan.lperiod) === 2 ? [2] : [1, 2]);
            const selectedPeriods = (loan.selected_periods || fallbackPeriods)
                .map(Number)
                .filter(Number.isFinite);

            ACTIVE_SCHEDULE_CONFIG = {
                coverageType,
                selectedPeriods: selectedPeriods.length ? selectedPeriods : fallbackPeriods
            };

            $('#selloancoverage').val(coverageType);
            renderSchedulePeriodOptions(coverageType, ACTIVE_SCHEDULE_CONFIG.selectedPeriods);
            $('#txtcalculatedmonths').val(loan.no_months ?? 0);

            renderSchedule(schedule);
        },
        errorCallback: function (xhr) {
            handleAjaxValidation(xhr, 'Unable to load schedule.');
        }
    });
}

function computemonth() {
    const loanAmount = parseFloat(String($('#txtschedloan').val()).replace(/,/g, '')) || 0;
    const monthlyAmort = parseFloat($('#txtdeductotal').val()) || 0;
    const coverageType = $('#selloancoverage').val() === 'weekly' ? 'weekly' : 'cutoff';
    const periods = selectedSchedulePeriods();
    const startMonth = $('#txtschedsdate').val();

    ACTIVE_SCHEDULE_CONFIG = {
        coverageType,
        selectedPeriods: periods
    };
    renderScheduleTableHeader();

    if (!loanAmount || !monthlyAmort || !startMonth || !periods.length) {
        $('#txtcalculatedmonths').val('');
        $('#txtschededate').val('');
        renderSchedule([]);
        return;
    }

    const months = Math.ceil(loanAmount / monthlyAmort);
    $('#txtcalculatedmonths').val(months);

    const [startYear, startMonthNum] = startMonth.split('-').map(Number);
    const endDate = new Date(startYear, startMonthNum - 1 + (months - 1), 1);
    const endYear = endDate.getFullYear();
    const endMonthNum = String(endDate.getMonth() + 1).padStart(2, '0');
    $('#txtschededate').val(`${endYear}-${endMonthNum}`);

    const rows = [];
    const allocations = allocateScheduleAmount(monthlyAmort, periods.length);

    for (let i = 0; i < months; i++) {
        const d = new Date(startYear, startMonthNum - 1 + i, 1);
        const month = String(d.getMonth() + 1).padStart(2, '0') + '/' + d.getFullYear();

        rows.push({
            month,
            deductions: Object.fromEntries(periods.map((period, index) => [period, allocations[index]]))
        });
    }

    renderSchedule(rows);
}

function savescheddeduction() {
    if (!PERMISSIONS.edit) return;

    const selectedPeriods = selectedSchedulePeriods();
    if (!selectedPeriods.length) {
        Swal.fire('Select a period', 'Choose at least one deduction period before saving.', 'warning');
        return;
    }

    const payload = {
        _token: CSRF,
        loan_id: $('#txtloanid').val(),
        coverage_type: ACTIVE_SCHEDULE_CONFIG.coverageType,
        selected_periods: selectedPeriods,
        period: ACTIVE_SCHEDULE_CONFIG.coverageType === 'weekly'
            ? (selectedPeriods[0] || 1) + 3
            : (selectedPeriods.length === 2 ? 3 : (selectedPeriods[0] || 1)),
        months: parseInt($('#txtcalculatedmonths').val(), 10) || 0,
        start_month: $('#txtschedsdate').val(),
        end_month: $('#txtschededate').val(),
        amortization: $('#txtdeductotal').val()
    };

    if (!payload.loan_id) {
        Swal.fire('Oops', 'No loan selected.', 'warning');
        return;
    }

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.scheduleSave,
        data: payload,
        successCallback: function (res) {
            Swal.fire('Saved', res.message ?? 'Schedule saved', 'success');
            deductionSchedule(payload.loan_id);
            loadLoans();
        },
        errorCallback: function (xhr) {
            handleAjaxValidation(xhr, 'Unable to save schedule');
        }
    });
}

function deleteLoanSchedule(loanId) {
    if (!PERMISSIONS.edit) return;

    if (!loanId) {
        Swal.fire('Oops', 'No loan selected.', 'warning');
        return;
    }

    Swal.fire({
        title: 'Delete entire schedule?',
        text: 'This will remove all deductions for this loan.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete all'
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.scheduleDelete,
            data: {
                _token: CSRF,
                loan_id: loanId
            },
            successCallback: function (res) {
                Swal.fire('Deleted', res.message ?? 'All schedule rows removed.', 'success');
                deductionSchedule(loanId);
                loadLoans();
            },
            errorCallback: function (xhr) {
                handleAjaxValidation(xhr, 'Unable to delete schedule');
            }
        });
    });
}

function deleteLoanScheduleRow(loanId, monthLabel) {
    if (!PERMISSIONS.edit) return;

    if (!loanId || !monthLabel) {
        Swal.fire('Oops', 'Invalid schedule row.', 'warning');
        return;
    }

    Swal.fire({
        title: 'Delete selected month?',
        text: 'This will remove all schedule entries for the selected month.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete'
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.scheduleDeleteRow,
            data: {
                _token: CSRF,
                loan_id: loanId,
                month_label: monthLabel
            },
            successCallback: function (res) {
                Swal.fire('Deleted', res.message ?? 'Schedule row deleted.', 'success');
                deductionSchedule(loanId);
                loadLoans();
            },
            errorCallback: function (xhr) {
                handleAjaxValidation(xhr, 'Unable to delete schedule row');
            }
        });
    });
}

function deleteLoan(id) {
    if (!PERMISSIONS.delete) return;

    Swal.fire({
        title: 'Are you sure?',
        text: 'This will delete the loan record!',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete it!'
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.delete,
            data: {
                _token: CSRF,
                id: id
            },
            successCallback: function (res) {
                Swal.fire('Deleted', res.message ?? 'Loan deleted.', 'success');
                loadLoans();
            },
            errorCallback: function (xhr) {
                handleAjaxValidation(xhr, 'Delete failed.');
            }
        });
    });
}

function bindEvents() {
    $('#loanSearch').on('input', function () {
        loanDT.search(this.value).draw();
    });

    $('#loanDeduction, #loanDateFrom, #loanDateTo').on('change', function () {
        loanAutoLoad();
    });

    $('#employeeModalSearch').on('keyup', function () {
        loadEmployees();
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        loadEmployees();
    });

    $('#btnAddLoan').on('click', function () {
        openLoanModal();
    });

    $('#btnPickEmployee').on('click', function () {
        $('#employeeModalSearch').val('');
        $('#employeeFilterBranch').val('').trigger('change.select2');
        $('#employeeFilterDepartment').val('').trigger('change.select2');
        loadEmployees();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('employeeModal')).show();
    });

    $('#loanSaveBtn').on('click', function () {
        saveLoan();
    });

    $('#editLoanSaveBtn').on('click', function () {
        updateLoan();
    });

    $('#btnSaveSchedule').on('click', function () {
        savescheddeduction();
    });

    $(document).on('click', '#btnDeleteAllSchedule', function () {
        deleteLoanSchedule($('#txtloanid').val());
    });

    $('#employeeModal').on('shown.bs.modal', function () {
        employeeDT.columns.adjust().draw(false);
    });

    $('#m_no_months').on('input', function () {
        $('#m_rem_months').val(this.value || 0);
    });

    $('#e_no_months').on('input', function () {
        $('#e_rem_months').val(this.value || 0);
    });

    $('#txtdeductotal, #txtschedsdate').on('input change', function () {
        computemonth();
    });

    $('#selloancoverage').on('change', function () {
        const coverageType = this.value === 'weekly' ? 'weekly' : 'cutoff';
        const selectedPeriods = LOAN_SCHEDULE_PERIODS[coverageType].map((period) => period.value);

        ACTIVE_SCHEDULE_CONFIG = { coverageType, selectedPeriods };
        renderSchedulePeriodOptions(coverageType, selectedPeriods);
        computemonth();
    });

    $('#schedPeriodOptions').on('change', 'input[name="sched_period"]', function () {
        ACTIVE_SCHEDULE_CONFIG.selectedPeriods = selectedSchedulePeriods();
        computemonth();
    });

    $('#employeeTable tbody').on('click', '.btn-pick-employee', function () {
        pickEmployee($(this).data('id'), $(this).data('name'));
    });

    $('#loanTable tbody').on('click', '.btn-edit-loan', function () {
        editLoan($(this).data('id'));
    });

    $('#loanTable tbody').on('click', '.btn-schedule-loan', function () {
        deductionSchedule($(this).data('id'));
    });

    $('#loanTable tbody').on('click', '.btn-delete-loan', function () {
        deleteLoan($(this).data('id'));
    });

    $('#reclistamor tbody').on('click', '.btn-delete-schedule-row', function () {
        deleteLoanScheduleRow($(this).data('loan-id'), $(this).data('month'));
    });
}

function setDefaultDates() {
    const today = new Date().toISOString().slice(0, 10);
    $('#loanDateFrom').val(today);
    $('#loanDateTo').val(today);
    $('#m_loan_date').val(today);
}

$(document).ready(function () {
    initDataTables();
    initLoanSelect2();
    bindEvents();
    setDefaultDates();
    renderSchedulePeriodOptions('cutoff', [1, 2]);
    renderScheduleTableHeader();

    if (PERMISSIONS.view) {
        loadDeductionOptions();
        loadEmployees();
        loadLoans();
    }
});
