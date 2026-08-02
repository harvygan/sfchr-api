@extends('layouts.app')

@section('title', 'Employee Retention Requests')

@section('content')
<div class="page-section">
    <div class="card shadow-sm">
        <div class="card-header bg-white">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2"><div><h5 class="mb-0 fw-semibold" id="retentionManagerTitle">Retention Authorization Requests</h5>
            <small class="text-muted">Review employee-filed retention savings requests assigned to you.</small>
            </div><button type="button" class="btn btn-outline-warning btn-sm" id="retentionManagerStopToggle">Stop Retention Requests <span class="badge bg-warning text-dark" id="retentionManagerStopCount">0</span></button></div>
        </div>
        <div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-md-3">
                    <select class="form-select" id="retentionManagerStatus">
                        <option value="pending">Pending</option>
                        <option value="all">All</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                    </select>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="retentionManagerTable">
                    <thead><tr><th>Reference</th><th>Employee</th><th>Amount</th><th>Type</th><th>Duration</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="d-none" id="retentionManagerStopView"><div class="table-responsive"><table class="table table-hover align-middle w-100" id="retentionManagerStopTable"><thead><tr><th>Reference</th><th>Employee</th><th>Retention</th><th>Amount</th><th>Reason</th><th>Requested</th><th>Status</th><th>Actions</th></tr></thead><tbody></tbody></table></div></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionManagerDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Retention Request Details</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="retentionManagerDetailsBody"></div>
            <div class="modal-footer" id="retentionManagerDetailsFooter"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionManagerRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionManagerRejectForm">
            <div class="modal-header"><h5 class="modal-title">Disapprove Retention Request</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" id="retentionManagerRejectId">
                <label class="form-label" for="retentionManagerRejectReason">Disapproval Reason</label>
                <textarea class="form-control" id="retentionManagerRejectReason" rows="4" required></textarea>
            </div>
            <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Close</button><button class="btn btn-danger" type="submit">Disapprove</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.retentionManagerApprovalConfig = {
    routes: {
        list: @json(route('employee_page.approval.retention_requests.list')),
        show: @json(route('employee_page.approval.retention_requests.show', ['id' => '__ID__'])),
        approve: @json(route('employee_page.approval.retention_requests.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.approval.retention_requests.reject', ['id' => '__ID__']))
        ,stopList: @json(route('employee_page.approval.retention_requests.stop_requests.list'))
        ,stopApprove: @json(route('employee_page.approval.retention_requests.stop_requests.approve',['id'=>'__ID__']))
        ,stopReject: @json(route('employee_page.approval.retention_requests.stop_requests.reject',['id'=>'__ID__']))
    },
    permissions: {
        approve: @json(auth()->user()?->can('operations manager retention approvals approve') ?? false),
        reject: @json(auth()->user()?->can('operations manager retention approvals reject') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/approval/retention_requests/retention_requests.js') }}"></script>
@endpush
