@extends('layouts.app')

@section('title', 'Overtime Request Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employeetable.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimerequestapproval.css') }}">
@endpush

@section('content')
<div class="page-section" id="overtimeRequestApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Request Approval</h5>
                <small class="text-muted">Review and act on employee overtime requests.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input
                    type="text"
                    id="approvalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search overtime request..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="page-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="dateFrom">Filing Date From</label>
                        <input
                            type="date"
                            class="form-control"
                            id="dateFrom"
                            value="{{ now()->startOfMonth()->format('Y-m-d') }}"
                        >
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="dateTo">To</label>
                        <input
                            type="date"
                            class="form-control"
                            id="dateTo"
                            value="{{ now()->format('Y-m-d') }}"
                        >
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="filterStatus">Status</label>
                        <select id="filterStatus" class="form-select">
                            <option value="pending" selected>Pending</option>
                            <option value="approved">Approved</option>
                            <option value="deleted">Deleted</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100" id="approvalTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="180">Employee</th>
                                <th width="130">Filing Date</th>
                                <th width="180">Inclusive Date</th>
                                <th>Purpose</th>
                                <th width="230">Status</th>
                                <th width="170" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="approvalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header">
                <div class="otra-modal-title">
                    <div class="otra-modal-title-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Overtime Request Details</h4>
                        <small class="text-muted">Review the overtime request and provide your action.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="otra-layout">

                    <div class="otra-card">
                        <div class="otra-card-head">
                            <div class="otra-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Basic employee and filing details</small>
                            </div>
                        </div>

                        <div class="otra-card-body">
                            <div class="otra-info-grid">
                                <div class="otra-info-item">
                                    <span class="otra-info-label">Employee</span>
                                    <div class="otra-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Code</span>
                                    <div class="otra-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Status</span>
                                    <div class="otra-info-value" id="view_status"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Designation</span>
                                    <div class="otra-info-value" id="view_designation"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Department</span>
                                    <div class="otra-info-value" id="view_department"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Branch</span>
                                    <div class="otra-info-value" id="view_branch"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Filing Date</span>
                                    <div class="otra-info-value" id="view_filling_date"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Inclusive From</span>
                                    <div class="otra-info-value" id="view_inclusive_from"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Inclusive To</span>
                                    <div class="otra-info-value" id="view_inclusive_to"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="otra-card">
                        <div class="otra-card-head">
                            <div class="otra-card-head-icon">
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div>
                                <h6>Overtime Request Details</h6>
                                <small>Routing, hours, request details and review action</small>
                            </div>
                        </div>

                        <div class="otra-card-body">
                            <div class="otra-info-grid otra-info-grid-2">
                                <div class="otra-info-item">
                                    <span class="otra-info-label">Filed By</span>
                                    <div class="otra-info-value" id="view_filed_by"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Immediate Superior</span>
                                    <div class="otra-info-value" id="view_immediate_superior"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">HRAD</span>
                                    <div class="otra-info-value" id="view_hrad"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Approved By</span>
                                    <div class="otra-info-value" id="view_approved_by"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">AM In</span>
                                    <div class="otra-info-value" id="view_am_in"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">AM Out</span>
                                    <div class="otra-info-value" id="view_am_out"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">PM In</span>
                                    <div class="otra-info-value" id="view_pm_in"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">PM Out</span>
                                    <div class="otra-info-value" id="view_pm_out"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Purpose</label>
                                <div id="view_purpose" class="otra-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Target Accomplishment</label>
                                <div id="view_target_accomplishment" class="otra-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Existing Disapproval Reason</label>
                                <div id="view_existing_reason" class="otra-content-box"></div>
                            </div>

                            <div class="otra-section-divider" id="disapproveReasonWrap">
                                <label class="form-label" for="disapprove_reason">Review Action / Disapproval Reason</label>
                                <textarea
                                    class="form-control"
                                    rows="8"
                                    id="disapprove_reason"
                                    placeholder="Enter disapproval reason"
                                ></textarea>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <input type="hidden" id="approval_ot_id">

                <button type="button" class="btn btn-danger modal-btn" id="btnDisapproveOT">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn" id="btnApproveOT">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let approvalTable = null;
let approvalModalInstance = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.approval.overtime_request.list'));
    const showUrl = @json(route('employee_page.approval.overtime_request.show', ['id' => '__ID__']));
    const approveUrl = @json(route('employee_page.approval.overtime_request.approve', ['id' => '__ID__']));
    const disapproveUrl = @json(route('employee_page.approval.overtime_request.disapprove', ['id' => '__ID__']));

    approvalModalInstance = new bootstrap.Modal(document.getElementById('approvalModal'));

    function routeWithId(template, id) {
        return template.replace('__ID__', id);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function formatDisplayTime(value) {
        if (!value) return '';

        const text = String(value).trim();
        const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);

        if (!match) return text;

        let hour = parseInt(match[1], 10);
        const minute = match[2];
        const suffix = hour >= 12 ? 'pm' : 'am';

        hour = hour % 12;
        if (hour === 0) hour = 12;

        return `${String(hour).padStart(2, '0')}:${minute} ${suffix}`;
    }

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
            emptyTable: 'No overtime request found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    if ($.fn.select2) {
        $('#filterStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    $('#approvalSearch').on('keyup', function () {
        approvalTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo, #filterStatus').on('change', function () {
        loadApprovals();
    });

    $('#approvalTable tbody').on('click', '.btn-view-ot', function () {
        viewRecord($(this).data('id'));
    });

    $('#btnApproveOT').on('click', function () {
        const id = $('#approval_ot_id').val();

        Swal.fire({
            icon: 'question',
            title: 'Approve this overtime request?',
            showCancelButton: true,
            confirmButtonText: 'Approve',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) return;

            $.ajax({
                url: routeWithId(approveUrl, id),
                type: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (res.status || res.success) {
                        approvalModalInstance.hide();
                        Swal.fire('Success', res.message || 'Approved successfully.', 'success');
                        loadApprovals();
                        return;
                    }

                    Swal.fire('Error', res.message || 'Approval failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Approval failed.', 'error');
                }
            });
        });
    });

    $('#btnDisapproveOT').on('click', function () {
        const id = $('#approval_ot_id').val();

        Swal.fire({
            icon: 'warning',
            title: 'Disapprove this overtime request?',
            showCancelButton: true,
            confirmButtonText: 'Disapprove',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) return;

            $.ajax({
                url: routeWithId(disapproveUrl, id),
                type: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    reason: $('#disapprove_reason').val()
                },
                success: function (res) {
                    if (res.status || res.success) {
                        approvalModalInstance.hide();
                        Swal.fire('Success', res.message || 'Disapproved successfully.', 'success');
                        loadApprovals();
                        return;
                    }

                    Swal.fire('Error', res.message || 'Disapproval failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Disapproval failed.', 'error');
                }
            });
        });
    });

    loadApprovals();

    function loadApprovals() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val(),
                status: $('#filterStatus').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                approvalTable.clear();

                rows.forEach((row, index) => {
                    approvalTable.row.add([
                        index + 1,
                        escapeHtml(row.employee_name ?? ''),
                        escapeHtml(row.filling_date ?? ''),
                        escapeHtml((row.inclusive_from ?? '') + ((row.inclusive_to ?? '') ? ' - ' + row.inclusive_to : '')),
                        escapeHtml(row.purpose ?? ''),
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                approvalTable.draw();
            },
            error: function () {
                approvalTable.clear().draw();
                Swal.fire('Error', 'Failed to load approval records.', 'error');
            }
        });
    }

    function renderStatus(status) {
        const raw = status ?? 'For approval of immediate superior';
        const value = String(raw).toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value === 'deleted') {
            return '<span class="badge bg-danger">Deleted</span>';
        }

        return '<div class="status-text text-muted">' + escapeHtml(raw) + '</div>';
    }

    function renderActions(row) {
        const label = row.can_approve ? (row.action_label || 'Approve') : 'View';

        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm ${row.can_approve ? 'btn-outline-success' : 'btn-outline-primary'} btn-view-ot"
                        data-id="${row.id}">
                    <i class="bi ${row.can_approve ? 'bi-check2-square' : 'bi-eye'}"></i> ${label}
                </button>
            </div>
        `;
    }

    function viewRecord(id) {
        $.ajax({
            url: routeWithId(showUrl, id),
            type: 'GET',
            success: function (res) {
                const row = res?.data || {};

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
                $('#view_am_in').text(formatDisplayTime(row.am_in || ''));
                $('#view_am_out').text(formatDisplayTime(row.am_out || ''));
                $('#view_pm_in').text(formatDisplayTime(row.pm_in || ''));
                $('#view_pm_out').text(formatDisplayTime(row.pm_out || ''));
                $('#view_purpose').text(row.purpose || '');
                $('#view_target_accomplishment').text(row.target_accomplishment || '');
                $('#view_status').text(row.status || '');
                $('#view_existing_reason').text(row.disapprove_reason || '');
                $('#disapprove_reason').val('');

                const actionable = row.can_approve === true;

                $('#btnApproveOT')
                    .text(row.action_label || 'Approve')
                    .toggle(actionable);

                $('#btnDisapproveOT').toggle(actionable);
                $('#disapproveReasonWrap').toggle(actionable);

                approvalModalInstance.show();
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load overtime request details.', 'error');
            }
        });
    }
});
</script>
@endpush