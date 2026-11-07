@extends('layouts.app')

@section('title', 'Retention Authorization Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/retention.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/shared/utility_filter_grid.css') }}?v={{ filemtime(public_path('assets/css/shared/utility_filter_grid.css')) }}">
@endpush

@section('content')
<div class="page-section transaction-dtr-pagination-page" id="retentionReportPage" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold" id="retentionReportTitle">Retention Authorization Report</h5>
                <small class="text-muted" id="retentionReportSubtitle">Monitor Authorization to Deduct requests and print historical Authorization to Deduct forms from snapshots.</small>
            </div>
            <div class="retention-report-toolbar d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <div class="dropdown">
                    <button class="btn btn-outline-success btn-sm" data-bs-toggle="dropdown" type="button">
                        <i class="bi bi-download me-1"></i>Download <i class="bi bi-chevron-down ms-1"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><button class="dropdown-item" type="button" id="btnRetentionExportExcel">Excel</button></li>
                        <li><button class="dropdown-item" type="button" id="btnRetentionExportPdf">PDF</button></li>
                    </ul>
                </div>

                @can('report retention report settings manage')
                    <button type="button" class="btn btn-outline-primary btn-sm" id="btnRetentionReportSettings">
                        <i class="bi bi-gear me-1"></i>Report Settings
                    </button>
                @endcan

                @can('report retention print settings manage')
                    <button type="button" class="btn btn-outline-primary btn-sm" id="btnRetentionPrintSettings">
                        <i class="bi bi-printer me-1"></i>Print Settings
                    </button>
                @endcan
                <input type="text" class="form-control form-control-sm table-search" id="retentionReportSearch" placeholder="Search reference or employee...">
            </div>
        </div>
        <div class="card-body p-3">
            <div id="retentionAuthorizationPanel">
                <div class="retention-report-filters" id="retentionAuthorizationFilters">
                    <div class="retention-report-filter-grid hrmis-utility-filter-grid hrmis-utility-filter-grid--6">
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionReportStatus">Status</label>
                            <select class="form-select" id="retentionReportStatus">
                                <option value="all">All</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Disapproved</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="completed">Completed</option>
                                <option value="stopped">Stopped</option>
                            </select>
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionReportDateFrom">Date From</label>
                            <input type="date" class="form-control" id="retentionReportDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionReportDateTo">Date To</label>
                            <input type="date" class="form-control" id="retentionReportDateTo" value="{{ now()->format('Y-m-d') }}">
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionReportBranch">Branch</label>
                            <select class="form-select" id="retentionReportBranch">
                                <option value="">All Branches</option>
                                @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionReportDepartment">Department</label>
                            <select class="form-select" id="retentionReportDepartment">
                                <option value="">All Departments</option>
                                @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="retention-report-filter-field d-flex align-items-end">
                            <button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="retentionReportResetFilters">Reset Filters</button>
                        </div>
                    </div>
                </div>

                <div class="retention-report-tabs-host" data-retention-tabs-host="authorization">
                    <ul class="nav nav-tabs retention-report-tabs mb-3" id="retentionReportTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" type="button" role="tab" aria-selected="true" data-retention-mode="authorization">
                                Authorization Report
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" type="button" role="tab" aria-selected="false" data-retention-mode="summary">
                                Payroll Deduction Summary
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="retention-table-card">
                    <div class="retention-table-responsive">
                        <div class="retention-table-scroll">
                            <table class="table table-hover align-middle mb-0 w-100 retentionReportTable" id="retentionReportTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th>Reference No.</th>
                                        <th>Employee</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Approval Date</th>
                                        <th>Created By</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="retentionReportTable" data-page-window="adjacent"></div>
                </div>
            </div>

            <div class="d-none" id="retentionPayrollSummaryPanel">
                <div class="retention-report-filters">
                    <div class="retention-report-filter-grid hrmis-utility-filter-grid hrmis-utility-filter-grid--7">
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryMonth">Month</label>
                            <select class="form-select" id="retentionSummaryMonth">
                                @foreach(range(1, 12) as $month)
                                    <option value="{{ $month }}" @selected(now()->month === $month)>{{ \Carbon\Carbon::create()->month($month)->format('F') }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryYear">Year</label>
                            <input class="form-control" type="number" id="retentionSummaryYear" value="{{ now()->year }}">
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryScheduleType">Payroll Type</label>
                            <select class="form-select" id="retentionSummaryScheduleType">
                                <option value="regular">Regular Cut-Off</option>
                                <option value="weekly">Weekly</option>
                            </select>
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryPeriod">Post Period</label>
                            <select class="form-select" id="retentionSummaryPeriod">
                                <option value="1">15th Cutoff</option>
                                <option value="2">30th Cutoff</option>
                                <option value="3">15th and 30th Cutoff</option>
                            </select>
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryBranch">Branch</label>
                            <select class="form-select" id="retentionSummaryBranch">
                                <option value="">All Branches</option>
                                @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="retention-report-filter-field">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryDepartment">Department</label>
                            <select class="form-select" id="retentionSummaryDepartment">
                                <option value="">All Departments</option>
                                @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="retention-report-filter-field d-flex align-items-end">
                            <button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="retentionSummaryResetFilters">Reset Filters</button>
                        </div>
                    </div>
                    <div class="form-text mt-2">Retention deductions are matched by Year, Month, payroll type, and post period.</div>
                </div>

                <div class="retention-report-tabs-host" data-retention-tabs-host="summary"></div>

                <div class="retention-table-card retention-summary-table-card">
                    <div class="retention-table-responsive">
                        <div class="retention-table-scroll">
                            <table class="table table-hover align-middle mb-0 w-100 retentionSummaryTable" id="retentionPayrollSummaryTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th>Employee No.</th>
                                        <th>Name</th>
                                        <th>Type of Retention</th>
                                        <th class="text-end">Retention Amount</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                                <tfoot>
                                    <tr>
                                        <th colspan="3" class="text-end">Total</th>
                                        <th class="text-end" id="retentionPayrollSummaryTotal">0.00</th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="retentionPayrollSummaryTable" data-page-window="adjacent"></div>
                </div>
            </div>
        </div>
    </div>

<div class="modal fade" id="retentionReportDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header retention-report-modal-header">
                <div class="retention-report-modal-title retention-details-modal-title">
                    <div class="retention-report-modal-icon retention-details-modal-icon"><i class="fas fa-piggy-bank" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="modal-title">Retention Authorization Details</h4>
                        <small>Review the authorization snapshot, payroll schedule, and audit history.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body retention-report-details-body" id="retentionReportDetailsBody"></div>
            <div class="modal-footer retention-report-modal-footer">
                @can('report retention print')
                    <a href="#" class="btn btn-outline-secondary" id="btnRetentionReportDetailsPrint" target="_blank" rel="noopener">
                        <i class="fas fa-print me-1" aria-hidden="true"></i>Print
                    </a>
                @endcan
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionPrintSettingsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" id="retentionPrintSettingsForm">
            @csrf
            <div class="modal-header retention-report-modal-header">
                <div class="retention-report-modal-title retention-details-modal-title">
                    <div class="retention-report-modal-icon retention-details-modal-icon"><i class="fas fa-print" aria-hidden="true"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold">Retention Authorization to Deduct Print Settings</h5>
                        <small>Configure the company details and signatories used on printed retention forms.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body retention-settings-modal-body">
                <div class="retention-settings-layout">
                    <section class="retention-settings-card">
                        <div class="retention-settings-card-header">
                            <div class="retention-settings-card-icon"><i class="fas fa-building" aria-hidden="true"></i></div>
                            <div>
                                <h6>Company information</h6>
                                <small>Details shown in the printed retention forms.</small>
                            </div>
                        </div>
                        <div class="retention-settings-card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printCompanyName">Company Name</label>
                                    <input type="text" class="form-control" name="company_name" id="printCompanyName" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printCompanyEmail">Company Email</label>
                                    <input type="email" class="form-control" name="company_email" id="printCompanyEmail">
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label fw-semibold" for="printCompanyAddress">Company Address</label>
                                    <input type="text" class="form-control" name="company_address" id="printCompanyAddress">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold" for="printCompanyContact">Company Contact</label>
                                    <input type="text" class="form-control" name="company_contact" id="printCompanyContact">
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="retention-settings-card">
                        <div class="retention-settings-card-header">
                            <div class="retention-settings-card-icon"><i class="fas fa-file-signature" aria-hidden="true"></i></div>
                            <div>
                                <h6>Authorization to Deduct signatories</h6>
                                <small>Labels and captions used on the ATD form.</small>
                            </div>
                        </div>
                        <div class="retention-settings-card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printAtdEmployeeLabel">Employee Label</label>
                                    <input type="text" class="form-control" name="atd_employee_label" id="printAtdEmployeeLabel" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printAtdEmployeeSignatureLabel">Employee Signature Caption</label>
                                    <input type="text" class="form-control" name="atd_employee_signature_label" id="printAtdEmployeeSignatureLabel" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printAtdNotedByLabel">Noted By Role Label</label>
                                    <input type="text" class="form-control" name="atd_noted_by_label" id="printAtdNotedByLabel" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printAtdNotedBySignatureLabel">Noted By Signature Caption</label>
                                    <input type="text" class="form-control" name="atd_noted_by_signature_label" id="printAtdNotedBySignatureLabel" required>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="retention-settings-card">
                        <div class="retention-settings-card-header">
                            <div class="retention-settings-card-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></div>
                            <div>
                                <h6>Retention request form signatories</h6>
                                <small>Approval and notation labels used on the withdrawal form.</small>
                            </div>
                        </div>
                        <div class="retention-settings-card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printRrfApprovedByLabel">Approved By Role Label</label>
                                    <input type="text" class="form-control" name="rrf_approved_by_label" id="printRrfApprovedByLabel" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printRrfApprovedBySignatureLabel">Approved By Signature Caption</label>
                                    <input type="text" class="form-control" name="rrf_approved_by_signature_label" id="printRrfApprovedBySignatureLabel" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printRrfNotedByLabel">Noted By Role Label</label>
                                    <input type="text" class="form-control" name="rrf_noted_by_label" id="printRrfNotedByLabel" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printRrfNotedByName">Noted By Name</label>
                                    <input type="text" class="form-control" name="rrf_noted_by_name" id="printRrfNotedByName" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="printRrfNotedBySignatureLabel">Noted By Signature Caption</label>
                                    <input type="text" class="form-control" name="rrf_noted_by_signature_label" id="printRrfNotedBySignatureLabel" required>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="retention-settings-card">
                        <div class="retention-settings-card-header">
                            <div class="retention-settings-card-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></div>
                            <div>
                                <h6>Print behavior</h6>
                                <small>Choose what appears and happens when a form is opened.</small>
                            </div>
                        </div>
                        <div class="retention-settings-card-body">
                            <div class="row g-3 align-items-start">
                                <div class="col-lg-8">
                                    <div class="retention-settings-option-grid">
                                        <label class="retention-settings-option" for="printShowLogo">
                                            <input class="form-check-input" type="checkbox" value="1" name="show_logo" id="printShowLogo">
                                            <span><strong>Show logo</strong><small>Display the company logo on printed forms.</small></span>
                                        </label>
                                        <label class="retention-settings-option" for="printAutoPrint">
                                            <input class="form-check-input" type="checkbox" value="1" name="auto_print" id="printAutoPrint">
                                            <span><strong>Auto print after open</strong><small>Start the browser print dialog automatically.</small></span>
                                        </label>
                                        <label class="retention-settings-option" for="printShowSignatureLines">
                                            <input class="form-check-input" type="checkbox" value="1" name="show_signature_lines" id="printShowSignatureLines">
                                            <span><strong>Show signature lines</strong><small>Include signature lines on the printed form.</small></span>
                                        </label>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <label class="form-label fw-semibold" for="printFooterNotes">Footer Notes</label>
                                    <textarea class="form-control" name="footer_notes" id="printFooterNotes" rows="4" placeholder="Optional notes shown at the bottom of the form."></textarea>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
            <div class="modal-footer retention-report-modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
                <button type="submit" class="btn btn-primary" id="btnSavePrintSettings">
                    <i class="fas fa-save me-1" aria-hidden="true"></i>Save Settings
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('report.retention.list')),
        show: @json(route('report.retention.show', ['id' => '__ID__'])),
        print: @json(route('report.retention.print', ['id' => '__ID__'])),
        printSettings: @json(route('report.retention.print_settings')),
        savePrintSettings: @json(route('report.retention.print_settings.save')),
        transactions: @json(route('report.retention.transactions', ['employeeId' => '__ID__']))
        ,breakdown: @json(route('report.retention.breakdown', ['id' => '__ID__']))
        ,payrollSummary: @json(route('report.retention.payroll_summary'))
        ,payrollSummaryExcel: @json(route('report.retention.payroll_summary.excel'))
        ,payrollSummaryPdf: @json(route('report.retention.payroll_summary.pdf'))
        ,authorizationExcel: @json(route('report.retention.authorization.excel'))
        ,authorizationPdf: @json(route('report.retention.authorization.pdf'))
        ,reportSettings: @json(route('report.retention.payroll_summary.settings'))
        ,saveReportSettings: @json(route('report.retention.payroll_summary.settings.save'))
    },
    permissions: {
        print: @json(auth()->user()?->can('report retention print') ?? false),
        managePrintSettings: @json(auth()->user()?->can('report retention print settings manage') ?? false)
        ,manageReportSettings: @json(auth()->user()?->can('report retention report settings manage') ?? false)
    },
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'utilities.employee.retention' },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/report/retention.js') }}"></script>
@endpush
