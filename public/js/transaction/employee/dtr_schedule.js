const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtrTable = null;
let assignTargetEmployeeTable = null;
let schedModal = null;
let assignAllScheduleModal = null;
let assignTargetEmployeePickerModal = null;
let dtrSettingsModal = null;
let assignTargetEmployeeOptions = [];
let selectedAssignTargetEmployees = new Map();
let openTargetPickerAfterAssignModalCloses = false;
let scheduleEmployeeName = '';
let scheduleHistoryVersions = [];
let editingScheduleVersion = null;
let scheduleHistoryRequest = 0;

function scheduleError(xhr, fallback) {
    const errors = Object.values(xhr?.responseJSON?.errors || {}).flat();
    return errors.length ? errors.join('\n') : (xhr?.responseJSON?.message || fallback);
}

function historyTime(value) {
    return !value || ['0', '00:00', '00:00:00'].includes(String(value)) ? '—' : escapeHtml(fmtTimeInput(value));
}

function openScheduleHistory() {
    editingScheduleVersion = null;
    $('#scheduleEditorPane').addClass('d-none');
    $('#scheduleHistoryPane').removeClass('d-none');
    $('#btnSaveSchedule').hide();
    if (!$('#scheduleHistoryYear').val()) {
        $('#scheduleHistoryMonth').val(CFG.historyDefaults?.month ?? new Date().getMonth() + 1);
        $('#scheduleHistoryYear').val(CFG.historyDefaults?.year ?? new Date().getFullYear());
    }
    loadScheduleHistory();
}

function historyDateLabel(value) {
    return new Date(`${value}T12:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

function loadScheduleHistory() {
    const employeeId = String($('#schedEmployeeId').val());
    const month = Number($('#scheduleHistoryMonth').val());
    const year = Number($('#scheduleHistoryYear').val());
    if (!month || !Number.isInteger(year) || year < 1900 || year > 9999) return;
    const requestId = ++scheduleHistoryRequest;
    scheduleHistoryVersions = [];
    $('#scheduleHistoryVersions').html('<div class="text-muted py-3">Loading schedule history...</div>');
    $('#scheduleDateResult').empty();
    ajaxRequestCompat({
        method: 'GET', url: ROUTES.scheduleHistory,
        data: { employee_id: employeeId, month: month, year: year },
        successCallback: function (res) {
            if (requestId !== scheduleHistoryRequest || String($('#schedEmployeeId').val()) !== employeeId) return;
            scheduleHistoryVersions = res.data?.versions || [];
            $('#scheduleDateResult').html(`<strong>${escapeHtml(res.data?.month_label || '')} Weekly Schedule</strong>`);
            const periods = (res.data?.periods || []).map(function (period) {
                const rows = period.rows.map(row => `<tr><td>${escapeHtml(historyDateLabel(row.date))}</td><td>${dayName(row.sday)}${row.has_schedule === false ? ' <span class="small text-muted">(no saved rule)</span>' : ''}</td><td>${historyTime(row.sinam)}</td><td>${historyTime(row.soutam)}</td><td>${historyTime(row.sinpm)}</td><td>${historyTime(row.soutpm)}</td></tr>`).join('');
                const actions = PERMISSIONS.edit ? (period.version_revisions || []).map(function (revision) {
                    const index = scheduleHistoryVersions.findIndex(version => version.revision === revision);
                    if (index < 0) return '';
                    const version = scheduleHistoryVersions[index];
                    const label = period.version_revisions.length > 1 ? `Edit ${version.effective_date ? historyDateLabel(version.effective_date) : 'legacy'} schedule` : 'Edit Schedule';
                    return `<button type="button" class="btn btn-outline-primary btn-sm btnEditScheduleVersion" data-version-index="${index}" title="Edit the saved version and its original applicable dates"><i class="bi bi-pencil-square"></i> ${escapeHtml(label)}</button>`;
                }).join('') : '';
                return `<section class="schedule-history-version">
                    <div class="schedule-history-heading"><strong>${escapeHtml(historyDateLabel(period.from))} &ndash; ${escapeHtml(historyDateLabel(period.to))}</strong><div class="d-flex flex-wrap gap-2">${actions}</div></div>
                    <div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Date</th><th>Day</th><th>AM In</th><th>AM Out</th><th>PM In</th><th>PM Out</th></tr></thead><tbody>${rows}</tbody></table></div></section>`;
            }).join('');
            $('#scheduleHistoryVersions').html(scheduleHistoryVersions.length && periods ? periods : '<div class="text-muted">No saved weekly schedules for this month.</div>');
        },
        errorCallback: function (xhr) {
            if (requestId !== scheduleHistoryRequest) return;
            $('#scheduleHistoryVersions').html(`<div class="alert alert-danger">${escapeHtml(scheduleError(xhr, 'Unable to load schedule history.'))}</div>`);
        }
    });
}

function editScheduleVersion(index) {
    const version = scheduleHistoryVersions[index];
    if (!PERMISSIONS.edit || !version) return;
    editingScheduleVersion = version;
    $('#scheduleHistoryPane').addClass('d-none');
    $('#scheduleEditorPane').removeClass('d-none');
    $('#schedEffectiveDate').val(version.effective_date || '').prop('required', false);
    $('#schedEndDate').val(version.end_date || '');
    $('#scheduleCorrectionReason').val('');
    $('#scheduleCorrectionWrap').removeClass('d-none');
    $('#scheduleEditorNotice').text('Editing a saved version. This corrects its existing dates and hours. A blank start date identifies the legacy fallback schedule.');
    $('#btnSaveSchedule').show().html('<i class="bi bi-save"></i> Save Changes');
    renderSchedule(version.rows);
    $('#schedModal .modal-body').scrollTop(0);
}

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
    const dtDom = "<'dt-scroll'tr>";
    const modalDtDom = "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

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
    window.LeaveCreditDataTableFooter?.bind(dtrTable);

    assignTargetEmployeeTable = $('#assignTargetEmployeeTable').DataTable({
        processing: true,
        paging: true,
        searching: false,
        ordering: true,
        lengthChange: true,
        pageLength: 10,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: modalDtDom,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [0, 1], className: 'text-center' }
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

    $('#assignBranch').select2({
        ...s2Base,
        dropdownParent: $('#assignTargetEmployeePickerModal'),
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#assignDepartment').select2({
        ...s2Base,
        dropdownParent: $('#assignTargetEmployeePickerModal'),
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

function loadAssignDepartments(selectedDepartmentId = null) {
    return loadDepartmentsInto($('#assignDepartment'), $('#assignBranch').val(), selectedDepartmentId);
}

function loadDepartmentsInto($target, branchId, selectedValue = null) {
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

            const valueToRestore = selectedValue !== null ? selectedValue : ($target.val() || '');
            $target.html(html).val(valueToRestore);

            if ($.fn.select2) {
                $target.trigger('change');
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
            assignTargetEmployeeOptions = rows;

            rows.forEach(function (row) {
                if (row.has_schedule) {
                    const option = `<option value="${row.id ?? ''}">${escapeHtml(row.label ?? row.name ?? '')}</option>`;
                    html += option;
                }
            });

            $('#assignScheduleEmployee').html(html).trigger('change.select2');
            renderAssignTargetEmployeePicker();
        },
        errorCallback: function () {
            assignTargetEmployeeOptions = [];
            $('#assignScheduleEmployee').html('<option value="">Select schedule source</option>').trigger('change.select2');
            renderAssignTargetEmployeePicker();
        }
    });
}

function renderAssignTargetEmployeePicker() {
    const filtered = filteredAssignTargetEmployees();

    assignTargetEmployeeTable.clear().rows.add(filtered.map(function (employee, index) {
        const employeeId = Number(employee.id);
        const checked = selectedAssignTargetEmployees.has(employeeId) ? 'checked' : '';

        return [
            index + 1,
            `<input type="checkbox" class="form-check-input assign-target-employee-checkbox" value="${employeeId}" ${checked}>`,
            escapeHtml(employee.code ?? employee.ecode ?? '-'),
            escapeHtml(employee.name ?? employee.label ?? ''),
            escapeHtml(employee.designation ?? ''),
            escapeHtml(employee.department ?? ''),
            escapeHtml(employee.branch ?? '')
        ];
    })).draw(false);

    assignTargetEmployeeTable.columns.adjust().draw(false);
    syncAssignTargetSelectAllState(filtered);
    updateAssignTargetEmployeeSummary();
}

function filteredAssignTargetEmployees() {
    const keyword = String($('#assignTargetEmployeeSearch').val() || '').trim().toLowerCase();
    const branchId = String($('#assignBranch').val() || '');
    const departmentId = String($('#assignDepartment').val() || '');
    return assignTargetEmployeeOptions.filter(function (employee) {
        if (branchId && String(employee.branch_id ?? '') !== branchId) return false;
        if (departmentId && String(employee.department_id ?? '') !== departmentId) return false;

        if (!keyword) return true;

        return [employee.code, employee.ecode, employee.name, employee.label]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
            .includes(keyword);
    });
}

function syncAssignTargetSelectAllState(filtered) {
    const selectedVisibleCount = filtered.filter((employee) => selectedAssignTargetEmployees.has(Number(employee.id))).length;
    const selectAll = $('#assignTargetSelectAllVisible');

    selectAll.prop('checked', filtered.length > 0 && selectedVisibleCount === filtered.length);
    selectAll.prop('indeterminate', selectedVisibleCount > 0 && selectedVisibleCount < filtered.length);
}

function updateAssignTargetEmployeeSummary() {
    const employees = Array.from(selectedAssignTargetEmployees.values());
    const count = employees.length;
    const $summary = $('#assignTargetEmployeeSummary');

    $('#assignTargetEmployeeSelectedCount').text(`${count} selected`);

    if (!count) {
        $summary.text('No employees selected.');
        return;
    }

    const names = employees.slice(0, 3).map((employee) => escapeHtml(employee.name ?? employee.label ?? 'Employee'));
    const remaining = count - names.length;
    $summary.html(`<strong>${count} employee${count === 1 ? '' : 's'} selected</strong>: ${names.join(', ')}${remaining > 0 ? ` and ${remaining} more` : ''}`);
}

function clearAssignTargetEmployees() {
    selectedAssignTargetEmployees.clear();
    renderAssignTargetEmployeePicker();
}

function applyAssignTargetEmployees() {
    const $inputs = $('#assignTargetEmployeeInputs');
    $inputs.empty();

    Array.from(selectedAssignTargetEmployees.keys()).forEach(function (employeeId) {
        $inputs.append(`<input type="hidden" name="employee_ids[]" value="${employeeId}">`);
    });

    if (assignTargetEmployeePickerModal) {
        assignTargetEmployeePickerModal.hide();
    }
    updateAssignTargetEmployeeSummary();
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
            data-id="${id ?? ''}"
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
            <tr data-sday="${row.sday}">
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
    const requestId = ++scheduleHistoryRequest;
    editingScheduleVersion = null;
    scheduleHistoryVersions = [];
    scheduleEmployeeName = employeeName;
    $('#scheduleHistoryPane, #scheduleCorrectionWrap').addClass('d-none');
    $('#scheduleEditorPane').removeClass('d-none');
    $('#scheduleEditorNotice').text('The newly saved schedule overrides older weekly schedules within its applicable dates. After it ends, the previous applicable schedule resumes.');
    $('#scheduleCorrectionReason').val('');
    $('#scheduleHistoryMonth').val(CFG.historyDefaults?.month ?? new Date().getMonth() + 1);
    $('#scheduleHistoryYear').val(CFG.historyDefaults?.year ?? new Date().getFullYear());
    $('#btnSaveSchedule').toggle(!!PERMISSIONS.edit).html('<i class="bi bi-save"></i> Save Schedule');
    $('#schedEffectiveDate').prop('required', true);
    $('#schedEffectiveDate, #schedEndDate').prop('disabled', !PERMISSIONS.edit);
    $('#schedEmployeeId').val(employeeId);
    $('#schedDtrId').val(dtrId);
    $('#schedEffectiveDate').val(todayString());
    $('#schedEndDate').val('');
    $('#schedModalSubtitle').text(employeeName || 'Weekly employee schedule');

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.getSchedule,
        data: {
            employee_id: employeeId
        },
        successCallback: function (res) {
            if (requestId !== scheduleHistoryRequest || String($('#schedEmployeeId').val()) !== String(employeeId)) return;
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

    const effectiveDate = $('#schedEffectiveDate').val();
    const endDate = $('#schedEndDate').val();
    const reason = $('#scheduleCorrectionReason').val().trim();
    if ((!editingScheduleVersion && !effectiveDate) || (effectiveDate && endDate && endDate < effectiveDate)) {
        Swal.fire('Check dates', 'Enter a start date and an end date on or after it.', 'warning');
        return;
    }
    if (editingScheduleVersion && !reason) {
        Swal.fire('Reason required', 'Explain why this saved schedule needs correcting.', 'warning');
        return;
    }
    const rows = [];

    $('#schedBody tr').each(function () {
        const inputs = $(this).find('.sched-input');
        if (!inputs.length) return;

        const id = inputs.first().data('id');

        const rowData = { id: id || null, sday: $(this).data('sday') };

        inputs.each(function () {
            const key = $(this).data('key');
            rowData[key] = $(this).val() || '';
        });

        rows.push(rowData);
    });

    const $save = $('#btnSaveSchedule').prop('disabled', true);
    const isCorrection = !!editingScheduleVersion;
    ajaxRequestCompat({
        method: 'POST',
        url: isCorrection ? ROUTES.updateHistory : ROUTES.saveSchedule,
        data: {
            _token: CSRF,
            employee_id: $('#schedEmployeeId').val(),
            effective_date: $('#schedEffectiveDate').val(),
            end_date: $('#schedEndDate').val(),
            rows: rows,
            ...(isCorrection ? { revision: editingScheduleVersion.revision, reason: reason } : {})
        },
        successCallback: function (res) {
            $save.prop('disabled', false);
            if (res.status) {
                openScheduleHistory();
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
            $save.prop('disabled', false);
            Swal.fire(
                'Error',
                scheduleError(xhr, 'Failed to save schedule.'),
                'error'
            );
        }
    });
}

function todayString() {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function openAssignAllScheduleModal() {
    $('#assignAllScheduleForm')[0].reset();
    $('#assignEffectiveDate').val(todayString());
    $('#assignAllSummary').addClass('d-none').empty();
    selectedAssignTargetEmployees.clear();
    $('#assignTargetEmployeeSearch').val('');
    $('#assignTargetEmployeeInputs').empty();
    updateAssignTargetEmployeeSummary();
    $('#assignBranch').val($('#filterBranch').val() || '').trigger('change');
    loadAssignDepartments($('#filterDepartment').val() || '');
    loadScheduleOptions();

    if (assignAllScheduleModal) {
        assignAllScheduleModal.show();
    }
}

function submitAssignAllSchedule() {
    if (!PERMISSIONS.edit) {
        return;
    }

    if (!selectedAssignTargetEmployees.size) {
        Swal.fire('Employee Required', 'Please select at least one target employee in the employee picker.', 'warning');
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
            employee_ids: Array.from(selectedAssignTargetEmployees.keys()),
            effective_date: $('#assignEffectiveDate').val(),
            end_date: $('#assignEndDate').val(),
            employee_status: 'active',
            branch_id: $('#assignBranch').val(),
            department_id: $('#assignDepartment').val(),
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
            $('#lateGracePerPunch').prop('checked', String(res?.data?.dtr_late_grace_per_punch ?? 1) === '1');
            $('#approverLateGraceMinutes').val(res?.data?.dtr_approver_late_grace_minutes ?? 30);
            $('#approverLateGracePerDay').prop('checked', String(res?.data?.dtr_approver_late_grace_per_day ?? 1) === '1');
            $('#undertimeGraceMinutes').val(res?.data?.dtr_undertime_grace_minutes ?? 0);
            $('#undertimeGracePerPunch').prop('checked', String(res?.data?.dtr_undertime_grace_per_punch ?? 1) === '1');
            $('#approverUndertimeGraceMinutes').val(res?.data?.dtr_approver_undertime_grace_minutes ?? 3);
            $('#approverUndertimeGracePerDay').prop('checked', String(res?.data?.dtr_approver_undertime_grace_per_day ?? 1) === '1');
            $('#nightDiffEnabled').prop('checked', String(res?.data?.night_diff_enabled ?? 1) === '1');
            $('#nightDiffStartTime').val(res?.data?.night_diff_start_time ?? '22:00');
            $('#nightDiffEndTime').val(res?.data?.night_diff_end_time ?? '05:00');
            $('#nightDiffRatePercent').val(res?.data?.night_diff_rate_percent ?? 10);
            $('#settingsReevaluateFrom').val(res?.data?.reevaluate_from ?? '');
            $('#settingsReevaluateTo').val(res?.data?.reevaluate_to ?? '');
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
            dtr_late_grace_minutes: $('#lateGraceMinutes').val(),
            dtr_late_grace_per_punch: $('#lateGracePerPunch').is(':checked') ? 1 : 0,
            dtr_approver_late_grace_minutes: $('#approverLateGraceMinutes').val(),
            dtr_approver_late_grace_per_day: $('#approverLateGracePerDay').is(':checked') ? 1 : 0,
            dtr_undertime_grace_minutes: $('#undertimeGraceMinutes').val(),
            dtr_undertime_grace_per_punch: $('#undertimeGracePerPunch').is(':checked') ? 1 : 0,
            dtr_approver_undertime_grace_minutes: $('#approverUndertimeGraceMinutes').val(),
            dtr_approver_undertime_grace_per_day: $('#approverUndertimeGracePerDay').is(':checked') ? 1 : 0,
            night_diff_enabled: $('#nightDiffEnabled').is(':checked') ? 1 : 0,
            night_diff_start_time: $('#nightDiffStartTime').val(),
            night_diff_end_time: $('#nightDiffEndTime').val(),
            night_diff_rate_percent: $('#nightDiffRatePercent').val(),
            reevaluate_from: $('#settingsReevaluateFrom').val(),
            reevaluate_to: $('#settingsReevaluateTo').val()
        },
        successCallback: function (res) {
            if (dtrSettingsModal) {
                dtrSettingsModal.hide();
            }
            Swal.fire('Saved', res?.message || 'DTR settings saved successfully.', 'success');
            $button.prop('disabled', false).html(originalText);
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', scheduleError(xhr, 'Unable to save DTR settings.'), 'error');
            $button.prop('disabled', false).html(originalText);
        }
    });
}

function bindEvents() {
    $('#btnScheduleHistory').on('click', openScheduleHistory);
    $('#scheduleHistoryMonth, #scheduleHistoryYear').on('change', loadScheduleHistory);
    $('#btnScheduleEditor').on('click', function () {
        loadSchedule($('#schedEmployeeId').val(), scheduleEmployeeName, $('#schedDtrId').val());
    });
    $('#scheduleHistoryVersions').on('click', '.btnEditScheduleVersion', function () {
        editScheduleVersion(Number($(this).data('version-index')));
    });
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

    $('#btnOpenAssignTargetEmployeePicker').on('click', function () {
        renderAssignTargetEmployeePicker();
        if (!assignTargetEmployeePickerModal) return;

        if (assignAllScheduleModal && document.getElementById('assignAllScheduleModal')?.classList.contains('show')) {
            openTargetPickerAfterAssignModalCloses = true;
            assignAllScheduleModal.hide();
        } else {
            assignTargetEmployeePickerModal.show();
        }
    });

    $('#assignTargetEmployeeSearch').on('input', function () {
        renderAssignTargetEmployeePicker();
    });

    $('#assignBranch, #assignDepartment').on('change', function () {
        renderAssignTargetEmployeePicker();
    });

    $('#assignTargetSelectAllVisible').on('change', function () {
        const shouldSelect = $(this).is(':checked');
        filteredAssignTargetEmployees().forEach(function (employee) {
            const employeeId = Number(employee.id);
            if (shouldSelect) {
                selectedAssignTargetEmployees.set(employeeId, employee);
            } else {
                selectedAssignTargetEmployees.delete(employeeId);
            }
        });

        renderAssignTargetEmployeePicker();
    });

    $('#assignTargetEmployeeTable tbody').on('change', '.assign-target-employee-checkbox', function () {
        const actualEmployeeId = Number($(this).val());
        const employee = assignTargetEmployeeOptions.find((item) => Number(item.id) === actualEmployeeId);

        if (!employee) return;

        if ($(this).is(':checked')) {
            selectedAssignTargetEmployees.set(actualEmployeeId, employee);
        } else {
            selectedAssignTargetEmployees.delete(actualEmployeeId);
        }

        renderAssignTargetEmployeePicker();
    });

    $('#btnClearAssignTargetEmployees').on('click', function () {
        clearAssignTargetEmployees();
    });

    $('#btnApplyAssignTargetEmployees').on('click', function () {
        applyAssignTargetEmployees();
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

    $('#assignTargetEmployeePickerModal').on('shown.bs.modal', function () {
        assignTargetEmployeeTable.columns.adjust().draw(false);
    });

    $('#assignTargetEmployeePickerModal').on('hidden.bs.modal', function () {
        if (assignAllScheduleModal && !openTargetPickerAfterAssignModalCloses) {
            assignAllScheduleModal.show();
        }
    });

    $('#assignAllScheduleModal').on('hidden.bs.modal', function () {
        if (!openTargetPickerAfterAssignModalCloses || !assignTargetEmployeePickerModal) {
            return;
        }

        openTargetPickerAfterAssignModalCloses = false;
        assignTargetEmployeePickerModal.show();
    });
}

$(document).ready(function () {
    initDataTable();
    initSelect2();

    const schedModalElement = document.getElementById('schedModal');
    schedModal = schedModalElement ? new bootstrap.Modal(schedModalElement) : null;
    const assignAllModalElement = document.getElementById('assignAllScheduleModal');
    assignAllScheduleModal = assignAllModalElement ? new bootstrap.Modal(assignAllModalElement) : null;
    const assignTargetPickerModalElement = document.getElementById('assignTargetEmployeePickerModal');
    assignTargetEmployeePickerModal = assignTargetPickerModalElement ? new bootstrap.Modal(assignTargetPickerModalElement) : null;
    const dtrSettingsModalElement = document.getElementById('dtrSettingsModal');
    dtrSettingsModal = dtrSettingsModalElement ? new bootstrap.Modal(dtrSettingsModalElement) : null;

    bindEvents();

    if (PERMISSIONS.view) {
        loadBranches();
        loadDtrScheduleList();
    }
});
