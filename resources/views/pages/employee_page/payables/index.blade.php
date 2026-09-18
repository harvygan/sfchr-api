@extends('layouts.app')

@section('title', 'Payables')

@push('styles')
<style>
    #payablesSearch{
        width:280px;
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
        grid-template-columns:minmax(0, 300px) minmax(0, 300px);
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

    @media (max-width: 991.98px){
        .employee-payables-filter-row{
            grid-template-columns:1fr;
        }
    }

    @media (max-width: 575.98px){
        #payablesSearch{
            width:100%;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="employeePayablesPage">
    <div class="row g-3 mb-3" id="payablesSummary">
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

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Employee Payables</h5>
                <small class="text-muted">View active and completed account charges.</small>
            </div>
            <input type="text" class="form-control form-control-sm table-search" id="payablesSearch" placeholder="Search payables...">
        </div>
        <div class="card-body p-3">
            <div class="employee-payables-filters">
                <div class="employee-payables-filter-row">
                    <div>
                        <label class="form-label fw-semibold mb-1">Type</label>
                        <select id="payablesTypeFilter" class="form-select">
                            <option value="">All Types</option>
                            <option value="loan">Loan</option>
                            <option value="government_loan">Government Loan</option>
                            <option value="cash_advance">Cash Advance</option>
                            <option value="other">Other Charge</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-semibold mb-1">Status</label>
                        <select id="payablesStatusFilter" class="form-select">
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
                </div>
            </div>

            <div class="table-responsive">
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

<div class="modal fade" id="payableDetailsModal" tabindex="-1" aria-hidden="true">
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
        </div>
    </div>
</div>
<div class="modal fade" id="payableAdditionalDeductionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><form class="modal-content" id="payableAdditionalDeductionForm"><div class="modal-header"><h5 class="modal-title">Request Additional Recurring Deduction</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" id="payableAdditionalId"><div class="alert alert-info small">The approved amount replaces the recurring addition from the selected scheduled cutoff forward.</div><div class="row g-3"><div class="col-md-4"><label class="form-label">Amount</label><input type="number" min="0.01" step="0.01" name="requested_amount" class="form-control" required></div><div class="col-md-4"><label class="form-label">Effective Cutoff</label><select name="requested_effective_cutoff" id="payableAdditionalEffectiveCutoff" class="form-select" required><option value="">Select an available cutoff</option></select></div><div class="col-12"><label class="form-label">Reason</label><textarea name="employee_reason" class="form-control" required rows="3"></textarea></div><div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="authorization_confirmed" value="1" required><label class="form-check-label">I authorize this recurring salary deduction.</label></div></div></div><div class="modal-footer"><button class="btn btn-primary" type="submit">Submit Request</button></div></form></div></div>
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
<script src="{{ asset('js/employee_page/payables/payables.js') }}"></script>
@endpush
