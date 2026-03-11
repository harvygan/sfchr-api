@extends('layouts.app')

@section('title', 'Loan')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #loanpage .card-header .btn{
    height:38px; padding:0 14px;
    white-space:nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #loanSearch{ height:38px; }

  .loan-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:12px;
    margin-bottom:14px;
  }
  .loan-filters .form-select,
  .loan-filters .form-control{ height:38px; }

  .loan-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .loan-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:nowrap;
    overflow-x:auto;
    padding-bottom:2px;
  }
  .loan-filters-row::-webkit-scrollbar{ height:6px; }
  .loan-filters-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }

  .loan-filters-row .filter-item{ flex:0 0 auto; min-width:220px; }
  .loan-filters-row .filter-item.w-260{ min-width:260px; }
  .loan-filters-row .filter-item.w-200{ min-width:200px; }
  .loan-filters-row .filter-item.w-180{ min-width:180px; }

  #loanpage .table-scroll{
    height:55vh;
    overflow:auto;
    width:100%;
    border-radius:12px;
  }
  #loanTable{ width:100% !important; margin:0 !important; }
  #loanTable th, #loanTable td{
    white-space:nowrap; vertical-align:middle; font-size:.9rem;
  }
  .num{ text-align:right; font-variant-numeric: tabular-nums; }

  /* employee results dropdown */
  #empResults{
    position:relative;
    z-index: 2000;
  }

  /* Modal Dimensions */
  #empSearchModal .modal-dialog {
      width: 80% !important;
      max-width: 80% !important;
      height: 85vh !important;
  }
  #empSearchModal .modal-content {
      height: 100% !important;
  }
  #empSearchModal .modal-body {
      overflow: hidden;
      display: flex;
      flex-direction: column;
  }
  .modal-table-container {
      flex: 1;
      overflow-y: auto;
  }
  .sticky-thead th {
      position: sticky;
      top: 0;
      background-color: #f8f9fa !important;
      z-index: 10;
      box-shadow: inset 0 -1px 0 rgba(0,0,0,.1);
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="loanpage" role="tabpanel">
  <div class="card border-0 shadow-sm">

    <!-- HEADER -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan</h5>
        <small class="text-muted">Loans auto-load when you change the filters.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <button class="btn btn-primary" type="button" onclick="openLoanModal(false)">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        <input type="text" id="loanSearch" class="form-control form-control-sm" placeholder="Search..." style="width:280px;">
      </div>
    </div>

    <div class="card-body p-3">
      <!-- FILTERS -->
      <div class="loan-filters">
        <div class="loan-filters-row">
          <div class="filter-item w-260">
            <label class="form-label mb-1">Type of Deduction</label>
            <select id="loanDeduction" class="form-select"></select>
          </div>
          <div class="filter-item w-200">
            <label class="form-label mb-1">Date</label>
            <input type="date" id="loanDateFrom" class="form-control">
          </div>
          <div class="filter-item w-200">
            <label class="form-label mb-1">&nbsp;</label>
            <input type="date" id="loanDateTo" class="form-control">
          </div>
        </div>
      </div>

      <!-- TABLE -->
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
<div class="modal fade" id="empSearchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-light d-flex align-items-center">
        <h5 class="modal-title fw-semibold"><i class="bi bi-person-badge me-2"></i>Select Employee</h5>
        <div class="ms-auto me-3" style="width: 300px;">
          <div class="input-group">
            <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
            <input type="text" id="innerEmpSearch" class="form-control border-start-0" placeholder="Search employee...">
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-0">
        <div class="modal-table-container">
          <table class="table table-hover align-middle mb-0" id="empSearchTable">
            <thead class="sticky-thead">
              <tr class="small text-uppercase">
                <th class="ps-3">#</th>
                <th>Emp ID</th>
                <th>Name</th>
                <th>Designation</th>
                <th>Branch</th>
                <th>Department</th>
                <th class="text-center pe-3">Action</th>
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

    <!-- HEADER -->
      <div class="modal-header">
          <h5 class="modal-title">
              <i class="bi bi-calendar-week text-primary me-2"></i>
              Deduction Schedule
          </h5>
          <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">

        <input type="hidden" id="txtloanid">

        <!-- ================= LOAN INFORMATION ================= -->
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

        <!-- ================= SCHEDULE SETTINGS ================= -->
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

        <!-- ================= AMORTIZATION ================= -->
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

        <!-- ================= SUMMARY ================= -->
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

        <!-- ================= AMORTIZATION TABLE ================= -->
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

        <!-- FOOTER -->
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
const loanDT = $('#loanTable').DataTable({
  deferRender:true,
  paging:true,
  searching:true,
  ordering:false,
  autoWidth:false,
  responsive:false,
  scrollX:true,
  dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>rt<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
  pageLength: 25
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
    if(e.key==='Enter') return;
    const q = $(this).val().trim();
    if(q.length>=2) searchEmployee();
    if(q.length===0) $('#empResults').hide().empty();
  });

  $('#innerEmpSearch').on('keyup', function() {
      const value = $(this).val().toLowerCase();
      $("#empSearchTable tbody tr").filter(function() {
          $(this).toggle($(this).text().toLowerCase().indexOf(value)>-1)
      });
  });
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
      const list = res.data?.list||[];
      const optFilter = ['<option value="">All</option>'].concat(list.map(d=>`<option value="${d.id}">${escapeHtml(d.name)}</option>`)).join('');
      $('#loanDeduction').html(optFilter);
      const optModal = list.map(d=>`<option value="${d.id}">${escapeHtml(d.name)}</option>`).join('');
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
    errorCallback: function() { Swal.fire('Error','Unable to load loans.','error'); }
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
  if(!payload.emp_id){ Swal.fire('Oops','Please select an employee name.','warning'); return; }
  ajaxRequest({ method:'POST', url:"{{ route('transaction.loan.store') }}", data:payload, successCallback:function(res){
    Swal.fire('Saved', res.message??'Loan saved.','success');
    bootstrap.Modal.getInstance(document.getElementById('loanModal'))?.hide();
    loadLoans();
  }, errorCallback:function(){ Swal.fire('Error','Save failed.','error'); }});
}

function searchEmployee() {
  const q = $('#m_emp_name').val().trim();
  console.log(q);
  const modalEl = document.getElementById('empSearchModal');
  bootstrap.Modal.getOrCreateInstance(modalEl).show();
  const tbody = $('#empSearchTable tbody');
  tbody.html('<tr><td colspan="7" class="text-center">Searching...</td></tr>');
  ajaxRequest({ method:'GET', url:"{{ route('transaction.loan.employees') }}", data:{q}, successCallback:function(res){
    const list = res.data?.list||[];
    if(list.length===0){ tbody.html('<tr><td colspan="7" class="text-center text-muted">No employees found.</td></tr>'); return; }
    const html = list.map((e,idx)=>`
      <tr>
        <td>${idx+1}</td>
        <td><span class="badge bg-light text-dark border">${escapeHtml(e.emp_id_no||'none')}</span></td>
        <td class="fw-medium">${escapeHtml(e.name)}</td>
        <td>${escapeHtml(e.designation||'')}</td>
        <td>${escapeHtml(e.branch||'')}</td>
        <td>${escapeHtml(e.department||'')}</td>
        <td class="text-center">
          <button type="button" class="btn btn-sm btn-primary" onclick="pickEmployee('${e.id}','${escapeHtml(e.name)}')">Select</button>
        </td>
      </tr>
    `).join('');
    tbody.html(html);
  }, errorCallback:function(){ tbody.html('<tr><td colspan="7" class="text-center text-danger">Error fetching data.</td></tr>'); }});
}

function editLoan(lid) {

  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.loan.get') }}",
    data: { id: lid },
    successCallback: function(res) {
      const loan = res.data?.[0]; 
      if (!loan) return;

      // Fill modal inputs with existing loan data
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

      // Show the edit modal
      new bootstrap.Modal(document.getElementById('editLoanModal')).show();

      // Bind the save button to updateLoan
      $('#editLoanSaveBtn').off('click').on('click', updateLoan);
    },
    errorCallback: function() {
      Swal.fire('Error', 'Failed to fetch loan data.', 'error');
    }
  });
}

// Update loan function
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
  console.log(payload);

  ajaxRequest({
    method: 'POST',
    url: "{{ route('transaction.loan.update') }}",
    data: payload,
    successCallback: function(res) {
      Swal.fire('Updated', res.message ?? 'Loan updated.', 'success');
      bootstrap.Modal.getInstance(document.getElementById('editLoanModal'))?.hide();
      loadLoans(); // refresh table
    },
    errorCallback: function() {
      Swal.fire('Error', 'Update failed.', 'error');
    }
  });
}

// Update remaining months automatically when no_months changes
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

      // =============================
      // LOAN INFORMATION
      // =============================
      $('#txtschedname').val(loan.name);
      $('#txtschedloan').val(money(loan.amount));
      $('#txtnomonthsched').val(loan.no_months);
      $('#txtdeductotal').val(loan.monthly_amortization || 0);

      // Ensure start_month is YYYY-MM for input[type=month]
      let startMonth = loan.start_month;
      if (startMonth && startMonth.length > 7) startMonth = startMonth.slice(0, 7);
      $('#txtschedsdate').val(startMonth || '');

      $('#txtschededate').val(loan.end_month || '');
      $('#lbl15thmonth').text(money(loan.total_15 ?? 0));
      $('#lbl30thmonth').text(money(loan.total_30 ?? 0));

      // =============================
      // Set deduction period
      // =============================
      $('#selloanperiod').val(loan.lperiod || 3); // default to 3 if missing

      // =============================
      // CALCULATE No. of Months for frontend display
      // =============================
      let displayMonths = loan.no_months || 0;

      $('#txtcalculatedmonths').val(displayMonths);

      // =============================
      // SCHEDULE TABLE
      // =============================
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

    // Calculate number of months needed
    const monthsNeeded = computeMonths(loanAmount, monthlyAmort, period);
    $('#txtcalculatedmonths').val(monthsNeeded);

    // Generate schedule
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
            deduct15 = deduct30 = Math.min(monthlyAmort, remaining / 2); // split correctly
        }

        totalDeducted += deduct15 + deduct30;
        schedule.push({ month: monthStr, deduction_15: deduct15, deduction_30: deduct30 });
        monthDate.setMonth(monthDate.getMonth()+1);
    }

    renderSchedule(schedule);

    // Update rem_months
    $('#m_rem_months').val(monthsNeeded);
    $('#e_rem_months').val(monthsNeeded);
}

$('#txtschedsdate, #txtcalculatedmonths, #selloanperiod').on('input change', function(){
    computeMonths();
});

function computeMonths(loanAmount, monthlyAmort, period) {
    if(!loanAmount || !monthlyAmort) return 0;

    // period 3 does NOT reduce number of months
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

  console.log(payload);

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
          deductionSchedule(loan_id); // refresh modal
        },
        errorCallback:function(){
          Swal.fire('Error','Unable to delete schedule','error');
        }
      });
    }
  });
}


function deleteLoan(id){
  console.log(id);
  Swal.fire({
    title:'Are you sure?', text:"This will delete the loan record!", icon:'warning',
    showCancelButton:true, confirmButtonText:'Yes, delete it!'
  }).then((result)=>{
    if(result.isConfirmed){
      ajaxRequest({ method:'POST', url:"{{ route('transaction.loan.delete') }}", data:{_token:"{{ csrf_token() }}",id},
        successCallback:function(res){ Swal.fire('Deleted',res.message??'Loan deleted.','success'); loadLoans(); },
        errorCallback:function(){ Swal.fire('Error','Delete failed.','error'); }
      });
    }
  });
}

function pickEmployee(id,name){ $('#m_emp_id').val(id); $('#m_emp_name').val(name); bootstrap.Modal.getInstance(document.getElementById('empSearchModal'))?.hide(); $('#empResults').hide().empty(); }

function money(n){ const x=parseFloat(n??0); return x.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2}); }

function escapeHtml(str){ return String(str??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'","&#039;"); }
</script>
@endsection