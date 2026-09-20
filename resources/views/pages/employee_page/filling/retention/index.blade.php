@extends('layouts.app')

@section('title', 'Retention Filing')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page" id="employeeRetentionFilingPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Filing</h5>
                <small class="text-muted">File your voluntary retention savings request for Department approval.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" class="form-control form-control-sm table-search" id="retentionFilingSearch" placeholder="Search retention filings...">
                <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#retentionFilingModal">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
            </div>
        </div>
        <div class="card-body">
            <div class="employee-filing-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="retentionFilingStatus">Status</label>
                        <select class="form-select" id="retentionFilingStatus">
                            <option value="all">All Status</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="retentionFilingTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">No.</th>
                            <th>Reference No.</th>
                            <th>Deduction</th>
                            <th>Type</th>
                            <th>Cut-off Schedule</th>
                            <th>Department Approver</th>
                            <th>Status</th>
                            <th>Date Requested</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="retentionFilingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="retentionFilingForm">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-piggy-bank"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold">Retention Request Form</h5>
                        <small>Complete the details that will appear on the printable request form.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="filing-form-section">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Employee Name</label>
                        <input class="form-control" value="{{ $employee->full_name }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Company</label>
                        <input class="form-control" value="{{ $employee->branchDetail?->name ?? config('app.company_name', 'A&D GROUP INC.') }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Position</label>
                        <input class="form-control" value="{{ $employee->position?->title ?? $employee->designation ?? '' }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Date Requested</label>
                        <input class="form-control" value="{{ $today }}" readonly>
                    </div>
                    <div class="col-md-6"><label class="form-label">Retention Type</label><input class="form-control" value="Discretionary" readonly><input type="hidden" id="retention_type" name="retention_type" value="discretionary"></div>
                    <div class="col-md-6"><label class="form-label" for="deduction_method">Deduction Method</label><select class="form-select" id="deduction_method" name="deduction_method" required><option value="fixed_amount">Amount per Cut-off</option><option value="percentage">Percentage of Gross Income per Cut-off</option></select></div>
                    <div class="col-md-6" id="retentionFixedAmountGroup"><label class="form-label" for="deduction_amount" id="retentionFixedAmountLabel">Amount per Cut-off</label><input type="number" min="0.01" step="0.01" class="form-control" id="deduction_amount" name="deduction_amount"></div>
                    <div class="col-md-6 d-none" id="retentionPercentageGroup"><label class="form-label" for="deduction_percentage" id="retentionPercentageLabel">Percentage of Gross Income per Cut-off</label><div class="input-group"><input type="number" min="0.0001" max="100" step="0.0001" class="form-control" id="deduction_percentage" name="deduction_percentage"><span class="input-group-text">%</span></div></div>
                    <div class="col-md-6">
                        <label class="form-label" for="payroll_coverage_type">Retention Coverage</label>
                        <select class="form-select" id="payroll_coverage_type" name="payroll_coverage_type" required>
                            <option value="cutoff">Regular Cut-off</option>
                            <option value="weekly">Weekly</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="deduction_frequency">Deduction Frequency</label>
                        <div id="retentionAtomicFrequencyOptions" class="d-flex gap-3 flex-wrap mb-2">
                            <label class="form-check"><input class="form-check-input retention-regular-frequency" type="checkbox" name="regular_periods[]" value="1"> 15th Cut-off</label>
                            <label class="form-check"><input class="form-check-input retention-regular-frequency" type="checkbox" name="regular_periods[]" value="2"> 30th Cut-off</label>
                        </div>
                        <input type="hidden" id="deduction_frequency" name="deduction_frequency" value="semi_monthly">
                        <input type="hidden" id="weekly_deduction_frequency" name="deduction_frequency" value="weekly" disabled>
                    </div>
                    <div class="col-md-6 d-none" id="weeklyDeductionWeeksPanel">
                        <label class="form-label d-block" for="employeeWeeklyPeriod1">Deduction Weeks</label>
                        <div class="d-flex flex-wrap gap-3 align-items-center">
                            @foreach ([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                                <label class="form-check mb-0">
                                    <input class="form-check-input weekly-period-checkbox" type="checkbox" name="weekly_periods[]" value="{{ $week }}" id="employeeWeeklyPeriod{{ $week }}">
                                    <span class="form-check-label">{{ $label }}</span>
                                </label>
                            @endforeach
                            <label class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="selectAllWeeklyPeriods">
                                <span class="form-check-label">Select All Weeks</span>
                            </label>
                        </div>
                    </div>
                    <div class="col-md-6"><label class="form-label">Start Period</label><input class="form-control" id="retentionStartCutoff" value="Calculated from payroll state" readonly></div>
                    <div class="col-md-6"><label class="form-label" for="retentionEndMonth">End Month</label><input type="month" class="form-control" id="retentionEndMonth" required></div>
                    <div class="col-md-6"><label class="form-label" id="retentionEndPeriodLabel" for="end_pay_period">End Cut-off</label><select class="form-select" id="end_pay_period" name="end_pay_period" required><option value="1">15th of the Month</option><option value="2">30th of the Month</option></select><input type="hidden" id="end_month" name="end_month"><input type="hidden" id="end_year" name="end_year"></div>
                    <div class="col-12"><button type="button" class="btn btn-outline-primary btn-sm" id="btnCalculateRetention">Calculate Schedule</button><div class="alert alert-light border mt-2 mb-0 d-none" id="retentionSchedulePreview"></div></div>
                    <div class="col-12">
                        <label class="form-label">Department Approver</label>
                        <div class="department-approver-preview" data-department-approver data-department-approver-type="retention" data-employee-selector="#departmentApproverEmployee" data-from-selector="#retentionApproverDate" data-to-selector="#retentionApproverDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                            <input type="hidden" id="departmentApproverEmployee" value="{{ $employee->id }}"><input type="hidden" id="retentionApproverDate" value="{{ $today }}"><input type="hidden" name="department_approver_employee_id"><div class="small text-muted" data-approver-mode></div><div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="purpose">Purpose / Remarks</label>
                        <textarea class="form-control" id="purpose" name="purpose" rows="3" placeholder="Optional remarks"></textarea>
                    </div>
                    <div class="col-12">
                        <div class="alert alert-light border mb-0">
                            <strong>Noted By:</strong> AR. ARMANDO S. TAN / EDINA L. TAN, PRESIDENT / VICE PRESIDENT
                        </div>
                    </div>
                </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
                <button type="submit" class="btn btn-primary" id="btnSubmitRetentionFiling"><i class="bi bi-send me-1"></i> Submit</button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script>
window.retentionFilingConfig = {
    employeeId: @json((int) $employee->id),
    routes: {
        list: @json(route('employee_page.filling.retention.list')),
        employees: @json(route('employee_page.filling.retention.employees')),
        store: @json(route('employee_page.filling.retention.store')),
        preview: @json(route('employee_page.filling.retention.preview')),
        show: @json(route('employee_page.filling.retention.show', ['id' => '__ID__'])),
        print: @json(route('employee_page.filling.retention.print', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/filling/retention/employee_retention_filing.js') }}?v={{ filemtime(public_path('js/employee_page/filling/retention/employee_retention_filing.js')) }}"></script>
@endpush
