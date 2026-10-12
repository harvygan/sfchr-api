@extends('layouts.app')

@section('title', 'Retention Withdrawal Filing')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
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

    #retentionWithdrawalFilingModal .modal-dialog {
        width: 100%;
        max-width: min(94vw, 1240px);
    }
    #retentionWithdrawalFilingModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 20px;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }
    #retentionWithdrawalFilingModal .modal-header {
        position: relative;
        padding: 22px 26px;
        background: linear-gradient(135deg, #fff 0%, #f8fbff 100%);
        border-bottom: 1px solid #e6ebf2;
    }
    #retentionWithdrawalFilingModal .modal-header::before {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 4px;
        background: linear-gradient(90deg, #1769ff, #54a8ff);
        content: '';
    }
    #retentionWithdrawalFilingModal .modal-body {
        padding: 20px 24px 24px;
        background: linear-gradient(180deg, #f2f6fb 0%, #f8fafc 100%);
    }
    #retentionWithdrawalFilingModal .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: .5rem;
        padding: 16px 24px;
        background: #fff;
        border-top: 1px solid #e6ebf2;
    }
    #retentionWithdrawalFilingModal .withdrawal-modal-title {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    #retentionWithdrawalFilingModal .withdrawal-modal-icon {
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
    #retentionWithdrawalFilingModal .withdrawal-modal-title h4 {
        margin: 0;
        color: #172033;
        font-size: 1.35rem;
        font-weight: 700;
    }
    #retentionWithdrawalFilingModal .withdrawal-modal-title small {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .82rem;
    }
    #retentionWithdrawalFilingModal .withdrawal-filing-layout { align-items: flex-start; }
    #retentionWithdrawalFilingModal .withdrawal-filing-left-column,
    #retentionWithdrawalFilingModal .withdrawal-filing-right-column { min-width: 0; }
    #retentionWithdrawalFilingModal .withdrawal-section {
        overflow: hidden;
        margin-bottom: 14px;
        background: #fff;
        border: 1px solid #e1e8f0;
        border-radius: 16px;
    }
    #retentionWithdrawalFilingModal .withdrawal-section:last-child { margin-bottom: 0; }
    #retentionWithdrawalFilingModal .withdrawal-section-title {
        padding: 14px 18px;
        color: #172033;
        font-size: .76rem;
        font-weight: 800;
        letter-spacing: .07em;
        text-transform: uppercase;
        background: #fbfdff;
        border-bottom: 1px solid #e2e8f0;
    }
    #retentionWithdrawalFilingModal .withdrawal-section-body { padding: 18px; }
    #retentionWithdrawalFilingModal .form-label {
        margin-bottom: .45rem;
        color: #334155;
        font-size: .88rem;
        font-weight: 600;
    }
    #retentionWithdrawalFilingModal .withdrawal-amount-label {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 12px;
    }
    #retentionWithdrawalFilingModal .withdrawal-balance-hint {
        color: #15803d;
        font-size: .78rem;
        font-weight: 600;
        white-space: nowrap;
    }
    #retentionWithdrawalFilingModal .withdrawal-balance-hint strong {
        font-weight: 800;
    }
    #retentionWithdrawalFilingModal .form-control {
        min-height: 42px;
        border-color: #dbe3ee;
        border-radius: 9px;
    }
    #retentionWithdrawalFilingModal .form-control[readonly],
    #retentionWithdrawalFilingModal .withdrawal-readonly { background: #f8fafc; }
    #retentionWithdrawalFilingModal textarea { min-height: 112px; resize: vertical; }
    #retentionWithdrawalFilingModal .retention-source-help,
    #retentionWithdrawalFilingModal .retention-schedule-help {
        color: #64748b;
        font-size: .78rem;
        line-height: 1.4;
    }
    #retentionWithdrawalFilingModal .retention-source-summary {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin-top: 10px;
        padding: 10px 12px;
        border: 1px solid #dbe7f5;
        border-radius: 10px;
        background: #f8fbff;
    }
    #retentionWithdrawalFilingModal .retention-source-summary-item span {
        display: block;
        color: #64748b;
        font-size: .7rem;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    #retentionWithdrawalFilingModal .retention-source-summary-item strong {
        display: block;
        margin-top: 2px;
        color: #172033;
        font-size: .85rem;
        line-height: 1.35;
    }
    #retentionWithdrawalFilingModal .withdrawal-type-options {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
    #retentionWithdrawalFilingModal .withdrawal-type-option {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        min-height: 66px;
        padding: 12px 14px;
        border: 1px solid #dbe3ee;
        border-radius: 10px;
        background: #fff;
        cursor: pointer;
    }
    #retentionWithdrawalFilingModal .withdrawal-type-option:has(input:checked) {
        border-color: #1769ff;
        background: #eff6ff;
        box-shadow: 0 0 0 .15rem rgba(13, 110, 253, .08);
    }
    #retentionWithdrawalFilingModal .withdrawal-type-option input {
        margin-top: 3px;
        accent-color: #1769ff;
    }
    #retentionWithdrawalFilingModal .withdrawal-type-option strong {
        display: block;
        color: #172033;
        font-size: .9rem;
    }
    #retentionWithdrawalFilingModal .withdrawal-type-option small {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .76rem;
        line-height: 1.35;
    }
    #retentionWithdrawalFilingModal .retention-end-date-field {
        margin-top: 12px;
    }
    #retentionWithdrawalFilingModal .department-approver-preview [data-approver-mode] { margin-bottom: 4px; }
    #retentionWithdrawalFilingModal .department-approver-preview [data-approver-display] {
        display: flex;
        align-items: center;
        min-height: 42px;
        background: #f8fafc !important;
    }
    #retentionWithdrawalFilingModal .withdrawal-filing-right-column .withdrawal-summary-card {
        position: sticky;
        top: 0;
        overflow: hidden;
        border: 1px solid #dfe7f1;
        border-radius: 16px;
        background: #fff;
        color: #172033;
        box-shadow: 0 8px 24px rgba(15, 23, 42, .06);
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-header {
        padding: 1.15rem 1.2rem;
        border-bottom: 1px solid #e2eaf4;
        background: linear-gradient(135deg, #eff6ff, #f8fbff);
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-eyebrow,
    #retentionWithdrawalFilingModal .withdrawal-summary-group-title {
        display: block;
        color: #2563eb;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .06em;
        text-transform: uppercase;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-eyebrow { margin-bottom: .25rem; }
    #retentionWithdrawalFilingModal .withdrawal-summary-header h5 {
        margin: 0;
        color: #172033;
        font-size: 1.08rem;
        font-weight: 750;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-header p {
        margin: .35rem 0 0;
        color: #64748b;
        font-size: .82rem;
        line-height: 1.45;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-body { padding: 1.1rem 1.2rem 1.2rem; }
    #retentionWithdrawalFilingModal .withdrawal-summary-employee {
        display: flex;
        align-items: center;
        gap: .75rem;
        margin-bottom: 1rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid #e8edf3;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 42px;
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #e8f1ff;
        color: #1769e0;
        font-size: 1.1rem;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-employee-label {
        display: block;
        margin-bottom: .15rem;
        color: #64748b;
        font-size: .72rem;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-employee-name {
        display: block;
        color: #172033;
        font-size: .98rem;
        font-weight: 750;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-employee-meta {
        display: block;
        margin-top: .18rem;
        color: #64748b;
        font-size: .8rem;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-group { margin-bottom: 1rem; }
    #retentionWithdrawalFilingModal .withdrawal-summary-group:last-of-type { margin-bottom: 0; }
    #retentionWithdrawalFilingModal .withdrawal-summary-line {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 12px;
        padding: .55rem 0;
        border-bottom: 1px solid #edf1f5;
        color: #64748b;
        font-size: .82rem;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-line strong {
        max-width: 62%;
        color: #172033;
        font-size: .84rem;
        font-weight: 700;
        line-height: 1.35;
        overflow-wrap: anywhere;
        text-align: right;
    }
    #retentionWithdrawalFilingModal .withdrawal-summary-note {
        margin-top: 1rem;
        padding: .8rem .85rem;
        border: 1px solid #bfdbfe;
        border-radius: 10px;
        background: #eff6ff;
        color: #1e3a8a;
        font-size: .8rem;
        line-height: 1.45;
    }
    @media (max-width: 991.98px) {
        #retentionWithdrawalFilingModal .withdrawal-filing-right-column .withdrawal-summary-card { position: static; }
    }
    @media (max-width: 767.98px) {
        #retentionWithdrawalFilingModal .modal-body { padding: 14px; }
        #retentionWithdrawalFilingModal .modal-header,
        #retentionWithdrawalFilingModal .modal-footer { padding: 16px; }
        #retentionWithdrawalFilingModal .modal-footer .btn { flex: 1 1 auto; }
        #retentionWithdrawalFilingModal .retention-source-summary,
        #retentionWithdrawalFilingModal .withdrawal-type-options { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('content')
<div class="page-section employee-filing-page employee-filing-list-page" id="employeeRetentionWithdrawalPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Withdrawal Filing</h5>
                <small class="text-muted">File a savings withdrawal request for Department approval.</small>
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
                    <div class="col-12">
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

            <div class="employee-filing-table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="retentionWithdrawalFilingTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th width="70">No.</th>
                                    <th>Date Requested</th>
                                    <th>Amount</th>
                                    <th>Department Approver</th>
                                    <th>Department Status</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="retentionWithdrawalFilingTable" data-page-window="adjacent"></div>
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
                <div class="row g-3 withdrawal-filing-layout">
                    <div class="col-lg-8 withdrawal-filing-left-column">
                <section class="withdrawal-section">
                    <div class="withdrawal-section-title">1. EMPLOYEE INFORMATION</div>
                    <div class="withdrawal-section-body">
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

                <section class="withdrawal-section">
                    <div class="withdrawal-section-title">2. WITHDRAWAL DETAILS</div>
                    <div class="withdrawal-section-body">
                        <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="withdrawalRetentionSetting">Retention to Withdraw From</label>
                            <select class="form-select" id="withdrawalRetentionSetting" name="retention_setting_id" required>
                                <option value="">Loading retention sources...</option>
                            </select>
                            <div class="retention-source-help mt-1">Select the retention authorization whose balance and deduction schedule should be used for this request.</div>
                            <div class="retention-source-summary" id="withdrawalRetentionSourceSummary" hidden>
                                <div class="retention-source-summary-item"><span>Available balance</span><strong id="withdrawalSelectedBalance">0.00</strong></div>
                                <div class="retention-source-summary-item"><span>Coverage</span><strong id="withdrawalSelectedCoverage">-</strong></div>
                                <div class="retention-source-summary-item"><span>Deduction periods</span><strong id="withdrawalSelectedPeriods">-</strong></div>
                            </div>
                            <div class="retention-schedule-help mt-2" id="withdrawalSelectedSchedule">Select a retention to view its cutoff schedule.</div>
                        </div>
                        <div class="col-md-6">
                            <div class="withdrawal-amount-label">
                                <label class="form-label mb-0" for="withdrawalRequestedAmount">Retention Amount to Withdraw</label>
                                <span class="withdrawal-balance-hint">Available: <strong id="withdrawalAvailableBalance">0.00</strong></span>
                            </div>
                            <input class="form-control mt-2" id="withdrawalRequestedAmount" type="number" name="requested_amount" min="0.01" step="0.01" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="departmentApproverEmployee">Department Approver</label>
                            <input type="hidden" name="department_approver_employee_id" id="departmentApproverEmployeeId">
                            <input type="hidden" id="withdrawalRequestDate" value="{{ now()->toDateString() }}">
                            <div class="department-approver-preview" data-department-approver data-department-approver-type="retention_withdrawal" data-employee-selector="#departmentApproverEmployee" data-from-selector="#withdrawalRequestDate" data-to-selector="#withdrawalRequestDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                                <input type="hidden" id="departmentApproverEmployee" value="{{ $employee->id }}"><div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label d-block">Withdrawal outcome</label>
                            <div class="withdrawal-type-options">
                                <label class="withdrawal-type-option">
                                    <input type="radio" name="withdrawal_type" value="continue_retention">
                                    <span><strong>Continue Retention</strong><small>Keep the selected retention deduction active after the withdrawal.</small></span>
                                </label>
                                <label class="withdrawal-type-option">
                                    <input type="radio" name="withdrawal_type" value="end_retention">
                                    <span><strong>End Retention</strong><small>Stop the selected retention after the effective end date below.</small></span>
                                </label>
                            </div>
                            <input type="hidden" id="retentionWithdrawalNeutralType" name="withdrawal_type" value="balance_only" disabled>
                            <div class="retention-source-help mt-2" id="retentionOutcomeHelp" hidden></div>
                            <div class="retention-end-date-field" id="retentionEndDateField" hidden>
                                <label class="form-label" id="retentionEffectiveEndDateLabel" for="retentionEffectiveEndDate">Effective Retention End Cut-off</label>
                                <select class="form-select" id="retentionEffectiveEndDate" name="effective_retention_end_date">
                                    <option value="">Select an end cut-off</option>
                                </select>
                                <div class="retention-source-help mt-1" id="retentionEffectiveEndDateHelp">Choose the payroll cut-off when deductions should stop.</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="withdrawalRequestReason">Reason / Remarks</label>
                            <textarea class="form-control" id="withdrawalRequestReason" name="request_reason" rows="3" maxlength="2000" placeholder="Optional remarks"></textarea>
                        </div>
                        </div>
                    </div>
                </section>

                    </div>

                    <div class="col-lg-4 withdrawal-filing-right-column">
                        <aside class="withdrawal-summary-card" aria-live="polite">
                            <div class="withdrawal-summary-header">
                                <span class="withdrawal-summary-eyebrow">Before you submit</span>
                                <h5>Confirmation preview</h5>
                                <p>Review the employee and withdrawal plan that will be submitted.</p>
                            </div>
                            <div class="withdrawal-summary-body">
                                <div class="withdrawal-summary-employee">
                                    <span class="withdrawal-summary-avatar"><i class="bi bi-person"></i></span>
                                    <div class="min-w-0">
                                        <span class="withdrawal-summary-employee-label">Employee</span>
                                        <span class="withdrawal-summary-employee-name text-truncate">{{ $employee->full_name }}</span>
                                        <span class="withdrawal-summary-employee-meta">{{ $employee->ecode ?? '-' }} | {{ $employee->department?->name ?? '-' }} | {{ $employee->position?->title ?? $employee->designation ?? '-' }}</span>
                                    </div>
                                </div>
                                <div class="withdrawal-summary-group">
                                    <div class="withdrawal-summary-group-title">Request details</div>
                                    <div class="withdrawal-summary-line"><span>Retention selected</span><strong id="withdrawalPreviewRetention">Select a retention</strong></div>
                                    <div class="withdrawal-summary-line"><span>Retention status</span><strong id="withdrawalPreviewStatus">-</strong></div>
                                    <div class="withdrawal-summary-line"><span>Available balance</span><strong id="withdrawalPreviewBalance">0.00</strong></div>
                                    <div class="withdrawal-summary-line"><span>Amount</span><strong id="withdrawalPreviewAmount">0.00</strong></div>
                                    <div class="withdrawal-summary-line"><span>Withdrawal outcome</span><strong id="withdrawalPreviewType">Remaining Balance Withdrawal</strong></div>
                                    <div class="withdrawal-summary-line"><span>Deduction cutoff</span><strong id="withdrawalPreviewCutoff">Select a retention</strong></div>
                                    <div class="withdrawal-summary-line"><span>Department approver</span><strong id="withdrawalPreviewApprover">Resolving...</strong></div>
                                </div>
                                <div class="withdrawal-summary-note">Your savings balance is deducted only after HR/Payroll marks the approved withdrawal as released.</div>
                            </div>
                        </aside>
                    </div>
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
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/retention_withdrawal/retention_withdrawal.js') }}?v={{ filemtime(public_path('js/employee_page/filling/retention_withdrawal/retention_withdrawal.js')) }}"></script>
@endpush
