@extends('layouts.app')

@section('title', 'Loan Individual')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  /* ===== Header buttons ===== */
  #loan_individual .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #liSearch{ height:38px; }

  /* ===== Table sizing ===== */
  #loanHistoryTable, #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #loanHistoryTable th, #loanHistoryTable td,
  #employeeTable th, #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  /* ===== Filters block ===== */
  .li-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  /* Shorter employee picker width */
  .li-emp-wrap{ max-width: 680px; } /* adjust if you want shorter/longer */
  #employeeName{
    height:38px;
  }

  .li-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  @media (max-width: 992px){
    .li-emp-wrap{ max-width: 100%; }
  }
</style>
@endpush


@section('content')
<div class="tab-pane fade show active" id="loan_individual" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- HEADER -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Individual</h5>
        <small class="text-muted">Search employee then view loan payment history</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="liSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnPaymentHistory" type="button">
          <i class="bi bi-eye"></i> Payment History
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnRefresh" type="button">
          <i class="bi bi-arrow-clockwise"></i> Refresh
        </button>

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- FILTERS -->
      <div class="li-filters">
        <div class="row g-3 align-items-end">

          <!-- Employee Name (SHORTER) -->
          <div class="col-lg-8 col-md-12 li-emp-wrap">
            <label class="form-label fw-semibold mb-1">Employee Name</label>
            <div class="input-group">
              <input type="hidden" id="employeeId">
              <input type="text" class="form-control"
                     id="employeeName"
                     placeholder="Select an employee..."
                     readonly>

              <button type="button"
                      class="btn btn-outline-primary li-pick-btn"
                      id="btnOpenEmployeeModal"
                      title="Search Employee">
                <i class="bi bi-search"></i> Pick
              </button>
            </div>
          </div>

          <!-- Right side hint / spacing -->
          <div class="col-lg-4 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Pick employee then click “Payment History”.
            </div>
          </div>

        </div>
      </div>

      <!-- TABLE -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="loanHistoryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th width="130">Date</th>
                <th>Loan</th>
                <th width="120"># of Month</th>
                <th width="120">Start</th>
                <th width="120">Pay End</th>
                <th width="150" class="text-end">Loan Amount</th>
                <th width="150" class="text-end">Amount Paid</th>
                <th width="150" class="text-end">Balance</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>

</div>


{{-- EMPLOYEE MODAL --}}
<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <h5 class="modal-title fw-bold">Employee List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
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
$(document).ready(function () {

  // helpers
  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

  // Main table
  const loanTable = $('#loanHistoryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    columnDefs: [
      { targets: [6,7,8], className: 'text-end', render: d => money(d) }
    ]
  });

  // header search filters loan history only
  $('#liSearch').on('keyup', function(){
    loanTable.search(this.value).draw();
  });

  // Employee modal table
  const empTable = $('#employeeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    columnDefs: [{ targets: -1, orderable: false, searchable: false, className:'text-center' }]
  });

  // Modal instance (Bootstrap 5)
  const empModalEl = document.getElementById('employeeModal');
  const empModal = new bootstrap.Modal(empModalEl);

  // Open modal
  $('#btnOpenEmployeeModal').on('click', function(){
    empModal.show();
    loadEmployees();
  });

  // Payment history button (header)
  $('#btnPaymentHistory').on('click', loadLoanHistory);

  // Header actions
  $('#btnRefresh').on('click', loadLoanHistory);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', function(){
    const empId = $('#employeeId').val();
    if(!empId){ alert('Please select an employee first.'); return; }
    window.location = '/report/loan/individual/download?' + $.param({ employee_id: empId });
  });

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: '/report/employee/list',
      data: {},
      successCallback: function(res){
        renderEmployees(res.data || []);
      },
      errorCallback: function(){
        renderEmployees([]);
      }
    });
  }

  function renderEmployees(rows){
    empTable.clear();

    rows.forEach((r, i) => {
      const empId = r.id ?? r.employee_id ?? '';
      const code  = r.code ?? r.emp_code ?? r.id_number ?? '';
      const name  = r.employee_name ?? r.name ?? '';
      const desig = r.designation ?? r.position ?? '';
      const dept  = r.department_name ?? r.department ?? '';
      const br    = r.branch_name ?? r.branch ?? '';

      empTable.row.add([
        i + 1,
        code,
        name,
        desig,
        dept,
        br,
        `<button type="button" class="btn btn-sm btn-link fw-semibold"
                 data-pick="1"
                 data-id="${empId}"
                 data-name="${escapeHtml(name)}">Select</button>`
      ]);
    });

    empTable.draw();
  }

  // Select employee from modal
  $('#employeeTable tbody').on('click', 'button[data-pick="1"]', function(){
    const id = $(this).data('id');
    const name = $(this).data('name');

    $('#employeeId').val(id);
    $('#employeeName').val(name);

    empModal.hide();

    // optional auto load after selection:
    // loadLoanHistory();
  });

  function loadLoanHistory(){
    const empId = $('#employeeId').val();
    if(!empId){
      alert('Please select an employee first.');
      return;
    }

    ajaxRequest({
      method: 'GET',
      url: '/report/loan/individual/history',
      data: { employee_id: empId },
      successCallback: function(res){
        renderLoanHistory(res.data || []);
      },
      errorCallback: function(){
        renderLoanHistory([]);
      }
    });
  }

  function renderLoanHistory(rows){
    loanTable.clear();

    rows.forEach((r, i) => {
      loanTable.row.add([
        i + 1,
        r.date ?? r.trans_date ?? '',
        r.loan_name ?? r.loan ?? '',
        r.no_of_month ?? r.month_count ?? '',
        r.start ?? r.start_date ?? '',
        r.pay_end ?? r.end_date ?? '',
        toNum(r.loan_amount ?? 0),
        toNum(r.amount_paid ?? 0),
        toNum(r.balance ?? 0)
      ]);
    });

    loanTable.draw();
  }

});
</script>
@endpush