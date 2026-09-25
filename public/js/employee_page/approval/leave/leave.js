const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let approvalTable = null;
let approvalModalInstance = null;
let isApproving = false;
let isDisapproving = false;

(function ($) {
    'use strict';

    function apiUrl(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function sendRequest(options) {
        const requestOptions = $.extend(true, {
            headers: {
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest'
            }
        }, options || {});

        return $.ajax(requestOptions);
    }

    function showAlert(icon, title, text) {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            Swal.fire(title, text, icon);
            return;
        }

        window.alert(text || title);
    }

    function normalizeRows(response) {
        if (Array.isArray(response)) {
            return response;
        }

        if (Array.isArray(response?.data)) {
            return response.data;
        }

        if (Array.isArray(response?.data?.data)) {
            return response.data.data;
        }

        return [];
    }

    function renderStatus(status) {
        const value = String(status || '').toLowerCase();

        if (value === 'checked' || value === 'checked by department head' || value === 'recommended' || value === 'approved') {
            return '<span class="badge bg-success">Checked</span>';
        }

        if (value === 'disapproved') {
            return '<span class="badge bg-danger">Disapproved</span>';
        }

        return '<span class="badge bg-warning text-dark">Pending</span>';
    }

    function canAct(row) {
        if (!PERMISSIONS.edit) {
            return false;
        }

        if (typeof row?.can_approve !== 'undefined') {
            return !!Number(row.can_approve);
        }

        return String(row?.status || '').toLowerCase() === 'pending';
    }

    function renderActions(row) {
        if (!PERMISSIONS.view) {
            return '';
        }

        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button" class="btn btn-primary btn-sm la-action-btn btn-view-leave" data-id="${escapeHtml(row.id)}">
                    <i class="bi bi-eye"></i> View
                </button>
            </div>
        `;
    }

    function renderScheduleRows(review) {
        const rows = Array.isArray(review?.rows) ? review.rows : [];
        if (!rows.length) {
            return '<tr><td colspan="6" class="text-muted">No authoritative schedule review available.</td></tr>';
        }

        return rows.map(function (day) {
            const actual = day.current_dtr_status === 'Actual DTR Exists'
                ? `${escapeHtml(day.actual_time_in || '—')} – ${escapeHtml(day.actual_time_out || '—')}<br><small>${escapeHtml(day.current_dtr_status)}</small>`
                : escapeHtml(day.current_dtr_status || 'No Actual DTR Yet');
            const late = Number(day.late_undertime_minutes || 0) > 0
                ? `<br><small class="text-warning">Late/undertime: ${escapeHtml(day.late_undertime_minutes)} min</small>`
                : '';

            return `<tr>
                <td>${escapeHtml(day.date || '')}</td>
                <td>${escapeHtml(day.day || '')}</td>
                <td>${escapeHtml(day.schedule || '')}</td>
                <td>${escapeHtml(day.day_type || '')}</td>
                <td>${actual}${late}</td>
                <td>${escapeHtml(day.proposed_leave_effect || '')}</td>
            </tr>`;
        }).join('');
    }

    function setActionState(row) {
        const actionable = canAct(row);

        $('#btnApproveLeave').toggle(actionable);
        $('#btnDisapproveLeave').toggle(actionable);
        $('#recommendation_remark').prop('disabled', !PERMISSIONS.edit || !actionable);
        $('#disapprove_reason').prop('disabled', !PERMISSIONS.edit || !actionable);
    }

    function clearModal() {
        const form = $('#approvalForm')[0];

        if (form) {
            form.reset();
        }

        $('#approval_leave_id').val('');
        $('#approval_funding_version').val('0');
        $('#view_employee_name').text('');
        $('#view_employee_code').text('');
        $('#view_status').text('');
        $('#view_designation').text('');
        $('#view_department').text('');
        $('#view_branch').text('');
        $('#view_filing_date').text('');
        $('#view_inclusive_from').text('');
        $('#view_inclusive_to').text('');
        $('#view_duration').text('');
        $('#view_leave_type').text('');
        $('#view_nwd').text('');
        $('#view_apply_sl').text('');
        $('#view_apply_vl').text('');
        $('#view_apply_total').text('');
        $('#view_apply_sil').text('');
        $('#view_apply_unpaid').text('');
        $('#view_workday_preview').text('');
        $('#view_schedule_review_rows').html('<tr><td colspan="6" class="text-muted">No schedule review available.</td></tr>');
        $('#view_final_funding').text('Pending HR approval');
        $('#view_spentname').text('');
        $('#view_purpose').text('');
        $('#recommendation_remark').val('');
        $('#disapprove_reason').val('');
        $('#btnApproveLeave').prop('disabled', false);
        $('#btnDisapproveLeave').prop('disabled', false);
        isApproving = false;
        isDisapproving = false;
    }

    function fillModal(row) {
        $('#approval_leave_id').val(row.id || '');
        $('#approval_funding_version').val(row.requested_funding?.requested_version || 0);
        $('#view_employee_name').text(row.employee_name || '');
        $('#view_employee_code').text(row.employee_code || '');
        $('#view_status').text(row.status || '');
        $('#view_designation').text(row.designation || '');
        $('#view_department').text(row.department || '');
        $('#view_branch').text(row.branch || '');
        $('#view_filing_date').text(row.filing_date || '');
        $('#view_inclusive_from').text(row.inclusive_from || '');
        $('#view_inclusive_to').text(row.inclusive_to || '');
        $('#view_duration').text(row.duration_label || 'Whole Day');
        $('#view_leave_type').text(row.leave_type || '');
        $('#view_nwd').text(row.nwd || '');
        $('#view_apply_sl').text(row.apply_sl || '');
        $('#view_apply_vl').text(row.apply_vl || '');
        $('#view_apply_total').text(row.apply_total || '');
        $('#view_apply_sil').text(row.apply_sil || '0.000');
        $('#view_apply_unpaid').text(row.requested_unpaid || '0.000');
        $('#view_spentname').text(row.spentname || '');
        $('#view_purpose').text(row.purpose || '');
        const review = row.schedule_review || {};
        const workdays = Array.isArray(review.rows) ? review.rows : (Array.isArray(row.workday_breakdown) ? row.workday_breakdown : []);
        const eligibleDays = workdays.filter(day => day.is_workday === true).map(day => day.date);
        $('#view_workday_preview').text(
            eligibleDays.length
                ? `${eligibleDays.length} scheduled working day(s): ${eligibleDays.join(', ')}. No ordinary Leave DTR effect is created before final HR approval.`
                : 'No authoritative scheduled working days in this period. No ordinary Leave DTR effect is created before final HR approval.'
        );
        $('#view_schedule_review_rows').html(renderScheduleRows(review));
        const requested = row.funding_display?.requested || {};
        $('#view_requested_vl').text(Number(requested.vl || 0).toFixed(3));
        $('#view_requested_sl').text(Number(requested.sl || 0).toFixed(3));
        $('#view_requested_sil').text(Number(requested.sil || 0).toFixed(3));
        $('#view_requested_paid').text(Number(requested.paid_total || 0).toFixed(3));
        $('#view_requested_unpaid').text(Number(requested.unpaid || 0).toFixed(3));
        $('#view_requested_other').text(Number(requested.other || 0).toFixed(3));
        $('#view_available_vl').text(Number(row.available_vl || 0).toFixed(3));
        $('#view_available_sl').text(Number(row.available_sl || 0).toFixed(3));
        $('#view_available_sil').text(Number(row.available_sil || 0).toFixed(3));
        $('#view_reserved_vl').text(Number(row.reserved_vl || 0).toFixed(3));
        $('#view_reserved_sl').text(Number(row.reserved_sl || 0).toFixed(3));
        $('#view_reserved_sil').text(Number(row.reserved_sil || 0).toFixed(3));
        const final = row.funding_display?.final;
        $('#view_final_funding').text(final
            ? `VL ${Number(final.vl || 0).toFixed(3)} · SL ${Number(final.sl || 0).toFixed(3)} · SIL ${Number(final.sil || 0).toFixed(3)} · Paid ${Number(final.paid_total || 0).toFixed(3)} · Unpaid ${Number(final.unpaid || 0).toFixed(3)} · Other ${Number(final.other || 0).toFixed(3)}`
            : 'Pending HR approval');
        $('#recommendation_remark').val(row.recommendation_remark || '');
        $('#disapprove_reason').val('');
        setActionState(row);
    }

    function drawRows(rows) {
        approvalTable.clear();

        rows.forEach(function (row, index) {
            approvalTable.row.add([
                index + 1,
                escapeHtml(row.employee_name || ''),
                escapeHtml(row.filing_date || ''),
                escapeHtml(row.inclusive_date || ''),
                escapeHtml(row.duration_label || 'Whole Day'),
                escapeHtml(row.nwd || ''),
                escapeHtml(row.leave_day || ''),
                renderStatus(row.status),
                renderActions(row)
            ]);
        });

        approvalTable.draw();
    }

    function loadApprovals() {
        if (!PERMISSIONS.view) {
            approvalTable.clear().draw();
            return;
        }

        sendRequest({
            url: ROUTES.list,
            method: 'GET',
            dataType: 'json',
            cache: false,
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val(),
                status: $('#filterStatus').val()
            },
            success: function (response) {
                drawRows(normalizeRows(response));
            },
            error: function (xhr) {
                approvalTable.clear().draw();
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Failed to load leave approvals.');
            }
        });
    }

    function viewLeave(id) {
        if (!PERMISSIONS.view || !id) {
            return;
        }

        sendRequest({
            url: apiUrl(ROUTES.show, id),
            method: 'GET',
            dataType: 'json',
            cache: false,
            success: function (response) {
                fillModal(response?.data || {});
                approvalModalInstance.show();
            },
            error: function (xhr) {
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Failed to load leave details.');
            }
        });
    }

    function approveLeave() {
        const id = $('#approval_leave_id').val();

        if (!PERMISSIONS.edit || !id || isApproving) {
            return;
        }

        isApproving = true;
        $('#btnApproveLeave').prop('disabled', true);

        sendRequest({
            url: apiUrl(ROUTES.approve, id),
            method: 'POST',
            dataType: 'json',
            data: {
                _token: CSRF,
                recommendation_remark: $('#recommendation_remark').val(),
                funding_version: $('#approval_funding_version').val()
            },
            success: function (response) {
                if (response?.success) {
                    approvalModalInstance.hide();
                    showAlert('success', 'Success', response.message || 'Leave application recommended successfully.');
                    loadApprovals();
                    return;
                }

                showAlert('error', 'Error', response?.message || 'Approval failed.');
            },
            error: function (xhr) {
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Approval failed.');
            },
            complete: function () {
                isApproving = false;
                $('#btnApproveLeave').prop('disabled', false);
            }
        });
    }

    function disapproveLeave() {
        const id = $('#approval_leave_id').val();

        if (!PERMISSIONS.edit || !id || isDisapproving) {
            return;
        }

        isDisapproving = true;
        $('#btnDisapproveLeave').prop('disabled', true);

        sendRequest({
            url: apiUrl(ROUTES.disapprove, id),
            method: 'POST',
            dataType: 'json',
            data: {
                _token: CSRF,
                reason: $('#disapprove_reason').val()
            },
            success: function (response) {
                if (response?.success) {
                    approvalModalInstance.hide();
                    showAlert('success', 'Success', response.message || 'Leave application disapproved successfully.');
                    loadApprovals();
                    return;
                }

                showAlert('error', 'Error', response?.message || 'Disapproval failed.');
            },
            error: function (xhr) {
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Disapproval failed.');
            },
            complete: function () {
                isDisapproving = false;
                $('#btnDisapproveLeave').prop('disabled', false);
            }
        });
    }

    function bindEvents() {
        $('#approvalSearch').off('keyup.leaveApproval').on('keyup.leaveApproval', function () {
            approvalTable.search(this.value).draw();
        });

        $('#dateFrom, #dateTo').off('change.leaveApproval').on('change.leaveApproval', function () {
            loadApprovals();
        });

        $('#filterStatus').off('change.leaveApproval').on('change.leaveApproval', function () {
            loadApprovals();
        });

        $('#approvalTable tbody').off('click.leaveApproval', '.btn-view-leave').on('click.leaveApproval', '.btn-view-leave', function () {
            viewLeave($(this).data('id'));
        });

        $('#btnApproveLeave').off('click.leaveApproval').on('click.leaveApproval', function () {
            approveLeave();
        });

        $('#btnDisapproveLeave').off('click.leaveApproval').on('click.leaveApproval', function () {
            disapproveLeave();
        });

        $('#approvalModal').off('hidden.bs.modal.leaveApproval').on('hidden.bs.modal.leaveApproval', function () {
            clearModal();
        });
    }

    function initDataTable() {
        approvalTable = $('#approvalTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: "<'dt-scroll'tr>" +
                "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
            pageLength: 10,
            language: {
                emptyTable: 'No leave approvals found.'
            },
            columnDefs: [
                { targets: [0, 4, 5, 7], className: 'text-center' },
                { targets: 7, orderable: false, searchable: false }
            ]
        });
    }

    function initSelect2() {
        if ($.fn.select2) {
            $('#filterStatus').select2({
                width: '100%',
                minimumResultsForSearch: Infinity
            });
        }
    }

    function initModal() {
        const modalElement = document.getElementById('approvalModal');

        if (modalElement) {
            approvalModalInstance = new bootstrap.Modal(modalElement);
        }
    }

    $(function () {
        initModal();
        initDataTable();
        initSelect2();
        bindEvents();
        clearModal();
        loadApprovals();
    });
})(jQuery);
