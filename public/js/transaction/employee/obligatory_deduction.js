const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

if (window.location.pathname.includes('/transaction/employee/per_employee_deduction')) {
    const basePath = window.location.pathname.replace(/\/$/, '');

    ROUTES.personalOptions = ROUTES.personalOptions || `${basePath}/options`;
    ROUTES.personalList = ROUTES.personalList || `${basePath}/list`;
    ROUTES.personalSave = ROUTES.personalSave || `${basePath}/save`;
    ROUTES.personalDeactivate = ROUTES.personalDeactivate || `${basePath}/__ID__/deactivate`;
}

let obligDT = null;
let addDT = null;
let personalDT = null;
let currentColumns = [];
let currentAdditionalColumns = [];
let additionalModal = null;
let personalDeductionModal = null;

const TABLE_IDS = ['obligTable', 'additionalTable', 'personalDeductionTable'];
const stickySyncFrames = {};

function ajaxRequestCompat(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'Accept': 'application/json'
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

function setStatus(message, type = 'idle') {
    const $status = $('#odStatus');
    $status.text(message);

    if (type === 'loading') {
        $status.css('color', '#2563eb');
    } else if (type === 'success') {
        $status.css('color', '#16a34a');
    } else if (type === 'error') {
        $status.css('color', '#dc2626');
    } else {
        $status.css('color', '#64748b');
    }
}

function money(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    const finalValue = Number.isNaN(number) ? 0 : number;

    return finalValue.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function toNumber(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(number) ? 0 : number;
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function dtDom() {
    return "<'dt-scroll'tr>";
}

function buildMainHead(columns) {
    let html = `
      <tr id="obligHeadRow">
        <th class="col-no text-center">No.</th>
        <th class="col-name">Name</th>
        <th class="col-exempt text-center">Exempt</th>
        <th class="col-bs text-center">BS</th>
    `;

    columns.forEach(function (col) {
        html += `<th class="col-dynamic text-center">${escapeHtml(col.code ?? '')}</th>`;
    });

    html += `</tr>`;
    $('#obligHeadRow').replaceWith(html);
}

function buildAdditionalHead(columns) {
    let html = `
      <tr id="additionalHeadRow">
        <th class="col-no text-center">No.</th>
        <th class="col-name">Name</th>
    `;

    columns.forEach(function (col) {
        html += `<th class="col-dynamic text-center">${escapeHtml(col.code ?? '')}</th>`;
    });

    html += `</tr>`;
    $('#additionalHeadRow').replaceWith(html);
}

function rowIsExempt(row) {
    return row?.exempt === true
        || row?.exempt === 1
        || String(row?.exempt ?? '') === '1';
}

function makeExemptionCheckbox(row) {
    const disabled = PERMISSIONS.edit ? '' : 'disabled';
    const checked = rowIsExempt(row) ? 'checked' : '';

    return `
      <input
        type="checkbox"
        class="form-check-input obligatory-exemption"
        data-employee-id="${row.employee_id}"
        aria-label="Exempt ${escapeHtml(row.employee_name ?? '')} from automatic obligatory deductions"
        title="Exempt from automatic obligatory deductions; Additional amounts still apply"
        ${checked}
        ${disabled}
      >
    `;
}

function initMainTable() {
    if (!$('#obligTable').length) {
        return;
    }

    if ($.fn.DataTable.isDataTable('#obligTable')) {
        $('#obligTable').DataTable().destroy();
    }

    $('#obligTable tbody').empty();
    obligDT = null;

    obligDT = $('#obligTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No obligatory deduction records found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ],
        drawCallback: function () {
            queueTableSync('obligTable');
        },
        initComplete: function () {
            queueTableSync('obligTable');
        }
    });
}

function initAdditionalTable() {
    if (!$('#additionalTable').length) {
        return;
    }

    if ($.fn.DataTable.isDataTable('#additionalTable')) {
        $('#additionalTable').DataTable().destroy();
    }

    $('#additionalTable tbody').empty();
    addDT = null;

    addDT = $('#additionalTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No additional entries found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ],
        drawCallback: function () {
            queueTableSync('additionalTable');
        },
        initComplete: function () {
            queueTableSync('additionalTable');
        }
    });
}

function initPersonalTable() {
    if (!$('#personalDeductionTable').length) {
        return;
    }

    if ($.fn.DataTable.isDataTable('#personalDeductionTable')) {
        $('#personalDeductionTable').DataTable().destroy();
    }

    personalDT = $('#personalDeductionTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No per-employee deductions found.'
        },
        columnDefs: [
            { targets: [3, 8], className: 'text-end' },
            { targets: [9, 12], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ],
        drawCallback: function () {
            queueTableSync('personalDeductionTable');
        },
        initComplete: function () {
            queueTableSync('personalDeductionTable');
        }
    });
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#filterDepartment').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#filterPeriod').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#personalStatusFilter, #personalModeFilter').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#personalEmployee, #personalDeductionType, #personalMode, #personalPeriod, #personalStatus').select2({
        ...s2Base,
        dropdownParent: $('#personalDeductionModal').length ? $('#personalDeductionModal') : $(document.body)
    });
}

function loadBranches() {
    if (!ROUTES.branches || !$('#filterBranch').length) {
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.branches,
        data: {},
        successCallback: function (res) {
            const rows = res.data || [];
            const $branch = $('#filterBranch');
            const current = $branch.val();

            $branch.empty().append('<option value="">All Branch</option>');

            rows.forEach(function (row) {
                $branch.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            if (current && $branch.find(`option[value="${current}"]`).length) {
                $branch.val(current);
            } else {
                $branch.val('');
            }

            if ($.fn.select2) {
                $branch.trigger('change.select2');
            }

            loadDepartments($branch.val(), function () {
                autoUpdateAndLoad();
            });
        },
        errorCallback: function () {
            $('#filterBranch').html('<option value="">All Branch</option>');
            if ($.fn.select2) {
                $('#filterBranch').trigger('change.select2');
            }
        }
    });
}

function loadDepartments(branchId, callback = null) {
    if (!ROUTES.departments || !$('#filterDepartment').length) {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.departments,
        data: {
            branch_id: branchId || ''
        },
        successCallback: function (res) {
            const rows = res.data || [];
            const $department = $('#filterDepartment');
            const current = $department.val();

            $department.empty().append('<option value="">All Department</option>');

            rows.forEach(function (row) {
                $department.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            if (current && $department.find(`option[value="${current}"]`).length) {
                $department.val(current);
            } else {
                $department.val('');
            }

            if ($.fn.select2) {
                $department.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        },
        errorCallback: function () {
            $('#filterDepartment').html('<option value="">All Department</option>');
            if ($.fn.select2) {
                $('#filterDepartment').trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        }
    });
}

function autoUpdateAndLoad() {
    if (!ROUTES.update || !$('#obligTable').length) {
        loadObligatory();
        return;
    }

    if (!PERMISSIONS.edit) {
        loadObligatory();
        return;
    }

    setStatus('Updating…', 'loading');

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.update,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            period: $('#filterPeriod').val(),
            _token: CSRF
        },
        successCallback: function () {
            loadObligatory();
        },
        errorCallback: function (xhr) {
            $('#obligTable .obligatory-exemption').prop('disabled', false);
            setStatus('Update failed', 'error');

            Swal.fire({
                icon: 'error',
                title: 'Failed',
                text: xhr?.responseJSON?.message || 'Unable to update obligatory deductions.'
            });
        }
    });
}

function loadObligatory() {
    if (!ROUTES.list || !$('#obligTable').length) {
        return;
    }

    setStatus('Loading…', 'loading');

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            period: $('#filterPeriod').val()
        },
        successCallback: function (res) {
            currentColumns = res.columns || [];
            buildMainHead(currentColumns);
            initMainTable();
            renderObligatory(res.data || []);
            setStatus('Loaded', 'success');
        },
        errorCallback: function () {
            buildMainHead([]);
            initMainTable();
            renderObligatory([]);
            setStatus('Failed to load', 'error');
        }
    });
}

function renderObligatory(rows) {
    if (!obligDT) {
        return;
    }

    obligDT.clear();

    rows.forEach(function (row) {
        const line = [
            row.no ?? '',
            escapeHtml(row.employee_name ?? ''),
            makeExemptionCheckbox(row),
            `<div class="od-money">${money(row.bs ?? 0)}</div>`
        ];

        currentColumns.forEach(function (col) {
            line.push(`<div class="od-money">${money((row.values || {})[col.id] ?? 0)}</div>`);
        });

        obligDT.row.add(line);
    });

    obligDT.draw(false);
    obligDT.columns.adjust().draw(false);

    if ($('#odSearch').val()) {
        obligDT.search($('#odSearch').val()).draw();
    }

    queueTableSync('obligTable');
}

function loadAdditional() {
    if (!ROUTES.additionalList || !$('#additionalTable').length) {
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.additionalList,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            period: $('#filterPeriod').val()
        },
        successCallback: function (res) {
            currentAdditionalColumns = res.columns || [];
            buildAdditionalHead(currentAdditionalColumns);
            initAdditionalTable();
            renderAdditional(res.data || []);
        },
        errorCallback: function () {
            buildAdditionalHead([]);
            initAdditionalTable();
            renderAdditional([]);
        }
    });
}

function makeAdditionalInput(employeeId, deductionId, value) {
    const readonly = PERMISSIONS.edit ? '' : 'readonly';

    return `
      <input
        type="number"
        step="0.01"
        min="0"
        class="form-control form-control-sm od-input additional-field"
        data-emp-id="${employeeId}"
        data-deduction-id="${deductionId}"
        value="${toNumber(value)}"
        ${readonly}
      >
    `;
}

function renderAdditional(rows) {
    if (!addDT) {
        return;
    }

    addDT.clear();

    rows.forEach(function (row) {
        const line = [
            row.no ?? '',
            escapeHtml(row.employee_name ?? '')
        ];

        currentAdditionalColumns.forEach(function (col) {
            line.push(
                makeAdditionalInput(
                    row.employee_id,
                    col.id,
                    (row.values || {})[col.id] ?? 0
                )
            );
        });

        addDT.row.add(line);
    });

    addDT.draw(false);
    addDT.columns.adjust().draw(false);

    if ($('#additionalSearch').val()) {
        addDT.search($('#additionalSearch').val()).draw();
    }

    queueTableSync('additionalTable');
}

function loadPersonalOptions(callback = null) {
    if (!ROUTES.personalOptions || !$('#personalEmployee').length || !$('#personalDeductionType').length) {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.personalOptions,
        data: {},
        successCallback: function (res) {
            const $employee = $('#personalEmployee');
            const $deduction = $('#personalDeductionType');

            $employee.empty().append('<option value="">Select Employee</option>');
            (res.employees || []).forEach(function (row) {
                $employee.append(`<option value="${row.id}">${escapeHtml(row.text)}</option>`);
            });

            $deduction.empty().append('<option value="">Select Deduction</option>');
            (res.deductions || []).forEach(function (row) {
                $deduction.append(`<option value="${row.id}">${escapeHtml(row.text)}</option>`);
            });

            if ($.fn.select2) {
                $employee.trigger('change.select2');
                $deduction.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        }
    });
}

function loadPersonalDeductions() {
    if (!ROUTES.personalList || !$('#personalDeductionTable').length) {
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.personalList,
        data: {
            status: $('#personalStatusFilter').val(),
            deduction_mode: $('#personalModeFilter').val()
        },
        successCallback: function (res) {
            renderPersonalDeductions(res.data || []);
        },
        errorCallback: function () {
            renderPersonalDeductions([]);
        }
    });
}

function renderPersonalDeductions(rows) {
    if (!personalDT) {
        return;
    }

    personalDT.clear();

    rows.forEach(function (row) {
        const status = String(row.status || 'active');
        const badgeClass = status === 'active' ? 'bg-success' : (status === 'completed' ? 'bg-primary' : 'bg-secondary');
        const actions = PERMISSIONS.edit
            ? `
                <button type="button" class="btn btn-outline-success btn-sm btn-personal-edit" data-row='${escapeHtml(JSON.stringify(row))}'>
                    <i class="bi bi-pencil-square"></i>
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm btn-personal-deactivate" data-id="${row.id}">
                    <i class="bi bi-trash"></i>
                </button>
            `
            : '';

        personalDT.row.add([
            escapeHtml(row.employee_code || row.employee_id || ''),
            escapeHtml(row.employee_name || ''),
            escapeHtml(row.deduction_name || ''),
            `<div class="od-money">${money(row.amount || 0)}</div>`,
            escapeHtml(row.deduction_mode_label || ''),
            escapeHtml(row.period_label || ''),
            escapeHtml(row.start_date || ''),
            escapeHtml(row.end_date || ''),
            `<div class="od-money">${money(row.remaining_balance || 0)}</div>`,
            escapeHtml(row.remaining_payments ?? ''),
            `<span class="badge ${badgeClass}">${escapeHtml(status)}</span>`,
            escapeHtml(row.remarks || ''),
            `<div class="d-flex justify-content-center gap-1">${actions}</div>`
        ]);
    });

    personalDT.draw(false);
    personalDT.columns.adjust().draw(false);

    if ($('#personalSearch').val()) {
        personalDT.search($('#personalSearch').val()).draw();
    }

    queueTableSync('personalDeductionTable');
}

function resetPersonalForm() {
    $('#personalDeductionId').val('');
    $('#personalEmployee').val('').trigger('change');
    $('#personalDeductionType').val('').trigger('change');
    $('#personalAmount').val('');
    $('#personalMode').val('every_cutoff').trigger('change');
    $('#personalPeriod').val('3').trigger('change');
    $('#personalStartDate').val('');
    $('#personalEndDate').val('');
    $('#personalNumberOfPayments').val('');
    $('#personalStatus').val('active').trigger('change');
    $('#personalRemarks').val('');
}

function fillPersonalForm(row) {
    $('#personalDeductionId').val(row.id || '');
    $('#personalEmployee').val(row.employee_id || '').trigger('change');
    $('#personalDeductionType').val(row.deduction_id || '').trigger('change');
    $('#personalAmount').val(row.amount || 0);
    $('#personalMode').val(row.deduction_mode || 'every_cutoff').trigger('change');
    $('#personalPeriod').val(row.period || '3').trigger('change');
    $('#personalStartDate').val(row.start_date || '');
    $('#personalEndDate').val(row.end_date || '');
    $('#personalNumberOfPayments').val(row.number_of_payments || '');
    $('#personalStatus').val(row.status || 'active').trigger('change');
    $('#personalRemarks').val(row.remarks || '');
}

function savePersonalDeduction() {
    if (!PERMISSIONS.edit) {
        return;
    }

    if (!ROUTES.personalSave) {
        Swal.fire({
            icon: 'error',
            title: 'Missing Route',
            text: 'Per-employee deduction save route is not configured. Please clear cache and reload.'
        });
        return;
    }

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.personalSave,
        data: {
            id: $('#personalDeductionId').val(),
            employee_id: $('#personalEmployee').val(),
            deduction_id: $('#personalDeductionType').val(),
            amount: $('#personalAmount').val(),
            deduction_mode: $('#personalMode').val(),
            period: $('#personalPeriod').val(),
            start_date: $('#personalStartDate').val(),
            end_date: $('#personalEndDate').val(),
            number_of_payments: $('#personalNumberOfPayments').val(),
            status: $('#personalStatus').val(),
            remarks: $('#personalRemarks').val(),
            _token: CSRF
        },
        successCallback: function (res) {
            Swal.fire({
                icon: 'success',
                title: 'Saved!',
                text: res.message || 'Per-employee deduction saved.',
                timer: 1400,
                showConfirmButton: false
            });

            if (personalDeductionModal) {
                personalDeductionModal.hide();
            }

            loadPersonalDeductions();
        },
        errorCallback: function (xhr) {
            Swal.fire({
                icon: 'error',
                title: 'Failed',
                text: xhr?.responseJSON?.message || 'Unable to save per-employee deduction.'
            });
        }
    });
}

function deactivatePersonalDeduction(id) {
    if (!PERMISSIONS.edit || !id || !ROUTES.personalDeactivate) {
        return;
    }

    Swal.fire({
        icon: 'warning',
        title: 'Deactivate deduction?',
        text: 'This deduction will no longer be included in payroll.',
        showCancelButton: true,
        confirmButtonText: 'Deactivate'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.personalDeactivate.replace('__ID__', id),
            data: {
                _token: CSRF
            },
            successCallback: function (res) {
                Swal.fire({
                    icon: 'success',
                    title: 'Updated!',
                    text: res.message || 'Deduction deactivated.',
                    timer: 1200,
                    showConfirmButton: false
                });
                loadPersonalDeductions();
            },
            errorCallback: function (xhr) {
                Swal.fire({
                    icon: 'error',
                    title: 'Failed',
                    text: xhr?.responseJSON?.message || 'Unable to deactivate deduction.'
                });
            }
        });
    });
}

function saveAdditional() {
    if (!PERMISSIONS.edit || !ROUTES.additionalSave) {
        return;
    }

    const payload = [];

    $('#additionalTable tbody tr').each(function () {
        const $inputs = $(this).find('.additional-field');
        if (!$inputs.length) return;

        const employeeId = $inputs.first().data('emp-id');
        const row = {
            employee_id: employeeId,
            values: {}
        };

        $inputs.each(function () {
            const deductionId = $(this).data('deduction-id');
            row.values[deductionId] = toNumber($(this).val());
        });

        payload.push(row);
    });

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.additionalSave,
        data: {
            period: $('#filterPeriod').val(),
            items: payload,
            _token: CSRF
        },
        successCallback: function (res) {
            Swal.fire({
                icon: 'success',
                title: 'Saved!',
                text: res.message || 'Additional deduction saved.',
                timer: 1500,
                showConfirmButton: false
            });

            if (additionalModal) {
                additionalModal.hide();
            }

            autoUpdateAndLoad();
        },
        errorCallback: function (xhr) {
            Swal.fire({
                icon: 'error',
                title: 'Failed',
                text: xhr?.responseJSON?.message || 'Unable to save additional deduction.'
            });
        }
    });
}

function bindEvents() {
    $('#odSearch').on('keyup', function () {
        if (obligDT) {
            obligDT.search(this.value).draw();
        }
    });

    $('#additionalSearch').on('keyup', function () {
        if (addDT) {
            addDT.search(this.value).draw();
        }
    });

    $('#personalSearch').on('keyup', function () {
        if (personalDT) {
            personalDT.search(this.value).draw();
        }
    });

    $('#obligTable').on('change', '.obligatory-exemption', function () {
        if (!PERMISSIONS.edit || !ROUTES.exemptionSave) {
            return;
        }

        const $checkbox = $(this);
        const employeeId = $checkbox.data('employee-id');
        const exempt = $checkbox.is(':checked') ? 1 : 0;
        const previous = exempt === 1 ? 0 : 1;

        $checkbox.prop('disabled', true);
        setStatus('Saving exemption…', 'loading');

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.exemptionSave,
            data: {
                employee_id: employeeId,
                exempt: exempt,
                _token: CSRF
            },
            successCallback: function () {
                setStatus('Updating…', 'loading');
                autoUpdateAndLoad();
            },
            errorCallback: function (xhr) {
                $checkbox.prop('checked', previous === 1);
                $checkbox.prop('disabled', false);
                setStatus('Update failed', 'error');

                Swal.fire({
                    icon: 'error',
                    title: 'Failed',
                    text: xhr?.responseJSON?.message || 'Unable to save employee exemption.'
                });
            }
        });
    });

    $('#filterBranch').on('change', function () {
        loadDepartments($(this).val(), function () {
            autoUpdateAndLoad();
        });
    });

    $('#filterDepartment, #filterPeriod').on('change', function () {
        autoUpdateAndLoad();
    });

    $('#btnAdditional').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        $('#additionalSearch').val('');

        if (additionalModal) {
            additionalModal.show();
        }

        loadAdditional();
    });

    $('#btnAdditionalSave').on('click', function () {
        saveAdditional();
    });

    $('#btnPersonalDeduction').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        resetPersonalForm();
        if (personalDeductionModal) {
            personalDeductionModal.show();
        }
    });

    $('#btnPersonalSave').on('click', function () {
        savePersonalDeduction();
    });

    $('#personalStatusFilter, #personalModeFilter').on('change', function () {
        loadPersonalDeductions();
    });

    $('#personalDeductionTable tbody').on('click', '.btn-personal-edit', function () {
        const row = JSON.parse($(this).attr('data-row') || '{}');
        fillPersonalForm(row);
        if (personalDeductionModal) {
            personalDeductionModal.show();
        }
    });

    $('#personalDeductionTable tbody').on('click', '.btn-personal-deactivate', function () {
        deactivatePersonalDeduction($(this).data('id'));
    });

    $('#additionalModal').on('shown.bs.modal', function () {
        adjustVisibleTables();
        queueAllTableSync();

        if (addDT) {
            addDT.columns.adjust().draw(false);
        }
    });

    $('#personalDeductionModal').on('shown.bs.modal', function () {
        if ($.fn.select2) {
            $('#personalEmployee, #personalDeductionType, #personalMode, #personalPeriod, #personalStatus').select2({
                width: 'resolve',
                dropdownParent: $('#personalDeductionModal')
            });
        }
    });
}

function adjustVisibleTables() {
    window.requestAnimationFrame(function () {
        if ($.fn.dataTable) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }

        syncVisibleStickyHeaders();
        renderAllFooters();
    });
}

function queueTableSync(tableIdOrSelector) {
    const selector = tableIdOrSelector.startsWith('#') ? tableIdOrSelector : `#${tableIdOrSelector}`;
    const key = selector;

    if (stickySyncFrames[key]) {
        cancelAnimationFrame(stickySyncFrames[key]);
    }

    stickySyncFrames[key] = requestAnimationFrame(function () {
        stickySyncFrames[key] = requestAnimationFrame(function () {
            syncStickyHeader(selector);
            renderFooter(selector);
        });
    });
}

function queueAllTableSync() {
    TABLE_IDS.forEach(function (id) {
        queueTableSync(id);
    });
}

function syncStickyHeader(selector) {
    const $table = $(selector);

    if (!$table.length || !$table.is(':visible')) {
        return;
    }

    const table = $table.get(0);
    const rows = Array.from(table.tHead?.rows || []);

    if (!rows.length) {
        return;
    }

    let topOffset = 0;
    const totalRows = rows.length;

    rows.forEach(function (row, index) {
        const rowHeight = Math.ceil(row.getBoundingClientRect().height || row.offsetHeight || 0);
        const baseZ = 40 + (totalRows - index);

        Array.from(row.cells).forEach(function (cell) {
            cell.style.top = `${topOffset}px`;
            cell.style.zIndex = String(baseZ);
        });

        topOffset += rowHeight;
    });
}

function syncVisibleStickyHeaders() {
    $('table:visible').each(function () {
        queueTableSync(this.id);
    });
}

function getTableApiById(tableId) {
    if (tableId === 'obligTable') return obligDT;
    if (tableId === 'additionalTable') return addDT;
    if (tableId === 'personalDeductionTable') return personalDT;
    return null;
}

function footerHost(tableId) {
    return document.querySelector(`.dt-bottom-host[data-table-host="${tableId}"]`);
}

function pageButtons(currentPage, totalPages) {
    const pages = [];
    const start = Math.max(0, currentPage - 1);
    const end = Math.min(totalPages - 1, currentPage + 1);

    for (let i = start; i <= end; i++) {
        pages.push(i);
    }

    return pages;
}

function footerInfoText(info) {
    if (!info || info.recordsDisplay === 0) {
        return 'Showing 0 to 0 of 0 entries';
    }

    return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
}

function renderFooter(selector) {
    const $table = $(selector);
    if (!$table.length) return;

    const tableId = $table.attr('id');
    const dt = getTableApiById(tableId);
    const host = footerHost(tableId);

    if (!dt || !host) return;

    const info = dt.page.info();
    const currentLength = dt.page.len();
    const currentPage = info.page;
    const totalPages = Math.max(info.pages, 1);

    const numberButtons = pageButtons(currentPage, totalPages)
        .map(function (pageIndex) {
            const active = pageIndex === currentPage ? ' is-active' : '';
            return `<button type="button" class="dt-page-btn${active}" data-page="${pageIndex}">${pageIndex + 1}</button>`;
        })
        .join('');

    host.innerHTML = `
        <div class="dt-bottom">
            <div class="dt-footer__length">
                <label class="dt-footer__label">
                    <select class="dt-footer__select form-select form-select-sm" data-role="length">
                        <option value="10" ${currentLength === 10 ? 'selected' : ''}>10</option>
                        <option value="25" ${currentLength === 25 ? 'selected' : ''}>25</option>
                        <option value="50" ${currentLength === 50 ? 'selected' : ''}>50</option>
                        <option value="100" ${currentLength === 100 ? 'selected' : ''}>100</option>
                    </select>
                    <span>entries per page</span>
                </label>
            </div>

            <div class="dt-footer__info">
                ${footerInfoText(info)}
            </div>

            <div class="dt-footer__paginate">
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
                ${numberButtons}
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="next" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&rsaquo;</button>
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="last" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&raquo;</button>
            </div>
        </div>
    `;

    const lengthSelect = host.querySelector('[data-role="length"]');
    if (lengthSelect) {
        lengthSelect.addEventListener('change', function () {
            dt.page.len(Number(this.value)).draw();
        });
    }

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') {
                dt.page('first').draw('page');
                return;
            }

            if (target === 'prev') {
                dt.page('previous').draw('page');
                return;
            }

            if (target === 'next') {
                dt.page('next').draw('page');
                return;
            }

            if (target === 'last') {
                dt.page('last').draw('page');
                return;
            }

            dt.page(Number(target)).draw('page');
        });
    });
}

function renderAllFooters() {
    TABLE_IDS.forEach(function (id) {
        renderFooter(`#${id}`);
    });
}

$(document).ready(function () {
    initSelect2();
    adjustVisibleTables();
    queueAllTableSync();

    const additionalModalEl = document.getElementById('additionalModal');
    additionalModal = additionalModalEl ? new bootstrap.Modal(additionalModalEl) : null;
    const personalDeductionModalEl = document.getElementById('personalDeductionModal');
    personalDeductionModal = personalDeductionModalEl ? new bootstrap.Modal(personalDeductionModalEl) : null;

    bindEvents();
    initMainTable();
    initPersonalTable();

    if (PERMISSIONS.view && $('#obligTable').length) {
        loadBranches();
    }

    if (PERMISSIONS.view && $('#personalDeductionTable').length) {
        loadPersonalOptions(function () {
            loadPersonalDeductions();
        });
    }
});
