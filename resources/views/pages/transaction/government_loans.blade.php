@extends('layouts.app')

@section('title', 'Government Loans')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/transaction/government_loans.css') }}?v={{ filemtime(public_path('css/transaction/government_loans.css')) }}">
@endpush

@section('content')
<div class="page-section government-loan-page" id="governmentLoanAdminPage">
    <div class="card government-loan-page-card border-0 shadow-sm">
        <div class="card-header government-loan-page-header bg-white">
            <div>
                <h5 class="mb-0 fw-semibold">Government Loans</h5>
                <small class="text-muted">Manage Government Loan processing, official terms, and activation schedules.</small>
            </div>
            <input type="text" id="governmentLoanAdminSearch" class="form-control form-control-sm table-search" placeholder="Search government loans" aria-label="Search government loans">
        </div>

        <div class="card-body government-loan-page-body">
            <div class="alert alert-danger d-none" id="governmentLoanAdminError"></div>

            <div class="government-loan-filter-panel">
                <div class="government-loan-filter-field">
                    <label class="form-label" for="governmentLoanStatus">Status</label>
                    <select class="form-select" id="governmentLoanStatus">
                        <option value="all">All Status</option>
                        <option value="pending">All Pending</option>
                        <option value="pending_department_approval">Pending Department Approval</option>
                        <option value="pending_admin">Pending Admin Processing</option>
                        <option value="active">Active</option>
                        <option value="completed">Completed</option>
                        <option value="rejected">Rejected</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="government-loan-filter-field">
                    <label class="form-label" for="governmentLoanAgencyStatus">Agency Status</label>
                    <select class="form-select" id="governmentLoanAgencyStatus">
                        <option value="all">All Agency Status</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="declined">Declined</option>
                    </select>
                </div>
                <div class="government-loan-filter-field">
                    <label class="form-label" for="governmentLoanBranch">Branch</label>
                    <select class="form-select" id="governmentLoanBranch">
                        <option value="">All Branches</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="government-loan-filter-field">
                    <label class="form-label" for="governmentLoanDepartment">Department</label>
                    <select class="form-select" id="governmentLoanDepartment">
                        <option value="">All Departments</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="button" class="btn btn-outline-secondary government-loan-filter-reset" id="governmentLoanResetFilters">Reset Filters</button>
                <div class="government-loan-filter-help">Choose the request and agency status to narrow the Government Loan list.</div>
            </div>

            <div class="government-loan-table-card">
                <div class="government-loan-table-responsive">
                    <div class="government-loan-table-scroll">
                        <table class="table table-hover align-middle mb-0" id="governmentLoanAdminTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th class="government-loan-index">No.</th>
                                    <th>Employee</th>
                                    <th>Agency</th>
                                    <th>Loan Type</th>
                                    <th class="text-end">Loan Amount</th>
                                    <th>Status</th>
                                    <th>Agency Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="governmentLoanAdminTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade government-loan-modal" id="governmentLoanTermsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" id="governmentLoanTermsForm">
            <input type="hidden" id="governmentLoanAdminId" name="government_loan_id">
            <div class="modal-header government-loan-modal-header">
                <div class="government-loan-modal-title">
                    <div class="government-loan-modal-icon"><i class="fas fa-landmark" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="modal-title">Process Government Loan</h4>
                        <small>Review the filed request, then enter authoritative agency terms.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body government-loan-modal-body">
                <div class="alert alert-danger d-none" id="governmentLoanTermsError"></div>

                <section class="government-loan-form-section government-loan-request-summary-section">
                    <div class="government-loan-section-heading">
                        <span class="government-loan-section-icon"><i class="fas fa-file-alt" aria-hidden="true"></i></span>
                        <div>
                            <h6>Filed request</h6>
                            <p>Confirm the employee request before entering official loan terms.</p>
                        </div>
                    </div>
                    <div id="governmentLoanRequestSummary"><span class="text-muted">Loading request details...</span></div>
                </section>

                <section class="government-loan-form-section">
                    <div class="government-loan-section-heading">
                        <span class="government-loan-section-icon"><i class="fas fa-building" aria-hidden="true"></i></span>
                        <div>
                            <h6>Agency / Official Terms</h6>
                            <p>Record the authoritative agency amount, coverage, and payroll schedule.</p>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-3"><label class="form-label">Approved Loan Amount</label><input class="form-control" type="number" min="0.01" step="0.01" name="approved_principal" required></div>
                        <div class="col-md-3"><label class="form-label">Total Loan Amount with Interest</label><input class="form-control" type="number" min="0.01" step="0.01" name="official_total_payable" required><div class="form-text">Authoritative agency payable amount; it may include interest, fees, or other charges.</div></div>
                        <div class="col-md-3"><label class="form-label">Official Loan Reference</label><div class="form-control bg-light" id="governmentLoanOfficialReference">Generated upon activation</div></div>
                        <div class="col-md-3"><label class="form-label">Calculator Mode</label><select class="form-select" name="calculator_mode"><option value="monthly_amount">Monthly Amortization</option><option value="term">Term (Months)</option></select></div>
                        <div class="col-md-3"><label class="form-label">Coverage Type</label><select class="form-select" name="coverage_type"><option value="cutoff">Regular Cut-off</option><option value="weekly">Weekly</option></select></div>
                        <div class="col-md-3" id="governmentLoanMonthlyGroup"><label class="form-label">Monthly Amortization</label><input class="form-control" type="number" min="0.01" step="0.01" name="official_monthly_amortization"><div class="form-text">Total monthly obligation, not an amount per payroll run.</div></div>
                        <div class="col-md-3 d-none" id="governmentLoanTermGroup"><label class="form-label">Term (Months)</label><input class="form-control" type="number" min="1" max="1200" step="1" name="term_months"></div>
                        <div class="col-md-6">
                            <div class="fw-semibold mb-2" id="governmentLoanSelectionTitle">Deduction Cut-offs</div>
                            <div id="governmentLoanRegularPeriods" class="d-flex gap-3 flex-wrap"><label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="1"><span class="form-check-label">15th Cut-off</span></label><label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="2"><span class="form-check-label">30th Cut-off</span></label></div>
                            <div id="governmentLoanWeeklyPeriods" class="d-none d-flex gap-3 flex-wrap"><label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="4"><span class="form-check-label">1st Week</span></label><label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="5"><span class="form-check-label">2nd Week</span></label><label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="6"><span class="form-check-label">3rd Week</span></label><label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="7"><span class="form-check-label">4th Week</span></label></div>
                        </div>
                        <div class="col-md-4"><label class="form-label">Schedule Basis</label><select class="form-select" name="planned_end_mode" id="governmentLoanPlannedEndMode"><option value="auto">Calculated End</option><option value="fixed">Fixed Deadline</option></select></div>
                        <div class="col-md-8 d-none" id="governmentLoanFixedEndGroup"><div class="row g-2"><div class="col-md-4"><label class="form-label">End Year</label><input class="form-control" type="number" min="2000" max="2100" name="planned_end_year" id="governmentLoanPlannedEndYear"></div><div class="col-md-4"><label class="form-label">End Month</label><select class="form-select" name="planned_end_month" id="governmentLoanPlannedEndMonth"><option value="">Select month</option>@foreach(range(1, 12) as $month)<option value="{{ $month }}">{{ \Carbon\Carbon::create()->month($month)->format('F') }}</option>@endforeach</select></div><div class="col-md-4"><label class="form-label" id="governmentLoanPlannedEndPeriodLabel">End Cut-off</label><select class="form-select" name="planned_end_payroll_period" id="governmentLoanPlannedEndPeriod"><option value="">Select period</option></select></div></div><button type="button" class="btn btn-link btn-sm px-0" id="governmentLoanResetPlannedEnd">Reset to Calculated</button></div>
                        <div class="col-md-4"><label class="form-label" for="governmentLoanAutoStartPeriod">Start Period</label><input type="hidden" name="auto_start_period" value="0"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="auto_start_period" value="1" id="governmentLoanAutoStartPeriod" checked><label class="form-check-label small" for="governmentLoanAutoStartPeriod">Use automatic Start Period</label></div><div class="row g-2 d-none" id="governmentLoanManualStartFields"><div class="col-6"><label class="form-label small" for="governmentLoanStartMonth">Start Month</label><input class="form-control" type="month" name="start_month" id="governmentLoanStartMonth"></div><div class="col-6"><label class="form-label small" id="governmentLoanStartPeriodLabel" for="governmentLoanStartPayPeriod">Start Cut-off</label><select class="form-select" name="start_pay_period" id="governmentLoanStartPayPeriod"></select></div><div class="col-12"><small class="text-warning">Manual mode is intended for historical/testing records and can include released payroll periods.</small></div></div><div class="form-control bg-light" id="governmentLoanStartPeriod">Calculated at activation</div></div>
                        <div class="col-md-4"><label class="form-label">Planned End</label><div class="form-control bg-light" id="governmentLoanPlannedEnd">Calculated by preview</div></div>
                        <div class="col-md-4"><label class="form-label">Preview</label><div class="form-control bg-light" id="governmentLoanPreview">Change schedule inputs to calculate.</div></div>
                    </div>
                </section>

                <section class="government-loan-form-section">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div class="government-loan-section-heading mb-0">
                            <span class="government-loan-section-icon"><i class="fas fa-calendar-alt" aria-hidden="true"></i></span>
                            <div>
                                <h6>Repayment Schedule</h6>
                                <p>View the calculated payroll deductions here before activation.</p>
                            </div>
                        </div>
                        <button type="button" class="btn btn-outline-primary" id="governmentLoanPreviewButton" aria-expanded="false">
                            <i class="fas fa-calendar-alt me-1" aria-hidden="true"></i>View Full Schedule
                        </button>
                    </div>
                    <div class="d-none mt-3" id="governmentLoanScheduleBody"></div>
                </section>

                <section class="government-loan-form-section mb-0">
                    <div class="d-flex justify-content-between align-items-center"><h6 class="mb-0"><button class="btn btn-link p-0 text-decoration-none" type="button" data-bs-toggle="collapse" data-bs-target="#governmentLoanInterestCharges">Interest / Charges</button></h6><small class="text-muted">Advisory unless included in the authoritative total.</small></div>
                    <div class="collapse mt-3" id="governmentLoanInterestCharges"><div class="row g-3"><div class="col-md-3"><label class="form-label">Interest %</label><input class="form-control" type="number" min="0" step="0.0001" name="interest_rate_percent"></div><div class="col-md-3"><label class="form-label">Interest Amount</label><input class="form-control" type="number" min="0" step="0.01" name="interest_amount"></div><div class="col-md-3"><label class="form-label">Fees</label><input class="form-control" type="number" min="0" step="0.01" name="fees" value="0"></div><div class="col-md-3"><label class="form-label">Penalties</label><input class="form-control" type="number" min="0" step="0.01" name="penalties" value="0"></div><div class="col-md-3"><label class="form-label">Prior Balance</label><input class="form-control" type="number" min="0" step="0.01" name="prior_balance" value="0"></div><div class="col-md-9 d-flex align-items-end"><div class="small text-muted" id="governmentLoanEstimatedTotal">Estimated total: -</div><button class="btn btn-outline-secondary btn-sm ms-auto" type="button" id="governmentLoanUseEstimate" disabled>Use Estimate</button></div></div></div>
                </section>
            </div>
            <div class="modal-footer government-loan-modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button><button class="btn btn-primary" type="submit"><i class="fas fa-check me-1" aria-hidden="true"></i>Activate</button></div>
        </form>
    </div>
</div>

<div class="modal fade government-loan-modal government-loan-details-modal" id="governmentLoanAdminDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header government-loan-modal-header"><div class="government-loan-modal-title"><div class="government-loan-modal-icon"><i class="fas fa-landmark" aria-hidden="true"></i></div><div><h4 class="modal-title">Government Loan Details</h4><small>Review the filing, official terms, attachments, and amortization schedule.</small></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body government-loan-modal-body" id="governmentLoanAdminDetailBody"></div>
            <div class="modal-footer government-loan-modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button></div>
        </div>
    </div>
</div>

<script>
window.governmentLoanAdminConfig = {
    csrf: @json(csrf_token()),
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'utilities.transaction.government_loans' },
    routes: {
        list: @json(route('transaction.government_loans.list')),
        show: @json(route('transaction.government_loans.show', ['id' => '__ID__'])),
        preview: @json(route('transaction.government_loans.preview')),
        estimate: @json(route('transaction.government_loans.estimate')),
        activate: @json(route('transaction.government_loans.activate', ['id' => '__ID__'])),
        reject: @json(route('transaction.government_loans.reject', ['id' => '__ID__'])),
        attachment: @json(route('transaction.government_loans.attachment', ['loanId' => '__LOAN__', 'attachmentId' => '__ATTACHMENT__']))
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/transaction/government_loan_action_dispatch.js') }}?v={{ filemtime(public_path('js/transaction/government_loan_action_dispatch.js')) }}"></script>
<script src="{{ asset('js/transaction/government_loans.js') }}?v={{ filemtime(public_path('js/transaction/government_loans.js')) }}"></script>
@endsection
