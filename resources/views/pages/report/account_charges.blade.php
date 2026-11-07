@extends('layouts.app')

@section('title', 'Account Charges')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/account_charges.css') }}?v={{ filemtime(public_path('assets/css/report/account_charges.css')) }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/shared/utility_filter_grid.css') }}?v={{ filemtime(public_path('assets/css/shared/utility_filter_grid.css')) }}">
@endpush

@section('content')
<div class="page-section transaction-dtr-pagination-page" id="accountChargesReportPage" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white account-charges-report-header">
            <div class="account-charges-report-heading">
                <div class="account-charges-report-title-row">
                    <div>
                        <h5 class="mb-0 fw-semibold" id="accountChargesReportTitle">Account Charges</h5>
                        <small class="text-muted" id="accountChargesReportSubtitle">Monitor General Account Charge requests, employee authorization, and released payroll balances.</small>
                    </div>
                </div>
            </div>
            <div class="account-charges-report-search">
                <label class="visually-hidden" for="accountChargesSearch">Search employee or reference</label>
                <input class="form-control" id="accountChargesSearch" type="search" placeholder="Search employee or reference" autocomplete="off">
            </div>
        </div>
        <div class="card-body p-3">
            <section class="account-charges-report-filters mb-3" aria-label="Account charge filters">
                <div class="row g-3 align-items-end hrmis-utility-filter-grid hrmis-utility-filter-grid--9 hrmis-utility-filter-grid--bootstrap-row">
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2"><label class="form-label fw-semibold" for="accountChargeCategory">Category</label><select class="form-select" id="accountChargeCategory"><option value="all">All categories</option>@foreach($categories as $category)<option value="{{ $category->code }}">{{ $category->label }}</option>@endforeach</select></div>
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2"><label class="form-label fw-semibold" for="accountChargeDateFrom">Filed from</label><input type="date" class="form-control" id="accountChargeDateFrom"></div>
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2"><label class="form-label fw-semibold" for="accountChargeDateTo">Filed to</label><input type="date" class="form-control" id="accountChargeDateTo"></div>
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2"><label class="form-label fw-semibold" for="accountChargeDepartmentStatus">Department approval</label><select class="form-select" id="accountChargeDepartmentStatus"><option value="all">All statuses</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option></select></div>
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2"><label class="form-label fw-semibold" for="accountChargeEmployeeStatus">Employee authorization</label><select class="form-select" id="accountChargeEmployeeStatus"><option value="all">All statuses</option><option value="pending">Pending</option><option value="authorized">Authorized</option><option value="declined">Declined</option><option value="cancelled">Cancelled</option><option value="completed">Completed</option></select></div>
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2"><label class="form-label fw-semibold" for="accountChargeFinancialStatus">Financial status</label><select class="form-select" id="accountChargeFinancialStatus"><option value="all">All statuses</option><option value="not_activated">Not active</option><option value="active">Active</option><option value="ongoing">Ongoing</option><option value="fully_paid">Completed</option></select></div>
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2"><label class="form-label fw-semibold" for="accountChargeBranch">Branch</label><select class="form-select" id="accountChargeBranch"><option value="">All Branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></div>
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2"><label class="form-label fw-semibold" for="accountChargeDepartment">Department</label><select class="form-select" id="accountChargeDepartment"><option value="">All Departments</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach</select></div>
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-2 d-flex align-items-end"><button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="accountChargeResetFilters">Reset Filters</button></div>
                </div>
            </section>
            <div class="account-charges-table-card">
                <div class="account-charges-table-scroll" role="region" aria-label="Account charge records" tabindex="0">
                <table class="table table-hover align-middle mb-0 dtr-data-table" id="accountChargesTable" aria-describedby="accountChargesReportTitle">
                    <caption class="visually-hidden">Account charge requests, approval progress, and released payroll balances</caption>
                    <thead class="table-light text-uppercase small"><tr>
                        <th>Reference No.</th><th>Employee</th><th>Category</th><th class="text-end">Total Charge</th><th class="text-end">Installments</th><th>Frequency</th><th>Department Approval</th><th>Employee Authorization</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Financial Status</th><th>Filed At</th><th class="text-end">Action</th>
                    </tr></thead><tbody></tbody>
                </table>
                </div>
                <div class="dt-bottom-host" data-table-host="accountChargesTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="accountChargeDetailsModal" tabindex="-1" aria-labelledby="accountChargeDetailsTitle" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header account-charges-modal-header"><div class="account-charges-modal-title"><div class="account-charges-modal-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></div><div><h4 class="modal-title" id="accountChargeDetailsTitle">Account Charge Details</h4><small>Request, approval, authorization, schedule, and financial history.</small></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close account charge details"></button></div>
    <div class="modal-body account-charges-details-body" id="accountChargeDetailsBody"></div>
    <div class="modal-footer account-charges-modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button></div>
</div></div></div>
@endsection

@push('scripts')
<script>
window.pageConfig = { routes: {
    list: @json(route('report.account_charges.list')),
    show: @json(route('report.account_charges.show', ['id' => '__ID__'])),
    print: @json(route('report.account_charges.print', ['id' => '__ID__']))
}, filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'utilities.employee.account_charges' } };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/report/account_charges.js') }}"></script>
@endpush
