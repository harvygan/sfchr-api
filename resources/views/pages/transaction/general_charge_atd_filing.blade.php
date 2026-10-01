@extends('layouts.app')

@section('title', 'Account Charge Management')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/transaction/account_charge_management.css') }}?v={{ filemtime(public_path('assets/css/transaction/account_charge_management.css')) }}">
@endpush

@section('content')
<div class="page-section" id="accountChargeManagementPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="gc-management-heading"><div class="gc-management-title"><div><h5 class="mb-0 fw-semibold">Account Charge Management</h5><small class="text-muted">File and monitor employee charges through Department Approver and employee authorization.</small></div></div></div>
            <div class="gc-management-actions">@can('transaction general charge setup manage')<button type="button" class="btn btn-outline-primary" id="gcOpenSetupModal" data-bs-toggle="modal" data-bs-target="#accountChargeSetupModal"><i class="fas fa-sliders-h me-1" aria-hidden="true"></i>Account Charge Setup</button>@endcan @can('transaction general charge atd file')<button type="button" class="btn btn-primary" id="gcOpenFileModal" data-bs-toggle="modal" data-bs-target="#accountChargeFilingModal"><i class="fas fa-plus me-1" aria-hidden="true"></i>File Account Charge</button>@endcan<div class="gc-management-search"><label class="visually-hidden" for="gcManagementSearch">Search employee or reference</label><input class="form-control" id="gcManagementSearch" placeholder="Search employee or reference"></div></div>
        </div>
        <div class="card-body">
            @canany(['transaction general charge atd file', 'transaction general charge atd cancel'])
            <div class="gc-management-filters">
                <div class="gc-management-filter-grid">
                    <div class="gc-management-filter-field"><label class="form-label" for="gcManagementStatus">Status</label><select class="form-select" id="gcManagementStatus"><option value="all">All statuses</option><option value="pending">Pending Department Approval</option><option value="pending_employee_authorization">Pending Employee Authorization</option><option value="authorized">Authorized</option><option value="declined">Declined</option><option value="rejected">Department Rejected</option><option value="cancelled">Cancelled</option><option value="completed">Completed</option></select></div>
                    <div class="gc-management-filter-field"><label class="form-label" for="gcManagementFrom">Filed from</label><input type="date" class="form-control" id="gcManagementFrom"></div>
                    <div class="gc-management-filter-field"><label class="form-label" for="gcManagementTo">Filed to</label><input type="date" class="form-control" id="gcManagementTo"></div>
                </div>
            </div>
            <div class="gc-management-table-card">
                <table class="table table-hover align-middle mb-0 w-100" id="gcManagementTable"><thead><tr><th>Reference</th><th>Employee</th><th>Category</th><th>Total Charge</th><th>Installments</th><th>Frequency</th><th>Department Approval</th><th>Employee Authorization</th><th>Filed At</th><th>Status</th><th class="text-end">Action</th></tr></thead><tbody></tbody></table>
                <div class="dt-bottom-host" data-table-host="gcManagementTable"></div>
            </div>
            @endcanany
        </div>
    </div>
</div>

@can('transaction general charge atd file')
<div class="modal fade gc-account-charge-modal" id="accountChargeFilingModal" tabindex="-1" aria-labelledby="gcFilingModalTitle" aria-hidden="true"><div class="modal-dialog gc-account-charge-dialog modal-dialog-centered modal-dialog-scrollable"><form class="modal-content gc-account-charge-content" id="gcAccountChargeForm">
    @csrf
    <div class="modal-header"><div class="gc-modal-heading"><span class="gc-modal-heading__icon" aria-hidden="true"><i class="fas fa-file-invoice-dollar"></i></span><div><h5 class="modal-title fw-semibold" id="gcFilingModalTitle">File Account Charge</h5><p class="mb-0">Create a charge request and review its deduction schedule.</p></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><div class="gc-filing-layout">
        <div class="gc-filing-main">
        <section class="gc-form-section mb-3" aria-labelledby="gcEmployeeChargeSectionTitle"><div class="gc-form-section__heading"><span class="gc-form-section__icon" aria-hidden="true"><i class="fas fa-user-tie"></i></span><div><div class="gc-form-section__eyebrow">1. Employee and charge</div><h6 class="gc-form-section__title" id="gcEmployeeChargeSectionTitle">Employee information</h6><p class="gc-form-section__description">Choose the employee, approver, and charge details.</p></div></div><div class="row g-3">
            <div class="col-12"><label class="form-label" for="gcEmployee">Employee</label><select class="form-select" id="gcEmployee" name="employee_id" required><option value="">Search employee name or code</option></select><div class="form-text" id="gcEmployeeLoadError" role="status" aria-live="polite"></div></div>
            <div class="col-md-4"><label class="form-label">Employee Code</label><div class="form-control bg-light" id="gcEmployeeCodePreview">-</div></div>
            <div class="col-md-8"><label class="form-label">Employee Name</label><div class="form-control bg-light" id="gcEmployeeNamePreview">-</div></div>
            <div class="col-md-4"><label class="form-label">Department</label><div class="form-control bg-light" id="gcEmployeeDepartmentPreview">-</div></div>
            <div class="col-md-4"><label class="form-label">Position</label><div class="form-control bg-light" id="gcEmployeePositionPreview">-</div></div>
            <div class="col-md-4"><label class="form-label">Date Hired</label><div class="form-control bg-light" id="gcEmployeeDateHiredPreview">-</div></div>
            <div class="col-12">
                <input type="hidden" id="gcFilingDate" value="{{ now()->toDateString() }}">
                <input type="hidden" name="department_approver_employee_id" id="gcDepartmentApproverEmployeeId">
                <div class="department-approver-preview gc-approver-preview" data-department-approver data-department-approver-type="general_charge" data-employee-selector="#gcEmployee" data-from-selector="#gcFilingDate" data-to-selector="#gcFilingDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                    <span class="gc-approver-preview__icon" aria-hidden="true"><i class="fas fa-user-check"></i></span><div><div class="small text-muted" data-approver-mode></div>
                    <div><strong>Department Approver</strong><span class="d-block" data-approver-display>Choose an employee to resolve the Department approver.</span></div></div>
                </div>
            </div>
            <div class="col-md-6"><label class="form-label" for="gcCategory">Charge Category</label><select class="form-select" id="gcCategory" name="category" required><option value="">Loading active categories…</option></select><div class="form-text text-danger" id="gcCategoryLoadError" role="status" aria-live="polite"></div></div>
            <div class="col-12"><label class="form-label" for="gcDescription">Reason / Description</label><textarea class="form-control" id="gcDescription" name="description" rows="3" maxlength="5000" required></textarea></div>
            <div class="col-md-6"><label class="form-label" for="gcIncidentDate">Incident Date (optional)</label><input class="form-control" type="date" id="gcIncidentDate" name="incident_date"></div>
            <div class="col-md-6"><label class="form-label" for="gcTotalAmount">Total Charge (PHP)</label><input class="form-control" type="number" id="gcTotalAmount" name="total_amount" min="0.01" step="0.01" inputmode="decimal" required></div>
            <div class="col-12"><label class="form-label" for="gcSupportingDocument">Document Attachment <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" type="file" id="gcSupportingDocument" name="supporting_document" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required><div class="form-text">Attach the supporting document for this Account Charge. Accepted formats: PDF, JPG, JPEG, PNG. Maximum size: 10 MB.</div></div>
        </div></section>
        <section class="gc-form-section gc-form-section--schedule mb-0" aria-labelledby="gcDeductionScheduleSectionTitle"><div class="gc-form-section__heading"><span class="gc-form-section__icon" aria-hidden="true"><i class="fas fa-calendar-alt"></i></span><div><div class="gc-form-section__eyebrow">2. Deduction schedule</div><h6 class="gc-form-section__title" id="gcDeductionScheduleSectionTitle">Payroll schedule</h6><p class="gc-form-section__description">Set payroll periods and review the calculated installments.</p></div></div><div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="gcInstallmentCount">Number of Installments</label><input class="form-control" type="number" id="gcInstallmentCount" name="number_of_installments" min="1" step="1" value="1" required></div>
            <div class="col-md-6"><label class="form-label" for="gcFrequency">Payroll Frequency / Coverage</label><select class="form-select" id="gcFrequency" name="frequency" required><option value="regular_cutoff">Regular Cut-off</option><option value="weekly">Weekly</option></select><input type="hidden" id="gcCoverageType" name="payroll_coverage_type" value="cutoff"></div>
            <div class="col-12" id="gcRegularFrequencyControls" data-frequency-panel="regular">
                <label class="form-label fw-semibold d-block">Deduction Frequency</label>
                <div class="gc-frequency-options">
                    <label class="form-check mb-0"><input class="form-check-input gc-regular-frequency" type="checkbox" name="regular_periods[]" value="1"> <span class="form-check-label">15th Cut-off</span></label>
                    <label class="form-check mb-0"><input class="form-check-input gc-regular-frequency" type="checkbox" name="regular_periods[]" value="2"> <span class="form-check-label">30th Cut-off</span></label>
                </div>
            </div>
            <div class="col-12 d-none" id="gcWeeklyFrequencyControls" data-frequency-panel="weekly">
                <label class="form-label fw-semibold d-block">Deduction Frequency</label>
                <div class="gc-frequency-options">
                    @foreach ([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                        <label class="form-check mb-0"><input class="form-check-input gc-weekly-period" type="checkbox" name="weekly_periods[]" value="{{ $week }}" id="gcWeeklyPeriod{{ $week }}"> <span class="form-check-label">{{ $label }}</span></label>
                    @endforeach
                    <label class="form-check mb-0"><input class="form-check-input" type="checkbox" id="gcSelectAllWeeklyPeriods"> <span class="form-check-label">Select All Weeks</span></label>
                </div>
            </div>
            <div class="col-12">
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
                    <div class="col-sm-6"><small class="text-muted d-block">First Deduction Period</small><div class="form-control bg-light gc-calculated-period" id="gcCalculatedStartPeriod" aria-live="polite">Calculated from employee payroll state</div></div>
                    <div class="col-sm-6"><small class="text-muted d-block">Last Deduction Period</small><div class="form-control bg-light gc-calculated-period" id="gcCalculatedEndPeriod" aria-live="polite">Calculated from installment count</div></div>
                </div>
            </div>
            <div class="col-12"><div class="gc-schedule-preview__heading"><strong><i class="fas fa-list-ol me-1" aria-hidden="true"></i>Schedule Preview</strong><span>Updates automatically when charge or schedule terms change.</span></div><div class="gc-schedule-preview mt-2"><table class="table table-sm mb-0"><thead><tr><th>No.</th><th>Payroll Period</th><th class="text-end">Amount (PHP)</th></tr></thead><tbody id="gcSchedulePreview" aria-live="polite"><tr><td colspan="3" class="text-muted">Enter the charge and deduction schedule details to preview.</td></tr></tbody></table></div></div>
        </div></section>
        </div>
        <div class="gc-filing-aside">
            <aside class="gc-charge-summary" aria-live="polite">
                <div class="gc-charge-summary__header">
                    <span class="gc-charge-summary__eyebrow">Before you submit</span>
                    <h5>Confirmation preview</h5>
                    <p>Review the employee and deduction plan that will be submitted.</p>
                </div>
                <div class="gc-charge-summary__body">
                    <div class="gc-charge-summary__employee">
                        <span class="gc-charge-summary__employee-icon" aria-hidden="true"><i class="fas fa-user"></i></span>
                        <div class="gc-charge-summary__employee-copy"><span>Employee</span><strong id="gcSummaryEmployeeName">-</strong><small id="gcSummaryEmployeeCode">Select an employee to view details</small></div>
                    </div>
                    <div class="gc-charge-summary__divider"></div>
                    <span class="gc-charge-summary__eyebrow">Request details</span>
                    <div class="gc-charge-summary__rows">
                        <div><span>Category</span><strong id="gcSummaryCategory">Unselected</strong></div>
                        <div><span>Total charge</span><strong id="gcSummaryAmount">PHP 0.00</strong></div>
                        <div><span>Installments</span><strong id="gcSummaryInstallments">1</strong></div>
                        <div><span>Frequency</span><strong id="gcSummaryFrequency">Regular Cut-off</strong></div>
                    </div>
                    <div class="gc-charge-summary__divider"></div>
                    <span class="gc-charge-summary__eyebrow">Payroll schedule</span>
                    <div class="gc-charge-summary__rows">
                        <div><span>First deduction</span><strong id="gcSummaryStartPeriod">Calculated from employee payroll state</strong></div>
                        <div><span>Last deduction</span><strong id="gcSummaryEndPeriod">Calculated from installment count</strong></div>
                    </div>
                    <div class="gc-charge-summary__note">The schedule preview updates automatically as the charge and payroll terms change.</div>
                </div>
            </aside>
        </div>
    </div></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button><button type="submit" class="btn btn-primary" id="gcSubmitButton"><i class="fas fa-paper-plane me-1" aria-hidden="true"></i>File Account Charge</button></div>
</form></div></div>
@endcan

@can('transaction general charge setup manage')
<div class="modal fade gc-account-charge-modal" id="accountChargeSetupModal" tabindex="-1" aria-labelledby="gcSetupModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="gc-modal-heading">
                    <span class="gc-modal-heading__icon" aria-hidden="true"><i class="fas fa-sliders-h"></i></span>
                    <div>
                        <h5 class="modal-title fw-semibold" id="gcSetupModalTitle">Account Charge Setup</h5>
                        <p class="mb-0">Manage the categories employees can be charged for.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <section class="gc-form-section gc-setup-section" aria-labelledby="gcSetupCategoriesTitle">
                    <div class="gc-setup-section__heading">
                        <span class="gc-form-section__icon" aria-hidden="true"><i class="fas fa-tags"></i></span>
                        <div class="gc-setup-section__copy">
                            <h6 class="mb-1" id="gcSetupCategoriesTitle">Charge categories</h6>
                            <p class="mb-0">Use short codes and clear names. Inactive categories stay on existing requests.</p>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="gcCategoryNew">
                            <i class="fas fa-plus me-1" aria-hidden="true"></i>New category
                        </button>
                    </div>
                    <form id="gcCategoryForm" method="post" action="{{ route('transaction.account_charge.categories.store') }}" class="gc-category-form row g-3 align-items-end">
                        <input type="hidden" id="gcCategoryId">
                        <div class="col-md-3">
                            <label class="form-label" for="gcCategoryCode">Code</label>
                            <input class="form-control" id="gcCategoryCode" pattern="[a-z][a-z0-9_]*" required maxlength="60" autocomplete="off">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="gcCategoryLabel">Label / Name</label>
                            <input class="form-control" id="gcCategoryLabel" required maxlength="160" autocomplete="off">
                        </div>
                        <div class="col-md-2">
                            <div class="form-check gc-category-active">
                                <input class="form-check-input" type="checkbox" id="gcCategoryActive" checked>
                                <label class="form-check-label" for="gcCategoryActive">Active</label>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-primary w-100" type="submit" id="gcCategorySave">
                                <i class="fas fa-save me-1" aria-hidden="true"></i>Save
                            </button>
                        </div>
                    </form>
                    <div id="gcCategoryFeedback" class="small mt-2 mb-0" role="status" aria-live="polite"></div>
                    <div class="table-responsive gc-category-table-wrap">
                        <table class="table table-sm table-hover align-middle mb-0" id="gcCategorySetupTable" aria-label="Configured charge categories">
                            <thead>
                                <tr><th scope="col">Category</th><th scope="col">Code</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr>
                            </thead>
                            <tbody>
                                <tr><td colspan="4" class="text-muted text-center py-4">Categories will load when this page opens.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>
@endcan

<div class="modal fade gc-account-charge-modal" id="gcManagementDetailModal" tabindex="-1" aria-labelledby="gcDetailModalTitle" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div class="gc-modal-heading"><span class="gc-modal-heading__icon" aria-hidden="true"><i class="fas fa-file-alt"></i></span><div><h5 class="modal-title fw-semibold" id="gcDetailModalTitle">Account Charge Request</h5><p class="mb-0">Review the request, approval progress, and deduction schedule.</p></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body" id="gcManagementDetailBody"></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button></div></div></div></div>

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
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="/js/transaction/general_charge_atd_filing.js?v={{ filemtime(public_path('js/transaction/general_charge_atd_filing.js')) }}"></script>
@endpush
