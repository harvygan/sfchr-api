@extends('layouts.app')

@section('title', 'Leave')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employeetable.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/leave.css') }}">
@endpush

@section('content')
<div class="page-section" id="employeeLeave" role="tabpanel">

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Leave</h5>
                <small class="text-muted">Manage employee leave applications and schedule adjustments.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="leaveSearch" class="form-control form-control-sm table-search" placeholder="Search leave...">

                @can('create employee leave')
                    <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddLeave">
                        <i class="bi bi-plus-lg"></i> Add New
                    </button>
                @endcan
            </div>
        </div>

        <div class="card-body p-3">
            <div class="page-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1">From</label>
                        <input type="date" class="form-control" id="dateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1">To</label>
                        <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100 mb-0" id="leaveTable">
                        <thead class="table-light">
                            <tr>
                                <th width="70">No.</th>
                                <th>Filing Date</th>
                                <th>Inclusive Date</th>
                                <th width="90">NWD</th>
                                <th width="110">Leave Day</th>
                                <th>Status</th>
                                <th width="150" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

{{-- LEAVE MODAL --}}
<div class="modal fade" id="leaveModal" tabindex="-1" aria-labelledby="leaveModalLabel" aria-hidden="true">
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
                                        <label class="form-label">Filing Date</label>
                                        <input type="date"
                                            class="form-control"
                                            name="filing_date"
                                            id="filing_date"
                                            value="{{ now()->format('Y-m-d') }}">
                                    </div>

                                    <div class="col-lg-8">
                                        <label class="form-label">Employee Name</label>
                                        <input type="text"
                                            class="form-control"
                                            id="employee_name"
                                            value="{{ $employeeName ?? '' }}"
                                            readonly>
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

                                            <div class="leave-choice">
                                                <div class="form-check">
                                                    <input class="form-check-input leave-type" type="radio" name="leave_type" id="leave_others" value="Others">
                                                    <label class="form-check-label" for="leave_others">Others (Specify)</label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="mt-3 leave-hidden" id="leaveTypeOtherWrap">
                                            <label class="form-label">Other Leave Type</label>
                                            <input type="text"
                                                class="form-control"
                                                name="leave_type_other"
                                                id="leave_type_other"
                                                placeholder="Enter other leave type">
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

                                            <textarea class="form-control leave-textarea"
                                                name="leave_spent_vacation_note"
                                                id="leave_spent_vacation_note"
                                                placeholder="Specify place / country / address"></textarea>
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

                                            <textarea class="form-control leave-textarea"
                                                name="leave_spent_sick_note"
                                                id="leave_spent_sick_note"
                                                placeholder="Specify hospital / clinic / address"></textarea>
                                        </div>

                                        <div id="leaveSpendMaternity" class="leave-spend-block leave-hidden">
                                            <label class="form-label">Details / Notes</label>
                                            <textarea class="form-control leave-textarea"
                                                name="leave_spent_maternity_note"
                                                id="leave_spent_maternity_note"
                                                placeholder="Enter relevant maternity / paternity details"></textarea>
                                        </div>

                                        <div id="leaveSpendForced" class="leave-spend-block leave-hidden">
                                            <label class="form-label">Details / Notes</label>
                                            <textarea class="form-control leave-textarea"
                                                name="leave_spent_forced_note"
                                                id="leave_spent_forced_note"
                                                placeholder="Enter relevant forced leave details"></textarea>
                                        </div>

                                        <div id="leaveSpendOthers" class="leave-spend-block leave-hidden">
                                            <label class="form-label">Details / Notes</label>
                                            <textarea class="form-control leave-textarea"
                                                name="leave_spent_other_note"
                                                id="leave_spent_other_note"
                                                placeholder="Enter where / how the leave will be spent"></textarea>
                                        </div>

                                        <div id="leaveSpendDefault" class="text-muted small">
                                            Select a leave type to show the appropriate details here.
                                        </div>
                                    </div>
                                </div>

                                <div class="leave-divider"></div>

                                <div class="leave-grid-3">
                                    <div>
                                        <label class="form-label">No. of Working Days Applied For</label>
                                        <input type="number" step="0.01" min="0" class="form-control" name="nwd" id="nwd" placeholder="0.00">
                                    </div>

                                    <div>
                                        <label class="form-label">Inclusive From</label>
                                        <input type="date" class="form-control" name="inclusive_from" id="inclusive_from" value="{{ now()->format('Y-m-d') }}">
                                    </div>

                                    <div>
                                        <label class="form-label">Inclusive To</label>
                                        <input type="date" class="form-control" name="inclusive_to" id="inclusive_to" value="{{ now()->format('Y-m-d') }}">
                                    </div>
                                </div>

                                <div class="leave-grid-purpose mt-3">
                                    <div>
                                        <label class="form-label">Purpose</label>
                                        <textarea class="form-control"
                                            rows="4"
                                            name="purpose"
                                            id="purpose"
                                            placeholder="State the reason or purpose of leave"></textarea>
                                    </div>

                                    <div>
                                        <label class="form-label d-block">Commutation</label>
                                        <div class="leave-subpanel soft commutation-box">
                                            <div class="d-grid gap-2">
                                                <label class="leave-choice mb-0">
                                                    <div class="form-check m-0">
                                                        <input class="form-check-input" type="radio" name="commutation" value="Requested" id="comm_requested">
                                                        <span class="form-check-label">Requested</span>
                                                    </div>
                                                </label>

                                                <label class="leave-choice mb-0">
                                                    <div class="form-check m-0">
                                                        <input class="form-check-input" type="radio" name="commutation" value="Not Requested" id="comm_not_requested">
                                                        <span class="form-check-label">Not Requested</span>
                                                    </div>
                                                </label>
                                            </div>
                                        </div>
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
                                            <span class="leave-info-badge" id="balance_as_of">{{ now()->format('M-Y') }}</span>
                                        </div>

                                        <table class="leave-balance-table">
                                            <thead>
                                                <tr>
                                                    <th></th>
                                                    <th>SL</th>
                                                    <th>VL</th>
                                                    <th>Total</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class="fw-semibold">Remaining Leave</td>
                                                    <td id="remaining_sl">0.00</td>
                                                    <td id="remaining_vl">0.00</td>
                                                    <td id="remaining_total">0.00</td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <label class="form-label">No. Apply Leave</label>
                                        <div class="row g-2 mb-3">
                                            <div class="col-4">
                                                <input type="number" step="0.01" min="0" class="form-control" name="apply_sl" id="apply_sl" placeholder="SL">
                                            </div>
                                            <div class="col-4">
                                                <input type="number" step="0.01" min="0" class="form-control" name="apply_vl" id="apply_vl" placeholder="VL">
                                            </div>
                                            <div class="col-4">
                                                <input type="number" step="0.01" min="0" class="form-control" name="apply_total" id="apply_total" placeholder="Total" readonly>
                                            </div>
                                        </div>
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

                                        <label class="form-label">Immediate Supervisor</label>
                                        <div class="input-group mb-3">
                                            <input type="hidden" name="recommended_by_id" id="recommended_by_id" value="{{ $supervisorId ?? '' }}">

                                            <input type="text"
                                                class="form-control"
                                                name="recommended_by"
                                                id="recommended_by"
                                                value="{{ $supervisorName ?? '' }}"
                                                placeholder="Select employee..."
                                                readonly>

                                            <button class="btn btn-outline-secondary" type="button" id="btnPickRecommendedBy">
                                                <i class="bi bi-search"></i>
                                            </button>

                                            <button class="btn btn-outline-danger" type="button" id="btnClearRecommendedBy">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>

                                        <label class="form-label">Disapproved Reason</label>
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
                    <i class="bi bi-check2-circle"></i> Save Leave
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="leaveDtrModal" tabindex="-1" aria-labelledby="leaveDtrModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="leaveDtrForm" class="modal-content">
            @csrf
            <input type="hidden" id="dtr_leave_id" name="leave_id">

            <div class="modal-header">
                <h5 class="modal-title" id="leaveDtrModalLabel">Set DTR Schedule</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Inclusive From</label>
                        <input type="text" class="form-control" id="dtr_inclusive_from" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Inclusive To</label>
                        <input type="text" class="form-control" id="dtr_inclusive_to" readonly>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Date Resume</label>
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
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-save"></i> Save
                </button>
                <button type="button" class="btn btn-warning" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle"></i> Close
                </button>
            </div>
        </form>
    </div>
</div>

{{-- EMPLOYEE PICKER MODAL --}}
<div class="modal fade" id="employeeModal" tabindex="-1" aria-labelledby="employeeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">

            <div class="modal-header">
                <div class="leave-modal-title">
                    <div class="leave-modal-title-icon">
                        <i class="bi bi-people"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="employeeModalLabel">Select Employee</h5>
                        <small class="text-muted">Choose an employee for recommendation</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="employee-modal-top">
                    <div class="meta">
                        <div class="fw-semibold">Employee List</div>
                        <small>Search by code, name, designation, department, or branch.</small>
                    </div>

                    <div>
                        <input type="text"
                            id="employeeModalSearch"
                            class="form-control form-control-sm table-search"
                            placeholder="Search employee...">
                    </div>
                </div>

                <div class="employee-table-wrap">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100 mb-0" id="employeeTable">
                            <thead class="table-light">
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
</div>
@endsection

@push('scripts')
<script>
let leaveTable = null;
let employeeTable = null;
let employeeModalInstance = null;
let leaveModalInstance = null;
let leaveDtrModalInstance = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.filling.leave.list'));
    const storeUrl = @json(route('employee_page.filling.leave.store'));
    const balanceUrl = @json(route('employee_page.filling.leave.balance'));
    const employeeUrl = @json(route('employee_page.filling.leave.employees'));
    const showUrlTmpl = @json(route('employee_page.filling.leave.show', ['leave' => '__ID__']));
    const updateUrlTmpl = @json(route('employee_page.filling.leave.update', ['leave' => '__ID__']));
    const destroyUrlTmpl = @json(route('employee_page.filling.leave.destroy', ['leave' => '__ID__']));
    const dtrFormUrlTmpl = @json(route('employee_page.filling.leave.dtr-form', ['leave' => '__ID__']));
    const dtrSaveUrlTmpl = @json(route('employee_page.filling.leave.dtr-save', ['leave' => '__ID__']));

    const canEdit = @json(auth()->user()?->can('edit employee leave'));
    const canDelete = @json(auth()->user()?->can('delete employee leave'));
    const canSetDtr = @json(auth()->user()?->can('set leave dtr'));

    const leaveModalEl = document.getElementById('leaveModal');
    const employeeModalEl = document.getElementById('employeeModal');
    const leaveDtrModalEl = document.getElementById('leaveDtrModal');

    leaveModalInstance = new bootstrap.Modal(leaveModalEl);
    employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    leaveDtrModalInstance = new bootstrap.Modal(leaveDtrModalEl);

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function apiUrl(tpl, id) {
        return tpl.replace('__ID__', id);
    }

    leaveTable = $('#leaveTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No data available in table'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    employeeTable = $('#employeeTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ]
    });

    $('#leaveSearch').on('keyup', function () {
        leaveTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function () {
        employeeTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo').on('change', function () {
        loadLeave();
        
    });

    $('#btnAddLeave').on('click', function () {
        openCreateModal();
    });

    $('#btnPickRecommendedBy').on('click', function () {
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnClearRecommendedBy').on('click', function () {
        $('#recommended_by_id').val('');
        $('#recommended_by').val('');
    });

    $(document).on('change', '.leave-type', function () {
        renderLeaveSpendPanel($(this).val());
        autoFillApplyByLeaveType();
    });

    $('#apply_sl, #apply_vl').on('input', function () {
        computeApplyTotal();
    });

    $('#nwd').on('input', function () {
        autoFillApplyByLeaveType();
    });

    $('#filing_date').on('change', function () {
        fetchBalance();
    });

    $('#leaveResetBtn').on('click', function () {
        setTimeout(function () {
            resetLeaveForm();
        }, 0);
    });

    $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function (e) {
        $('#recommended_by_id').val($(this).data('id'));
        $('#recommended_by').val($(this).data('name'));
        employeeModalInstance.hide();
    });

    $('#leaveTable tbody').on('click', '.btn-edit-leave', function () {
        openEditModal($(this).data('id'));
    });

    $('#leaveTable tbody').on('click', '.btn-delete-leave', function () {
        destroyLeave($(this).data('id'));
    });

    $('#leaveTable tbody').on('click', '.btn-dtr-leave', function () {
        const id = $(this).data('id');

        $.ajax({
            url: apiUrl(dtrFormUrlTmpl, id),
            type: 'GET',
            success: function (res) {
                const row = res.data || {};

                $('#dtr_leave_id').val(row.id || '');
                $('#dtr_inclusive_from').val(row.inclusive_from || '');
                $('#dtr_inclusive_to').val(row.inclusive_to || '');
                $('#dtr_resume_date').val(row.resume_date || '');
                $('#dtr_in_am').val(row.in_am || '');
                $('#dtr_out_am').val(row.out_am || '');
                $('#dtr_in_pm').val(row.in_pm || '');
                $('#dtr_out_pm').val(row.out_pm || '');

                leaveDtrModalInstance.show();
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load DTR schedule.', 'error');
            }
        });
    });

    $('#leaveForm').on('submit', function (e) {
        e.preventDefault();

        const leaveId = $('#leave_id').val();
        const method = $('#form_method').val();
        let url = storeUrl;
        let payload = $(this).serialize();

        if (method === 'PUT' && leaveId) {
            url = apiUrl(updateUrlTmpl, leaveId);
            payload += '&_method=PUT';
        }

        $.ajax({
            url: url,
            type: 'POST',
            data: payload,
            success: function (res) {
                if (res.success) {
                    leaveModalInstance.hide();

                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Leave saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    resetLeaveForm();
                    loadLeave();
                    return;
                }

                Swal.fire('Error', res.message || 'Failed to save leave record.', 'error');
            },
            error: function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errs = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errs)[0];
                    Swal.fire('Validation Error', errs[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save leave record.', 'error');
            }
        });
    });

    $('#leaveDtrForm').on('submit', function (e) {
        e.preventDefault();

        const id = $('#dtr_leave_id').val();

        $.ajax({
            url: apiUrl(dtrSaveUrlTmpl, id),
            type: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                if (res.success) {
                    leaveDtrModalInstance.hide();

                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'DTR schedule saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadLeave();
                    return;
                }

                Swal.fire('Error', res.message || 'Failed to save DTR schedule.', 'error');
            },
            error: function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errs = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errs)[0];
                    Swal.fire('Validation Error', errs[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save DTR schedule.', 'error');
            }
        });
    });

    loadLeave();
    resetLeaveForm();

    function loadLeave() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                leaveTable.clear();

                rows.forEach((row, index) => {
                    leaveTable.row.add([
                        index + 1,
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(row.inclusive_date ?? ''),
                        escapeHtml(row.nwd ?? ''),
                        escapeHtml(row.leave_day ?? ''),
                        renderStatus(row.status),
                        renderAction(row)
                    ]);
                });

                leaveTable.draw();
            },
            error: function () {
                leaveTable.clear().draw();
                Swal.fire('Error', 'An error occurred while loading leave data.', 'error');
            }
        });
    }

    function renderAction(row) {
        let html = '<div class="d-flex justify-content-end gap-1">';

        if (canEdit && row.editable) {
            html += `<button type="button" class="btn btn-warning btn-sm btn-edit-leave" data-id="${row.id}" title="Edit">
                        <i class="bi bi-pencil-square"></i>
                    </button>`;
        }

        if (canSetDtr && row.can_set_dtr) {
            html += `<button type="button" class="btn btn-primary btn-sm btn-dtr-leave" data-id="${row.id}" title="Set DTR Schedule">
                        <i class="bi bi-clock-history"></i>
                    </button>`;
        }

        if (canDelete && row.deletable) {
            html += `<button type="button" class="btn btn-danger btn-sm btn-delete-leave" data-id="${row.id}" title="Delete">
                        <i class="bi bi-trash"></i>
                    </button>`;
        }

        html += '</div>';

        return html;
    }

    function loadEmployees() {
        $.ajax({
            url: employeeUrl,
            type: 'GET',
            success: function (res) {
                renderEmployees(res.data || []);
            },
            error: function () {
                renderEmployees([]);
            }
        });
    }

    function renderEmployees(rows) {
        employeeTable.clear();

        rows.forEach((r, i) => {
            employeeTable.row.add([
                i + 1,
                escapeHtml(r.code),
                escapeHtml(r.name),
                escapeHtml(r.designation),
                escapeHtml(r.department),
                escapeHtml(r.branch),
                `<button
  type="button"
  class="btn btn-sm btn-outline-primary fw-semibold"
  data-pick-emp="1"
  data-id="${r.id}"
  data-name="${escapeHtml(r.name)}"
>
  Select
</button>`
            ]);
        });

        employeeTable.draw();
    }

    function renderStatus(status) {
        const raw = status ?? 'Unknown';
        const value = String(raw).toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value === 'approved by your immediate superior already') {
            return '<span class="badge bg-info text-dark">Approved by your immediate superior already</span>';
        }

        if (value === 'for approval of immediate superior') {
            return '<span class="badge bg-warning text-dark">For approval of immediate superior</span>';
        }

        if (value === 'disapproved by your immediate superior') {
            return '<span class="badge bg-danger">Disapproved by your immediate superior</span>';
        }

        if (value === 'disapproved') {
            return '<span class="badge bg-danger">Disapproved</span>';
        }

        return '<span class="badge bg-secondary">' + escapeHtml(raw) + '</span>';
    }

    function renderLeaveSpendPanel(type) {
        $('.leave-spend-block').addClass('leave-hidden');
        $('#leaveSpendDefault').addClass('leave-hidden');
        $('#leaveTypeOtherWrap').toggleClass('leave-hidden', type !== 'Others');

        if (type === 'Vacation Leave') {
            $('#leaveSpendVacation').removeClass('leave-hidden');
            return;
        }

        if (type === 'Sick Leave') {
            $('#leaveSpendSick').removeClass('leave-hidden');
            return;
        }

        if (type === 'Maternity/Paternity') {
            $('#leaveSpendMaternity').removeClass('leave-hidden');
            return;
        }

        if (type === 'Forced Leave') {
            $('#leaveSpendForced').removeClass('leave-hidden');
            return;
        }

        if (type === 'Others') {
            $('#leaveSpendOthers').removeClass('leave-hidden');
            return;
        }

        $('#leaveSpendDefault').removeClass('leave-hidden');
    }

    function computeApplyTotal() {
        const sl = parseFloat($('#apply_sl').val()) || 0;
        const vl = parseFloat($('#apply_vl').val()) || 0;

        $('#apply_total').val((sl + vl).toFixed(2));
    }

    function autoFillApplyByLeaveType() {
        const type = $('input[name="leave_type"]:checked').val() || '';
        const nwd = parseFloat($('#nwd').val()) || 0;

        if (type === 'Sick Leave') {
            $('#apply_sl').val(nwd ? nwd.toFixed(2) : '');
            $('#apply_vl').val('');
        } else if (type === 'Vacation Leave' || type === 'Forced Leave') {
            $('#apply_vl').val(nwd ? nwd.toFixed(2) : '');
            $('#apply_sl').val('');
        } else {
            $('#apply_sl').val('');
            $('#apply_vl').val('');
        }

        computeApplyTotal();
    }

    function fetchBalance() {
        $.ajax({
            url: balanceUrl,
            type: 'GET',
            data: {
                filing_date: $('#filing_date').val(),
                leave_id: $('#leave_id').val()
            },
            success: function (res) {
                if (!res.success) {
                    return;
                }

                $('#remaining_sl').text(parseFloat(res.data.remaining_sl || 0).toFixed(2));
                $('#remaining_vl').text(parseFloat(res.data.remaining_vl || 0).toFixed(2));
                $('#remaining_total').text(parseFloat(res.data.remaining_total || 0).toFixed(2));
                $('#balance_as_of').text(res.data.balance_as_of || '');
            }
        });
    }

    function openCreateModal() {
        resetLeaveForm();
        $('#form_method').val('POST');
        $('#leaveModalLabel').text('Add Leave Record');
        fetchBalance();
        leaveModalInstance.show();
    }

    function openEditModal(id) {
        resetLeaveForm();

        $.ajax({
            url: apiUrl(showUrlTmpl, id),
            type: 'GET',
            success: function (res) {
                const row = res.data || {};

                $('#form_method').val('PUT');
                $('#leaveModalLabel').text('Edit Leave Record');
                $('#leave_id').val(row.id || '');
                $('#filing_date').val(row.filing_date || '');
                $('#nwd').val(row.nwd || '');
                $('#inclusive_from').val(row.inclusive_from || '');
                $('#inclusive_to').val(row.inclusive_to || '');
                $('#purpose').val(row.purpose || '');
                $('#recommended_by_id').val(row.recommended_by_id || '');
                $('#recommended_by').val(row.recommended_by || '');

                if (row.commutation === 'Requested') {
                    $('#comm_requested').prop('checked', true);
                } else if (row.commutation === 'Not Requested') {
                    $('#comm_not_requested').prop('checked', true);
                }

                if (row.leave_type) {
                    $(`input[name="leave_type"][value="${row.leave_type}"]`).prop('checked', true).trigger('change');
                }

                $('#leave_type_other').val(row.leave_type_other || '');
                $('#apply_sl').val(row.apply_sl || '');
                $('#apply_vl').val(row.apply_vl || '');
                computeApplyTotal();

                if (parseInt(row.spentleave_code || 0, 10) === 1) {
                    $('#spent_within_ph').prop('checked', true);
                    $('#leave_spent_vacation_note').val(row.spentname || '');
                } else if (parseInt(row.spentleave_code || 0, 10) === 2) {
                    $('#spent_abroad').prop('checked', true);
                    $('#leave_spent_vacation_note').val(row.spentname || '');
                } else if (parseInt(row.spentleave_code || 0, 10) === 3) {
                    $('#spent_hospital').prop('checked', true);
                    $('#leave_spent_sick_note').val(row.spentname || '');
                } else if (parseInt(row.spentleave_code || 0, 10) === 4) {
                    $('#spent_outpatient').prop('checked', true);
                    $('#leave_spent_sick_note').val(row.spentname || '');
                } else {
                    $('#leave_spent_maternity_note').val(row.spentname || '');
                    $('#leave_spent_forced_note').val(row.spentname || '');
                    $('#leave_spent_other_note').val(row.spentname || '');
                }

                $('#approved_with_pay').val(row.approved_with_pay || '');
                $('#approved_without_pay').val(row.approved_without_pay || '');
                $('#approved_others').val(row.approved_others || '');
                $('#approved_others_text').val(row.approved_others_text || '');
                $('#final_disapproved_reason').val(row.final_disapproved_reason || '');
                $('#disapproved_reason').val(row.disapproved_reason || '');

                $('#remaining_sl').text(parseFloat(row.remaining_sl || 0).toFixed(2));
                $('#remaining_vl').text(parseFloat(row.remaining_vl || 0).toFixed(2));
                $('#remaining_total').text(parseFloat(row.remaining_total || 0).toFixed(2));
                $('#balance_as_of').text(row.balance_as_of || '');

                leaveModalInstance.show();
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load leave record.', 'error');
            }
        });
    }

    function destroyLeave(id) {
        Swal.fire({
            title: 'Delete leave record?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it'
        }).then((result) => {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: apiUrl(destroyUrlTmpl, id),
                type: 'POST',
                data: {
                    _token: $('input[name="_token"]').val(),
                    _method: 'DELETE'
                },
                success: function (res) {
                    if (res.success) {
                        Swal.fire({
                            icon: 'success',
                            title: res.message || 'Deleted successfully.',
                            timer: 1200,
                            showConfirmButton: false
                        });

                        loadLeave();
                        return;
                    }

                    Swal.fire('Error', res.message || 'Delete failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    function resetLeaveForm() {
        $('#leaveForm')[0].reset();
        $('#form_method').val('POST');
        $('#leave_id').val('');
        $('#filing_date').val(@json(now()->format('Y-m-d')));
        $('#inclusive_from').val(@json(now()->format('Y-m-d')));
        $('#inclusive_to').val(@json(now()->format('Y-m-d')));
        $('#recommended_by_id').val(@json($supervisorId ?? ''));
        $('#recommended_by').val(@json($supervisorName ?? ''));
        $('#employee_name').val(@json($employeeName ?? ''));
        $('#remaining_sl').text('0.00');
        $('#remaining_vl').text('0.00');
        $('#remaining_total').text('0.00');
        $('#balance_as_of').text(@json(now()->format('M-Y')));
        $('#apply_total').val('');
        $('#approved_with_pay').val('');
        $('#approved_without_pay').val('');
        $('#approved_others').val('');
        $('#approved_others_text').val('');
        $('#final_disapproved_reason').val('');
        $('#disapproved_reason').val('');
        $('#leave_spent_vacation_note').val('');
        $('#leave_spent_sick_note').val('');
        $('#leave_spent_maternity_note').val('');
        $('#leave_spent_forced_note').val('');
        $('#leave_spent_other_note').val('');
        renderLeaveSpendPanel('');
        $('#leaveTypeOtherWrap').addClass('leave-hidden');
    }
});
</script>
@endpush