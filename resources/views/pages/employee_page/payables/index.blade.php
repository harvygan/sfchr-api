@extends('layouts.app')

@section('title', 'Payables')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="page-section" id="employeePayablesPage">
    <div class="row g-3 mb-3" id="payablesSummary">
        <div class="col-md"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Loan</small><h5 id="sumLoan">0.00</h5></div></div></div>
        <div class="col-md"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Cash Advance</small><h5 id="sumCashAdvance">0.00</h5></div></div></div>
        <div class="col-md"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Total Payable</small><h5 id="sumTotalPayable">0.00</h5></div></div></div>
        <div class="col-md"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Total Paid</small><h5 id="sumPaid">0.00</h5></div></div></div>
        <div class="col-md"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Remaining Balance</small><h5 id="sumBalance">0.00</h5></div></div></div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Employee Payables</h5>
                <small class="text-muted">View active and completed account charges.</small>
            </div>
            <input type="text" class="form-control form-control-sm" id="payablesSearch" placeholder="Search payables..." style="max-width:280px;">
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="payablesTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Type</th>
                            <th>Deduction</th>
                            <th>Approved</th>
                            <th>Paid</th>
                            <th>Balance</th>
                            <th>Per Payroll</th>
                            <th>Retention</th>
                            <th>Next Deduction</th>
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

<div class="modal fade" id="payableDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Payable Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="payableDetailsBody"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('employee_page.payables.list')),
        show: @json(route('employee_page.payables.show', ['id' => '__ID__'])),
        showLoan: @json(route('employee_page.payables.show_loan', ['id' => '__ID__']))
    }
};
</script>
<script src="{{ asset('js/employee_page/payables/payables.js') }}"></script>
@endpush
