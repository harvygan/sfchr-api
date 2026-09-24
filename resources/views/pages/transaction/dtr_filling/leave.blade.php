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
                        <i class="fas fa-calendar-check" aria-hidden="true"></i>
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
                    <section class="lf-identity-panel lf-card-full" aria-label="Employee and leave request">
                        <div class="lf-identity-main">
                            <div class="lf-identity-icon"><i class="fas fa-user" aria-hidden="true"></i></div>
                            <div class="lf-identity-copy">
                                <span class="lf-identity-eyebrow">Leave Request</span>
                                <h5 id="view_employee_name"></h5>
                                <div class="lf-identity-subtitle">
                                    <span id="view_employee_code"></span>
                                    <span class="lf-identity-separator">·</span>
                                    <span id="view_department"></span>
                                    <span class="lf-identity-separator">·</span>
                                    <span id="view_designation"></span>
                                </div>
                                <div class="lf-identity-branch">Branch: <span id="view_branch"></span></div>
                            </div>
                        </div>
                        <div class="lf-identity-aside">
                            <div class="lf-identity-meta"><span>Status</span><strong id="view_status"></strong></div>
                            <div class="lf-identity-meta"><span>Filed</span><strong id="view_filing_date"></strong></div>
                        </div>
                    </section>

                    <section class="lf-card">
                        <div class="lf-card-head">
                            <div class="lf-card-head-icon"><i class="fas fa-file-alt" aria-hidden="true"></i></div>
                            <div><h6>Leave Request</h6><small>Dates, duration and submitted details</small></div>
                        </div>
                        <div class="lf-card-body lf-request-body">
                            <div class="lf-request-highlight">
                                <div><span class="lf-info-label">Leave Type</span><strong class="lf-info-value" id="view_leave_type"></strong></div>
                                <div><span class="lf-info-label">Working Days</span><strong class="lf-info-value" id="view_nwd"></strong></div>
                                <div><span class="lf-info-label">Duration</span><strong class="lf-info-value" id="view_duration"></strong></div>
                            </div>

                            <div class="lf-date-range">
                                <div><span class="lf-info-label">Inclusive From</span><strong class="lf-info-value" id="view_inclusive_from"></strong></div>
                                <span aria-hidden="true">→</span>
                                <div><span class="lf-info-label">Inclusive To</span><strong class="lf-info-value" id="view_inclusive_to"></strong></div>
                            </div>

                            <div>
                                <div class="lf-section-title">Application Allocation</div>
                                <div class="lf-credit-strip lf-credit-strip-4">
                                    <div><span>SL</span><strong id="view_apply_sl"></strong></div>
                                    <div><span>VL</span><strong id="view_apply_vl"></strong></div>
                                    <div><span>SIL</span><strong id="view_apply_sil"></strong></div>
                                    <div><span>Total</span><strong id="view_apply_total"></strong></div>
                                </div>
                            </div>

                            <div class="lf-request-notes">
                                <div class="lf-note-item"><span class="lf-info-label">Purpose</span><p id="view_purpose"></p></div>
                                <div class="lf-note-item"><span class="lf-info-label">Spent Leave / Note</span><p id="view_spentname"></p></div>
                            </div>

                            <div class="lf-review-routing">
                                <div><span class="lf-info-label">Recommended By</span><strong id="view_recommended_by"></strong></div>
                                <div class="lf-note-item"><span class="lf-info-label">Immediate Superior Remark</span><p id="view_superior_remark"></p></div>
                            </div>

                            <div>
                                <div class="lf-section-title">Employee Requested Funding</div>
                                <div class="lf-credit-strip">
                                    <div><span>VL</span><strong id="view_requested_vl"></strong></div>
                                    <div><span>SL</span><strong id="view_requested_sl"></strong></div>
                                    <div><span>SIL</span><strong id="view_requested_sil"></strong></div>
                                    <div><span>Paid</span><strong id="view_requested_paid"></strong></div>
                                    <div><span>Unpaid</span><strong id="view_requested_unpaid"></strong></div>
                                    <div><span>Other</span><strong id="view_requested_other"></strong></div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="lf-card">
                        <div class="lf-card-head">
                            <div class="lf-card-head-icon"><i class="fas fa-wallet" aria-hidden="true"></i></div>
                            <div><h6>Credit Context &amp; Final Action</h6><small>Available balances and final HR/Admin allocation</small></div>
                        </div>
                        <div class="lf-card-body lf-final-action-body">
                            <div>
                                <div class="lf-section-title">Current Credit Context</div>
                                <div class="lf-balance-list">
                                    <div class="lf-balance-row"><span>Available</span><strong>VL <span id="view_available_vl"></span></strong><strong>SL <span id="view_available_sl"></span></strong><strong>SIL <span id="view_available_sil"></span></strong></div>
                                    <div class="lf-balance-row"><span>Reserved</span><strong>VL <span id="view_reserved_vl"></span></strong><strong>SL <span id="view_reserved_sl"></span></strong><strong>SIL <span id="view_reserved_sil"></span></strong></div>
                                </div>
                            </div>

                            <div class="lf-section-divider">
                                <div class="lf-section-title">Final HR / Admin Action</div>
                                <div class="hr-final-edit-fields">
                                    <div class="lf-final-edit-grid">
                                        <div>
                                            <label class="form-label" for="approved_vl">Final VL</label>
                                            <input type="number" step="0.001" min="0" class="form-control" id="approved_vl" name="approved_vl">
                                        </div>
                                        <div>
                                            <label class="form-label" for="approved_sl">Final SL</label>
                                            <input type="number" step="0.001" min="0" class="form-control" id="approved_sl" name="approved_sl">
                                        </div>
                                        <div>
                                            <label class="form-label" for="approved_sil">Final SIL</label>
                                            <input type="number" step="0.001" min="0" class="form-control" id="approved_sil" name="approved_sil">
                                        </div>
                                        <div>
                                            <label class="form-label" for="approved_unpaid">Final Unpaid</label>
                                            <input type="number" step="0.001" min="0" class="form-control" id="approved_unpaid" name="approved_unpaid">
                                        </div>
                                        <div>
                                            <label class="form-label" for="approved_other">Final Other</label>
                                            <input type="number" step="0.001" min="0" class="form-control" id="approved_other" name="approved_other">
                                        </div>
                                        <div class="lf-final-edit-wide">
                                            <label class="form-label" for="approved_others_text">Others Text</label>
                                            <input type="text" class="form-control" id="approved_others_text" name="approved_others_text">
                                        </div>
                                        <div class="lf-final-edit-wide">
                                            <label class="form-label" for="funding_reason">Funding Change Reason</label>
                                            <textarea class="form-control" rows="3" id="funding_reason" name="funding_reason"></textarea>
                                        </div>
                                        <div class="lf-final-edit-wide">
                                            <label class="form-label" for="hr_remark">HR Remark</label>
                                            <textarea class="form-control" rows="3" id="hr_remark" name="hr_remark"></textarea>
                                        </div>
                                    </div>
                                </div>

                                <div class="hr-final-readonly">
                                    <div class="lf-section-title">Final Approval Result</div>
                                    <div class="lf-final-summary-grid">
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
                                    <div class="lf-readonly-remark"><span class="lf-info-label">HR Remark</span><div id="view_hr_remark" class="leave-view-box">—</div></div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="lf-card lf-card-full">
                        <div class="lf-card-head">
                            <div class="lf-card-head-icon"><i class="fas fa-calendar-alt" aria-hidden="true"></i></div>
                            <div><h6>DTR / Schedule Review</h6><small>Schedule and attendance review for the leave dates</small></div>
                        </div>
                        <div class="lf-card-body lf-schedule-body">
                            <div class="lf-schedule-table-wrap">
                                <table class="table table-sm align-middle mb-0" id="view_schedule_review_table">
                                    <thead>
                                        <tr>
                                            <th>Date</th><th>Day</th><th>Schedule</th><th>Day Type</th>
                                            <th>Actual Time In</th><th>Actual Time Out</th><th>Current DTR Status</th><th>Proposed Leave Effect</th>
                                        </tr>
                                    </thead>
                                    <tbody id="view_schedule_review_rows">
                                        <tr><td colspan="8" class="text-muted">No schedule review available.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="lf-dtr-effect-summary">
                                <span>DTR Effect <strong id="view_dtr_effect_summary">Pending HR Approval</strong></span>
                                <span>Covered Work Dates <strong id="view_dtr_effect_dates">—</strong></span>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
            <div class="modal-footer approval-decision-footer">
                <button type="button" class="btn btn-outline-danger modal-btn approval-decision-btn approval-decision-disapprove" id="btnDisapproveLeave" title="Disapprove Leave" aria-label="Disapprove Leave">
                    <i class="fas fa-ban" aria-hidden="true"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn approval-decision-btn approval-decision-approve" id="btnApproveLeave" title="Approve Leave" aria-label="Approve Leave">
                    <i class="fas fa-check" aria-hidden="true"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn approval-decision-btn approval-decision-close" data-bs-dismiss="modal" title="Close Leave Details" aria-label="Close Leave Details">
                    <i class="fas fa-times" aria-hidden="true"></i> Close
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
