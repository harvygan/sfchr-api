@extends('layouts.app')

@section('title', 'Overtime Request Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimerequestapproval.css') }}?v={{ filemtime(public_path('assets/css/employee_page/overtimerequestapproval.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page" id="overtimeRequestApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Request Approval</h5>
                <small class="text-muted">Review and act on employee overtime requests.</small>
            </div>

            <div class="d-flex align-items-center gap-2 overtime-approval-search-wrap">
                <input
                    type="search"
                    id="approvalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search overtime request..."
                    aria-label="Search overtime requests"
                    autocomplete="off"
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="approval-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dateFrom">Filing Date From</label>
                        <input
                            type="date"
                            class="form-control"
                            id="dateFrom"
                            value="{{ now()->startOfMonth()->format('Y-m-d') }}"
                        >
                    </div>

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dateTo">To</label>
                        <input
                            type="date"
                            class="form-control"
                            id="dateTo"
                            value="{{ now()->format('Y-m-d') }}"
                        >
                    </div>

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="filterStatus">Status</label>
                        <select id="filterStatus" class="form-select">
                            <option value="pending" selected>Pending</option>
                            <option value="approved">Approved</option>
                            <option value="deleted">Deleted</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="otra-table-shell">
                <div class="otra-table-viewport">
                    <div class="otra-table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="approvalTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th class="otra-col-number">No.</th>
                                    <th>Employee</th>
                                    <th class="otra-col-date">Filing Date</th>
                                    <th class="otra-col-date">Inclusive Date</th>
                                    <th>Purpose</th>
                                    <th>Status</th>
                                    <th class="otra-col-action text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="approvalTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="approvalModal" tabindex="-1" aria-labelledby="approvalModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable overtime-approval-dialog">
        <div class="modal-content border-0">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon">
                        <i class="fas fa-clock" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0" id="approvalModalTitle">Overtime Request Details</h5>
                        <small>Review the request and payable time before deciding.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="otra-modal-summary">
                    <div class="otra-summary-identity">
                        <div class="otra-summary-avatar">
                            <i class="fas fa-user" aria-hidden="true"></i>
                        </div>
                        <div class="otra-summary-copy">
                            <span class="otra-summary-eyebrow">Overtime Request</span>
                            <h6 id="view_employee_name" class="otra-summary-name"></h6>
                            <div class="otra-summary-meta">
                                <span class="otra-summary-meta-item" data-hide-empty><span id="view_employee_code"></span></span>
                                <span class="otra-summary-meta-item" data-hide-empty><span id="view_department"></span></span>
                                <span class="otra-summary-meta-item" data-hide-empty><span id="view_designation"></span></span>
                            </div>
                        </div>
                    </div>
                    <div class="otra-summary-status-wrap">
                        <span class="otra-summary-status-label">Status</span>
                        <span id="view_status" class="otra-status-pill"></span>
                    </div>
                </div>

                <div class="otra-layout">
                    <div class="otra-card">
                        <div class="otra-card-head">
                            <div class="otra-card-head-icon">
                                <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                            </div>
                            <div>
                                <h6>Filing Details</h6>
                                <small>Employee assignment and requested dates</small>
                            </div>
                        </div>

                        <div class="otra-card-body">
                            <div class="otra-info-grid">
                                <div class="otra-info-item" data-hide-empty>
                                    <span class="otra-info-label">Branch</span>
                                    <div class="otra-info-value" id="view_branch"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Filing Date</span>
                                    <div class="otra-info-value" id="view_filling_date"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Inclusive From</span>
                                    <div class="otra-info-value" id="view_inclusive_from"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Inclusive To</span>
                                    <div class="otra-info-value" id="view_inclusive_to"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="otra-card">
                        <div class="otra-card-head">
                            <div class="otra-card-head-icon">
                                <i class="fas fa-file-alt" aria-hidden="true"></i>
                            </div>
                            <div>
                                <h6>Request Details</h6>
                                <small>Approval routing, requested time and work details</small>
                            </div>
                        </div>

                        <div class="otra-card-body">
                            <div class="otra-info-grid otra-info-grid-2">
                                <div class="otra-info-item" data-hide-empty>
                                    <span class="otra-info-label">Filed By</span>
                                    <div class="otra-info-value" id="view_filed_by"></div>
                                </div>

                                <div class="otra-info-item" data-hide-empty>
                                    <span class="otra-info-label" id="view_department_approver_label">Department Approver</span>
                                    <div class="otra-info-value" id="view_immediate_superior"></div>
                                </div>

                                <div class="otra-info-item" id="view_legacy_hrad_item" data-hide-empty>
                                    <span class="otra-info-label">HRAD</span>
                                    <div class="otra-info-value" id="view_hrad"></div>
                                </div>

                                <div class="otra-info-item" id="view_legacy_approved_by_item" data-hide-empty>
                                    <span class="otra-info-label">Approved By</span>
                                    <div class="otra-info-value" id="view_approved_by"></div>
                                </div>

                                <div class="otra-info-item otra-info-item-wide">
                                    <span class="otra-info-label">Filed OT Time Range(s)</span>
                                    <div class="otra-segment-list" id="view_ot_segments"></div>
                                </div>
                            </div>

                            <div class="otra-notes-grid">
                                <div class="otra-note-section">
                                    <label class="form-label">Purpose</label>
                                    <div id="view_purpose" class="otra-content-box"></div>
                                </div>

                                <div class="otra-note-section">
                                    <label class="form-label">Target Accomplishment</label>
                                    <div id="view_target_accomplishment" class="otra-content-box"></div>
                                </div>

                                <div class="otra-note-section otra-note-section-wide" id="existingDisapprovalReasonWrap" hidden>
                                    <label class="form-label">Existing Disapproval Reason</label>
                                    <div id="view_existing_reason" class="otra-content-box"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="otra-card otra-review-card" id="reviewActionCard">
                    <div class="otra-card-head">
                        <div class="otra-card-head-icon">
                            <i class="fas fa-clipboard-check" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h6>Approval Review</h6>
                            <small>Confirm payable time or provide a disapproval reason</small>
                        </div>
                    </div>
                    <div class="otra-card-body otra-review-grid">
                        <div id="payableAdjustmentWrap">
                            <label class="form-label fw-semibold">Approved Payable OT Time</label>
                            <div class="otra-payable-list" id="approved_payable_segments"></div>
                            <template id="approvedPayableSegmentTemplate">
                                <div class="otra-payable-row">
                                    <span class="otra-segment-no">__NO__</span>
                                    <div>
                                        <label class="form-label small mb-1">Start</label>
                                        <input type="datetime-local" class="form-control approved-payable-start" name="approved_payable_segments[__INDEX__][start]" required>
                                    </div>
                                    <div>
                                        <label class="form-label small mb-1">End</label>
                                        <input type="datetime-local" class="form-control approved-payable-end" name="approved_payable_segments[__INDEX__][end]" required>
                                    </div>
                                </div>
                            </template>
                            <label class="form-label small mt-3 mb-1" for="manual_adjustment_reason">Adjustment Reason</label>
                            <textarea class="form-control" rows="2" id="manual_adjustment_reason" placeholder="Explain changes to the payable time, if any"></textarea>
                            <div class="small text-muted mt-1">Only required when approved payable time differs from machine logs.</div>
                        </div>

                        <div id="disapproveReasonWrap">
                            <label class="form-label" for="disapprove_reason">Disapproval Reason</label>
                            <textarea
                                class="form-control"
                                rows="3"
                                id="disapprove_reason"
                                placeholder="Enter the reason for disapproval"
                            ></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer approval-decision-footer">
                <input type="hidden" id="approval_ot_id" name="approval_ot_id">

                <button type="button" class="btn btn-outline-danger modal-btn approval-decision-btn approval-decision-disapprove" id="btnDisapproveOT">
                    <i class="fas fa-ban" aria-hidden="true"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn approval-decision-btn approval-decision-approve" id="btnApproveOT">
                    <i class="fas fa-check" aria-hidden="true"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn approval-decision-btn approval-decision-close" data-bs-dismiss="modal">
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
    window.pageConfig = {
        routes: {
            list: @json(route('employee_page.approval.overtime_request.list')),
            show: @json(route('employee_page.approval.overtime_request.show', ['id' => '__ID__'])),
            approve: @json(route('employee_page.approval.overtime_request.approve', ['id' => '__ID__'])),
            disapprove: @json(route('employee_page.approval.overtime_request.disapprove', ['id' => '__ID__']))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()->can('employee approval overtime request')),
            create: false,
            edit: @json(auth()->user()->can('employee approval overtime request')),
            delete: false,
            download: false
        }
    };
</script>
<script src="{{ asset('js/employee_page/approval/overtime_request/overtime_request.js') }}?v={{ filemtime(public_path('js/employee_page/approval/overtime_request/overtime_request.js')) }}"></script>
@endpush
