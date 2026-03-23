@extends('layouts.app')

@section('title', 'Leave Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/leaveapproval.css') }}">

<style>
    #approvalSearch {
        width: 260px;
    }
</style>
@endpush

@section('content')
<div class="page-section" id="leaveApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Leave Approval</h5>
                <small class="text-muted">Review and approve employee leave applications.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="approvalSearch" class="form-control form-control-sm table-search" placeholder="Search leave...">
            </div>
        </div>

        <div class="card-body p-3">
            <div class="page-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="dateFrom">From</label>
                        <input type="date" class="form-control" id="dateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="dateTo">To</label>
                        <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="filterStatus">Status</label>
                        <select id="filterStatus" class="form-select">
                            <option value="pending" selected>Pending</option>
                            <option value="approved">Approved</option>
                            <option value="disapproved">Disapproved</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100 mb-0" id="approvalTable">
                        <thead class="table-light">
                            <tr>
                                <th width="70">No.</th>
                                <th>Employee</th>
                                <th>Filing Date</th>
                                <th>Inclusive Date</th>
                                <th width="90">NWD</th>
                                <th width="110">Leave Day</th>
                                <th>Status</th>
                                <th width="150" class="text-end">Action</th>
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
        <form id="approvalForm" class="modal-content">
            @csrf
            <input type="hidden" id="approval_leave_id">

            <div class="modal-header">
                <div class="la-modal-title">
                    <div class="la-modal-title-icon">
                        <i class="bi bi-calendar2-check"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Leave Approval Details</h4>
                        <small class="text-muted">Review leave details and provide your recommendation.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="la-layout">
                    <div class="la-card la-card-full">
                        <div class="la-card-head">
                            <div class="la-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Basic employee and filing details</small>
                            </div>
                        </div>

                        <div class="la-card-body">
                            <div class="la-info-grid">
                                <div class="la-info-item">
                                    <span class="la-info-label">Employee</span>
                                    <div class="la-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Code</span>
                                    <div class="la-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Status</span>
                                    <div class="la-info-value" id="view_status"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Designation</span>
                                    <div class="la-info-value" id="view_designation"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Department</span>
                                    <div class="la-info-value" id="view_department"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Branch</span>
                                    <div class="la-info-value" id="view_branch"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Filing Date</span>
                                    <div class="la-info-value" id="view_filing_date"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Inclusive From</span>
                                    <div class="la-info-value" id="view_inclusive_from"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Inclusive To</span>
                                    <div class="la-info-value" id="view_inclusive_to"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="la-card">
                        <div class="la-card-head">
                            <div class="la-card-head-icon">
                                <i class="bi bi-clipboard-data"></i>
                            </div>
                            <div>
                                <h6>Leave Application Details</h6>
                                <small>Type, day allocation and commutation</small>
                            </div>
                        </div>

                        <div class="la-card-body">
                            <div class="la-info-grid">
                                <div class="la-info-item">
                                    <span class="la-info-label">Leave Type</span>
                                    <div class="la-info-value" id="view_leave_type"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">NWD</span>
                                    <div class="la-info-value" id="view_nwd"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">SL</span>
                                    <div class="la-info-value" id="view_apply_sl"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">VL</span>
                                    <div class="la-info-value" id="view_apply_vl"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Total</span>
                                    <div class="la-info-value" id="view_apply_total"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Commutation</span>
                                    <div class="la-info-value" id="view_commutation"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Spent Leave / Note</label>
                                <div id="view_spentname" class="la-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Purpose</label>
                                <div id="view_purpose" class="la-content-box"></div>
                            </div>
                        </div>
                    </div>

                    <div class="la-card">
                        <div class="la-card-head">
                            <div class="la-card-head-icon">
                                <i class="bi bi-chat-left-text"></i>
                            </div>
                            <div>
                                <h6>Recommendation</h6>
                                <small>Provide your remark or disapproval reason</small>
                            </div>
                        </div>

                        <div class="la-card-body">
                            <div class="mb-3">
                                <label class="form-label" for="recommendation_remark">Recommendation Remark</label>
                                <textarea class="form-control" rows="5" id="recommendation_remark" placeholder="Enter recommendation remark"></textarea>
                            </div>

                            <div>
                                <label class="form-label" for="disapprove_reason">Disapproval Reason</label>
                                <textarea class="form-control" rows="5" id="disapprove_reason" placeholder="Enter reason if disapproved"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger modal-btn" id="btnDisapproveLeave">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn" id="btnApproveLeave">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Close
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
let approvalTable = null;
let approvalModalInstance = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.approval.leave.list'));
    const showUrlTmpl = @json(route('employee_page.approval.leave.show', ['leave' => '__ID__']));
    const approveUrlTmpl = @json(route('employee_page.approval.leave.approve', ['leave' => '__ID__']));
    const disapproveUrlTmpl = @json(route('employee_page.approval.leave.disapprove', ['leave' => '__ID__']));

    const approvalModalEl = document.getElementById('approvalModal');
    approvalModalInstance = new bootstrap.Modal(approvalModalEl);

    function apiUrl(tpl, id) {
        return tpl.replace('__ID__', id);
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
        pageLength: 10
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

    $('#approvalTable tbody').on('click', '.btn-view-leave', function () {
        viewLeave($(this).data('id'));
    });

    $('#btnApproveLeave').on('click', function () {
        const id = $('#approval_leave_id').val();

        $.ajax({
            url: apiUrl(approveUrlTmpl, id),
            type: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                recommendation_remark: $('#recommendation_remark').val()
            },
            success: function (res) {
                if (res.success) {
                    approvalModalInstance.hide();
                    Swal.fire('Success', res.message || 'Recommended successfully.', 'success');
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

    $('#btnDisapproveLeave').on('click', function () {
        const id = $('#approval_leave_id').val();

        $.ajax({
            url: apiUrl(disapproveUrlTmpl, id),
            type: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                reason: $('#disapprove_reason').val()
            },
            success: function (res) {
                if (res.success) {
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
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(row.inclusive_date ?? ''),
                        escapeHtml(row.nwd ?? ''),
                        escapeHtml(row.leave_day ?? ''),
                        renderStatus(row.status),
                        `<div class="d-flex justify-content-end gap-1">
                            <button type="button" class="btn btn-primary btn-sm la-action-btn btn-view-leave" data-id="${row.id}">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>`
                    ]);
                });

                approvalTable.draw();
            }
        });
    }

    function renderStatus(status) {
        const value = String(status ?? '').toLowerCase();

        if (value === 'recommended') {
            return '<span class="badge bg-success">Recommended</span>';
        }

        if (value === 'disapproved') {
            return '<span class="badge bg-danger">Disapproved</span>';
        }

        return '<span class="badge bg-warning text-dark">Pending</span>';
    }

    function viewLeave(id) {
        $.ajax({
            url: apiUrl(showUrlTmpl, id),
            type: 'GET',
            success: function (res) {
                const row = res.data || {};

                $('#approval_leave_id').val(row.id || '');
                $('#view_employee_name').text(row.employee_name || '');
                $('#view_employee_code').text(row.employee_code || '');
                $('#view_designation').text(row.designation || '');
                $('#view_department').text(row.department || '');
                $('#view_branch').text(row.branch || '');
                $('#view_filing_date').text(row.filing_date || '');
                $('#view_inclusive_from').text(row.inclusive_from || '');
                $('#view_inclusive_to').text(row.inclusive_to || '');
                $('#view_leave_type').text(row.leave_type || '');
                $('#view_nwd').text(row.nwd || '');
                $('#view_apply_sl').text(row.apply_sl || '');
                $('#view_apply_vl').text(row.apply_vl || '');
                $('#view_apply_total').text(row.apply_total || '');
                $('#view_commutation').text(row.commutation || '');
                $('#view_spentname').text(row.spentname || '');
                $('#view_purpose').text(row.purpose || '');
                $('#view_status').text(row.status || '');

                $('#recommendation_remark').val(row.recommendation_remark || '');
                $('#disapprove_reason').val('');

                const pending = (row.status || '') === 'Pending';
                $('#btnApproveLeave').toggle(pending);
                $('#btnDisapproveLeave').toggle(pending);

                approvalModalInstance.show();
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load leave details.', 'error');
            }
        });
    }
});
</script>
@endpush