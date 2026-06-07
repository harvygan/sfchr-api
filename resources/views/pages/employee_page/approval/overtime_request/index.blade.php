@extends('layouts.app')

@section('title', 'Overtime Request Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimerequestapproval.css') }}">
@endpush

@section('content')
<div class="page-section" id="overtimeRequestApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Request Approval</h5>
                <small class="text-muted">Review and act on employee overtime requests.</small>
            </div>

            <div class="d-flex align-items-center gap-2">
                <input
                    type="text"
                    id="approvalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search overtime request..."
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
                            <th>Purpose</th>
                            <th width="230">Status</th>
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
                <div class="otra-modal-title">
                    <div class="otra-modal-title-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Overtime Request Details</h4>
                        <small class="text-muted">Review the overtime request and provide your action.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="otra-layout">
                    <div class="otra-card">
                        <div class="otra-card-head">
                            <div class="otra-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Basic employee and filing details</small>
                            </div>
                        </div>

                        <div class="otra-card-body">
                            <div class="otra-info-grid">
                                <div class="otra-info-item">
                                    <span class="otra-info-label">Employee</span>
                                    <div class="otra-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Code</span>
                                    <div class="otra-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Status</span>
                                    <div class="otra-info-value" id="view_status"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Designation</span>
                                    <div class="otra-info-value" id="view_designation"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Department</span>
                                    <div class="otra-info-value" id="view_department"></div>
                                </div>

                                <div class="otra-info-item">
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
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div>
                                <h6>Overtime Request Details</h6>
                                <small>Routing, hours, request details and review action</small>
                            </div>
                        </div>

                        <div class="otra-card-body">
                            <div class="otra-info-grid otra-info-grid-2">
                                <div class="otra-info-item">
                                    <span class="otra-info-label">Filed By</span>
                                    <div class="otra-info-value" id="view_filed_by"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Immediate Superior</span>
                                    <div class="otra-info-value" id="view_immediate_superior"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">HRAD</span>
                                    <div class="otra-info-value" id="view_hrad"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">Approved By</span>
                                    <div class="otra-info-value" id="view_approved_by"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">AM In</span>
                                    <div class="otra-info-value" id="view_am_in"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">AM Out</span>
                                    <div class="otra-info-value" id="view_am_out"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">PM In</span>
                                    <div class="otra-info-value" id="view_pm_in"></div>
                                </div>

                                <div class="otra-info-item">
                                    <span class="otra-info-label">PM Out</span>
                                    <div class="otra-info-value" id="view_pm_out"></div>
                                </div>
                                <div class="otra-info-item">
                                    <span class="otra-info-label">Filed OT Start</span>
                                    <div class="otra-info-value" id="view_ot_start_at"></div>
                                </div>
                                <div class="otra-info-item">
                                    <span class="otra-info-label">Filed OT End</span>
                                    <div class="otra-info-value" id="view_ot_end_at"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Purpose</label>
                                <div id="view_purpose" class="otra-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Target Accomplishment</label>
                                <div id="view_target_accomplishment" class="otra-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Existing Disapproval Reason</label>
                                <div id="view_existing_reason" class="otra-content-box"></div>
                            </div>

                            <div class="otra-section-divider" id="payableAdjustmentWrap">
                                <label class="form-label fw-semibold">Approved Payable OT Time</label>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <input type="datetime-local" class="form-control" id="approved_payable_start_at">
                                    </div>
                                    <div class="col-md-6">
                                        <input type="datetime-local" class="form-control" id="approved_payable_end_at">
                                    </div>
                                    <div class="col-12">
                                        <textarea class="form-control" rows="2" id="manual_adjustment_reason" placeholder="Adjustment reason"></textarea>
                                        <div class="small text-muted mt-1">Use this only when the approved payable OT time is different from machine logs.</div>
                                    </div>
                                </div>
                            </div>

                            <div class="otra-section-divider" id="disapproveReasonWrap">
                                <label class="form-label" for="disapprove_reason">Review Action / Disapproval Reason</label>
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

            <div class="modal-footer">
                <input type="hidden" id="approval_ot_id" name="approval_ot_id">

                <button type="button" class="btn btn-danger modal-btn" id="btnDisapproveOT">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn" id="btnApproveOT">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Close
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
<script src="{{ asset('js/employee_page/approval/overtime_request/overtime_request.js') }}"></script>
@endpush
