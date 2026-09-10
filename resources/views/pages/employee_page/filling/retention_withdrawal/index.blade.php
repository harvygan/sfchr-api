@extends('layouts.app')

@section('title', 'Retention Withdrawal Filing')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<style>
    #employeeRetentionWithdrawalPage .retention-withdrawal-search {
        width: 280px;
        min-width: 280px;
    }

    .retention-withdrawal-panel {
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 12px;
        background: #f8fafc;
        padding: 14px;
    }

    .retention-withdrawal-section {
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 12px;
        background: #fff;
        padding: 14px;
    }

    .retention-withdrawal-section-title {
        margin-bottom: 12px;
        color: #475569;
        font-size: .78rem;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    @media (max-width: 575.98px) {
        #employeeRetentionWithdrawalPage .retention-withdrawal-search {
            width: 100%;
            min-width: 0;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section employee-filing-page" id="employeeRetentionWithdrawalPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Withdrawal Filing</h5>
                <small class="text-muted">File a savings withdrawal request for Operations Manager review.</small>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <input class="form-control form-control-sm table-search retention-withdrawal-search" id="retentionWithdrawalSearch" placeholder="Search withdrawal requests...">
                <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#retentionWithdrawalFilingModal">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
            </div>
        </div>

        <div class="card-body">
            <div class="employee-filing-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="retentionWithdrawalStatus">Status</label>
                        <select class="form-select" id="retentionWithdrawalStatus">
                            <option value="all">All Status</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="released">Released</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="retention-withdrawal-panel mb-3">
                <div class="small text-muted">
                    Select <strong>Continue Retention</strong> to withdraw savings while deductions continue, or
                    <strong>End Retention</strong> to schedule when future retention deductions should stop.
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="retentionWithdrawalFilingTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">No.</th>
                            <th>Date Requested</th>
                            <th>Amount</th>
                            <th>Type</th>
                            <th>Operations Manager</th>
                            <th>Manager Status</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="retentionWithdrawalFilingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="retentionWithdrawalFilingForm">
            @csrf
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-wallet2"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold">Retention Withdrawal Request</h5>
                        <small>Complete the details that will appear on the printable form.</small>
                    </div>
                </div>
                <button class="btn-close" type="button" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="retention-withdrawal-section mb-3">
                    <div class="retention-withdrawal-section-title">Employee Information</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Employee Name</label>
                            <input class="form-control" value="{{ $employee->full_name }}" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Date Requested</label>
                            <input class="form-control" value="{{ now()->format('Y-m-d') }}" readonly>
                        </div>
                    </div>
                </div>

                <div class="retention-withdrawal-section mb-3">
                    <div class="retention-withdrawal-section-title">Withdrawal Details</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="withdrawalRequestedAmount">Retention Amount to Withdraw</label>
                            <input class="form-control" id="withdrawalRequestedAmount" type="number" name="requested_amount" min="0.01" step="0.01" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="retentionWithdrawalManager">Operations Manager</label>
                            <input type="hidden" name="department_approver_employee_id" id="departmentApproverEmployeeId">
                            <input type="hidden" id="withdrawalRequestDate" value="{{ now()->toDateString() }}">
                            <div class="department-approver-preview" data-department-approver data-department-approver-type="retention_withdrawal" data-employee-selector="#departmentApproverEmployee" data-from-selector="#withdrawalRequestDate" data-to-selector="#withdrawalRequestDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                                <input type="hidden" id="departmentApproverEmployee" value="{{ $employee->id }}"><div class="small text-muted" data-approver-mode></div><div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label d-block">Withdrawal Type</label>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input withdrawal-type" type="radio" name="withdrawal_type" id="continueRetention" value="continue_retention" checked>
                                <label class="form-check-label" for="continueRetention">Continue Retention</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input withdrawal-type" type="radio" name="withdrawal_type" id="endRetention" value="end_retention">
                                <label class="form-check-label" for="endRetention">End Retention</label>
                            </div>
                        </div>
                        <div class="col-md-6 continue-date">
                            <label class="form-label">Deduction Start Date</label>
                            <input class="form-control" id="withdrawalDeductionStart" readonly>
                        </div>
                        <div class="col-md-6 continue-date">
                            <label class="form-label">Deduction End Date</label>
                            <input class="form-control" id="withdrawalDeductionEnd" readonly>
                        </div>
                        <div class="col-md-6 end-date d-none">
                            <label class="form-label" for="withdrawalEffectiveEnd">Effective Retention End Date</label>
                            <input class="form-control" type="date" name="effective_retention_end_date" id="withdrawalEffectiveEnd">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="withdrawalRequestReason">Reason / Remarks</label>
                            <textarea class="form-control" id="withdrawalRequestReason" name="request_reason" rows="3" maxlength="2000" placeholder="Optional remarks"></textarea>
                        </div>
                    </div>
                </div>

                <div class="alert alert-light border mb-0">
                    Your savings balance is deducted only after HR/Payroll marks the approved withdrawal as released.
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
                <button class="btn btn-primary" type="submit" id="btnSubmitRetentionWithdrawal"><i class="bi bi-send me-1"></i> Submit</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.retentionWithdrawalFilingConfig = {
    employeeId: @json((int) $employee->id),
    routes: {
        list: @json(route('employee_page.filling.retention_withdrawal.list')),
        employees: @json(route('employee_page.filling.retention_withdrawal.employees')),
        activeSetting: @json(route('employee_page.filling.retention_withdrawal.active_setting')),
        store: @json(route('employee_page.filling.retention_withdrawal.store')),
        print: @json(route('employee_page.filling.retention_withdrawal.print', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/filling/retention_withdrawal/retention_withdrawal.js') }}?v={{ filemtime(public_path('js/employee_page/filling/retention_withdrawal/retention_withdrawal.js')) }}"></script>
@endpush
