@extends('layouts.app')

@section('title', 'Cash Advance')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page" id="employeeCashAdvancePage">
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
                    class="btn btn-primary btn-sm"
                    id="btnOpenCashAdvanceModal"
                    data-bs-toggle="modal"
                    data-bs-target="#cashAdvanceModal"
                    @disabled(!$canFileCashAdvance)
                >
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
            </div>
        </div>
        @unless($canFileCashAdvance)
            <div class="alert alert-warning rounded-0 mb-0">
                Only regular employees can file a cash advance request. Please coordinate with HR/Admin if your employee status needs updating.
            </div>
        @endunless
        @if($cashAdvanceFilingStatus === 'closed')
            <div class="alert alert-info rounded-0 mb-0">
                Cash Advance filing is currently closed. Priority purposes may proceed; other requests can still be filed but will be held until filing reopens.
            </div>
        @endif
        <div class="card-body">
            <div class="employee-filing-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                    <label class="form-label fw-semibold mb-1">Status</label>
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
            </div>

            <div class="table-responsive">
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
    </div>
</div>

<div class="modal fade employee-filing-modal" id="cashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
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
                <div class="filing-form-section">
                    <div class="filing-section-title">Request Details</div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Requested Amount</label>
                    <input type="number" min="1" step="0.01" class="form-control" name="requested_amount" id="requestedAmount" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Purpose</label>
                    <select class="form-select" name="purpose_id" id="purposeId" required>
                        <option value="">Select a purpose</option>
                        @foreach($cashAdvancePurposes as $purpose)
                            <option value="{{ $purpose->id }}" data-requires-specify="{{ $purpose->requires_specify ? '1' : '0' }}">{{ $purpose->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3" id="purposeSpecifyGroup" hidden aria-hidden="true">
                    <label class="form-label fw-semibold">Specify <span class="text-muted">(required when configured)</span></label>
                    <textarea class="form-control" name="purpose_specify" id="purposeSpecify" rows="3" maxlength="4000" disabled></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Payable Term</label>
                    <select class="form-select" name="payable_term_months" id="payableTermMonths" required>
                        <option value="">Select a term</option>
                        @for($months = 4; $months <= 24; $months++)
                            <option value="{{ $months }}">{{ $months }} month{{ $months === 1 ? '' : 's' }}</option>
                        @endfor
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Approved By</label>
                    <div class="form-control-plaintext text-muted">The configured Branch and Department Approver is resolved by the server.</div>
                    <input type="hidden" name="department_approver_employee_id" id="cashAdvanceDepartmentApprover">
                    <input type="hidden" id="cashAdvanceEmployee" value="{{ auth()->user()?->employee_id }}">
                    <input type="hidden" id="cashAdvanceRequestDate" value="{{ now()->toDateString() }}">
                    <div class="department-approver-preview" data-department-approver data-department-approver-type="cash_advance" data-employee-selector="#cashAdvanceEmployee" data-from-selector="#cashAdvanceRequestDate" data-to-selector="#cashAdvanceRequestDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                        <div class="small text-muted" data-approver-mode></div><div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Employee Signature Image <span class="text-muted">(optional)</span></label>
                    <input type="file" class="form-control" name="employee_signature" accept=".jpg,.jpeg,.png">
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" value="1" id="authorizeDeduction" name="authorized_for_deduction" required>
                    <label class="form-check-label" for="authorizeDeduction">
                        I authorize the deduction of this cash advance from my salary based on the approved amortization schedule.
                    </label>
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

<div class="modal fade employee-filing-modal" id="cashAdvanceDetailsModal" tabindex="-1" aria-hidden="true">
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
        list: @json(route('employee_page.filling.cash_advance.list')),
        store: @json(route('employee_page.filling.cash_advance.store')),
        show: @json(route('employee_page.filling.cash_advance.show', ['id' => '__ID__']))
        ,employees: @json(route('employee_page.filling.cash_advance.employees'))
        ,print: @json(route('employee_page.filling.cash_advance.print', ['id' => '__ID__']))
        ,additionalDeduction: @json(route('employee_page.filling.cash_advance.additional_deduction', ['id' => '__ID__']))
        ,additionalDeductionCutoffs: @json(route('employee_page.filling.cash_advance.additional_deduction_cutoffs', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    canFileCashAdvance: @json($canFileCashAdvance),
    cashAdvanceFilingStatus: @json($cashAdvanceFilingStatus),
    canPrint: @json(auth()->user()?->can('employee cash advance print') ?? false)
};
</script>
<script src="{{ asset('js/employee_page/filling/cash_advance/cash_advance.js') }}?v={{ filemtime(public_path('js/employee_page/filling/cash_advance/cash_advance.js')) }}"></script>
@endpush
