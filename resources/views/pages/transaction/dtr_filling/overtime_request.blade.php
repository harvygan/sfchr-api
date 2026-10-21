@extends('layouts.app')

@section('title', 'Approved Overtime Requested')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/overtimerequest.css') }}?v={{ filemtime(public_path('assets/css/transaction/dtr_filling/overtimerequest.css')) }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
@endpush

@section('content')
<div class="page-section transaction-dtr-pagination-page" id="otrequest" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Approved Overtime Requested</h5>
                <small class="text-muted">Process approved overtime requests and mark them ready for claim.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end otreq-toolbar">
                @can('overtime print settings manage')
                <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#overtimePrintSettings"><i class="bi bi-printer me-1"></i> Print Settings</button>
                @endcan
                <input
                    type="text"
                    id="otReqSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search name..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            @php $today = date('Y-m-d'); @endphp
            <div class="otreq-filters">
                <div class="otreq-row">
                    <div class="filter-item">
                        <label class="form-label mb-1" for="otrFrom">Filing Date (From)</label>
                        <input type="date" id="otrFrom" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="otrTo">Filing Date (To)</label>
                        <input type="date" id="otrTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="small text-muted otreq-filter-note">
                            Auto-loads on date change.
                        </div>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs otreq-tabs" id="otReqTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link active"
                        id="tab-otr-req"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-otr-req"
                        type="button"
                        role="tab"
                    >
                        Approved Overtime Requested
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-otr-approved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-otr-approved"
                        type="button"
                        role="tab"
                    >
                        List of Approved
                    </button>
                </li>
            </ul>

            <div class="tab-content pt-2">
                <div class="tab-pane fade show active" id="pane-otr-req" role="tabpanel">
                    <div class="table-shell">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otReqTable dtr-data-table" id="otrTableReq">
                                    <thead>
                                        <tr>
                                            <th class="col-no">No.</th>
                                            <th class="col-name">Name</th>
                                            <th class="col-filing-date">Filing Date</th>
                                            <th class="col-inclusive-date">Inclusive Date</th>
                                            <th class="col-inclusive-hrs">Inclusive Hrs</th>
                                            <th class="col-purpose">Purpose</th>
                                            <th class="col-target">Target</th>
                                            <th class="col-approver">Approver</th>
                                            <th class="col-action text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="dt-bottom-host" data-table-host="otrTableReq" data-page-window="adjacent"></div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-otr-approved" role="tabpanel">
                    <div class="table-shell">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otReqTable dtr-data-table" id="otrTableApproved">
                                    <thead>
                                        <tr>
                                            <th class="col-no">No.</th>
                                            <th class="col-name">Name</th>
                                            <th class="col-filing-date">Filing Date</th>
                                            <th class="col-inclusive-date">Inclusive Date</th>
                                            <th class="col-inclusive-hrs">Inclusive Hrs</th>
                                            <th class="col-purpose">Purpose</th>
                                            <th class="col-target">Target</th>
                                            <th class="col-approver">Approver</th>
                                            <th class="col-action text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="dt-bottom-host" data-table-host="otrTableApproved" data-page-window="adjacent"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="processModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="processForm" class="modal-content process-modal-content">
            @csrf
            <input type="hidden" id="process_id">

            <div class="modal-header process-modal-header">
                <div>
                    <h5 class="modal-title fw-semibold mb-1">Process Overtime Request</h5>
                    <small class="text-muted">Set benefit, rate, date coverage, and overtime hours.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body process-modal-body">
                <div class="process-panel">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Name</label>
                            <input type="text" class="form-control" id="process_employee_name" readonly>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Purpose</label>
                            <textarea class="form-control" id="process_purpose" rows="2" readonly></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Date From</label>
                            <input type="date" class="form-control" id="process_date_from" name="date_from" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Date To</label>
                            <input type="date" class="form-control" id="process_date_to" name="date_to" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Filed OT Time Range(s)</label>
                            <div class="process-segment-list" id="process_ot_segments"></div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Approved Payable Time Range(s)</label>
                            <div class="process-payable-list" id="process_payable_segments"></div>
                            <template id="processPayableSegmentTemplate">
                                <div class="process-payable-row">
                                    <span class="process-segment-no">__NO__</span>
                                    <div>
                                        <label class="form-label small mb-1">Start</label>
                                        <input type="datetime-local" class="form-control process-payable-start" name="approved_payable_segments[__INDEX__][start]" required>
                                    </div>
                                    <div>
                                        <label class="form-label small mb-1">End</label>
                                        <input type="datetime-local" class="form-control process-payable-end" name="approved_payable_segments[__INDEX__][end]" required>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Adjustment Reason</label>
                            <textarea class="form-control" id="process_manual_adjustment_reason" name="manual_adjustment_reason" rows="2"></textarea>
                            <div class="small text-muted mt-1">Use this only when the approved payable OT time is different from machine logs. Approved ranges support overnight OT.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Type of Benefit</label>
                            <select class="form-select select2" id="benefit_id" name="benefit_id" required>
                                <option value="">Select benefit...</option>
                            </select>
                            <div class="small mt-1 d-none" id="benefitSuggestion"></div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">OT Rate (%)</label>
                            <input type="number" step="0.001" min="0" class="form-control" id="rate_per_hour" name="rate_per_hour" required>
                        </div>

                        <div class="col-12 d-none" id="holidayRatePanel">
                            <div class="holiday-rate-panel">
                                <div class="holiday-rate-copy">
                                    <div class="holiday-rate-title">
                                        <i class="bi bi-calendar-check me-1"></i>
                                        <span id="holidayRateTitle">Holiday detected</span>
                                    </div>
                                    <div class="holiday-rate-description" id="holidayRateDescription"></div>
                                </div>
                                <div class="form-check form-switch holiday-rate-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="use_holiday_rate" name="use_holiday_rate" value="1">
                                    <label class="form-check-label" for="use_holiday_rate">Use holiday rate</label>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <div class="modal-footer process-modal-footer">
                <button type="submit" class="btn btn-success modal-btn" id="btnSaveProcessOt">
                    <i class="bi bi-check2-square"></i> Save
                </button>
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    Close
                </button>
            </div>
        </form>
    </div>
</div>
@can('overtime print settings manage') @include('pages.partials.overtime_print_settings_modal') @endcan
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.dtr_filling.overtime_request.index')),
        load: @json(route('transaction.dtr_filling.overtime_request.load')),
        approved: @json(route('transaction.dtr_filling.overtime_request.approved')),
        modal: @json(route('transaction.dtr_filling.overtime_request.modal', ['id' => '__ID__'])),
        benefits: @json(route('transaction.dtr_filling.overtime_request.benefits')),
        holidays: @json(route('transaction.dtr_filling.overtime_request.holidays')),
        process: @json(route('transaction.dtr_filling.overtime_request.process', ['id' => '__ID__']))
        ,print: @json(route('transaction.dtr_filling.overtime_request.print', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view overtime request transaction') ?? false),
        download: false,
        process: @json(auth()->user()?->can('process overtime request transaction') ?? false),
        print: @json(auth()->user()?->can('transaction overtime request print') ?? false)
    }
};
window.overtimePrintSettingsConfig = {
    load: @json(route('transaction.dtr_filling.overtime_request.settings')),
    save: @json(route('transaction.dtr_filling.overtime_request.settings.save'))
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/dtr_filling/overtime_request.js') }}?v={{ filemtime(public_path('js/transaction/dtr_filling/overtime_request.js')) }}"></script>
<script src="{{ asset('js/overtime/overtime_print_settings.js') }}"></script>
@endpush
