@extends('layouts.app')

@section('title', 'Cash Advance Request Form')

@push('styles')
<style>
    #valeReportSearch {
        width: 280px;
    }

    #valeReportPage {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: clamp(480px, calc(100vh - 350px), 900px);
    }

    #valeReportPage > .card {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #valeReportPage > .card > .card-body {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        gap: 1rem;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
        padding: 1rem 1.25rem 1.25rem !important;
    }

    .vale-report-filters {
        flex: 0 0 auto;
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: .85rem 1rem;
        margin-bottom: 0;
    }

    #valeReportPage .vale-report-filter-grid {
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

    #valeReportPage .vale-report-filter-field {
        min-width: 0;
    }

    #valeReportPage .vale-report-filter-field .form-label {
        display: block;
        margin-bottom: 5px;
        color: #64748b;
        font-size: .82rem;
        font-weight: 600;
    }

    .vale-report-filters .form-select,
    .vale-report-filters .form-control {
        height: 38px;
    }

    .vale-report-filter-field .select2-container {
        width: 100% !important;
    }

    .vale-report-filter-field .select2-container .select2-selection--single {
        min-height: 38px;
        height: 38px;
        border: 1px solid var(--bs-border-color);
        border-radius: .5rem;
        background: #fff;
    }

    .vale-report-filter-select2 + .select2 .select2-selection__rendered {
        padding-left: .75rem;
        color: #212529;
        line-height: 36px;
    }

    .vale-report-filter-select2 + .select2 .select2-selection__arrow {
        height: 36px;
        right: .25rem;
    }

    #valeReportTable {
        width: max-content !important;
        min-width: max(100%, 1080px) !important;
        table-layout: auto;
        border-collapse: separate;
        border-spacing: 0;
        margin: 0 !important;
    }

    #valeReportTable th,
    #valeReportTable td {
        white-space: nowrap;
        vertical-align: middle;
        font-size: .92rem;
    }

    #valeReportTable th {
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

    #valeReportTable td {
        color: #212529;
        background: #fff;
        line-height: 1.3;
    }

    #valeReportTable tbody tr:nth-child(even) td {
        background: #fcfcfd;
    }

    #valeReportTable tbody tr:hover td {
        background: #f8fafc;
    }

    #valeReportPage .vale-report-table-shell {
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

    #valeReportPage .vale-report-table-responsive {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #valeReportPage .vale-report-table-scroll {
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

    #valeReportPage #valeReportTable td.dataTables_empty,
    #valeReportPage #valeReportTable td.dt-empty {
        height: 120px;
        padding: 2rem 1rem;
        color: #64748b;
        text-align: center !important;
        white-space: normal;
    }

    #valeReportPage .vale-report-table-shell .dataTables_wrapper,
    #valeReportPage .vale-report-table-shell .dt-scroll {
        display: block;
        width: max-content;
        min-width: 100%;
        overflow: visible;
    }

    #valeReportPage .vale-report-table-shell .dataTables_wrapper {
        display: flex;
        flex-direction: column;
    }

    #valeReportPage .dt-bottom-host {
        flex: 0 0 auto;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow: hidden;
        border-top: 1px solid rgba(15, 23, 42, .08);
        background: #fff;
    }

    #valeReportPage .dt-bottom-host:empty {
        display: none;
    }

    #valeReportPage .dt-bottom {
        display: grid;
        grid-template-columns: max-content 1fr max-content;
        align-items: center;
        width: 100%;
        box-sizing: border-box;
        column-gap: 16px;
        row-gap: 8px;
        padding: 8px 10px;
    }

    #valeReportPage .dt-footer__label {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin: 0;
        color: #374151;
        font-size: 13px;
        font-weight: 500;
        white-space: nowrap;
    }

    #valeReportPage .dt-footer__select {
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

    #valeReportPage .dt-footer__info {
        min-width: 0;
        color: #374151;
        font-size: 14px;
        font-weight: 500;
        text-align: center;
        white-space: nowrap;
    }

    #valeReportPage .dt-footer__paginate {
        display: flex;
        align-items: center;
        justify-self: end;
        gap: 4px;
        white-space: nowrap;
    }

    #valeReportPage .dt-page-btn {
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

    #valeReportPage .dt-page-btn:hover:not(.is-disabled):not(.is-active),
    #valeReportPage .dt-page-btn.is-active {
        border-color: rgba(15, 23, 42, .14);
        background: #f8fafc;
        color: #111827;
    }

    #valeReportPage .dt-page-btn.is-disabled {
        cursor: not-allowed;
        opacity: .45;
    }

    #valeReportPage .vale-report-action-btn {
        display: inline-flex;
        width: 36px;
        min-height: 36px;
        align-items: center;
        justify-content: center;
        padding: 0;
    }

    #valePrintSettingsModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 1rem;
        box-shadow: 0 1rem 3rem rgba(15, 23, 42, .18);
    }

    #valePrintSettingsModal .modal-header,
    #valePrintSettingsModal .modal-footer {
        flex: 0 0 auto;
        background: #fff;
    }

    #valePrintSettingsModal .modal-body {
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
        background: #f8fafc;
    }

    @media (max-width: 1399.98px) {
        #valeReportPage .vale-report-filter-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 991.98px) {
        #valeReportPage .vale-report-filter-grid {
            grid-template-columns: repeat(2, minmax(0, 260px));
        }
    }

    @media (max-width: 575.98px) {
        #valeReportSearch {
            width: 100%;
        }

        #valePrintSettingsModal .modal-dialog {
            margin: .5rem;
        }

        #valePrintSettingsModal .modal-body {
            padding: 1rem;
        }
    }

    @media (max-width: 767.98px) {
        #valeReportPage .dt-bottom {
            grid-template-columns: 1fr;
            justify-items: center;
        }

        #valeReportPage .vale-report-filter-grid {
            grid-template-columns: 1fr;
        }

        #valeReportPage .dt-footer__paginate {
            justify-self: center;
        }
    }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/shared/utility_filter_grid.css') }}?v={{ filemtime(public_path('assets/css/shared/utility_filter_grid.css')) }}">
@endpush

@section('content')
<div class="page-section" id="valeReportPage">
    <div class="card border-0 shadow-sm vale-report-page-card">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Cash Advance Request Form</h5>
                <small class="text-muted">Review and print cash advance request forms.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                @can('cash advance print settings manage')
                <button class="btn btn-outline-primary btn-sm" id="btnValePrintSettings" type="button">
                    <i class="fas fa-print me-1" aria-hidden="true"></i> Print Settings
                </button>
                @endcan
                <input type="text" class="form-control form-control-sm table-search" id="valeReportSearch" placeholder="Search employee or status...">
            </div>
        </div>

        <div class="card-body p-3">
            <div class="vale-report-filters">
                <div class="vale-report-filter-grid hrmis-utility-filter-grid hrmis-utility-filter-grid--6">
                    <div class="vale-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="valeReportStatus">Status</label>
                        <select class="form-select vale-report-filter-select2" id="valeReportStatus">
                            <option value="all">All Statuses</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="ongoing">Ongoing</option>
                            <option value="fully_paid">Fully Paid</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                    <div class="vale-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="valeReportFrom">Date From</label>
                        <input type="date" class="form-control" id="valeReportFrom">
                    </div>
                    <div class="vale-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="valeReportTo">Date To</label>
                        <input type="date" class="form-control" id="valeReportTo">
                    </div>
                    <div class="vale-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="valeReportBranch">Branch</label>
                        <select class="form-select vale-report-filter-select2" id="valeReportBranch">
                            <option value="">All Branches</option>
                            @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="vale-report-filter-field">
                        <label class="form-label fw-semibold mb-1" for="valeReportDepartment">Department</label>
                        <select class="form-select vale-report-filter-select2" id="valeReportDepartment">
                            <option value="">All Departments</option>
                            @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="vale-report-filter-field d-flex align-items-end">
                        <button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="valeReportResetFilters">Reset Filters</button>
                    </div>
                </div>
            </div>

            <div class="vale-report-table-shell">
                <div class="vale-report-table-responsive">
                    <div class="vale-report-table-scroll">
                        <table class="table table-hover align-middle mb-0" id="valeReportTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>Employee</th>
                                    <th>Requested</th>
                                    <th>Approved</th>
                                    <th>Operations Manager</th>
                                    <th>Manager Status</th>
                                    <th>Status</th>
                                    <th>Requested At</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="valeReportTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

@include('pages.partials.cash_advance.print_settings_modal')
@endsection

@push('scripts')
<script>
window.cashAdvancePrintConfig = {
    routes: {
        list: @json(route('report.cash_advance.list')),
        print: @json(route('report.cash_advance.print', ['id' => '__ID__'])),
        printSettings: @json(route('report.cash_advance.print_settings')),
        savePrintSettings: @json(route('report.cash_advance.print_settings.save'))
    },
    permissions: {
        print: @json(auth()->user()?->can('cash advance print') ?? false),
        managePrintSettings: @json(auth()->user()?->can('cash advance print settings manage') ?? false)
    },
    csrfToken: @json(csrf_token()),
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'utilities.employee.cash_advance' }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/report/cash_advance.js') }}"></script>
<script src="{{ asset('js/cash_advance/cash_advance_print.js') }}"></script>
@endpush
