@extends('layouts.app')

@section('title', 'Payroll')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Match EMPLOYEE header sizing */
  #payroll .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #payrollSearch{ height:38px; }

  /* Filters block like Employee */
  .pr-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  /* Scroll area (header sticky works here) */
  #payroll .table-scroll{
    height: 55vh;
    overflow-y: auto;
    overflow-x: auto;
    width: 100%;
  }

  /* Sticky header */
  #payroll .table-scroll thead th{
    position: sticky;
    top: 0;
    z-index: 10;
    background: #f8f9fa;
  }

  /* Table sizing */
  #payrollTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #payrollTable th, #payrollTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* TOTAL row look */
  #payrollTable tbody tr.total-row td{
    font-weight: 800;
    background: #fafafa;
  }

  /* bottom expense summary */
  .expense-summary{
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px solid rgba(0,0,0,.08);
  }
  .expense-row{
    display:flex;
    justify-content:space-between;
    gap: 18px;
    font-size: 15px;
    padding: 2px 0;
  }
  .expense-row .label{
    text-transform: uppercase;
    letter-spacing: .2px;
  }
  .expense-row .amount{
    min-width: 140px;
    text-align: right;
    font-variant-numeric: tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="payroll" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- HEADER (Employee structure) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll</h5>
        <small class="text-muted">Monthly payroll report with benefits & deductions breakdown.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
          <span class="fw-semibold small">Search:</span>
          <input type="text" id="payrollSearch" class="form-control form-control-sm"
                 placeholder="Search employee / acct / id..." style="width:260px;">
        </div>

        <button class="btn btn-primary btn-sm px-3" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>

        <button class="btn btn-success btn-sm px-3" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- FILTERS -->
      <div class="pr-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth">
                <option value="01">January</option>
                <option value="02">February</option>
                <option value="03">March</option>
                <option value="04">April</option>
                <option value="05">May</option>
                <option value="06">June</option>
                <option value="07">July</option>
                <option value="08">August</option>
                <option value="09">September</option>
                <option value="10">October</option>
                <option value="11">November</option>
                <option value="12">December</option>
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                  <option value="{{ $year }}">{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="1">1st of the Month</option>
              <option value="15" selected>15th of the Month</option>
              <option value="30">30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="filterOnHold">
            </div>
          </div>

        </div>
      </div>

      <!-- TABLE -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="payrollTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="120">ID</th>
                <th width="160">Acct #</th>
                <th width="260">Name</th>

                <th width="140" class="text-end">Salary</th>
                <th width="190" class="text-end">Basic Salary-Retro Effect</th>
                <th width="140" class="text-end">Rice Subsidy</th>
                <th width="170" class="text-end">Laundry Allowance</th>
                <th width="170" class="text-end">Clothing Allowance</th>
                <th width="160" class="text-end">Medical Benefits</th>
                <th width="210" class="text-end">Medical Allowance to Dependent</th>
                <th width="150" class="text-end">Meal Allowance</th>
                <th width="150" class="text-end">Other Benefits</th>
                <th width="170" class="text-end">Nightshift Allowance</th>

                <th width="170" class="text-end">Pag-ibig Contribution</th>
                <th width="150" class="text-end">SSS Contribution</th>
                <th width="210" class="text-end">PhilHealth Contribution</th>
                <th width="190" class="text-end">Pag-IBIG Salary Loan</th>
                <th width="140" class="text-end">SSS Loan</th>
                <th width="140" class="text-end">Loyalty Loan</th>
                <th width="170" class="text-end">Withholding Tax</th>

                <th width="170" class="text-end">Total Deduction</th>
                <th width="150" class="text-end">Total</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="expense-summary" id="expenseSummary" style="display:none;"></div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function(){

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };
  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const payrollTable = $('#payrollTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    columnDefs: [
      { targets: [4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22], className:'text-end', render: d => money(d) }
    ],
    drawCallback: function(){
      $('#payrollTable tbody tr.total-row').remove();

      const api = this.api();
      const sumDed = api.column(21,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);
      const sumTot = api.column(22,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td><td></td><td></td>
          <td class="text-center">Total</td>
          <td colspan="17"></td>
          <td class="text-end">${money(sumDed)}</td>
          <td class="text-end">${money(sumTot)}</td>
        </tr>
      `);
    }
  });

  // header search
  $('#payrollSearch').on('keyup', function(){
    payrollTable.search(this.value).draw();
  });

  $('#btnView').on('click', loadPayroll);
  $('#btnPrint').on('click', () => window.print());

  // ✅ UPDATED based on routes
  $('#btnDownload').on('click', function(){
    const params = $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val(),
      on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    });

    window.location.href = "{{ route('report.payroll.download') }}" + "?" + params;
  });

  // auto reload on filter change
  $('#filterBranch, #filterDepartment, #filterMonth, #filterYear, #filterCutoff, #filterOnHold')
    .on('change', loadPayroll);

  loadPayroll();

  function loadPayroll(){
    ajaxRequest({
      method: 'GET',
      url: '{{ route("report.payroll.list") }}',
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
      },
      successCallback: function(res){
      
        // ✅ accept BOTH formats: {success:true} or {status:true}
        const ok = (res?.success === true) || (res?.status === true);
      
        if(!ok){
          renderTable([]);
          renderExpenseSummary([]);
          return;
        }
      
        // ✅ your controller returns: data.rows
        const rows = Array.isArray(res?.data?.rows) ? res.data.rows : [];
      
        // ✅ your controller returns: data.expenses
        const expenses = Array.isArray(res?.data?.expenses) ? res.data.expenses : [];
      
        renderTable(rows);
        renderExpenseSummary(expenses);
      },
    });
  }

  function renderTable(rows){
  payrollTable.clear();

    rows.forEach((row, i) => {
      payrollTable.row.add([
        i + 1,
        row.employee_id ?? '',
        row.acct_no ?? '',
        row.employee_name ?? '',
  
        row.salary ?? 0,
  
        // keep your old columns but they'll be zero unless controller provides them
        0,0,0,0,0,0,0,0,0,
  
        0,0,0,0,0,0,0,
  
        row.total_deduction ?? 0,
        row.total ?? 0
      ]);
    });
  
    payrollTable.draw();
  }

  function renderExpenseSummary(items){
    const $box = $('#expenseSummary');
    $box.empty();

    if(!items || !items.length){
      $box.hide();
      return;
    }

    items.forEach(x => {
      $box.append(`
        <div class="expense-row">
          <div class="label">${x.label ?? x.name ?? ''}</div>
          <div class="amount">${money(x.amount ?? 0)}</div>
        </div>
      `);
    });

    $box.show();
  }

});
</script>
@endpush