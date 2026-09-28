@extends('layouts.app')

@section('title', 'Account Charge Management')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/account_charges.css') }}">
<style>
    #accountChargeFilingModal .modal-dialog{max-width:1080px} #accountChargeFilingModal .modal-body{max-height:75vh;overflow:auto}
    #gcManagementTable td{vertical-align:middle} .gc-schedule-preview{max-height:190px;overflow:auto}
    .gc-form-section{border:1px solid #dee2e6;border-radius:.5rem;padding:1rem;background:#f8f9fa}
    .gc-form-section__title{font-size:.82rem;font-weight:700;letter-spacing:.04em;color:#495057;margin-bottom:.9rem}
    #gcRegularFrequencyControls[hidden],#gcWeeklyFrequencyControls[hidden]{display:none!important}
</style>
@endpush

@section('content')
<div class="page-section" id="accountChargeManagementPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div><h5 class="mb-0 fw-semibold">Account Charge Management</h5><small class="text-muted">File and monitor employee charges through Department Approver and employee authorization.</small></div>
            <div class="d-flex gap-2">@can('transaction general charge atd file')<button type="button" class="btn btn-primary" id="gcOpenFileModal" data-bs-toggle="modal" data-bs-target="#accountChargeFilingModal"><i class="fas fa-plus me-1"></i>File Account Charge</button>@endcan @can('transaction general charge setup manage')<button type="button" class="btn btn-outline-primary" id="gcOpenSetupModal" data-bs-toggle="modal" data-bs-target="#accountChargeSetupModal"><i class="fas fa-sliders-h me-1"></i>Account Charge Setup</button>@endcan</div>
        </div>
        <div class="card-body">
            @canany(['transaction general charge atd file', 'transaction general charge atd cancel'])
            <div class="row g-3 align-items-end mb-3">
                <div class="col-lg-5"><label class="form-label" for="gcManagementSearch">Search employee / reference</label><input class="form-control" id="gcManagementSearch" placeholder="Employee name, code, or reference"></div>
                <div class="col-lg-3"><label class="form-label" for="gcManagementStatus">Status</label><select class="form-select" id="gcManagementStatus"><option value="all">All statuses</option><option value="pending">Pending Department Approval</option><option value="pending_employee_authorization">Pending Employee Authorization</option><option value="authorized">Authorized</option><option value="declined">Declined</option><option value="rejected">Department Rejected</option><option value="cancelled">Cancelled</option><option value="completed">Completed</option></select></div>
                <div class="col-lg-2"><label class="form-label" for="gcManagementFrom">Filed from</label><input type="date" class="form-control" id="gcManagementFrom"></div>
                <div class="col-lg-2"><label class="form-label" for="gcManagementTo">Filed to</label><input type="date" class="form-control" id="gcManagementTo"></div>
            </div>
            <div class="table-responsive"><table class="table table-hover align-middle" id="gcManagementTable"><thead class="table-light text-uppercase small"><tr><th>Reference</th><th>Employee</th><th>Category</th><th>Total Charge</th><th>Installments</th><th>Frequency</th><th>Department Approval</th><th>Employee Authorization</th><th>Filed At</th><th>Status</th><th class="text-end">Action</th></tr></thead><tbody></tbody></table></div>
            @endcanany
        </div>
    </div>
</div>

@can('transaction general charge atd file')
<div class="modal fade" id="accountChargeFilingModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><form class="modal-content" id="gcAccountChargeForm">
    @csrf
    <div class="modal-header"><div><h5 class="modal-title fw-semibold">File Account Charge</h5><small class="text-muted">Create an employee charge for Department Approver and employee authorization.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div class="row g-3">
        <div class="col-12"><section class="gc-form-section"><h6 class="gc-form-section__title">EMPLOYEE / CHARGE</h6><div class="row g-3">
            <div class="col-12"><label class="form-label" for="gcEmployee">Employee</label><select class="form-select" id="gcEmployee" name="employee_id" required><option value="">Search employee name or code</option></select><div class="form-text" id="gcEmployeeLoadError" role="status" aria-live="polite"></div></div>
            <div class="col-md-4"><label class="form-label">Employee Code</label><div class="form-control bg-light" id="gcEmployeeCodePreview">-</div></div>
            <div class="col-md-8"><label class="form-label">Employee Name</label><div class="form-control bg-light" id="gcEmployeeNamePreview">-</div></div>
            <div class="col-md-4"><label class="form-label">Department</label><div class="form-control bg-light" id="gcEmployeeDepartmentPreview">-</div></div>
            <div class="col-md-4"><label class="form-label">Position</label><div class="form-control bg-light" id="gcEmployeePositionPreview">-</div></div>
            <div class="col-md-4"><label class="form-label">Date Hired</label><div class="form-control bg-light" id="gcEmployeeDateHiredPreview">-</div></div>
            <div class="col-12">
                <input type="hidden" id="gcFilingDate" value="{{ now()->toDateString() }}">
                <input type="hidden" name="department_approver_employee_id" id="gcDepartmentApproverEmployeeId">
                <div class="department-approver-preview border rounded bg-white p-2" data-department-approver data-department-approver-type="general_charge" data-employee-selector="#gcEmployee" data-from-selector="#gcFilingDate" data-to-selector="#gcFilingDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                    <div class="small text-muted" data-approver-mode></div>
                    <div><strong>Department Approver:</strong> <span data-approver-display>Choose an employee to resolve the Department approver.</span></div>
                </div>
            </div>
            <div class="col-md-6"><label class="form-label" for="gcCategory">Charge Category</label><select class="form-select" id="gcCategory" name="category" required><option value="">Loading active categories…</option></select><div class="form-text text-danger" id="gcCategoryLoadError" role="status" aria-live="polite"></div></div>
            <div class="col-md-8"><label class="form-label" for="gcDescription">Reason / Description</label><textarea class="form-control" id="gcDescription" name="description" rows="3" maxlength="5000" required></textarea></div>
            <div class="col-md-4"><label class="form-label" for="gcIncidentDate">Incident Date (optional)</label><input class="form-control" type="date" id="gcIncidentDate" name="incident_date"></div>
            <div class="col-md-4"><label class="form-label" for="gcTotalAmount">Total Charge (PHP)</label><input class="form-control" type="number" id="gcTotalAmount" name="total_amount" min="0.01" step="0.01" inputmode="decimal" required></div>
        </div></section></div>
        <div class="col-12"><section class="gc-form-section"><h6 class="gc-form-section__title">DEDUCTION SCHEDULE</h6><div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="gcInstallmentCount">Number of Installments</label><input class="form-control" type="number" id="gcInstallmentCount" name="number_of_installments" min="1" step="1" value="1" required></div>
            <div class="col-md-4"><label class="form-label" for="gcFrequency">Payroll Frequency / Coverage</label><select class="form-select" id="gcFrequency" name="frequency" required><option value="regular_cutoff">Regular Cut-off</option><option value="weekly">Weekly</option></select><input type="hidden" id="gcCoverageType" name="payroll_coverage_type" value="cutoff"></div>
            <div class="col-md-4">
                <label class="form-label" for="gcAutoStartPeriod">Start of Deduction</label>
                <input type="hidden" name="auto_start_period" value="0">
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="auto_start_period" value="1" id="gcAutoStartPeriod" checked>
                    <label class="form-check-label" for="gcAutoStartPeriod">Use automatic Start Period <small class="text-muted">Recommended for current payroll processing.</small></label>
                </div>
                <div class="row g-2 d-none" id="gcManualStartFields">
                    <div class="col-sm-6"><label class="form-label small" for="gcStartMonth">Start Month</label><input class="form-control" type="month" id="gcStartMonth" name="start_month" disabled></div>
                    <div class="col-sm-6"><label class="form-label small" id="gcStartPayPeriodLabel" for="gcStartPayPeriod">Start Cut-off</label><select class="form-select" id="gcStartPayPeriod" name="start_pay_period" disabled></select></div>
                    <div class="col-12"><small class="text-muted"><i class="fas fa-info-circle me-1"></i>Past or already released payroll periods are not eligible.</small></div>
                </div>
                <div class="row g-2 mt-2">
                    <div class="col-sm-6"><small class="text-muted d-block">First Deduction Period</small><div class="form-control bg-light" id="gcCalculatedStartPeriod" aria-live="polite">Calculated from employee payroll state</div></div>
                    <div class="col-sm-6"><small class="text-muted d-block">Last Deduction Period</small><div class="form-control bg-light" id="gcCalculatedEndPeriod" aria-live="polite">Calculated from installment count</div></div>
                </div>
            </div>
            <div class="col-12" id="gcRegularFrequencyControls" data-frequency-panel="regular">
                <label class="form-label fw-semibold d-block">Deduction Frequency</label>
                <div class="d-flex gap-3 flex-wrap">
                    <label class="form-check mb-0"><input class="form-check-input gc-regular-frequency" type="checkbox" name="regular_periods[]" value="1"> <span class="form-check-label">15th Cut-off</span></label>
                    <label class="form-check mb-0"><input class="form-check-input gc-regular-frequency" type="checkbox" name="regular_periods[]" value="2"> <span class="form-check-label">30th Cut-off</span></label>
                </div>
            </div>
            <div class="col-12 d-none" id="gcWeeklyFrequencyControls" data-frequency-panel="weekly">
                <label class="form-label fw-semibold d-block">Deduction Weeks</label>
                <div class="d-flex gap-3 flex-wrap align-items-center">
                    @foreach ([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                        <label class="form-check mb-0"><input class="form-check-input gc-weekly-period" type="checkbox" name="weekly_periods[]" value="{{ $week }}" id="gcWeeklyPeriod{{ $week }}"> <span class="form-check-label">{{ $label }}</span></label>
                    @endforeach
                    <label class="form-check mb-0"><input class="form-check-input" type="checkbox" id="gcSelectAllWeeklyPeriods"> <span class="form-check-label">Select All Weeks</span></label>
                </div>
            </div>
            <div class="col-12"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2"><strong>Schedule Preview</strong><span class="text-muted small">Updates automatically when charge or schedule terms change.</span></div><div class="gc-schedule-preview mt-2"><table class="table table-sm table-bordered mb-0"><thead class="table-light"><tr><th>No.</th><th>Payroll Period</th><th class="text-end">Amount (PHP)</th></tr></thead><tbody id="gcSchedulePreview" aria-live="polite"><tr><td colspan="3" class="text-muted">Enter the charge and deduction schedule details to preview.</td></tr></tbody></table></div></div>
        </div></section></div>
        <div class="col-12"><section class="gc-form-section"><h6 class="gc-form-section__title">FILING REMARKS</h6><label class="form-label" for="gcFilingRemarks">Remarks (optional)</label><textarea class="form-control" id="gcFilingRemarks" name="filing_remarks" rows="2" maxlength="2000"></textarea></section></div>
    </div></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary" id="gcSubmitButton">File Account Charge</button></div>
</form></div></div>
@endcan

@can('transaction general charge setup manage')
<div class="modal fade" id="accountChargeSetupModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><div><h5 class="modal-title fw-semibold">Account Charge Setup</h5><small class="text-muted">Manage available Account Charge categories.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div class="d-flex justify-content-between align-items-center mb-2"><h6 class="mb-0 fw-bold">ACCOUNT CHARGE CATEGORIES</h6><button type="button" class="btn btn-outline-secondary btn-sm" id="gcCategoryNew">New</button></div><form id="gcCategoryForm" method="post" action="{{ route('transaction.account_charge.categories.store') }}" class="row g-3 align-items-end mb-2"><input type="hidden" id="gcCategoryId"><div class="col-md-3"><label class="form-label" for="gcCategoryCode">Code</label><input class="form-control" id="gcCategoryCode" pattern="[a-z][a-z0-9_]*" required maxlength="60"></div><div class="col-md-5"><label class="form-label" for="gcCategoryLabel">Label / Name</label><input class="form-control" id="gcCategoryLabel" required maxlength="160"></div><div class="col-md-2"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="gcCategoryActive" checked><label class="form-check-label" for="gcCategoryActive">Active</label></div></div><div class="col-md-2"><button class="btn btn-primary w-100" type="submit" id="gcCategorySave"><i class="fas fa-save me-1"></i>Save Category</button></div></form><div id="gcCategoryFeedback" class="small mb-3" role="status" aria-live="polite"></div>
        <div class="table-responsive"><table class="table table-sm align-middle" id="gcCategorySetupTable"><thead class="table-light"><tr><th>Category</th><th>Code</th><th>Active</th><th class="text-end">Action</th></tr></thead><tbody><tr><td colspan="4" class="text-muted">Categories will load when this page opens.</td></tr></tbody></table></div>
    </div><div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
</div></div></div>
@endcan

<div class="modal fade" id="gcManagementDetailModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Account Charge Request</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="gcManagementDetailBody"></div><div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div></div></div></div>

@endsection

@push('scripts')
<script>
window.pageConfig = { csrfToken: @json(csrf_token()), routes: {
    employees: @json(route('transaction.account_charge.employees')),
    weeklyPeriods: @json(route('transaction.account_charge.weekly-periods')),
    preview: @json(route('transaction.account_charge.preview')),
    store: @json(route('transaction.account_charge.store')),
    list: @json(route('transaction.account_charge.management.list')),
    show: @json(route('transaction.account_charge.management.show', ['id' => '__ID__'])),
    cancel: @json(route('transaction.account_charge.cancel', ['id' => '__ID__'])),
    categories: @json(route('transaction.account_charge.categories.list')),
    categoryStore: @json(route('transaction.account_charge.categories.store')),
    categoryUpdate: @json(route('transaction.account_charge.categories.update', ['id' => '__ID__'])),
    categoryDeactivate: @json(route('transaction.account_charge.categories.deactivate', ['id' => '__ID__'])),
    reportPrint: @json(route('report.account_charges.print', ['id' => '__ID__']))
}, permissions: { file: @json(auth()->user()?->can('transaction general charge atd file') ?? false), setup: @json(auth()->user()?->can('transaction general charge setup manage') ?? false), cancel: @json(auth()->user()?->can('transaction general charge atd cancel') ?? false), print: @json(auth()->user()?->can('transaction employee account charges view') ?? false) } };
</script>
<script src="/js/transaction/general_charge_atd_filing.js?v={{ filemtime(public_path('js/transaction/general_charge_atd_filing.js')) }}"></script>
@endpush
