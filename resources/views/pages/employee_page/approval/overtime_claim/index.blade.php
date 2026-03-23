@extends('layouts.app')

@section('title', 'Overtime Claim Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimeclaimapproval.css') }}">
@endpush

@section('content')
<div class="page-section" id="overtimeClaimApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Claim Approval</h5>
                <small class="text-muted">Review and act on employee overtime claims.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input
                    type="text"
                    id="approvalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search overtime claim..."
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
                                <th>Accomplishment</th>
                                <th width="180">Status</th>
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
                <div class="otca-modal-title">
                    <div class="otca-modal-title-icon">
                        <i class="bi bi-clipboard-check"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Overtime Claim Details</h4>
                        <small class="text-muted">Review the overtime claim and provide your action.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="otca-layout">
                    <div class="otca-card otca-card-full">
                        <div class="otca-card-head">
                            <div class="otca-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Basic employee and filing details</small>
                            </div>
                        </div>

                        <div class="otca-card-body">
                            <div class="otca-info-grid">
                                <div class="otca-info-item">
                                    <span class="otca-info-label">Employee</span>
                                    <div class="otca-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Code</span>
                                    <div class="otca-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Status</span>
                                    <div class="otca-info-value" id="view_status"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Designation</span>
                                    <div class="otca-info-value" id="view_designation"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Department</span>
                                    <div class="otca-info-value" id="view_department"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Branch</span>
                                    <div class="otca-info-value" id="view_branch"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Filing Date</span>
                                    <div class="otca-info-value" id="view_filling_date"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Inclusive From</span>
                                    <div class="otca-info-value" id="view_inclusive_from"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Inclusive To</span>
                                    <div class="otca-info-value" id="view_inclusive_to"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="otca-card">
                        <div class="otca-card-head">
                            <div class="otca-card-head-icon">
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div>
                                <h6>Overtime Claim Details</h6>
                                <small>Routing, inclusive hours and claim content</small>
                            </div>
                        </div>

                        <div class="otca-card-body">
                            <div class="otca-info-grid otca-info-grid-2">
                                <div class="otca-info-item">
                                    <span class="otca-info-label">Filed By</span>
                                    <div class="otca-info-value" id="view_filed_by"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Immediate Superior</span>
                                    <div class="otca-info-value" id="view_immediate_superior"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">HRAD</span>
                                    <div class="otca-info-value" id="view_hrad"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Approved By</span>
                                    <div class="otca-info-value" id="view_approved_by"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Inclusive Hours</span>
                                    <div class="otca-info-value" id="view_inclusive_hours"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Accomplishment</label>
                                <div id="view_accomplishment" class="otca-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Existing Disapproval Reason</label>
                                <div id="view_existing_reason" class="otca-content-box"></div>
                            </div>
                        </div>
                    </div>

                    <div class="otca-card">
                        <div class="otca-card-head">
                            <div class="otca-card-head-icon">
                                <i class="bi bi-chat-left-text"></i>
                            </div>
                            <div>
                                <h6>Review Action</h6>
                                <small>Provide reason when disapproving this claim</small>
                            </div>
                        </div>

                        <div class="otca-card-body">
                            <div id="disapproveReasonWrap">
                                <label class="form-label" for="disapprove_reason">Disapproval Reason</label>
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
    const listUrl = @json(route('employee_page.approval.overtime_claim.list'));
    const showUrl = @json(route('employee_page.approval.overtime_claim.show', ['id' => '__ID__']));
    const approveUrl = @json(route('employee_page.approval.overtime_claim.approve', ['id' => '__ID__']));
    const disapproveUrl = @json(route('employee_page.approval.overtime_claim.disapprove', ['id' => '__ID__']));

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
            title: 'Approve this overtime claim?',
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
            title: 'Disapprove this overtime claim?',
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
                        escapeHtml(row.accomplishment ?? ''),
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
        const raw = status ?? 'For Approval';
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
                $('#view_inclusive_hours').text(row.inclusive_hours || '');
                $('#view_accomplishment').text(row.accomplishment || '');
                $('#view_status').text(row.status || '');
                $('#view_existing_reason').text(row.disapprove_reason || '');
                $('#disapprove_reason').val('');

                const actionable = row.can_approve === true;

                $('#btnApproveOT').toggle(actionable);
                $('#btnDisapproveOT').toggle(actionable);
                $('#disapproveReasonWrap').toggle(actionable);

                approvalModalInstance.show();
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load overtime claim details.', 'error');
            }
        });
    }
});
</script>
@endpush