@extends('layouts.app')

@section('title', 'Cash Advance')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="page-section" id="employeeCashAdvancePage">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Cash Advance</h5>
                <small class="text-muted">Submit cash advance requests and monitor deduction status.</small>
            </div>
            <button
                type="button"
                class="btn btn-primary btn-sm"
                id="btnOpenCashAdvanceModal"
                data-bs-toggle="modal"
                data-bs-target="#cashAdvanceModal"
                @disabled(!$canFileCashAdvance)
            >
                <i class="bi bi-plus-lg"></i> New Request
            </button>
        </div>
        @unless($canFileCashAdvance)
            <div class="alert alert-warning rounded-0 mb-0">
                Only regular employees can file a cash advance request. Please coordinate with HR/Admin if your employee status needs updating.
            </div>
        @endunless
        <div class="card-body">
            <div class="row g-3 align-items-end mb-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select class="form-select" id="cashAdvanceStatus">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="ongoing">Ongoing Deduction</option>
                        <option value="fully_paid">Fully Paid</option>
                        <option value="rejected">Rejected</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold mb-1">Search</label>
                    <input type="text" class="form-control" id="cashAdvanceSearch" placeholder="Search request...">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="cashAdvanceTable">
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

<div class="modal fade" id="cashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="cashAdvanceForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">New Cash Advance Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Requested Amount</label>
                    <input type="number" min="1" step="0.01" class="form-control" name="requested_amount" id="requestedAmount" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Purpose / Reason</label>
                    <textarea class="form-control" name="purpose" id="purpose" rows="4" required></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Preferred Terms</label>
                    <input type="text" class="form-control" name="preferred_terms" id="preferredTerms" placeholder="Example: deduct every payroll for 3 months">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Approved By</label>
                    <div class="form-control-plaintext text-muted">The Department Head, Substitute, or approved fallback Department Head is resolved by the server.</div>
                    <input type="hidden" name="department_approver_employee_id" id="cashAdvanceDepartmentApprover">
                    <input type="hidden" id="cashAdvanceEmployee" value="{{ auth()->user()?->employee_id }}">
                    <input type="hidden" id="cashAdvanceRequestDate" value="{{ now()->toDateString() }}">
                    <div class="department-approver-preview" data-department-approver data-department-approver-type="cash_advance" data-employee-selector="#cashAdvanceEmployee" data-from-selector="#cashAdvanceRequestDate" data-to-selector="#cashAdvanceRequestDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                        <div class="small text-muted" data-approver-mode></div><div class="form-control-plaintext" data-approver-display>Resolving Department approver…</div><select class="form-select" data-approver-fallback style="display:none"></select>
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
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" id="btnSubmitCashAdvance">Submit Request</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="cashAdvanceDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Cash Advance Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="cashAdvanceDetailsBody"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="additionalDeductionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="additionalDeductionForm">
            @csrf
            <input type="hidden" id="additionalChargeId">
            <div class="modal-header"><h5 class="modal-title fw-semibold">Request Additional Recurring Deduction</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="alert alert-info small">This request modifies the amount added to future scheduled installments. It does not create a second schedule.</div>
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label fw-semibold">Requested Amount</label><input type="number" min="0.01" step="0.01" class="form-control" name="requested_amount" id="additionalRequestedAmount" required></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Effective Date</label><input type="date" class="form-control" name="requested_effective_date" id="additionalEffectiveDate" required></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Current Balance</label><div class="form-control-plaintext fw-semibold" id="additionalBalance"></div></div>
                    <div class="col-12"><label class="form-label fw-semibold">Reason</label><textarea class="form-control" name="employee_reason" id="additionalEmployeeReason" rows="3" required></textarea></div>
                    <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="authorization_confirmed" value="1" id="additionalAuthorization" required><label class="form-check-label" for="additionalAuthorization">I authorize this additional recurring salary deduction.</label></div>
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary" id="btnSubmitAdditionalDeduction">Submit Request</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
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
    },
    csrfToken: @json(csrf_token()),
    canFileCashAdvance: @json($canFileCashAdvance),
    canPrint: @json(auth()->user()?->can('employee cash advance print') ?? false)
};
</script>
<script src="{{ asset('js/employee_page/filling/cash_advance/cash_advance.js') }}"></script>
@endpush
