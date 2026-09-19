@extends('layouts.app')

@section('title', 'Retention / Savings')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    #employeeRetentionPage .retention-summary-grid { row-gap: .75rem; }
    #employeeRetentionPage .retention-summary-card { min-height: 92px; padding: .75rem 1rem !important; }
    #employeeRetentionPage .retention-summary-card small { font-size: .78rem; }
    #employeeRetentionPage .retention-summary-card h4 { font-size: 1.45rem; }
    #employeeRetentionPage .retention-table-shell { max-height: 380px; overflow: auto; }
    #employeeRetentionPage .retention-table-shell table { min-width: 760px; }
    #employeeRetentionPage #retentionAuthorizationsTable { min-width: 1050px; }
    #employeeRetentionPage .retention-table-shell thead th { position: sticky; top: 0; z-index: 2; background: #f8f9fa; }
</style>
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
                <a href="{{ route('employee_page.filling.retention_withdrawal.index') }}" class="btn btn-primary btn-sm">
                    <i class="bi bi-cash-coin"></i> Request Withdrawal
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="row row-cols-2 row-cols-md-4 row-cols-xl-6 retention-summary-grid mb-4">
                <div class="col">
                    <div class="border rounded-3 h-100 retention-summary-card">
                        <small class="text-muted">Total Retention Balance</small>
                        <h4 class="mb-0" id="retentionBalance">0.00</h4>
                    </div>
                </div>
                <div class="col"><div class="border rounded-3 h-100 retention-summary-card"><small class="text-muted">Configured 15th Deduction</small><h4 class="mb-0" id="retentionExpected15th">0.00</h4></div></div>
                <div class="col"><div class="border rounded-3 h-100 retention-summary-card"><small class="text-muted">Configured Month-End Deduction</small><h4 class="mb-0" id="retentionExpectedMonthEnd">0.00</h4></div></div>
                <div class="col"><div class="border rounded-3 h-100 retention-summary-card"><small class="text-muted">Active Authorizations</small><h4 class="mb-0" id="retentionActiveAuthorizations">0</h4></div></div>
                <div class="col">
                    <div class="border rounded-3 h-100 retention-summary-card">
                        <small class="text-muted">Pending Requests</small>
                        <h4 class="mb-0" id="retentionPending">0</h4>
                    </div>
                </div>
                <div class="col">
                    <div class="border rounded-3 h-100 retention-summary-card">
                        <small class="text-muted">Total Withdrawn</small>
                        <h4 class="mb-0" id="retentionWithdrawn">0.00</h4>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs" id="retentionTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#retentionTransactionsPane" type="button">Transactions</button>
                </li>
                <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#retentionAuthorizationsPane" type="button">Retention Authorizations</button></li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#retentionWithdrawalsPane" type="button">Withdrawal Requests</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#retentionProjectedPane" type="button">Deduction Schedule</button>
                </li>
            </ul>

            <div class="tab-content pt-3">
                <div class="tab-pane fade show active" id="retentionTransactionsPane">
                    <div class="table-responsive retention-table-shell">
                        <table class="table table-hover align-middle w-100" id="retentionTransactionsTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>Date</th>
                                    <th>Type</th>
                                    <th>Payroll Month / Cut-off</th>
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
                    <div class="table-responsive retention-table-shell">
                        <table class="table table-hover align-middle w-100" id="retentionWithdrawalsTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>Request Date</th>
                                    <th>Requested Amount</th>
                                    <th>Balance At Request</th>
                                    <th>Status</th>
                                    <th>Reason</th>
                                    <th>Disapproval Reason</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="retentionProjectedPane">
                    <div class="small text-muted mb-2" id="retentionProjectionSummary">No active retention setting.</div>
                    <div class="table-responsive retention-table-shell">
                        <table class="table table-hover align-middle w-100" id="retentionProjectedTable">
                            <thead class="table-light text-uppercase small"><tr><th>No.</th><th>Payroll Date</th><th>Cut-off</th><th>Semi-Monthly</th><th>Monthly</th><th>Total Projected Deduction</th><th>Active Authorizations</th><th>Status</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="retentionAuthorizationsPane"><div class="table-responsive retention-table-shell"><table class="table table-hover align-middle w-100" id="retentionAuthorizationsTable"><thead class="table-light"><tr><th>Reference</th><th>Source</th><th>Authorized</th><th>Deduction</th><th>Coverage</th><th>Deduction Weeks</th><th>Contributed</th><th>Remaining</th><th>Status</th><th>Action</th></tr></thead><tbody></tbody></table></div></div>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="retentionAuthorizationDetailsModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Retention Authorization Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="retentionAuthorizationDetailsBody"></div></div></div></div>
<div class="modal fade" id="retentionStopRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" id="retentionStopRequestForm">
            <div class="modal-header">
                <h5 class="modal-title">Request to Stop Retention</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="retentionStopRequestError" class="alert alert-danger d-none"></div>
                <input type="hidden" id="retentionStopSettingId" name="retention_setting_id">
                <div class="row g-3 mb-3" id="retentionStopAuthorizationSummary"></div>
                <div class="mb-3">
                    <label for="retentionStopReason" class="form-label">Reason for stopping</label>
                    <textarea class="form-control" id="retentionStopReason" name="stop_reason" rows="4" maxlength="2000" required></textarea>
                    <div class="invalid-feedback" id="retentionStopReasonError"></div>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" value="1" id="retentionStopConfirmed" name="confirmed" required>
                    <label class="form-check-label" for="retentionStopConfirmed">
                        I understand that Retention deductions will continue until this Stop Retention Request is approved by the selected Operations Manager and HR.
                    </label>
                    <div class="invalid-feedback" id="retentionStopConfirmedError"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning" id="retentionStopSubmitButton">Submit Stop Retention Request</button>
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
        withdrawals: @json(route('employee_page.retention.withdrawals'))
        ,breakdown: @json(route('employee_page.retention.breakdown'))
        ,authorizations: @json(route('employee_page.retention.authorizations'))
        ,authorizationDetails: @json(route('employee_page.retention.authorization_details',['id'=>'__ID__']))
        ,requestStop: @json(route('employee_page.retention.request_stop',['id'=>'__ID__']))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/retention/retention.js') }}"></script>
@endpush
