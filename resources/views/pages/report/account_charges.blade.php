@extends('layouts.app')

@section('title', 'Account Charges')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/account_charges.css') }}">
@endpush

@section('content')
<div class="page-section" id="accountChargesReportPage" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0 fw-semibold">Account Charges</h5>
            <small class="text-muted">Monitor General Account Charge requests, employee authorization, and released payroll balances.</small>
        </div>
        <div class="card-body p-3">
            <div class="account-charges-report-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-xl-3 col-md-6"><label class="form-label fw-semibold" for="accountChargesSearch">Employee / Reference</label><input class="form-control" id="accountChargesSearch" placeholder="Search employee or reference"></div>
                    <div class="col-xl-2 col-md-6"><label class="form-label fw-semibold" for="accountChargeCategory">Category</label><select class="form-select" id="accountChargeCategory"><option value="all">All categories</option>@foreach($categories as $category)<option value="{{ $category->code }}">{{ $category->label }}</option>@endforeach</select></div>
                    <div class="col-xl-2 col-md-6"><label class="form-label fw-semibold" for="accountChargeDateFrom">Filed from</label><input type="date" class="form-control" id="accountChargeDateFrom"></div>
                    <div class="col-xl-2 col-md-6"><label class="form-label fw-semibold" for="accountChargeDateTo">Filed to</label><input type="date" class="form-control" id="accountChargeDateTo"></div>
                    <div class="col-xl-1 col-md-6"><label class="form-label fw-semibold" for="accountChargeDepartmentStatus">Department</label><select class="form-select" id="accountChargeDepartmentStatus"><option value="all">All</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option></select></div>
                    <div class="col-xl-1 col-md-6"><label class="form-label fw-semibold" for="accountChargeEmployeeStatus">Employee</label><select class="form-select" id="accountChargeEmployeeStatus"><option value="all">All</option><option value="pending">Pending</option><option value="authorized">Authorized</option><option value="declined">Declined</option><option value="cancelled">Cancelled</option><option value="completed">Completed</option></select></div>
                    <div class="col-xl-1 col-md-6"><label class="form-label fw-semibold" for="accountChargeFinancialStatus">Financial</label><select class="form-select" id="accountChargeFinancialStatus"><option value="all">All</option><option value="not_activated">Not active</option><option value="active">Active</option><option value="ongoing">Ongoing</option><option value="fully_paid">Completed</option></select></div>
                </div>
            </div>
            <div class="account-charges-table-card"><div class="account-charges-table-responsive"><div class="account-charges-table-scroll">
                <table class="table table-hover align-middle mb-0 w-100" id="accountChargesTable">
                    <thead class="table-light text-uppercase small"><tr>
                        <th>Reference No.</th><th>Employee</th><th>Category</th><th>Total Charge</th><th>Installments</th><th>Frequency</th><th>Department Approval</th><th>Employee Authorization</th><th>Paid</th><th>Balance</th><th>Financial Status</th><th>Filed At</th><th class="text-end">Action</th>
                    </tr></thead><tbody></tbody>
                </table>
            </div></div><div class="account-charges-table-footer"><div class="account-charges-table-footer-length" data-account-table-length="accountChargesTable"></div><div class="account-charges-table-footer-info" data-account-table-info="accountChargesTable"></div><div class="account-charges-table-footer-pagination" data-account-table-pagination="accountChargesTable"></div></div></div>
        </div>
    </div>
</div>

<div class="modal fade" id="accountChargeDetailsModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header account-charges-modal-header"><div class="account-charges-modal-title"><div class="account-charges-modal-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></div><div><h4 class="modal-title">Account Charge Details</h4><small>Request, approval, authorization, schedule, and financial history.</small></div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body account-charges-details-body" id="accountChargeDetailsBody"></div>
    <div class="modal-footer account-charges-modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
</div></div></div>
@endsection

@push('scripts')
<script>
window.pageConfig = { routes: {
    list: @json(route('report.account_charges.list')),
    show: @json(route('report.account_charges.show', ['id' => '__ID__'])),
    print: @json(route('report.account_charges.print', ['id' => '__ID__']))
} };
</script>
<script src="{{ asset('js/report/account_charges.js') }}"></script>
@endpush
