@extends('layouts.app')

@section('title', 'Retention Authorization Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/retention.css') }}">
@endpush

@section('content')
<div class="page-section" id="retentionReportPage" role="tabpanel">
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

            <div id="retentionAuthorizationPanel">
                <div class="retention-report-filters" id="retentionAuthorizationFilters">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1" for="retentionReportStatus">Status</label>
                            <select class="form-select" id="retentionReportStatus">
                                <option value="all">All</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Disapproved</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="completed">Completed</option>
                            </select>
                        </div>
                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1" for="retentionReportDateFrom">Date From</label>
                            <input type="date" class="form-control" id="retentionReportDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                        </div>
                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1" for="retentionReportDateTo">Date To</label>
                            <input type="date" class="form-control" id="retentionReportDateTo" value="{{ now()->format('Y-m-d') }}">
                        </div>
                    </div>
                </div>

                <div class="table-shell">
                    <div class="table-responsive">
                        <div class="table-scroll">
                            <table class="table table-hover align-middle mb-0 retentionReportTable" id="retentionReportTable">
                                <thead>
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
                    <div class="dt-bottom-host" data-table-host="retentionReportTable"></div>
                </div>
            </div>

            <div class="d-none" id="retentionPayrollSummaryPanel">
                <div class="retention-report-filters">
                    <div class="row g-3 align-items-end">
                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryMonth">Month</label>
                            <select class="form-select" id="retentionSummaryMonth">
                                @foreach(range(1, 12) as $month)
                                    <option value="{{ $month }}" @selected(now()->month === $month)>{{ \Carbon\Carbon::create()->month($month)->format('F') }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryYear">Year</label>
                            <input class="form-control" type="number" id="retentionSummaryYear" value="{{ now()->year }}">
                        </div>
                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryScheduleType">Payroll Type</label>
                            <select class="form-select" id="retentionSummaryScheduleType">
                                <option value="regular">Regular Cut-Off</option>
                                <option value="weekly">Weekly</option>
                            </select>
                        </div>
                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1" for="retentionSummaryPeriod">Post Period</label>
                            <select class="form-select" id="retentionSummaryPeriod">
                                <option value="1">15th Cutoff</option>
                                <option value="2">30th Cutoff</option>
                                <option value="3">15th and 30th Cutoff</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-text mt-2">Retention deductions are matched by Year, Month, payroll type, and post period.</div>
                </div>

                <div class="retention-summary-table-shell table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 retentionSummaryTable" id="retentionPayrollSummaryTable">
                            <thead>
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
            </div>
        </div>
    </div>

<div class="modal fade" id="retentionReportDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Retention Authorization Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="retentionReportDetailsBody"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionPrintSettingsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" id="retentionPrintSettingsForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Retention Authorization to Deduct Print Settings</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Company Name</label>
                        <input type="text" class="form-control" name="company_name" id="printCompanyName" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Company Email</label>
                        <input type="email" class="form-control" name="company_email" id="printCompanyEmail">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Company Address</label>
                        <input type="text" class="form-control" name="company_address" id="printCompanyAddress">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Company Contact</label>
                        <input type="text" class="form-control" name="company_contact" id="printCompanyContact">
                    </div>
                    <div class="col-12"><hr class="my-1"><h6 class="mb-0">Authorization to Deduct (ATD) Signatories</h6></div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Employee Label</label>
                        <input type="text" class="form-control" name="atd_employee_label" id="printAtdEmployeeLabel" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Employee Signature Caption</label>
                        <input type="text" class="form-control" name="atd_employee_signature_label" id="printAtdEmployeeSignatureLabel" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Noted By Role Label</label>
                        <input type="text" class="form-control" name="atd_noted_by_label" id="printAtdNotedByLabel" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Noted By Signature Caption</label>
                        <input type="text" class="form-control" name="atd_noted_by_signature_label" id="printAtdNotedBySignatureLabel" required>
                    </div>
                    <div class="col-12"><hr class="my-1"><h6 class="mb-0">Retention Request Form Signatories</h6></div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Approved By Role Label</label>
                        <input type="text" class="form-control" name="rrf_approved_by_label" id="printRrfApprovedByLabel" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Approved By Signature Caption</label>
                        <input type="text" class="form-control" name="rrf_approved_by_signature_label" id="printRrfApprovedBySignatureLabel" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Noted By Role Label</label>
                        <input type="text" class="form-control" name="rrf_noted_by_label" id="printRrfNotedByLabel" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Noted By Name</label>
                        <input type="text" class="form-control" name="rrf_noted_by_name" id="printRrfNotedByName" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Noted By Signature Caption</label>
                        <input type="text" class="form-control" name="rrf_noted_by_signature_label" id="printRrfNotedBySignatureLabel" required>
                    </div>
                    <div class="col-md-12">
                        <div class="d-flex flex-wrap gap-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="1" name="show_logo" id="printShowLogo">
                                <label class="form-check-label" for="printShowLogo">Show Logo</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="1" name="auto_print" id="printAutoPrint">
                                <label class="form-check-label" for="printAutoPrint">Auto Print After Open</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="1" name="show_signature_lines" id="printShowSignatureLines">
                                <label class="form-check-label" for="printShowSignatureLines">Show Signature Lines</label>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label fw-semibold">Footer Notes</label>
                        <textarea class="form-control" name="footer_notes" id="printFooterNotes" rows="3"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" id="btnSavePrintSettings">Save Settings</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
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
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/report/retention.js') }}"></script>
@endpush
