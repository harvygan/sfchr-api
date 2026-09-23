@extends('layouts.app')

@section('title', 'Leave')

@php
    $today = now()->format('Y-m-d');
    $monthStart = now()->startOfMonth()->format('Y-m-d');
    $balanceMonth = now()->format('M-Y');
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/leave.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page" id="employeeLeave" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Leave</h5>
                <small class="text-muted">Manage employee leave applications and schedule adjustments.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input
                    type="text"
                    id="leaveSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search leave..."
                >

                @can('create employee leave')
                    <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddLeave">
                        <i class="bi bi-plus-lg"></i> Add New
                    </button>
                @endcan
            </div>
        </div>

        <div class="card-body p-3">
            <div class="leave-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dateFrom">From</label>
                        <input type="date" class="form-control" id="dateFrom" value="{{ $monthStart }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dateTo">To</label>
                        <input type="date" class="form-control" id="dateTo" value="{{ $today }}">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100 mb-0" id="leaveTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">No.</th>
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

<div class="modal fade employee-filing-modal" id="leaveModal" tabindex="-1" aria-labelledby="leaveModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="leaveForm" class="modal-content">
            @csrf
            <input type="hidden" id="form_method" value="POST">
            <input type="hidden" name="id" id="leave_id">

            <div class="modal-header">
                <div class="leave-modal-title">
                    <div class="leave-modal-title-icon">
                        <i class="bi bi-calendar2-check"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="leaveModalLabel">Add Leave Record</h4>
                        <small class="text-muted">Complete the leave application details below.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="leave-layout">
                    <div class="leave-stack">
                        <div class="leave-card">
                            <div class="leave-card-head">
                                <div class="leave-card-head-icon">
                                    <i class="bi bi-person-badge"></i>
                                </div>
                                <div>
                                    <h6>Basic Information</h6>
                                    <small>Employee and filing information</small>
                                </div>
                            </div>

                            <div class="leave-card-body">
                                <div class="row g-3">
                                    <div class="col-lg-4">
                                        <label class="form-label" for="filing_date">Filing Date</label>
                                        <input
                                            type="date"
                                            class="form-control"
                                            name="filing_date"
                                            id="filing_date"
                                            value="{{ $today }}"
                                        >
                                    </div>

                                    <div class="col-lg-8">
                                        <label class="form-label" for="employee_name">Employee Name</label>
                                        <input
                                            type="text"
                                            class="form-control"
                                            id="employee_name"
                                            value="{{ $employeeName ?? '' }}"
                                            readonly
                                        >
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="leave-card">
                            <div class="leave-card-head">
                                <div class="leave-card-head-icon">
                                    <i class="bi bi-file-earmark-text"></i>
                                </div>
                                <div>
                                    <h6>Details of Application</h6>
                                    <small>Leave type, duration and purpose</small>
                                </div>
                            </div>

                            <div class="leave-card-body">
                                <div class="leave-mini-grid">
                                    <div class="leave-subpanel">
                                        <div class="leave-subpanel-title">Type of Leave</div>

                                        <div class="leave-radio-stack">
                                            <div class="leave-choice">
                                                <div class="form-check">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_vacation" value="Vacation Leave">
                                                    <label class="form-check-label" for="leave_vacation">Vacation Leave</label>
                                                </div>
                                            </div>

                                            <div class="leave-choice">
                                                <div class="form-check">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_sick" value="Sick Leave">
                                                    <label class="form-check-label" for="leave_sick">Sick Leave</label>
                                                </div>
                                            </div>

                                            <div class="leave-choice">
                                                <div class="form-check">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_maternity" value="Maternity/Paternity">
                                                    <label class="form-check-label" for="leave_maternity">Maternity / Paternity</label>
                                                </div>
                                            </div>

                                            <div class="leave-choice">
                                                <div class="form-check">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_forced" value="Forced Leave">
                                                    <label class="form-check-label" for="leave_forced">Forced Leave</label>
                                                </div>
                                            </div>

                                            <div class="leave-choice leave-hidden" id="leaveServiceIncentiveChoice">
                                                <div class="form-check">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_service_incentive" value="Service Incentive Leave" disabled>
                                                    <label class="form-check-label" for="leave_service_incentive">Service Incentive Leave</label>
                                                </div>
                                            </div>

                                            <div class="leave-choice">
                                                <div class="form-check">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_others" value="Others">
                                                    <label class="form-check-label" for="leave_others">Others (Specify)</label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="mt-3 leave-hidden" id="leaveTypeOtherWrap">
                                            <label class="form-label" for="leave_type_other">Other Leave Type</label>
                                            <input
                                                type="text"
                                                class="form-control"
                                                name="leave_type_other"
                                                id="leave_type_other"
                                                placeholder="Enter other leave type"
                                            >
                                        </div>
                                    </div>

                                    <div class="leave-subpanel soft">
                                        <div class="leave-subpanel-title">Where Leave Will Be Spent</div>

                                        <div id="leaveSpendVacation" class="leave-spend-block leave-hidden">
                                            <div class="form-check mb-2">
                                                <input class="form-check-input" type="radio" name="leave_spent_vacation" id="spent_within_ph" value="Within the Philippines">
                                                <label class="form-check-label" for="spent_within_ph">Within the Philippines</label>
                                            </div>

                                            <div class="form-check mb-3">
                                                <input class="form-check-input" type="radio" name="leave_spent_vacation" id="spent_abroad" value="Abroad">
                                                <label class="form-check-label" for="spent_abroad">Abroad (Specify)</label>
                                            </div>

                                            <textarea
                                                class="form-control leave-textarea"
                                                name="leave_spent_vacation_note"
                                                id="leave_spent_vacation_note"
                                                placeholder="Specify place / country / address"
                                            ></textarea>
                                        </div>

                                        <div id="leaveSpendSick" class="leave-spend-block leave-hidden">
                                            <div class="d-flex flex-wrap gap-3 mb-3">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="leave_spent_sick" id="spent_hospital" value="In hospital">
                                                    <label class="form-check-label" for="spent_hospital">In hospital (Specify)</label>
                                                </div>

                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="leave_spent_sick" id="spent_outpatient" value="Out Patient">
                                                    <label class="form-check-label" for="spent_outpatient">Out Patient (Specify)</label>
                                                </div>
                                            </div>

                                            <textarea
                                                class="form-control leave-textarea"
                                                name="leave_spent_sick_note"
                                                id="leave_spent_sick_note"
                                                placeholder="Specify hospital / clinic / address"
                                            ></textarea>
                                        </div>

                                        <div id="leaveSpendMaternity" class="leave-spend-block leave-hidden">
                                            <label class="form-label" for="leave_spent_maternity_note">Details / Notes</label>
                                            <textarea
                                                class="form-control leave-textarea"
                                                name="leave_spent_maternity_note"
                                                id="leave_spent_maternity_note"
                                                placeholder="Enter relevant maternity / paternity details"
                                            ></textarea>
                                        </div>

                                        <div id="leaveSpendForced" class="leave-spend-block leave-hidden">
                                            <label class="form-label" for="leave_spent_forced_note">Details / Notes</label>
                                            <textarea
                                                class="form-control leave-textarea"
                                                name="leave_spent_forced_note"
                                                id="leave_spent_forced_note"
                                                placeholder="Enter relevant forced leave details"
                                            ></textarea>
                                        </div>

                                        <div id="leaveSpendOthers" class="leave-spend-block leave-hidden">
                                            <label class="form-label" for="leave_spent_other_note">Details / Notes</label>
                                            <textarea
                                                class="form-control leave-textarea"
                                                name="leave_spent_other_note"
                                                id="leave_spent_other_note"
                                                placeholder="Enter where / how the leave will be spent"
                                            ></textarea>
                                        </div>

                                        <div id="leaveSpendDefault" class="text-muted small">
                                            Select a leave type to show the appropriate details here.
                                        </div>
                                    </div>
                                </div>

                                <div class="leave-divider"></div>

                                <div class="leave-grid-3">
                                    <div>
                                        <label class="form-label" for="duration_type">Leave Duration</label>
                                        <select class="form-select" name="duration_type" id="duration_type">
                                            <option value="whole_day">Whole Day</option>
                                            <option value="first_half">Half Day - First Half (AM)</option>
                                            <option value="second_half">Half Day - Second Half (PM)</option>
                                        </select>
                                        <div class="form-text" id="duration_help">Multi-day requests remain whole-day only.</div>
                                    </div>
                                    <div>
                                        <label class="form-label" for="nwd">Number of Working Days</label>
                                        <input type="number" step="0.001" min="0" class="form-control" name="nwd" id="nwd" placeholder="0.000" readonly>
                                    </div>

                                    <div>
                                        <label class="form-label" for="inclusive_from">Inclusive From</label>
                                        <input type="date" class="form-control" name="inclusive_from" id="inclusive_from" value="{{ $today }}">
                                    </div>

                                    <div>
                                        <label class="form-label" for="inclusive_to">Inclusive To</label>
                                        <input type="date" class="form-control" name="inclusive_to" id="inclusive_to" value="{{ $today }}">
                                    </div>
                                </div>

                                <div class="leave-grid-purpose mt-3">
                                    <div>
                                        <label class="form-label" for="purpose">Purpose</label>
                                        <textarea
                                            class="form-control"
                                            rows="4"
                                            name="purpose"
                                            id="purpose"
                                            placeholder="State the reason or purpose of leave"
                                        ></textarea>
                                    </div>

                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="leave-stack">
                        <div class="leave-card">
                            <div class="leave-card-head">
                                <div class="leave-card-head-icon">
                                    <i class="bi bi-clipboard-data"></i>
                                </div>
                                <div>
                                    <h6>Detail of Action Application</h6>
                                    <small>Recommendation, balances and approval details</small>
                                </div>
                            </div>

                            <div class="leave-card-body">
                                <div class="leave-grid-2">
                                    <div class="leave-balance-box">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <div class="fw-semibold">Balance of Leave as of</div>
                                            <span class="leave-info-badge" id="balance_as_of">{{ $balanceMonth }}</span>
                                        </div>

                                        <table class="leave-balance-table">
                                            <thead>
                                                <tr>
                                                    <th></th>
                                                    <th>SL</th>
                                                    <th>VL</th>
                                                    <th class="leave-sil-column d-none">SIL</th>
                                                    <th>Total</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class="fw-semibold">Remaining</td>
                                                    <td id="remaining_sl">0.00</td>
                                                    <td id="remaining_vl">0.00</td>
                                                    <td id="remaining_sil" class="leave-sil-column d-none">0.00</td>
                                                    <td id="remaining_total">0.00</td>
                                                </tr>
                                                <tr>
                                                    <td class="fw-semibold">Available to File</td>
                                                    <td id="available_sl">0.00</td>
                                                    <td id="available_vl">0.00</td>
                                                    <td id="available_sil" class="leave-sil-column d-none">0.00</td>
                                                    <td id="available_total">0.00</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="small text-muted mt-2">Remaining Leave Value: <span id="remaining_leave_value">PHP 0.00</span></div>

                                        <div class="alert alert-warning py-2 px-3 mt-2 mb-3 d-none" id="leaveCreditWarning" role="alert"></div>

                                        <label class="form-label" for="apply_sl">Requested Funding</label>
                                        <div class="row g-2 mb-3">
                                            <div class="col-4">
                                                <label class="small text-muted" for="apply_sl">SL</label>
                                                <input type="number" step="0.001" min="0" class="form-control" name="requested_sl" id="apply_sl" placeholder="SL">
                                            </div>
                                            <div class="col-4">
                                                <label class="small text-muted" for="apply_vl">VL</label>
                                                <input type="number" step="0.001" min="0" class="form-control" name="requested_vl" id="apply_vl" placeholder="VL">
                                            </div>
                                            <div class="col-4 leave-sil-column d-none">
                                                <label class="small text-muted" for="apply_sil">SIL</label>
                                                <input type="number" step="0.001" min="0" class="form-control" name="requested_sil" id="apply_sil" placeholder="SIL">
                                            </div>
                                            <div class="col-4">
                                                <label class="small text-muted" for="requested_unpaid">Unpaid</label>
                                                <input type="number" step="0.001" min="0" class="form-control" name="requested_unpaid" id="requested_unpaid" placeholder="Unpaid">
                                            </div>
                                            <div class="col-4">
                                                <label class="small text-muted" for="requested_other">Other</label>
                                                <input type="number" step="0.001" min="0" class="form-control" name="requested_other" id="requested_other" placeholder="Other">
                                            </div>
                                            <div class="col-4">
                                                <label class="small text-muted" for="apply_total">Total</label>
                                                <input type="number" step="0.001" min="0" class="form-control" name="apply_total" id="apply_total" placeholder="Total" readonly>
                                            </div>
                                        </div>
                                        <input type="hidden" name="funding_version" id="funding_version" value="0">
                                        <div class="small text-muted">The server recalculates working days from the effective schedule and holidays.</div>
                                    </div>

                                    <div class="leave-subpanel">
                                        <div class="leave-subpanel-title">Recommendation</div>

                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="radio" disabled>
                                            <label class="form-check-label">Approval</label>
                                        </div>

                                        <div class="form-check mb-3">
                                            <input class="form-check-input" type="radio" disabled>
                                            <label class="form-check-label">Disapproval / Reason</label>
                                        </div>

                                        <label class="form-label" for="recommended_by">Department Approver</label>
                                        <div class="input-group mb-3 leave-supervisor-group" style="display:none">
                                            <input type="hidden" name="recommended_by_id" id="recommended_by_id" value="{{ $supervisorId ?? '' }}">

                                            <input
                                                type="text"
                                                class="form-control"
                                                name="recommended_by"
                                                id="recommended_by"
                                                value="{{ $supervisorName ?? '' }}"
                                                placeholder="Select employee..."
                                                readonly
                                            >

                                            <button
                                                type="button"
                                                class="btn btn-outline-primary leave-supervisor-btn"
                                                id="btnPickRecommendedBy"
                                                title="Search employee"
                                            >
                                                <i class="bi bi-search"></i>
                                            </button>

                                            <button
                                                type="button"
                                                class="btn btn-outline-danger leave-supervisor-btn leave-supervisor-btn-clear"
                                                id="btnClearRecommendedBy"
                                                title="Clear employee"
                                            >
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                        <div class="department-approver-preview mb-3" data-department-approver data-department-approver-type="leave" data-employee-selector="#departmentApproverEmployee" data-from-selector="#inclusive_from" data-to-selector="#inclusive_to" data-preview-route="{{ route('approval.department-approver-preview') }}">
                                            <input type="hidden" id="departmentApproverEmployee" value="{{ auth()->user()?->employee_id }}">
                                            <input type="hidden" name="department_approver_employee_id">
                                            <div class="small text-muted" data-approver-mode></div>
                                            <div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
                                        </div>

                                        <label class="form-label" for="disapproved_reason">Disapproved Reason</label>
                                        <textarea class="form-control" rows="5" id="disapproved_reason" readonly placeholder="This will be filled by approver if needed"></textarea>
                                    </div>
                                </div>

                                <div class="leave-grid-2 mt-4">
                                    <div class="leave-subpanel">
                                        <div class="leave-subpanel-title">Approved For</div>

                                        <div class="row g-3 align-items-center mb-3">
                                            <div class="col-4">
                                                <input type="number" step="0.01" min="0" class="form-control" id="approved_with_pay" readonly>
                                            </div>
                                            <div class="col-8">
                                                <span>day(s) with pay</span>
                                            </div>
                                        </div>

                                        <div class="row g-3 align-items-center mb-3">
                                            <div class="col-4">
                                                <input type="number" step="0.01" min="0" class="form-control" id="approved_without_pay" readonly>
                                            </div>
                                            <div class="col-8">
                                                <span>day(s) without pay</span>
                                            </div>
                                        </div>

                                        <div class="row g-3 align-items-center mb-3">
                                            <div class="col-4">
                                                <input type="number" step="0.01" min="0" class="form-control" id="approved_others" readonly>
                                            </div>
                                            <div class="col-8">
                                                <span>others (specify)</span>
                                            </div>
                                        </div>

                                        <textarea class="form-control" rows="3" id="approved_others_text" readonly placeholder="Other approval details"></textarea>
                                    </div>

                                    <div class="leave-subpanel">
                                        <div class="leave-subpanel-title">Final Disapproved Reason</div>
                                        <textarea class="form-control" rows="10" id="final_disapproved_reason" readonly placeholder="Final disapproval remarks if applicable"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Cancel
                </button>

                <button type="reset" class="btn btn-light border modal-btn" id="leaveResetBtn">
                    <i class="bi bi-arrow-clockwise"></i> Reset
                </button>

                <button type="submit" class="btn btn-primary modal-btn">
                    <i class="bi bi-send me-1"></i> Submit
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="leaveDtrModal" tabindex="-1" aria-labelledby="leaveDtrModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="leaveDtrForm" class="modal-content">
            @csrf
            <input type="hidden" id="dtr_leave_id" name="leave_id">

            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-clock-history"></i></div>
                    <div>
                        <h5 class="modal-title" id="leaveDtrModalLabel">Set DTR Schedule</h5>
                        <small>Set the work hours reflected in the DTR.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="dtr_inclusive_from">Inclusive From</label>
                        <input type="text" class="form-control" id="dtr_inclusive_from" readonly>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="dtr_inclusive_to">Inclusive To</label>
                        <input type="text" class="form-control" id="dtr_inclusive_to" readonly>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="dtr_resume_date">Date Resume</label>
                        <input type="date" class="form-control" id="dtr_resume_date" name="resume_date" required>
                    </div>
                </div>

                <div class="mb-2 fw-semibold">
                    Hour <span class="text-danger small">(Entered time will reflect to your DTR)</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle text-center">
                        <thead>
                            <tr>
                                <th width="80"></th>
                                <th>IN (24 hours format)</th>
                                <th>OUT (24 hours format)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th>AM</th>
                                <td>
                                    <input type="time" class="form-control" id="dtr_in_am" name="in_am" required>
                                </td>
                                <td>
                                    <input type="time" class="form-control" id="dtr_out_am" name="out_am" required>
                                </td>
                            </tr>
                            <tr>
                                <th>PM</th>
                                <td>
                                    <input type="time" class="form-control" id="dtr_in_pm" name="in_pm" required>
                                </td>
                                <td>
                                    <input type="time" class="form-control" id="dtr_out_pm" name="out_pm" required>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-1"></i> Close
                </button>

                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-send me-1"></i> Submit
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="employeeModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-people"></i></div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0">Employee List</h5>
                        <small class="text-muted">Select an employee for recommendation</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 align-items-end mb-3">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold">Branch</label>
                        <select class="form-select" id="empFilterBranch">
                            <option value="">All Branch</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold">Department</label>
                        <select class="form-select" id="empFilterDepartment">
                            <option value="">All Department</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-5 col-md-12 d-flex justify-content-end">
                        <input
                            type="text"
                            id="employeeModalSearch"
                            class="form-control form-control-sm table-search"
                            placeholder="Search employee..."
                        >
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100" id="employeeTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="140">Code</th>
                                <th>Name</th>
                                <th width="200">Designation</th>
                                <th width="240">Department</th>
                                <th width="200">Branch</th>
                                <th width="120" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('employee_page.filling.leave.list')),
        store: @json(route('employee_page.filling.leave.store')),
        balance: @json(route('employee_page.filling.leave.balance')),
        proposal: @json(route('employee_page.filling.leave.proposal')),
        employees: @json(route('employee_page.filling.leave.employees')),
        show: @json(route('employee_page.filling.leave.show', ['leave' => '__ID__'])),
        details: @json(route('employee_page.filling.leave.details', ['leave' => '__ID__'])),
        update: @json(route('employee_page.filling.leave.update', ['leave' => '__ID__'])),
        destroy: @json(route('employee_page.filling.leave.destroy', ['leave' => '__ID__'])),
        dtrForm: @json(route('employee_page.filling.leave.dtr-form', ['leave' => '__ID__'])),
        dtrSave: @json(route('employee_page.filling.leave.dtr-save', ['leave' => '__ID__'])),
        print: @json(route('employee_page.filling.leave.print', ['leave' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee leave')),
        create: @json(auth()->user()?->can('create employee leave')),
        edit: @json(auth()->user()?->can('edit employee leave')),
        delete: @json(auth()->user()?->can('delete employee leave')),
        download: false,
        print: @json(auth()->user()?->can('employee leave print')),
        setDtr: @json(auth()->user()?->can('set leave dtr'))
    },
    defaults: {
        today: @json($today),
        monthStart: @json($monthStart),
        balanceMonth: @json($balanceMonth),
        employeeName: @json($employeeName ?? ''),
        supervisorId: @json($supervisorId ?? ''),
        supervisorName: @json($supervisorName ?? '')
    }
};
</script>
<script src="{{ asset('js/employee_page/filling/leave/leave.js') }}?v={{ filemtime(public_path('js/employee_page/filling/leave/leave.js')) }}"></script>
@endpush
