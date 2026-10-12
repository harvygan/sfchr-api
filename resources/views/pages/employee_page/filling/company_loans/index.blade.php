@extends('layouts.app')

@section('title', 'Company Loans')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
<style>
    #employeeCompanyLoans .company-loan-note { color: #667085; }
    #employeeCompanyLoans .company-loan-purpose { display: inline-block; max-width: 360px; white-space: normal; overflow-wrap: anywhere; }
    #companyLoanRequestModal .modal-content, #companyLoanDetailModal .modal-content { border: 0; border-radius: 18px; box-shadow: 0 22px 60px rgba(16, 24, 40, .20); }
    #companyLoanRequestModal .modal-header, #companyLoanDetailModal .modal-header { border-bottom: 1px solid #e7edf4; }
    #companyLoanRequestModal .modal-body { background: #f7f9fc; }
    #companyLoanRequestModal .company-loan-approver { padding: 15px 16px; border: 1px solid #dce7f5; border-radius: 14px; background: #f7faff; }
    #companyLoanRequestModal .company-loan-approver [data-approver-display] { min-height: 42px; display: flex; align-items: center; margin-top: 7px; padding: 9px 12px; border: 1px solid #d7e0e9; border-radius: 11px; background: #fff; color: #263449; }
    #companyLoanRequestModal .authorization-panel { padding: 14px 16px; border: 1px solid #d9e5f5; border-radius: 12px; background: #f5f9ff; }
    #companyLoanAdditionalModal .company-loan-additional-summary { margin-bottom: 20px; padding: 17px 18px; border: 1px solid #dfe7f1; border-radius: 14px; background: #fff; }
    #companyLoanAdditionalModal .company-loan-additional-metrics { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; }
    #companyLoanAdditionalModal .company-loan-additional-metric-label { color: #667085; font-size: .72rem; font-weight: 800; letter-spacing: .045em; text-transform: uppercase; }
    #companyLoanAdditionalModal .company-loan-additional-metric-value { margin-top: 5px; color: #243248; font-size: 1.04rem; font-weight: 700; }
    #companyLoanAdditionalModal .company-loan-additional-form-row { row-gap: 18px !important; }
    .company-loan-table-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: .35rem; white-space: nowrap; }
    .company-loan-table-action { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; padding: 0; border-radius: .4rem; }
    .company-loan-details-modal .modal-dialog { max-width: 1180px !important; }
    .company-loan-details-modal .modal-body { padding: 20px 24px 24px; background: #f5f8fc; }
    .company-loan-details-modal .company-loan-details-summary,
    .company-loan-details-modal .company-loan-details-section { margin-bottom: 16px; padding: 20px; border: 1px solid #e2e9f1; border-radius: 18px; background: #fff; box-shadow: 0 8px 22px rgba(15, 23, 42, .045); }
    .company-loan-details-modal .company-loan-details-summary { background: linear-gradient(135deg, #f7faff 0%, #fff 70%); }
    .company-loan-details-modal .company-loan-details-summary-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 18px; }
    .company-loan-details-modal .company-loan-details-summary-title { color: #172338; font-size: 1.05rem; font-weight: 700; }
    .company-loan-details-modal .company-loan-details-summary-note { margin-top: 3px; color: #667085; font-size: .875rem; }
    .company-loan-details-modal .company-loan-details-status { flex: 0 0 auto; }
    .company-loan-details-modal .company-loan-detail-metrics { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
    .company-loan-details-modal .company-loan-detail-metric { padding: 14px; border: 1px solid #e2e9f1; border-radius: 14px; background: #fff; }
    .company-loan-details-modal .company-loan-detail-metric-label { color: #667085; font-size: .76rem; font-weight: 700; letter-spacing: .025em; text-transform: uppercase; }
    .company-loan-details-modal .company-loan-detail-metric-value { margin-top: 5px; color: #172338; font-size: 1.15rem; font-weight: 700; overflow-wrap: anywhere; }
    .company-loan-details-modal .company-loan-details-section:last-child { margin-bottom: 0; }
    .company-loan-details-modal .company-loan-details-section-heading { display: flex; align-items: flex-start; gap: 11px; margin-bottom: 16px; }
    .company-loan-details-modal .company-loan-details-section-icon { width: 34px; height: 34px; flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; background: #eef4ff; color: #0d6efd; }
    .company-loan-details-modal .company-loan-details-section-heading h6 { margin: 0; color: #172338; font-size: 1rem; font-weight: 700; }
    .company-loan-details-modal .company-loan-details-section-heading p { margin: 2px 0 0; color: #667085; font-size: .84rem; }
    .company-loan-details-modal .company-loan-detail-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px 24px; }
    .company-loan-details-modal .company-loan-detail-item--wide { grid-column: 1 / -1; }
    .company-loan-details-modal .company-loan-detail-label { margin-bottom: 4px; color: #667085; font-size: .78rem; }
    .company-loan-details-modal .company-loan-detail-value { color: #263449; font-weight: 600; overflow-wrap: anywhere; white-space: pre-wrap; }
    .company-loan-details-modal .company-loan-repayment-strip { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; padding: 14px; border: 1px solid #dce7f5; border-radius: 14px; background: #f7faff; }
    .company-loan-details-modal .company-loan-repayment-item-label { color: #667085; font-size: .78rem; }
    .company-loan-details-modal .company-loan-repayment-item-value { margin-top: 4px; color: #263449; font-weight: 700; overflow-wrap: anywhere; }
    .company-loan-details-modal .company-loan-details-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 18px; padding-top: 16px; border-top: 1px solid #e7edf4; }
    .company-loan-details-modal .company-loan-history-list { display: grid; gap: 0; }
    .company-loan-details-modal .company-loan-history-item { padding: 13px 0; border-bottom: 1px solid #edf0f4; }
    .company-loan-details-modal .company-loan-history-item:first-child { padding-top: 0; }
    .company-loan-details-modal .company-loan-history-item:last-child { padding-bottom: 0; border-bottom: 0; }
    .company-loan-details-modal .company-loan-history-meta { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
    .company-loan-details-modal .company-loan-history-action { color: #172338; font-weight: 700; text-transform: capitalize; }
    .company-loan-details-modal .company-loan-history-date { color: #667085; font-size: .8rem; white-space: nowrap; }
    .company-loan-details-modal .company-loan-history-description { margin-top: 4px; color: #344054; }
    .company-loan-details-modal .company-loan-history-actor { display: block; margin-top: 3px; color: #667085; font-size: .84rem; }
    .company-loan-details-modal .company-loan-details-empty { margin: 0; padding: 14px; border: 1px dashed #d7e0e9; border-radius: 12px; background: #f8fafc; color: #667085; }
    .company-loan-details-modal .modal-footer { justify-content: flex-end; gap: 8px; }
    @media (max-width: 575.98px) {
        #companyLoanAdditionalModal .company-loan-additional-metrics { grid-template-columns: 1fr; gap: 12px; }
        .company-loan-details-modal .modal-body { padding: 14px; }
        .company-loan-details-modal .company-loan-details-summary,
        .company-loan-details-modal .company-loan-details-section { padding: 16px; }
        .company-loan-details-modal .company-loan-detail-metrics,
        .company-loan-details-modal .company-loan-repayment-strip,
        .company-loan-details-modal .company-loan-detail-grid { grid-template-columns: 1fr; }
        .company-loan-details-modal .company-loan-details-summary-header { flex-direction: column; }
        .company-loan-details-modal .company-loan-history-meta { flex-direction: column; gap: 4px; }
    }
</style>
@endpush

@section('content')
<div class="page-section employee-filing-page employee-filing-list-page" id="employeeCompanyLoans" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div>
                <h5 class="mb-1 fw-semibold">Company Loans</h5>
                <small class="company-loan-note">File a Company Loan request. It goes to your department approver first, then HR sets the payroll repayment schedule.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input class="form-control form-control-sm table-search" id="companyLoanSearch" type="search" placeholder="Search requests..." aria-label="Search Company Loan requests">
                @if($canFileCompanyLoan)
                    <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#companyLoanRequestModal">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> New Request
                    </button>
                @endif
            </div>
        </div>
        <div class="card-body p-3">
            <div class="employee-filing-filters">
                <div class="row g-3 align-items-end"><div class="col-12 col-md-4">
                    <label class="form-label fw-semibold mb-1" for="companyLoanStatus">Status</label>
                    <select class="form-select" id="companyLoanStatus">
                        <option value="all">All requests</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Disapproved</option>
                    </select>
                </div></div>
            </div>
            <div class="employee-filing-table-shell">
                <div class="table-responsive"><div class="table-scroll">
                    <table class="table table-hover align-middle mb-0" id="employeeCompanyLoanTable">
                        <thead class="table-light text-uppercase small"><tr>
                            <th>No.</th><th>Requested</th><th>Preferred Term</th><th>Reason</th><th>Filed</th><th>Department / HR Status</th><th>Response / Repayment</th><th>Action</th>
                        </tr></thead><tbody></tbody>
                    </table>
                </div></div>
                <div class="dt-bottom-host" data-table-host="employeeCompanyLoanTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

@if($canFileCompanyLoan)
<div class="modal fade employee-filing-modal" id="companyLoanRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="companyLoanRequestForm" enctype="multipart/form-data">
            @csrf
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width:42px;height:42px"><i class="bi bi-cash-stack"></i></div>
                    <div><h5 class="modal-title fw-semibold mb-1">Company Loan Request</h5><small class="text-muted">Your department approver reviews it first. HR sets the final payroll repayment schedule.</small></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-md-4">
                <div class="request-panel mb-3"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label fw-semibold" for="companyLoanAmount">Requested amount</label><div class="input-group"><span class="input-group-text">PHP</span><input class="form-control" id="companyLoanAmount" name="requested_amount" type="number" min="1" max="9999999999.99" step="0.01" required></div></div>
                    <div class="col-md-6"><label class="form-label fw-semibold" for="companyLoanTerm">Preferred repayment term</label><div class="input-group"><input class="form-control" id="companyLoanTerm" name="requested_term_months" type="number" min="1" step="1" required><span class="input-group-text">months</span></div></div>
                    <div class="col-12"><label class="form-label fw-semibold" for="companyLoanReason">Reason</label><textarea class="form-control" id="companyLoanReason" name="reason" rows="3" maxlength="4000" placeholder="Explain why you are requesting this Company Loan" required></textarea></div>
                    <div class="col-12"><label class="form-label fw-semibold" for="companyLoanLetter">Supporting letter</label><input class="form-control" id="companyLoanLetter" name="company_loan_letter" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required><small class="text-muted">Attach a PDF, JPG, or PNG file up to 10 MB.</small></div>
                </div></div>
                <div class="authorization-panel"><div class="form-check">
                    <input class="form-check-input" type="checkbox" id="companyLoanAuthorization" name="authorization_confirmed" value="1" required>
                    <label class="form-check-label" for="companyLoanAuthorization">I authorize the approved Company Loan to be repaid through payroll deductions based on the schedule set by HR.</label>
                </div></div>
                <section class="request-panel mt-3">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width:38px;height:38px"><i class="bi bi-person-check" aria-hidden="true"></i></div>
                        <div><h6 class="fw-semibold mb-1">Approval routing</h6><small class="text-muted">Your Department Approver reviews this request before HR.</small></div>
                    </div>
                    <div class="company-loan-approver" data-department-approver data-department-approver-type="company_loan" data-employee-selector="#companyLoanEmployee" data-from-selector="#companyLoanRequestDate" data-to-selector="#companyLoanRequestDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                        <input type="hidden" id="companyLoanEmployee" value="{{ $companyLoanEmployeeId }}">
                        <input type="hidden" id="companyLoanRequestDate" value="{{ now()->toDateString() }}">
                        <input type="hidden" name="department_approver_employee_id">
                        <div class="small text-muted" data-approver-mode></div>
                        <div class="form-control bg-light" data-approver-display role="status" aria-live="polite">Resolving Department approver…</div>
                    </div>
                    <small class="text-muted d-block mt-2">After department approval, HR sets the final payroll repayment schedule.</small>
                </section>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="companyLoanSubmit"><i class="bi bi-send me-1"></i> Submit Request</button></div>
        </form>
    </div>
</div>
@endif

<div class="modal fade employee-filing-modal company-loan-details-modal" id="companyLoanDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-bank"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold">Company Loan Details</h5>
                        <small>Review the request, repayment setup, and approval history.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="companyLoanDetailBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
            </div>
        </div>
    </div>
</div>
@if($canRequestCompanyLoanAdditionalDeduction)
<div class="modal fade employee-filing-modal" id="companyLoanAdditionalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="companyLoanAdditionalForm">
            @csrf
            <input type="hidden" id="companyLoanAdditionalId">
            <div class="modal-header"><div class="filing-modal-title"><div class="filing-modal-title-icon"><i class="bi bi-plus-circle"></i></div><div><h5 class="modal-title fw-semibold">Additional Company Loan Deduction</h5><small>Your request goes directly to HR for review.</small></div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="company-loan-additional-summary"><div class="company-loan-additional-metrics">
                    <div><div class="company-loan-additional-metric-label">Outstanding balance</div><div class="company-loan-additional-metric-value" id="companyLoanAdditionalBalance">PHP 0.00</div></div>
                    <div><div class="company-loan-additional-metric-label">Base deduction per payroll</div><div class="company-loan-additional-metric-value" id="companyLoanAdditionalBase">PHP 0.00</div></div>
                    <div><div class="company-loan-additional-metric-label">Current additional amount</div><div class="company-loan-additional-metric-value" id="companyLoanAdditionalCurrent">PHP 0.00</div></div>
                </div></div>
                <div class="row g-3 company-loan-additional-form-row">
                    <div class="col-md-6"><label class="form-label fw-semibold" for="companyLoanAdditionalAmount">Additional deduction per payroll</label><div class="input-group"><span class="input-group-text">PHP</span><input type="number" min="0.01" step="0.01" class="form-control" name="requested_amount" id="companyLoanAdditionalAmount" required></div></div>
                    <div class="col-md-6"><label class="form-label fw-semibold" for="companyLoanAdditionalPeriod">First deduction period</label><select class="form-select" name="requested_effective_period" id="companyLoanAdditionalPeriod" required><option value="">Select a payroll period</option></select></div>
                    <div class="col-12"><label class="form-label fw-semibold" for="companyLoanAdditionalReason">Reason</label><textarea class="form-control" name="employee_reason" id="companyLoanAdditionalReason" rows="4" maxlength="4000" placeholder="Explain why you are requesting an additional deduction" required></textarea></div>
                    <div class="col-12"><div class="form-check p-3 border rounded-3 bg-white"><input class="form-check-input" type="checkbox" name="authorization_confirmed" value="1" id="companyLoanAdditionalAuthorization" required><label class="form-check-label" for="companyLoanAdditionalAuthorization">I authorize this additional amount to be deducted from my payroll starting in the selected period, if approved by HR.</label></div></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="companyLoanAdditionalSubmit"><i class="bi bi-send me-1"></i> Submit to HR</button></div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
window.companyLoanEmployeeConfig = {
    routes: {
        list: @json(route('employee_page.filling.company_loans.list')),
        store: @json(route('employee_page.filling.company_loans.store')),
        show: @json(route('employee_page.filling.company_loans.show', ['id' => '__ID__'])),
        history: @json(route('employee_page.filling.company_loans.history', ['id' => '__ID__'])),
        additionalCutoffs: @json(route('employee_page.filling.company_loans.additional_deduction_cutoffs', ['id' => '__ID__'])),
        additionalRequest: @json(route('employee_page.filling.company_loans.additional_deduction', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()), canFile: @json($canFileCompanyLoan), canRequestAdditional: @json($canRequestCompanyLoanAdditionalDeduction)
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/company_loans.js') }}?v={{ filemtime(public_path('js/employee_page/filling/company_loans.js')) }}"></script>
@endpush
