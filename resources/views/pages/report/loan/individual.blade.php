@extends('layouts.app')

@section('title', 'Loan Individual')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #liSearch{
    width:280px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #loanHistoryTable,
  #employeeTable,
  #paymentHistoryTable{
    width:100% !important;
    margin:0 !important;
  }

  #loanHistoryTable th, #loanHistoryTable td,
  #employeeTable th, #employeeTable td,
  #paymentHistoryTable th, #paymentHistoryTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .li-emp-wrap{
    max-width:680px;
  }

  #employeeName{
    height:38px;
  }

  .li-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #loanHistoryTable .btn-payment-history{
    padding:4px 10px;
    font-size:.875rem;
    line-height:1.2;
    white-space:nowrap;
  }

  .payment-head{
    font-size:1.05rem;
    line-height:1.5;
  }

  .payment-head .employee{
    font-weight:600;
    color:#1f2937;
  }

  .payment-head .loan{
    color:#374151;
  }

  #paymentHistoryTable thead th{
    text-align:center;
  }

  #paymentHistoryTable tbody td{
    text-align:right;
  }

  #paymentHistoryTable tbody td:first-child{
    text-align:center;
    font-weight:600;
  }

  @media (max-width: 992px){
    .li-emp-wrap{
      max-width:100%;
    }
  }
</style>
@endpush


@section('content')
<div class="page-section" id="loan_individual" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Individual</h5>
        <small class="text-muted">Search employee then view loan payment history</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="liSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-8 col-md-12 li-emp-wrap">
            <label class="form-label fw-semibold mb-1">Employee Name</label>
            <div class="input-group">
              <input type="hidden" id="employeeId">
              <input type="text"
                     class="form-control"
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
              Tip: Pick employee to auto-load loan history.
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
                <th width="180" class="text-center">Action</th>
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
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee to load loan history</small>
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

<div class="modal fade" id="paymentHistoryModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <h5 class="modal-title fw-bold">Payment Record</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="payment-head mb-3">
          <div class="employee" id="paymentEmployeeName">-</div>
          <div class="loan" id="paymentLoanName">-</div>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered align-middle w-100" id="paymentHistoryTable">
            <thead class="table-light">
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
                <th width="110">Total</th>
              </tr>
            </thead>
            <tbody id="paymentHistoryBody">
              <tr>
                <td colspan="14" class="text-center text-muted">No payment history found.</td>
              </tr>
            </tbody>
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

  const employeeListUrl   = @json(route('report.employee.list'));
  const loanHistoryUrl    = @json(route('report.loan.individual.history'));
  const paymentHistoryUrl = @json(route('report.loan.individual.paymentHistory'));
  const downloadUrl       = @json(route('report.loan.individual.download'));

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) => {
    const n = toNum(v);

    if (n === 0) {
      return '0';
    }

    return n.toLocaleString(undefined, {
      minimumFractionDigits: 3,
      maximumFractionDigits: 3
    });
  };

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const loanTable = $('#loanHistoryTable').DataTable({
    processing: false,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    language: {
      emptyTable: 'No loan history found.'
    },
    columnDefs: [
      { targets: [6,7,8], className: 'text-end', render: d => money(d) },
      { targets: [9], className: 'text-center', orderable: false, searchable: false }
    ]
  });

  $('#liSearch').on('keyup', function(){
    loanTable.search(this.value).draw();
  });

  const empTable = $('#employeeTable').DataTable({
    processing: false,
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    language: {
      emptyTable: 'No employees found.'
    },
    columnDefs: [{ targets: -1, orderable: false, searchable: false, className:'text-center' }]
  });

  $('#employeeModalSearch').on('keyup', function(){
    empTable.search(this.value).draw();
  });

  const empModalEl = document.getElementById('employeeModal');
  const empModal = new bootstrap.Modal(empModalEl);

  const paymentModalEl = document.getElementById('paymentHistoryModal');
  const paymentModal = new bootstrap.Modal(paymentModalEl);

  const select2Config = { width: 'resolve', dropdownAutoWidth: false };

  if ($.fn.select2) {
    $('#employeeFilterBranch').select2({
      ...select2Config,
      placeholder: 'All Branch',
      allowClear: true
    });

    $('#employeeFilterDepartment').select2({
      ...select2Config,
      placeholder: 'All Department',
      allowClear: true
    });
  }

  $('#btnOpenEmployeeModal').on('click', function(){
    empModal.show();

    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');

    loadEmployees();
  });

  $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function(){
    loadEmployees();
  });

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    const empId = $('#employeeId').val();
    if(!empId){
      alert('Please select an employee first.');
      return;
    }

    window.location = downloadUrl + '?' + $.param({ employee_id: empId });
  });

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: employeeListUrl,
      data: {
        branch_id: $('#employeeFilterBranch').val(),
        department_id: $('#employeeFilterDepartment').val()
      },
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

      if (br && !$('#employeeFilterBranch option[value="' + (r.branch_id ?? '') + '"]').length && r.branch_id) {
        $('#employeeFilterBranch').append(new Option(br, r.branch_id, false, false));
      }

      if (dept && !$('#employeeFilterDepartment option[value="' + (r.department_id ?? '') + '"]').length && r.department_id) {
        $('#employeeFilterDepartment').append(new Option(dept, r.department_id, false, false));
      }

      empTable.row.add([
        i + 1,
        code,
        name,
        desig,
        dept,
        br,
        `<button type="button"  class="btn btn-sm btn-outline-primary fw-semibold"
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
      loanTable.clear().draw();
      return;
    }

    ajaxRequest({
      method: 'GET',
      url: loanHistoryUrl,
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
        r.no ?? (i + 1),
        r.date ?? r.trans_date ?? '',
        r.loan_name ?? r.loan ?? '',
        r.no_of_month ?? r.month_count ?? '',
        r.start ?? r.start_date ?? '',
        r.pay_end ?? r.end_date ?? '',
        toNum(r.loan_amount ?? 0),
        toNum(r.amount_paid ?? 0),
        toNum(r.balance ?? 0),
        `<button type="button"
                 class="btn btn-primary btn-sm btn-payment-history"
                 data-loan-id="${r.loan_id}"
                 data-loan-name="${escapeHtml(r.loan_name ?? '')}">
            <i class="bi bi-upload"></i> Payment History
         </button>`
      ]);
    });

    loanTable.draw();
  }

  $('#loanHistoryTable tbody').on('click', '.btn-payment-history', function(){
    const empId = $('#employeeId').val();
    const fallbackEmpName = $('#employeeName').val();
    const loanId = $(this).data('loan-id');
    const fallbackLoanName = $(this).data('loan-name');

    if(!empId || !loanId){
      alert('Unable to load payment history.');
      return;
    }

    $('#paymentEmployeeName').text(fallbackEmpName || '-');
    $('#paymentLoanName').text(fallbackLoanName || '-');
    $('#paymentHistoryBody').html(`
      <tr>
        <td colspan="14" class="text-center text-muted">Loading...</td>
      </tr>
    `);

    paymentModal.show();

    ajaxRequest({
      method: 'GET',
      url: paymentHistoryUrl,
      data: {
        employee_id: empId,
        loan_id: loanId
      },
      successCallback: function(res){
        $('#paymentEmployeeName').text(res.employee_name || fallbackEmpName || '-');
        $('#paymentLoanName').text(res.loan_name || fallbackLoanName || '-');
        renderPaymentHistoryRows(res.data || []);
      },
      errorCallback: function(){
        renderPaymentHistoryRows([]);
      }
    });
  });

  function renderPaymentHistoryRows(rows){
    const $body = $('#paymentHistoryBody');
    $body.empty();

    if(!rows.length){
      $body.html(`
        <tr>
          <td colspan="14" class="text-center text-muted">No payment history found.</td>
        </tr>
      `);
      return;
    }

    rows.forEach((r) => {
      $body.append(`
        <tr>
          <td>${escapeHtml(r.year ?? '')}</td>
          <td>${money(r.jan ?? 0)}</td>
          <td>${money(r.feb ?? 0)}</td>
          <td>${money(r.mar ?? 0)}</td>
          <td>${money(r.apr ?? 0)}</td>
          <td>${money(r.may ?? 0)}</td>
          <td>${money(r.jun ?? 0)}</td>
          <td>${money(r.jul ?? 0)}</td>
          <td>${money(r.aug ?? 0)}</td>
          <td>${money(r.sep ?? 0)}</td>
          <td>${money(r.oct ?? 0)}</td>
          <td>${money(r.nov ?? 0)}</td>
          <td>${money(r.dec ?? 0)}</td>
          <td class="fw-semibold">${money(r.total ?? 0)}</td>
        </tr>
      `);
    });
  }

});
</script>
@endpush