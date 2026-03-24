const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let obligDT = null;
let addDT = null;
let currentColumns = [];
let currentAdditionalColumns = [];
let additionalModal = null;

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

function buildMainHead(columns) {
    let html = `
      <tr id="obligHeadRow">
        <th width="80" class="text-center">No.</th>
        <th>Name</th>
        <th width="160" class="text-center">BS</th>
    `;

    columns.forEach(function (col) {
        html += `<th class="text-center">${escapeHtml(col.code ?? '')}</th>`;
    });

    html += `</tr>`;
    $('#obligHeadRow').replaceWith(html);
}

function buildAdditionalHead(columns) {
    let html = `
      <tr id="additionalHeadRow">
        <th width="80" class="text-center">No.</th>
        <th>Name</th>
    `;

    columns.forEach(function (col) {
        html += `<th class="text-center">${escapeHtml(col.code ?? '')}</th>`;
    });

    html += `</tr>`;
    $('#additionalHeadRow').replaceWith(html);
}

function initMainTable() {
    if ($.fn.DataTable.isDataTable('#obligTable')) {
        $('#obligTable').DataTable().destroy();
    }

    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    obligDT = $('#obligTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        dom: dtDom,
        language: {
            emptyTable: 'No obligatory deduction records found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ]
    });
}

function initAdditionalTable() {
    if ($.fn.DataTable.isDataTable('#additionalTable')) {
        $('#additionalTable').DataTable().destroy();
    }

    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    addDT = $('#additionalTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        dom: dtDom,
        language: {
            emptyTable: 'No additional entries found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ]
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
}

function loadBranches() {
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
    obligDT.clear();

    rows.forEach(function (row) {
        const line = [
            row.no ?? '',
            escapeHtml(row.employee_name ?? ''),
            `<div class="od-money">${money(row.bs ?? 0)}</div>`
        ];

        currentColumns.forEach(function (col) {
            line.push(`<div class="od-money">${money((row.values || {})[col.id] ?? 0)}</div>`);
        });

        obligDT.row.add(line);
    });

    obligDT.draw(false);
    obligDT.columns.adjust().draw(false);
}

function loadAdditional() {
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
}

function saveAdditional() {
    if (!PERMISSIONS.edit) {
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

            loadObligatory();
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

        if (additionalModal) {
            additionalModal.show();
        }

        $('#additionalSearch').val('');
        loadAdditional();
    });

    $('#btnAdditionalSave').on('click', function () {
        saveAdditional();
    });

    $('#additionalModal').on('shown.bs.modal', function () {
        if (addDT) {
            addDT.columns.adjust().draw(false);
        }
    });
}

$(document).ready(function () {
    initSelect2();

    const additionalModalEl = document.getElementById('additionalModal');
    additionalModal = additionalModalEl ? new bootstrap.Modal(additionalModalEl) : null;

    bindEvents();

    if (PERMISSIONS.view) {
        loadBranches();
    }
});