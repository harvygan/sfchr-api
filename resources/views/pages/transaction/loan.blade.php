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

  #loanTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #loanTable th, #loanTable td,
  #employeeTable th, #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .loan-filter-wrap{
    max-width:100%;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .table-action{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }

  .sched-modal .modal-dialog{
    max-width:980px;
    width:calc(100% - 1rem);
    margin:.5rem auto;
  }

  .sched-modal .modal-content{
    border:0;
    border-radius:18px;
    overflow:hidden;
    box-shadow:0 24px 80px rgba(15,23,42,.18);
  }

  .sched-modal .modal-header{
    border-bottom:1px solid rgba(15,23,42,.08);
    padding:16px 22px;
  }

  .sched-modal .modal-title{
    font-weight:700;
    display:flex;
    align-items:center;
    gap:10px;
  }

  .sched-toolbar{
    padding:18px 20px 12px;
    background:#fff;
  }

  .sched-grid{
    display:grid;
    grid-template-columns:1.2fr .75fr .75fr .9fr;
    gap:12px 14px;
  }

  .sched-field label{
    display:block;
    font-size:.84rem;
    font-weight:600;
    color:#475569;
    margin-bottom:6px;
  }

  .sched-field .form-control,
  .sched-field .form-select{
    height:40px;
  }

  .sched-inline-summary{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:14px;
    margin-top:14px;
  }

  .sched-inline-card{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:14px;
    padding:12px 14px;
  }

  .sched-inline-card .label{
    font-size:.84rem;
    color:#64748b;
    margin-bottom:2px;
  }

  .sched-inline-card .value{
    font-size:1.2rem;
    font-weight:700;
    line-height:1.2;
  }

  .sched-inline-card.primary .value{
    color:#2563eb;
  }

  .sched-inline-card.success .value{
    color:#16a34a;
  }

  .sched-table-wrap{
    padding:0 20px 18px;
    background:#fff;
  }

  .sched-table-card{
    border:1px solid rgba(15,23,42,.08);
    border-radius:16px;
    overflow:hidden;
    background:#fff;
  }

  .sched-table-scroll{
    max-height:420px;
    overflow:auto;
  }

  .sched-table-card table{
    margin-bottom:0;
  }

  .sched-table-card thead th{
    position:sticky;
    top:0;
    z-index:2;
    background:#f8fafc;
  }

  .sched-table-card th,
  .sched-table-card td{
    vertical-align:middle;
    white-space:nowrap;
  }

  .sched-table-card thead th:last-child,
  .sched-table-card tbody td:last-child{
    text-align:center;
  }

  .sched-modal .modal-footer{
    border-top:1px solid rgba(15,23,42,.08);
    padding:14px 20px;
    background:#fff;
  }

  .rem-neg{
    color:#dc2626;
    font-weight:700;
  }

  @media (max-width: 992px){
    .loan-filter-wrap{
      max-width:100%;
    }
  }

  @media (max-width: 991.98px){
    .sched-grid{
      grid-template-columns:1fr 1fr;
    }

    .sched-table-scroll{
      max-height:360px;
    }
  }

  @media (max-width: 767.98px){
    .sched-modal .modal-dialog{
      width:calc(100% - .5rem);
      margin:.25rem auto;
    }

    .sched-modal .modal-header,
    .sched-toolbar,
    .sched-table-wrap,
    .sched-modal .modal-footer{
      padding-left:12px;
      padding-right:12px;
    }

    .sched-table-card{
      border-radius:12px;
    }

    .sched-table-scroll{
      max-height:300px;
    }
  }

  @media (max-width: 575.98px){
    .sched-grid,
    .sched-inline-summary{
      grid-template-columns:1fr;
    }

    #loanSearch,
    #employeeModalSearch{
      width:100%;
    }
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

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input
          type="text"
          id="loanSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >

        @can('transother loan add')
        <button class="btn btn-primary btn-sm px-3 fw-semibold" type="button" onclick="openLoanModal(false)">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-6 col-md-12 loan-filter-wrap">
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
                <th style="width:140px;" class="text-center">Action</th>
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
            <label class="form-label fw-semibold mb-1">Employee Name</label>
            <div class="input-group">
              <input type="hidden" id="m_emp_id" name="emp_id">
              <input
                type="text"
                class="form-control"
                id="m_emp_name"
                placeholder="Select an employee..."
                readonly
              >
              <button
                type="button"
                class="btn btn-outline-primary"
                id="btnPickEmployee"
              >
                <i class="bi bi-search"></i> Pick
              </button>
            </div>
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

<!-- EMPLOYEE PICKER MODAL -->
<div class="modal fade" id="employeeModal" tabindex="-1">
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

<!-- DEDUCTION SCHEDULE MODAL -->
<div class="modal fade sched-modal" id="deductionScheduleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">

      <div class="modal-header">
        <h5 class="modal-title">
          <i class="bi bi-calendar-week text-primary"></i>
          Deduction Schedule
        </h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="sched-toolbar">
        <input type="hidden" id="txtloanid">

        <div class="sched-grid">
          <div class="sched-field">
            <label>Employee</label>
            <input type="text" id="txtschedname" class="form-control" readonly>
          </div>

          <div class="sched-field">
            <label>Loan Amount</label>
            <input type="text" id="txtschedloan" class="form-control text-end" readonly>
          </div>

          <div class="sched-field">
            <label>Deduction Period</label>
            <select id="selloanperiod" class="form-select" onchange="computemonth();">
              <option value="3">Every Pay Day</option>
              <option value="1">15th of Month</option>
              <option value="2">30th of Month</option>
            </select>
          </div>

          <div class="sched-field">
            <label>Monthly Amortization</label>
            <input type="number" class="form-control text-end" id="txtdeductotal" oninput="computemonth();">
          </div>

          <div class="sched-field">
            <label>No. of Months</label>
            <input type="number" class="form-control" id="txtcalculatedmonths" readonly>
          </div>

          <div class="sched-field">
            <label>Start Month</label>
            <input type="month" class="form-control" id="txtschedsdate" onchange="computemonth();">
          </div>

          <div class="sched-field">
            <label>End Month</label>
            <input type="month" class="form-control" id="txtschededate" readonly>
          </div>
        </div>

        <div class="sched-inline-summary">
          <div class="sched-inline-card primary">
            <div class="label">15th Deduction</div>
            <div class="value" id="lbl15thmonth">0.00</div>
          </div>

          <div class="sched-inline-card success">
            <div class="label">30th Deduction</div>
            <div class="value" id="lbl30thmonth">0.00</div>
          </div>
        </div>
      </div>

      <div class="sched-table-wrap">
        <div class="sched-table-card">
          <div class="sched-table-scroll">
            <table class="table table-hover table-bordered mb-0" id="reclistamor">
              <thead class="table-light">
                <tr>
                  <th style="width:70px">No.</th>
                  <th>Month</th>
                  <th class="text-center">15th</th>
                  <th class="text-center">30th</th>
                  <th style="width:140px" class="text-center">
                    @can('transother loan upd')
                    <button class="btn btn-warning btn-sm" type="button" onclick="deleteLoanSchedule($('#txtloanid').val())">
                      <i class="bi bi-trash"></i> Delete All
                    </button>
                    @else
                    Delete All
                    @endcan
                  </th>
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

      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Close
        </button>

        @can('transother loan upd')
        <button class="btn btn-primary" type="button" onclick="savescheddeduction();">
          <i class="bi bi-save"></i> Save Schedule
        </button>
        @endcan
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
let EMPLOYEE_MODAL_ROWS = [];

const loanDT = $('#loanTable').DataTable({
  deferRender: true,
  paging: true,
  searching: true,
  ordering: false,
  autoWidth: false,
  responsive: false,
  scrollX: true,
  dom:
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
  pageLength: 25,
  language: {
    emptyTable: 'No loan records found.'
  }
});

const employeeDT = $('#employeeTable').DataTable({
  processing: true,
  paging: true,
  searching: true,
  ordering: true,
  lengthChange: true,
  autoWidth: false,
  responsive: false,
  scrollX: false,
  dom:
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
  language: {
    emptyTable: 'No employees found.'
  },
  columnDefs: [
    { targets: -1, orderable: false, searchable: false, className: 'text-center' }
  ]
});

let loanTimer = null;

function loanAutoLoad() {
  clearTimeout(loanTimer);
  loanTimer = setTimeout(function () {
    loadLoans();
  }, 150);
}

function initLoanSelect2() {
  if (!$.fn.select2) return;

  const s2Base = { width: 'resolve', dropdownAutoWidth: false };

  if (!$('#loanDeduction').hasClass('select2-hidden-accessible')) {
    $('#loanDeduction').select2({
      ...s2Base,
      placeholder: 'All',
      allowClear: true
    });
  }

  if (!$('#m_deduction').hasClass('select2-hidden-accessible')) {
    $('#m_deduction').select2({
      ...s2Base,
      dropdownParent: $('#loanModal')
    });
  }

  if (!$('#m_status').hasClass('select2-hidden-accessible')) {
    $('#m_status').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity,
      dropdownParent: $('#loanModal')
    });
  }

  if (!$('#e_deduction').hasClass('select2-hidden-accessible')) {
    $('#e_deduction').select2({
      ...s2Base,
      dropdownParent: $('#editLoanModal')
    });
  }

  if (!$('#e_status').hasClass('select2-hidden-accessible')) {
    $('#e_status').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity,
      dropdownParent: $('#editLoanModal')
    });
  }

  if (!$('#employeeFilterBranch').hasClass('select2-hidden-accessible')) {
    $('#employeeFilterBranch').select2({
      ...s2Base,
      placeholder: 'All Branch',
      allowClear: true,
      dropdownParent: $('#employeeModal')
    });
  }

  if (!$('#employeeFilterDepartment').hasClass('select2-hidden-accessible')) {
    $('#employeeFilterDepartment').select2({
      ...s2Base,
      placeholder: 'All Department',
      allowClear: true,
      dropdownParent: $('#employeeModal')
    });
  }
}

function filters() {
  return {
    deduction_id: $('#loanDeduction').val(),
    date_from: $('#loanDateFrom').val(),
    date_to: $('#loanDateTo').val()
  };
}

function money(n) {
  const x = parseFloat(n ?? 0);
  return x.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(str) {
  return String(str ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

function escapeJs(str) {
  return String(str ?? '')
    .replaceAll('\\', '\\\\')
    .replaceAll("'", "\\'");
}

function handleAjaxValidation(xhr, fallbackMessage) {
  if (xhr?.status === 422) {
    let msg = '';
    Object.values(xhr.responseJSON?.errors || {}).forEach(function (arr) {
      msg += (arr?.[0] || '') + '<br>';
    });

    Swal.fire('Validation Error', msg || fallbackMessage, 'error');
    return;
  }

  Swal.fire('Error', xhr?.responseJSON?.message ?? fallbackMessage, 'error');
}

function loadDeductionOptions() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.deductions') }}",
    successCallback: function (res) {
      const list = res.data?.list || [];
      const optFilter = ['<option value="">All</option>']
        .concat(list.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`))
        .join('');

      $('#loanDeduction').html(optFilter).trigger('change.select2');

      const optModal = ['<option value=""></option>']
        .concat(list.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`))
        .join('');

      $('#m_deduction').html(optModal).trigger('change.select2');
      $('#e_deduction').html(optModal).trigger('change.select2');
    },
    errorCallback: function () {
      Swal.fire('Error', 'Failed to load deductions.', 'error');
    }
  });
}

function loadLoans() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.load') }}",
    data: filters(),
    successCallback: function (res) {
      const list = res.data?.list || [];
      const rows = list.map((r, idx) => {
        const remMonths = Number(r.rem_months ?? 0);
        const remHtml = remMonths < 0
          ? `<div class="num rem-neg">${escapeHtml(remMonths)}</div>`
          : `<div class="num">${escapeHtml(remMonths)}</div>`;

        const actions = `
          <div class="d-inline-flex gap-1">
            @can('transother loan upd')
            <button class="btn btn-sm btn-outline-success table-action" type="button" title="Edit" onclick="editLoan('${r.lid}')">
              <i class="fas fa-edit"></i>
            </button>
            <button class="btn btn-sm btn-outline-warning table-action" type="button" title="Deduction Schedule" onclick="deductionSchedule('${r.lid}')">
              <i class="fas fa-calendar-week"></i>
            </button>
            @endcan

            @can('transother loan del')
            <button class="btn btn-sm btn-outline-danger table-action" type="button" title="Delete" onclick="deleteLoan('${r.lid}')">
              <i class="fas fa-trash"></i>
            </button>
            @endcan

            @cannot('transother loan upd')
              @cannot('transother loan del')
              <span class="text-muted small">No Access</span>
              @endcannot
            @endcannot
          </div>
        `;

        return [
          idx + 1,
          escapeHtml(r.name ?? ''),
          escapeHtml(r.account_no ?? ''),
          `<div class="num">${money(r.amount ?? 0)}</div>`,
          `<div class="num">${escapeHtml(r.no_months ?? 0)}</div>`,
          escapeHtml(r.start_month ?? ''),
          escapeHtml(r.end_month ?? ''),
          remHtml,
          actions
        ];
      });

      loanDT.clear().rows.add(rows).draw(false);
    },
    errorCallback: function () {
      loanDT.clear().draw(false);
      Swal.fire('Error', 'Unable to load loans.', 'error');
    }
  });
}

function loadEmployees() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.employees') }}",
    data: {
      q: $('#employeeModalSearch').val(),
      branch_id: $('#employeeFilterBranch').val(),
      department_id: $('#employeeFilterDepartment').val()
    },
    successCallback: function (res) {
      const list = res.data?.list || [];
      EMPLOYEE_MODAL_ROWS = list;
      hydrateEmployeeFilters();
      renderEmployeeModalRows(list);
      employeeDT.search($('#employeeModalSearch').val()).draw();
    },
    errorCallback: function () {
      EMPLOYEE_MODAL_ROWS = [];
      renderEmployeeModalRows([]);
      Swal.fire('Error', 'Failed to load employee list.', 'error');
    }
  });
}

function hydrateEmployeeFilters() {
  const currentBranch = $('#employeeFilterBranch').val();
  const currentDept = $('#employeeFilterDepartment').val();

  const branchMap = new Map();
  const deptMap = new Map();

  EMPLOYEE_MODAL_ROWS.forEach(r => {
    const branchId = String(r.branch_id ?? '');
    const branchName = r.branch ?? '';
    if (branchId && branchName) {
      branchMap.set(branchId, branchName);
    }

    const deptId = String(r.department_id ?? '');
    const deptName = r.department ?? '';
    if (deptId && deptName) {
      deptMap.set(deptId, deptName);
    }
  });

  $('#employeeFilterBranch').find('option:not(:first)').remove();
  $('#employeeFilterDepartment').find('option:not(:first)').remove();

  Array.from(branchMap.entries()).sort((a, b) => a[1].localeCompare(b[1])).forEach(([id, name]) => {
    $('#employeeFilterBranch').append(new Option(name, id, false, false));
  });

  Array.from(deptMap.entries()).sort((a, b) => a[1].localeCompare(b[1])).forEach(([id, name]) => {
    $('#employeeFilterDepartment').append(new Option(name, id, false, false));
  });

  if (currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length) {
    $('#employeeFilterBranch').val(currentBranch);
  } else {
    $('#employeeFilterBranch').val('');
  }

  if (currentDept && $('#employeeFilterDepartment option[value="' + currentDept + '"]').length) {
    $('#employeeFilterDepartment').val(currentDept);
  } else {
    $('#employeeFilterDepartment').val('');
  }

  $('#employeeFilterBranch').trigger('change.select2');
  $('#employeeFilterDepartment').trigger('change.select2');
}

function renderEmployeeModalRows(rows) {
  employeeDT.clear();

  rows.forEach((e, idx) => {
    employeeDT.row.add([
      idx + 1,
      e.emp_id_no ?? 'none',
      escapeHtml(e.name ?? ''),
      escapeHtml(e.designation ?? ''),
      escapeHtml(e.department ?? ''),
      escapeHtml(e.branch ?? ''),
      `<button
        type="button"
        class="btn btn-sm btn-outline-primary fw-semibold"
        data-pick="1"
        data-id="${e.id ?? ''}"
        data-name="${escapeHtml(e.name ?? '')}">
        Select
      </button>`
    ]);
  });

  employeeDT.draw(false);
  employeeDT.columns.adjust().draw(false);
}

function openLoanModal(isEdit = false) {
  resetLoanModal();
  initLoanSelect2();

  $('#loanSaveBtn')
    .html(isEdit
      ? '<i class="bi bi-save me-1"></i> Update Loan'
      : '<i class="bi bi-save me-1"></i> Save Loan')
    .off('click')
    .on('click', isEdit ? updateLoan : saveLoan);

  bootstrap.Modal.getOrCreateInstance(document.getElementById('loanModal')).show();
}

function resetLoanModal() {
  $('#loanForm')[0].reset();
  $('#m_id').val('');
  $('#m_emp_id').val('');
  $('#m_emp_name').val('');
  $('#m_account_no').val('');
  $('#m_amount').val('');
  $('#m_no_months').val('');
  $('#m_rem_months').val(0);
  $('#m_loan_date').val(new Date().toISOString().slice(0, 10));
  $('#loanModalTitle').text('Add Loan');

  $('#m_deduction').val('').trigger('change.select2');
  $('#m_status').val('').trigger('change.select2');
}

function saveLoan() {
  const payload = {
    _token: "{{ csrf_token() }}",
    deduction_id: $('#m_deduction').val(),
    emp_id: $('#m_emp_id').val(),
    status: $('#m_status').val(),
    account_no: $('#m_account_no').val(),
    amount: $('#m_amount').val(),
    no_months: $('#m_no_months').val(),
    loan_date: $('#m_loan_date').val()
  };

  if (!payload.emp_id) {
    Swal.fire('Oops', 'Please select an employee name.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: "{{ route('transaction.loan.store') }}",
    data: payload,
    successCallback: function (res) {
      Swal.fire('Saved', res.message ?? 'Loan saved.', 'success');
      bootstrap.Modal.getInstance(document.getElementById('loanModal'))?.hide();
      loadLoans();
    },
    errorCallback: function (xhr) {
      handleAjaxValidation(xhr, 'Save failed.');
    }
  });
}

function editLoan(lid) {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.get') }}",
    data: { id: lid },
    successCallback: function (res) {
      const loan = res.data?.[0];
      if (!loan) {
        Swal.fire('Error', 'Loan record not found.', 'error');
        return;
      }

      initLoanSelect2();

      $('#e_id').val(loan.lid);
      $('#e_deduction').val(String(loan.deduction_id ?? '')).trigger('change.select2');
      $('#e_emp_id').val(loan.em_id);
      $('#e_emp_name').val(loan.name ?? '');
      $('#e_account_no').val(loan.account_no ?? '');
      $('#e_amount').val(loan.amount ?? '');
      $('#e_no_months').val(loan.no_months ?? '');
      $('#e_rem_months').val(loan.rem_months ?? 0);
      $('#e_status').val(String(loan.status ?? '')).trigger('change.select2');
      $('#e_loan_date').val(loan.loan_date ?? '');

      bootstrap.Modal.getOrCreateInstance(document.getElementById('editLoanModal')).show();
      $('#editLoanSaveBtn').off('click').on('click', updateLoan);
    },
    errorCallback: function (xhr) {
      handleAjaxValidation(xhr, 'Failed to fetch loan data.');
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
    loan_date: $('#e_loan_date').val()
  };

  if (!payload.id) {
    Swal.fire('Oops', 'No loan selected.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: "{{ route('transaction.loan.update') }}",
    data: payload,
    successCallback: function (res) {
      Swal.fire('Updated', res.message ?? 'Loan updated.', 'success');
      bootstrap.Modal.getInstance(document.getElementById('editLoanModal'))?.hide();
      loadLoans();
    },
    errorCallback: function (xhr) {
      handleAjaxValidation(xhr, 'Update failed.');
    }
  });
}

function deductionSchedule(loan_id) {
  $('#txtloanid').val(loan_id);

  bootstrap.Modal.getOrCreateInstance(document.getElementById('deductionScheduleModal')).show();

  $('#reclistamor tbody').html(`
    <tr>
      <td colspan="5" class="text-center text-muted">Loading...</td>
    </tr>
  `);

  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.schedule.load') }}",
    data: { loan_id: loan_id },
    successCallback: function (res) {
      const loan = res.data?.loan;
      const schedule = res.data?.schedule || [];

      if (!loan) {
        renderSchedule([]);
        return;
      }

      $('#txtschedname').val(loan.name ?? '');
      $('#txtschedloan').val(money(loan.amount ?? 0));
      $('#txtdeductotal').val(loan.monthly_amortization ?? 0);
      $('#txtschedsdate').val(loan.start_month ?? '');
      $('#txtschededate').val(loan.end_month ?? '');
      $('#lbl15thmonth').text(money(loan.total_15 ?? 0));
      $('#lbl30thmonth').text(money(loan.total_30 ?? 0));
      $('#selloanperiod').val(String(loan.lperiod ?? 3));
      $('#txtcalculatedmonths').val(loan.no_months ?? 0);

      renderSchedule(schedule);
    },
    errorCallback: function (xhr) {
      handleAjaxValidation(xhr, 'Unable to load schedule.');
    }
  });
}

function computemonth() {
  const loanAmount = parseFloat(String($('#txtschedloan').val()).replace(/,/g, '')) || 0;
  const monthlyAmort = parseFloat($('#txtdeductotal').val()) || 0;
  const period = parseInt($('#selloanperiod').val(), 10) || 3;
  const startMonth = $('#txtschedsdate').val();

  if (!loanAmount || !monthlyAmort || !startMonth) {
    $('#txtcalculatedmonths').val('');
    $('#txtschededate').val('');
    $('#lbl15thmonth').text(money(0));
    $('#lbl30thmonth').text(money(0));
    renderSchedule([]);
    return;
  }

  const months = Math.ceil(loanAmount / monthlyAmort);
  $('#txtcalculatedmonths').val(months);

  const [startYear, startMonthNum] = startMonth.split('-').map(Number);
  const endDate = new Date(startYear, startMonthNum - 1 + (months - 1), 1);
  const endYear = endDate.getFullYear();
  const endMonthNum = String(endDate.getMonth() + 1).padStart(2, '0');
  $('#txtschededate').val(`${endYear}-${endMonthNum}`);

  let total15 = 0;
  let total30 = 0;
  const rows = [];

  for (let i = 0; i < months; i++) {
    const d = new Date(startYear, startMonthNum - 1 + i, 1);
    const month = String(d.getMonth() + 1).padStart(2, '0') + '/' + d.getFullYear();

    let deduct15 = 0;
    let deduct30 = 0;

    if (period === 1) {
      deduct15 = monthlyAmort;
      total15 += deduct15;
    } else if (period === 2) {
      deduct30 = monthlyAmort;
      total30 += deduct30;
    } else {
      deduct15 = Number((monthlyAmort / 2).toFixed(2));
      deduct30 = Number((monthlyAmort - deduct15).toFixed(2));
      total15 += deduct15;
      total30 += deduct30;
    }

    rows.push({
      month,
      deduction_15: deduct15,
      deduction_30: deduct30
    });
  }

  $('#lbl15thmonth').text(money(total15));
  $('#lbl30thmonth').text(money(total30));
  renderSchedule(rows);
}

function renderSchedule(schedule) {
  if (!schedule.length) {
    $('#reclistamor tbody').html(`
      <tr>
        <td colspan="5" class="text-center text-muted">No schedule generated</td>
      </tr>
    `);
    return;
  }

  const loanId = $('#txtloanid').val();

  const html = schedule.map((r, idx) => `
    <tr>
      <td>${idx + 1}</td>
      <td>${escapeHtml(r.month)}</td>
      <td class="text-end">${money(r.deduction_15)}</td>
      <td class="text-end">${money(r.deduction_30)}</td>
      <td class="text-center">
        @can('transother loan upd')
        <button
          type="button"
          class="btn btn-sm btn-outline-danger"
          onclick="deleteLoanScheduleRow('${loanId}', '${escapeJs(r.month)}')"
        >
          Delete
        </button>
        @else
        <span class="text-muted small">No Access</span>
        @endcan
      </td>
    </tr>
  `).join('');

  $('#reclistamor tbody').html(html);
}

function savescheddeduction() {
  const payload = {
    _token: "{{ csrf_token() }}",
    loan_id: $('#txtloanid').val(),
    period: $('#selloanperiod').val(),
    months: parseInt($('#txtcalculatedmonths').val(), 10) || 0,
    start_month: $('#txtschedsdate').val(),
    end_month: $('#txtschededate').val(),
    amortization: $('#txtdeductotal').val()
  };

  if (!payload.loan_id) {
    Swal.fire('Oops', 'No loan selected.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: "{{ route('transaction.loan.schedule.save') }}",
    data: payload,
    successCallback: function (res) {
      Swal.fire('Saved', res.message ?? 'Schedule saved', 'success');
      deductionSchedule(payload.loan_id);
      loadLoans();
    },
    errorCallback: function (xhr) {
      handleAjaxValidation(xhr, 'Unable to save schedule');
    }
  });
}

function deleteLoanSchedule(loan_id) {
  if (!loan_id) {
    Swal.fire('Oops', 'No loan selected.', 'warning');
    return;
  }

  Swal.fire({
    title: 'Delete entire schedule?',
    text: 'This will remove all deductions for this loan.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete all'
  }).then((result) => {
    if (result.isConfirmed) {
      ajaxRequest({
        method: 'POST',
        url: "{{ route('transaction.loan.schedule.delete') }}",
        data: {
          _token: "{{ csrf_token() }}",
          loan_id: loan_id
        },
        successCallback: function (res) {
          Swal.fire('Deleted', res.message ?? 'All schedule rows removed.', 'success');
          deductionSchedule(loan_id);
          loadLoans();
        },
        errorCallback: function (xhr) {
          handleAjaxValidation(xhr, 'Unable to delete schedule');
        }
      });
    }
  });
}

function deleteLoanScheduleRow(loanId, monthLabel) {
  if (!loanId || !monthLabel) {
    Swal.fire('Oops', 'Invalid schedule row.', 'warning');
    return;
  }

  Swal.fire({
    title: 'Delete selected month?',
    text: 'This will remove all schedule entries for the selected month.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete'
  }).then((result) => {
    if (result.isConfirmed) {
      ajaxRequest({
        method: 'POST',
        url: "{{ route('transaction.loan.schedule.delete-row') }}",
        data: {
          _token: "{{ csrf_token() }}",
          loan_id: loanId,
          month_label: monthLabel
        },
        successCallback: function (res) {
          Swal.fire('Deleted', res.message ?? 'Schedule row deleted.', 'success');
          deductionSchedule(loanId);
          loadLoans();
        },
        errorCallback: function (xhr) {
          handleAjaxValidation(xhr, 'Unable to delete schedule row');
        }
      });
    }
  });
}

function deleteLoan(id) {
  Swal.fire({
    title: 'Are you sure?',
    text: "This will delete the loan record!",
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete it!'
  }).then((result) => {
    if (result.isConfirmed) {
      ajaxRequest({
        method: 'POST',
        url: "{{ route('transaction.loan.delete') }}",
        data: { _token: "{{ csrf_token() }}", id: id },
        successCallback: function (res) {
          Swal.fire('Deleted', res.message ?? 'Loan deleted.', 'success');
          loadLoans();
        },
        errorCallback: function (xhr) {
          handleAjaxValidation(xhr, 'Delete failed.');
        }
      });
    }
  });
}

function pickEmployee(id, name) {
  $('#m_emp_id').val(id);
  $('#m_emp_name').val($('<div>').html(name).text());
  bootstrap.Modal.getInstance(document.getElementById('employeeModal'))?.hide();
}

$('#employeeTable tbody').on('click', 'button[data-pick="1"]', function () {
  pickEmployee($(this).data('id'), $(this).data('name'));
});

$(document).ready(function () {
  initLoanSelect2();

  $('#loanSearch').on('keyup', function () {
    loanDT.search(this.value).draw();
  });

  const today = new Date().toISOString().slice(0, 10);
  $('#loanDateFrom').val(today);
  $('#loanDateTo').val(today);
  $('#m_loan_date').val(today);

  loadDeductionOptions();
  loadEmployees();
  loadLoans();

  $('#loanDeduction, #loanDateFrom, #loanDateTo').on('change', function () {
    loanAutoLoad();
  });

  $('#employeeModalSearch').on('keyup', function () {
    loadEmployees();
  });

  $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
    loadEmployees();
  });

  $('#btnPickEmployee').on('click', function () {
    $('#employeeModalSearch').val('');
    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');
    loadEmployees();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('employeeModal')).show();
  });

  $('#employeeModal').on('shown.bs.modal', function () {
    employeeDT.columns.adjust().draw(false);
  });

  $('#m_no_months').on('input', function () {
    $('#m_rem_months').val(this.value || 0);
  });

  $('#e_no_months').on('input', function () {
    $('#e_rem_months').val(this.value || 0);
  });

  $('#txtdeductotal, #selloanperiod, #txtschedsdate').on('input change', function () {
    computemonth();
  });
});
</script>
@endpush