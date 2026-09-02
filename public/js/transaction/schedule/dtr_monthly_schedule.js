const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

const DT_DOM =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

let dtrTable = null;
let employeeDT = null;
let EMPLOYEE_MODAL_ROWS = [];
let WEEKLY_SCHEDULE = {};
let NIGHT_DIFFERENTIAL = { enabled: true, start: '22:00', end: '05:00', rate_percent: 10 };

$(document).ready(function () {
    initTables();
    initFilters();
    initEvents();
    applyPermissionUI();

    if (PERMISSIONS.view) {
        loadDtrMonthly();
    } else {
        renderMonthlyRows([]);
    }
});

function initTables() {
    dtrTable = $('#dtrTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: DT_DOM,
        pageLength: 10,
        language: {
            emptyTable: 'No employees found for the selected monthly period.'
        },
        columnDefs: [
            { targets: [2], orderable: false, searchable: false, className: 'text-center' }
        ]
    });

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
        pageLength: 10,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: -1, orderable: false, searchable: false, className: 'text-center' }
        ]
    });
}

function initFilters() {
    if (!$.fn.select2) {
        return;
    }

    $('#periodMonth').select2({
        width: 'resolve',
        dropdownAutoWidth: false,
        minimumResultsForSearch: Infinity
    });

    $('#periodYear').select2({
        width: 'resolve',
        dropdownAutoWidth: false,
        minimumResultsForSearch: Infinity
    });

    if (!$('#employeeFilterBranch').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterBranch').select2({
            width: 'resolve',
            placeholder: 'All Branch',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });
    }

    if (!$('#employeeFilterDepartment').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterDepartment').select2({
            width: 'resolve',
            placeholder: 'All Department',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });
    }
}

function initEvents() {
    $('#dtrSearch').on('keyup', function () {
        dtrTable.search(this.value).draw();
    });

    $('#periodMonth, #periodYear').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        loadDtrMonthly();
    });

    $('#btnAddEmployee').on('click', function () {
        openEmployeeModal();
    });

    $('#employeeModalSearch').on('keyup', function () {
        loadEmployees();
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        loadEmployees();
    });

    $('#scheduleForm').on('submit', function (e) {
        e.preventDefault();

        if (!PERMISSIONS.update) {
            return;
        }

        request({
            method: 'POST',
            url: ROUTES.scheduleSave,
            data: collectSchedulePayload(),
            success: function (res) {
                if (res?.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Saved!',
                        text: res.message,
                        confirmButtonText: 'OK'
                    });

                    bootstrap.Modal.getOrCreateInstance(document.getElementById('scheduleModal')).hide();
                    return;
                }

                Swal.fire('Error', res?.message || 'Save failed.', 'error');
            },
            error: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Save failed.', 'error');
            }
        });
    });

    $('#employeeModal').on('shown.bs.modal', function () {
        employeeDT.columns.adjust().draw(false);
    });

    $('#scheduleModal').on('shown.bs.modal', function () {
        const modalTable = document.querySelector('#scheduleModal .sched-table');
        if (modalTable) {
            modalTable.style.width = '100%';
        }
    });

    $('#employeeTable tbody').on('click', '.btn-pick-employee', function () {
        if (!PERMISSIONS.add) {
            return;
        }

        addEmployeeToMonthly($(this).data('id'));
    });

    $('#btnAutoFillWeekdays').on('click', function () {
        fillWeekdaysDefault();
    });

    $('#btnClearAllTimes').on('click', function () {
        confirmAllRestDays();
    });

    $('#schedBody').on('change input', '.day-type, input[type="time"]', function () {
        updateScheduleRow(this.closest('tr'));
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.add) {
        $('#btnAddEmployee').addClass('d-none');
    }

    if (!PERMISSIONS.update) {
        $('#btnAutoFillWeekdays').addClass('d-none');
        $('#btnClearAllTimes').addClass('d-none');
        $('#btnSaveSchedule').addClass('d-none');
    }

    if (!PERMISSIONS.view) {
        $('#dtrSearch').prop('disabled', true);
        $('#periodMonth').prop('disabled', true);
        $('#periodYear').prop('disabled', true);
    }
}

function getPeriod() {
    return {
        month: $('#periodMonth').val(),
        year: $('#periodYear').val()
    };
}

function loadDtrMonthly() {
    const period = getPeriod();

    request({
        method: 'GET',
        url: ROUTES.load,
        data: {
            month: period.month,
            year: period.year
        },
        success: function (res) {
            const list = Array.isArray(res?.data) ? res.data : (res?.data?.list || []);
            renderMonthlyRows(list);
        },
        error: function () {
            renderMonthlyRows([]);
            Swal.fire('Error', 'Unable to load employees.', 'error');
        }
    });
}

function renderMonthlyRows(list) {
    const rows = list.map(function (row, index) {
        const name = row.name ?? '';
        const scheduleId = row.id ?? '';

        const actions = `
            <div class="d-flex justify-content-center gap-2">
                <button type="button"
                        class="btn btn-sm btn-outline-success action-btn shadow-sm"
                        data-bs-toggle="tooltip"
                        title="Edit Schedule"
                        onclick="openScheduleModal('${scheduleId}', '${escapeJs(name)}')">
                    <i class="bi bi-clock"></i>
                </button>
                ${buildDeleteButton(scheduleId, name)}
            </div>
        `;

        return [
            index + 1,
            escapeHtml(name),
            actions
        ];
    });

    dtrTable.clear().rows.add(rows).draw(false);
    dtrTable.columns.adjust().draw(false);
}

function buildDeleteButton(scheduleId, name) {
    if (!PERMISSIONS.delete) {
        return `<div class="text-muted small align-self-center">No Access</div>`;
    }

    return `
        <button type="button"
                class="btn btn-sm btn-outline-danger action-btn"
                title="Delete"
                onclick="deleteMonthlyEmployee('${scheduleId}', '${escapeJs(name)}')">
            <i class="fas fa-trash"></i>
        </button>
    `;
}

function openEmployeeModal() {
    if (!PERMISSIONS.add) {
        return;
    }

    $('#employeeModalSearch').val('');
    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');

    loadEmployees();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('employeeModal')).show();
}

function loadEmployees() {
    if (!PERMISSIONS.add) {
        return;
    }

    const period = getPeriod();

    request({
        method: 'GET',
        url: ROUTES.employeeOptions,
        data: {
            month: period.month,
            year: period.year,
            q: $('#employeeModalSearch').val(),
            branch_id: $('#employeeFilterBranch').val(),
            department_id: $('#employeeFilterDepartment').val()
        },
        success: function (res) {
            const list = res?.data?.list || [];
            EMPLOYEE_MODAL_ROWS = list;
            hydrateEmployeeFilters();
            renderEmployeeModalRows(list);
            employeeDT.search($('#employeeModalSearch').val()).draw();
        },
        error: function (xhr) {
            EMPLOYEE_MODAL_ROWS = [];
            renderEmployeeModalRows([]);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load employee list.', 'error');
        }
    });
}

function hydrateEmployeeFilters() {
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDept = $('#employeeFilterDepartment').val();

    const branchMap = new Map();
    const deptMap = new Map();

    EMPLOYEE_MODAL_ROWS.forEach(function (row) {
        const branchId = String(row.branch_id ?? '');
        const branchName = row.branch ?? '';

        if (branchId && branchName) {
            branchMap.set(branchId, branchName);
        }

        const deptId = String(row.department_id ?? '');
        const deptName = row.department ?? '';

        if (deptId && deptName) {
            deptMap.set(deptId, deptName);
        }
    });

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    Array.from(branchMap.entries())
        .sort((a, b) => a[1].localeCompare(b[1]))
        .forEach(function ([id, name]) {
            $('#employeeFilterBranch').append(new Option(name, id, false, false));
        });

    Array.from(deptMap.entries())
        .sort((a, b) => a[1].localeCompare(b[1]))
        .forEach(function ([id, name]) {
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

    rows.forEach(function (employee, index) {
        const actionHtml = PERMISSIONS.add
            ? `
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary fw-semibold btn-pick-employee"
                    data-id="${employee.id ?? ''}">
                    Select
                </button>
              `
            : `<span class="text-muted small">No Access</span>`;

        employeeDT.row.add([
            index + 1,
            escapeHtml(employee.emp_id_no ?? ''),
            escapeHtml(employee.name ?? ''),
            escapeHtml(employee.designation ?? ''),
            escapeHtml(employee.department ?? ''),
            escapeHtml(employee.branch ?? ''),
            actionHtml
        ]);
    });

    employeeDT.draw(false);
    employeeDT.columns.adjust().draw(false);
}

function addEmployeeToMonthly(empId) {
    if (!PERMISSIONS.add) {
        return;
    }

    const period = getPeriod();

    request({
        method: 'POST',
        url: ROUTES.addEmployee,
        data: {
            _token: CSRF,
            emp_id: empId,
            month: period.month,
            year: period.year
        },
        success: function (res) {
            if (res?.status) {
                Swal.fire({
                    icon: 'success',
                    title: 'Added!',
                    timer: 1000,
                    showConfirmButton: false
                });

                bootstrap.Modal.getOrCreateInstance(document.getElementById('employeeModal')).hide();
                loadDtrMonthly();
                return;
            }

            Swal.fire('Error', res?.message || 'Failed to add employee.', 'error');
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to add employee.', 'error');
        }
    });
}

window.openScheduleModal = function (scheduleId, empName) {
    if (!PERMISSIONS.view) {
        return;
    }

    const period = getPeriod();

    $('#sched_emp_id').val(scheduleId);
    $('#sched_month').val(period.month);
    $('#sched_year').val(period.year);
    $('#sched_subtitle').text(empName);
    $('#sched_period_label').text($('#periodMonth option:selected').text() + ' ' + period.year);

    WEEKLY_SCHEDULE = {};
    buildScheduleRows(period.month, period.year);

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('scheduleModal'));
    modal.show();

    request({
        method: 'GET',
        url: ROUTES.scheduleLoad,
        data: {
            emp_id: scheduleId,
            month: period.month,
            year: period.year
        },
        success: function (res) {
            if (res?.status && res?.data?.schedule) {
                WEEKLY_SCHEDULE = res.data.weekly_schedule || {};
                NIGHT_DIFFERENTIAL = res.data.night_differential || NIGHT_DIFFERENTIAL;
                $('#nightDiffRule').text(NIGHT_DIFFERENTIAL.enabled
                    ? `Night differential preview: ${normalizeTime(NIGHT_DIFFERENTIAL.start)}–${normalizeTime(NIGHT_DIFFERENTIAL.end)} at ${NIGHT_DIFFERENTIAL.rate_percent}% (actual worked time is used in payroll).`
                    : 'Night differential is currently disabled in DTR Schedule settings.');
                Object.entries(res.data.schedule).forEach(([date, schedule]) => renderScheduleRow(date, schedule));
            }
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load schedule.', 'error');
        }
    });
};

window.deleteMonthlyEmployee = function (scheduleId, empName) {
    if (!PERMISSIONS.delete) {
        return;
    }

    Swal.fire({
        icon: 'warning',
        title: 'Delete ' + empName + '?',
        text: 'This removes the monthly override. The weekly schedule will be used after the DTR period is re-evaluated.',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        const period = getPeriod();

        request({
            method: 'DELETE',
            url: String(ROUTES.delete).replace(':id', scheduleId),
            data: {
                _token: CSRF,
                month: period.month,
                year: period.year
            },
            success: function (res) {
                if (res?.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: res.message,
                        confirmButtonText: 'OK'
                    });

                    loadDtrMonthly();
                    return;
                }

                Swal.fire('Error', res?.message || 'Delete failed.', 'error');
            },
            error: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
};

function pad2(n) {
    return String(n).padStart(2, '0');
}

function isoDate(y, m, d) {
    return y + '-' + pad2(m) + '-' + pad2(d);
}

function buildScheduleRows(month, year) {
    const m = parseInt(month, 10);
    const y = parseInt(year, 10);
    const daysInMonth = new Date(y, m, 0).getDate();

    const tbody = document.getElementById('schedBody');
    tbody.innerHTML = '';

    for (let d = 1; d <= daysInMonth; d++) {
        const iso = isoDate(y, m, d);
        const dateObj = new Date(y, m - 1, d);
        const dayOfWeek = dateObj.toLocaleDateString('en-US', { weekday: 'short' });
        const label = iso + ' (' + dayOfWeek + ')';

        tbody.insertAdjacentHTML('beforeend', `
            <tr data-date="${iso}">
                <td class="fw-semibold">${label}</td>
                <td class="status-cell">${dayTypeHtml('rest')}</td>
                ${timeCellHtml('am_in')}
                ${timeCellHtml('am_out')}
                ${timeCellHtml('pm_in')}
                ${timeCellHtml('pm_out')}
                <td class="night-cell text-center"><span class="night-preview text-muted">—</span></td>
            </tr>
        `);
        updateScheduleRow(tbody.lastElementChild);
    }
}

function dayTypeHtml(value) {
    const disabled = PERMISSIONS.update ? '' : 'disabled';
    return `<select class="form-select form-select-sm day-type" ${disabled}>
        <option value="work" ${value === 'work' ? 'selected' : ''}>Work Day</option>
        <option value="rest" ${value !== 'work' ? 'selected' : ''}>Rest Day</option>
    </select>`;
}

function renderScheduleRow(date, schedule) {
    const row = document.querySelector(`#schedBody tr[data-date="${date}"]`);
    if (!row) return;
    const status = schedule.day_type === 'work' ? 'work' : 'rest';
    row.querySelector('.day-type').value = status;
    [['am_in','amintime'], ['am_out','amouttime'], ['pm_in','pmintime'], ['pm_out','pmouttime']]
        .forEach(([key, property]) => {
            const input = row.querySelector(`input[data-key="${key}"]`);
            if (input) input.value = normalizeTime(schedule[property]);
        });
    updateScheduleRow(row);
}

function timeCellHtml(key) {
    const readOnlyAttr = PERMISSIONS.update ? '' : 'readonly';

    return `
        <td class="text-center time-cell">
            <div class="time-wrap">
                <input type="time"
                       class="form-control form-control-sm"
                       data-key="${key}"
                       ${readOnlyAttr}>
            </div>
        </td>
    `;
}

function inputHtml(key, value) {
    const readOnlyAttr = PERMISSIONS.update ? '' : 'readonly';

    return `
        <div class="time-wrap">
            <input type="time"
                   class="form-control form-control-sm"
                   data-key="${key}"
                   value="${normalizeTime(value)}"
                   ${readOnlyAttr}>
        </div>
    `;
}

function collectSchedulePayload() {
    const empId = $('#sched_emp_id').val();
    const month = $('#sched_month').val();
    const year = $('#sched_year').val();

    const data = [];
    document.querySelectorAll('#schedBody tr').forEach(function (tr) {
        const date = tr.getAttribute('data-date');

        const getValue = function (key) {
            const element = tr.querySelector(`input[data-key="${key}"]`);
            return element ? normalizeTime(element.value || '') : '';
        };

        data.push({
            date: date,
            day_type: tr.querySelector('.day-type')?.value || 'rest',
            am_in: getValue('am_in'),
            am_out: getValue('am_out'),
            pm_in: getValue('pm_in'),
            pm_out: getValue('pm_out')
        });
    });

    return {
        _token: CSRF,
        emp_id: empId,
        month: month,
        year: year,
        rows: JSON.stringify(data)
    };
}

function fillWeekdaysDefault() {
    if (!PERMISSIONS.update) {
        return;
    }

    Object.entries(WEEKLY_SCHEDULE).forEach(([date, schedule]) => renderScheduleRow(date, schedule));
}

function setAllRestDays() {
    if (!PERMISSIONS.update) {
        return;
    }

    document.querySelectorAll('#schedBody tr').forEach(function (row) {
        row.querySelector('.day-type').value = 'rest';
        row.querySelectorAll('input[type="time"]').forEach(input => input.value = '');
        updateScheduleRow(row);
    });
}

function confirmAllRestDays() {
    if (!PERMISSIONS.update) return;
    Swal.fire({
        icon: 'warning', title: 'Set every date as a rest day?',
        text: 'All time fields in this modal will be cleared. Nothing changes until you click Save Schedule.',
        showCancelButton: true, confirmButtonText: 'Set All Rest Days'
    }).then(result => { if (result.isConfirmed) setAllRestDays(); });
}

function updateScheduleRow(row) {
    if (!row) return;
    const isRest = row.querySelector('.day-type')?.value !== 'work';
    row.classList.toggle('rest-day-row', isRest);
    row.querySelectorAll('input[type="time"]').forEach(input => {
        input.disabled = isRest || !PERMISSIONS.update;
        if (isRest) input.value = '';
    });
    const preview = row.querySelector('.night-preview');
    if (!preview) return;
    const minutes = isRest || !NIGHT_DIFFERENTIAL.enabled ? 0 : scheduledNightMinutes(row);
    const overnight = rowIsOvernight(row);
    preview.className = `night-preview badge ${minutes > 0 ? 'bg-primary' : overnight ? 'bg-warning text-dark' : 'bg-light text-muted'}`;
    preview.textContent = minutes > 0 ? `${formatMinutes(minutes)} scheduled${overnight ? ' • overnight' : ''}` : (overnight ? 'Overnight' : 'None');
}

function rowIsOvernight(row) {
    return [['am_in','am_out'], ['pm_in','pm_out']].some(([a,b]) => {
        const start = row.querySelector(`[data-key="${a}"]`)?.value;
        const end = row.querySelector(`[data-key="${b}"]`)?.value;
        return start && end && timeMinutes(end) < timeMinutes(start);
    });
}

function scheduledNightMinutes(row) {
    return [['am_in','am_out'], ['pm_in','pm_out']].reduce((total, [a,b]) => {
        const start = row.querySelector(`[data-key="${a}"]`)?.value;
        const end = row.querySelector(`[data-key="${b}"]`)?.value;
        if (!start || !end) return total;
        let workStart = timeMinutes(start), workEnd = timeMinutes(end);
        if (workEnd <= workStart) workEnd += 1440;
        let nightStart = timeMinutes(NIGHT_DIFFERENTIAL.start), nightEnd = timeMinutes(NIGHT_DIFFERENTIAL.end);
        if (nightEnd <= nightStart) nightEnd += 1440;
        const overlap = (s1,e1,s2,e2) => Math.max(0, Math.min(e1,e2) - Math.max(s1,s2));
        return total + overlap(workStart, workEnd, nightStart, nightEnd)
            + overlap(workStart, workEnd, nightStart - 1440, nightEnd - 1440)
            + overlap(workStart, workEnd, nightStart + 1440, nightEnd + 1440);
    }, 0);
}

function timeMinutes(value) {
    const [hours, minutes] = normalizeTime(value).split(':').map(Number);
    return (hours || 0) * 60 + (minutes || 0);
}

function formatMinutes(minutes) {
    return `${Math.floor(minutes / 60)}h ${minutes % 60}m`;
}

function normalizeTime(value) {
    const v = String(value || '').trim();
    if (!v) {
        return '';
    }

    return v.length >= 5 ? v.substring(0, 5) : v;
}

function request(options) {
    if (typeof window.ajaxRequest === 'function') {
        return window.ajaxRequest({
            method: options.method,
            url: options.url,
            data: options.data || {},
            successCallback: options.success,
            errorCallback: options.error
        });
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
        success: options.success,
        error: options.error
    });
}

function escapeHtml(str) {
    return String(str == null ? '' : str)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function escapeJs(str) {
    return String(str == null ? '' : str)
        .replaceAll('\\', '\\\\')
        .replaceAll("'", "\\'")
        .replaceAll('"', '\\"')
        .replaceAll('\n', '\\n')
        .replaceAll('\r', '\\r');
}
