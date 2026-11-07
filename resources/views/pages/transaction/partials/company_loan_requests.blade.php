

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/company-loan-approval.css') }}?v={{ filemtime(public_path('assets/css/employee_page/company-loan-approval.css')) }}">
<style>
    #companyLoansPage .table td { vertical-align: middle; }
    #companyLoansPage #companyLoanAdditionalSearch { width: 320px; max-width: min(42vw, 100%); min-height: 40px; border-color: #dce3eb; border-radius: 8px; }
    #companyLoansPage .cash-advance-tabs { border-bottom: 1px solid #dfe6ee; gap: 4px; }
    #companyLoansPage .cash-advance-tabs .nav-link { border: 1px solid transparent; color: #667085; font-weight: 600; padding: 10px 16px; }
    #companyLoansPage .cash-advance-tabs .nav-link.active { border-color: #dfe6ee #dfe6ee #fff; color: #1769ff; background: #fff; }
    #companyLoanAdditionalReviewModal .modal-content, #companyLoanAdditionalRejectModal .modal-content { border: 0; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 70px rgba(15,23,42,.22); }
    #companyLoanAdditionalReviewModal .modal-header, #companyLoanAdditionalRejectModal .modal-header { padding: 20px 24px; border-bottom: 1px solid #e7edf4; background: #fff; }
    #companyLoanAdditionalReviewModal .modal-body, #companyLoanAdditionalRejectModal .modal-body { padding: 20px 24px 24px; background: #f5f8fc; }
    #companyLoanAdditionalReviewModal .modal-footer, #companyLoanAdditionalRejectModal .modal-footer { gap: 8px; padding: 14px 24px; background: #fff; }
    #companyLoanAdditionalReviewModal .approval-modal-title { display: flex; align-items: center; gap: 14px; }
    #companyLoanAdditionalReviewModal .approval-modal-icon { display: inline-flex; width: 44px; height: 44px; flex: 0 0 auto; align-items: center; justify-content: center; border-radius: 13px; color: #1769ff; background: #eaf2ff; }
    #companyLoanAdditionalReviewModal .cash-advance-approval-summary { padding: 18px 20px; border: 1px solid #d8e7fb; border-radius: 16px; background: #eef5ff; }
    #companyLoanAdditionalReviewModal .approval-summary-top, #companyLoanAdditionalReviewModal .approval-summary-employee { display: flex; align-items: center; gap: 12px; }
    #companyLoanAdditionalReviewModal .approval-summary-top { justify-content: space-between; }
    #companyLoanAdditionalReviewModal .approval-summary-avatar, #companyLoanAdditionalReviewModal .approval-card-icon { display: inline-flex; flex: 0 0 auto; align-items: center; justify-content: center; border-radius: 12px; color: #1769ff; background: #fff; }
    #companyLoanAdditionalReviewModal .approval-summary-avatar { width: 42px; height: 42px; }
    #companyLoanAdditionalReviewModal .approval-card-icon { width: 36px; height: 36px; border-radius: 10px; background: #eaf2ff; }
    #companyLoanAdditionalReviewModal .approval-summary-eyebrow, #companyLoanAdditionalReviewModal .approval-summary-label { color: #667085; font-size: .72rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
    #companyLoanAdditionalReviewModal .approval-summary-name { color: #172338; font-size: 1.08rem; font-weight: 700; }
    #companyLoanAdditionalReviewModal .approval-summary-request-id { color: #667085; font-size: .82rem; }
    #companyLoanAdditionalReviewModal .approval-summary-amount { text-align: right; }
    #companyLoanAdditionalReviewModal .approval-summary-amount strong { color: #1769ff; font-size: 1.7rem; }
    #companyLoanAdditionalReviewModal .approval-summary-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 14px 20px; margin-top: 16px; padding-top: 16px; border-top: 1px solid rgba(23,105,255,.16); }
    #companyLoanAdditionalReviewModal .approval-summary-value { margin-top: 4px; color: #27364d; font-size: .92rem; font-weight: 600; line-height: 1.4; }
    #companyLoanAdditionalReviewModal .approval-summary-value--muted { color: #667085; font-weight: 500; }
    #companyLoanAdditionalReviewModal .cash-advance-approval-card { overflow: hidden; border: 1px solid #e1e8f0; border-radius: 16px; background: #fff; }
    #companyLoanAdditionalReviewModal .approval-card-heading { display: flex; align-items: flex-start; gap: 10px; padding: 16px 18px; }
    #companyLoanAdditionalReviewModal .approval-card-heading h6 { margin: 0; color: #172338; font-weight: 700; }
    #companyLoanAdditionalReviewModal .approval-card-body { padding: 18px; border-top: 1px solid #edf1f5; }
    @media(max-width:575.98px) { #companyLoanAdditionalReviewModal .modal-header,#companyLoanAdditionalReviewModal .modal-body,#companyLoanAdditionalReviewModal .modal-footer,#companyLoanAdditionalRejectModal .modal-header,#companyLoanAdditionalRejectModal .modal-body,#companyLoanAdditionalRejectModal .modal-footer { padding-left: 14px; padding-right: 14px; } #companyLoanAdditionalReviewModal .approval-summary-grid { grid-template-columns: 1fr; } }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/shared/utility_filter_grid.css') }}?v={{ filemtime(public_path('assets/css/shared/utility_filter_grid.css')) }}">
@endpush

<div class="page-section" id="companyLoansPage" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header company-loan-page-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div>
                <h5 class="mb-1 fw-semibold">Company Loan Requests</h5>
                <small class="text-muted" id="companyLoanPageSubtitle">Review employee requests and set the payroll repayment schedule when approving.</small>
            </div>
            <div class="company-loan-header-actions">
                <span id="companyLoanMainControls"><input type="search" id="companyLoanSearch" class="form-control table-search" placeholder="Search company loan requests..." aria-label="Search Company Loan requests"></span>
                <span id="companyLoanAdditionalControls" class="d-none"><input type="search" id="companyLoanAdditionalSearch" class="form-control table-search" placeholder="Search requests..." aria-label="Search additional deduction requests"></span>
            </div>
        </div>
        <div class="card-body company-loan-page-body">
            <div class="company-loan-filters hrmis-utility-filter-grid hrmis-utility-filter-grid--4" id="companyLoanMainFilters">
                <div class="company-loan-filter-control">
                    <label class="form-label" for="companyLoanFilterStatus">Status</label>
                    <select class="form-select" id="companyLoanFilterStatus" aria-label="Filter by status">
                        <option value="all" selected>All requests</option>
                        <option value="pending">Pending review</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                    </select>
                </div>
                <div class="company-loan-filter-control">
                    <label class="form-label" for="companyLoanFilterBranch">Branch</label>
                    <select class="form-select" id="companyLoanFilterBranch">
                        <option value="">All Branches</option>
                        @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                    </select>
                </div>
                <div class="company-loan-filter-control">
                    <label class="form-label" for="companyLoanFilterDepartment">Department</label>
                    <select class="form-select" id="companyLoanFilterDepartment">
                        <option value="">All Departments</option>
                        @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                    </select>
                </div>
                <button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="companyLoanResetFilters">Reset Filters</button>
                <p class="company-loan-filter-note mb-0">Approved loans are added to the payroll loan register and deductions begin in the selected month.</p>
            </div>
            <div class="company-loan-filters hrmis-utility-filter-grid hrmis-utility-filter-grid--4 d-none" id="companyLoanAdditionalFilters" aria-hidden="true">
                <div class="company-loan-filter-control"><label class="form-label" for="companyLoanAdditionalStatus">Status</label>
                    <select class="form-select" id="companyLoanAdditionalStatus"><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Disapproved</option><option value="all">All</option></select>
                </div>
                <div class="company-loan-filter-control">
                    <label class="form-label" for="companyLoanAdditionalBranch">Branch</label>
                    <select class="form-select" id="companyLoanAdditionalBranch">
                        <option value="">All Branches</option>
                        @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                    </select>
                </div>
                <div class="company-loan-filter-control">
                    <label class="form-label" for="companyLoanAdditionalDepartment">Department</label>
                    <select class="form-select" id="companyLoanAdditionalDepartment">
                        <option value="">All Departments</option>
                        @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                    </select>
                </div>
                <button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="companyLoanAdditionalResetFilters">Reset Filters</button>
            </div>
            <ul class="nav nav-tabs cash-advance-tabs" id="companyLoanViewTabs" role="tablist">
                <li class="nav-item" role="presentation"><button type="button" class="nav-link active" id="companyLoanRequestsTab" role="tab" aria-controls="companyLoanRequestsView" aria-selected="true">Company Loan Requests</button></li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link position-relative" id="companyLoanAdditionalTab" role="tab" aria-controls="companyLoanAdditionalView" aria-selected="false" data-live-notification-category="company_loan_additional">
                        Additional Deduction Requests
                        @if($additionalCompanyLoanDeductionHasUnread ?? false)
                            <span class="rb-tile-dot" data-notification-dot-category="company_loan_additional" aria-label="New additional Company Loan deduction requests"></span>
                        @endif
                    </button>
                </li>
            </ul>
            <div id="companyLoanRequestsView" class="company-loan-view" role="tabpanel">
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
                                    <th>Reason</th>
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
            <div id="companyLoanAdditionalView" class="company-loan-view d-none" role="tabpanel" aria-hidden="true">
                <div class="company-loan-table-shell">
                    <div class="company-loan-table-viewport"><div class="company-loan-table-scroll table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100" id="companyLoanAdditionalTable">
                            <thead class="table-light text-uppercase small"><tr>
                                <th>No.</th><th>Request</th><th>Employee</th><th>Company Loan</th><th>Approved Loan</th><th>Balance</th><th>Base</th><th>Current Additional</th><th>Requested</th><th>Effective Period</th><th>Status</th><th>Request Date</th><th class="text-end">Action</th>
                            </tr></thead><tbody></tbody>
                        </table>
                    </div></div>
                    <div class="dt-bottom-host" data-table-host="companyLoanAdditionalTable" data-page-window="adjacent"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="companyLoanAdditionalReviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="companyLoanAdditionalReviewForm">
            @csrf
            <input type="hidden" id="companyLoanAdditionalReviewId">
            <div class="modal-header">
                <div class="approval-modal-title"><span class="approval-modal-icon"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i></span><span><h5 class="modal-title fw-semibold mb-0">Review Additional Deduction</h5><small class="text-muted">Confirm the recurring amount and first payroll period.</small></span></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-md-4">
                <div class="cash-advance-approval-summary mb-3" id="companyLoanAdditionalReviewSummary"></div>
                <section class="cash-advance-approval-card">
                    <div class="approval-card-heading"><span class="approval-card-icon"><i class="fas fa-calendar-check" aria-hidden="true"></i></span><div><h6>Payroll deduction</h6><small>HR reviews this request directly.</small></div></div>
                    <div class="approval-card-body"><div class="row g-3">
                        <div class="col-md-5"><label class="form-label fw-semibold" for="companyLoanAdditionalApprovedAmount">Approved additional amount</label><div class="input-group"><span class="input-group-text">PHP</span><input class="form-control" type="number" min="0.01" step="0.01" name="approved_amount" id="companyLoanAdditionalApprovedAmount" required></div><small class="text-muted">Per payroll deduction.</small></div>
                        <div class="col-md-7"><label class="form-label fw-semibold" for="companyLoanAdditionalApprovedPeriod">Effective payroll period</label><select class="form-select" name="approved_effective_period" id="companyLoanAdditionalApprovedPeriod" required><option value="">Select an available period</option></select></div>
                        <div class="col-12"><label class="form-label fw-semibold" for="companyLoanAdditionalReviewerRemarks">HR remarks</label><textarea class="form-control" rows="3" maxlength="4000" name="reviewer_remarks" id="companyLoanAdditionalReviewerRemarks" placeholder="Optional remarks"></textarea></div>
                    </div></div>
                </section>
            </div>
            <div class="modal-footer approval-decision-footer"><button type="button" class="btn btn-outline-danger" id="companyLoanAdditionalRejectButton"><i class="fas fa-ban me-1" aria-hidden="true"></i> Disapprove</button><button type="submit" class="btn btn-success"><i class="fas fa-check me-1" aria-hidden="true"></i> Approve</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="companyLoanAdditionalRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered"><form class="modal-content" id="companyLoanAdditionalRejectForm">
        @csrf<input type="hidden" id="companyLoanAdditionalRejectId">
        <div class="modal-header"><h5 class="modal-title fw-semibold">Disapprove Additional Deduction</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><label class="form-label fw-semibold" for="companyLoanAdditionalRejectReason">Reason</label><textarea class="form-control" id="companyLoanAdditionalRejectReason" name="rejection_reason" rows="4" maxlength="4000" required></textarea><label class="form-label fw-semibold mt-3" for="companyLoanAdditionalRejectRemarks">HR remarks</label><textarea class="form-control" id="companyLoanAdditionalRejectRemarks" name="reviewer_remarks" rows="2" maxlength="4000"></textarea></div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger">Disapprove</button></div>
    </form></div>
</div>

<div class="modal fade" id="companyLoanViewModal" tabindex="-1" aria-labelledby="companyLoanViewTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable company-loan-review-dialog cash-advance-approval-dialog">
        <div class="modal-content company-loan-review-modal">
            <div class="modal-header company-loan-review-modal__header">
                <div class="details-modal-title company-loan-review-modal__heading">
                    <span class="details-modal-icon company-loan-review-modal__icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span>
                    <span>
                        <h4 class="modal-title fw-semibold mb-0" id="companyLoanViewTitle">Company Loan Review</h4>
                        <small id="companyLoanViewSubtitle">Review request information, approval status, and payroll repayment.</small>
                    </span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body company-loan-review-modal__body" id="companyLoanViewBody">
                <div class="company-loan-review-content"></div>
                <form class="company-loan-review-form cash-advance-approval-form" id="companyLoanApprovalForm">
                    @csrf
                    <input type="hidden" id="approvalRequestId">
                    <div class="company-loan-approval-layout cash-advance-approval-layout">
                        <section class="company-loan-approval-card cash-advance-approval-card">
                            <div class="company-loan-approval-card__heading approval-card-heading">
                                <span class="company-loan-approval-card__icon approval-card-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></span>
                                <div><h6>Repayment setup</h6><small>Choose how the approved amount will be collected.</small></div>
                            </div>
                            <div class="company-loan-approval-card__body approval-card-body">
                                <div class="company-loan-approval-field-grid approval-field-grid">
                                    <div class="company-loan-approval-field approval-field">
                                        <label class="approval-field-label" for="approvedAmount">Approved amount</label>
                                        <div class="input-group"><span class="input-group-text">PHP</span><input class="form-control" type="number" name="approved_amount" id="approvedAmount" min="0.01" step="0.01" required></div>
                                    </div>
                                    <div class="company-loan-approval-field approval-field">
                                        <label class="approval-field-label" for="companyLoanCoverage">Coverage type</label>
                                        <select class="form-select" name="coverage_type" id="companyLoanCoverage" required>
                                            <option value="cutoff">Regular Cut-Off</option>
                                            <option value="weekly">Weekly</option>
                                        </select>
                                    </div>
                                    <div class="company-loan-approval-field approval-field">
                                        <label class="approval-field-label" for="approvedTermMonths">Payable term</label>
                                        <input class="form-control" type="number" name="approved_term_months" id="approvedTermMonths" min="1" step="1" inputmode="numeric" placeholder="Enter repayment term in months" required>
                                    </div>
                                    <div class="company-loan-approval-field company-loan-approval-field--full approval-field approval-field--full" id="companyLoanCutoffPeriodSelection">
                                        <div class="company-loan-period-box approval-period-box">
                                            <label class="approval-field-label">Regular cut-off periods</label>
                                            <div class="company-loan-period-options approval-period-options">
                                                <label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="1"><span>15th Cut-Off</span></label>
                                                <label class="form-check"><input class="form-check-input" type="checkbox" name="selected_periods[]" value="2"><span>30th Cut-Off</span></label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="company-loan-approval-field company-loan-approval-field--full approval-field approval-field--full d-none" id="companyLoanWeeklyPeriodSelection">
                                        <div class="company-loan-period-box approval-period-box">
                                            <div class="d-flex justify-content-between align-items-center mb-2"><label class="approval-field-label mb-0">Weekly periods</label><label class="form-check company-loan-select-all approval-select-all"><input class="form-check-input" type="checkbox" id="companyLoanSelectAllWeeks"> Select all</label></div>
                                            <div class="company-loan-period-options approval-period-options">
                                                @foreach([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                                                    <label class="form-check"><input class="form-check-input company-loan-week" type="checkbox" name="selected_periods[]" value="{{ $week }}"><span>{{ $label }}</span></label>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="company-loan-approval-card cash-advance-approval-card">
                            <div class="company-loan-approval-card__heading approval-card-heading">
                                <span class="company-loan-approval-card__icon approval-card-icon"><i class="fas fa-calendar-check" aria-hidden="true"></i></span>
                                <div><h6>Schedule preview</h6><small>Calculated from the selected payroll periods.</small></div>
                            </div>
                            <div class="company-loan-approval-card__body approval-card-body">
                                <div class="company-loan-approval-field company-loan-approval-field--full approval-field approval-field--full mb-3">
                                    <label class="approval-field-label" for="companyLoanStartMonth">First deduction month</label>
                                    <input class="form-control" type="month" name="start_month" id="companyLoanStartMonth" min="{{ now()->format('Y-m') }}" value="{{ $defaultStartMonth }}" required>
                                </div>
                                <div class="company-loan-schedule-grid approval-schedule-grid">
                                    <div class="approval-field approval-schedule-field"><label class="approval-field-label">Start of deduction</label><input class="form-control" id="companyLoanStartCutoff" value="Calculated from selected periods" readonly></div>
                                    <div class="approval-field approval-schedule-field"><label class="approval-field-label">End month</label><input class="form-control" id="companyLoanEndMonth" readonly></div>
                                    <div class="approval-field approval-schedule-field"><label class="approval-field-label">End cut-off / week</label><input class="form-control" id="companyLoanEndCutoff" readonly></div>
                                    <div class="approval-field approval-schedule-field"><label class="approval-field-label">Installments</label><input class="form-control" id="companyLoanInstallmentCount" readonly></div>
                                    <div class="approval-field approval-schedule-field"><label class="approval-field-label">Regular amortization</label><input class="form-control" id="companyLoanRegularAmortization" readonly></div>
                                    <div class="approval-field approval-schedule-field"><label class="approval-field-label">Final amortization</label><input class="form-control" id="companyLoanFinalAmortization" readonly></div>
                                </div>
                                <div class="company-loan-amortization-preview cash-advance-approval-preview" id="companyLoanAmortizationPreview">Select coverage, payroll periods, and Payable Term. The server will calculate the complete deduction schedule.</div>
                            </div>
                        </section>

                        <section class="company-loan-approval-card company-loan-approval-card--full cash-advance-approval-card cash-advance-approval-card--full">
                            <div class="company-loan-approval-card__heading approval-card-heading">
                                <span class="company-loan-approval-card__icon approval-card-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span>
                                <div><h6>Payroll deduction details</h6><small>Choose the deduction account and add approval remarks.</small></div>
                            </div>
                            <div class="company-loan-approval-card__body approval-card-body">
                                <div class="company-loan-approval-field-grid approval-field-grid">
                                    <div class="company-loan-approval-field approval-field">
                                        <label class="approval-field-label" for="companyLoanDeduction">Deduction type</label>
                                        <select class="form-select" name="deduction_id" id="companyLoanDeduction" required><option value="">Loading deductions...</option></select>
                                        <small class="text-muted">Company Loans is selected automatically; change it only if needed.</small>
                                    </div>
                                    <div class="company-loan-approval-field approval-field">
                                        <label class="approval-field-label" for="monthlyAmortization">Monthly amortization</label>
                                        <div class="input-group"><span class="input-group-text">PHP</span><input class="form-control" type="number" name="monthly_amortization" id="monthlyAmortization" min="0.01" step="0.01" readonly required></div>
                                        <small class="text-muted">Total scheduled amount per month; the regular and final payroll installments are shown above.</small>
                                    </div>
                                    <div class="company-loan-approval-field company-loan-approval-field--full approval-field approval-field--full">
                                        <label class="approval-field-label" for="companyLoanRemarks">Review remarks</label>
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
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'utilities.transaction.company_loans' },
    routes: {
        list: @json(route($companyLoanRoutePrefix . '.list')),
        deductions: @json(route($companyLoanRoutePrefix . '.deductions')),
        preview: @json(route($companyLoanRoutePrefix . '.preview', ['id' => '__ID__'])),
        termOptions: @json(route($companyLoanRoutePrefix . '.term_options', ['id' => '__ID__'])),
        approve: @json(route($companyLoanRoutePrefix . '.approve', ['id' => '__ID__'])),
        reject: @json(route($companyLoanRoutePrefix . '.reject', ['id' => '__ID__']))
        ,letter: @json(route($companyLoanRoutePrefix . '.letter', ['id' => '__ID__']))
        ,histories: @json(route($companyLoanRoutePrefix . '.histories', ['id' => '__ID__']))
        ,projectedAmortization: @json(route($companyLoanRoutePrefix . '.projected_amortization', ['id' => '__ID__']))
        ,additionalRequests: @json(route($companyLoanRoutePrefix . '.additional_deduction_requests'))
        ,additionalCutoffs: @json(route($companyLoanRoutePrefix . '.additional_deduction_cutoffs', ['id' => '__ID__']))
        ,additionalApprove: @json(route($companyLoanRoutePrefix . '.additional_deduction_approve', ['id' => '__ID__']))
        ,additionalReject: @json(route($companyLoanRoutePrefix . '.additional_deduction_reject', ['id' => '__ID__']))
        ,additionalRead: @json(route('backoffice.notifications.company-loan-additional.read'))
    },
    csrfToken: @json(csrf_token()),
    canApprove: @json($canApproveCompanyLoan),
    canReject: @json($canRejectCompanyLoan),
    canApproveAdditional: @json($canApproveCompanyLoanAdditionalDeduction),
    canRejectAdditional: @json($canRejectCompanyLoanAdditionalDeduction),
    defaultStartMonth: @json($defaultStartMonth)
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/transaction/company_loans.js') }}?v={{ filemtime(public_path('js/transaction/company_loans.js')) }}"></script>
@endpush
