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
                        <i class="fas fa-plus"></i> Add New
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
    <div class="modal-dialog modal-xl modal-dialog-centered leave-modal-dialog">
        <form id="leaveForm" class="modal-content">
            @csrf
            <input type="hidden" id="form_method" value="POST">
            <input type="hidden" name="id" id="leave_id">

            <div class="modal-header">
                <div class="leave-modal-title">
                    <div class="leave-modal-title-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="leaveModalLabel">Add Leave Record</h4>
                        <small class="text-muted">Complete the leave application details below.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="leave-employee-banner" aria-label="Employee and filing date">
                    <div class="leave-employee-banner-person">
                        <span class="leave-employee-banner-avatar"><i class="fas fa-user" aria-hidden="true"></i></span>
                        <div class="leave-employee-banner-copy">
                            <span class="leave-employee-banner-eyebrow">Leave Request</span>
                            <input
                                type="text"
                                class="leave-employee-banner-name"
                                id="employee_name"
                                value="{{ $employeeName ?? '' }}"
                                readonly
                                aria-label="Employee name"
                            >
                            <div class="leave-employee-banner-meta">
                                @if(filled($employeeCode ?? null))
                                    <span>{{ $employeeCode }}</span>
                                @endif
                                @if(filled($employeeDepartment ?? null))
                                    <span>{{ $employeeDepartment }}</span>
                                @endif
                                @if(filled($employeeBranchPosition ?? null))
                                    <span>{{ $employeeBranchPosition }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="leave-employee-banner-filing">
                        <label class="form-label leave-employee-banner-label" for="filing_date">Filing Date</label>
                        <input
                            type="date"
                            class="form-control"
                            name="filing_date"
                            id="filing_date"
                            value="{{ $today }}"
                        >
                    </div>
                </div>

                <div class="leave-layout">
                    <div class="leave-card">
                            <div class="leave-card-head">
                                <div class="leave-card-head-icon">
                                    <i class="fas fa-file-alt"></i>
                                </div>
                                <div>
                                    <h6>Details of Application</h6>
                                    <small>Leave type, duration and purpose</small>
                                </div>
                            </div>

                            <div class="leave-card-body">
                                <div class="leave-mini-grid">
                                    <div class="leave-subpanel">
                                        <fieldset class="leave-type-fieldset" aria-labelledby="leaveTypeLabel">
                                            <legend class="leave-subpanel-title" id="leaveTypeLabel">Type of Leave</legend>
                                            <div class="leave-radio-grid">
                                                <label class="leave-radio-option" for="leave_vacation">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_vacation" value="Vacation Leave">
                                                    <span>Vacation Leave</span>
                                                </label>

                                                <label class="leave-radio-option" for="leave_sick">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_sick" value="Sick Leave">
                                                    <span>Sick Leave</span>
                                                </label>

                                                <label class="leave-radio-option" for="leave_maternity">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_maternity" value="Maternity/Paternity">
                                                    <span>Maternity / Paternity</span>
                                                </label>

                                                <label class="leave-radio-option" for="leave_forced">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_forced" value="Forced Leave">
                                                    <span>Forced Leave</span>
                                                </label>

                                                <label class="leave-radio-option leave-hidden" id="leaveServiceIncentiveChoice" for="leave_service_incentive">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_service_incentive" value="Service Incentive Leave" disabled>
                                                    <span>Service Incentive Leave</span>
                                                </label>

                                                <label class="leave-radio-option" for="leave_others">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_others" value="Others">
                                                    <span>Others (Specify)</span>
                                                </label>
                                            </div>
                                        </fieldset>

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

                                <div class="leave-grid-2">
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

                                    <div class="leave-date-range-grid">
                                        <div>
                                            <label class="form-label" for="inclusive_from">Inclusive From</label>
                                            <input type="date" class="form-control" name="inclusive_from" id="inclusive_from" value="{{ $today }}">
                                        </div>

                                        <div>
                                            <label class="form-label" for="inclusive_to">Inclusive To</label>
                                            <input type="date" class="form-control" name="inclusive_to" id="inclusive_to" value="{{ $today }}">
                                        </div>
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

                    <div class="leave-layout-column">
                    <div class="leave-card">
                            <div class="leave-card-head">
                                <div class="leave-card-head-icon">
                                    <i class="fas fa-wallet"></i>
                                </div>
                                <div>
                                    <h6>Leave Balance &amp; Funding</h6>
                                    <small>Current credits and requested leave allocation</small>
                                </div>
                            </div>

                            <div class="leave-card-body">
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
                            </div>
                    </div>

                    <div class="leave-card">
                        <div class="leave-card-head">
                            <div class="leave-card-head-icon">
                                <i class="fas fa-user-check" aria-hidden="true"></i>
                            </div>
                            <div>
                                <h6>Department Approver</h6>
                                <small>Approval routing for the selected leave dates</small>
                            </div>
                        </div>
                        <div class="leave-card-body">
                            <input type="hidden" id="leaveApproverEmployee" value="{{ $employeeId }}">
                            <div
                                class="department-approver-preview"
                                data-department-approver
                                data-department-approver-type="leave"
                                data-employee-selector="#leaveApproverEmployee"
                                data-from-selector="#inclusive_from"
                                data-to-selector="#inclusive_to"
                                data-refresh-selector="#duration_type"
                                data-preview-route="{{ route('approval.department-approver-preview') }}"
                            >
                                <input type="hidden" name="department_approver_employee_id">
                                <div class="small text-muted mb-1" data-approver-mode></div>
                                <div class="form-control bg-light" data-approver-display role="status" aria-live="polite">Resolving Department approver…</div>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="fas fa-times"></i> Cancel
                </button>

                <button type="reset" class="btn btn-light border modal-btn" id="leaveResetBtn">
                    <i class="fas fa-undo"></i> Reset
                </button>

                <button type="submit" class="btn btn-primary modal-btn">
                    <i class="fas fa-paper-plane me-1"></i> Submit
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
                    <div class="filing-modal-title-icon"><i class="fas fa-clock"></i></div>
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
                    <i class="fas fa-times me-1"></i> Close
                </button>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane me-1"></i> Submit
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade leave-details-modal" id="leaveDetailsModal" tabindex="-1" aria-labelledby="leaveDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="leave-modal-title">
                    <div class="leave-modal-title-icon"><i class="fas fa-file-alt" aria-hidden="true"></i></div>
                    <div>
                        <h5 class="modal-title mb-0" id="leaveDetailsModalLabel">Leave Details</h5>
                        <small class="text-muted">Application, funding, and schedule review</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="leave-detail-overview">
                    <div class="leave-detail-primary">
                        <span>Leave Type</span>
                        <strong id="leaveDetailType">—</strong>
                    </div>
                    <div class="leave-detail-meta">
                        <div>
                            <span>Date Range</span>
                            <strong id="leaveDetailDates">—</strong>
                        </div>
                        <div>
                            <span>Duration</span>
                            <strong id="leaveDetailDuration">—</strong>
                        </div>
                        <div>
                            <span>Working Days</span>
                            <strong id="leaveDetailWorkDays">—</strong>
                        </div>
                    </div>
                </div>

                <div class="leave-detail-status-grid">
                    <div class="leave-detail-status-item">
                        <span>Request Status</span>
                        <div id="leaveDetailStatus"></div>
                    </div>
                    <div class="leave-detail-status-item">
                        <span>DTR Effect</span>
                        <strong id="leaveDetailDtrEffect">—</strong>
                    </div>
                </div>

                <section class="leave-detail-panel" aria-labelledby="leaveDetailFundingTitle">
                    <div class="leave-detail-panel-heading">
                        <div class="leave-detail-panel-icon"><i class="fas fa-coins" aria-hidden="true"></i></div>
                        <div>
                            <h6 id="leaveDetailFundingTitle">Funding</h6>
                            <small>Requested allocation and final approved amount</small>
                        </div>
                    </div>
                    <div class="leave-detail-funding-grid">
                        <div class="leave-detail-funding-card">
                            <h6>Requested</h6>
                            <div id="leaveDetailRequestedFunding"></div>
                        </div>
                        <div class="leave-detail-funding-card">
                            <h6>Final Approved</h6>
                            <div id="leaveDetailFinalFunding"></div>
                        </div>
                    </div>
                </section>

                <section class="leave-detail-panel" aria-labelledby="leaveDetailScheduleTitle">
                    <div class="leave-detail-panel-heading">
                        <div class="leave-detail-panel-icon"><i class="fas fa-calendar-alt" aria-hidden="true"></i></div>
                        <div>
                            <h6 id="leaveDetailScheduleTitle">Schedule / DTR Review</h6>
                            <small>Work schedule and attendance effect for the requested dates</small>
                        </div>
                    </div>
                    <div id="leaveDetailSchedule"></div>
                </section>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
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
        list: @json(route('employee_page.filling.leave.list')),
        store: @json(route('employee_page.filling.leave.store')),
        balance: @json(route('employee_page.filling.leave.balance')),
        proposal: @json(route('employee_page.filling.leave.proposal')),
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
        employeeName: @json($employeeName ?? '')
    }
};
</script>
<script src="{{ asset('js/employee_page/filling/leave/leave.js') }}?v={{ filemtime(public_path('js/employee_page/filling/leave/leave.js')) }}"></script>
@endpush
