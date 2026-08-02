@extends('layouts.app')

@section('title', 'Cash Advance Management')

@push('styles')
<style>
    #adminCashAdvanceSearch{
        width:280px;
        min-width:280px;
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
    }
</style>
@endpush

@section('content')
<div class="page-section" id="cashAdvanceAdminPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Cash Advance Management</h5>
                <small class="text-muted">Review employee requests and configure amortization before approval.</small>
            </div>
            <div class="d-flex gap-2">@can('cash advance print settings manage')<button class="btn btn-outline-primary btn-sm" id="btnValePrintSettings">Print Settings</button>@endcan<input type="text" class="form-control form-control-sm table-search" id="adminCashAdvanceSearch" placeholder="Search cash advances..."></div>
        </div>
        <div class="card-body">
            <div class="admin-cash-advance-filters">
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
                        <label class="form-label fw-semibold">Deduction Per Payroll</label>
                        <input type="number" min="1" step="0.01" class="form-control" id="deductionPerPayroll" name="deduction_per_payroll" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Number of Payments</label>
                        <input type="number" min="1" step="1" class="form-control" id="numberOfPayments" name="number_of_payments" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Start Month</label>
                        <select class="form-select" id="startMonth" name="start_month" required>
                            @foreach(range(1, 12) as $month)
                                <option value="{{ $month }}">{{ DateTime::createFromFormat('!m', (string) $month)->format('F') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Start Year</label>
                        <input type="number" min="2000" max="2100" class="form-control" id="startYear" name="start_year" value="{{ now()->year }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Start Payroll Period</label>
                        <select class="form-select" id="startPayPeriod" name="start_pay_period" required>
                            <option value="1">15th</option>
                            <option value="2">30th</option>
                        </select>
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
                <div class="small text-muted mt-3" id="amortizationPreview"></div>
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
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        approve: @json(auth()->user()?->can('transaction cash advance approve')),
        reject: @json(auth()->user()?->can('transaction cash advance reject')),
        print: @json(auth()->user()?->can('cash advance print')),
        managePrintSettings: @json(auth()->user()?->can('cash advance print settings manage'))
    }
};
</script>
<script src="{{ asset('js/transaction/cash_advance.js') }}"></script>
<script>window.cashAdvancePrintConfig=window.pageConfig;</script>
<script src="{{ asset('js/cash_advance/cash_advance_print.js') }}"></script>
@endpush
