@extends('layouts.app')

@section('title', 'Official Business Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/officialbusinessapproval.css') }}?v={{ filemtime(public_path('assets/css/employee_page/officialbusinessapproval.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page oba-approval-page" id="officialBusinessApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Official Business Approval</h5>
                <small class="text-muted">Review and approve official business requests.</small>
            </div>

            <div class="d-flex align-items-center gap-2 oba-approval-search-wrap">
                <input
                    type="search"
                    id="approvalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search official business..."
                    aria-label="Search official business approvals"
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
                            <option value="disapproved">Disapproved</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="oba-table-shell">
                <div class="oba-table-viewport">
                    <div class="oba-table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="approvalTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th class="oba-col-number">No.</th>
                                    <th>Employee</th>
                                    <th class="oba-col-date">Filing Date</th>
                                    <th class="oba-col-date">From</th>
                                    <th class="oba-col-date">To</th>
                                    <th>Purpose</th>
                                    <th>Status</th>
                                    <th class="oba-col-action text-end">Action</th>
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

<div class="modal fade employee-filing-modal oba-approval-modal" id="approvalModal" tabindex="-1" aria-labelledby="approvalModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable oba-approval-dialog">
        <div class="modal-content border-0">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon">
                        <i class="fas fa-briefcase" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0" id="approvalModalTitle">Official Business Details</h5>
                        <small>Review request details and provide your decision.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="oba-layout">
                    <div class="oba-column">
                        <div class="oba-card">
                            <div class="oba-card-head">
                                <div class="oba-card-head-icon">
                                    <i class="fas fa-user" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <h6>Basic Information</h6>
                                    <small>Employee and filing details</small>
                                </div>
                            </div>

                            <div class="oba-card-body">
                                <div class="oba-info-grid oba-info-grid-2">
                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Employee</span>
                                        <div class="oba-info-value" id="view_employee_name"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Employee Code</span>
                                        <div class="oba-info-value" id="view_employee_code"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Filing Date</span>
                                        <div class="oba-info-value" id="view_filing_date"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Status</span>
                                        <div class="oba-info-value" id="view_status"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Designation</span>
                                        <div class="oba-info-value" id="view_designation"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Department</span>
                                        <div class="oba-info-value" id="view_department"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Branch</span>
                                        <div class="oba-info-value" id="view_branch"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Approved By</span>
                                        <div class="oba-info-value" id="view_noted_by"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="oba-card">
                            <div class="oba-card-head">
                                <div class="oba-card-head-icon">
                                    <i class="fas fa-clock" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <h6>Hour Schedule</h6>
                                    <small>24-hour time entries for reflected DTR</small>
                                </div>
                            </div>

                            <div class="oba-card-body">
                                <div class="oba-time-format-note">
                                    <span>24-hour format</span>
                                    <em>Entered time will reflect to official DTR records.</em>
                                </div>

                                <div class="oba-info-grid oba-info-grid-2">
                                    <div class="oba-info-item">
                                        <span class="oba-info-label">AM In</span>
                                        <div class="oba-info-value" id="view_am_in"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">AM Out</span>
                                        <div class="oba-info-value" id="view_am_out"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">PM In</span>
                                        <div class="oba-info-value" id="view_pm_in"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">PM Out</span>
                                        <div class="oba-info-value" id="view_pm_out"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="oba-column">
                        <div class="oba-card">
                            <div class="oba-card-head">
                                <div class="oba-card-head-icon">
                                    <i class="fas fa-file-alt" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <h6>Official Business Details</h6>
                                    <small>Purpose, destination and date range</small>
                                </div>
                            </div>

                            <div class="oba-card-body">
                                <div class="oba-info-grid oba-info-grid-2">
                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Date From</span>
                                        <div class="oba-info-value" id="view_travel_from"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Date To</span>
                                        <div class="oba-info-value" id="view_travel_to"></div>
                                    </div>
                                </div>

                                <div class="oba-info-grid oba-info-grid-2 mt-3">
                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Destination From</span>
                                        <div class="oba-info-value" id="view_destination_from"></div>
                                    </div>

                                    <div class="oba-info-item">
                                        <span class="oba-info-label">Destination To</span>
                                        <div class="oba-info-value" id="view_destination"></div>
                                    </div>
                                </div>

                                <div class="mt-3">
                                    <label class="form-label">Purpose</label>
                                    <div id="view_purpose" class="oba-content-box"></div>
                                </div>
                            </div>
                        </div>

                        <div class="oba-card">
                            <div class="oba-card-head">
                                <div class="oba-card-head-icon">
                                    <i class="fas fa-money-bill-wave" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <h6>Per Diem Allowance</h6>
                                    <small>Set the allowance before approving</small>
                                </div>
                            </div>

                            <div class="oba-card-body">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label" for="approval_is_payrollable">Per diem allowance?</label>
                                        <select class="form-select approval-allowance-input" id="approval_is_payrollable">
                                            <option value="0">No</option>
                                            <option value="1">Yes</option>
                                        </select>
                                    </div>

                                    <div class="col-md-4 approval-allowance-field">
                                        <label class="form-label" for="approval_allowance_type">Allowance Type</label>
                                        <select class="form-select approval-allowance-input" id="approval_allowance_type">
                                            <option value="none">None</option>
                                            <option value="fixed">Fixed</option>
                                            <option value="per_day">Per Day</option>
                                            <option value="custom">Custom</option>
                                        </select>
                                    </div>

                                    <div class="col-md-4 approval-allowance-field">
                                        <label class="form-label" for="approval_allowance_rate">Allowance Rate</label>
                                        <input type="number" step="0.01" min="0" class="form-control approval-allowance-input" id="approval_allowance_rate" value="0">
                                    </div>

                                    <div class="col-md-4 approval-allowance-field">
                                        <label class="form-label" for="approval_allowance_days">Allowance Days</label>
                                        <input type="number" step="0.01" min="0" class="form-control approval-allowance-input" id="approval_allowance_days">
                                    </div>

                                    <div class="col-md-4 approval-allowance-field">
                                        <label class="form-label" for="approval_allowance_amount">Allowance Amount</label>
                                        <input type="number" step="0.01" min="0" class="form-control approval-allowance-input" id="approval_allowance_amount" value="0" readonly>
                                    </div>

                                    <div class="col-md-4 approval-allowance-field">
                                        <label class="form-label" for="approval_allowance_remarks">Allowance Remarks</label>
                                        <input type="text" maxlength="1000" class="form-control approval-allowance-input" id="approval_allowance_remarks">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="oba-card">
                            <div class="oba-card-head">
                                <div class="oba-card-head-icon">
                                    <i class="fas fa-comment-alt" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <h6>Review Remarks</h6>
                                    <small>Provide a reason when disapproving the request</small>
                                </div>
                            </div>

                            <div class="oba-card-body">
                                <label class="form-label" for="disapprove_reason">Disapproval Reason</label>
                                <textarea class="form-control" rows="6" id="disapprove_reason" placeholder="Enter disapproval reason"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer approval-decision-footer">
                <input type="hidden" id="approval_ob_id" name="approval_ob_id">

                <button type="button" class="btn btn-outline-danger modal-btn approval-decision-btn approval-decision-disapprove" id="btnDisapproveOB">
                    <i class="fas fa-ban" aria-hidden="true"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn approval-decision-btn approval-decision-approve" id="btnNoteOB">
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
            list: @json(route('employee_page.approval.official_business.list')),
            show: @json(route('employee_page.approval.official_business.show', ['id' => '__ID__'])),
            note: @json(route('employee_page.approval.official_business.note', ['id' => '__ID__'])),
            disapprove: @json(route('employee_page.approval.official_business.disapprove', ['id' => '__ID__']))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()->can('employee approval official business')),
            create: false,
            edit: @json(auth()->user()->can('employee approval official business')),
            delete: false,
            download: false
        }
    };
</script>
<script src="{{ asset('js/employee_page/approval/official_business/official_business.js') }}?v={{ filemtime(public_path('js/employee_page/approval/official_business/official_business.js')) }}"></script>
@endpush
