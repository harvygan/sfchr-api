

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/company-loan-approval.css') }}?v={{ filemtime(public_path('assets/css/employee_page/company-loan-approval.css')) }}">
<style>
    #companyLoansPage .table td { vertical-align: middle; }
</style>
@endpush

<div class="page-section" id="companyLoansPage" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header company-loan-page-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div>
                <h5 class="mb-1 fw-semibold">Company Loan Requests</h5>
                <small class="text-muted">Review employee requests and set the payroll repayment schedule when approving.</small>
            </div>
            <div class="company-loan-header-actions">
                @if($canManageCompanyLoanSetup)
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#companyLoanSetupModal"><i class="fas fa-sliders-h me-1" aria-hidden="true"></i>Setup</button>
                @endif
                <input type="search" id="companyLoanSearch" class="form-control table-search" placeholder="Search company loan requests..." aria-label="Search Company Loan requests">
            </div>
        </div>
        <div class="card-body company-loan-page-body">
            <div class="company-loan-filters">
                <div class="company-loan-filter-control">
                    <label class="form-label" for="companyLoanFilterStatus">Status</label>
                    <select class="form-select" id="companyLoanFilterStatus" aria-label="Filter by status">
                        <option value="pending">Pending review</option>
                        <option value="all">All requests</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                    </select>
                </div>
                <p class="company-loan-filter-note mb-0">Approved loans are added to the payroll loan register and deductions begin in the selected month.</p>
            </div>
            <div class="company-loan-table-shell">
                <div class="company-loan-table-viewport">
                    <div class="company-loan-table-scroll table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100" id="companyLoanAdminTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>No.</th>
                                    <th>Employee</th>
                                    <th class="text-end">Requested</th>
                                    <th>Preferred Term</th>
                                    <th>Purpose</th>
                                    <th>Filed</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="companyLoanAdminTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

@include('pages.transaction.partials.company_loan_setup')

<div class="modal fade" id="companyLoanViewModal" tabindex="-1" aria-labelledby="companyLoanViewTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable company-loan-review-dialog">
        <div class="modal-content company-loan-review-modal">
            <div class="modal-header company-loan-review-modal__header">
                <div class="company-loan-review-modal__heading">
                    <span class="company-loan-review-modal__icon"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i></span>
                    <span>
                        <h5 class="modal-title" id="companyLoanViewTitle">Company Loan Review</h5>
                        <small>Review the request and set the payroll repayment terms.</small>
                    </span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body company-loan-review-modal__body" id="companyLoanViewBody">
                <div class="company-loan-review-content"></div>
                <form class="company-loan-review-form" id="companyLoanApprovalForm">
                    @csrf
                    <input type="hidden" id="approvalRequestId">
                    <div class="company-loan-approval-layout">
                        <section class="company-loan-approval-card">
                            <div class="company-loan-approval-card__heading">
                                <span class="company-loan-approval-card__icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></span>
                                <div><h6>Repayment setup</h6><small>Choose how the approved amount will be collected.</small></div>
                            </div>
                            <div class="company-loan-approval-card__body">
                                <div class="company-loan-approval-field-grid">
                                    <div class="company-loan-approval-field">
                                        <label for="approvedAmount">Approved amount</label>
                                        <div class="input-group"><span class="input-group-text">PHP</span><input class="form-control" type="number" name="approved_amount" id="approvedAmount" min="0.01" step="0.01" required></div>
                                    </div>
                                    <div class="company-loan-approval-field">
                                        <label for="companyLoanCoverage">Coverage type</label>
                                        <select class="form-select" name="coverage_type" id="companyLoanCoverage" required>
                                            <option value="cutoff">Regular Cut-Off</option>
                                            <option value="weekly">Weekly</option>
                                        </select>
                                    </div>
                                    <div class="company-loan-approval-field">
                                        <label for="approvedTermMonths">Payable term</label>
                                        <select class="form-select" name="approved_term_months" id="approvedTermMonths" required><option value="">Select an eligible term</option></select>
                                        <small class="text-muted" id="companyLoanTermOptionsMessage">The available term is calculated from the employee payroll schedule.</small>
                                    </div>
                                    <div class="company-loan-approval-field company-loan-approval-field--full" id="companyLoanCutoffPeriodSelection">
                                        <div class="company-loan-period-box">
                                            <label>Regular cut-off periods</label>
                                            <div class="company-loan-period-options">
                                                <label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="1"><span>15th Cut-Off</span></label>
                                                <label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="2"><span>30th Cut-Off</span></label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="company-loan-approval-field company-loan-approval-field--full d-none" id="companyLoanWeeklyPeriodSelection">
                                        <div class="company-loan-period-box">
                                            <div class="d-flex justify-content-between align-items-center mb-2"><label class="mb-0">Weekly periods</label><label class="form-check company-loan-select-all"><input class="form-check-input" type="checkbox" id="companyLoanSelectAllWeeks"> Select all</label></div>
                                            <div class="company-loan-period-options">
                                                @foreach([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                                                    <label class="form-check"><input class="form-check-input company-loan-week" type="checkbox" name="selected_periods[]" value="{{ $week }}"><span>{{ $label }}</span></label>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="company-loan-approval-card">
                            <div class="company-loan-approval-card__heading">
                                <span class="company-loan-approval-card__icon"><i class="fas fa-calendar-check" aria-hidden="true"></i></span>
                                <div><h6>Schedule preview</h6><small>Calculated from the selected payroll periods.</small></div>
                            </div>
                            <div class="company-loan-approval-card__body">
                                <div class="company-loan-approval-field company-loan-approval-field--full">
                                    <label for="companyLoanStartMonth">First deduction month</label>
                                    <input class="form-control" type="month" name="start_month" id="companyLoanStartMonth" min="{{ now()->format('Y-m') }}" value="{{ $defaultStartMonth }}" required>
                                </div>
                                <div class="company-loan-schedule-grid">
                                    <div><label>Start of deduction</label><input class="form-control" id="companyLoanStartCutoff" value="Calculated from selected periods" readonly></div>
                                    <div><label>End month</label><input class="form-control" id="companyLoanEndMonth" readonly></div>
                                    <div><label>End cut-off / week</label><input class="form-control" id="companyLoanEndCutoff" readonly></div>
                                    <div><label>Installments</label><input class="form-control" id="companyLoanInstallmentCount" readonly></div>
                                    <div><label>Regular amortization</label><input class="form-control" id="companyLoanRegularAmortization" readonly></div>
                                    <div><label>Final amortization</label><input class="form-control" id="companyLoanFinalAmortization" readonly></div>
                                </div>
                                <div class="company-loan-amortization-preview" id="companyLoanAmortizationPreview">Select coverage, payroll periods, and Payable Term. The server will calculate the complete deduction schedule.</div>
                            </div>
                        </section>

                        <section class="company-loan-approval-card company-loan-approval-card--full">
                            <div class="company-loan-approval-card__heading">
                                <span class="company-loan-approval-card__icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span>
                                <div><h6>Payroll deduction details</h6><small>Choose the deduction account and add approval remarks.</small></div>
                            </div>
                            <div class="company-loan-approval-card__body">
                                <div class="company-loan-approval-field-grid">
                                    <div class="company-loan-approval-field">
                                        <label for="companyLoanDeduction">Deduction type</label>
                                        <select class="form-select" name="deduction_id" id="companyLoanDeduction" required><option value="">Loading deductions...</option></select>
                                        <small class="text-muted">Company Loans is selected automatically; change it only if needed.</small>
                                    </div>
                                    <div class="company-loan-approval-field">
                                        <label for="monthlyAmortization">Monthly amortization</label>
                                        <div class="input-group"><span class="input-group-text">PHP</span><input class="form-control" type="number" name="monthly_amortization" id="monthlyAmortization" min="0.01" step="0.01" readonly required></div>
                                        <small class="text-muted">Total scheduled amount per month; the regular and final payroll installments are shown above.</small>
                                    </div>
                                    <div class="company-loan-approval-field company-loan-approval-field--full">
                                        <label for="companyLoanRemarks">Review remarks</label>
                                        <textarea class="form-control" name="remarks" id="companyLoanRemarks" rows="2" maxlength="4000" placeholder="Add approval remarks if needed"></textarea>
                                        <div class="company-loan-review-form__error" id="companyLoanDecisionError" role="alert"></div>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>
                </form>
            </div>
            <div class="modal-footer company-loan-review-modal__footer" id="companyLoanViewFooter"></div>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.companyLoanAdminConfig = {
    routes: {
        list: @json(route($companyLoanRoutePrefix . '.list')),
        deductions: @json(route($companyLoanRoutePrefix . '.deductions')),
        preview: @json(route($companyLoanRoutePrefix . '.preview', ['id' => '__ID__'])),
        termOptions: @json(route($companyLoanRoutePrefix . '.term_options', ['id' => '__ID__'])),
        approve: @json(route($companyLoanRoutePrefix . '.approve', ['id' => '__ID__'])),
        reject: @json(route($companyLoanRoutePrefix . '.reject', ['id' => '__ID__']))
        ,letter: @json(route($companyLoanRoutePrefix . '.letter', ['id' => '__ID__']))
        ,histories: @json(route($companyLoanRoutePrefix . '.histories', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    canApprove: @json($canApproveCompanyLoan),
    canReject: @json($canRejectCompanyLoan),
    defaultStartMonth: @json($defaultStartMonth)
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/company_loans.js') }}?v={{ filemtime(public_path('js/transaction/company_loans.js')) }}"></script>
@endpush
