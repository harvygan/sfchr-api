@extends('layouts.app')

@section('title', 'Leave Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/leaveapproval.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval-actions.css') }}">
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
                        <i class="bi bi-calendar2-check"></i>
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
                    <div class="la-card la-card-full">
                        <div class="la-card-head">
                            <div class="la-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Basic employee and filing details</small>
                            </div>
                        </div>

                        <div class="la-card-body">
                            <div class="la-info-grid">
                                <div class="la-info-item">
                                    <span class="la-info-label">Employee</span>
                                    <div class="la-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Code</span>
                                    <div class="la-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Status</span>
                                    <div class="la-info-value" id="view_status"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Designation</span>
                                    <div class="la-info-value" id="view_designation"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Department</span>
                                    <div class="la-info-value" id="view_department"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Branch</span>
                                    <div class="la-info-value" id="view_branch"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Filing Date</span>
                                    <div class="la-info-value" id="view_filing_date"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Inclusive From</span>
                                    <div class="la-info-value" id="view_inclusive_from"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Inclusive To</span>
                                    <div class="la-info-value" id="view_inclusive_to"></div>
                                </div>
                                <div class="la-info-item">
                                    <span class="la-info-label">Duration</span>
                                    <div class="la-info-value" id="view_duration"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="la-card la-card-full la-request-review-card">
                        <div class="la-card-head">
                            <div class="la-card-head-icon">
                                <i class="bi bi-clipboard-data"></i>
                            </div>
                            <div>
                                <h6>Leave Application Details</h6>
                                <small>Type, working days, and requested funding</small>
                            </div>
                        </div>

                        <div class="la-card-body">
                            <div class="la-request-review-grid">
                                <div class="la-request-column">
                            <div class="la-info-grid">
                                <div class="la-info-item">
                                    <span class="la-info-label">Leave Type</span>
                                    <div class="la-info-value" id="view_leave_type"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Number of Working Days</span>
                                    <div class="la-info-value" id="view_nwd"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">SL</span>
                                    <div class="la-info-value" id="view_apply_sl"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">VL</span>
                                    <div class="la-info-value" id="view_apply_vl"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Total</span>
                                    <div class="la-info-value" id="view_apply_total"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">SIL</span>
                                    <div class="la-info-value" id="view_apply_sil"></div>
                                </div>

                                <div class="la-info-item">
                                    <span class="la-info-label">Unpaid / Other</span>
                                    <div class="la-info-value" id="view_apply_unpaid"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Spent Leave / Note</label>
                                <div id="view_spentname" class="la-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Purpose</label>
                                <div id="view_purpose" class="la-content-box"></div>
                            </div>
                                </div>

                                <div class="la-request-column">
                            <div class="mt-3">
                                <label class="form-label">Schedule / DTR Preview</label>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0" id="approval_schedule_review_table">
                                        <thead><tr><th>Date</th><th>Day</th><th>Schedule</th><th>Day Type</th><th>Actual</th><th>Proposed Effect</th></tr></thead>
                                        <tbody id="view_schedule_review_rows"><tr><td colspan="6" class="text-muted">No schedule review available.</td></tr></tbody>
                                    </table>
                                </div>
                                <div id="view_workday_preview" class="la-content-box mt-2"></div>
                            </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="la-card la-card-full">
                        <div class="la-card-head">
                            <div class="la-card-head-icon"><i class="bi bi-wallet2"></i></div>
                            <div><h6>Funding and Credit Context</h6><small>Requested funding and current balance context</small></div>
                        </div>
                        <div class="la-card-body">
                            <div class="la-info-grid">
                                <div class="la-info-item"><span class="la-info-label">Requested VL</span><div class="la-info-value" id="view_requested_vl"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Requested SL</span><div class="la-info-value" id="view_requested_sl"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Requested SIL</span><div class="la-info-value" id="view_requested_sil"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Requested Paid</span><div class="la-info-value" id="view_requested_paid"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Requested Unpaid</span><div class="la-info-value" id="view_requested_unpaid"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Requested Other</span><div class="la-info-value" id="view_requested_other"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Available VL</span><div class="la-info-value" id="view_available_vl"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Available SL</span><div class="la-info-value" id="view_available_sl"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Available SIL</span><div class="la-info-value" id="view_available_sil"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Reserved VL</span><div class="la-info-value" id="view_reserved_vl"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Reserved SL</span><div class="la-info-value" id="view_reserved_sl"></div></div>
                                <div class="la-info-item"><span class="la-info-label">Reserved SIL</span><div class="la-info-value" id="view_reserved_sil"></div></div>
                            </div>
                            <div class="mt-3"><label class="form-label">Final Approved Funding</label><div id="view_final_funding" class="la-content-box">Pending HR approval</div></div>
                        </div>
                    </div>

                    <div class="la-card la-card-full">
                        <div class="la-card-head">
                            <div class="la-card-head-icon">
                                <i class="bi bi-chat-left-text"></i>
                            </div>
                            <div>
                                <h6>Recommendation</h6>
                                <small>Provide your remark or disapproval reason</small>
                            </div>
                        </div>

                        <div class="la-card-body">
                            <div class="la-recommendation-grid">
                            <div>
                                <label class="form-label" for="recommendation_remark">Recommendation Remark</label>
                                <textarea class="form-control" rows="5" id="recommendation_remark" placeholder="Enter recommendation remark"></textarea>
                            </div>

                            <div>
                                <label class="form-label" for="disapprove_reason">Disapproval Reason</label>
                                <textarea class="form-control" rows="5" id="disapprove_reason" placeholder="Enter reason if disapproved"></textarea>
                            </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger modal-btn" id="btnDisapproveLeave">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn" id="btnApproveLeave">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Close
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
