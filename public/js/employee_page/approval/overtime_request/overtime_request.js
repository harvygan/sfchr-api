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

    function routeWithId(template, id) {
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

    function formatDisplayTime(value) {
        if (!value) {
            return '';
        }

        const text = String(value).trim();
        const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);

        if (!match) {
            return text;
        }

        let hour = parseInt(match[1], 10);
        const minute = match[2];
        const suffix = hour >= 12 ? 'pm' : 'am';

        hour = hour % 12;
        if (hour === 0) {
            hour = 12;
        }

        return `${String(hour).padStart(2, '0')}:${minute} ${suffix}`;
    }

    function formatDateTime(value) {
        if (!value) {
            return '';
        }

        const text = String(value).trim().replace('T', ' ');
        const match = text.match(/^(\d{4}-\d{2}-\d{2})\s+(\d{1,2}):(\d{2})/);

        if (!match) {
            return text;
        }

        return `${match[1]} ${formatDisplayTime(`${match[2]}:${match[3]}`)}`;
    }

    function renderOtSegments(row) {
        const segments = Array.isArray(row?.segments) && row.segments.length
            ? row.segments
            : [{ start: row?.ot_start_at || '', end: row?.ot_end_at || '' }];

        const html = segments
            .filter((segment) => segment.start || segment.end)
            .map((segment, index) => `
                <div class="otra-segment-row">
                    <span class="otra-segment-no">${index + 1}</span>
                    <span>${escapeHtml(formatDateTime(segment.start))}</span>
                    <span class="text-muted">to</span>
                    <span>${escapeHtml(formatDateTime(segment.end))}</span>
                </div>
            `)
            .join('');

        $('#view_ot_segments').html(html || '<span class="text-muted">No filed OT time range.</span>');
    }

    function payableSegments(row) {
        if (Array.isArray(row?.segments) && row.segments.length) {
            return row.segments;
        }

        if (row?.approved_payable_start_at && row?.approved_payable_end_at) {
            return [{ start: row.approved_payable_start_at, end: row.approved_payable_end_at }];
        }

        return [{ start: row?.ot_start_at || '', end: row?.ot_end_at || '' }];
    }

    function renderPayableSegments(row) {
        const template = document.getElementById('approvedPayableSegmentTemplate');
        const $container = $('#approved_payable_segments');

        if (!template || !$container.length) {
            return;
        }

        $container.empty();

        payableSegments(row)
            .filter((segment) => segment.start || segment.end)
            .forEach(function (segment, index) {
                const html = template.innerHTML
                    .replaceAll('__NO__', index + 1)
                    .replaceAll('__INDEX__', index);
                const $row = $(html);

                $row.find('.approved-payable-start').val(segment.start || '');
                $row.find('.approved-payable-end').val(segment.end || '');
                $container.append($row);
            });
    }

    function payableSegmentPayload() {
        const payload = {};

        $('#approved_payable_segments .otra-payable-row').each(function (index) {
            payload[`approved_payable_segments[${index}][start]`] = $(this).find('.approved-payable-start').val();
            payload[`approved_payable_segments[${index}][end]`] = $(this).find('.approved-payable-end').val();
        });

        return payload;
    }

    function isActionable(row) {
        if (!PERMISSIONS.edit) {
            return false;
        }

        if (typeof row?.can_approve !== 'undefined') {
            return row.can_approve === true || row.can_approve === 1 || row.can_approve === '1';
        }

        const status = String(row?.status || '').toLowerCase();
        return status.includes('for approval') || status === 'pending';
    }

    function renderStatus(status) {
        const raw = status || 'For approval of immediate superior';
        const value = String(raw).toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value === 'deleted' || value.includes('disapproved')) {
            return '<span class="badge bg-danger">' + escapeHtml(raw) + '</span>';
        }

        return '<div class="status-text text-muted">' + escapeHtml(raw) + '</div>';
    }

    function renderActions(row) {
        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm btn-outline-primary otra-action-btn btn-view-ot"
                        data-id="${escapeHtml(row.id)}"
                        title="View overtime request"
                        aria-label="View overtime request">
                    <i class="fas fa-eye" aria-hidden="true"></i>
                </button>
            </div>
        `;
    }

    function clearModal() {
        $('#approval_ot_id').val('');
        $('#view_employee_name').text('');
        $('#view_employee_code').text('');
        $('#view_designation').text('');
        $('#view_department').text('');
        $('#view_branch').text('');
        $('#view_filling_date').text('');
        $('#view_inclusive_from').text('');
        $('#view_inclusive_to').text('');
        $('#view_filed_by').text('');
        $('#view_immediate_superior').text('');
        $('#view_hrad').text('');
        $('#view_approved_by').text('');
        $('#view_department_approver_label').text('Department Approver');
        $('#view_legacy_hrad_item, #view_legacy_approved_by_item').show();
        $('#view_ot_segments').empty();
        $('#approved_payable_segments').empty();
        $('#manual_adjustment_reason').val('');
        $('#view_purpose').text('');
        $('#view_target_accomplishment').text('');
        $('#view_existing_reason').text('');
        $('#view_status').text('');
        $('#disapprove_reason').val('');
        $('#approvalModal [data-hide-empty]').show();
        $('#existingDisapprovalReasonWrap').prop('hidden', true);
        $('#reviewActionCard').hide();
        $('#btnApproveOT').prop('disabled', false).show().html('<i class="fas fa-check" aria-hidden="true"></i> Approve');
        $('#btnDisapproveOT').prop('disabled', false).show();
        $('#disapproveReasonWrap').show();
        $('#payableAdjustmentWrap').show();
        isApproving = false;
        isDisapproving = false;
    }

    function setActionState(row) {
        const actionable = isActionable(row);

        $('#btnApproveOT')
            .toggle(actionable)
            .html('<i class="fas fa-check" aria-hidden="true"></i> ' + escapeHtml(row.action_label || 'Approve'));

        $('#btnDisapproveOT').toggle(actionable);
        $('#disapproveReasonWrap').toggle(actionable);
        $('#disapprove_reason').prop('disabled', !actionable);
        $('#payableAdjustmentWrap').toggle(actionable);
        $('#reviewActionCard').toggle(actionable);
    }

    function fillModal(row) {
        $('#approval_ot_id').val(row.id || '');
        $('#view_employee_name').text(row.employee_name || '');
        $('#view_employee_code').text(row.employee_code || '');
        $('#view_designation').text(row.designation || '');
        $('#view_department').text(row.department || '');
        $('#view_branch').text(row.branch || '');
        $('#view_filling_date').text(row.filling_date || '');
        $('#view_inclusive_from').text(row.inclusive_from || '');
        $('#view_inclusive_to').text(row.inclusive_to || '');
        $('#view_filed_by').text(row.filed_by || '');
        $('#view_immediate_superior').text(row.immediate_superior || '');
        $('#view_hrad').text(row.hrad || '');
        $('#view_approved_by').text(row.approved_by || '');
        const isDepartmentWorkflow = Boolean(row.is_department_approver_workflow);
        $('#view_department_approver_label').text(isDepartmentWorkflow ? 'Department Approver' : 'Immediate Superior');
        $('#view_legacy_hrad_item, #view_legacy_approved_by_item').toggle(!isDepartmentWorkflow);
        renderOtSegments(row);
        renderPayableSegments(row);
        $('#manual_adjustment_reason').val(row.manual_adjustment_reason || '');
        $('#view_purpose').text(row.purpose || '');
        $('#view_target_accomplishment').text(row.target_accomplishment || '');
        $('#view_status').text(row.status || '');
        const existingReason = String(row.disapprove_reason || '').trim();
        const hasExistingReason = existingReason !== '' && existingReason !== '0';
        $('#view_existing_reason').text(hasExistingReason ? existingReason : '');
        $('#existingDisapprovalReasonWrap').prop('hidden', !hasExistingReason);
        $('#approvalModal [data-hide-empty]').each(function () {
            const value = $(this).text().trim();
            const isLegacyApprovalField = $(this).is('#view_legacy_hrad_item, #view_legacy_approved_by_item');
            $(this).toggle(value !== '' && value !== '0' && (!isLegacyApprovalField || !isDepartmentWorkflow));
        });
        $('#disapprove_reason').val('');
        setActionState(row);
    }

    function drawRows(rows) {
        approvalTable.clear();

        rows.forEach(function (row, index) {
            const filingDate = row.filling_date || '';
            const inclusiveDate = (row.inclusive_from || '') + ((row.inclusive_to || '') ? ' - ' + row.inclusive_to : '');

            approvalTable.row.add([
                index + 1,
                escapeHtml(row.employee_name || ''),
                escapeHtml(filingDate),
                escapeHtml(inclusiveDate),
                escapeHtml(row.purpose || ''),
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

        $.ajax({
            url: ROUTES.list,
            type: 'GET',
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
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Failed to load approval records.');
            }
        });
    }

    function viewRecord(id) {
        if (!PERMISSIONS.view || !id) {
            return;
        }

        $.ajax({
            url: routeWithId(ROUTES.show, id),
            type: 'GET',
            dataType: 'json',
            cache: false,
            success: function (response) {
                fillModal(response?.data || {});
                approvalModalInstance.show();
            },
            error: function (xhr) {
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Failed to load overtime request details.');
            }
        });
    }

    function approveRecord() {
        const id = $('#approval_ot_id').val();

        if (!PERMISSIONS.edit || !id || isApproving) {
            return;
        }

        Swal.fire({
            icon: 'question',
            title: 'Approve this overtime request?',
            showCancelButton: true,
            confirmButtonText: 'Approve',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            isApproving = true;
            $('#btnApproveOT').prop('disabled', true);

            const payload = {
                _token: CSRF,
                manual_adjustment_reason: $('#manual_adjustment_reason').val()
            };

            Object.assign(payload, payableSegmentPayload());

            $.ajax({
                url: routeWithId(ROUTES.approve, id),
                type: 'POST',
                dataType: 'json',
                headers: {
                    'X-CSRF-TOKEN': CSRF,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                data: payload,
                success: function (response) {
                    if (response?.status || response?.success) {
                        approvalModalInstance.hide();
                        showAlert('success', 'Success', response.message || 'Approved successfully.');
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
                    $('#btnApproveOT').prop('disabled', false);
                }
            });
        });
    }

    function disapproveRecord() {
        const id = $('#approval_ot_id').val();

        if (!PERMISSIONS.edit || !id || isDisapproving) {
            return;
        }

        Swal.fire({
            icon: 'warning',
            title: 'Disapprove this overtime request?',
            showCancelButton: true,
            confirmButtonText: 'Disapprove',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            isDisapproving = true;
            $('#btnDisapproveOT').prop('disabled', true);

            $.ajax({
                url: routeWithId(ROUTES.disapprove, id),
                type: 'POST',
                dataType: 'json',
                headers: {
                    'X-CSRF-TOKEN': CSRF,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                data: {
                    _token: CSRF,
                    reason: $('#disapprove_reason').val()
                },
                success: function (response) {
                    if (response?.status || response?.success) {
                        approvalModalInstance.hide();
                        showAlert('success', 'Success', response.message || 'Disapproved successfully.');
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
                    $('#btnDisapproveOT').prop('disabled', false);
                }
            });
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
            layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
            dom: "<'dt-scroll'tr>",
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            language: {
                emptyTable: 'No overtime requests found.',
                info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                infoEmpty: 'Showing 0 to 0 of 0 entries',
                lengthMenu: '_MENU_ entries per page'
            },
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-end' }
            ]
        });
        window.LeaveCreditDataTableFooter?.bind(approvalTable);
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

    function bindEvents() {
        $('#approvalSearch').off('input.overtimeRequestApproval').on('input.overtimeRequestApproval', function () {
            approvalTable.search(this.value).draw();
        });

        $('#dateFrom, #dateTo').off('change.overtimeRequestApproval').on('change.overtimeRequestApproval', function () {
            loadApprovals();
        });

        $('#filterStatus').off('change.overtimeRequestApproval').on('change.overtimeRequestApproval', function () {
            loadApprovals();
        });

        $('#approvalTable tbody').off('click.overtimeRequestApproval', '.btn-view-ot').on('click.overtimeRequestApproval', '.btn-view-ot', function () {
            viewRecord($(this).data('id'));
        });

        $('#btnApproveOT').off('click.overtimeRequestApproval').on('click.overtimeRequestApproval', function () {
            approveRecord();
        });

        $('#btnDisapproveOT').off('click.overtimeRequestApproval').on('click.overtimeRequestApproval', function () {
            disapproveRecord();
        });

        $('#approvalModal').off('hidden.bs.modal.overtimeRequestApproval').on('hidden.bs.modal.overtimeRequestApproval', function () {
            clearModal();
        });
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
