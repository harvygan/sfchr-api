@extends('layouts.app')

@section('title', 'Account Charge Approvals')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/account_charge_approvals.css') }}?v={{ filemtime(public_path('assets/css/employee_page/account_charge_approvals.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section" id="accountChargeApprovalsPage" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center gap-3 flex-wrap">
            <div>
                <h5 class="mb-0 fw-semibold">Account Charge Approvals</h5>
                <small class="text-muted">Review HR/Admin-filed charges assigned to you before employee authorization.</small>
            </div>
            <div class="account-charge-approval-header-actions">
                <input type="search" class="form-control table-search" id="accountChargeApprovalSearch" placeholder="Search account charge requests..." aria-label="Search account charge requests">
            </div>
        </div>
        <div class="card-body">
            <div class="account-charge-approval-filters">
                <div class="account-charge-approval-filter">
                    <label class="form-label" for="accountChargeApprovalStatus">Status</label>
                    <select class="form-select" id="accountChargeApprovalStatus" aria-label="Filter account charge requests by status">
                        <option value="pending" selected>Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                        <option value="all">All Status</option>
                    </select>
                </div>
            </div>
            <div class="account-charge-approval-table-shell">
                <div class="account-charge-approval-table-viewport">
                    <div class="account-charge-approval-table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="accountChargeApprovalsTable">
                            <thead><tr><th>Reference</th><th>Employee</th><th>Department</th><th>Category</th><th class="text-end">Total Charge</th><th>Installments</th><th>Frequency</th><th>Filed At</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="accountChargeApprovalsTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="accountChargeApprovalDetailModal" tabindex="-1" aria-labelledby="accountChargeApprovalDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content account-charge-review-modal">
        <div class="modal-header account-charge-review-modal__header">
            <div class="account-charge-review-modal__heading">
                <span class="account-charge-review-modal__icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span>
                <span><h5 class="modal-title" id="accountChargeApprovalDetailTitle">Account Charge Review</h5><small>Review the request and proposed payroll schedule before deciding.</small></span>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body account-charge-review-modal__body" id="accountChargeApprovalDetailBody"></div>
        <div class="modal-footer" id="accountChargeApprovalDetailFooter"></div>
    </div></div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.accountChargeApprovalConfig = {
    csrfToken: @json(csrf_token()),
    canApprove: @json(auth()->user()?->can('employee general charge approvals approve') ?? false),
    canReject: @json(auth()->user()?->can('employee general charge approvals reject') ?? false),
    routes: {
        list: @json(route('employee_page.approval.account_charge_requests.list')),
        show: @json(route('employee_page.approval.account_charge_requests.show', ['id' => '__ID__'])),
        approve: @json(route('employee_page.approval.account_charge_requests.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.approval.account_charge_requests.reject', ['id' => '__ID__']))
    }
};
</script>
<script src="{{ asset('js/employee_page/approval/account_charge_requests/account_charge_requests.js') }}?v={{ filemtime(public_path('js/employee_page/approval/account_charge_requests/account_charge_requests.js')) }}"></script>
@endpush
