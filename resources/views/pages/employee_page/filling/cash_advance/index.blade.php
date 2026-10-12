@extends('layouts.app')

@section('title', 'Cash Advance')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/cash-advance-page.css') }}?v={{ filemtime(public_path('assets/css/employee_page/cash-advance-page.css')) }}">
<style>
    .cash-advance-request-dialog { max-width: 1120px !important; }
    .cash-advance-request-modal .modal-content { border-radius: 20px; }
    .cash-advance-request-modal .modal-body { padding: 20px 24px 24px; background: #f5f8fc; }
    .cash-advance-request-modal .cash-advance-form-section {
        margin: 0 0 16px;
        padding: 20px;
        border: 1px solid #e2e9f1;
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 8px 22px rgba(15, 23, 42, .045);
    }
    .cash-advance-request-modal .cash-advance-form-section:last-child { margin-bottom: 0; }
    .cash-advance-request-modal .cash-advance-section-heading { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 18px; }
    .cash-advance-request-modal .cash-advance-section-icon {
        width: 38px; height: 38px; flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center;
        border-radius: 11px; background: #eef4ff; color: #0d6efd; font-size: 1rem;
    }
    .cash-advance-request-modal .cash-advance-section-heading h6 { margin: 0; color: #172338; font-size: 1rem; font-weight: 700; }
    .cash-advance-request-modal .cash-advance-section-heading p { margin: 3px 0 0; color: #667085; font-size: .875rem; }
    .cash-advance-request-modal .cash-advance-amount-wrap .input-group-text { border-color: #d7e0e9; border-radius: 12px 0 0 12px; background: #f8fafc; color: #475467; font-weight: 700; }
    .cash-advance-request-modal .cash-advance-amount-wrap .form-control { border-left: 0; border-radius: 0 12px 12px 0; font-size: 1.1rem; font-weight: 600; }
    .cash-advance-request-modal .cash-advance-approver { padding: 15px 16px; border: 1px solid #dce7f5; border-radius: 14px; background: #f7faff; }
    .cash-advance-request-modal .cash-advance-approver-label { margin-bottom: 4px; color: #667085; font-size: .75rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; }
    .cash-advance-request-modal .cash-advance-approver [data-approver-display] { min-height: 42px; display: flex; align-items: center; margin-top: 7px; padding: 9px 12px; border: 1px solid #d7e0e9; border-radius: 11px; background: #fff; color: #263449; }
    .cash-advance-request-modal .cash-advance-authorization { display: flex; align-items: center; justify-content: center; margin-top: 0; padding: 14px 16px; border: 1px solid #dce7f5; border-radius: 14px; background: #f7faff; grid-column: 2; grid-row: 3; align-self: start; }
    .cash-advance-request-modal .cash-advance-authorization .form-check { display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 0; }
    .cash-advance-request-modal .cash-advance-authorization .form-check-input { position: static; flex: 0 0 auto; margin: 3px 0 0; }
    .cash-advance-request-modal .cash-advance-authorization .form-check-label { margin: 0; color: #344054; line-height: 1.45; }
    .cash-advance-request-modal .cash-advance-file-note { margin-top: 6px; color: #667085; font-size: .8rem; }
    .cash-advance-request-modal .cash-advance-request-details { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: 16px; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-section-heading { grid-column: 1 / -1; margin-bottom: 0; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-amount,
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-term { margin-bottom: 0 !important; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-purpose,
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-specify { margin-bottom: 0 !important; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-specify { grid-column: 2; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-term { grid-column: 1; grid-row: 3; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-amount { grid-column: 1; grid-row: 2; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-purpose { grid-column: 2; grid-row: 2; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-specify:not([hidden]) { grid-column: 2; grid-row: 4; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-letter { grid-column: 1 / -1; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-letter { min-width: 0; }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-letter input[type="file"] {
        display: block;
        box-sizing: border-box;
        width: 100%;
        min-width: 0;
        max-width: 100%;
    }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-letter input[type="file"]::file-selector-button {
        margin-inline-end: 0;
        margin-block: -.375rem;
    }
    .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-term { align-self: start; }
    .cash-advance-request-modal .modal-footer { justify-content: flex-end; gap: 8px; }
    .cash-advance-request-modal .select2-container { width: 100% !important; }
    .cash-advance-request-modal .select2-container--default .select2-selection--single { min-height: 42px; height: 42px; border-radius: 12px; border-color: #d7e0e9; }
    .cash-advance-request-modal .select2-container--default .select2-selection--single .select2-selection__rendered { padding-left: 12px; line-height: 40px; color: #344054; }
    .cash-advance-request-modal .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px; }
    .cash-advance-request-modal .select2-container--default.select2-container--focus .select2-selection--single,
    .cash-advance-request-modal .select2-container--default.select2-container--open .select2-selection--single { border-color: #9dc0ff; box-shadow: 0 0 0 .18rem rgba(13, 110, 253, .10); }
    .cash-advance-request-modal .select2-dropdown { border-color: #d7e0e9; border-radius: 10px; overflow: hidden; }
    .cash-advance-details-modal .modal-dialog { max-width: 1180px !important; }
    .cash-advance-details-modal .modal-body { padding: 20px 24px 24px; background: #f5f8fc; }
    .cash-advance-details-modal .cash-advance-details-summary,
    .cash-advance-details-modal .cash-advance-details-section {
        margin-bottom: 16px;
        padding: 20px;
        border: 1px solid #e2e9f1;
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 8px 22px rgba(15, 23, 42, .045);
    }
    .cash-advance-details-modal .cash-advance-details-summary { background: linear-gradient(135deg, #f7faff 0%, #fff 70%); }
    .cash-advance-details-modal .cash-advance-details-summary-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 18px; }
    .cash-advance-details-modal .cash-advance-details-summary-title { color: #172338; font-size: 1.05rem; font-weight: 700; }
    .cash-advance-details-modal .cash-advance-details-summary-note { margin-top: 3px; color: #667085; font-size: .875rem; }
    .cash-advance-details-modal .cash-advance-details-status { flex: 0 0 auto; }
    .cash-advance-details-modal .cash-advance-detail-metrics { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
    .cash-advance-details-modal .cash-advance-detail-metric { padding: 14px; border: 1px solid #e2e9f1; border-radius: 14px; background: #fff; }
    .cash-advance-details-modal .cash-advance-detail-metric-label { color: #667085; font-size: .76rem; font-weight: 700; letter-spacing: .025em; text-transform: uppercase; }
    .cash-advance-details-modal .cash-advance-detail-metric-value { margin-top: 5px; color: #172338; font-size: 1.15rem; font-weight: 700; }
    .cash-advance-details-modal .cash-advance-details-section:last-child { margin-bottom: 0; }
    .cash-advance-details-modal .cash-advance-details-section-heading { display: flex; align-items: flex-start; gap: 11px; margin-bottom: 16px; }
    .cash-advance-details-modal .cash-advance-details-section-icon { width: 34px; height: 34px; flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; background: #eef4ff; color: #0d6efd; }
    .cash-advance-details-modal .cash-advance-details-section-heading h6 { margin: 0; color: #172338; font-size: 1rem; font-weight: 700; }
    .cash-advance-details-modal .cash-advance-details-section-heading p { margin: 2px 0 0; color: #667085; font-size: .84rem; }
    .cash-advance-details-modal .cash-advance-detail-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px 24px; }
    .cash-advance-details-modal .cash-advance-detail-item--wide { grid-column: 1 / -1; }
    .cash-advance-details-modal .cash-advance-detail-label { margin-bottom: 4px; color: #667085; font-size: .78rem; }
    .cash-advance-details-modal .cash-advance-detail-value { color: #263449; font-weight: 600; }
    .cash-advance-details-modal .cash-advance-repayment-strip { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; padding: 14px; border: 1px solid #dce7f5; border-radius: 14px; background: #f7faff; }
    .cash-advance-details-modal .cash-advance-repayment-item-label { color: #667085; font-size: .78rem; }
    .cash-advance-details-modal .cash-advance-repayment-item-value { margin-top: 4px; color: #263449; font-weight: 700; }
    .cash-advance-details-modal .cash-advance-details-table-wrap { overflow-x: auto; border: 1px solid #e2e9f1; border-radius: 14px; }
    .cash-advance-details-modal .cash-advance-details-table { min-width: 720px; margin: 0; }
    .cash-advance-details-modal .cash-advance-details-table th { padding: 11px 12px; border-bottom: 1px solid #d7e0e9; background: #f8fafc; color: #172338; font-size: .76rem; font-weight: 800; white-space: nowrap; }
    .cash-advance-details-modal .cash-advance-details-table td { padding: 11px 12px; border-bottom: 1px solid #edf0f4; color: #344054; vertical-align: middle; }
    .cash-advance-details-modal .cash-advance-details-table tr:last-child td { border-bottom: 0; }
    .cash-advance-details-modal .cash-advance-details-empty { margin: 0; padding: 14px; border: 1px dashed #d7e0e9; border-radius: 12px; background: #f8fafc; color: #667085; }
    .cash-advance-details-modal .modal-footer { justify-content: flex-end; gap: 8px; }
    .cash-advance-table-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: .35rem; white-space: nowrap; }
    .cash-advance-table-action { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; padding: 0; border-radius: .4rem; }
    .cash-advance-header-action { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; min-height: 36px; padding: .375rem .75rem; white-space: nowrap; }
    @media (max-width: 575.98px) {
        .cash-advance-request-modal .modal-body { padding: 14px; }
        .cash-advance-request-modal .cash-advance-form-section { padding: 16px; }
        .cash-advance-request-modal .cash-advance-request-details { display: block; }
        .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-amount,
        .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-purpose,
        .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-specify,
        .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-term { margin-bottom: 16px !important; }
        .cash-advance-request-modal .cash-advance-authorization { margin-top: 0; }
        .cash-advance-request-modal .cash-advance-request-details .cash-advance-field-term:last-child { margin-bottom: 0 !important; }
        .cash-advance-details-modal .cash-advance-detail-metrics,
        .cash-advance-details-modal .cash-advance-repayment-strip,
        .cash-advance-details-modal .cash-advance-detail-grid { grid-template-columns: 1fr; }
        .cash-advance-details-modal .cash-advance-details-summary-header { flex-direction: column; }
    }
</style>
@endpush

@section('content')
<div class="page-section employee-filing-page cash-advance-page" id="employeeCashAdvancePage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Cash Advance</h5>
                <small class="text-muted">Submit cash advance requests and monitor deduction status.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" class="form-control form-control-sm table-search" id="cashAdvanceSearch" placeholder="Search cash advance...">
                <button
                    type="button"
                    class="btn btn-primary btn-sm cash-advance-header-action"
                    id="btnOpenCashAdvanceModal"
                    title="Add new cash advance request"
                    aria-label="Add new cash advance request"
                    @disabled(!$canFileCashAdvance || !$employeeCashAdvanceFilingOpen)
                >
                    <i class="fas fa-plus" aria-hidden="true"></i>
                    <span>Add New</span>
                </button>
            </div>
        </div>
        @unless($canFileCashAdvance)
            <div class="alert alert-warning rounded-0 mb-0">
                Only regular employees can file a cash advance request. Please coordinate with HR/Admin if your employee status needs updating.
            </div>
        @endunless
        @if(!$employeeCashAdvanceFilingOpen)
            <div class="alert alert-warning rounded-0 mb-0" role="status">
                Cash Advance filing is currently closed. You cannot submit a new request right now. Please check back later or contact HR/Admin. You can still view your existing requests here.
            </div>
        @elseif($cashAdvanceApprovalGateStatus === 'closed')
            <div class="alert alert-info rounded-0 mb-0" role="status">
                The approval queue is currently closed. Priority purposes may proceed to approvers; other new requests can still be submitted but will be held until the queue reopens.
            </div>
        @endif
        <div class="card-body">
            <div class="employee-filing-filters cash-advance-filter-panel">
                <div class="cash-advance-filter">
                    <label class="form-label" for="cashAdvanceStatus">Status</label>
                    <select class="form-select" id="cashAdvanceStatus">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="ongoing">Ongoing Deduction</option>
                        <option value="fully_paid">Fully Paid</option>
                        <option value="rejected">Disapproved</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
            </div>

            <div class="cash-advance-table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="cashAdvanceTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>No.</th>
                                    <th>Requested</th>
                                    <th>Approved</th>
                                    <th>Paid</th>
                                    <th>Balance</th>
                                    <th>Requested At</th>
                                    <th>Authorized</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="cashAdvanceTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal cash-advance-request-modal" id="cashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog cash-advance-request-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="cashAdvanceForm">
            @csrf
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-cash-stack"></i></div>
                    <div>
                         <h5 class="modal-title fw-semibold">New Cash Advance Request</h5>
                         <small>Complete the request details and authorization.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="cash-advance-form-section cash-advance-request-details">
                    <div class="cash-advance-section-heading">
                        <div class="cash-advance-section-icon"><i class="bi bi-wallet2"></i></div>
                        <div><h6>Request details</h6><p>Tell us how much you need and how the request should be recorded.</p></div>
                    </div>
                <div class="mb-3 cash-advance-field-amount">
                    <label class="form-label" for="requestedAmount">Requested amount</label>
                    <div class="input-group cash-advance-amount-wrap"><span class="input-group-text">PHP</span><input type="number" min="1" step="0.01" class="form-control" name="requested_amount" id="requestedAmount" placeholder="0.00" required></div>
                    <div class="cash-advance-file-note">Enter the total amount you are requesting.</div>
                </div>
                <div class="mb-3 cash-advance-field-purpose">
                    <label class="form-label" for="purposeId">Purpose</label>
                    <select class="form-select js-cash-advance-select2" name="purpose_id" id="purposeId" required>
                        <option value="">Select a purpose</option>
                        @foreach($cashAdvancePurposes as $purpose)
                            <option value="{{ $purpose->id }}" data-requires-specify="{{ $purpose->requires_specify ? '1' : '0' }}">{{ $purpose->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3 cash-advance-field-specify" id="purposeSpecifyGroup" hidden aria-hidden="true">
                    <label class="form-label" for="purposeSpecify">Purpose details <span class="text-muted">(required when configured)</span></label>
                    <textarea class="form-control" name="purpose_specify" id="purposeSpecify" rows="3" maxlength="4000" placeholder="Add the details for this purpose" disabled></textarea>
                </div>
                <div class="mb-3 cash-advance-field-letter">
                    <label class="form-label" for="cashAdvanceLetter">Cash Advance Letter <span class="text-danger">*</span></label>
                    <input type="file" class="form-control" name="cash_advance_letter" id="cashAdvanceLetter" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
                    <div class="cash-advance-file-note">Required. Accepted formats: PDF, JPG, JPEG, PNG. Maximum file size: 10 MB.</div>
                </div>
                 <div class="mb-3 cash-advance-field-term">
                     <label class="form-label" for="payableTermMonths">Payable term</label>
                     <select class="form-select js-cash-advance-select2" name="payable_term_months" id="payableTermMonths" required>
                        <option value="">Loading available terms...</option>
                     </select>
                     <div class="cash-advance-file-note" id="payableTermMessage">Maximum term is limited to the remaining eligible payroll months of the current year.</div>
                 </div>
                 <div class="cash-advance-authorization">
                     <div class="form-check">
                         <input class="form-check-input" type="checkbox" name="authorization_confirmed" value="1" id="cashAdvanceAuthorization" required>
                         <label class="form-check-label" for="cashAdvanceAuthorization">I authorize the deduction of this cash advance from my salary based on the approved amortization schedule.</label>
                     </div>
                 </div>
                 </div>
                 <div class="cash-advance-form-section">
                     <div class="cash-advance-section-heading">
                         <div class="cash-advance-section-icon"><i class="bi bi-person-check"></i></div>
                         <div><h6>Approval routing</h6><p>Your Branch and Department approver is resolved automatically by the server.</p></div>
                     </div>
                 <div class="mb-3">
                     <label class="form-label">Configured approver</label>
                    <input type="hidden" name="department_approver_employee_id" id="cashAdvanceDepartmentApprover">
                    <input type="hidden" id="cashAdvanceEmployee" value="{{ auth()->user()?->employee_id }}">
                    <input type="hidden" id="cashAdvanceRequestDate" value="{{ now()->toDateString() }}">
                     <div class="cash-advance-approver department-approver-preview" data-department-approver data-department-approver-type="cash_advance" data-employee-selector="#cashAdvanceEmployee" data-from-selector="#cashAdvanceRequestDate" data-to-selector="#cashAdvanceRequestDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                         <div class="small text-muted" data-approver-mode></div><div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
                     </div>
                  </div>
                 </div>
             </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
                <button type="submit" class="btn btn-primary" id="btnSubmitCashAdvance"><i class="bi bi-send me-1"></i> Submit</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade employee-filing-modal cash-advance-details-modal" id="cashAdvanceDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold">Cash Advance Details</h5>
                        <small>Review the request, balance, and deduction history.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="cashAdvanceDetailsBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="additionalDeductionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="additionalDeductionForm">
            @csrf
            <input type="hidden" id="additionalChargeId">
            <div class="modal-header"><div class="filing-modal-title"><div class="filing-modal-title-icon"><i class="bi bi-plus-circle"></i></div><div><h5 class="modal-title fw-semibold">Request Additional Recurring Deduction</h5><small>Submit an adjustment to the recurring deduction.</small></div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="alert alert-info small">This request modifies the amount added to future scheduled installments. It does not create a second schedule.</div>
                <div class="filing-form-section">
                    <div class="filing-section-title">Adjustment Details</div>
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label fw-semibold">Requested Amount</label><input type="number" min="0.01" step="0.01" class="form-control" name="requested_amount" id="additionalRequestedAmount" required></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Effective Cut-off</label><select class="form-select" name="requested_effective_cutoff" id="additionalEffectiveCutoff" required><option value="">Select an available Cut-off</option></select></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Current Balance</label><div class="form-control-plaintext fw-semibold" id="additionalBalance"></div></div>
                    <div class="col-12"><label class="form-label fw-semibold">Reason</label><textarea class="form-control" name="employee_reason" id="additionalEmployeeReason" rows="3" required></textarea></div>
                    <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="authorization_confirmed" value="1" id="additionalAuthorization" required><label class="form-check-label" for="additionalAuthorization">I authorize this additional recurring salary deduction.</label></div>
                </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button><button type="submit" class="btn btn-primary" id="btnSubmitAdditionalDeduction"><i class="bi bi-send me-1"></i> Submit</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        create: @json(route('employee_page.filling.cash_advance.create')),
        list: @json(route('employee_page.filling.cash_advance.list')),
        store: @json(route('employee_page.filling.cash_advance.store')),
        termOptions: @json(route('employee_page.filling.cash_advance.term_options')),
        show: @json(route('employee_page.filling.cash_advance.show', ['id' => '__ID__']))
        ,employees: @json(route('employee_page.filling.cash_advance.employees'))
        ,print: @json(route('employee_page.filling.cash_advance.print', ['id' => '__ID__']))
        ,additionalDeduction: @json(route('employee_page.filling.cash_advance.additional_deduction', ['id' => '__ID__']))
        ,additionalDeductionCutoffs: @json(route('employee_page.filling.cash_advance.additional_deduction_cutoffs', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    canFileCashAdvance: @json($canFileCashAdvance),
    employeeFilingStatus: @json($cashAdvanceEmployeeFilingStatus),
    cashAdvanceApprovalGateStatus: @json($cashAdvanceApprovalGateStatus),
    employeeCashAdvanceFilingOpen: @json($employeeCashAdvanceFilingOpen),
    canPrint: @json(auth()->user()?->can('employee cash advance print') ?? false)
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/cash_advance/cash_advance.js') }}?v={{ filemtime(public_path('js/employee_page/filling/cash_advance/cash_advance.js')) }}"></script>
@endpush
