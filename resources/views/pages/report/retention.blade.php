@extends('layouts.app')

@section('title', 'Retention Authorization Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    #retentionReportSearch {
        width: 280px;
    }

    #retentionReportPage .retention-report-toolbar {
        flex: 0 1 auto;
        min-height: 0;
    }

    .retention-report-filters {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 12px;
        padding: 14px;
        margin-bottom: 14px;
    }

    .retention-report-filters .form-select,
    .retention-report-filters .form-control {
        height: 38px;
    }

    #retentionReportTable {
        width: 100% !important;
        margin: 0 !important;
    }

    #retentionReportTable th,
    #retentionReportTable td {
        white-space: nowrap;
        vertical-align: middle;
        font-size: .92rem;
    }

    .retention-detail-panel {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 14px;
    }

    @media (max-width: 575.98px) {
        #retentionReportSearch {
            width: 100%;
        }

        #retentionReportPage .retention-report-toolbar {
            width: 100%;
            justify-content: flex-start !important;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="retentionReportPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold" id="retentionReportTitle">Retention Authorization Report</h5>
                <small class="text-muted" id="retentionReportSubtitle">Monitor Authorization to Deduct requests and print historical Authorization to Deduct forms from snapshots.</small>
            </div>
            <div class="retention-report-toolbar d-flex gap-2 align-items-center justify-content-end flex-wrap">
                <select class="form-select form-select-sm w-auto" id="retentionReportMode" aria-label="Report mode"><option value="authorization">Authorization Report</option><option value="summary">Payroll Deduction Summary</option></select>
                <div class="dropdown"><button class="btn btn-outline-success btn-sm dropdown-toggle" data-bs-toggle="dropdown" type="button"><i class="bi bi-download"></i> Download</button><ul class="dropdown-menu dropdown-menu-end"><li><button class="dropdown-item" type="button" id="btnRetentionExportExcel">Excel</button></li><li><button class="dropdown-item" type="button" id="btnRetentionExportPdf">PDF</button></li></ul></div>
                @can('report retention report settings manage')<button type="button" class="btn btn-outline-primary btn-sm" id="btnRetentionReportSettings"><i class="bi bi-gear"></i> Report Settings</button>@endcan
                @can('report retention print settings manage')<button type="button" class="btn btn-outline-primary btn-sm" id="btnRetentionPrintSettings"><i class="bi bi-printer"></i> Print Settings</button>@endcan
                <input type="text" class="form-control form-control-sm table-search" id="retentionReportSearch" placeholder="Search reference or employee...">
            </div>
        </div>
        <div class="card-body p-3">
<div id="retentionAuthorizationPanel">
            <div class="retention-report-filters" id="retentionAuthorizationFilters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Status</label>
                        <select class="form-select" id="retentionReportStatus">
                            <option value="all">All</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Date From</label>
                        <input type="date" class="form-control" id="retentionReportDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                    </div>
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Date To</label>
                        <input type="date" class="form-control" id="retentionReportDateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="retentionReportTable">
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
        <div class="d-none" id="retentionPayrollSummaryPanel">
            <div class="retention-report-filters"><div class="row g-3 align-items-end"><div class="col-xl-2 col-lg-3 col-md-6"><label class="form-label fw-semibold mb-1">Month</label><input class="form-control" type="number" id="retentionSummaryMonth" min="1" max="12" value="{{ now()->month }}"></div><div class="col-xl-2 col-lg-3 col-md-6"><label class="form-label fw-semibold mb-1">Year</label><input class="form-control" type="number" id="retentionSummaryYear" value="{{ now()->year }}"></div><div class="col-xl-3 col-lg-3 col-md-6"><label class="form-label fw-semibold mb-1">Payroll Period / Cutoff</label><select class="form-select" id="retentionSummaryPeriod"><option value="1">15th Payroll</option><option value="2">Month-End Payroll</option></select></div><div class="col-xl-2 col-lg-3 col-md-6"><label class="form-label fw-semibold mb-1">Coverage From</label><input class="form-control" type="date" id="retentionSummaryDateFrom"></div><div class="col-xl-2 col-lg-3 col-md-6"><label class="form-label fw-semibold mb-1">Coverage To</label><input class="form-control" type="date" id="retentionSummaryDateTo"></div></div></div><div class="table-responsive"><table class="table table-sm" id="retentionPayrollSummaryTable"><thead><tr><th>EMPLOYEE NO.</th><th>NAME</th><th>TYPE OF RETENTION</th><th class="text-end">RETENTION AMOUNT</th></tr></thead><tbody></tbody><tfoot><tr><th colspan="3" class="text-end">TOTAL</th><th class="text-end" id="retentionPayrollSummaryTotal">0.00</th></tr></tfoot></table></div>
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
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Default Noted By</label>
                        <input type="text" class="form-control" name="default_noted_by" id="printDefaultNotedBy">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Employee Signature Label</label>
                        <input type="text" class="form-control" name="employee_signature_label" id="printEmployeeSignatureLabel" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Noted By Signature Label</label>
                        <input type="text" class="form-control" name="noted_by_signature_label" id="printNotedBySignatureLabel" required>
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
