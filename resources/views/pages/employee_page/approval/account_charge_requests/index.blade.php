@extends('layouts.app')

@section('title', 'Account Charge Approvals')

@section('content')
<div class="container-fluid py-4" id="accountChargeApprovalsPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center gap-3 flex-wrap py-3">
            <div>
                <h1 class="h4 mb-1">Account Charge Approvals</h1>
                <p class="text-muted mb-0">Review HR/Admin-filed charges assigned to you before employee authorization.</p>
            </div>
            <button class="btn btn-outline-primary" id="accountChargeApprovalRefresh" type="button"><i class="fas fa-sync-alt me-1"></i> Refresh</button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="accountChargeApprovalsTable">
                    <thead class="table-light"><tr><th>Reference</th><th>Employee</th><th>Department</th><th>Category</th><th class="text-end">Total</th><th>Installments</th><th>Frequency</th><th>Filed</th><th class="text-end">Action</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="accountChargeApprovalDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><div><h5 class="modal-title">Account Charge Review</h5><small class="text-muted">Department review occurs before the employee is asked to authorize deduction.</small></div><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body" id="accountChargeApprovalDetailBody"></div>
        <div class="modal-footer" id="accountChargeApprovalDetailFooter"></div>
    </div></div>
</div>
@endsection

@push('scripts')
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
