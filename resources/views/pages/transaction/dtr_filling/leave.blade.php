@extends('layouts.app')

@section('title', 'Leave Filing')

@php
    $today = now()->format('Y-m-d');
    $monthStart = now()->startOfMonth()->format('Y-m-d');
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/leavefilling.css') }}">
@endpush

@section('content')
<div class="page-section" id="leavepage" role="tabpanel">
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Leave Filing</h5>
                <small class="text-muted">Manage leave filings, approvals, and dis-approvals.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end leave-toolbar">
                @can('employee leave print settings manage')
                <button type="button" class="btn btn-outline-primary btn-sm px-3" id="btnLeavePrintSettings">
                    <i class="bi bi-printer"></i> Print Settings
                </button>
                @endcan

                <input
                    type="text"
                    id="leaveSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search name..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <ul class="nav nav-tabs leave-tab-nav" id="leaveTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link active"
                        id="tab-pending"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-pending"
                        type="button"
                        role="tab"
                    >
                        Leave Filing
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-approved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-approved"
                        type="button"
                        role="tab"
                    >
                        List of Approved
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-disapproved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-disapproved"
                        type="button"
                        role="tab"
                    >
                        List of Dis-Approved
                    </button>
                </li>
            </ul>

            <div class="page-filters leave-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="leaveFrom">Filing Date From</label>
                        <input type="date" id="leaveFrom" class="form-control" value="{{ $monthStart }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="leaveTo">Filing Date To</label>
                        <input type="date" id="leaveTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="col-lg-6">
                        <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="text-muted small leave-filter-note">
                            Tip: Changing the date range automatically reloads the active tab.
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-content pt-2">

                <div class="tab-pane fade show active" id="pane-pending" role="tabpanel">
                    <div class="table-shell">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 leaveTable" id="leavePendingTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">No.</th>
                                            <th class="col-date">Filing Date</th>
                                            <th class="col-inclusive">Inclusive Date</th>
                                            <th class="col-duration">Duration</th>
                                            <th class="col-name">Name</th>
                                            <th class="col-nwd">Number of Working Days</th>
                                            <th class="col-leave-day">Leave Day</th>
                                            <th class="col-status">Status</th>
                                            <th class="col-action text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="dt-bottom-host" data-table-host="leavePendingTable"></div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-approved" role="tabpanel">
                    <div class="table-shell">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 leaveTable" id="leaveApprovedTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">No.</th>
                                            <th class="col-date">Filing Date</th>
                                            <th class="col-inclusive">Inclusive Date</th>
                                            <th class="col-duration">Duration</th>
                                            <th class="col-name">Name</th>
                                            <th class="col-nwd">Number of Working Days</th>
                                            <th class="col-leave-day">Leave Day</th>
                                            <th class="col-status">Status</th>
                                            <th class="col-action text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="dt-bottom-host" data-table-host="leaveApprovedTable"></div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-disapproved" role="tabpanel">
                    <div class="table-shell">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 leaveTable" id="leaveDisapprovedTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">No.</th>
                                            <th class="col-date">Filing Date</th>
                                            <th class="col-inclusive">Inclusive Date</th>
                                            <th class="col-duration">Duration</th>
                                            <th class="col-name">Name</th>
                                            <th class="col-nwd">Number of Working Days</th>
                                            <th class="col-leave-day">Leave Day</th>
                                            <th class="col-status">Status</th>
                                            <th class="col-action text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="dt-bottom-host" data-table-host="leaveDisapprovedTable"></div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="leaveActionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="leaveActionForm" class="modal-content">
            @csrf
            <input type="hidden" id="leave_action_id">
            <input type="hidden" id="funding_version" value="0">

            <div class="modal-header">
                <div class="lf-modal-title">
                    <div class="lf-modal-title-icon">
                        <i class="bi bi-calendar2-check"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Leave Approval Details</h4>
                        <small class="text-muted">Review leave details and process final HR / Admin action.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="lf-modal-layout">

                    <div class="lf-card">
                        <div class="lf-card-head">
                            <div class="lf-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Employee and filing summary</small>
                            </div>
                        </div>

                        <div class="lf-card-body">
                            <div class="lf-info-grid lf-info-grid-4">
                                <div class="lf-info-item">
                                    <span class="lf-info-label">Employee</span>
                                    <div class="lf-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Code</span>
                                    <div class="lf-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Status</span>
                                    <div class="lf-info-value" id="view_status"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Designation</span>
                                    <div class="lf-info-value" id="view_designation"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Department</span>
                                    <div class="lf-info-value" id="view_department"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Branch</span>
                                    <div class="lf-info-value" id="view_branch"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Filing Date</span>
                                    <div class="lf-info-value" id="view_filing_date"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Inclusive From</span>
                                    <div class="lf-info-value" id="view_inclusive_from"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Inclusive To</span>
                                    <div class="lf-info-value" id="view_inclusive_to"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Leave Type</span>
                                    <div class="lf-info-value" id="view_leave_type"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Number of Working Days</span>
                                    <div class="lf-info-value" id="view_nwd"></div>
                                </div>
                                <div class="lf-info-item">
                                    <span class="lf-info-label">Duration</span>
                                    <div class="lf-info-value" id="view_duration"></div>
                                </div>

                            </div>
                        </div>
                    </div>

                    <div class="lf-card">
                        <div class="lf-card-head">
                            <div class="lf-card-head-icon">
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div>
                                <h6>Leave Application Details</h6>
                                <small>Leave allocation and submitted remarks</small>
                            </div>
                        </div>

                        <div class="lf-card-body">
                            <div class="lf-bottom-grid">
                                <div class="lf-stack">
                                    <div class="lf-info-grid lf-info-grid-3">
                                        <div class="lf-info-item">
                                            <span class="lf-info-label">SL</span>
                                            <div class="lf-info-value" id="view_apply_sl"></div>
                                        </div>

                                        <div class="lf-info-item">
                                            <span class="lf-info-label">VL</span>
                                            <div class="lf-info-value" id="view_apply_vl"></div>
                                        </div>

                                        <div class="lf-info-item">
                                            <span class="lf-info-label">SIL</span>
                                            <div class="lf-info-value" id="view_apply_sil"></div>
                                        </div>

                                        <div class="lf-info-item">
                                            <span class="lf-info-label">Total</span>
                                            <div class="lf-info-value" id="view_apply_total"></div>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="form-label">Spent Leave / Note</label>
                                        <div id="view_spentname" class="leave-view-box"></div>
                                    </div>

                                    <div>
                                        <label class="form-label">Purpose</label>
                                        <div id="view_purpose" class="leave-view-box"></div>
                                    </div>

                                    <div>
                                        <label class="form-label">Recommended By</label>
                                        <div id="view_recommended_by" class="leave-view-box"></div>
                                    </div>

                                    <div>
                                        <label class="form-label">Immediate Superior Remark</label>
                                        <div id="view_superior_remark" class="leave-view-box"></div>
                                    </div>

                                    <div>
                                        <div class="lf-section-title">Employee Requested Funding</div>
                                        <div class="lf-info-grid lf-info-grid-3">
                                            <div class="lf-info-item"><span class="lf-info-label">Requested VL</span><div class="lf-info-value" id="view_requested_vl"></div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Requested SL</span><div class="lf-info-value" id="view_requested_sl"></div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Requested SIL</span><div class="lf-info-value" id="view_requested_sil"></div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Requested Paid</span><div class="lf-info-value" id="view_requested_paid"></div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Requested Unpaid</span><div class="lf-info-value" id="view_requested_unpaid"></div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Requested Other</span><div class="lf-info-value" id="view_requested_other"></div></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="lf-stack">
                                    <div class="lf-section-title">Current Credit Context</div>
                                    <div class="lf-info-grid lf-info-grid-3 mb-3">
                                        <div class="lf-info-item"><span class="lf-info-label">Available VL</span><div class="lf-info-value" id="view_available_vl"></div></div>
                                        <div class="lf-info-item"><span class="lf-info-label">Available SL</span><div class="lf-info-value" id="view_available_sl"></div></div>
                                        <div class="lf-info-item"><span class="lf-info-label">Available SIL</span><div class="lf-info-value" id="view_available_sil"></div></div>
                                        <div class="lf-info-item"><span class="lf-info-label">Reserved VL</span><div class="lf-info-value" id="view_reserved_vl"></div></div>
                                        <div class="lf-info-item"><span class="lf-info-label">Reserved SL</span><div class="lf-info-value" id="view_reserved_sl"></div></div>
                                        <div class="lf-info-item"><span class="lf-info-label">Reserved SIL</span><div class="lf-info-value" id="view_reserved_sil"></div></div>
                                    </div>

                                    <div class="lf-section-title">Final HR / Admin Action</div>

                                    <div class="hr-final-edit-fields">
                                        <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label" for="approved_vl">Final VL</label>
                                            <input
                                                type="number"
                                                step="0.001"
                                                min="0"
                                                class="form-control"
                                                id="approved_vl"
                                                name="approved_vl"
                                            >
                                        </div>

                                        <div class="col-md-4">
                                            <label class="form-label" for="approved_sl">Final SL</label>
                                            <input
                                                type="number"
                                                step="0.001"
                                                min="0"
                                                class="form-control"
                                                id="approved_sl"
                                                name="approved_sl"
                                            >
                                        </div>

                                        <div class="col-md-4">
                                            <label class="form-label" for="approved_sil">Final SIL</label>
                                            <input
                                                type="number"
                                                step="0.001"
                                                min="0"
                                                class="form-control"
                                                id="approved_sil"
                                                name="approved_sil"
                                            >
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label" for="approved_unpaid">Final Unpaid</label>
                                            <input type="number" step="0.001" min="0" class="form-control" id="approved_unpaid" name="approved_unpaid">
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label" for="approved_other">Final Other</label>
                                            <input type="number" step="0.001" min="0" class="form-control" id="approved_other" name="approved_other">
                                        </div>

                                        <div class="col-12">
                                            <label class="form-label" for="approved_others_text">Others Text</label>
                                            <input
                                                type="text"
                                                class="form-control"
                                                id="approved_others_text"
                                                name="approved_others_text"
                                            >
                                        </div>

                                        <div class="col-12">
                                            <label class="form-label" for="funding_reason">Funding Change Reason</label>
                                            <textarea class="form-control" rows="3" id="funding_reason" name="funding_reason"></textarea>
                                        </div>

                                        <div class="col-12">
                                            <label class="form-label" for="hr_remark">HR Remark</label>
                                            <textarea
                                                class="form-control"
                                                rows="6"
                                                id="hr_remark"
                                                name="hr_remark"
                                            ></textarea>
                                        </div>
                                        </div>
                                    </div>

                                    <div class="hr-final-readonly">
                                        <div class="lf-section-title">Final Approval Result</div>
                                        <div class="lf-info-grid lf-info-grid-3">
                                            <div class="lf-info-item"><span class="lf-info-label">Approved VL</span><div class="lf-info-value" id="view_approved_vl">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Approved SL</span><div class="lf-info-value" id="view_approved_sl">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Approved SIL</span><div class="lf-info-value" id="view_approved_sil">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Final Paid</span><div class="lf-info-value" id="view_final_paid">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Final Unpaid</span><div class="lf-info-value" id="view_final_unpaid">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Final Other</span><div class="lf-info-value" id="view_final_other">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Others Text</span><div class="lf-info-value" id="view_approved_others_text">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Funding Change Reason</span><div class="lf-info-value" id="view_funding_reason">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">Approval Actor</span><div class="lf-info-value" id="view_approval_actor">—</div></div>
                                            <div class="lf-info-item"><span class="lf-info-label">DTR Effect</span><div class="lf-info-value" id="view_dtr_effect_status">Pending HR Approval</div></div>
                                        </div>
                                        <div class="mt-3">
                                            <label class="form-label">HR Remark</label>
                                            <div id="view_hr_remark" class="leave-view-box">—</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="lf-card lf-card-full">
                        <div class="lf-card-head">
                            <div class="lf-card-head-icon">
                                <i class="bi bi-clock-history"></i>
                            </div>
                            <div>
                                <h6>DTR / Schedule Review</h6>
                                <small>Authoritative schedule and attendance preview. No DTR is created by viewing this section.</small>
                            </div>
                        </div>
                        <div class="lf-card-body">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0" id="view_schedule_review_table">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Day</th>
                                            <th>Schedule</th>
                                            <th>Day Type</th>
                                            <th>Actual Time In</th>
                                            <th>Actual Time Out</th>
                                            <th>Current DTR Status</th>
                                            <th>Proposed Leave Effect</th>
                                        </tr>
                                    </thead>
                                    <tbody id="view_schedule_review_rows">
                                        <tr><td colspan="8" class="text-muted">No schedule review available.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="d-flex flex-wrap gap-3 small text-muted mt-3">
                                <span>DTR Effect: <strong id="view_dtr_effect_summary">Pending HR Approval</strong></span>
                                <span>Covered Work Dates: <strong id="view_dtr_effect_dates">—</strong></span>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger modal-btn" id="btnDisapproveLeave" title="Disapprove Leave" aria-label="Disapprove Leave">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn" id="btnApproveLeave" title="Approve Leave" aria-label="Approve Leave">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal" title="Close Leave Details" aria-label="Close Leave Details">
                    <i class="bi bi-x-lg"></i> Close
                </button>
            </div>
        </form>
    </div>
</div>

@include('pages.partials.leave.leave_print_settings_modal')
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.dtr_filling.leave.index')),
        load: @json(route('transaction.dtr_filling.leave.load')),
        approved: @json(route('transaction.dtr_filling.leave.approved')),
        disapproved: @json(route('transaction.dtr_filling.leave.disapproved')),
        show: @json(route('transaction.dtr_filling.leave.show', ['leave' => '__ID__'])),
        print: @json(route('transaction.dtr_filling.leave.print', ['leave' => '__ID__'])),
        printSettings: @json(route('transaction.dtr_filling.leave.print_settings')),
        savePrintSettings: @json(route('transaction.dtr_filling.leave.print_settings.save')),
        approve: @json(route('transaction.dtr_filling.leave.approve')),
        disapprove: @json(route('transaction.dtr_filling.leave.disapprove'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transaction leave') ?? false),
        download: false,
        print: @json(auth()->user()?->can('admin leave print') ?? false),
        managePrintSettings: @json(auth()->user()?->can('employee leave print settings manage') ?? false),
        approve: @json(auth()->user()?->can('approve transaction leave') ?? false),
        disapprove: @json(auth()->user()?->can('disapprove transaction leave') ?? false)
    }
};
</script>
<script src="{{ asset('js/transaction/dtr_filling/leave.js') }}"></script>
<script src="{{ asset('js/leave/leave_print.js') }}"></script>
@endpush
