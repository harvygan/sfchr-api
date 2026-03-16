@extends('layouts.app')

@section('title', 'Loan')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #loanSearch{
    width:280px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #loanpage .table-scroll{
    height:55vh;
  }

  #loanTable th,
  #loanTable td,
  #employeeTable th,
  #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #loanTable th,
  #loanTable td{
    font-size:.9rem;
  }

  .num{
    text-align:right;
    font-variant-numeric: tabular-nums;
  }

  #empResults{
    position:relative;
    z-index:2000;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="loanpage" role="tabpanel">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan</h5>
        <small class="text-muted">Loans auto-load when you change the filters.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <button class="btn btn-primary" type="button" onclick="openLoanModal(false)">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        <input type="text" id="loanSearch" class="form-control form-control-sm table-search" placeholder="Search...">
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Type of Deduction</label>
            <select id="loanDeduction" class="form-select"></select>
          </div>
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Date</label>
            <input type="date" id="loanDateFrom" class="form-control">
          </div>
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <input type="date" id="loanDateTo" class="form-control">
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="loanTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px;">No.</th>
                <th style="min-width:220px;">Name</th>
                <th style="width:140px;">Account #</th>
                <th class="num" style="width:120px;">Amount</th>
                <th class="num" style="width:120px;">No. of Month</th>
                <th style="width:120px;">Start Month</th>
                <th style="width:120px;">End Month</th>
                <th class="num" style="width:120px;">Rem. Months</th>
                <th style="width:140px;">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- LOAN MODAL -->
<div class="modal fade" id="loanModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="loanForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="m_id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-cash-coin me-2 text-primary"></i>
            <span id="loanModalTitle">Add Loan</span>
          </h5>
          <small class="text-muted">Fill in the loan information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Deduction</label>
            <select class="form-select" id="m_deduction" name="deduction_id" required></select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Name</label>
            <div class="input-group">
              <input type="text" class="form-control" id="m_emp_name" placeholder="Search employee..." autocomplete="off">
              <button class="btn btn-outline-primary" type="button" onclick="searchEmployee()">
                <i class="bi bi-search"></i>
              </button>
            </div>
            <input type="hidden" id="m_emp_id" name="emp_id">
            <div id="empResults" class="list-group mt-1" style="max-height:160px; overflow:auto; display:none;"></div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Status</label>
            <select class="form-select" id="m_status" name="status" required>
              <option value=""></option>
              <option value="1">New</option>
              <option value="2">Renew</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Account Number</label>
            <input type="text" class="form-control" id="m_account_no" name="account_no" placeholder="Optional">
          </div>

          <div class="col-md-6">
            <label class="form-label">Loan Amount</label>
            <input type="number" step="0.01" min="0" class="form-control" id="m_amount" name="amount" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">No. of Month</label>
            <input type="number" min="1" class="form-control" id="m_no_months" name="no_months" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Rem. Month</label>
            <input type="number" class="form-control" id="m_rem_months" disabled>
          </div>

          <div class="col-md-6">
            <label class="form-label">Date</label>
            <input type="date" class="form-control" id="m_loan_date" name="loan_date" required>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="loanSaveBtn">
          <i class="bi bi-save me-1"></i> Save Loan
        </button>
      </div>
    </form>
  </div>
</div>

<!-- EMPLOYEE MODAL -->
<div class="modal fade" id="empSearchModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee to assign loan</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="employeeFilterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="employeeFilterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input type="text"
                   id="employeeModalSearch"
                   class="form-control form-control-sm table-search"
                   placeholder="Search employee...">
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

<!-- EDIT LOAN MODAL -->
<div class="modal fade" id="editLoanModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="editLoanForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="e_id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-pencil-square me-2 text-warning"></i>
            Edit Loan
          </h5>
          <small class="text-muted">Update the loan information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Deduction</label>
            <select class="form-select" id="e_deduction" name="deduction_id" required></select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Name</label>
            <input type="text" class="form-control" id="e_emp_name" name="emp_name" disabled>
            <input type="hidden" id="e_emp_id" name="emp_id">
          </div>

          <div class="col-md-6">
            <label class="form-label">Status</label>
            <select class="form-select" id="e_status" name="status" required>
              <option value=""></option>
              <option value="1">New</option>
              <option value="2">Renew</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Account Number</label>
            <input type="text" class="form-control" id="e_account_no" name="account_no" placeholder="Optional">
          </div>

          <div class="col-md-6">
            <label class="form-label">Loan Amount</label>
            <input type="number" step="0.01" min="0" class="form-control" id="e_amount" name="amount" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">No. of Month</label>
            <input type="number" min="1" class="form-control" id="e_no_months" name="no_months" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Rem. Month</label>
            <input type="number" class="form-control" id="e_rem_months" disabled>
          </div>

          <div class="col-md-6">
            <label class="form-label">Date</label>
            <input type="date" class="form-control" id="e_loan_date" name="loan_date" required>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-warning px-4" id="editLoanSaveBtn">
          <i class="bi bi-save me-1"></i> Update Loan
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="deductionScheduleModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">

      <div class="modal-header">
        <h5 class="modal-title">
          <i class="bi bi-calendar-week text-primary me-2"></i>
          Deduction Schedule
        </h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">

        <input type="hidden" id="txtloanid">

        <div class="card mb-3">
          <div class="card-header fw-semibold">
            Loan Information
          </div>

          <div class="card-body">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Employee</label>
                <input type="text" id="txtschedname" class="form-control" readonly>
              </div>

              <div class="col-md-3">
                <label class="form-label">Loan Amount</label>
                <input type="text" id="txtschedloan" class="form-control text-end" readonly>
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header fw-semibold">
            Schedule Settings
          </div>

          <div class="card-body">
            <div class="row g-3">

              <div class="col-md-3">
                <label class="form-label">Deduction Period</label>
                <select id="selloanperiod" class="form-select" onchange="computemonth();">
                  <option value="3">Every Pay Day</option>
                  <option value="1">15th of Month</option>
                  <option value="2">30th of Month</option>
                </select>
              </div>

              <div class="col-md-3">
                <label class="form-label">No. of Months</label>
                <input type="number" class="form-control" id="txtcalculatedmonths" disabled>
              </div>

              <div class="col-md-3">
                <label class="form-label">Start Month</label>
                <input type="month"
                       class="form-control"
                       id="txtschedsdate"
                       onchange="computemonth();">
              </div>

              <div class="col-md-3">
                <label class="form-label">End Month</label>
                <input type="month"
                       class="form-control"
                       id="txtschededate"
                       readonly>
              </div>

            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header fw-semibold">
            Amortization
          </div>

          <div class="card-body">
            <div class="row g-3">
              <div class="col-md-3">
                <label class="form-label">Monthly Amortization</label>
                <input type="number"
                       class="form-control text-end"
                       id="txtdeductotal"
                       oninput="comamortization();">
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header fw-semibold">
            Deduction Summary
          </div>

          <div class="card-body d-flex justify-content-between">
            <div>
              <span class="text-muted">15th Deduction</span>
              <h5 class="mb-0 text-primary" id="lbl15thmonth">0</h5>
            </div>

            <div>
              <span class="text-muted">30th Deduction</span>
              <h5 class="mb-0 text-success" id="lbl30thmonth">0</h5>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Amortization Schedule</span>

            <button class="btn btn-warning btn-sm"
                    onclick="deleteLoanSchedule($('#txtloanid').val())">
              <i class="bi bi-trash"></i> Delete Schedule
            </button>
          </div>

          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover table-bordered mb-0" id="reclistamor">
                <thead class="table-light">
                  <tr>
                    <th style="width:70px">No.</th>
                    <th>Month</th>
                    <th class="text-center">15th</th>
                    <th class="text-center">30th</th>
                    <th style="width:120px"></th>
                  </tr>
                </thead>

                <tbody>
                  <tr>
                    <td colspan="5" class="text-center text-muted">
                      No schedule generated
                    </td>
                  </tr>
                </tbody>

              </table>
            </div>
          </div>
        </div>

      </div>

      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Close
        </button>

        <button class="btn btn-primary" onclick="savescheddeduction();">
          <i class="bi bi-save"></i> Save Schedule
        </button>
      </div>

    </div>
  </div>
</div>

<script>
let EMPLOYEE_MODAL_ROWS = [];

const loanDT = $('#loanTable').DataTable({
  deferRender:true,
  paging:true,
  searching:true,
  ordering:false,
  autoWidth:false,
  responsive:false,
  scrollX:true,
  dom:
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
  pageLength: 25
});

const employeeDT = $('#employeeTable').DataTable({
  processing:false,
  paging:true,
  searching:true,
  ordering:true,
  lengthChange:true,
  autoWidth:false,
  responsive:false,
  scrollX:false,
  dom:
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
  language:{
    emptyTable:'No employees found.'
  },
  columnDefs:[
    { targets:-1, orderable:false, searchable:false, className:'text-center' }
  ]
});

let loanTimer = null;
function loanAutoLoad(){ clearTimeout(loanTimer); loanTimer = setTimeout(loadLoans,150); }

$(document).ready(function(){
  $('#loanSearch').on('keyup', function(){ loanDT.search(this.value).draw(); });

  const today = new Date().toISOString().slice(0,10);
  $('#loanDateFrom').val(today);
  $('#loanDateTo').val(today);
  $('#m_loan_date').val(today);

  loadDeductionOptions();
  $('#loanDeduction, #loanDateFrom, #loanDateTo').on('change', loanAutoLoad);
  loadLoans();

  $('#m_no_months').on('input', function(){ $('#m_rem_months').val(this.value||0); });
  $('#e_no_months').on('input', function(){ $('#e_rem_months').val(this.value || 0); });

  $('#m_emp_name').on('keyup', function(e){
    if(e.key === 'Enter') return;
    const q = $(this).val().trim();
    if(q.length >= 2) searchEmployee();
    if(q.length === 0) $('#empResults').hide().empty();
  });

  $('#employeeModalSearch').on('keyup', function(){
    employeeDT.search(this.value).draw();
  });

  $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function(){
    renderEmployeeModalRows(EMPLOYEE_MODAL_ROWS);
  });

  $('#empSearchModal').on('shown.bs.modal', function () {
    employeeDT.columns.adjust().draw(false);
  });

  if($.fn.select2){
    const s2Base = { width:'resolve', dropdownAutoWidth:false };
    $('#employeeFilterBranch').select2({
      ...s2Base,
      placeholder:'All Branch',
      allowClear:true,
      dropdownParent: $('#empSearchModal')
    });

    $('#employeeFilterDepartment').select2({
      ...s2Base,
      placeholder:'All Department',
      allowClear:true,
      dropdownParent: $('#empSearchModal')
    });
  }
});

function filters(){ return {
  deduction_id: $('#loanDeduction').val(),
  date_from: $('#loanDateFrom').val(),
  date_to: $('#loanDateTo').val(),
}; }

function loadDeductionOptions(){
  ajaxRequest({
    method:'GET',
    url:"{{ route('transaction.loan.deductions') }}",
    successCallback:function(res){
      const list = res.data?.list || [];
      const optFilter = ['<option value="">All</option>'].concat(list.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`)).join('');
      $('#loanDeduction').html(optFilter);
      const optModal = list.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`).join('');
      $('#m_deduction').html(optModal);
    }
  });
}

function loadLoans() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.load') }}",
    data: filters(),
    successCallback: function(res) {
      const list = res.data?.list || [];
      const rows = list.map((r, idx) => [
        idx + 1,
        escapeHtml(r.name ?? ''),
        escapeHtml(r.account_no ?? ''),
        `<div class="num">${money(r.amount ?? 0)}</div>`,
        `<div class="num">${escapeHtml(r.no_months ?? 0)}</div>`,
        escapeHtml(r.start_month ?? ''),
        escapeHtml(r.end_month ?? ''),
        `<div class="num">${escapeHtml(r.rem_months ?? 0)}</div>`,
        `<div class="d-flex gap-1">
          <button class="btn btn-sm btn-primary" onclick="editLoan('${r.lid}')">Edit</button>
          <button class="btn btn-sm btn-warning" onclick="deductionSchedule('${r.lid}')">Deduction Schedule</button>
          <button class="btn btn-sm btn-danger" onclick="deleteLoan('${r.lid}')">Delete</button>
        </div>`
      ]);
      loanDT.clear().rows.add(rows).draw(false);
    },
    errorCallback: function() {
      Swal.fire('Error','Unable to load loans.','error');
    }
  });
}

function openLoanModal(isEdit=false){
  resetLoanModal();
  if(isEdit){
    $('#loanSaveBtn').off('click').on('click', updateLoan);
  } else {
    $('#loanSaveBtn').off('click').on('click', saveLoan);
  }
  new bootstrap.Modal(document.getElementById('loanModal')).show();
}

function resetLoanModal(){
  $('#loanForm')[0].reset();
  $('#m_id').val('');
  $('#m_emp_id').val('');
  $('#m_emp_name').val('');
  $('#empResults').hide().empty();
  $('#m_rem_months').val(0);
  $('#loanModalTitle').text('Add Loan');
}

function saveLoan(){
  const payload = {
    _token:"{{ csrf_token() }}",
    deduction_id:$('#m_deduction').val(),
    emp_id:$('#m_emp_id').val(),
    status:$('#m_status').val(),
    account_no:$('#m_account_no').val(),
    amount:$('#m_amount').val(),
    no_months:$('#m_no_months').val(),
    loan_date:$('#m_loan_date').val(),
  };
  if(!payload.emp_id){
    Swal.fire('Oops','Please select an employee name.','warning');
    return;
  }
  ajaxRequest({
    method:'POST',
    url:"{{ route('transaction.loan.store') }}",
    data:payload,
    successCallback:function(res){
      Swal.fire('Saved', res.message ?? 'Loan saved.','success');
      bootstrap.Modal.getInstance(document.getElementById('loanModal'))?.hide();
      loadLoans();
    },
    errorCallback:function(){
      Swal.fire('Error','Save failed.','error');
    }
  });
}

function searchEmployee() {
  const q = $('#m_emp_name').val().trim();
  const modalEl = document.getElementById('empSearchModal');
  bootstrap.Modal.getOrCreateInstance(modalEl).show();

  $('#employeeModalSearch').val(q);
  $('#employeeFilterBranch').val('').trigger('change.select2');
  $('#employeeFilterDepartment').val('').trigger('change.select2');

  ajaxRequest({
    method:'GET',
    url:"{{ route('transaction.loan.employees') }}",
    data:{ q },
    successCallback:function(res){
      const list = res.data?.list || [];
      EMPLOYEE_MODAL_ROWS = list;
      hydrateEmployeeFilters(list);
      renderEmployeeModalRows(list);
      employeeDT.search(q).draw();
    },
    errorCallback:function(){
      EMPLOYEE_MODAL_ROWS = [];
      renderEmployeeModalRows([]);
    }
  });
}

function hydrateEmployeeFilters(rows){
  const currentBranch = $('#employeeFilterBranch').val();
  const currentDept = $('#employeeFilterDepartment').val();

  $('#employeeFilterBranch').find('option:not(:first)').remove();
  $('#employeeFilterDepartment').find('option:not(:first)').remove();

  const seenBranches = new Set();
  const seenDepts = new Set();

  rows.forEach(r => {
    const branchId = String(r.branch_id ?? r.branchId ?? '');
    const branchName = r.branch ?? r.branch_name ?? '';
    if(branchId && branchName && !seenBranches.has(branchId)){
      seenBranches.add(branchId);
      $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
    }

    const deptId = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');
    const deptName = r.department ?? r.department_name ?? '';
    if(deptId && deptName && !seenDepts.has(deptId)){
      seenDepts.add(deptId);
      $('#employeeFilterDepartment').append(new Option(deptName, deptId, false, false));
    }
  });

  if(currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length){
    $('#employeeFilterBranch').val(currentBranch);
  } else {
    $('#employeeFilterBranch').val('');
  }

  if(currentDept && $('#employeeFilterDepartment option[value="' + currentDept + '"]').length){
    $('#employeeFilterDepartment').val(currentDept);
  } else {
    $('#employeeFilterDepartment').val('');
  }

  $('#employeeFilterBranch').trigger('change.select2');
  $('#employeeFilterDepartment').trigger('change.select2');
}

function renderEmployeeModalRows(rows){
  const branchId = $('#employeeFilterBranch').val();
  const deptId = $('#employeeFilterDepartment').val();

  const filtered = rows.filter(r => {
    const rowBranch = String(r.branch_id ?? r.branchId ?? '');
    const rowDept = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');

    if(branchId && rowBranch !== String(branchId)) return false;
    if(deptId && rowDept !== String(deptId)) return false;

    return true;
  });

  employeeDT.clear();

  filtered.forEach((e, idx) => {
    employeeDT.row.add([
      idx + 1,
      e.emp_id_no ?? e.code ?? e.emp_code ?? e.id_number ?? 'none',
      e.name ?? '',
      e.designation ?? '',
      e.department ?? e.department_name ?? '',
      e.branch ?? e.branch_name ?? '',
      `<button type="button"
              class="btn btn-sm btn-outline-primary fw-semibold"
               data-pick="1"
               data-id="${e.id ?? ''}"
               data-name="${escapeHtml(e.name ?? '')}">
          Select
       </button>`
    ]);
  });

  employeeDT.draw();
}

$('#employeeTable tbody').on('click', 'button[data-pick="1"]', function(){
  const id = $(this).data('id');
  const name = $(this).data('name');
  pickEmployee(id, name);
});

function editLoan(lid) {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.get') }}",
    data: { id: lid },
    successCallback: function(res) {
      const loan = res.data?.[0];
      if (!loan) return;

      $('#e_id').val(loan.lid);
      $('#e_deduction').html($('#m_deduction').html()).val(loan.deduction_id);
      $('#e_emp_id').val(loan.em_id);
      $('#e_emp_name').val(loan.name);
      $('#e_account_no').val(loan.account_no);
      $('#e_amount').val(loan.amount);
      $('#e_no_months').val(loan.no_months);
      $('#e_rem_months').val(loan.rem_months);
      $('#e_status').val(loan.status);
      $('#e_loan_date').val(loan.loan_date);

      new bootstrap.Modal(document.getElementById('editLoanModal')).show();
      $('#editLoanSaveBtn').off('click').on('click', updateLoan);
    },
    errorCallback: function() {
      Swal.fire('Error', 'Failed to fetch loan data.', 'error');
    }
  });
}

function updateLoan() {
  const payload = {
    _token: "{{ csrf_token() }}",
    id: $('#e_id').val(),
    deduction_id: $('#e_deduction').val(),
    emp_id: $('#e_emp_id').val(),
    status: $('#e_status').val(),
    account_no: $('#e_account_no').val(),
    amount: $('#e_amount').val(),
    no_months: $('#e_no_months').val(),
    loan_date: $('#e_loan_date').val(),
  };

  if (!payload.id) {
    Swal.fire('Oops', 'No loan selected.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: "{{ route('transaction.loan.update') }}",
    data: payload,
    successCallback: function(res) {
      Swal.fire('Updated', res.message ?? 'Loan updated.', 'success');
      bootstrap.Modal.getInstance(document.getElementById('editLoanModal'))?.hide();
      loadLoans();
    },
    errorCallback: function() {
      Swal.fire('Error', 'Update failed.', 'error');
    }
  });
}

$('#e_no_months').on('input', function() {
  $('#e_rem_months').val(this.value || 0);
});

function deductionSchedule(loan_id) {
  $('#txtloanid').val(loan_id);

  const modal = new bootstrap.Modal(document.getElementById('deductionScheduleModal'));
  modal.show();

  $('#reclistamor tbody').html(`
    <tr>
      <td colspan="5" class="text-center text-muted">Loading...</td>
    </tr>
  `);

  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.schedule.load') }}",
    data: { loan_id: loan_id },

    successCallback: function(res) {
      const loan = res.data.loan;
      const schedule = res.data.schedule || [];

      $('#txtschedname').val(loan.name);
      $('#txtschedloan').val(money(loan.amount));
      $('#txtnomonthsched').val(loan.no_months);
      $('#txtdeductotal').val(loan.monthly_amortization || 0);

      let startMonth = loan.start_month;
      if (startMonth && startMonth.length > 7) startMonth = startMonth.slice(0, 7);
      $('#txtschedsdate').val(startMonth || '');

      $('#txtschededate').val(loan.end_month || '');
      $('#lbl15thmonth').text(money(loan.total_15 ?? 0));
      $('#lbl30thmonth').text(money(loan.total_30 ?? 0));

      $('#selloanperiod').val(loan.lperiod || 3);
      $('#txtcalculatedmonths').val(loan.no_months || 0);

      if (schedule.length === 0) {
        $('#reclistamor tbody').html(`
          <tr>
            <td colspan="5" class="text-center text-muted">
              No schedule generated
            </td>
          </tr>
        `);
        return;
      }

      let rows = schedule.map((r, idx) => `
        <tr>
          <td>${idx + 1}</td>
          <td>${escapeHtml(r.month)}</td>
          <td class="text-end">${money(r.deduction_15)}</td>
          <td class="text-end">${money(r.deduction_30)}</td>
        </tr>
      `).join('');

      $('#reclistamor tbody').html(rows);
    },

    errorCallback: function() {
      Swal.fire('Error', 'Unable to load schedule.', 'error');
    }
  });
}

function computeMonths(loanAmount, monthlyAmort, period) {
  if(!loanAmount || !monthlyAmort) return 0;

  let effectiveAmort = monthlyAmort;
  if(period == 3) effectiveAmort = monthlyAmort * 2;

  return Math.ceil(loanAmount / effectiveAmort);
}

$('#txtschedloan, #txtdeductotal, #selloanperiod, #txtschedsdate').on('input change', updateSchedule);

function updateSchedule() {
  const loanAmount = parseFloat($('#txtschedloan').val().replace(/,/g,'')) || 0;
  const startMonth = $('#txtschedsdate').val();
  const period = parseInt($('#selloanperiod').val()) || 3;
  const monthlyAmort = parseFloat($('#txtdeductotal').val()) || 0;
  if(!loanAmount || !startMonth || !monthlyAmort) return;

  const monthsNeeded = computeMonths(loanAmount, monthlyAmort, period);
  $('#txtcalculatedmonths').val(monthsNeeded);

  const schedule = [];
  let totalDeducted = 0;
  let monthDate = new Date(startMonth + "-01");

  for(let i=0;i<monthsNeeded;i++){
    const monthStr = monthDate.toISOString().slice(0,7);
    let deduct15 = 0, deduct30 = 0;

    if(period == 1) deduct15 = Math.min(monthlyAmort, loanAmount - totalDeducted);
    else if(period == 2) deduct30 = Math.min(monthlyAmort, loanAmount - totalDeducted);
    else if(period == 3){
      const remaining = loanAmount - totalDeducted;
      deduct15 = deduct30 = Math.min(monthlyAmort, remaining / 2);
    }

    totalDeducted += deduct15 + deduct30;
    schedule.push({ month: monthStr, deduction_15: deduct15, deduction_30: deduct30 });
    monthDate.setMonth(monthDate.getMonth()+1);
  }

  renderSchedule(schedule);

  $('#m_rem_months').val(monthsNeeded);
  $('#e_rem_months').val(monthsNeeded);
}

$('#txtschedsdate, #txtcalculatedmonths, #selloanperiod').on('input change', function(){
  computeMonths();
});

function computeMonths(loanAmount, monthlyAmort, period) {
  if(!loanAmount || !monthlyAmort) return 0;
  return Math.ceil(loanAmount / monthlyAmort);
}

function comamortization(){
  const period = $('#selloanperiod').val();
  const months = parseInt($('#txtnomonthsched').val()) || 0;
  const amort = parseFloat($('#txtdeductotal').val()) || 0;

  let total15 = 0;
  let total30 = 0;

  if(period == 1){
    total15 = amort * months;
  }
  else if(period == 2){
    total30 = amort * months;
  }
  else if(period == 3){
    total15 = amort * months;
    total30 = amort * months;
  }

  $('#lbl15thmonth').text(money(total15));
  $('#lbl30thmonth').text(money(total30));
}

function savescheddeduction(){
  const payload = {
    _token: "{{ csrf_token() }}",
    loan_id: $('#txtloanid').val(),
    period: $('#selloanperiod').val(),
    months: parseInt($('#txtcalculatedmonths').val()) || 0,
    start_month: $('#txtschedsdate').val(),
    end_month: $('#txtschededate').val(),
    amortization: $('#txtdeductotal').val()
  };

  ajaxRequest({
    method: 'POST',
    url: "{{ route('transaction.loan.schedule.save') }}",
    data: payload,
    successCallback: function(res){
      Swal.fire('Saved', res.message ?? 'Schedule saved', 'success');
      bootstrap.Modal.getInstance(document.getElementById('deductionScheduleModal'))?.hide();
      deductionSchedule(payload.loan_id);
    },
    errorCallback: function(){
      Swal.fire('Error','Unable to save schedule','error');
    }
  });
}

function deleteLoanSchedule(loan_id){
  Swal.fire({
    title:'Delete entire schedule?',
    text:'This will remove all deductions for this loan.',
    icon:'warning',
    showCancelButton:true,
    confirmButtonText:'Yes, delete all'
  }).then((result)=>{
    if(result.isConfirmed){
      ajaxRequest({
        method:'POST',
        url:"{{ route('transaction.loan.schedule.delete') }}",
        data:{
          _token:"{{ csrf_token() }}",
          loan_id:loan_id
        },
        successCallback:function(){
          Swal.fire('Deleted','All schedule rows removed.','success');
          deductionSchedule(loan_id);
        },
        errorCallback:function(){
          Swal.fire('Error','Unable to delete schedule','error');
        }
      });
    }
  });
}

function deleteLoan(id){
  Swal.fire({
    title:'Are you sure?', text:"This will delete the loan record!", icon:'warning',
    showCancelButton:true, confirmButtonText:'Yes, delete it!'
  }).then((result)=>{
    if(result.isConfirmed){
      ajaxRequest({
        method:'POST',
        url:"{{ route('transaction.loan.delete') }}",
        data:{ _token:"{{ csrf_token() }}", id },
        successCallback:function(res){
          Swal.fire('Deleted', res.message ?? 'Loan deleted.','success');
          loadLoans();
        },
        errorCallback:function(){
          Swal.fire('Error','Delete failed.','error');
        }
      });
    }
  });
}

function pickEmployee(id,name){
  $('#m_emp_id').val(id);
  $('#m_emp_name').val($('<div>').html(name).text());
  bootstrap.Modal.getInstance(document.getElementById('empSearchModal'))?.hide();
  $('#empResults').hide().empty();
}

function money(n){
  const x = parseFloat(n ?? 0);
  return x.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
}

function escapeHtml(str){
  return String(str ?? '')
    .replaceAll('&','&amp;')
    .replaceAll('<','&lt;')
    .replaceAll('>','&gt;')
    .replaceAll('"','&quot;')
    .replaceAll("'","&#039;");
}
</script>
@endsection