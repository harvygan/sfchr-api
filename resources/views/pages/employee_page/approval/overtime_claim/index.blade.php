@extends('layouts.app')

@section('title', 'Overtime Claim Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimeclaimapproval.css') }}">
@endpush

@section('content')
<div class="page-section" id="overtimeClaimApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Claim Approval</h5>
                <small class="text-muted">Review and act on employee overtime claims.</small>
            </div>

            <div class="d-flex align-items-center gap-2">
                <input
                    type="text"
                    id="approvalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search overtime claim..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="approval-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dateFrom">Filing Date From</label>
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
                            <option value="deleted">Deleted</option>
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
                            <th width="180">Employee</th>
                            <th width="130">Filing Date</th>
                            <th width="180">Inclusive Date</th>
                            <th>Accomplishment</th>
                            <th width="180">Status</th>
                            <th width="170" class="text-end">Action</th>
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
        <div class="modal-content border-0">
            <div class="modal-header">
                <div class="otca-modal-title">
                    <div class="otca-modal-title-icon">
                        <i class="bi bi-clipboard-check"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Overtime Claim Details</h4>
                        <small class="text-muted">Review the overtime claim and provide your action.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="otca-layout">
                    <div class="otca-card otca-card-full">
                        <div class="otca-card-head">
                            <div class="otca-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Basic employee and filing details</small>
                            </div>
                        </div>

                        <div class="otca-card-body">
                            <div class="otca-info-grid">
                                <div class="otca-info-item">
                                    <span class="otca-info-label">Employee</span>
                                    <div class="otca-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Code</span>
                                    <div class="otca-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Status</span>
                                    <div class="otca-info-value" id="view_status"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Designation</span>
                                    <div class="otca-info-value" id="view_designation"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Department</span>
                                    <div class="otca-info-value" id="view_department"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Branch</span>
                                    <div class="otca-info-value" id="view_branch"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Filing Date</span>
                                    <div class="otca-info-value" id="view_filling_date"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Inclusive From</span>
                                    <div class="otca-info-value" id="view_inclusive_from"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Inclusive To</span>
                                    <div class="otca-info-value" id="view_inclusive_to"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="otca-card">
                        <div class="otca-card-head">
                            <div class="otca-card-head-icon">
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div>
                                <h6>Overtime Claim Details</h6>
                                <small>Routing, inclusive hours and claim content</small>
                            </div>
                        </div>

                        <div class="otca-card-body">
                            <div class="otca-info-grid otca-info-grid-2">
                                <div class="otca-info-item">
                                    <span class="otca-info-label">Filed By</span>
                                    <div class="otca-info-value" id="view_filed_by"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label" id="view_claim_department_approver_label">Department Approver</span>
                                    <div class="otca-info-value" id="view_immediate_superior"></div>
                                </div>

                                <div class="otca-info-item" id="view_claim_legacy_hrad_item">
                                    <span class="otca-info-label">HRAD</span>
                                    <div class="otca-info-value" id="view_hrad"></div>
                                </div>

                                <div class="otca-info-item" id="view_claim_legacy_approved_by_item">
                                    <span class="otca-info-label">Approved By</span>
                                    <div class="otca-info-value" id="view_approved_by"></div>
                                </div>

                                <div class="otca-info-item">
                                    <span class="otca-info-label">Inclusive Hours</span>
                                    <div class="otca-info-value" id="view_inclusive_hours"></div>
                                </div>
                                <div class="otca-info-item">
                                    <span class="otca-info-label">Filed OT Time</span>
                                    <div class="otca-info-value" id="view_filed_ot_time"></div>
                                </div>
                                <div class="otca-info-item">
                                    <span class="otca-info-label">Approved Payable Time</span>
                                    <div class="otca-info-value" id="view_payable_ot_time"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Accomplishment</label>
                                <div id="view_accomplishment" class="otca-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Existing Disapproval Reason</label>
                                <div id="view_existing_reason" class="otca-content-box"></div>
                            </div>
                            <div class="mt-3">
                                <label class="form-label">Payable Time Adjustment Reason</label>
                                <div id="view_adjustment_reason" class="otca-content-box"></div>
                            </div>
                        </div>
                    </div>

                    <div class="otca-card">
                        <div class="otca-card-head">
                            <div class="otca-card-head-icon">
                                <i class="bi bi-chat-left-text"></i>
                            </div>
                            <div>
                                <h6>Review Action</h6>
                                <small>Provide reason when disapproving this claim</small>
                            </div>
                        </div>

                        <div class="otca-card-body">
                            <div id="disapproveReasonWrap">
                                <label class="form-label" for="disapprove_reason">Disapproval Reason</label>
                                <textarea
                                    class="form-control"
                                    rows="8"
                                    id="disapprove_reason"
                                    placeholder="Enter disapproval reason"
                                ></textarea>
                            </div>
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
<script>
    window.pageConfig = {
        routes: {
            list: @json(route('employee_page.approval.overtime_claim.list')),
            show: @json(route('employee_page.approval.overtime_claim.show', ['id' => '__ID__'])),
            approve: @json(route('employee_page.approval.overtime_claim.approve', ['id' => '__ID__'])),
            disapprove: @json(route('employee_page.approval.overtime_claim.disapprove', ['id' => '__ID__']))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()->can('employee approval overtime claim')),
            create: false,
            edit: @json(auth()->user()->can('employee approval overtime claim')),
            delete: false,
            download: false
        }
    };
</script>
<script src="{{ asset('js/employee_page/approval/overtime_claim/overtime_claim.js') }}"></script>
@endpush
