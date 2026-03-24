const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtrTable = null;
let schedModal = null;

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

            if ($.fn.select2) {
                $filterBranch.trigger('change.select2');
            }

            loadDepartments();
        },
        errorCallback: function () {
            const $filterBranch = $('#filterBranch');
            $filterBranch.html('<option value="">All Branch</option>');

            if ($.fn.select2) {
                $filterBranch.trigger('change.select2');
            }

            loadDepartments();
        }
    });
}

function loadDepartments() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.loadDepartment,
        data: {
            branch_id: $('#filterBranch').val()
        },
        successCallback: function (res) {
            const rows = res?.data?.department || res?.data || res || [];
            const $filterDepartment = $('#filterDepartment');

            let html = '<option value="">All Department</option>';

            rows.forEach(function (row) {
                const id = row.id ?? row.department_id ?? '';
                const name = row.name ?? row.department_name ?? '';
                html += `<option value="${id}">${escapeHtml(name)}</option>`;
            });

            $filterDepartment.html(html);

            if ($.fn.select2) {
                $filterDepartment.trigger('change.select2');
            }
        },
        errorCallback: function () {
            const $filterDepartment = $('#filterDepartment');
            $filterDepartment.html('<option value="">All Department</option>');

            if ($.fn.select2) {
                $filterDepartment.trigger('change.select2');
            }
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

    $('#schedModal').on('shown.bs.modal', function () {
        $('.sched-input:first').trigger('focus');
    });
}

$(document).ready(function () {
    initDataTable();
    initSelect2();

    const schedModalElement = document.getElementById('schedModal');
    schedModal = schedModalElement ? new bootstrap.Modal(schedModalElement) : null;

    bindEvents();

    if (PERMISSIONS.view) {
        loadBranches();
        loadDtrScheduleList();
    }
});