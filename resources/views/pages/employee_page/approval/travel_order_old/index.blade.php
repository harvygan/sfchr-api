@extends('layouts.app')

@section('title', 'Travel Order Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travelorderapproval.css') }}">
@endpush

@section('content')
<div class="page-section" id="travelOrderApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Travel Order Approval</h5>
                <small class="text-muted">Review and approve employee travel orders.</small>
            </div>

            <div class="d-flex align-items-center gap-2">
                <input
                    type="text"
                    id="approvalSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search travel order..."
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
                            <th width="130">Filing Date</th>
                            <th width="130">From</th>
                            <th width="130">To</th>
                            <th>Purpose</th>
                            <th width="150">Allowance</th>
                            <th width="220">Status</th>
                            <th width="220" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="approvalViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header">
                <div class="toa-modal-title">
                    <div class="toa-modal-title-icon">
                        <i class="bi bi-airplane"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Travel Order Details</h4>
                        <small class="text-muted">Review the travel order and itinerary before taking action.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="toa-layout">
                    <div class="toa-card toa-card-full">
                        <div class="toa-card-head">
                            <div class="toa-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Basic employee and filing details</small>
                            </div>
                        </div>

                        <div class="toa-card-body">
                            <div class="toa-info-grid">
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Employee</span>
                                    <div class="toa-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Code</span>
                                    <div class="toa-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Status</span>
                                    <div class="toa-info-value" id="view_status"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Position</span>
                                    <div class="toa-info-value" id="view_position"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Department</span>
                                    <div class="toa-info-value" id="view_department"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Branch</span>
                                    <div class="toa-info-value" id="view_branch"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Filing Date</span>
                                    <div class="toa-info-value" id="view_filing_date"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Travel From</span>
                                    <div class="toa-info-value" id="view_travel_from"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Travel To</span>
                                    <div class="toa-info-value" id="view_travel_to"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="toa-card toa-details-card">
                        <div class="toa-card-head">
                            <div class="toa-card-head-icon">
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div>
                                <h6>Travel Order Details</h6>
                                <small>Approvers, time schedule and purpose</small>
                            </div>
                        </div>

                        <div class="toa-card-body">
                            <div class="toa-info-grid toa-info-grid-2">
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Checked By Department Approver</span>
                                    <div class="toa-info-value" id="view_checked_by"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Approved By Manager / GM</span>
                                    <div class="toa-info-value" id="view_approved_by"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">AM In</span>
                                    <div class="toa-info-value" id="view_am_in"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">AM Out</span>
                                    <div class="toa-info-value" id="view_am_out"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">PM In</span>
                                    <div class="toa-info-value" id="view_pm_in"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">PM Out</span>
                                    <div class="toa-info-value" id="view_pm_out"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Purpose</label>
                                <div id="view_purpose" class="toa-content-box"></div>
                            </div>
                        </div>
                    </div>

                    <div class="toa-card toa-itinerary-card">
                        <div class="toa-card-head">
                            <div class="toa-card-head-icon">
                                <i class="bi bi-cash-coin"></i>
                            </div>
                            <div>
                                <h6>Travel / Field Work Allowance</h6>
                                <small>Allowance is added to payroll only after final approval</small>
                            </div>
                        </div>

                        <div class="toa-card-body">
                            <div class="toa-info-grid toa-info-grid-2">
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Per diem allowance</span>
                                    <div class="toa-info-value" id="view_is_payrollable"></div>
                                </div>
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Allowance Type</span>
                                    <div class="toa-info-value" id="view_allowance_type"></div>
                                </div>
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Rate</span>
                                    <div class="toa-info-value" id="view_allowance_rate"></div>
                                </div>
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Days</span>
                                    <div class="toa-info-value" id="view_allowance_days"></div>
                                </div>
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Computed Amount</span>
                                    <div class="toa-info-value" id="view_allowance_amount"></div>
                                </div>
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Final Amount</span>
                                    <input type="number" step="0.01" min="0" class="form-control" id="view_approved_allowance_amount">
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Allowance Remarks</label>
                                <div id="view_allowance_remarks" class="toa-content-box"></div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Approval Remarks</label>
                                <textarea class="form-control" id="view_allowance_approval_remarks" rows="2" placeholder="Optional allowance approval remarks"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="toa-card toa-itinerary-card">
                        <div class="toa-card-head">
                            <div class="toa-card-head-icon">
                                <i class="bi bi-map"></i>
                            </div>
                            <div>
                                <h6>Travel Itinerary</h6>
                                <small>Reviewed itinerary entries for this travel order</small>
                            </div>
                        </div>

                        <div class="toa-card-body">
                            <div class="table-responsive toa-itinerary-table-wrap">
                                <table class="table table-bordered align-middle mb-0 toa-itinerary-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Travel Date</th>
                                            <th>Place Visited</th>
                                            <th>Departure</th>
                                            <th>Arrival</th>
                                            <th>Means of Transportation</th>
                                            <th>Transportation</th>
                                            <th>Allowance</th>
                                            <th>Total Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody id="view_itinerary_rows"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer approval-decision-footer">
                <input type="hidden" id="view_travel_id" name="view_travel_id">

                <button type="button" class="btn btn-outline-danger modal-btn approval-decision-btn approval-decision-disapprove" id="btnDisapproveTravel">
                    <i class="fas fa-ban" aria-hidden="true"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn approval-decision-btn approval-decision-approve" id="btnApproveTravel">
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
            list: @json(route('employee_page.approval.travel_order.list')),
            show: @json(route('employee_page.approval.travel_order.show', ['id' => '__ID__'])),
            approve: @json(route('employee_page.approval.travel_order.approve', ['id' => '__ID__'])),
            disapprove: @json(route('employee_page.approval.travel_order.disapprove', ['id' => '__ID__']))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()->can('employee approval travel order')),
            create: false,
            edit: @json(auth()->user()->can('employee approval travel order')),
            delete: false,
            download: false
        }
    };
</script>
<script src="{{ asset('js/employee_page/approval/travel_order/travel_order.js') }}"></script>
@endpush
