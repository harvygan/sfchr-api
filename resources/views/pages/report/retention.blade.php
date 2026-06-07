@extends('layouts.app')

@section('title', 'Retention Authorization Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    #retentionReportSearch {
        max-width: 280px;
    }

    .retention-report-filters {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 14px;
    }

    .retention-detail-panel {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 14px;
    }

    .retention-report-toolbar {
        min-width: min(100%, 520px);
    }

    .retention-report-toolbar #retentionReportSearch {
        min-width: 280px;
    }

    @media (max-width: 575.98px) {
        .retention-report-toolbar {
            flex-wrap: wrap !important;
        }

        .retention-report-toolbar #retentionReportSearch {
            min-width: 100%;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="retentionReportPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Authorization Report</h5>
                <small class="text-muted">Monitor Authorization to Deduct requests and print historical ATD forms from snapshots.</small>
            </div>
            <div class="d-flex gap-2 align-items-center flex-nowrap retention-report-toolbar">
                @can('report retention print settings manage')
                <button type="button" class="btn btn-outline-primary btn-sm" id="btnRetentionPrintSettings">
                    <i class="bi bi-printer"></i> Print Settings
                </button>
                @endcan
                <input type="text" class="form-control form-control-sm" id="retentionReportSearch" placeholder="Search reference or employee...">
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-4">
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Pending</small><h4 class="mb-0" id="retentionPending">0</h4></div></div>
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Approved</small><h4 class="mb-0" id="retentionApproved">0</h4></div></div>
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Rejected</small><h4 class="mb-0" id="retentionRejected">0</h4></div></div>
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Cancelled</small><h4 class="mb-0" id="retentionCancelled">0</h4></div></div>
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Completed</small><h4 class="mb-0" id="retentionCompleted">0</h4></div></div>
            </div>

            <div class="retention-report-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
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
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Date From</label>
                        <input type="date" class="form-control" id="retentionReportDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Date To</label>
                        <input type="date" class="form-control" id="retentionReportDateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="retentionReportTable">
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
                <h5 class="modal-title fw-semibold">Retention ATD Print Settings</h5>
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
    },
    permissions: {
        print: @json(auth()->user()?->can('report retention print') ?? false),
        managePrintSettings: @json(auth()->user()?->can('report retention print settings manage') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/report/retention.js') }}"></script>
@endpush
