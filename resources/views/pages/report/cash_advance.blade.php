@extends('layouts.app')

@section('title', 'Vale Request Report')

@push('styles')
<style>
    #valeReportSearch {
        width: 280px;
    }

    .vale-report-filters {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 12px;
        padding: 14px;
        margin-bottom: 14px;
    }

    .vale-report-filters .form-select,
    .vale-report-filters .form-control {
        height: 38px;
    }

    #valeReportTable {
        width: 100% !important;
        margin: 0 !important;
    }

    #valeReportTable th,
    #valeReportTable td {
        white-space: nowrap;
        vertical-align: middle;
        font-size: .92rem;
    }

    @media (max-width: 575.98px) {
        #valeReportSearch {
            width: 100%;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="valeReportPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Vale Request Report</h5>
                <small class="text-muted">Review and print Vale request forms.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                @can('cash advance print settings manage')
                <button class="btn btn-outline-primary btn-sm" id="btnValePrintSettings" type="button">
                    <i class="bi bi-printer"></i> Print Settings
                </button>
                @endcan
                <input type="text" class="form-control form-control-sm table-search" id="valeReportSearch" placeholder="Search employee or status...">
            </div>
        </div>

        <div class="card-body p-3">
            <div class="vale-report-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Status</label>
                        <select class="form-select" id="valeReportStatus">
                            <option value="all">All Statuses</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="ongoing">Ongoing</option>
                            <option value="fully_paid">Fully Paid</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Date From</label>
                        <input type="date" class="form-control" id="valeReportFrom">
                    </div>
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Date To</label>
                        <input type="date" class="form-control" id="valeReportTo">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="valeReportTable">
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
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/report/cash_advance.js') }}"></script>
<script src="{{ asset('js/cash_advance/cash_advance_print.js') }}"></script>
@endpush
