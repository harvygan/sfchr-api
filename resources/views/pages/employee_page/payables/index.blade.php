@extends('layouts.app')

@section('title', 'Payables')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<style>
    #payablesSearch{
        width:280px !important;
    }

    .payables-summary-card{
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        background:linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
        box-shadow:0 10px 26px rgba(15,23,42,.08);
        overflow:hidden;
    }

    .payables-summary-card .card-body{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:10px;
        padding:10px 12px;
    }

    .payables-summary-label{
        display:block;
        color:#64748b;
        font-size:.7rem;
        font-weight:700;
        letter-spacing:.04em;
        text-transform:uppercase;
        margin-bottom:3px;
    }

    .payables-summary-value{
        margin:0;
        font-size:1.05rem;
        font-weight:800;
        color:#0f172a;
        line-height:1.1;
    }

    .payables-summary-icon{
        width:32px;
        height:32px;
        border-radius:10px;
        display:grid;
        place-items:center;
        font-size:.85rem;
        color:#1d4ed8;
        background:rgba(37,99,235,.12);
        flex:0 0 auto;
    }

    .payables-summary-card.is-loan .payables-summary-icon{
        color:#7c3aed;
        background:rgba(124,58,237,.12);
    }

    .payables-summary-card.is-cash .payables-summary-icon{
        color:#0f766e;
        background:rgba(13,148,136,.12);
    }

    .payables-summary-card.is-total .payables-summary-icon{
        color:#c2410c;
        background:rgba(249,115,22,.12);
    }

    .payables-summary-card.is-paid .payables-summary-icon{
        color:#15803d;
        background:rgba(34,197,94,.12);
    }

    .payables-summary-card.is-balance .payables-summary-icon{
        color:#be123c;
        background:rgba(244,63,94,.12);
    }

    .employee-payables-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:14px;
        margin-bottom:14px;
    }

    .employee-payables-filter-row{
        display:grid;
        grid-template-columns:repeat(4, minmax(0, 230px));
        gap:10px;
        align-items:end;
        justify-content:start;
    }

    .employee-payables-filters .form-select{
        height:38px;
    }

    #payablesTable{
        width:100% !important;
        margin:0 !important;
    }

    #payablesTable th,
    #payablesTable td{
        white-space:nowrap;
        vertical-align:middle;
        font-size:.92rem;
    }

    #payablesTable tbody td:nth-child(2){
        white-space:normal;
        min-width:220px;
    }

    #payablesTable tbody td:nth-child(8),
    #payablesTable tbody td:nth-child(9){
        text-align:center;
    }

    .payable-detail-stat{
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        background:linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        padding:14px 16px;
        height:100%;
    }

    .payable-detail-stat .label{
        color:#64748b;
        font-size:.78rem;
        font-weight:700;
        text-transform:uppercase;
        letter-spacing:.04em;
        margin-bottom:6px;
    }

    .payable-detail-stat .value{
        font-size:1.05rem;
        font-weight:800;
        color:#0f172a;
    }

    .payable-detail-table{
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        background:#fff;
        padding:14px;
        margin-top:16px;
    }

    .payable-detail-table h6{
        margin-bottom:12px;
    }

    .payables-overview-header {
        display:flex;
        align-items:flex-end;
        justify-content:space-between;
        gap:16px;
        margin:0 0 10px;
    }

    .payables-overview-header h6 {
        margin:0;
        color:#172338;
        font-size:1rem;
        font-weight:700;
    }

    .payables-overview-header small {
        color:#667085;
    }

    .payables-page-header {
        padding:18px 20px 16px;
        border:1px solid rgba(15,23,42,.08);
        border-radius:16px;
        background:#fff;
        box-shadow:0 8px 24px rgba(15,23,42,.06);
    }

    .payables-page-header h5 {
        margin:0;
        color:#172338;
        font-size:1.3rem;
        font-weight:700;
    }

    .payables-page-header p {
        margin:4px 0 0;
        color:#667085;
    }

    .payables-summary-grid {
        margin-top:14px;
    }

    .payables-summary-grid .payables-summary-card {
        height:100%;
    }

    .payables-list-card {
        overflow:hidden;
        border:1px solid rgba(15,23,42,.08) !important;
        border-radius:16px !important;
        box-shadow:0 8px 24px rgba(15,23,42,.06) !important;
    }

    .payables-list-card > .card-header {
        min-height:70px;
        padding:16px 20px !important;
        border-bottom:1px solid #e5eaf0 !important;
    }

    .payables-list-card > .card-body {
        padding:18px 20px 20px !important;
    }

    .payables-filter-heading,
    .payables-table-heading {
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:12px;
    }

    .payables-filter-heading {
        margin-bottom:12px;
    }

    .payables-filter-heading h6,
    .payables-table-heading h6 {
        margin:0;
        color:#172338;
        font-size:.95rem;
        font-weight:700;
    }

    .payables-filter-heading small,
    .payables-table-heading small {
        color:#667085;
    }

    .payables-filter-reset {
        min-height:34px;
        padding:5px 11px;
        border-radius:9px;
        font-size:.82rem;
    }

    .payables-table-heading {
        padding:0 2px 12px;
    }

    .payables-table-count {
        display:inline-flex;
        align-items:center;
        min-height:28px;
        padding:4px 10px;
        border-radius:999px;
        background:#eef4ff;
        color:#1d4ed8;
        font-size:.78rem;
        font-weight:700;
    }

    .payables-table-wrap {
        overflow:hidden;
        border:1px solid #e2e9f1;
        border-radius:14px;
        background:#fff;
    }

    .payables-table-wrap .dataTables_scrollHead,
    .payables-table-wrap .dataTables_scrollHeadInner {
        width:100% !important;
    }

    .payables-table-wrap table.dataTable thead th {
        padding:13px 12px;
        border-bottom:1px solid #d7e0e9;
        background:#f8fafc;
        color:#172338;
        font-size:.76rem;
        font-weight:800;
        letter-spacing:.025em;
        text-transform:uppercase;
        white-space:nowrap;
    }

    .payables-table-wrap table.dataTable tbody td {
        padding:13px 12px;
        border-bottom:1px solid #edf0f4;
        color:#344054;
        font-size:.9rem;
    }

    .payables-table-wrap table.dataTable tbody tr:last-child td {
        border-bottom:0;
    }

    .payables-table-wrap table.dataTable tbody tr:hover td {
        background:#f8fbff;
    }

    .payables-table-wrap .dt-bottom {
        margin:0 !important;
        padding:12px 14px !important;
        border-top:1px solid #e5eaf0;
        background:#fff;
    }

    #payableDetailsModal .modal-dialog,
    #payableAdditionalDeductionModal .modal-dialog {
        max-width:1120px;
    }

    #payableDetailsModal .modal-content,
    #payableAdditionalDeductionModal .modal-content {
        border-radius:18px;
    }

    #payableDetailsModal .modal-footer,
    #payableAdditionalDeductionModal .modal-footer {
        justify-content:flex-end;
        gap:8px;
    }

    @media (max-width: 991.98px){
        .employee-payables-filter-row{
            grid-template-columns:repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 575.98px){
        #payablesSearch{
            width:100%;
        }

        .payables-page-header,
        .payables-list-card > .card-header,
        .payables-list-card > .card-body {
            padding:14px !important;
        }

        .payables-filter-heading,
        .payables-table-heading {
            align-items:flex-start;
            flex-direction:column;
        }

        .employee-payables-filter-row{
            grid-template-columns:1fr;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section employee-filing-page" id="employeePayablesPage">
    <div class="payables-page-header">
        <div>
            <h5>Employee Payables</h5>
            <p>Monitor your loans, cash advances, and scheduled payroll deductions.</p>
        </div>
    </div>
    <div class="row g-3 mb-3 payables-summary-grid" id="payablesSummary">
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-loan">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Loan</small>
                        <h5 class="payables-summary-value" id="sumLoan">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-bank"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-cash">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Cash Advance</small>
                        <h5 class="payables-summary-value" id="sumCashAdvance">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-cash-stack"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-loan">
                <div class="card-body"><div><small class="payables-summary-label">Government Loan</small><h5 class="payables-summary-value" id="sumGovernmentLoan">0.00</h5></div><div class="payables-summary-icon"><i class="bi bi-building"></i></div></div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-total">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Total Payable</small>
                        <h5 class="payables-summary-value" id="sumTotalPayable">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-wallet2"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-paid">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Total Paid</small>
                        <h5 class="payables-summary-value" id="sumPaid">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-check2-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-balance">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Remaining Balance</small>
                        <h5 class="payables-summary-value" id="sumBalance">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-hourglass-split"></i></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm payables-list-card">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Employee Payables</h5>
                <small class="text-muted">View active and completed account charges.</small>
            </div>
            <input type="text" class="form-control form-control-sm table-search" id="payablesSearch" placeholder="Search payables...">
        </div>
        <div class="card-body p-3">
            <div class="employee-payables-filters">
                <div class="payables-filter-heading">
                    <div><h6>Filter payables</h6><small>Choose a type, status, month, or year to narrow the list.</small></div>
                    <button type="button" class="btn btn-outline-secondary payables-filter-reset" id="payablesResetFilters"><i class="bi bi-arrow-counterclockwise me-1"></i> Reset filters</button>
                </div>
                <div class="employee-payables-filter-row">
                    <div>
                        <label class="form-label fw-semibold mb-1" for="payablesTypeFilter">Type</label>
                        <select id="payablesTypeFilter" class="form-select js-payables-select2">
                            <option value="">All Types</option>
                            <option value="loan">Loan</option>
                            <option value="government_loan">Government Loan</option>
                            <option value="cash_advance">Cash Advance</option>
                            <option value="other">Other Charge</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-semibold mb-1" for="payablesStatusFilter">Status</label>
                        <select id="payablesStatusFilter" class="form-select js-payables-select2">
                            <option value="">All Status</option>
                            <option value="active">Active</option>
                            <option value="ongoing">Ongoing</option>
                            <option value="approved">Approved</option>
                            <option value="fully paid">Fully Paid</option>
                            <option value="pending">Pending</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="rejected">Disapproved</option>
                            <option value="reversed">Reversed</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-semibold mb-1" for="payablesMonthFilter">Month</label>
                        <select id="payablesMonthFilter" class="form-select js-payables-select2">
                            <option value="">All Months</option>
                            @foreach(range(1, 12) as $month)
                                <option value="{{ $month }}">{{ now()->month($month)->format('F') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-semibold mb-1" for="payablesYearFilter">Year</label>
                        <select id="payablesYearFilter" class="form-select js-payables-select2">
                            <option value="">All Years</option>
                            @for($year = now()->year - 2; $year <= now()->year + 3; $year++)
                                <option value="{{ $year }}">{{ $year }}</option>
                            @endfor
                        </select>
                    </div>
                </div>
            </div>

            <div class="payables-table-heading">
                <div><h6>Payable accounts</h6><small>Review balances and the next scheduled deduction.</small></div>
                <span class="payables-table-count" id="payablesRecordCount">0 records</span>
            </div>

            <div class="table-responsive payables-table-wrap">
                <table class="table table-hover align-middle mb-0 w-100" id="payablesTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th style="width:140px;">Type</th>
                            <th style="min-width:220px;">Deduction</th>
                            <th style="width:130px;" class="text-end">Approved</th>
                            <th style="width:130px;" class="text-end">Paid</th>
                            <th style="width:130px;" class="text-end">Balance</th>
                            <th style="width:130px;" class="text-end">Per Payroll</th>
                            <th style="width:160px;">Next Deduction</th>
                            <th style="width:140px;" class="text-center">Status</th>
                            <th style="width:130px;" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="payableDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-semibold"><i class="bi bi-receipt-cutoff me-2 text-primary"></i>Payable Details</h5>
                    <small class="text-muted">Review the deduction schedule, payment history, and audit trail.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-4" id="payableDetailsBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade employee-filing-modal" id="payableAdditionalDeductionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="payableAdditionalDeductionForm">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-plus-circle"></i></div>
                    <div><h5 class="modal-title fw-semibold">Request Additional Deduction</h5><small>Submit an adjustment to a future recurring payroll deduction.</small></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @csrf
                <input type="hidden" id="payableAdditionalId">
                <div class="alert alert-info small">The approved amount replaces the recurring addition from the selected scheduled cutoff forward.</div>
                <div class="filing-form-section">
                    <div class="filing-section-title">Adjustment details</div>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" for="payableAdditionalAmount">Amount</label><input type="number" min="0.01" step="0.01" name="requested_amount" id="payableAdditionalAmount" class="form-control" required></div>
                        <div class="col-md-6"><label class="form-label" for="payableAdditionalEffectiveCutoff">Effective cutoff</label><select name="requested_effective_cutoff" id="payableAdditionalEffectiveCutoff" class="form-select" required><option value="">Select an available cutoff</option></select></div>
                        <div class="col-12"><label class="form-label" for="payableAdditionalReason">Reason</label><textarea name="employee_reason" id="payableAdditionalReason" class="form-control" required rows="3" placeholder="Explain why this additional deduction is needed"></textarea></div>
                        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="authorization_confirmed" value="1" id="payableAdditionalAuthorization" required><label class="form-check-label" for="payableAdditionalAuthorization">I authorize this recurring salary deduction.</label></div></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button><button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i> Submit Request</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('employee_page.payables.list')),
        show: @json(route('employee_page.payables.show', ['id' => '__ID__'])),
        showLoan: @json(route('employee_page.payables.show_loan', ['id' => '__ID__'])),
        showGovernmentLoan: @json(route('employee_page.payables.show_government_loan', ['id' => '__ID__'])),
        additionalDeduction: @json(route('employee_page.payables.additional_deduction', ['id' => '__ID__'])),
        additionalDeductionCutoffs: @json(route('employee_page.payables.additional_deduction_cutoffs', ['id' => '__ID__']))
    }
};
</script>
<script src="{{ asset('js/employee_page/payables/payables.js') }}?v={{ filemtime(public_path('js/employee_page/payables/payables.js')) }}"></script>
@endpush
