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

        <button type="button" class="btn btn-primary btn-sm px-3" onclick="openLeaveModal()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">From</label>
            <input type="date" class="form-control" id="dateFrom" value="{{ now()->format('Y-m-d') }}">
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
                <th width="130" class="text-end">Action</th>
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
                           name="employee_name"
                           id="employee_name"
                           value="{{ auth()->user()->name ?? '' }}"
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
                                placeholder="Specify hospital / clinic / address"></textarea>
                    </div>

                    <div id="leaveSpendMaternity" class="leave-spend-block leave-hidden">
                      <label class="form-label">Details / Notes</label>
                      <textarea class="form-control leave-textarea"
                                name="leave_spent_maternity_note"
                                placeholder="Enter relevant maternity / paternity details"></textarea>
                    </div>

                    <div id="leaveSpendForced" class="leave-spend-block leave-hidden">
                      <label class="form-label">Details / Notes</label>
                      <textarea class="form-control leave-textarea"
                                name="leave_spent_forced_note"
                                placeholder="Enter relevant forced leave details"></textarea>
                    </div>

                    <div id="leaveSpendOthers" class="leave-spend-block leave-hidden">
                      <label class="form-label">Details / Notes</label>
                      <textarea class="form-control leave-textarea"
                                name="leave_spent_other_note"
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
                          <td id="remaining_sl">0</td>
                          <td id="remaining_vl">0</td>
                          <td id="remaining_total">0</td>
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

                    <label class="form-label">Remarks</label>
                    <textarea class="form-control" rows="4" name="leave_note" id="leave_note" placeholder="Additional notes"></textarea>
                  </div>

                  <div class="leave-subpanel">
                    <div class="leave-subpanel-title">Recommendation</div>

                    <div class="form-check mb-2">
                      <input class="form-check-input" type="radio" name="recommendation" value="Approval" id="recommend_approval">
                      <label class="form-check-label" for="recommend_approval">Approval</label>
                    </div>

                    <div class="form-check mb-3">
                      <input class="form-check-input" type="radio" name="recommendation" value="Disapproval" id="recommend_disapproval">
                      <label class="form-check-label" for="recommend_disapproval">Disapproval / Reason</label>
                    </div>

                    <label class="form-label">Recommended By</label>
                    <div class="input-group mb-3">
                      <input type="hidden" name="recommended_by_id" id="recommended_by_id">

                      <input type="text"
                             class="form-control"
                             name="recommended_by"
                             id="recommended_by"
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
                    <textarea class="form-control" rows="5" name="disapproved_reason" id="disapproved_reason" placeholder="Enter disapproval reason if needed"></textarea>
                  </div>
                </div>

                <div class="leave-grid-2 mt-4">
                  <div class="leave-subpanel">
                    <div class="leave-subpanel-title">Approved For</div>

                    <div class="row g-3 align-items-center mb-3">
                      <div class="col-4">
                        <input type="number" step="0.01" min="0" class="form-control" name="approved_with_pay" id="approved_with_pay">
                      </div>
                      <div class="col-8">
                        <span>day(s) with pay</span>
                      </div>
                    </div>

                    <div class="row g-3 align-items-center mb-3">
                      <div class="col-4">
                        <input type="number" step="0.01" min="0" class="form-control" name="approved_without_pay" id="approved_without_pay">
                      </div>
                      <div class="col-8">
                        <span>day(s) without pay</span>
                      </div>
                    </div>

                    <div class="row g-3 align-items-center mb-3">
                      <div class="col-4">
                        <input type="number" step="0.01" min="0" class="form-control" name="approved_others" id="approved_others">
                      </div>
                      <div class="col-8">
                        <span>others (specify)</span>
                      </div>
                    </div>

                    <textarea class="form-control" rows="3" name="approved_others_text" id="approved_others_text" placeholder="Other approval details"></textarea>
                  </div>

                  <div class="leave-subpanel">
                    <div class="leave-subpanel-title">Final Disapproved Reason</div>
                    <textarea class="form-control" rows="10" name="final_disapproved_reason" id="final_disapproved_reason" placeholder="Enter final disapproval remarks if applicable"></textarea>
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

$(document).ready(function () {
    const listUrl = @json(route('employee_page.filling.leave.list'));
    const leaveStoreUrl = @json(route('employee_page.filling.leave.store'));
    const employeeListUrl = @json(route('report.employee.list'));

    function escapeHtml(str){
        return String(str ?? '')
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'","&#039;");
    }

    leaveTable = $('#leaveTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom:
          "<'dt-scroll'tr>" +
          "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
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
         dom:
          "<'dt-scroll'tr>" +
          "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ]
    });

    const empModalEl = document.getElementById('employeeModal');
    employeeModalInstance = new bootstrap.Modal(empModalEl);

    $('#leaveSearch').on('keyup', function () {
        leaveTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function(){
        employeeTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo').on('change', function(){
        loadLeave();
    });

    $('#btnPickRecommendedBy').on('click', function(){
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnClearRecommendedBy').on('click', function(){
        $('#recommended_by_id').val('');
        $('#recommended_by').val('');
    });

    $(document).on('change', '.leave-type', function(){
        renderLeaveSpendPanel($(this).val());
        autoFillApplyByLeaveType();
    });

    $('#apply_sl, #apply_vl').on('input', function(){
        computeApplyTotal();
    });

    $('#nwd').on('input', function(){
        autoFillApplyByLeaveType();
    });

    $('#leaveResetBtn').on('click', function(){
        setTimeout(function(){
            resetLeaveDynamicSections();
        }, 0);
    });

    $('#employeeTable tbody').on('click', 'button[data-pick="1"]', function(){
        const id = $(this).data('id');
        const name = $(this).data('name');

        $('#recommended_by_id').val(id);
        $('#recommended_by').val(name);

        employeeModalInstance.hide();
    });

    $('#leaveForm').on('submit', function(e){
        e.preventDefault();

        $.ajax({
            url: leaveStoreUrl,
            type: 'POST',
            data: $(this).serialize(),
            success: function(res){
                if(res.status || res.success){
                    $('#leaveModal').modal('hide');

                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Leave saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    resetLeaveForm();
                    loadLeave();
                }else{
                    Swal.fire('Error', res.message || 'Failed to save leave record.', 'error');
                }
            },
            error: function(xhr){
                if(xhr.status === 422 && xhr.responseJSON?.errors){
                    const errs = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errs)[0];
                    Swal.fire('Validation Error', errs[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save leave record.', 'error');
            }
        });
    });

    loadLeave();
    resetLeaveDynamicSections();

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
                        row.action ?? ''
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

    function loadEmployees(){
        $.ajax({
            url: employeeListUrl,
            type: 'GET',
            data: {},
            success: function(res){
                renderEmployees(res.data || []);
            },
            error: function(){
                renderEmployees([]);
            }
        });
    }

    function renderEmployees(rows){
        employeeTable.clear();

        rows.forEach((r, i) => {
            const empId = r.id ?? r.employee_id ?? '';
            const code  = r.code ?? r.emp_code ?? r.id_number ?? '';
            const name  = r.employee_name ?? r.name ?? '';
            const desig = r.designation ?? r.position ?? '';
            const dept  = r.department_name ?? r.department ?? '';
            const br    = r.branch_name ?? r.branch ?? '';

            employeeTable.row.add([
                i + 1,
                escapeHtml(code),
                escapeHtml(name),
                escapeHtml(desig),
                escapeHtml(dept),
                escapeHtml(br),
                `<button type="button"
                         class="btn btn-primary btn-sm employee-pick-btn"
                         data-pick="1"
                         data-id="${empId}"
                         data-name="${escapeHtml(name)}">
                    <i class="bi bi-check2"></i> Select
                 </button>`
            ]);
        });

        employeeTable.draw();
    }

    function renderStatus(status){
        const raw = status ?? 'Unknown';
        const value = String(raw).toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value === 'pending') {
            return '<span class="badge bg-warning text-dark">Pending</span>';
        }

        if (value === 'disapproved' || value === 'rejected') {
            return '<span class="badge bg-danger">Disapproved</span>';
        }

        if (
          value.includes('please wait') ||
          value.includes('approval') ||
          value.includes('superior')
        ) {
            return '<div class="status-text text-muted">' + escapeHtml(raw) + '</div>';
        }

        return '<span class="badge bg-secondary">' + escapeHtml(raw) + '</span>';
    }

    function renderLeaveSpendPanel(type){
        $('.leave-spend-block').addClass('leave-hidden');
        $('#leaveSpendDefault').addClass('leave-hidden');
        $('#leaveTypeOtherWrap').toggleClass('leave-hidden', type !== 'Others');

        if(type === 'Vacation Leave'){
            $('#leaveSpendVacation').removeClass('leave-hidden');
            return;
        }

        if(type === 'Sick Leave'){
            $('#leaveSpendSick').removeClass('leave-hidden');
            return;
        }

        if(type === 'Maternity/Paternity'){
            $('#leaveSpendMaternity').removeClass('leave-hidden');
            return;
        }

        if(type === 'Forced Leave'){
            $('#leaveSpendForced').removeClass('leave-hidden');
            return;
        }

        if(type === 'Others'){
            $('#leaveSpendOthers').removeClass('leave-hidden');
            return;
        }

        $('#leaveSpendDefault').removeClass('leave-hidden');
    }

    function computeApplyTotal(){
        const sl = parseFloat($('#apply_sl').val()) || 0;
        const vl = parseFloat($('#apply_vl').val()) || 0;
        $('#apply_total').val((sl + vl).toFixed(2));
    }

    function autoFillApplyByLeaveType(){
        const type = $('input[name="leave_type"]:checked').val() || '';
        const nwd  = parseFloat($('#nwd').val()) || 0;

        if(type === 'Sick Leave'){
            $('#apply_sl').val(nwd ? nwd.toFixed(2) : '');
            $('#apply_vl').val('');
        }else if(type === 'Vacation Leave' || type === 'Forced Leave'){
            $('#apply_vl').val(nwd ? nwd.toFixed(2) : '');
            $('#apply_sl').val('');
        }

        computeApplyTotal();
    }

    function resetLeaveDynamicSections(){
        renderLeaveSpendPanel('');
        $('#leaveTypeOtherWrap').addClass('leave-hidden');
        $('#apply_total').val('');
    }

    function resetLeaveForm(){
        $('#leaveForm')[0].reset();
        $('#leave_id').val('');
        $('#recommended_by_id').val('');
        $('#recommended_by').val('');
        $('#filing_date').val(@json(now()->format('Y-m-d')));
        $('#inclusive_from').val(@json(now()->format('Y-m-d')));
        $('#inclusive_to').val(@json(now()->format('Y-m-d')));
        resetLeaveDynamicSections();
    }

    window.openLeaveModal = function(){
        resetLeaveForm();
        $('#leaveModal').modal('show');
    };
});
</script>
@endpush