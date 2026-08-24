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
        const raw = status || 'For Approval';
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
        const label = 'View';
        const buttonClass = 'btn-outline-primary';
        const iconClass = 'bi-eye';

        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm ${buttonClass} btn-view-ot"
                        data-id="${escapeHtml(row.id)}">
                    <i class="bi ${iconClass}"></i> ${escapeHtml(label)}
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
        $('#view_claim_department_approver_label').text('Department Approver');
        $('#view_claim_legacy_hrad_item, #view_claim_legacy_approved_by_item').show();
        $('#view_inclusive_hours').text('');
        $('#view_filed_ot_time').text('');
        $('#view_payable_ot_time').text('');
        $('#view_adjustment_reason').text('');
        $('#view_accomplishment').text('');
        $('#view_status').text('');
        $('#view_existing_reason').text('');
        $('#disapprove_reason').val('');
        $('#btnApproveOT').prop('disabled', false).show();
        $('#btnDisapproveOT').prop('disabled', false).show();
        $('#disapproveReasonWrap').show();
        isApproving = false;
        isDisapproving = false;
    }

    function setActionState(row) {
        const actionable = isActionable(row);

        $('#btnApproveOT').toggle(actionable);
        $('#btnDisapproveOT').toggle(actionable);
        $('#disapproveReasonWrap').toggle(actionable);
        $('#disapprove_reason').prop('disabled', !actionable);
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
        $('#view_claim_department_approver_label').text(isDepartmentWorkflow ? 'Department Approver' : 'Immediate Superior');
        $('#view_claim_legacy_hrad_item, #view_claim_legacy_approved_by_item').toggle(!isDepartmentWorkflow);
        $('#view_inclusive_hours').text(row.inclusive_hours || '');
        $('#view_filed_ot_time').text([row.ot_start_at, row.ot_end_at].filter(Boolean).join(' - '));
        $('#view_payable_ot_time').text([row.approved_payable_start_at, row.approved_payable_end_at].filter(Boolean).join(' - '));
        $('#view_adjustment_reason').text(row.manual_adjustment_reason || '');
        $('#view_accomplishment').text(row.accomplishment || '');
        $('#view_status').text(row.status || '');
        $('#view_existing_reason').text(row.disapprove_reason || row.reason || '');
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
                escapeHtml(row.accomplishment || ''),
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
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Failed to load overtime claim details.');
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
            title: 'Approve this overtime claim?',
            showCancelButton: true,
            confirmButtonText: 'Approve',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            isApproving = true;
            $('#btnApproveOT').prop('disabled', true);

            $.ajax({
                url: routeWithId(ROUTES.approve, id),
                type: 'POST',
                dataType: 'json',
                headers: {
                    'X-CSRF-TOKEN': CSRF,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                data: {
                    _token: CSRF
                },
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
            title: 'Disapprove this overtime claim?',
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
            dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
            pageLength: 10,
            language: {
                emptyTable: 'No overtime claim found.'
            },
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-end' }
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

    function bindEvents() {
        $('#approvalSearch').off('keyup.overtimeClaimApproval').on('keyup.overtimeClaimApproval', function () {
            approvalTable.search(this.value).draw();
        });

        $('#dateFrom, #dateTo').off('change.overtimeClaimApproval').on('change.overtimeClaimApproval', function () {
            loadApprovals();
        });

        $('#filterStatus').off('change.overtimeClaimApproval').on('change.overtimeClaimApproval', function () {
            loadApprovals();
        });

        $('#approvalTable tbody').off('click.overtimeClaimApproval', '.btn-view-ot').on('click.overtimeClaimApproval', '.btn-view-ot', function () {
            viewRecord($(this).data('id'));
        });

        $('#btnApproveOT').off('click.overtimeClaimApproval').on('click.overtimeClaimApproval', function () {
            approveRecord();
        });

        $('#btnDisapproveOT').off('click.overtimeClaimApproval').on('click.overtimeClaimApproval', function () {
            disapproveRecord();
        });

        $('#approvalModal').off('hidden.bs.modal.overtimeClaimApproval').on('hidden.bs.modal.overtimeClaimApproval', function () {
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
