const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let approvalTable = null;
let approvalViewModal = null;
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

        return [];
    }

    function isActionable(row) {
        if (!PERMISSIONS.edit) {
            return false;
        }

        return row?.can_approve === true || row?.can_approve === 1 || row?.can_approve === '1';
    }

    function renderStatus(status) {
        const raw = status || 'Pending';
        const value = String(raw).toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value.includes('disapproved')) {
            return '<span class="badge bg-danger">' + escapeHtml(raw) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(raw) + '</span>';
    }

    function renderActions(row) {
        if (!PERMISSIONS.view) {
            return '';
        }

        const actionable = isActionable(row);
        const label = 'View';
        const buttonClass = actionable ? 'btn-outline-success' : 'btn-outline-primary';

        return `
            <div class="d-flex justify-content-end">
                <button type="button"
                        class="btn btn-sm ${buttonClass} btn-view-travel px-3"
                        data-id="${escapeHtml(row.id)}">
                    ${escapeHtml(label)}
                </button>
            </div>
        `;
    }

    function clearModal() {
        $('#view_travel_id').val('');
        $('#view_employee_name').text('');
        $('#view_employee_code').text('');
        $('#view_position').text('');
        $('#view_department').text('');
        $('#view_branch').text('');
        $('#view_filing_date').text('');
        $('#view_travel_from').text('');
        $('#view_travel_to').text('');
        $('#view_checked_by').text('');
        $('#view_approved_by').text('');
        $('#view_am_in').text('');
        $('#view_am_out').text('');
        $('#view_pm_in').text('');
        $('#view_pm_out').text('');
        $('#view_status').text('');
        $('#view_purpose').text('');
        $('#view_is_payrollable').text('');
        $('#view_allowance_type').text('');
        $('#view_allowance_rate').text('');
        $('#view_allowance_days').text('');
        $('#view_allowance_amount').text('');
        $('#view_approved_allowance_amount').val('');
        $('#view_allowance_remarks').text('');
        $('#view_allowance_approval_remarks').val('');
        $('#view_itinerary_rows').html('');
        $('#btnApproveTravel').prop('disabled', false).show().html('<i class="fas fa-check" aria-hidden="true"></i> Approve');
        $('#btnDisapproveTravel').prop('disabled', false).show();
        isApproving = false;
        isDisapproving = false;
    }

    function setActionState(row) {
        const canApprove = row?.can_approve === true || row?.can_approve === 1 || row?.can_approve === '1';
        const canDisapprove = row?.can_disapprove === true || row?.can_disapprove === 1 || row?.can_disapprove === '1';

        $('#btnApproveTravel').toggle(!!canApprove);
        $('#btnDisapproveTravel').toggle(!!canDisapprove);
    }

    function fillItineraryRows(items) {
        let html = '';

        (items || []).forEach(function (item) {
            html += `
                <tr>
                    <td>${escapeHtml(item.datetravel || '')}</td>
                    <td>${escapeHtml(item.placevisit || '')}</td>
                    <td>${escapeHtml(formatDisplayTime(item.departime || ''))}</td>
                    <td>${escapeHtml(formatDisplayTime(item.arrivaltime || ''))}</td>
                    <td>${escapeHtml(item.meanstransport || '')}</td>
                    <td>${escapeHtml(item.transportation || '')}</td>
                    <td>${escapeHtml(item.allowance || '')}</td>
                    <td>${escapeHtml(item.totalamnt || '')}</td>
                </tr>
            `;
        });

        if (!html) {
            html = '<tr><td colspan="8" class="text-center text-muted">No itinerary records found.</td></tr>';
        }

        $('#view_itinerary_rows').html(html);
    }

    function fillModal(row) {
        $('#view_travel_id').val(row.id || '');
        $('#view_employee_name').text(row.employee_name || '');
        $('#view_employee_code').text(row.employee_code || '');
        $('#view_position').text(row.position || '');
        $('#view_department').text(row.department || '');
        $('#view_branch').text(row.branch || '');
        $('#view_filing_date').text(row.filing_date || '');
        $('#view_travel_from').text(row.travel_from || '');
        $('#view_travel_to').text(row.travel_to || '');
        $('#view_checked_by').text(row.checked_by || '');
        $('#view_approved_by').text(row.approved_by || '');
        $('#view_am_in').text(formatDisplayTime(row.am_in || ''));
        $('#view_am_out').text(formatDisplayTime(row.am_out || ''));
        $('#view_pm_in').text(formatDisplayTime(row.pm_in || ''));
        $('#view_pm_out').text(formatDisplayTime(row.pm_out || ''));
        $('#view_status').text(row.status || '');
        $('#view_purpose').text(row.purpose || '');
        $('#view_is_payrollable').text(row.is_payrollable ? 'Yes' : 'No');
        $('#view_allowance_type').text(String(row.allowance_type || 'none').replaceAll('_', ' '));
        $('#view_allowance_rate').text(money(row.allowance_rate || 0));
        $('#view_allowance_days').text(row.allowance_days ?? '');
        $('#view_allowance_amount').text(money(row.allowance_amount || 0));
        $('#view_approved_allowance_amount').val(row.approved_allowance_amount ?? row.allowance_amount ?? 0);
        $('#view_approved_allowance_amount').prop('disabled', !row.is_payrollable || row.allowance_applied_to_payroll);
        $('#view_allowance_remarks').text(row.allowance_remarks || '');
        $('#view_allowance_approval_remarks').val(row.allowance_approval_remarks || '');
        $('#view_allowance_approval_remarks').prop('disabled', !row.is_payrollable || row.allowance_applied_to_payroll);
        fillItineraryRows(row.itineraries || []);
        setActionState(row);
    }

    function drawRows(rows) {
        approvalTable.clear();

        rows.forEach(function (row, index) {
            approvalTable.row.add([
                index + 1,
                escapeHtml(row.employee_name || ''),
                escapeHtml(row.filing_date || ''),
                escapeHtml(row.travel_from || ''),
                escapeHtml(row.travel_to || ''),
                escapeHtml(row.purpose || ''),
                row.is_payrollable ? money(row.final_allowance_amount || 0) : '<span class="text-muted">None</span>',
                renderStatus(row.status),
                renderActions(row)
            ]);
        });

        approvalTable.draw();
    }

    function loadApprovalList() {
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

    function viewTravel(id) {
        if (!PERMISSIONS.view || !id) {
            return;
        }

        $.ajax({
            url: routeWithId(ROUTES.show, id),
            type: 'GET',
            dataType: 'json',
            cache: false,
            success: function (response) {
                const row = response?.data || null;

                if (!row) {
                    showAlert('error', 'Error', 'Record not found.');
                    return;
                }

                fillModal(row);
                approvalViewModal.show();
            },
            error: function (xhr) {
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Unable to load travel order details.');
            }
        });
    }

    function approveTravel() {
        const id = $('#view_travel_id').val();

        if (!PERMISSIONS.edit || !id || isApproving) {
            return;
        }

        Swal.fire({
            icon: 'question',
            title: 'Approve this travel order?',
            showCancelButton: true,
            confirmButtonText: 'Approve',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            isApproving = true;
            $('#btnApproveTravel').prop('disabled', true);

            $.ajax({
                url: routeWithId(ROUTES.approve, id),
                type: 'POST',
                dataType: 'json',
                headers: {
                    'X-CSRF-TOKEN': CSRF,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                data: {
                    _token: CSRF,
                    approved_allowance_amount: $('#view_approved_allowance_amount').val(),
                    allowance_approval_remarks: $('#view_allowance_approval_remarks').val()
                },
                success: function (response) {
                    if (response?.status || response?.success) {
                        showAlert('success', 'Success', response.message || 'Approved successfully.');
                        approvalViewModal.hide();
                        loadApprovalList();
                        return;
                    }

                    showAlert('error', 'Error', response?.message || 'Approval failed.');
                },
                error: function (xhr) {
                    showAlert('error', 'Error', xhr.responseJSON?.message || 'Approval failed.');
                },
                complete: function () {
                    isApproving = false;
                    $('#btnApproveTravel').prop('disabled', false);
                }
            });
        });
    }

    function disapproveTravel() {
        const id = $('#view_travel_id').val();

        if (!PERMISSIONS.edit || !id || isDisapproving) {
            return;
        }

        Swal.fire({
            icon: 'warning',
            title: 'Disapprove this travel order?',
            showCancelButton: true,
            confirmButtonText: 'Disapprove',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            isDisapproving = true;
            $('#btnDisapproveTravel').prop('disabled', true);

            $.ajax({
                url: routeWithId(ROUTES.disapprove, id),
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
                        showAlert('success', 'Success', response.message || 'Disapproved successfully.');
                        approvalViewModal.hide();
                        loadApprovalList();
                        return;
                    }

                    showAlert('error', 'Error', response?.message || 'Disapproval failed.');
                },
                error: function (xhr) {
                    showAlert('error', 'Error', xhr.responseJSON?.message || 'Disapproval failed.');
                },
                complete: function () {
                    isDisapproving = false;
                    $('#btnDisapproveTravel').prop('disabled', false);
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
                emptyTable: 'No travel order found.'
            },
            columnDefs: [
                { targets: [8], orderable: false, searchable: false, className: 'text-end' }
            ]
        });
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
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
        const modalElement = document.getElementById('approvalViewModal');

        if (modalElement) {
            approvalViewModal = new bootstrap.Modal(modalElement);
        }
    }

    function bindEvents() {
        $('#approvalSearch').off('keyup.travelOrderApproval').on('keyup.travelOrderApproval', function () {
            approvalTable.search(this.value).draw();
        });

        $('#dateFrom, #dateTo').off('change.travelOrderApproval').on('change.travelOrderApproval', function () {
            loadApprovalList();
        });

        $('#filterStatus').off('change.travelOrderApproval').on('change.travelOrderApproval', function () {
            loadApprovalList();
        });

        $('#approvalTable tbody').off('click.travelOrderApproval', '.btn-view-travel').on('click.travelOrderApproval', '.btn-view-travel', function () {
            viewTravel($(this).data('id'));
        });

        $('#btnApproveTravel').off('click.travelOrderApproval').on('click.travelOrderApproval', function () {
            approveTravel();
        });

        $('#btnDisapproveTravel').off('click.travelOrderApproval').on('click.travelOrderApproval', function () {
            disapproveTravel();
        });

        $('#approvalViewModal').off('hidden.bs.modal.travelOrderApproval').on('hidden.bs.modal.travelOrderApproval', function () {
            clearModal();
        });
    }

    $(function () {
        initModal();
        initDataTable();
        initSelect2();
        bindEvents();
        clearModal();
        loadApprovalList();
    });
})(jQuery);
