@extends('layouts.app')

@section('title', 'Cash Advance Management')

@push('styles')
<style>
    #adminCashAdvanceSearch{
        width:280px;
        min-width:280px;
    }

    #additionalRequestSearch{
        width:240px;
        min-width:200px;
    }

    .cash-advance-page-toolbar{
        display:flex;
        align-items:center;
        justify-content:flex-end;
        gap:.5rem;
        flex-wrap:wrap;
    }

    .cash-advance-page-toolbar .form-control{
        height:38px;
    }

    /* app.css makes every card in a page-section flexible. The shared page
       header must size to its contents so it cannot create a blank band. */
    #cashAdvancePageHeader{
        flex: 0 0 auto;
    }

    .admin-cash-advance-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:14px;
        margin-bottom:14px;
    }

    .admin-cash-advance-filters .form-select,
    .admin-cash-advance-filters .form-control{
        height:38px;
    }

    .admin-cash-advance-filters .select2-container .select2-selection--single{
        height:38px !important;
        border:1px solid #dee2e6 !important;
        border-radius:8px !important;
        display:flex !important;
        align-items:center !important;
        background:#fff !important;
    }

    .admin-cash-advance-filters .select2-container--default .select2-selection--single .select2-selection__rendered{
        line-height:36px !important;
        padding-left:12px !important;
        padding-right:32px !important;
    }

    .admin-cash-advance-filters .select2-container--default .select2-selection--single .select2-selection__arrow{
        height:36px !important;
        right:8px !important;
    }

    @media (max-width: 575.98px){
        #adminCashAdvanceSearch{
            width:100%;
            min-width:0;
        }
        #additionalRequestSearch{
            width:100%;
            min-width:0;
        }
        .cash-advance-page-toolbar{
            width:100%;
            justify-content:flex-start;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="cashAdvanceAdminPage">
    <div class="card border-0 shadow-sm mb-3" id="cashAdvancePageHeader">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold" id="cashAdvancePageTitle" tabindex="-1">Cash Advance Management</h5>
                <small class="text-muted" id="cashAdvancePageSubtitle">Review employee requests and configure amortization before approval.</small>
            </div>
            <div class="cash-advance-page-toolbar" id="cashAdvanceMainToolbar">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="cashAdvanceViewToggle" aria-controls="cashAdvanceManagementView additionalDeductionRequestsView" aria-expanded="false" aria-pressed="false" aria-label="Show additional deduction requests">
                    <i class="fas fa-list me-1" aria-hidden="true"></i><span id="cashAdvanceViewToggleLabel">Additional Deduction Requests</span>
                    <span class="badge bg-warning text-dark ms-1" id="cashAdvancePendingBadge">0</span>
                </button>
                <span id="cashAdvanceMainOnlyControls" class="cash-advance-page-toolbar gap-2">
                    @can('cash advance print settings manage')<button type="button" class="btn btn-outline-primary btn-sm" id="btnValePrintSettings">Print Settings</button>@endcan
                    <input type="text" class="form-control form-control-sm table-search" id="adminCashAdvanceSearch" placeholder="Search cash advances..." aria-label="Search cash advances">
                </span>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm" id="cashAdvanceManagementView">
        <div class="card-body">
            <div class="admin-cash-advance-filters" id="cashAdvanceMainFilters">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select class="form-select" id="adminCashAdvanceStatus">
                        <option value="">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="ongoing">Ongoing</option>
                        <option value="fully_paid">Fully Paid</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Requested From</label>
                    <input type="date" class="form-control" id="adminCashAdvanceDateFrom">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">To</label>
                    <input type="date" class="form-control" id="adminCashAdvanceDateTo">
                </div>
            </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="adminCashAdvanceTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>No.</th>
                            <th>Employee</th>
                            <th>Requested</th>
                            <th>Approved</th>
                            <th>Balance</th>
                            <th>Authorized</th>
                            <th>Requested At</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="card border-0 shadow-sm d-none" id="additionalDeductionRequestsView" aria-hidden="true">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2" id="additionalDeductionToolbar">
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <label class="form-label mb-0 fw-semibold" for="additionalRequestStatus">Status</label>
                <select class="form-select form-select-sm" id="additionalRequestStatus" style="width:140px"><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="all">All</option></select>
                <span class="badge bg-warning text-dark" id="additionalRequestCount">0 pending</span>
            </div>
            <input type="text" class="form-control form-control-sm table-search" id="additionalRequestSearch" placeholder="Search requests..." aria-label="Search additional deduction requests">
        </div>
        <div class="card-body"><div class="table-responsive"><table class="table table-hover align-middle w-100" id="additionalDeductionRequestTable"><thead class="table-light"><tr><th>No.</th><th>Request</th><th>Employee</th><th>Cash Advance</th><th>Charge</th><th>Approved CA</th><th>Balance</th><th>Base</th><th>Current Additional</th><th>Requested</th><th>Effective Date</th><th>Status</th><th>Request Date</th><th>Action</th></tr></thead><tbody></tbody></table></div></div>
    </div>
</div>

<div class="modal fade" id="approveCashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="approveCashAdvanceForm">
            @csrf
            <input type="hidden" id="approveCashAdvanceId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Approve Cash Advance</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info" id="approveCashAdvanceInfo"></div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Approved Amount</label>
                        <input type="number" min="1" step="0.01" class="form-control" id="approvedAmount" name="approved_amount" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Amortization Basis</label>
                        <select class="form-select" id="amortizationBasis" name="amortization_basis" required>
                            <option value="deduction_amount">Deduction amount per payroll</option>
                            <option value="number_of_payments">Number of payments</option>
                        </select>
                    </div>
                    <div class="col-md-4" id="deductionPerPayrollGroup">
                        <label class="form-label fw-semibold">Base Deduction Per Payroll</label>
                        <input type="number" min="0.01" step="0.01" class="form-control" id="deductionPerPayroll" name="deduction_per_payroll">
                    </div>
                    <div class="col-md-4" id="numberOfPaymentsGroup">
                        <label class="form-label fw-semibold">Planned Number of Payments</label>
                        <input type="number" min="1" step="1" class="form-control" id="numberOfPayments" name="number_of_payments">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Deduction Frequency</label>
                        <select class="form-select" id="deductionFrequency" name="deduction_frequency" required>
                            <option value="semi_monthly">Every Payroll — 15th and Month-End</option>
                            <option value="monthly_month_end">Monthly — Month-End Only</option>
                        </select>
                        <input type="hidden" id="deductionIntervalDays" name="deduction_interval_days" value="15">
                        <small class="text-muted">Every Payroll deducts during both the 15th and month-end payrolls. Monthly deducts only during the month-end payroll.</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Start Deduction Date</label>
                        <input type="date" class="form-control" id="startDeductionDate" name="start_deduction_date" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Deduction Type</label>
                        <select class="form-select" id="cashAdvanceDeductionId" name="deduction_id"></select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Remarks</label>
                        <textarea class="form-control" id="approvalRemarks" name="remarks" rows="3"></textarea>
                    </div>
                </div>
                <div class="alert alert-light border small mt-3" id="amortizationPreview">Cash advance deductions are optional. The entire due amount is skipped when projected take-home would be ₱500.00 or less, or when the run has no earnings; skipped amounts carry forward.</div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Approve</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="rejectCashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="rejectCashAdvanceForm">
            @csrf
            <input type="hidden" id="rejectCashAdvanceId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Disapprove Cash Advance</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold">Disapproval Reason</label>
                <textarea class="form-control" id="rejectedReason" name="rejected_reason" rows="4" required></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger">Disapprove</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="adminCashAdvanceDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Cash Advance Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="adminCashAdvanceDetailsBody"></div>
        </div>
    </div>
</div>
<div class="modal fade" id="reviewAdditionalDeductionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><form class="modal-content" id="reviewAdditionalDeductionForm"><div class="modal-header"><h5 class="modal-title">Review Additional Deduction Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" id="reviewAdditionalId"><div class="alert alert-light border" id="reviewAdditionalInfo"></div><div class="row g-3"><div class="col-md-4"><label class="form-label">Approved Amount</label><input type="number" min="0.01" step="0.01" class="form-control" id="reviewAdditionalAmount" name="approved_amount" required></div><div class="col-md-4"><label class="form-label">Approved Effective Date</label><input type="date" class="form-control" id="reviewAdditionalDate" name="approved_effective_date" required></div><div class="col-12"><label class="form-label">Reviewer Remarks</label><textarea class="form-control" id="reviewAdditionalRemarks" name="reviewer_remarks" rows="3"></textarea></div></div></div><div class="modal-footer"><button type="submit" class="btn btn-success">Approve</button><button type="button" class="btn btn-outline-danger" id="btnRejectAdditional">Reject</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div></form></div></div>
<div class="modal fade" id="rejectAdditionalDeductionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="rejectAdditionalDeductionForm"><div class="modal-header"><h5 class="modal-title">Reject Additional Deduction</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" id="rejectAdditionalId"><label class="form-label">Rejection Reason</label><textarea class="form-control" name="rejection_reason" required rows="4"></textarea></div><div class="modal-footer"><button type="submit" class="btn btn-danger">Reject</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div></form></div></div>
@include('pages.partials.cash_advance.print_settings_modal')
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('transaction.cash_advance.list')),
        show: @json(route('transaction.cash_advance.show', ['id' => '__ID__'])),
        approve: @json(route('transaction.cash_advance.approve', ['id' => '__ID__'])),
        reject: @json(route('transaction.cash_advance.reject', ['id' => '__ID__'])),
        deductions: @json(route('transaction.cash_advance.deductions')),
        print: @json(route('transaction.cash_advance.print', ['id' => '__ID__'])),
        printSettings: @json(route('transaction.cash_advance.print_settings')),
        savePrintSettings: @json(route('transaction.cash_advance.print_settings.save'))
        ,additionalRequests: @json(route('transaction.cash_advance.additional_deduction_requests'))
        ,additionalApprove: @json(route('transaction.cash_advance.additional_deduction_approve', ['id' => '__ID__']))
        ,additionalReject: @json(route('transaction.cash_advance.additional_deduction_reject', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        approve: @json(auth()->user()?->can('transaction cash advance approve')),
        reject: @json(auth()->user()?->can('transaction cash advance reject')),
        print: @json(auth()->user()?->can('cash advance print')),
        managePrintSettings: @json(auth()->user()?->can('cash advance print settings manage'))
        ,additionalApprove: @json(auth()->user()?->can('transaction cash advance additional deduction approve'))
        ,additionalReject: @json(auth()->user()?->can('transaction cash advance additional deduction reject'))
    }
};
</script>
<script src="{{ asset('js/transaction/cash_advance.js') }}"></script>
<script>window.cashAdvancePrintConfig=window.pageConfig;</script>
<script src="{{ asset('js/cash_advance/cash_advance_print.js') }}"></script>
@endpush
