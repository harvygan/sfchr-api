@extends('layouts.app')

@section('title', 'Employee Account Charges')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
@endpush

@section('content')
<div class="page-section transaction-dtr-pagination-page" id="employeeAccountChargesPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Employee Account Charges / Payables</h5>
                <small class="text-muted">Review schedules, payroll deductions, balances, and audit history.</small>
            </div>
            <input type="text" class="form-control form-control-sm" id="accountChargesSearch" placeholder="Search..." style="max-width:280px;">
        </div>
        <div class="card-body">
            <div class="row g-3 align-items-end mb-3">
                <div class="col-md-2">
                    <label class="form-label fw-semibold mb-1">Date From</label>
                    <input type="date" class="form-control" id="accountChargeDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold mb-1">Date To</label>
                    <input type="date" class="form-control" id="accountChargeDateTo" value="{{ now()->format('Y-m-d') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Source Type</label>
                    <select class="form-select" id="accountChargeSource">
                        <option value="all">All</option>
                        <option value="cash_advance">Cash Advance</option>
                        <option value="loan">Loan</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select class="form-select" id="accountChargeStatus">
                        <option value="all">All</option>
                        <option value="approved">Approved</option>
                        <option value="active">Active</option>
                        <option value="ongoing">Ongoing</option>
                        <option value="fully_paid">Fully Paid</option>
                        <option value="rejected">Disapproved</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
            </div>
            <div class="table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle dtr-data-table" id="accountChargesTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Employee</th>
                            <th>Source</th>
                            <th>Deduction</th>
                            <th>Approved</th>
                            <th>Paid</th>
                            <th>Balance</th>
                            <th>Per Payroll</th>
                            <th>Start</th>
                            <th>End</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="accountChargesTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="accountChargeDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Account Charge Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="accountChargeDetailsBody"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('transaction.employee_account_charges.list')),
        show: @json(route('transaction.employee_account_charges.show', ['id' => '__ID__'])),
        showLoan: @json(route('transaction.employee_account_charges.show_loan', ['id' => '__ID__']))
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/employee_account_charges.js') }}?v={{ filemtime(public_path('js/transaction/employee_account_charges.js')) }}"></script>
@endpush
