const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtrTable = null;
let schedModal = null;
let assignAllScheduleModal = null;
let dtrSettingsModal = null;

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

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function fmtTimeInput(value) {
    if (!value) return '';
    return String(value).substring(0, 5);
}

function dayName(day) {
    const map = {
        1: 'Monday',
        2: 'Tuesday',
        3: 'Wednesday',
        4: 'Thursday',
        5: 'Friday',
        6: 'Saturday',
        7: 'Sunday'
    };

    return map[day] ?? '';
}

function initDataTable() {
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    dtrTable = $('#dtrTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        language: {
            emptyTable: 'No DTR schedule records found.'
        },
        columnDefs: [
            { targets: 0, className: 'text-center' },
            { targets: 7, className: 'text-center', orderable: false, searchable: false }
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

    if (!$('#filterBranch').hasClass('select2-hidden-accessible')) {
        $('#filterBranch').select2({
            ...s2Base,
            placeholder: 'All Branch',
            allowClear: true
        });
    }

    if (!$('#filterDepartment').hasClass('select2-hidden-accessible')) {
        $('#filterDepartment').select2({
            ...s2Base,
            placeholder: 'All Department',
            allowClear: true
        });
    }

    $('#assignScheduleEmployee').select2({
        ...s2Base,
        dropdownParent: $('#assignAllScheduleModal'),
        placeholder: 'Select schedule source',
        allowClear: true
    });

    $('#assignEmployeeStatus, #assignEmployeeType, #assignWorkCategory').select2({
        ...s2Base,
        dropdownParent: $('#assignAllScheduleModal'),
        minimumResultsForSearch: Infinity
    });

    $('#assignBranch').select2({
        ...s2Base,
        dropdownParent: $('#assignAllScheduleModal'),
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#assignDepartment').select2({
        ...s2Base,
        dropdownParent: $('#assignAllScheduleModal'),
        placeholder: 'All Department',
        allowClear: true
    });
}

function loadBranches() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.loadBranch,
        data: null,
        successCallback: function (res) {
            const rows =
                res?.data?.branches ||
                res?.data?.branch ||
                res?.data ||
                res ||
                [];

            const $filterBranch = $('#filterBranch');
            let html = '<option value="">All Branch</option>';

            rows.forEach(function (row) {
                const id = row.id ?? row.branch_id ?? '';
                const name = row.name ?? row.branch_name ?? '';
                html += `<option value="${id}">${escapeHtml(name)}</option>`;
            });

            $filterBranch.html(html);
            $('#assignBranch').html(html);

            if ($.fn.select2) {
                $filterBranch.trigger('change.select2');
                $('#assignBranch').trigger('change.select2');
            }

            loadDepartments();
        },
        errorCallback: function () {
            const $filterBranch = $('#filterBranch');
            $filterBranch.html('<option value="">All Branch</option>');
            $('#assignBranch').html('<option value="">All Branch</option>');

            if ($.fn.select2) {
                $filterBranch.trigger('change.select2');
                $('#assignBranch').trigger('change.select2');
            }

            loadDepartments();
        }
    });
}

function loadDepartments() {
    return loadDepartmentsInto($('#filterDepartment'), $('#filterBranch').val());
}

function loadAssignDepartments() {
    return loadDepartmentsInto($('#assignDepartment'), $('#assignBranch').val());
}

function loadDepartmentsInto($target, branchId) {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.loadDepartment,
        data: {
            branch_id: branchId || ''
        },
        successCallback: function (res) {
            const rows = res?.data?.department || res?.data || res || [];

            let html = '<option value="">All Department</option>';

            rows.forEach(function (row) {
                const id = row.id ?? row.department_id ?? '';
                const name = row.name ?? row.department_name ?? '';
                html += `<option value="${id}">${escapeHtml(name)}</option>`;
            });

            $target.html(html);

            if ($.fn.select2) {
                $target.trigger('change.select2');
            }
        },
        errorCallback: function () {
            $target.html('<option value="">All Department</option>');

            if ($.fn.select2) {
                $target.trigger('change.select2');
            }
        }
    });
}

function loadScheduleOptions() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.scheduleOptions,
        data: null,
        successCallback: function (res) {
            const rows = res?.data || [];
            let html = '<option value="">Select schedule source</option>';

            rows.forEach(function (row) {
                html += `<option value="${row.id ?? ''}">${escapeHtml(row.label ?? row.name ?? '')}</option>`;
            });

            $('#assignScheduleEmployee').html(html).trigger('change.select2');
        },
        errorCallback: function () {
            $('#assignScheduleEmployee').html('<option value="">Select schedule source</option>').trigger('change.select2');
        }
    });
}

function renderRows(rows) {
    dtrTable.clear();

    rows.forEach(function (row, index) {
        const employeeId = row.employee_id ?? '';
        const dtrId = row.dtr_id ?? '';
        const code = row.code ?? '';
        const name = row.name ?? '';
        const designation = row.designation ?? '';
        const department = row.department ?? '';
        const branch = row.branch ?? '';

        dtrTable.row.add([
            index + 1,
            escapeHtml(dtrId),
            escapeHtml(code),
            escapeHtml(name),
            escapeHtml(designation),
            escapeHtml(department),
            escapeHtml(branch),
            `
            <button
                type="button"
                class="btn btn-dtr btnOpenSchedule"
                data-employee-id="${employeeId}"
                data-dtr-id="${escapeHtml(dtrId)}"
                data-name="${escapeHtml(name)}">
                <i class="bi bi-clock-history"></i> Schedule
            </button>
            `
        ]);
    });

    dtrTable.draw(false);
    dtrTable.columns.adjust().draw(false);
}

function loadDtrScheduleList() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val()
        },
        successCallback: function (res) {
            renderRows(res.data ?? []);
        },
        errorCallback: function (xhr) {
            renderRows([]);
            Swal.fire(
                'Error',
                xhr?.responseJSON?.message ?? 'Failed to load DTR schedule records.',
                'error'
            );
        }
    });
}

function scheduleInput(id, key, value) {
    const readonly = PERMISSIONS.edit ? '' : 'readonly';

    return `
        <input
            type="time"
            class="form-control sched-input"
            data-id="${id}"
            data-key="${key}"
            value="${fmtTimeInput(value)}"
            ${readonly}
        >
    `;
}

function renderSchedule(rows) {
    let html = '';

    rows.forEach(function (row) {
        html += `
            <tr>
                <td class="fw-semibold">${dayName(row.sday)}</td>
                <td>${scheduleInput(row.id, 'sinam', row.sinam)}</td>
                <td>${scheduleInput(row.id, 'soutam', row.soutam)}</td>
                <td>${scheduleInput(row.id, 'sinpm', row.sinpm)}</td>
                <td>${scheduleInput(row.id, 'soutpm', row.soutpm)}</td>
            </tr>
        `;
    });

    $('#schedBody').html(html);
}

function loadSchedule(employeeId, employeeName, dtrId) {
    $('#schedEmployeeId').val(employeeId);
    $('#schedDtrId').val(dtrId);
    $('#schedModalSubtitle').text(employeeName || 'Weekly employee schedule');

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.getSchedule,
        data: {
            employee_id: employeeId
        },
        successCallback: function (res) {
            renderSchedule(res.data ?? []);
            if (schedModal) {
                schedModal.show();
            }
        },
        errorCallback: function (xhr) {
            Swal.fire(
                'Error',
                xhr?.responseJSON?.message ?? 'Failed to load schedule.',
                'error'
            );
        }
    });
}

function saveSchedule() {
    if (!PERMISSIONS.edit) {
        return;
    }

    const rows = [];

    $('#schedBody tr').each(function () {
        const inputs = $(this).find('.sched-input');
        if (!inputs.length) return;

        const id = inputs.first().data('id');

        const rowData = { id: id };

        inputs.each(function () {
            const key = $(this).data('key');
            rowData[key] = $(this).val() || '';
        });

        rows.push(rowData);
    });

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.saveSchedule,
        data: {
            _token: CSRF,
            rows: rows
        },
        successCallback: function (res) {
            if (res.status) {
                Swal.fire({
                    icon: 'success',
                    title: 'Saved!',
                    text: res.message || 'Schedule saved successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });
            } else {
                Swal.fire('Error', res.message || 'Failed to save schedule.', 'error');
            }
        },
        errorCallback: function (xhr) {
            Swal.fire(
                'Error',
                xhr?.responseJSON?.message ?? 'Failed to save schedule.',
                'error'
            );
        }
    });
}

function todayString() {
    return new Date().toISOString().slice(0, 10);
}

function openAssignAllScheduleModal() {
    $('#assignAllScheduleForm')[0].reset();
    $('#assignEffectiveDate').val(todayString());
    $('#assignAllSummary').addClass('d-none').empty();
    $('#assignEmployeeStatus').val('active').trigger('change');
    $('#assignBranch').val($('#filterBranch').val() || '').trigger('change');
    loadAssignDepartments();
    $('#assignDepartment').val($('#filterDepartment').val() || '').trigger('change');
    $('#assignEmployeeType').val('').trigger('change');
    $('#assignWorkCategory').val('').trigger('change');
    loadScheduleOptions();

    if (assignAllScheduleModal) {
        assignAllScheduleModal.show();
    }
}

function submitAssignAllSchedule() {
    if (!PERMISSIONS.edit) {
        return;
    }

    const $button = $('#btnSubmitAssignAll');
    const originalText = $button.html();
    $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Assigning...');

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.assignAll,
        data: {
            _token: CSRF,
            schedule_employee_id: $('#assignScheduleEmployee').val(),
            effective_date: $('#assignEffectiveDate').val(),
            end_date: $('#assignEndDate').val(),
            employee_status: $('#assignEmployeeStatus').val(),
            branch_id: $('#assignBranch').val(),
            department_id: $('#assignDepartment').val(),
            employee_type: $('#assignEmployeeType').val(),
            work_category: $('#assignWorkCategory').val(),
            overwrite: $('#assignOverwrite').is(':checked') ? 1 : 0,
            confirmed: $('#assignConfirmed').is(':checked') ? 1 : 0
        },
        successCallback: function (res) {
            const data = res?.data || {};
            const skipped = Array.isArray(data.skipped_details) ? data.skipped_details.slice(0, 8) : [];
            const failed = Array.isArray(data.failed_details) ? data.failed_details.slice(0, 8) : [];
            const details = []
                .concat(skipped.map(item => `<div>Skipped: ${escapeHtml(item)}</div>`))
                .concat(failed.map(item => `<div>Failed: ${escapeHtml(item)}</div>`))
                .join('');

            $('#assignAllSummary')
                .removeClass('d-none alert-danger')
                .addClass('alert-info')
                .html(`
                    <div><strong>Total found:</strong> ${data.total_found ?? 0}</div>
                    <div><strong>Assigned:</strong> ${data.assigned ?? 0}</div>
                    <div><strong>Skipped:</strong> ${data.skipped ?? 0}</div>
                    <div><strong>Failed:</strong> ${data.failed ?? 0}</div>
                    ${details ? `<hr class="my-2">${details}` : ''}
                `);

            loadDtrScheduleList();
            loadScheduleOptions();
            Swal.fire('Done', res?.message || 'Assign All completed.', 'success');
            $button.prop('disabled', false).html(originalText);
        },
        errorCallback: function (xhr) {
            $('#assignAllSummary')
                .removeClass('d-none alert-info')
                .addClass('alert-danger')
                .text(xhr?.responseJSON?.message || 'Assign All failed.');
            $button.prop('disabled', false).html(originalText);
        }
    });
}

function openDtrSettingsModal() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.settings,
        data: null,
        successCallback: function (res) {
            $('#lateGraceMinutes').val(res?.data?.dtr_late_grace_minutes ?? 0);
            if (dtrSettingsModal) {
                dtrSettingsModal.show();
            }
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR settings.', 'error');
        }
    });
}

function saveDtrSettings() {
    const $button = $('#btnSaveDtrSettings');
    const originalText = $button.html();
    $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.saveSettings,
        data: {
            _token: CSRF,
            dtr_late_grace_minutes: $('#lateGraceMinutes').val()
        },
        successCallback: function (res) {
            if (dtrSettingsModal) {
                dtrSettingsModal.hide();
            }
            Swal.fire('Saved', res?.message || 'DTR settings saved successfully.', 'success');
            $button.prop('disabled', false).html(originalText);
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to save DTR settings.', 'error');
            $button.prop('disabled', false).html(originalText);
        }
    });
}

function bindEvents() {
    $('#dtrSearch').on('keyup', function () {
        dtrTable.search(this.value).draw();
    });

    $('#filterBranch').on('change', function () {
        loadDepartments();
        loadDtrScheduleList();
    });

    $('#filterDepartment').on('change', function () {
        loadDtrScheduleList();
    });

    $(document).on('click', '.btnOpenSchedule', function () {
        const employeeId = $(this).data('employee-id');
        const dtrId = $(this).data('dtr-id');
        const employeeName = $(this).data('name');

        loadSchedule(employeeId, employeeName, dtrId);
    });

    $('#btnSaveSchedule').on('click', function () {
        saveSchedule();
    });

    $('#btnAssignAllSchedule').on('click', function () {
        openAssignAllScheduleModal();
    });

    $('#assignBranch').on('change', function () {
        loadAssignDepartments();
    });

    $('#assignAllScheduleForm').on('submit', function (e) {
        e.preventDefault();
        submitAssignAllSchedule();
    });

    $('#btnDtrSettings').on('click', function () {
        openDtrSettingsModal();
    });

    $('#dtrSettingsForm').on('submit', function (e) {
        e.preventDefault();
        saveDtrSettings();
    });

    $('#schedModal').on('shown.bs.modal', function () {
        $('.sched-input:first').trigger('focus');
    });
}

$(document).ready(function () {
    initDataTable();
    initSelect2();

    const schedModalElement = document.getElementById('schedModal');
    schedModal = schedModalElement ? new bootstrap.Modal(schedModalElement) : null;
    const assignAllModalElement = document.getElementById('assignAllScheduleModal');
    assignAllScheduleModal = assignAllModalElement ? new bootstrap.Modal(assignAllModalElement) : null;
    const dtrSettingsModalElement = document.getElementById('dtrSettingsModal');
    dtrSettingsModal = dtrSettingsModalElement ? new bootstrap.Modal(dtrSettingsModalElement) : null;

    bindEvents();

    if (PERMISSIONS.view) {
        loadBranches();
        loadDtrScheduleList();
    }
});
