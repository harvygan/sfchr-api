@extends('layouts.app')

@section('title', 'Leave Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/leaveapproval.css') }}">
@endpush

@section('content')
<div class="page-section" id="leaveApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Leave Approval</h5>
                <small class="text-muted">Review and approve employee leave applications.</small>
            </div>

            <div class="d-flex align-items-center gap-2">
                <input
                    type="text"
                    id="approvalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search leave..."
                >
            </div>
        </div>

        <div class="card-body p-3">

            <div class="approval-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dateFrom">From</label>
                        <input
                            type="date"
                            class="form-control"
                            id="dateFrom"
                            value="{{ now()->startOfMonth()->format('Y-m-d') }}"
                        >
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dateTo">To</label>
                        <input
                            type="date"
                            class="form-control"
                            id="dateTo"
                            value="{{ now()->format('Y-m-d') }}"
                        >
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="filterStatus">Status</label>
                        <select id="filterStatus" class="form-select">
                            <option value="pending" selected>Pending</option>
                            <option value="approved">Approved</option>
                            <option value="disapproved">Disapproved</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="approvalTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">No.</th>
                            <th>Employee</th>
                            <th width="140">Filing Date</th>
                            <th width="180">Inclusive Date</th>
                            <th width="180">Duration</th>
                            <th width="160" class="text-center">Number of Working Days</th>
                            <th width="110" class="text-center">Leave Day</th>
                            <th width="120">Status</th>
                            <th width="150" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="approvalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="approvalForm" class="modal-content">
            @csrf
            <input type="hidden" id="approval_leave_id" name="approval_leave_id">
            <input type="hidden" id="approval_funding_version" value="0">

            <div class="modal-header">
                <div class="la-modal-title">
                    <div class="la-modal-title-icon">
                        <i class="fas fa-calendar-check" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Leave Approval Details</h4>
                        <small class="text-muted">Review leave details and provide your recommendation.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="la-layout">
                    <section class="la-identity-panel la-card-full" aria-label="Employee and request identity">
                        <div class="la-identity-main">
                            <div class="la-identity-icon"><i class="fas fa-user" aria-hidden="true"></i></div>
                            <div class="la-identity-copy">
                                <span class="la-identity-eyebrow">Leave Request</span>
                                <h5 id="view_employee_name"></h5>
                                <div class="la-identity-subtitle">
                                    <span id="view_employee_code"></span>
                                    <span class="la-identity-separator">·</span>
                                    <span id="view_department"></span>
                                    <span class="la-identity-separator">·</span>
                                    <span id="view_designation"></span>
                                </div>
                                <div class="la-identity-branch">Branch: <span id="view_branch"></span></div>
                            </div>
                        </div>
                        <div class="la-identity-aside">
                            <div class="la-status-block"><span>Status</span><strong id="view_status"></strong></div>
                            <div class="la-status-block"><span>Filed</span><strong id="view_filing_date"></strong></div>
                        </div>
                    </section>

                    <section class="la-card">
                        <div class="la-card-head">
                            <div class="la-card-head-icon"><i class="fas fa-file-alt" aria-hidden="true"></i></div>
                            <div><h6>Leave Request</h6><small>Requested dates, duration and leave credits</small></div>
                        </div>
                        <div class="la-card-body la-request-body">
                            <div class="la-request-highlight">
                                <div><span class="la-info-label">Leave Type</span><strong class="la-info-value" id="view_leave_type"></strong></div>
                                <div><span class="la-info-label">Working Days</span><strong class="la-info-value" id="view_nwd"></strong></div>
                                <div><span class="la-info-label">Duration</span><strong class="la-info-value" id="view_duration"></strong></div>
                            </div>

                            <div class="la-date-range">
                                <div><span class="la-info-label">Inclusive From</span><strong class="la-info-value" id="view_inclusive_from"></strong></div>
                                <span class="la-date-arrow" aria-hidden="true">→</span>
                                <div><span class="la-info-label">Inclusive To</span><strong class="la-info-value" id="view_inclusive_to"></strong></div>
                            </div>

                            <div class="la-subsection-label">Requested Leave Credits</div>
                            <div class="la-credit-grid la-credit-grid-requested">
                                <div><span>SL</span><strong id="view_apply_sl"></strong></div>
                                <div><span>VL</span><strong id="view_apply_vl"></strong></div>
                                <div><span>Total</span><strong id="view_apply_total"></strong></div>
                                <div><span>SIL</span><strong id="view_apply_sil"></strong></div>
                                <div><span>Unpaid / Other</span><strong id="view_apply_unpaid"></strong></div>
                            </div>

                            <div class="la-request-notes">
                                <div><span class="la-info-label">Purpose</span><p id="view_purpose"></p></div>
                                <div><span class="la-info-label">Spent Leave / Note</span><p id="view_spentname"></p></div>
                            </div>
                        </div>
                    </section>

                    <section class="la-card">
                        <div class="la-card-head">
                            <div class="la-card-head-icon"><i class="fas fa-calendar-alt" aria-hidden="true"></i></div>
                            <div><h6>Schedule / DTR Preview</h6><small>Scheduled workdays and attendance impact</small></div>
                        </div>
                        <div class="la-card-body la-schedule-body">
                            <div class="la-schedule-table-wrap">
                                <table class="table table-sm align-middle mb-0" id="approval_schedule_review_table">
                                    <thead><tr><th>Date</th><th>Day</th><th>Schedule</th><th>Day Type</th><th>Actual</th><th>Proposed Effect</th></tr></thead>
                                    <tbody id="view_schedule_review_rows"><tr><td colspan="6" class="text-muted">No schedule review available.</td></tr></tbody>
                                </table>
                            </div>
                            <div id="view_workday_preview" class="la-workday-preview"></div>
                        </div>
                    </section>

                    <section class="la-card">
                        <div class="la-card-head">
                            <div class="la-card-head-icon"><i class="fas fa-wallet" aria-hidden="true"></i></div>
                            <div><h6>Funding &amp; Leave Credits</h6><small>Requested, available and reserved balances</small></div>
                        </div>
                        <div class="la-card-body la-funding-body">
                            <div class="la-subsection-label">Funding Requested</div>
                            <div class="la-credit-grid">
                                <div><span>VL</span><strong id="view_requested_vl"></strong></div>
                                <div><span>SL</span><strong id="view_requested_sl"></strong></div>
                                <div><span>SIL</span><strong id="view_requested_sil"></strong></div>
                                <div><span>Paid</span><strong id="view_requested_paid"></strong></div>
                                <div><span>Unpaid</span><strong id="view_requested_unpaid"></strong></div>
                                <div><span>Other</span><strong id="view_requested_other"></strong></div>
                            </div>
                            <div class="la-subsection-label la-balance-heading">Credit Balances</div>
                            <div class="la-balance-grid">
                                <div class="la-balance-row"><span>Available</span><strong>VL <span id="view_available_vl"></span></strong><strong>SL <span id="view_available_sl"></span></strong><strong>SIL <span id="view_available_sil"></span></strong></div>
                                <div class="la-balance-row"><span>Reserved</span><strong>VL <span id="view_reserved_vl"></span></strong><strong>SL <span id="view_reserved_sl"></span></strong><strong>SIL <span id="view_reserved_sil"></span></strong></div>
                            </div>
                            <div class="la-final-funding"><span>Final Approved Funding</span><strong id="view_final_funding">Pending HR approval</strong></div>
                        </div>
                    </section>

                    <section class="la-card">
                        <div class="la-card-head">
                            <div class="la-card-head-icon"><i class="fas fa-comment-alt" aria-hidden="true"></i></div>
                            <div><h6>Recommendation</h6><small>Add a remark when approving or a reason when disapproving</small></div>
                        </div>
                        <div class="la-card-body">
                            <div class="la-recommendation-grid">
                                <div>
                                    <label class="form-label" for="recommendation_remark">Approval Remark</label>
                                    <textarea class="form-control" rows="3" id="recommendation_remark" placeholder="Add a remark for this recommendation"></textarea>
                                </div>
                                <div>
                                    <label class="form-label" for="disapprove_reason">Disapproval Reason</label>
                                    <textarea class="form-control" rows="3" id="disapprove_reason" placeholder="Enter reason if disapproved"></textarea>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <div class="modal-footer approval-decision-footer">
                <button type="button" class="btn btn-outline-danger modal-btn approval-decision-btn approval-decision-disapprove" id="btnDisapproveLeave">
                    <i class="fas fa-ban" aria-hidden="true"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn approval-decision-btn approval-decision-approve" id="btnApproveLeave">
                    <i class="fas fa-check" aria-hidden="true"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn approval-decision-btn approval-decision-close" data-bs-dismiss="modal">
                    <i class="fas fa-times" aria-hidden="true"></i> Close
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.pageConfig = {
        routes: {
            list: @json(route('employee_page.approval.leave.list')),
            show: @json(route('employee_page.approval.leave.show', ['leave' => '__ID__'])),
            approve: @json(route('employee_page.approval.leave.approve', ['leave' => '__ID__'])),
            disapprove: @json(route('employee_page.approval.leave.disapprove', ['leave' => '__ID__']))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()->can('employee approval leave')),
            create: false,
            edit: @json(auth()->user()->can('employee approval leave')),
            delete: false,
            download: false
        }
    };
</script>
<script src="{{ asset('js/employee_page/approval/leave/leave.js') }}"></script>
@endpush
