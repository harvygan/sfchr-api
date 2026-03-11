@extends('layouts.app')

@section('title', 'Loan Individual')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #loan_individual .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #liSearch{ height:38px; }

  #loanHistoryTable, #employeeTable, #paymentHistoryTable{
    width:100% !important;
    margin:0 !important;
  }

  #loanHistoryTable th, #loanHistoryTable td,
  #employeeTable th, #employeeTable td,
  #paymentHistoryTable th, #paymentHistoryTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .li-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .li-emp-wrap{ max-width: 680px; }

  #employeeName{
    height:38px;
  }

  .li-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  .ph-head{
    font-size: 1.05rem;
    line-height: 1.35;
  }

  .ph-head .name{
    font-weight: 600;
  }

  .ph-head .loan{
    color: #475569;
  }

  @media (max-width: 992px){
    .li-emp-wrap{ max-width: 100%; }
  }
</style>
@endpush


@section('content')
<div class="tab-pane fade show active" id="loan_individual" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Individual</h5>
        <small class="text-muted">Search employee then view loan payment history</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="liSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">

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

      <div class="li-filters">
        <div class="row g-3 align-items-end">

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

          <div class="col-lg-4 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Pick employee to load loan records, then click the row action for payment history.
            </div>
          </div>

        </div>
      </div>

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
                <th width="140" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>

</div>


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


<div class="modal fade" id="paymentHistoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Payment Record</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="ph-head mb-3">
          <div class="name" id="phEmployeeName">-</div>
          <div class="loan" id="phLoanName">-</div>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered table-hover align-middle" id="paymentHistoryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="90">Year</th>
                <th width="90">Jan</th>
                <th width="90">Feb</th>
                <th width="90">Mar</th>
                <th width="90">Apr</th>
                <th width="90">May</th>
                <th width="90">Jun</th>
                <th width="90">Jul</th>
                <th width="90">Aug</th>
                <th width="90">Sep</th>
                <th width="90">Oct</th>
                <th width="90">Nov</th>
                <th width="90">Dec</th>
                <th width="110" class="text-end">Total</th>
              </tr>
            </thead>
            <tbody id="paymentHistoryBody"></tbody>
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
      { targets: [6,7,8], className: 'text-end', render: d => money(d) },
      { targets: [9], className: 'text-center', orderable: false, searchable: false }
    ]
  });

  $('#liSearch').on('keyup', function(){
    loanTable.search(this.value).draw();
  });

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

  const empModal = new bootstrap.Modal(document.getElementById('employeeModal'));
  const paymentHistoryModal = new bootstrap.Modal(document.getElementById('paymentHistoryModal'));

  $('#btnOpenEmployeeModal').on('click', function(){
    empModal.show();
    loadEmployees();
  });

  $('#btnRefresh').on('click', loadLoanHistory);

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    const empId = $('#employeeId').val();
    if(!empId){
      alert('Please select an employee first.');
      return;
    }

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

  $('#employeeTable tbody').on('click', 'button[data-pick="1"]', function(){
    const id = $(this).data('id');
    const name = $(this).data('name');

    $('#employeeId').val(id);
    $('#employeeName').val(name);

    empModal.hide();
    loadLoanHistory();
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
        r.date ?? '',
        r.loan_name ?? '',
        r.no_of_month ?? '',
        r.start ?? '',
        r.pay_end ?? '',
        toNum(r.loan_amount ?? 0),
        toNum(r.amount_paid ?? 0),
        toNum(r.balance ?? 0),
        `<button type="button"
                 class="btn btn-sm btn-primary"
                 data-action="payment-history"
                 data-loan-id="${r.loan_id}"
                 data-loan-name="${escapeHtml(r.loan_name ?? '')}">
            <i class="bi bi-clock-history"></i> Payment History
         </button>`
      ]);
    });

    loanTable.draw();
  }

  $('#loanHistoryTable tbody').on('click', 'button[data-action="payment-history"]', function(){
    const empId = $('#employeeId').val();
    const empName = $('#employeeName').val();
    const loanId = $(this).data('loan-id');
    const loanName = $(this).data('loan-name');

    if(!empId || !loanId){
      alert('Unable to load payment history.');
      return;
    }

    $('#phEmployeeName').text(empName || '-');
    $('#phLoanName').text(loanName || '-');
    $('#paymentHistoryBody').html(`
      <tr>
        <td colspan="14" class="text-center text-muted py-4">Loading...</td>
      </tr>
    `);

    paymentHistoryModal.show();

    ajaxRequest({
      method: 'GET',
      url: '/report/loan/individual/payment-history',
      data: {
        employee_id: empId,
        loan_id: loanId
      },
      successCallback: function(res){
        $('#phEmployeeName').text(res.employee_name || empName || '-');
        $('#phLoanName').text(res.loan_name || loanName || '-');
        renderPaymentHistory(res.data || []);
      },
      errorCallback: function(){
        renderPaymentHistory([]);
      }
    });
  });

  function renderPaymentHistory(rows){
    const $body = $('#paymentHistoryBody');
    $body.empty();

    if(!rows.length){
      $body.html(`
        <tr>
          <td colspan="14" class="text-center text-muted py-4">No payment history found.</td>
        </tr>
      `);
      return;
    }

    rows.forEach((r) => {
      $body.append(`
        <tr>
          <td>${escapeHtml(r.year ?? '')}</td>
          <td class="text-end">${money(r.jan ?? 0)}</td>
          <td class="text-end">${money(r.feb ?? 0)}</td>
          <td class="text-end">${money(r.mar ?? 0)}</td>
          <td class="text-end">${money(r.apr ?? 0)}</td>
          <td class="text-end">${money(r.may ?? 0)}</td>
          <td class="text-end">${money(r.jun ?? 0)}</td>
          <td class="text-end">${money(r.jul ?? 0)}</td>
          <td class="text-end">${money(r.aug ?? 0)}</td>
          <td class="text-end">${money(r.sep ?? 0)}</td>
          <td class="text-end">${money(r.oct ?? 0)}</td>
          <td class="text-end">${money(r.nov ?? 0)}</td>
          <td class="text-end">${money(r.dec ?? 0)}</td>
          <td class="text-end fw-semibold">${money(r.total ?? 0)}</td>
        </tr>
      `);
    });
  }

});
</script>
@endpush