@extends('layouts.app')

@section('title', 'Travel Pass Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travelpassapproval.css') }}?v={{ filemtime(public_path('assets/css/employee_page/travelpassapproval.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page tp-approval-page" id="travelPassApprovalPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Travel Pass Approval</h5>
                <small class="text-muted">Review travel requests assigned to you.</small>
            </div>
            <div class="tp-approval-search-wrap">
                <label class="visually-hidden" for="tpApprovalSearch">Search travel pass requests</label>
                <input
                    type="search"
                    id="tpApprovalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search travel pass requests..."
                    autocomplete="off"
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="employee-filing-filters tp-approval-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="tpTravelDateFrom">Travel Date From</label>
                        <input type="date" class="form-control" id="tpTravelDateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="tpTravelDateTo">To</label>
                        <input type="date" class="form-control" id="tpTravelDateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="tpApprovalStatus">Status</label>
                        <select class="form-select" id="tpApprovalStatus">
                            <option value="all" selected>All Status</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="tp-table-shell">
                <div class="tp-table-viewport">
                    <div class="tp-table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="tpApprovalTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th class="tp-col-employee">Employee</th>
                                    <th class="tp-col-date">Travel Date</th>
                                    <th class="tp-col-driver">Driver</th>
                                    <th class="tp-col-vehicle">Vehicle</th>
                                    <th class="tp-col-purpose">Purpose</th>
                                    <th class="tp-col-status">Status</th>
                                    <th class="tp-col-action text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="tpApprovalTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal tp-approval-modal" id="tpApprovalReviewModal" tabindex="-1" aria-labelledby="tpApprovalReviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="fas fa-clipboard-check" aria-hidden="true"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0" id="tpApprovalReviewModalLabel">Travel Pass Approval Details</h5>
                        <small>Review the itinerary and passenger details before taking action.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body tp-approval-modal-body" id="tpApprovalReviewBody">
                <div class="text-center py-4 text-muted">Loading travel pass details...</div>
            </div>
            <div class="modal-footer approval-decision-footer" id="tpApprovalReviewFooter">
                <button type="button" class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal">
                    <i class="fas fa-times" aria-hidden="true"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.travelPassApprovalConfig = {
    list: @json(route('employee_page.approval.travel_pass.list')),
    show: @json(route('employee_page.approval.travel_pass.show', ['id' => '__ID__'])),
    approve: @json(route('employee_page.approval.travel_pass.approve', ['id' => '__ID__'])),
    reject: @json(route('employee_page.approval.travel_pass.reject', ['id' => '__ID__'])),
    csrf: @json(csrf_token()),
    timezone: @json(config('app.timezone')),
    canApprove: @json(auth()->user()->can('employee travel pass approvals approve')),
    canReject: @json(auth()->user()->can('employee travel pass approvals reject'))
};
</script>
<script src="{{ asset('js/employee_page/approval/travel_pass/travel_pass.js') }}?v={{ filemtime(public_path('js/employee_page/approval/travel_pass/travel_pass.js')) }}"></script>
@endpush
