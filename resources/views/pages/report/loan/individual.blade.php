@extends('layouts.app')

@section('title', 'Loan Individual')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

@endpush

@section('content')
<div class="tab-pane fade show active" id="loan_individual" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Loan Individual</h4>
        <small class="text-muted">Search employee then view loan payment history.</small>
      </div>
    </div>
  </div>

 {{-- FILTER BAR (Name + Search Icon + Payment History) --}}
<div class="card shadow-sm filter-card mb-3">
  <div class="card-body">
    <div class="row g-3 align-items-center">

      {{-- Label --}}
      <div class="col-lg-1 col-md-2">
        <label class="form-label fw-semibold mb-0">Name</label>
      </div>

      {{-- Employee field + Search --}}
      <div class="col-lg-7 col-md-6">
        <div class="input-group loan-actions">
          <input type="hidden" id="employeeId" value="">
          <input type="text" class="form-control" id="employeeName" placeholder="" readonly>

          {{-- SEARCH ICON BUTTON --}}
          <button type="button"
                  class="btn btn-outline-primary btn-icon"
                  id="btnOpenEmployeeModal"
                  title="Search Employee">
            <i class="bi bi-search"></i>
          </button>
        </div>
      </div>

      {{-- Payment History Button (separate column) --}}
      <div class="col-lg-4 col-md-4">
        <div class="d-flex justify-content-lg-start">
          <button type="button"
                  class="btn btn-warning fw-semibold"
                  id="btnPaymentHistory">
            <i class="bi bi-eye"></i> Payment History
          </button>
        </div>
      </div>

    </div>
  </div>
</div>


  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="loanHistoryTable">
          <thead class="table-light">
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

{{-- EMPLOYEE LIST MODAL --}}
<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">

      <div class="modal-header">
        <h5 class="modal-title fw-bold">Employee List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">

        {{-- (optional) --}}
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-4">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All</option>
            </select>
          </div>

          <div class="col-lg-4">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All</option>
            </select>
          </div>

          <div class="col-lg-4 d-flex justify-content-lg-end">
            <button class="btn btn-outline-secondary" id="btnEmpRefresh" type="button">
              <i class="bi bi-arrow-clockwise"></i> Refresh
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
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
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  // ===== helpers =====
  const money = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    const val = isNaN(n) ? 0 : n;
    return val.toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});
  };

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  // ===== Main table =====
  const loanTable = $('#loanHistoryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets: [6,7,8], className: 'text-end', render: d => money(d) }
    ]
  });

  // ===== Modal table =====
  const empTable = $('#employeeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    scrollX: true,
    columnDefs: [{ targets: -1, orderable: false, searchable: false }]
  });

  // Open modal on search icon
  $('#btnOpenEmployeeModal').on('click', function(){
    $('#employeeModal').modal('show');
    loadEmployees();
  });

  // Refresh + filters (optional)
  $('#btnEmpRefresh').on('click', loadEmployees);
  $('#empFilterBranch, #empFilterDepartment').on('change', loadEmployees);

  // Payment history button
  $('#btnPaymentHistory').on('click', function(){
    loadLoanHistory();
  });

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: '/report/employee/list', // <-- change to your real route
      data: {
        branch_id: $('#empFilterBranch').val(),
        department_id: $('#empFilterDepartment').val()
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

      empTable.row.add([
        i + 1,
        code,
        name,
        desig,
        dept,
        br,
        `<div class="text-center">
           <a href="javascript:void(0)" class="select-link"
              data-id="${empId}"
              data-name="${escapeHtml(name)}">
              Select
           </a>
         </div>`
      ]);
    });

    empTable.draw();
  }

  // click "Select" in modal
  $('#employeeTable').on('click', '.select-link', function(){
    const id = $(this).data('id');
    const name = $(this).data('name');

    $('#employeeId').val(id);
    $('#employeeName').val(name);

    $('#employeeModal').modal('hide');

    // auto load history after selecting (optional)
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
      url: '/report/loan/individual/history', // <-- change to your real route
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
        r.loan_amount ?? 0,
        r.amount_paid ?? 0,
        r.balance ?? 0
      ]);
    });

    loanTable.draw();
  }

});
</script>
@endpush
