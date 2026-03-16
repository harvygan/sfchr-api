@extends('layouts.app')

@section('title', 'Leave Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employeetable.css') }}">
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
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">From</label>
                    <input type="date" class="form-control" id="dateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">To</label>
                    <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select id="filterStatus" class="form-select">
                        <option value="pending" selected>Pending</option>
                        <option value="approved">Approved</option>
                        <option value="disapproved">Disapproved</option>
                        <option value="all">All</option>
                    </select>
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
                <h5 class="modal-title fw-bold">Leave Approval Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><strong>Employee:</strong> <span id="view_employee_name"></span></div>
                    <div class="col-md-3"><strong>Code:</strong> <span id="view_employee_code"></span></div>
                    <div class="col-md-3"><strong>Status:</strong> <span id="view_status"></span></div>
                    <div class="col-md-4"><strong>Designation:</strong> <span id="view_designation"></span></div>
                    <div class="col-md-4"><strong>Department:</strong> <span id="view_department"></span></div>
                    <div class="col-md-4"><strong>Branch:</strong> <span id="view_branch"></span></div>
                    <div class="col-md-3"><strong>Filing Date:</strong> <span id="view_filing_date"></span></div>
                    <div class="col-md-3"><strong>Inclusive From:</strong> <span id="view_inclusive_from"></span></div>
                    <div class="col-md-3"><strong>Inclusive To:</strong> <span id="view_inclusive_to"></span></div>
                    <div class="col-md-3"><strong>Leave Type:</strong> <span id="view_leave_type"></span></div>
                    <div class="col-md-3"><strong>NWD:</strong> <span id="view_nwd"></span></div>
                    <div class="col-md-3"><strong>SL:</strong> <span id="view_apply_sl"></span></div>
                    <div class="col-md-3"><strong>VL:</strong> <span id="view_apply_vl"></span></div>
                    <div class="col-md-3"><strong>Total:</strong> <span id="view_apply_total"></span></div>
                    <div class="col-md-3"><strong>Commutation:</strong> <span id="view_commutation"></span></div>
                    <div class="col-12"><strong>Spent Leave / Note:</strong> <div id="view_spentname" class="border rounded p-2 bg-light"></div></div>
                    <div class="col-12"><strong>Purpose:</strong> <div id="view_purpose" class="border rounded p-2 bg-light"></div></div>
                </div>

                <hr>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Approved With Pay</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="approved_with_pay" name="approved_with_pay">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Approved Without Pay</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="approved_without_pay" name="approved_without_pay">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Approved Others</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="approved_others" name="approved_others">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Others Text</label>
                        <input type="text" class="form-control" id="approved_others_text" name="approved_others_text">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Disapproval Reason</label>
                        <textarea class="form-control" rows="4" id="disapprove_reason"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger" id="btnDisapproveLeave">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success" id="btnApproveLeave">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Close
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

    approvalModalInstance = new bootstrap.Modal(document.getElementById('approvalModal'));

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
                approved_with_pay: $('#approved_with_pay').val(),
                approved_without_pay: $('#approved_without_pay').val(),
                approved_others: $('#approved_others').val(),
                approved_others_text: $('#approved_others_text').val()
            },
            success: function (res) {
                if (res.success) {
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
                            <button type="button" class="btn btn-primary btn-sm btn-view-leave" data-id="${row.id}">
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

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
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

                $('#approved_with_pay').val(row.approved_with_pay || '');
                $('#approved_without_pay').val(row.approved_without_pay || '');
                $('#approved_others').val(row.approved_others || '');
                $('#approved_others_text').val(row.approved_others_text || '');
                $('#disapprove_reason').val(row.disapproved_reason || '');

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