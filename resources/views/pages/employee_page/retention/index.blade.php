@extends('layouts.app')

@section('title', 'Retention / Savings')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="page-section" id="employeeRetentionPage">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention / Employee Savings</h5>
                <small class="text-muted">View your savings balance, payroll deductions, and withdrawal requests.</small>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('employee_page.retention_approvals.index') }}" class="btn btn-outline-primary btn-sm">
                    Review Authorizations
                </a>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#retentionWithdrawalModal">
                    <i class="bi bi-cash-coin"></i> Request Withdrawal
                </button>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="border rounded-3 p-3 h-100">
                        <small class="text-muted">Total Retention Balance</small>
                        <h4 class="mb-0" id="retentionBalance">0.00</h4>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="border rounded-3 p-3 h-100">
                        <small class="text-muted">Deduction Per Payroll</small>
                        <h4 class="mb-0" id="retentionDeduction">0.00</h4>
                        <span class="badge bg-secondary mt-2" id="retentionSettingStatus">Inactive</span>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="border rounded-3 p-3 h-100">
                        <small class="text-muted">Pending Requests</small>
                        <h4 class="mb-0" id="retentionPending">0</h4>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="border rounded-3 p-3 h-100">
                        <small class="text-muted">Total Withdrawn</small>
                        <h4 class="mb-0" id="retentionWithdrawn">0.00</h4>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs" id="retentionTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#retentionTransactionsPane" type="button">Transactions</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#retentionWithdrawalsPane" type="button">Withdrawal Requests</button>
                </li>
            </ul>

            <div class="tab-content pt-3">
                <div class="tab-pane fade show active" id="retentionTransactionsPane">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="retentionTransactionsTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>Date</th>
                                    <th>Type</th>
                                    <th>Amount</th>
                                    <th>Running Balance</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="retentionWithdrawalsPane">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="retentionWithdrawalsTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>Request Date</th>
                                    <th>Requested Amount</th>
                                    <th>Balance At Request</th>
                                    <th>Status</th>
                                    <th>Reason</th>
                                    <th>Rejected Reason</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionWithdrawalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionWithdrawalForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Request Retention Withdrawal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Requested Amount</label>
                    <input type="number" class="form-control" name="requested_amount" min="1" step="0.01" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Reason / Remarks</label>
                    <textarea class="form-control" name="request_reason" rows="4" maxlength="2000"></textarea>
                </div>
                <div class="alert alert-info mb-0">
                    Your savings balance will only be deducted after the approved request is marked as released/paid.
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Submit Request</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        summary: @json(route('employee_page.retention.summary')),
        transactions: @json(route('employee_page.retention.transactions')),
        withdrawals: @json(route('employee_page.retention.withdrawals')),
        storeWithdrawal: @json(route('employee_page.retention.withdrawals.store'))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/retention/retention.js') }}"></script>
@endpush
