const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const DEFAULTS = CFG.defaults || {};

let leaveTable = null;
let employeeTable = null;
let employeeModalInstance = null;
let leaveModalInstance = null;
let leaveDtrModalInstance = null;
let currentLeaveBalance = {
    configured: false,
    integrity_error: false,
    domain_version: null,
    is_sil_aware: false,
    available_vl: 0,
    available_sl: 0,
    available_sil: 0
};

$(function () {
    const $leaveForm = $('#leaveForm');
    const $leaveDtrForm = $('#leaveDtrForm');
    const $leaveTable = $('#leaveTable');
    const $employeeTable = $('#employeeTable');
    const $leaveTableBody = $('#leaveTable tbody');
    const $employeeTableBody = $('#employeeTable tbody');

    const leaveModalEl = document.getElementById('leaveModal');
    const employeeModalEl = document.getElementById('employeeModal');
    const leaveDtrModalEl = document.getElementById('leaveDtrModal');

    if (leaveModalEl) {
        leaveModalInstance = new bootstrap.Modal(leaveModalEl);
    }

    if (employeeModalEl) {
        employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    }

    if (leaveDtrModalEl) {
        leaveDtrModalInstance = new bootstrap.Modal(leaveDtrModalEl);
    }

    function ajaxRequest(options) {
        return $.ajax({
            url: options.url || '',
            type: options.method || options.type || 'GET',
            data: options.data || {},
            headers: {
                'X-CSRF-TOKEN': CSRF,
                ...(options.headers || {})
            }
        });
    }

    function apiUrl(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function decodeHtml(value) {
        return $('<textarea/>').html(value ?? '').text();
    }

    function getErrorMessage(xhr, fallback) {
        return xhr?.responseJSON?.message || fallback;
    }

    function showError(message, title = 'Error') {
        Swal.fire(title, message, 'error');
    }

    function showValidationErrors(xhr) {
        const errors = xhr?.responseJSON?.errors || {};
        const firstKey = Object.keys(errors)[0];

        if (firstKey && Array.isArray(errors[firstKey]) && errors[firstKey][0]) {
            Swal.fire('Validation Error', errors[firstKey][0], 'warning');
            return true;
        }

        return false;
    }

    function resetEmployeePickerFilters() {
        $('#employeeModalSearch').val('');
        $('#empFilterBranch').val('');
        $('#empFilterDepartment').val('');

        if ($.fn.select2) {
            $('#empFilterBranch').trigger('change.select2');
            $('#empFilterDepartment').trigger('change.select2');
        }
    }

    function initTables() {
        const dtDom = "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

        leaveTable = $leaveTable.DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: dtDom,
            pageLength: 10,
            language: {
                emptyTable: 'No data available in table'
            },
            columnDefs: [
                { targets: [7], orderable: false, searchable: false, className: 'text-end' }
            ]
        });

        employeeTable = $employeeTable.DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: true,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: dtDom,
            pageLength: 10,
            language: {
                emptyTable: 'No employees found.'
            },
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-center' }
            ]
        });
    }

    function initSelect2() {
        if (!$.fn.select2) {
            return;
        }

        const baseConfig = {
            width: '100%',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        };

        $('#empFilterBranch').select2({
            ...baseConfig,
            placeholder: 'All Branch'
        });

        $('#empFilterDepartment').select2({
            ...baseConfig,
            placeholder: 'All Department'
        });
    }

    function renderStatus(status) {
        const raw = status ?? 'Unknown';
        const value = String(raw).trim().toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value === 'checked by department head') {
            return '<span class="badge bg-info text-dark">Checked by Department Approver</span>';
        }

        if (value === 'for checking of department head') {
            return '<span class="badge bg-warning text-dark">For checking of Department Approver</span>';
        }

        if (value === 'disapproved by department head') {
            return '<span class="badge bg-danger">Disapproved by Department Approver</span>';
        }

        if (value === 'disapproved') {
            return '<span class="badge bg-danger">Disapproved</span>';
        }

        return `<span class="badge bg-secondary">${escapeHtml(raw)}</span>`;
    }

    function renderAction(row) {
        let html = '<div class="d-flex justify-content-end gap-1">';

        if (PERMISSIONS.view && row.viewable) {
            html += `
                <button type="button" class="btn btn-outline-secondary btn-sm btn-view-leave" data-id="${row.id}" title="View Details" aria-label="View Leave Details">
                    <i class="bi bi-eye"></i>
                </button>
            `;
        }

        if (PERMISSIONS.edit && row.editable) {
            html += `
                <button type="button" class="btn btn-success btn-sm btn-edit-leave" data-id="${row.id}" title="Edit Leave">
                    <i class="fas fa-edit"></i>
                </button>
            `;
        }

        if (PERMISSIONS.setDtr && row.can_set_dtr) {
            html += `
                <button type="button" class="btn btn-warning btn-sm btn-dtr-leave" data-id="${row.id}" title="Set Leave DTR (legacy recovery only)" aria-label="Set Leave DTR legacy recovery">
                    <i class="bi bi-clock-history"></i>
                </button>
            `;
        }

        if (PERMISSIONS.delete && row.deletable) {
            html += `
                <button type="button" class="btn btn-danger btn-sm btn-delete-leave" data-id="${row.id}" title="Delete Leave" aria-label="Delete Leave">
                    <i class="fas fa-trash"></i>
                </button>
            `;
        }

        if (PERMISSIONS.print) {
            html += `
                <button type="button" class="btn btn-outline-primary btn-sm btn-print-leave" data-id="${row.id}" title="Print Leave Request Form" aria-label="Print Leave Request Form">
                    <i class="bi bi-printer"></i>
                </button>
            `;
        }

        html += '</div>';

        return html;
    }

    function renderEmployees(rows) {
        employeeTable.clear();

        (Array.isArray(rows) ? rows : []).forEach((row, index) => {
            const id = row.id ?? row.employee_id ?? '';
            const name = row.employee_name ?? row.name ?? '';
            const code = row.code ?? '';
            const designation = row.designation ?? '';
            const department = row.department_name ?? row.department ?? '';
            const branch = row.branch_name ?? row.branch ?? '';

            employeeTable.row.add([
                index + 1,
                escapeHtml(code),
                escapeHtml(name),
                escapeHtml(designation),
                escapeHtml(department),
                escapeHtml(branch),
                `
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary fw-semibold"
                        data-pick-emp="1"
                        data-id="${escapeHtml(id)}"
                        data-name="${escapeHtml(name)}"
                    >
                        Select
                    </button>
                `
            ]);
        });

        employeeTable.draw(false);
        employeeTable.columns.adjust().draw(false);
    }

    function renderLeaveSpendPanel(type) {
        $('.leave-spend-block').addClass('leave-hidden');
        $('#leaveSpendDefault').addClass('leave-hidden');
        $('#leaveTypeOtherWrap').toggleClass('leave-hidden', type !== 'Others');

        if (type === 'Vacation Leave') {
            $('#leaveSpendVacation').removeClass('leave-hidden');
            return;
        }

        if (type === 'Sick Leave') {
            $('#leaveSpendSick').removeClass('leave-hidden');
            return;
        }

        if (type === 'Maternity/Paternity') {
            $('#leaveSpendMaternity').removeClass('leave-hidden');
            return;
        }

        if (type === 'Forced Leave') {
            $('#leaveSpendForced').removeClass('leave-hidden');
            return;
        }

        if (type === 'Others') {
            $('#leaveSpendOthers').removeClass('leave-hidden');
            return;
        }

        $('#leaveSpendDefault').removeClass('leave-hidden');
    }

    function computeApplyTotal() {
        const sl = parseFloat($('#apply_sl').val()) || 0;
        const vl = parseFloat($('#apply_vl').val()) || 0;
        const sil = parseFloat($('#apply_sil').val()) || 0;
        const unpaid = parseFloat($('#requested_unpaid').val()) || 0;
        const other = parseFloat($('#requested_other').val()) || 0;
        const type = $('input[name="leave_type"]:checked').val() || '';
        const nwd = parseFloat($('#nwd').val()) || 0;
        let total = sl + vl + sil;
        total += unpaid + other;

        $('#apply_total').val(total > 0 ? total.toFixed(3) : '');
    }

    function autoFillApplyByLeaveType() {
        const type = $('input[name="leave_type"]:checked').val() || '';
        const nwd = parseFloat($('#nwd').val()) || 0;

        if (type === 'Sick Leave') {
            $('#apply_sl').val(nwd ? nwd.toFixed(3) : '');
            $('#apply_vl, #apply_sil').val('');
        } else if (type === 'Vacation Leave' || (type === 'Forced Leave' && !currentLeaveBalance.is_sil_aware)) {
            $('#apply_vl').val(nwd ? nwd.toFixed(3) : '');
            $('#apply_sl, #apply_sil').val('');
        } else if (type === 'Forced Leave' || type === 'Service Incentive Leave') {
            $('#apply_sil').val(nwd ? nwd.toFixed(3) : '');
            $('#apply_sl, #apply_vl').val('');
        } else {
            $('#apply_sl, #apply_vl, #apply_sil').val('');
        }

        computeApplyTotal();
    }

    function fillSpentLeave(row) {
        const spentCode = parseInt(row.spentleave_code || 0, 10);

        $('input[name="leave_spent_vacation"]').prop('checked', false);
        $('input[name="leave_spent_sick"]').prop('checked', false);

        $('#leave_spent_vacation_note').val('');
        $('#leave_spent_sick_note').val('');
        $('#leave_spent_maternity_note').val('');
        $('#leave_spent_forced_note').val('');
        $('#leave_spent_other_note').val('');

        if (spentCode === 1) {
            $('#spent_within_ph').prop('checked', true);
            $('#leave_spent_vacation_note').val(row.spentname || '');
            return;
        }

        if (spentCode === 2) {
            $('#spent_abroad').prop('checked', true);
            $('#leave_spent_vacation_note').val(row.spentname || '');
            return;
        }

        if (spentCode === 3) {
            $('#spent_hospital').prop('checked', true);
            $('#leave_spent_sick_note').val(row.spentname || '');
            return;
        }

        if (spentCode === 4) {
            $('#spent_outpatient').prop('checked', true);
            $('#leave_spent_sick_note').val(row.spentname || '');
            return;
        }

        const leaveType = row.leave_type || '';

        if (leaveType === 'Maternity/Paternity') {
            $('#leave_spent_maternity_note').val(row.spentname || '');
            return;
        }

        if (leaveType === 'Forced Leave') {
            $('#leave_spent_forced_note').val(row.spentname || '');
            return;
        }

        if (leaveType === 'Others') {
            $('#leave_spent_other_note').val(row.spentname || '');
        }
    }

    function updateBalanceView(data) {
        currentLeaveBalance = {
            configured: Boolean(data?.configured),
            integrity_error: Boolean(data?.integrity_error),
            domain_version: data?.domain_version ?? null,
            is_sil_aware: Boolean(data?.is_sil_aware),
            available_vl: parseFloat(data?.available_vl || 0),
            available_sl: parseFloat(data?.available_sl || 0),
            available_sil: parseFloat(data?.available_sil || 0)
        };

        $('#remaining_sl').text(parseFloat(data?.remaining_sl || 0).toFixed(3));
        $('#remaining_vl').text(parseFloat(data?.remaining_vl || 0).toFixed(3));
        $('#remaining_sil').text(parseFloat(data?.remaining_sil || 0).toFixed(3));
        $('#remaining_total').text(parseFloat(data?.remaining_total || 0).toFixed(3));
        $('#available_sl').text(currentLeaveBalance.available_sl.toFixed(3));
        $('#available_vl').text(currentLeaveBalance.available_vl.toFixed(3));
        $('#available_sil').text(currentLeaveBalance.available_sil.toFixed(3));
        $('#available_total').text(parseFloat(data?.available_total || 0).toFixed(3));
        $('#remaining_leave_value').text(`PHP ${parseFloat(data?.remaining_leave_value || 0).toFixed(2)}`);
        $('#balance_as_of').text(data?.balance_as_of || DEFAULTS.balanceMonth || '');

        $('.leave-sil-column').toggleClass('d-none', !currentLeaveBalance.is_sil_aware);
        $('#leaveServiceIncentiveChoice').toggleClass('leave-hidden', !currentLeaveBalance.is_sil_aware);

        const warning = String(data?.warning || '').trim();
        $('#leaveCreditWarning').toggleClass('d-none', warning === '').text(warning);
        applyLeaveTypeAvailability();
    }

    function applyLeaveTypeAvailability() {
        const vlUnavailable = !currentLeaveBalance.configured
            || currentLeaveBalance.integrity_error
            || currentLeaveBalance.available_vl <= 0;
        const slUnavailable = !currentLeaveBalance.configured
            || currentLeaveBalance.integrity_error
            || currentLeaveBalance.available_sl <= 0;
        const silUnavailable = !currentLeaveBalance.configured
            || currentLeaveBalance.integrity_error
            || !currentLeaveBalance.is_sil_aware
            || currentLeaveBalance.available_sil <= 0;

        $('#leave_vacation').prop('disabled', vlUnavailable);
        $('#leave_forced').prop('disabled', currentLeaveBalance.is_sil_aware ? silUnavailable : vlUnavailable);
        $('#leave_sick').prop('disabled', slUnavailable);
        $('#leave_service_incentive').prop('disabled', silUnavailable);

        const $selected = $('input[name="leave_type"]:checked');
        if ($selected.length && $selected.prop('disabled')) {
            $selected.prop('checked', false);
            renderLeaveSpendPanel('');
            $('#apply_sl, #apply_vl, #apply_sil, #apply_total').val('');
        }
    }

    function fetchBalance() {
        ajaxRequest({
            url: ROUTES.balance,
            method: 'GET',
            data: {
                filing_date: $('#filing_date').val(),
                leave_id: $('#leave_id').val()
            }
        })
            .done(function (res) {
                if (res?.success) {
                    updateBalanceView(res.data || {});
                }
            })
            .fail(function () {
                updateBalanceView({
                    remaining_sl: 0,
                    remaining_vl: 0,
                    remaining_total: 0,
                    available_sl: 0,
                    available_vl: 0,
                    available_sil: 0,
                    available_total: 0,
                    configured: false,
                    is_sil_aware: false,
                    warning: 'Unable to load authoritative leave credits.',
                    balance_as_of: DEFAULTS.balanceMonth || ''
                });
            });
    }

    function fetchProposal() {
        const type = $('input[name="leave_type"]:checked').val();
        const from = $('#inclusive_from').val();
        const to = $('#inclusive_to').val();
        if (!type || !from || !to || !$('#filing_date').val()) {
            return;
        }

        ajaxRequest({
            url: ROUTES.proposal,
            method: 'GET',
            data: {
                filing_date: $('#filing_date').val(),
                leave_type: type,
                inclusive_from: from,
                inclusive_to: to,
                duration_type: $('#duration_type').val() || 'whole_day',
                leave_id: $('#leave_id').val()
            }
        }).done(function (res) {
            const data = res?.data || {};
            $('#nwd').val(Number(data.number_of_working_days || 0).toFixed(3));
            $('#funding_version').val(data.funding_version || 0);
            const funding = data.funding || {};
            $('#apply_sl').val(Number(funding.sl || 0).toFixed(3));
            $('#apply_vl').val(Number(funding.vl || 0).toFixed(3));
            $('#apply_sil').val(Number(funding.sil || 0).toFixed(3));
            $('#requested_unpaid').val(Number(funding.unpaid || 0).toFixed(3));
            $('#requested_other').val(Number(funding.other || 0).toFixed(3));
            $('#apply_total').val(Number(funding.total || data.number_of_working_days || 0).toFixed(3));
            updateBalanceView(data.balance || {});
            computeApplyTotal();
        });
    }

    function syncDurationDateFields() {
        const duration = $('#duration_type').val() || 'whole_day';
        const half = duration !== 'whole_day';
        const type = $('input[name="leave_type"]:checked').val() || '';
        const supported = ['Vacation Leave', 'Sick Leave', 'Service Incentive Leave'].includes(type);

        $('#inclusive_to').prop('disabled', half).toggleClass('bg-light', half);
        if (half && $('#inclusive_from').val()) {
            $('#inclusive_to').val($('#inclusive_from').val());
        }
        $('#duration_type option[value="first_half"], #duration_type option[value="second_half"]')
            .prop('disabled', !supported);
        if (!supported && half) {
            $('#duration_type').val('whole_day');
        }
        $('#duration_help').text(half
            ? 'Half-day uses the selected date\'s first or second scheduled work segment.'
            : 'Multi-day requests remain whole-day only.');
    }

    function loadLeave() {
        ajaxRequest({
            url: ROUTES.list,
            method: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            }
        })
            .done(function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];

                leaveTable.clear();

                rows.forEach(function (row, index) {
                    leaveTable.row.add([
                        index + 1,
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(row.inclusive_date ?? ''),
                        escapeHtml(row.duration_label ?? 'Whole Day'),
                        escapeHtml(row.nwd ?? ''),
                        escapeHtml(row.leave_day ?? ''),
                        renderStatus(row.status),
                        renderAction(row)
                    ]);
                });

                leaveTable.draw(false);
            })
            .fail(function (xhr) {
                leaveTable.clear().draw();
                showError(getErrorMessage(xhr, 'An error occurred while loading leave data.'));
            });
    }

    function loadEmployees() {
        ajaxRequest({
            url: ROUTES.employees,
            method: 'GET',
            data: {
                branch_id: $('#empFilterBranch').val(),
                department_id: $('#empFilterDepartment').val()
            }
        })
            .done(function (res) {
                renderEmployees(res?.data || []);
            })
            .fail(function (xhr) {
                renderEmployees([]);
                showError(getErrorMessage(xhr, 'Failed to load employee list.'));
            });
    }

    function resetLeaveForm() {
        if ($leaveForm.length && $leaveForm[0]) {
            $leaveForm[0].reset();
        }

        $('#form_method').val('POST');
        $('#leave_id').val('');
        $('#filing_date').val(DEFAULTS.today || '');
        $('#inclusive_from').val(DEFAULTS.today || '');
        $('#inclusive_to').val(DEFAULTS.today || '');
        $('#duration_type').val('whole_day');
        $('#employee_name').val(DEFAULTS.employeeName || '');
        $('#recommended_by_id').val(DEFAULTS.supervisorId || '');
        $('#recommended_by').val(DEFAULTS.supervisorName || '');

        $('#apply_sl').val('');
        $('#apply_vl').val('');
        $('#apply_sil').val('');
        $('#requested_unpaid').val('');
        $('#requested_other').val('');
        $('#apply_total').val('');
        $('#funding_version').val('0');
        $('#approved_with_pay').val('');
        $('#approved_without_pay').val('');
        $('#approved_others').val('');
        $('#approved_others_text').val('');
        $('#final_disapproved_reason').val('');
        $('#disapproved_reason').val('');

        $('#leave_spent_vacation_note').val('');
        $('#leave_spent_sick_note').val('');
        $('#leave_spent_maternity_note').val('');
        $('#leave_spent_forced_note').val('');
        $('#leave_spent_other_note').val('');
        $('#leave_type_other').val('');
        $('input[name="leave_spent_vacation"]').prop('checked', false);
        $('input[name="leave_spent_sick"]').prop('checked', false);
        $('input[name="leave_type"]').prop('checked', false);

        updateBalanceView({
            remaining_sl: 0,
            remaining_vl: 0,
            remaining_total: 0,
            available_sl: 0,
            available_vl: 0,
            available_total: 0,
            configured: false,
            warning: '',
            balance_as_of: DEFAULTS.balanceMonth || ''
        });

        resetEmployeePickerFilters();
        renderLeaveSpendPanel('');
        syncDurationDateFields();
    }

    function openCreateModal() {
        resetLeaveForm();
        $('#leaveModalLabel').text('Add Leave Record');
        fetchBalance();
        leaveModalInstance.show();
    }

    function openEditModal(id) {
        resetLeaveForm();

        ajaxRequest({
            url: apiUrl(ROUTES.show, id),
            method: 'GET'
        })
            .done(function (res) {
                const row = res?.data || {};

                $('#form_method').val('PUT');
                $('#leaveModalLabel').text('Edit Leave Record');
                $('#leave_id').val(row.id || '');
                $('#filing_date').val(row.filing_date || '');
                $('#nwd').val(Number(row.nwd || 0).toFixed(3));
                $('#inclusive_from').val(row.inclusive_from || '');
                $('#inclusive_to').val(row.inclusive_to || '');
                $('#duration_type').val(row.duration_type || 'whole_day');
                $('#purpose').val(row.purpose || '');
                $('#recommended_by_id').val(row.recommended_by_id || '');
                $('#recommended_by').val(row.recommended_by || '');
                $('#leave_type_other').val(row.leave_type_other || '');
                $('#apply_sl').val(row.apply_sl || '');
                $('#apply_vl').val(row.apply_vl || '');
                $('#apply_sil').val(row.apply_sil || '');
                $('#requested_unpaid').val(row.requested_unpaid || '0.000');
                $('#requested_other').val(row.requested_other || '0.000');
                $('#funding_version').val(row.funding_version || 0);
                $('#approved_with_pay').val(row.approved_with_pay || '');
                $('#approved_without_pay').val(row.approved_without_pay || '');
                $('#approved_others').val(row.approved_others || '');
                $('#approved_others_text').val(row.approved_others_text || '');
                $('#final_disapproved_reason').val(row.final_disapproved_reason || '');
                $('#disapproved_reason').val(row.disapproved_reason || '');

                if (row.leave_type) {
                    $(`input[name="leave_type"][value="${row.leave_type}"]`).prop('checked', true);
                }

                renderLeaveSpendPanel(row.leave_type || '');
                syncDurationDateFields();
                fillSpentLeave(row);
                computeApplyTotal();
                updateBalanceView({
                    remaining_sl: row.remaining_sl,
                    remaining_vl: row.remaining_vl,
                    remaining_total: row.remaining_total,
                    available_sl: row.available_sl,
                    available_vl: row.available_vl,
                    available_total: row.available_total,
                    configured: row.configured,
                    integrity_error: row.integrity_error,
                    warning: row.warning,
                    balance_as_of: row.balance_as_of
                });

                leaveModalInstance.show();
                fetchProposal();
            })
            .fail(function (xhr) {
                showError(getErrorMessage(xhr, 'Failed to load leave record.'));
            });
    }

    function openDtrModal(id) {
        ajaxRequest({
            url: apiUrl(ROUTES.dtrForm, id),
            method: 'GET'
        })
            .done(function (res) {
                const row = res?.data || {};

                $('#dtr_leave_id').val(row.id || '');
                $('#dtr_inclusive_from').val(row.inclusive_from || '');
                $('#dtr_inclusive_to').val(row.inclusive_to || '');
                $('#dtr_resume_date').val(row.resume_date || '');
                $('#dtr_in_am').val(row.in_am || '');
                $('#dtr_out_am').val(row.out_am || '');
                $('#dtr_in_pm').val(row.in_pm || '');
                $('#dtr_out_pm').val(row.out_pm || '');

                leaveDtrModalInstance.show();
            })
            .fail(function (xhr) {
                showError(getErrorMessage(xhr, 'Failed to load DTR schedule.'));
            });
    }

    function submitLeaveForm() {
        const leaveId = $('#leave_id').val();
        const method = $('#form_method').val();
        let url = ROUTES.store;
        let payload = $leaveForm.serialize();
        // A disabled end-date control is intentionally used for half-day UX,
        // but disabled controls are omitted by jQuery serialize(). Keep the
        // server-side inclusive date contract explicit.
        if ($('#duration_type').val() !== 'whole_day') {
            payload += '&inclusive_to=' + encodeURIComponent($('#inclusive_to').val() || '');
        }

        if (method === 'PUT' && leaveId) {
            url = apiUrl(ROUTES.update, leaveId);
            payload += '&_method=PUT';
        }

        const form = $leaveForm[0];
        if (!employeeSubmitGuardBegin(form)) {
            return;
        }

        ajaxRequest({
            url: url,
            method: 'POST',
            data: payload
        })
            .done(function (res) {
                if (!res?.success) {
                    employeeSubmitGuardEnd(form);
                    showError(res?.message || 'Failed to save leave record.');
                    return;
                }

                employeeSubmitGuardEnd(form);
                leaveModalInstance.hide();

                Swal.fire({
                    icon: 'success',
                    title: res.message || 'Leave saved successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });

                resetLeaveForm();
                loadLeave();
            })
            .fail(function (xhr) {
                employeeSubmitGuardEnd(form);
                if (xhr.status === 422 && showValidationErrors(xhr)) {
                    return;
                }

                showError(getErrorMessage(xhr, 'Failed to save leave record.'));
            });
    }

    function submitDtrForm() {
        const leaveId = $('#dtr_leave_id').val();
        const form = $leaveDtrForm[0];
        if (!employeeSubmitGuardBegin(form)) {
            return;
        }

        ajaxRequest({
            url: apiUrl(ROUTES.dtrSave, leaveId),
            method: 'POST',
            data: $leaveDtrForm.serialize()
        })
            .done(function (res) {
                if (!res?.success) {
                    employeeSubmitGuardEnd(form);
                    showError(res?.message || 'Failed to save DTR schedule.');
                    return;
                }

                employeeSubmitGuardEnd(form);
                leaveDtrModalInstance.hide();

                Swal.fire({
                    icon: 'success',
                    title: res.message || 'DTR schedule saved successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });

                loadLeave();
            })
            .fail(function (xhr) {
                employeeSubmitGuardEnd(form);
                if (xhr.status === 422 && showValidationErrors(xhr)) {
                    return;
                }

                showError(getErrorMessage(xhr, 'Failed to save DTR schedule.'));
            });
    }

    function destroyLeave(id) {
        Swal.fire({
            title: 'Delete leave record?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            ajaxRequest({
                url: apiUrl(ROUTES.destroy, id),
                method: 'POST',
                data: {
                    _token: CSRF,
                    _method: 'DELETE'
                }
            })
                .done(function (res) {
                    if (!res?.success) {
                        showError(res?.message || 'Delete failed.');
                        return;
                    }

                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Deleted successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadLeave();
                })
                .fail(function (xhr) {
                    showError(getErrorMessage(xhr, 'Delete failed.'));
                });
        });
    }

    function renderEmployeeReviewRows(review) {
        const rows = Array.isArray(review?.rows) ? review.rows : [];
        if (!rows.length) {
            return '<div class="text-muted">No authoritative schedule review available.</div>';
        }

        return `<div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Date</th><th>Day</th><th>Schedule</th><th>Day Type</th><th>Actual DTR</th><th>Proposed Effect</th></tr></thead>
            <tbody>${rows.map(function (day) {
                const actual = day.current_dtr_status === 'Actual DTR Exists'
                    ? `${escapeHtml(day.actual_time_in || '—')} – ${escapeHtml(day.actual_time_out || '—')}`
                    : escapeHtml(day.current_dtr_status || 'No Actual DTR Yet');
                return `<tr><td>${escapeHtml(day.date || '')}</td><td>${escapeHtml(day.day || '')}</td><td>${escapeHtml(day.schedule || '')}</td><td>${escapeHtml(day.day_type || '')}</td><td>${actual}</td><td>${escapeHtml(day.proposed_leave_effect || '')}</td></tr>`;
            }).join('')}</tbody>
        </table></div>`;
    }

    function viewLeaveDetails(id) {
        ajaxRequest({ url: apiUrl(ROUTES.details, id), method: 'GET' })
            .done(function (res) {
                const data = res?.data || {};
                const requested = data.funding_display?.requested || {};
                const final = data.funding_display?.final;
                const funding = `Requested: VL ${Number(requested.vl || 0).toFixed(3)} · SL ${Number(requested.sl || 0).toFixed(3)} · SIL ${Number(requested.sil || 0).toFixed(3)} · Paid ${Number(requested.paid_total || 0).toFixed(3)} · Unpaid ${Number(requested.unpaid || 0).toFixed(3)}<br>${final ? `Final Approved: VL ${Number(final.vl || 0).toFixed(3)} · SL ${Number(final.sl || 0).toFixed(3)} · SIL ${Number(final.sil || 0).toFixed(3)} · Paid ${Number(final.paid_total || 0).toFixed(3)} · Unpaid ${Number(final.unpaid || 0).toFixed(3)}` : 'Final Approved: Pending HR approval'}`;
                const effect = data.dtr_effect || {};
                Swal.fire({
                    title: 'Leave Details',
                    width: 1100,
                    html: `<div class="text-start">
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><b>Leave Type:</b> ${escapeHtml(data.leave_type || '')}</div>
                            <div class="col-md-4"><b>Dates:</b> ${escapeHtml(data.inclusive_from || '')} – ${escapeHtml(data.inclusive_to || '')}</div>
                            <div class="col-md-4"><b>Duration:</b> ${escapeHtml(data.duration_label || 'Whole Day')}<br><b>Number of Working Days:</b> ${escapeHtml(data.number_of_working_days)}</div>
                        </div>
                        <b>Status:</b> ${escapeHtml(data.status || '')}<br>
                        <b>DTR Effect:</b> ${escapeHtml(effect.status || 'Pending HR Approval')}
                        <hr><b>Funding</b><div class="small mb-3">${funding}</div>
                        <b>Schedule / DTR Review</b>${renderEmployeeReviewRows(data.schedule_review || {})}
                    </div>`,
                    confirmButtonText: 'Close'
                });
            })
            .fail(function (xhr) { showError(getErrorMessage(xhr, 'Failed to load leave details.')); });
    }

    function bindEvents() {
        $('#leaveSearch').on('keyup', function () {
            leaveTable.search($(this).val()).draw();
        });

        $('#employeeModalSearch').on('keyup', function () {
            employeeTable.search($(this).val()).draw();
        });

        $('#dateFrom, #dateTo').on('change', function () {
            loadLeave();
        });

        $('#empFilterBranch, #empFilterDepartment').on('change', function () {
            loadEmployees();
        });

        $('#btnAddLeave').on('click', function () {
            if (!PERMISSIONS.create) {
                return;
            }

            openCreateModal();
        });

        $('#btnPickRecommendedBy').on('click', function () {
            resetEmployeePickerFilters();
            loadEmployees();
            employeeModalInstance.show();
        });

        $('#btnClearRecommendedBy').on('click', function () {
            $('#recommended_by_id').val('');
            $('#recommended_by').val('');
        });

        $(document).on('change', '.leave-type', function () {
            renderLeaveSpendPanel($(this).val());
            syncDurationDateFields();
            autoFillApplyByLeaveType();
            fetchProposal();
        });

        $('#apply_sl, #apply_vl, #apply_sil, #requested_unpaid, #requested_other').on('input', function () {
            computeApplyTotal();
        });

        $('#inclusive_from').on('change', function () {
            syncDurationDateFields();
            fetchProposal();
        });
        $('#inclusive_to, #filing_date, #duration_type').on('change', function () {
            syncDurationDateFields();
            fetchProposal();
        });

        $('#leaveTable tbody').on('click', '.btn-view-leave', function () {
            viewLeaveDetails($(this).data('id'));
        });

        $('#filing_date').on('change', function () {
            fetchBalance();
        });

        $('#leaveResetBtn').on('click', function () {
            setTimeout(function () {
                resetLeaveForm();
                fetchBalance();
            }, 0);
        });

        $employeeTableBody.on('click', 'button[data-pick-emp="1"]', function (e) {
            e.preventDefault();

            const id = $(this).attr('data-id');
            const name = $(this).attr('data-name');

            $('#recommended_by_id').val(id);
            $('#recommended_by').val(decodeHtml(name));
            employeeModalInstance.hide();
        });

        $(employeeModalEl).on('shown.bs.modal', function () {
            employeeTable.columns.adjust().draw(false);
        });

        $leaveTableBody.on('click', '.btn-edit-leave', function () {
            if (!PERMISSIONS.edit) {
                return;
            }

            openEditModal($(this).data('id'));
        });

        $leaveTableBody.on('click', '.btn-delete-leave', function () {
            if (!PERMISSIONS.delete) {
                return;
            }

            destroyLeave($(this).data('id'));
        });

        $leaveTableBody.on('click', '.btn-dtr-leave', function () {
            if (!PERMISSIONS.setDtr) {
                return;
            }

            openDtrModal($(this).data('id'));
        });

        $leaveTableBody.on('click', '.btn-print-leave', function () {
            if (!PERMISSIONS.print) {
                return;
            }

            window.openPrintPreview(apiUrl(ROUTES.print, $(this).data('id')), 'Leave Request Form Preview');
        });

        $leaveForm.on('submit', function (e) {
            e.preventDefault();

            if (!PERMISSIONS.create && !PERMISSIONS.edit) {
                return;
            }

            submitLeaveForm();
        });

        $leaveDtrForm.on('submit', function (e) {
            e.preventDefault();

            if (!PERMISSIONS.setDtr) {
                return;
            }

            submitDtrForm();
        });

        $(leaveModalEl).on('hidden.bs.modal', function () {
            resetLeaveForm();
        });
    }

    initTables();
    initSelect2();
    bindEvents();
    resetLeaveForm();

    if (PERMISSIONS.view) {
        loadLeave();
    }
});
