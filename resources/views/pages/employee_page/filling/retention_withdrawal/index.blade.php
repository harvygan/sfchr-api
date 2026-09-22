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

    #employeeRetentionWithdrawalPage .select2-container { width: 100% !important; }
    #employeeRetentionWithdrawalPage .select2-container--default .select2-selection--single {
        min-height: 42px;
        height: 42px;
        border-color: #d7e0e9;
        border-radius: 9px;
    }
    #employeeRetentionWithdrawalPage .select2-container--default .select2-selection--single .select2-selection__rendered {
        padding-left: 12px;
        line-height: 40px;
        color: #344054;
    }
    #employeeRetentionWithdrawalPage .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px; }
    #employeeRetentionWithdrawalPage .select2-container--default.select2-container--focus .select2-selection--single,
    #employeeRetentionWithdrawalPage .select2-container--default.select2-container--open .select2-selection--single {
        border-color: #9dc0ff;
        box-shadow: 0 0 0 .18rem rgba(13, 110, 253, .10);
    }
    #employeeRetentionWithdrawalPage .select2-dropdown { border-color: #d7e0e9; border-radius: 10px; overflow: hidden; }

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

    #retentionWithdrawalFilingModal .modal-dialog { max-width: 1180px; }
    #retentionWithdrawalFilingModal .modal-content { overflow: hidden; border: 0; border-radius: 18px; }
    #retentionWithdrawalFilingModal .modal-header {
        padding: 22px 26px;
        background: #fff;
        border-bottom: 1px solid #e2e8f0;
    }
    #retentionWithdrawalFilingModal .modal-body { padding: 18px 22px 24px; background: #f3f6fa; }
    #retentionWithdrawalFilingModal .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: .5rem;
        padding: 14px 26px;
        background: #fff;
        border-top: 1px solid #e2e8f0;
    }
    #retentionWithdrawalFilingModal .withdrawal-modal-title,
    #retentionWithdrawalFilingModal .withdrawal-card-heading {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    #retentionWithdrawalFilingModal .withdrawal-modal-icon,
    #retentionWithdrawalFilingModal .withdrawal-card-icon {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        color: #1769ff;
        background: #eaf2ff;
        border-radius: 12px;
    }
    #retentionWithdrawalFilingModal .withdrawal-card-icon { width: 34px; height: 34px; border-radius: 9px; }
    #retentionWithdrawalFilingModal .withdrawal-modal-title h4 {
        margin: 0;
        color: #172033;
        font-size: 1.35rem;
        font-weight: 700;
    }
    #retentionWithdrawalFilingModal .withdrawal-modal-title small,
    #retentionWithdrawalFilingModal .withdrawal-card-subtitle {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .82rem;
    }
    #retentionWithdrawalFilingModal .withdrawal-card {
        overflow: hidden;
        margin-bottom: 16px;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
    }
    #retentionWithdrawalFilingModal .withdrawal-card-header {
        padding: 14px 18px;
        background: #fbfdff;
        border-bottom: 1px solid #e2e8f0;
    }
    #retentionWithdrawalFilingModal .withdrawal-card-header h6 {
        margin: 0;
        color: #172033;
        font-size: 1rem;
        font-weight: 700;
    }
    #retentionWithdrawalFilingModal .withdrawal-card-body { padding: 18px; }
    #retentionWithdrawalFilingModal .form-label {
        margin-bottom: .45rem;
        color: #334155;
        font-size: .88rem;
        font-weight: 600;
    }
    #retentionWithdrawalFilingModal .form-control {
        min-height: 42px;
        border-color: #dbe3ee;
        border-radius: 9px;
    }
    #retentionWithdrawalFilingModal .form-control[readonly] { background: #f8fafc; }
    #retentionWithdrawalFilingModal textarea { min-height: 112px; resize: vertical; }
    #retentionWithdrawalFilingModal .withdrawal-type-group {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }
    #retentionWithdrawalFilingModal .withdrawal-type-option {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-height: 42px;
        padding: 9px 14px;
        color: #334155;
        background: #fff;
        border: 1px solid #dbe3ee;
        border-radius: 9px;
        cursor: pointer;
    }
    #retentionWithdrawalFilingModal .withdrawal-type-option:has(.withdrawal-type:checked) {
        color: #1769ff;
        background: #f4f8ff;
        border-color: #9ec5fe;
    }
    #retentionWithdrawalFilingModal .department-approver-preview [data-approver-mode] { margin-bottom: 4px; }
    #retentionWithdrawalFilingModal .department-approver-preview [data-approver-display] {
        display: flex;
        align-items: center;
        min-height: 42px;
        background: #f8fafc !important;
    }
    #retentionWithdrawalFilingModal .withdrawal-note {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        margin-bottom: 0;
        padding: 14px 16px;
        color: #475569;
        background: #fff;
        border: 1px solid #dbe8f8;
        border-radius: 12px;
    }
    #retentionWithdrawalFilingModal .withdrawal-note-icon {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        color: #1769ff;
        background: #eaf2ff;
        border-radius: 8px;
    }
    @media (max-width: 767.98px) {
        #retentionWithdrawalFilingModal .modal-body { padding: 14px; }
        #retentionWithdrawalFilingModal .modal-header,
        #retentionWithdrawalFilingModal .modal-footer { padding: 16px; }
        #retentionWithdrawalFilingModal .modal-footer .btn { flex: 1 1 auto; }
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
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="retentionWithdrawalFilingForm">
            @csrf
            <div class="modal-header">
                <div class="withdrawal-modal-title">
                    <div class="withdrawal-modal-icon"><i class="fas fa-wallet" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="modal-title">Retention Withdrawal Request</h4>
                        <small>Complete the details that will appear on the printable form.</small>
                    </div>
                </div>
                <button class="btn-close" type="button" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <section class="withdrawal-card">
                    <div class="withdrawal-card-header">
                        <div class="withdrawal-card-heading">
                            <div class="withdrawal-card-icon"><i class="fas fa-user" aria-hidden="true"></i></div>
                            <div>
                                <h6>Employee information</h6>
                                <small class="withdrawal-card-subtitle">Information used for this withdrawal request.</small>
                            </div>
                        </div>
                    </div>
                    <div class="withdrawal-card-body">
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
                </section>

                <section class="withdrawal-card">
                    <div class="withdrawal-card-header">
                        <div class="withdrawal-card-heading">
                            <div class="withdrawal-card-icon"><i class="fas fa-money-check-alt" aria-hidden="true"></i></div>
                            <div>
                                <h6>Withdrawal details</h6>
                                <small class="withdrawal-card-subtitle">Choose the amount, approver, and retention schedule.</small>
                            </div>
                        </div>
                    </div>
                    <div class="withdrawal-card-body">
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
                            <div class="withdrawal-type-group">
                                <label class="withdrawal-type-option" for="continueRetention">
                                    <input class="form-check-input withdrawal-type mt-0" type="radio" name="withdrawal_type" id="continueRetention" value="continue_retention" checked>
                                    <span>Continue Retention</span>
                                </label>
                                <label class="withdrawal-type-option" for="endRetention">
                                    <input class="form-check-input withdrawal-type mt-0" type="radio" name="withdrawal_type" id="endRetention" value="end_retention">
                                    <span>End Retention</span>
                                </label>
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
                </section>

                <div class="withdrawal-note">
                    <div class="withdrawal-note-icon"><i class="fas fa-info-circle" aria-hidden="true"></i></div>
                    <div>Your savings balance is deducted only after HR/Payroll marks the approved withdrawal as released.</div>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal"><i class="fas fa-times me-1"></i> Close</button>
                <button class="btn btn-primary" type="submit" id="btnSubmitRetentionWithdrawal"><i class="fas fa-paper-plane me-1"></i> Submit</button>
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
