@extends('layouts.app')

@section('title', 'Retention Filing')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
<style>
    #retentionFilingModal .retention-filing-dialog {
        width: 100%;
        max-width: min(94vw, 1240px);
    }

    #retentionFilingModal .modal-content {
        border: 0;
        border-radius: 20px;
        overflow: hidden;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }

    #retentionFilingModal .modal-header {
        position: relative;
        padding: 22px 26px;
        border-bottom: 1px solid #e6ebf2;
        background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
    }

    #retentionFilingModal .modal-header::before {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 4px;
        background: linear-gradient(90deg, #1769ff, #54a8ff);
        content: '';
    }

    #retentionFilingModal .modal-body {
        padding: 20px 24px 24px;
        background: linear-gradient(180deg, #f2f6fb 0%, #f8fafc 100%);
    }

    #retentionFilingModal .modal-footer {
        padding: 16px 24px;
        border-top: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionFilingModal .retention-filing-overview {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 16px;
        padding: 16px 18px;
        border: 1px solid #cfe0f5;
        border-radius: 15px;
        background: linear-gradient(110deg, #eaf3ff 0%, #f7fbff 68%, #ffffff 100%);
        box-shadow: 0 8px 20px rgba(30, 64, 175, .06);
    }

    #retentionFilingModal .retention-filing-overview-copy {
        min-width: 0;
    }

    #retentionFilingModal .retention-filing-overview-eyebrow {
        display: block;
        margin-bottom: 3px;
        color: #2563eb;
        font-size: .68rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    #retentionFilingModal .retention-filing-overview-copy strong {
        display: block;
        color: #16243b;
        font-size: 1rem;
        font-weight: 750;
    }

    #retentionFilingModal .retention-filing-overview-copy small {
        display: block;
        margin-top: 3px;
        color: #64748b;
        font-size: .76rem;
    }

    #retentionFilingModal .retention-filing-overview-pills {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 7px;
    }

    #retentionFilingModal .retention-filing-overview-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 10px;
        border: 1px solid #d8e5f4;
        border-radius: 999px;
        background: rgba(255, 255, 255, .78);
        color: #36506f;
        font-size: .72rem;
        font-weight: 700;
        white-space: nowrap;
    }

    #retentionFilingModal .retention-filing-overview-pill i {
        color: #1769ff;
    }

    .retention-filing-section {
        margin-bottom: 14px;
        overflow: hidden;
        border: 1px solid #e1e8f0;
        border-radius: 16px;
        background: #fff;
    }

    .retention-filing-section:last-child {
        margin-bottom: 0;
    }

    .retention-filing-section-header {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 14px 18px;
        border-bottom: 1px solid #edf1f5;
        background: #fbfdff;
    }

    .retention-filing-section-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 34px;
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #eaf2ff;
        color: #1769ff;
    }

    .retention-filing-section-header h6 {
        margin: 0;
        color: #172033;
        font-size: .98rem;
        font-weight: 700;
    }

    .retention-filing-section-header small {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .78rem;
    }

    .retention-filing-section-body {
        padding: 18px;
    }

    #retentionFilingModal .form-label {
        margin-bottom: 6px;
        color: #475569;
        font-size: .78rem;
        font-weight: 700;
    }

    #retentionFilingModal .form-control,
    #retentionFilingModal .form-select,
    #retentionFilingModal .select2-container--default .select2-selection--single {
        min-height: 42px;
        border-color: #dbe3ed;
        border-radius: 10px;
    }

    #retentionFilingModal .form-control,
    #retentionFilingModal .form-select {
        padding: 9px 12px;
    }

    #retentionFilingModal .retention-filing-readonly {
        background: #f8fafc;
        color: #334155;
    }

    #retentionFilingModal .retention-start-period-switch {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        margin-bottom: 10px !important;
        padding: 9px 10px;
        border: 1px solid #dbe7f5;
        border-radius: 10px;
        background: #f8fbff;
    }

    #retentionFilingModal .retention-start-period-switch .form-check-input {
        flex: 0 0 auto;
        margin: 3px 0 0 !important;
    }

    #retentionFilingModal .retention-start-period-switch .form-check-label {
        color: #334155;
        font-size: .78rem;
        font-weight: 700;
        line-height: 1.25;
    }

    #retentionFilingModal .retention-start-period-switch .form-check-label small {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .7rem;
        font-weight: 500;
    }

    #retentionFilingModal .retention-manual-start-fields {
        margin: 0;
        padding: 10px;
        border: 1px solid #e1e9f2;
        border-radius: 10px;
        background: #f8fafc;
    }

    #retentionFilingModal .retention-manual-start-note {
        display: flex;
        align-items: flex-start;
        gap: 5px;
        color: #64748b;
        font-size: .72rem;
        line-height: 1.35;
    }

    #retentionFilingModal .select2-container {
        width: 100% !important;
    }

    #retentionFilingModal .select2-container--default .select2-selection--single {
        align-items: center;
        display: flex;
    }

    #retentionFilingModal .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 40px;
        padding-left: 12px;
        padding-right: 30px;
    }

    #retentionFilingModal .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 40px;
        right: 6px;
    }

    #retentionFilingModal .retention-filing-options {
        align-items: center;
        display: flex;
        flex-wrap: wrap;
        gap: 8px 16px;
        min-height: 42px;
        padding: 8px 0;
    }

    #retentionFilingModal .retention-filing-options .form-check {
        margin: 0;
        white-space: nowrap;
    }

    #retentionFilingModal .retention-filing-schedule-preview {
        margin-top: 12px;
        border: 1px solid #bfdbfe;
        border-radius: 12px;
        background: #eff6ff;
        color: #1e3a8a;
        font-size: .82rem;
        line-height: 1.45;
        padding: 12px 14px;
    }

    #retentionFilingModal .retention-filing-note {
        margin-top: 2px;
        border: 1px solid #cfe1fa !important;
        border-radius: 12px;
        background: #f0f7ff;
        color: #3b5c83;
        font-size: .82rem;
        line-height: 1.45;
    }

    #retentionFilingModal .retention-filing-form-card {
        padding: 18px 16px 16px;
        border: 1px solid #dce6f0;
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, .06);
    }

    #retentionFilingModal .retention-filing-subsection-title {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0 0 2px;
        padding: 11px 13px;
        border: 1px solid #dce8f7;
        border-radius: 13px;
        background: linear-gradient(105deg, #f1f6ff 0%, #fbfdff 100%);
    }

    #retentionFilingModal .retention-filing-subsection-title--bordered {
        margin-top: 12px;
        padding-top: 11px;
        border-top: 1px solid #dce8f7;
    }

    #retentionFilingModal .retention-filing-subsection-title .retention-filing-section-icon {
        flex-basis: 32px;
        width: 32px;
        height: 32px;
        border-radius: 9px;
    }

    #retentionFilingModal .retention-filing-subsection-title strong {
        display: block;
        color: #172033;
        font-size: .95rem;
        letter-spacing: -.01em;
    }

    #retentionFilingModal .retention-filing-subsection-title small {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .75rem;
    }

    #retentionFilingModal .retention-filing-section-number {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 24px;
        width: 24px;
        height: 24px;
        border-radius: 8px;
        background: #1769ff;
        color: #fff;
        font-size: .67rem;
        font-weight: 800;
    }

    #retentionFilingModal .form-control:not([readonly]):not(:disabled),
    #retentionFilingModal .form-select:not(:disabled) {
        background-color: #fff;
    }

    #retentionFilingModal .form-control:hover,
    #retentionFilingModal .form-select:hover,
    #retentionFilingModal .select2-container--default .select2-selection--single:hover {
        border-color: #b9cce3;
    }

    #retentionFilingModal .retention-filing-options {
        padding: 9px 11px;
        border: 1px solid #e1e9f2;
        border-radius: 11px;
        background: #f8fafc;
    }

    #retentionFilingModal #retentionSchedulePreview {
        box-shadow: inset 3px 0 0 #3b82f6;
    }

    #retentionFilingModal #btnSubmitRetentionFiling {
        min-width: 112px;
        border: 0;
        border-radius: 10px;
        background: linear-gradient(135deg, #1769ff, #0d5bdd);
        box-shadow: 0 7px 15px rgba(23, 105, 255, .2);
    }

    #retentionFilingModal .modal-footer .btn-outline-secondary {
        border-color: #cbd5e1;
        color: #64748b;
    }

    #retentionFilingModal .retention-filing-calc-button {
        min-height: 42px;
        white-space: nowrap;
    }

    /* Keep the filing form close to the simple authorization-request layout. */
    #retentionFilingModal .modal-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionFilingModal .modal-header::before {
        display: none;
    }

    #retentionFilingModal .modal-header small {
        display: block;
        margin-top: 3px;
        color: #64748b;
        font-size: .82rem;
    }

    #retentionFilingModal .modal-body {
        padding: 1.25rem 1.5rem;
        background: #f4f7fb;
    }

    #retentionFilingModal .modal-footer {
        padding: .9rem 1.5rem;
        border-top: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionFilingModal .retention-section {
        padding: 1rem;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        background: #fff;
    }

    #retentionFilingModal .retention-section-title {
        margin-bottom: 1rem;
        color: #475569;
        font-size: .78rem;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    #retentionFilingModal .retention-section .form-label {
        color: #334155;
        font-size: .95rem;
        font-weight: 600;
    }

    #retentionFilingModal .retention-section .form-control,
    #retentionFilingModal .retention-section .form-select,
    #retentionFilingModal .retention-section .select2-container--default .select2-selection--single {
        min-height: 38px;
        border-radius: .55rem;
    }

    #retentionFilingModal .retention-summary-card {
        border-radius: 14px;
        box-shadow: none;
    }

    #retentionFilingModal .retention-summary-header {
        padding: 1rem 1.1rem;
        background: #f8fafc;
    }

    #retentionFilingModal .retention-summary-body {
        padding: 1rem 1.1rem 1.1rem;
    }

    #retentionFilingModal .retention-filing-layout {
        align-items: flex-start;
    }

    #retentionFilingModal .retention-filing-left-column {
        min-width: 0;
    }

    #retentionFilingModal .retention-filing-right-column {
        min-width: 0;
    }

    #retentionFilingModal .retention-filing-right-column .retention-summary-card {
        position: sticky;
        top: 0;
        overflow: hidden;
        border: 1px solid #dfe7f1;
        border-radius: 16px;
        background: #fff;
        color: #172033;
        box-shadow: 0 8px 24px rgba(15, 23, 42, .06);
    }

    #retentionFilingModal .retention-summary-header {
        padding: 1.15rem 1.2rem;
        border-bottom: 1px solid #e2eaf4;
        background: linear-gradient(135deg, #eff6ff, #f8fbff);
    }

    #retentionFilingModal .retention-summary-eyebrow {
        display: block;
        margin-bottom: .25rem;
        color: #2563eb;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    #retentionFilingModal .retention-summary-header h5 {
        margin: 0;
        color: #172033;
        font-size: 1.08rem;
        font-weight: 750;
    }

    #retentionFilingModal .retention-summary-header p {
        margin: .35rem 0 0;
        color: #64748b;
        font-size: .82rem;
        line-height: 1.45;
    }

    #retentionFilingModal .retention-summary-body {
        padding: 1.1rem 1.2rem 1.2rem;
    }

    #retentionFilingModal .retention-summary-employee {
        display: flex;
        align-items: center;
        gap: .75rem;
        margin-bottom: 1rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid #e8edf3;
    }

    #retentionFilingModal .retention-summary-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 42px;
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #e8f1ff;
        color: #1769e0;
        font-size: 1.1rem;
    }

    #retentionFilingModal .retention-summary-employee-label {
        display: block;
        margin-bottom: .15rem;
        color: #64748b;
        font-size: .72rem;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    #retentionFilingModal .retention-summary-employee-name {
        display: block;
        color: #172033;
        font-size: .98rem;
        font-weight: 750;
        line-height: 1.25;
    }

    #retentionFilingModal .retention-summary-employee-meta {
        display: block;
        margin-top: .18rem;
        color: #64748b;
        font-size: .8rem;
        line-height: 1.35;
    }

    #retentionFilingModal .retention-summary-group {
        margin-bottom: 1rem;
    }

    #retentionFilingModal .retention-summary-group:last-of-type {
        margin-bottom: 0;
    }

    #retentionFilingModal .retention-summary-group-title {
        margin-bottom: .25rem;
        color: #475569;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .06em;
        text-transform: uppercase;
    }

    #retentionFilingModal .retention-summary-line {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 12px;
        padding: .55rem 0;
        border-bottom: 1px solid #edf1f5;
        color: #64748b;
        font-size: .82rem;
    }

    #retentionFilingModal .retention-summary-line strong {
        max-width: 62%;
        color: #172033;
        font-size: .84rem;
        font-weight: 700;
        line-height: 1.35;
        overflow-wrap: anywhere;
        text-align: right;
    }

    #retentionFilingModal .retention-summary-note {
        margin-top: 1rem;
        padding: .8rem .85rem;
        border: 1px solid #bfdbfe;
        border-radius: 10px;
        background: #eff6ff;
        color: #1e3a8a;
        font-size: .8rem;
        line-height: 1.45;
    }

    #retentionFilingModal .retention-summary-calculation {
        margin-top: 1rem;
        padding: .9rem;
        border: 1px solid #bfdbfe;
        border-radius: 12px;
        background: #f8fbff;
        color: #334155;
        font-size: .78rem;
        line-height: 1.45;
    }

    #retentionFilingModal .retention-summary-calculation strong {
        color: #172033;
    }

    @media (max-width: 767.98px) {
        #retentionFilingModal .retention-filing-calc-button {
            margin-top: 0;
        }
    }

    @media (max-width: 767.98px) {
        #retentionFilingModal .retention-filing-overview {
            align-items: flex-start;
            flex-direction: column;
        }

        #retentionFilingModal .retention-filing-overview-pills {
            justify-content: flex-start;
        }
    }

    @media (max-width: 767.98px) {
        #retentionFilingModal .modal-header,
        #retentionFilingModal .modal-body,
        #retentionFilingModal .modal-footer {
            padding-left: 16px;
            padding-right: 16px;
        }

        .retention-filing-section-body {
            padding: 14px;
        }

        #retentionFilingModal .retention-filing-right-column .retention-summary-card {
            position: static;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section employee-filing-page employee-filing-list-page" id="employeeRetentionFilingPage">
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
                    <div class="col-12">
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
            <div class="employee-filing-table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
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
                <div class="dt-bottom-host" data-table-host="retentionFilingTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>


<div class="modal fade employee-filing-modal" id="retentionFilingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable retention-filing-dialog">
        <form class="modal-content" id="retentionFilingForm">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold">Retention Request Form</h5>
                    <small>Complete the details that will appear on the printable request form.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 retention-filing-layout">
                    <div class="col-lg-8 retention-filing-left-column">
                        <div class="retention-section mb-3">
                            <div class="retention-section-title">1. EMPLOYEE INFORMATION</div>
                        <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Employee Name</label>
                        <input class="form-control retention-filing-readonly" value="{{ $employee->full_name }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Company</label>
                        <input class="form-control retention-filing-readonly" value="{{ $employee->branchDetail?->name ?? config('app.company_name', 'A&D GROUP INC.') }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Position</label>
                        <input class="form-control retention-filing-readonly" value="{{ $employee->position?->title ?? $employee->designation ?? '' }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Date Requested</label>
                        <input class="form-control retention-filing-readonly" value="{{ $today }}" readonly>
                    </div>
                        </div>
                        </div>
                        <div class="retention-section mb-3">
                            <div class="retention-section-title">2. RETENTION DETAILS</div>
                            <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Retention Type</label><input class="form-control retention-filing-readonly" value="Discretionary" readonly><input type="hidden" id="retention_type" name="retention_type" value="discretionary"></div>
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
                        <div id="retentionAtomicFrequencyOptions" class="retention-filing-options">
                            <label class="form-check"><input class="form-check-input retention-regular-frequency" type="checkbox" name="regular_periods[]" value="1"> <span class="form-check-label">15th Cut-off</span></label>
                            <label class="form-check"><input class="form-check-input retention-regular-frequency" type="checkbox" name="regular_periods[]" value="2"> <span class="form-check-label">30th Cut-off</span></label>
                        </div>
                        <input type="hidden" id="deduction_frequency" name="deduction_frequency" value="semi_monthly">
                        <input type="hidden" id="weekly_deduction_frequency" name="deduction_frequency" value="weekly" disabled>
                    </div>
                    <div class="col-12 d-none" id="weeklyDeductionWeeksPanel">
                        <label class="form-label d-block" for="employeeWeeklyPeriod1">Deduction Weeks</label>
                        <div class="retention-filing-options">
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
                            </div>
                        </div>
                        <div class="retention-section mb-3">
                            <div class="retention-section-title">3. PAYMENT SCHEDULE</div>
                            <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="retentionAutoStartPeriod">Start Period</label>
                        <input type="hidden" name="auto_start_period" value="0">
                        <div class="form-check form-switch mb-2 retention-start-period-switch">
                            <input class="form-check-input" type="checkbox" name="auto_start_period" value="1" id="retentionAutoStartPeriod" checked>
                            <label class="form-check-label" for="retentionAutoStartPeriod">Use automatic Start Period <small>Recommended for current payroll processing.</small></label>
                        </div>
                        <div class="row g-2 d-none retention-manual-start-fields" id="retentionManualStartFields">
                            <div class="col-sm-6"><label class="form-label small" for="retentionStartMonth">Start Month</label><input type="month" class="form-control" name="start_month" id="retentionStartMonth"></div>
                            <div class="col-sm-6"><label class="form-label small" id="retentionStartPeriodLabel" for="retentionStartPayPeriod">Start Cut-off</label><select class="form-select" name="start_pay_period" id="retentionStartPayPeriod"></select></div>
                            <div class="col-12"><small class="retention-manual-start-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Manual mode is intended for historical or testing records.</small></div>
                        </div>
                        <input class="form-control retention-filing-readonly" id="retentionStartCutoff" value="Calculated from payroll state" readonly>
                    </div>
                    <div class="col-md-6"><label class="form-label" for="retentionEndMonth">End Month</label><input type="month" class="form-control" id="retentionEndMonth" required></div>
                    <div class="col-md-8"><label class="form-label" id="retentionEndPeriodLabel" for="end_pay_period">End Cut-off</label><select class="form-select" id="end_pay_period" name="end_pay_period" required><option value="1">15th of the Month</option><option value="2">30th of the Month</option></select><input type="hidden" id="end_month" name="end_month"><input type="hidden" id="end_year" name="end_year"></div>
                    <div class="col-md-4"><button type="button" class="btn btn-outline-primary w-100 retention-filing-calc-button" id="btnCalculateRetention"><i class="bi bi-calculator me-1"></i> Calculate Schedule</button></div>
                    <div class="col-12"><div class="alert alert-light border mt-2 mb-0 d-none retention-filing-schedule-preview" id="retentionSchedulePreview"></div></div>
                            </div>
                        </div>
                        <div class="retention-section mb-3">
                            <div class="retention-section-title">4. APPROVAL AND REMARKS</div>
                            <div class="row g-3">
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
                        </div>
                    </div>
                </div>

                <div class="col-lg-4 retention-filing-right-column">
                        <aside class="retention-summary-card" aria-live="polite">
                            <div class="retention-summary-header">
                                <span class="retention-summary-eyebrow">Before you submit</span>
                                <h5>Confirmation preview</h5>
                                <p>Review the employee and payroll deduction plan that will be submitted.</p>
                            </div>
                            <div class="retention-summary-body">
                                <div class="retention-summary-employee">
                                    <span class="retention-summary-avatar"><i class="bi bi-person"></i></span>
                                    <div class="min-w-0">
                                        <span class="retention-summary-employee-label">Employee</span>
                                        <span class="retention-summary-employee-name text-truncate" id="retentionPreviewEmployeeName">{{ $employee->full_name }}</span>
                                        <span class="retention-summary-employee-meta" id="retentionPreviewEmployeeMeta">{{ $employee->ecode ?? '-' }} | {{ $employee->department?->name ?? '-' }} | {{ $employee->position?->title ?? $employee->designation ?? '-' }}</span>
                                    </div>
                                </div>
                                <div class="retention-summary-group">
                                    <div class="retention-summary-group-title">Request details</div>
                                    <div class="retention-summary-line"><span>Method</span><strong id="retentionPreviewMethod">Amount per Cut-off</strong></div>
                                    <div class="retention-summary-line"><span>Amount / Percentage</span><strong id="retentionPreviewAmount">0.00</strong></div>
                                    <div class="retention-summary-line"><span>Retention type</span><strong>Discretionary</strong></div>
                                    <div class="retention-summary-line"><span>Mode</span><strong>Payroll Deduction</strong></div>
                                </div>
                                <div class="retention-summary-group">
                                    <div class="retention-summary-group-title">Payroll schedule</div>
                                    <div class="retention-summary-line"><span>Start period</span><strong id="retentionPreviewStart">Calculated from payroll state</strong></div>
                                    <div class="retention-summary-line"><span>Coverage</span><strong id="retentionPreviewCoverage">Regular Cut-off</strong></div>
                                    <div class="retention-summary-line"><span>Deduction period</span><strong id="retentionPreviewFrequency">15th and 30th Cut-off</strong></div>
                                    <div class="retention-summary-line"><span>End period</span><strong id="retentionPreviewEnd">Not set</strong></div>
                                </div>
                                <div class="retention-summary-calculation d-none" id="retentionPreviewCalculation"></div>
                                <div class="retention-summary-note">This discretionary retention will remain pending for Department approval and employee acknowledgment.</div>
                            </div>
                        </aside>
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
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/retention/employee_retention_filing.js') }}?v={{ filemtime(public_path('js/employee_page/filling/retention/employee_retention_filing.js')) }}"></script>
@endpush
