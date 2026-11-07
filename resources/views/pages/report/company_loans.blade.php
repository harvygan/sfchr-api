@extends('layouts.app')

@section('title', 'Company Loan Request Form')

@push('styles')
<style>
    #companyLoanReportSearch {
        width: 280px;
    }

    #companyLoanReportPage {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: clamp(480px, calc(100vh - 350px), 900px);
    }

    #companyLoanReportPage > .card {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #companyLoanReportPage > .card > .card-body {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        gap: 1rem;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
        padding: 1rem 1.25rem 1.25rem !important;
    }

    .companyLoan-report-filters {
        flex: 0 0 auto;
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: .85rem 1rem;
        margin-bottom: 0;
    }

    #companyLoanReportPage .companyLoan-report-filter-grid {
        display: grid;
        grid-template-columns:
            minmax(145px, .85fr)
            minmax(130px, .8fr)
            minmax(130px, .8fr)
            minmax(175px, 1.05fr)
            minmax(195px, 1.2fr)
            max-content;
        align-items: end;
        gap: .85rem 1rem;
        justify-content: start;
    }

    #companyLoanReportPage .companyLoan-report-filter-field {
        min-width: 0;
    }

    #companyLoanReportPage .companyLoan-report-filter-field .form-label {
        display: block;
        margin-bottom: 5px;
        color: #64748b;
        font-size: .82rem;
        font-weight: 600;
    }

    .companyLoan-report-filters .form-select,
    .companyLoan-report-filters .form-control {
        height: 38px;
    }

    .companyLoan-report-filter-field .select2-container {
        width: 100% !important;
    }

    .companyLoan-report-filter-field .select2-container .select2-selection--single {
        min-height: 38px;
        height: 38px;
        border: 1px solid var(--bs-border-color);
        border-radius: .5rem;
        background: #fff;
    }

    .companyLoan-report-filter-select2 + .select2 .select2-selection__rendered {
        padding-left: .75rem;
        color: #212529;
        line-height: 36px;
    }

    .companyLoan-report-filter-select2 + .select2 .select2-selection__arrow {
        height: 36px;
        right: .25rem;
    }

    #companyLoanReportTable {
        width: max-content !important;
        min-width: max(100%, 1080px) !important;
        table-layout: auto;
        border-collapse: separate;
        border-spacing: 0;
        margin: 0 !important;
    }

    #companyLoanReportTable th,
    #companyLoanReportTable td {
        white-space: nowrap;
        vertical-align: middle;
        font-size: .92rem;
    }

    #companyLoanReportTable th {
        position: sticky;
        top: 0;
        z-index: 2;
        color: #1f2937;
        font-size: .875rem;
        font-weight: 700;
        letter-spacing: normal;
        line-height: 1.25;
        background: #f8fafc;
        background-clip: padding-box;
        border-bottom: 1px solid #cfd7e1;
    }

    #companyLoanReportTable td {
        color: #212529;
        background: #fff;
        line-height: 1.3;
    }

    #companyLoanReportTable tbody tr:nth-child(even) td {
        background: #fcfcfd;
    }

    #companyLoanReportTable tbody tr:hover td {
        background: #f8fafc;
    }

    #companyLoanReportPage .companyLoan-report-table-shell {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        min-height: 220px;
        overflow: hidden;
        border: 1px solid var(--bs-border-color);
        border-radius: .85rem;
        background: #fff;
    }

    #companyLoanReportPage .companyLoan-report-table-responsive {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #companyLoanReportPage .companyLoan-report-table-scroll {
        position: relative;
        flex: 1 1 0;
        height: 0;
        min-width: 0;
        min-height: 0;
        overflow-x: auto;
        overflow-y: auto;
        background: #fff;
        scrollbar-gutter: stable;
        -webkit-overflow-scrolling: touch;
    }

    #companyLoanReportPage #companyLoanReportTable td.dataTables_empty,
    #companyLoanReportPage #companyLoanReportTable td.dt-empty {
        height: 120px;
        padding: 2rem 1rem;
        color: #64748b;
        text-align: center !important;
        white-space: normal;
    }

    #companyLoanReportPage .companyLoan-report-table-shell .dataTables_wrapper,
    #companyLoanReportPage .companyLoan-report-table-shell .dt-scroll {
        display: block;
        width: max-content;
        min-width: 100%;
        overflow: visible;
    }

    #companyLoanReportPage .companyLoan-report-table-shell .dataTables_wrapper {
        display: flex;
        flex-direction: column;
    }

    #companyLoanReportPage .dt-bottom-host {
        flex: 0 0 auto;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow: hidden;
        border-top: 1px solid rgba(15, 23, 42, .08);
        background: #fff;
    }

    #companyLoanReportPage .dt-bottom-host:empty {
        display: none;
    }

    #companyLoanReportPage .dt-bottom {
        display: grid;
        grid-template-columns: max-content 1fr max-content;
        align-items: center;
        width: 100%;
        box-sizing: border-box;
        column-gap: 16px;
        row-gap: 8px;
        padding: 8px 10px;
    }

    #companyLoanReportPage .dt-footer__label {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin: 0;
        color: #374151;
        font-size: 13px;
        font-weight: 500;
        white-space: nowrap;
    }

    #companyLoanReportPage .dt-footer__select {
        width: 70px;
        min-width: 70px;
        height: 38px;
        padding: 0 30px 0 12px;
        border: 1px solid rgba(15, 23, 42, .14);
        border-radius: 8px;
        background-color: #fff;
        box-shadow: none !important;
        font-size: 14px;
        font-weight: 500;
    }

    #companyLoanReportPage .dt-footer__info {
        min-width: 0;
        color: #374151;
        font-size: 14px;
        font-weight: 500;
        text-align: center;
        white-space: nowrap;
    }

    #companyLoanReportPage .dt-footer__paginate {
        display: flex;
        align-items: center;
        justify-self: end;
        gap: 4px;
        white-space: nowrap;
    }

    #companyLoanReportPage .dt-page-btn {
        display: inline-flex;
        min-width: 34px;
        height: 38px;
        align-items: center;
        justify-content: center;
        padding: 0 10px;
        border: 1px solid transparent;
        border-radius: 8px;
        background: #fff;
        color: #475569;
        font-size: 14px;
        font-weight: 500;
        line-height: 1;
        cursor: pointer;
    }

    #companyLoanReportPage .dt-page-btn:hover:not(.is-disabled):not(.is-active),
    #companyLoanReportPage .dt-page-btn.is-active {
        border-color: rgba(15, 23, 42, .14);
        background: #f8fafc;
        color: #111827;
    }

    #companyLoanReportPage .dt-page-btn.is-disabled {
        cursor: not-allowed;
        opacity: .45;
    }

    #companyLoanReportPage .companyLoan-report-action-btn {
        display: inline-flex;
        width: 36px;
        min-height: 36px;
        align-items: center;
        justify-content: center;
        padding: 0;
    }

    #companyLoanPrintSettingsModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 1rem;
        box-shadow: 0 1rem 3rem rgba(15, 23, 42, .18);
    }

    #companyLoanPrintSettingsModal .modal-header,
    #companyLoanPrintSettingsModal .modal-footer {
        flex: 0 0 auto;
        background: #fff;
    }

    #companyLoanPrintSettingsModal .modal-body {
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
        background: #f8fafc;
    }

    @media (max-width: 1399.98px) {
        #companyLoanReportPage .companyLoan-report-filter-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 991.98px) {
        #companyLoanReportPage .companyLoan-report-filter-grid {
            grid-template-columns: repeat(2, minmax(0, 260px));
        }
    }

    @media (max-width: 575.98px) {
        #companyLoanReportSearch {
            width: 100%;
        }

        #companyLoanPrintSettingsModal .modal-dialog {
            margin: .5rem;
        }

        #companyLoanPrintSettingsModal .modal-body {
            padding: 1rem;
        }
    }

    @media (max-width: 767.98px) {
        #companyLoanReportPage .dt-bottom {
            grid-template-columns: 1fr;
            justify-items: center;
        }

        #companyLoanReportPage .companyLoan-report-filter-grid {
            grid-template-columns: 1fr;
        }

        #companyLoanReportPage .dt-footer__paginate {
            justify-self: center;
        }
    }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/shared/utility_filter_grid.css') }}?v={{ filemtime(public_path('assets/css/shared/utility_filter_grid.css')) }}">
@endpush

@section('content')
<div class="page-section" id="companyLoanReportPage">
    <div class="card border-0 shadow-sm companyLoan-report-page-card">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Company Loan Request Form</h5>
                <small class="text-muted">Review and print company loan request forms.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                @can('company loans print settings manage')
                <button class="btn btn-outline-primary btn-sm" id="btnCompanyLoanPrintSettings" type="button">
                    <i class="fas fa-print me-1" aria-hidden="true"></i> Print Settings
                </button>
                @endcan
                <input type="text" class="form-control form-control-sm table-search" id="companyLoanReportSearch" placeholder="Search employee or status...">
            </div>
        </div>

        <div class="card-body p-3">
            <div class="companyLoan-report-filters">
                <div class="companyLoan-report-filter-grid hrmis-utility-filter-grid hrmis-utility-filter-grid--6">
                    <div class="companyLoan-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="companyLoanReportStatus">Status</label>
                        <select class="form-select companyLoan-report-filter-select2" id="companyLoanReportStatus">
                            <option value="all">All Statuses</option>
                            <option value="pending_department">Pending Department Approval</option>
                            <option value="pending_hr">Pending HR Review</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                    <div class="companyLoan-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="companyLoanReportFrom">Date From</label>
                        <input type="date" class="form-control" id="companyLoanReportFrom">
                    </div>
                    <div class="companyLoan-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="companyLoanReportTo">Date To</label>
                        <input type="date" class="form-control" id="companyLoanReportTo">
                    </div>
                    <div class="companyLoan-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="companyLoanReportBranch">Branch</label>
                        <select class="form-select companyLoan-report-filter-select2" id="companyLoanReportBranch">
                            <option value="">All Branches</option>
                            @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="companyLoan-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="companyLoanReportDepartment">Department</label>
                        <select class="form-select companyLoan-report-filter-select2" id="companyLoanReportDepartment">
                            <option value="">All Departments</option>
                            @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="companyLoan-report-filter-field d-flex align-items-end">
                        <button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="companyLoanReportResetFilters">Reset Filters</button>
                    </div>
                </div>
            </div>

            <div class="companyLoan-report-table-shell">
                <div class="companyLoan-report-table-responsive">
                    <div class="companyLoan-report-table-scroll">
                        <table class="table table-hover align-middle mb-0" id="companyLoanReportTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>Employee</th>
                                    <th>Requested</th>
                                    <th>Approved</th>
                                    <th>Department Approver</th>
                                    <th>Department Status</th>
                                    <th>HR Status</th>
                                    <th>Filed At</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="companyLoanReportTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

@include('pages.partials.company_loan.print_settings_modal')
@endsection

@push('scripts')
<script>
window.companyLoanPrintConfig = {
    routes: {
        list: @json(route('report.company_loans.list')),
        print: @json(route('report.company_loans.print', ['id' => '__ID__'])),
        printSettings: @json(route('report.company_loans.print_settings')),
        savePrintSettings: @json(route('report.company_loans.print_settings.save'))
    },
    permissions: {
        print: @json(auth()->user()?->can('company loans print') ?? false),
        managePrintSettings: @json(auth()->user()?->can('company loans print settings manage') ?? false)
    },
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'utilities.employee.company_loans' },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/report/company_loans.js') }}?v={{ filemtime(public_path('js/report/company_loans.js')) }}"></script>
<script src="{{ asset('js/company_loan/company_loan_print.js') }}?v={{ filemtime(public_path('js/company_loan/company_loan_print.js')) }}"></script>
@endpush
