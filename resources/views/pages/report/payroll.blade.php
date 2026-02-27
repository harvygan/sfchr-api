@extends('layouts.app')

@section('title', 'Payroll')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<!-- DataTables FixedColumns -->
<link rel="stylesheet" href="https://cdn.datatables.net/fixedcolumns/4.3.0/css/fixedColumns.dataTables.min.css">


<style>
  /* ===== Match header/action sizing ===== */
  #payroll .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #payrollSearch{ height:38px; }

  #payroll .dataTables_wrapper{
    width: 100% !important;
  }
  
  .pr-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .pr-filters .form-select,
  .pr-filters .form-control{ height:38px; }

  table.dataTable thead th,
  table.dataTable tbody td{
    white-space: nowrap;
  }

  /* hide scroll foot (extra bar) */
  #payroll .dataTables_scrollFoot,
  #payroll .dataTables_scrollFootInner{
    display:none !important;
    height:0 !important;
    overflow:hidden !important;
  }

  /* stacking */
  #payroll .dataTables_scrollHead{ position: relative; z-index: 20 !important; }
  #payroll .dataTables_scrollBody{ position: relative; z-index: 1 !important; }

  #payroll .dtfc-fixed-left,
  #payroll .dtfc-fixed-right{
    z-index: 30 !important;
    background:#fff;
  }

  #payroll .dtfc-fixed-left .dataTables_scrollHead,
  #payroll .dtfc-fixed-right .dataTables_scrollHead{
    z-index: 40 !important;
  }

  #payroll table.dataTable thead th{
    background:#f8fafc;
  }
  
  #payroll .dataTables_scrollHead {
  position: sticky;
  top: 0;
  z-index: 60;
  background: #f8fafc;
}

  /* ==========================================================
     ✅ STICKY TOTAL ROW (always visible, not scroll away)
     We will use <tfoot>, then make it sticky at bottom.
  ========================================================== */
  #payroll .dataTables_scrollBody tfoot td{
    position: sticky;
    bottom: 0;
    z-index: 25;
    background: #ffffff;
    border-top: 2px solid rgba(15,23,42,.18);
    box-shadow: 0 -6px 10px rgba(15,23,42,.06);
    font-weight: 700;
  }

  /* make sure tfoot background is consistent */
  #payroll table.dataTable tfoot td{
    background:#fff;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="payroll" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll</h5>
        <small class="text-muted">Monthly payroll computed from Benefits & Deductions master tables.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="payrollSearch" class="form-control form-control-sm"
               placeholder="Search employee / acct / id..." style="width:260px;">

        <button class="btn btn-success btn-sm px-3" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters -->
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
                @foreach([
                  '01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June',
                  '07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'
                ] as $val=>$label)
                  <option value="{{ $val }}" @selected($val === now()->format('m'))>{{ $label }}</option>
                @endforeach
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                  <option value="{{ $year }}" @selected($year === $currentYear)>{{ $year }}</option>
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

      <!-- Table -->
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="payrollTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="120">ID</th>
              <th width="160">Acct #</th>
              <th width="260">Name</th>
              <th width="140" class="text-end">Salary</th>

              @foreach($benefitCols as $b)
                <th class="text-end" data-ben="{{ $b['id'] }}">{{ $b['name'] }}</th>
              @endforeach

              @foreach($deductionCols as $d)
                <th class="text-end" data-ded="{{ $d['id'] }}">{{ $d['name'] }}</th>
              @endforeach

              <th width="170" class="text-end">Total Deduction</th>
              <th width="150" class="text-end">Total</th>
            </tr>
          </thead>

          <tbody></tbody>

          <!-- ✅ Sticky total row lives here (tfoot), not in tbody -->
          <tfoot>
            <tr class="total-row">
              <td></td><td></td><td></td>
              <td class="text-center">Total</td>
              <td class="text-end"></td>

              {{-- placeholders for benefits+deductions --}}
              @foreach($benefitCols as $b)
                <td></td>
              @endforeach
              @foreach($deductionCols as $d)
                <td></td>
              @endforeach

              <td class="text-end"></td>
              <td class="text-end"></td>
            </tr>
          </tfoot>
        </table>
      </div>

      <div class="expense-summary" id="expenseSummary" style="display:none;"></div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.datatables.net/fixedcolumns/4.3.0/js/dataTables.fixedColumns.min.js"></script>
<script src="https://cdn.datatables.net/fixedheader/3.4.0/js/dataTables.fixedHeader.min.js"></script>


<script>
$(document).ready(function(){

  const BENEFIT_COLS   = @json($benefitCols);
  const DEDUCTION_COLS = @json($deductionCols);
  
// Initialize ALL filters Select2

const select2Config = {
  width: 'resolve',          // ✅ important (NOT '100%')
  dropdownAutoWidth: false   // ✅ prevents full-screen stretching
};

// Branch (optional)
$('#filterBranch').select2({
  ...select2Config,
  placeholder: 'All Branch',
  allowClear: true
});

// Department (optional)
$('#filterDepartment').select2({
  ...select2Config,
  placeholder: 'All Department',
  allowClear: true
});

// Month (required, no clear)
$('#filterMonth').select2({
  ...select2Config,
  minimumResultsForSearch: Infinity
});

// Year (required, no clear)
$('#filterYear').select2({
  ...select2Config,
  minimumResultsForSearch: Infinity
});

// Cutoff (required, no clear)
$('#filterCutoff').select2({
  ...select2Config,
  minimumResultsForSearch: Infinity
});


  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };
  
  

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{
      minimumFractionDigits:2,
      maximumFractionDigits:2
    });

  const salaryIdx   = 4;
  const benStart    = 5;
  const dedStart    = benStart + BENEFIT_COLS.length;
  const totalDedIdx = dedStart + DEDUCTION_COLS.length;
  const totalIdx    = totalDedIdx + 1;

  const moneyTargets = [];
  for(let i = salaryIdx; i <= totalIdx; i++) moneyTargets.push(i);

  const payrollTable = $('#payrollTable').DataTable({
    deferRender: true,
    processing: false,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    pageLength: 5,
    lengthMenu: [[5], [5]],

    scrollX: true,
scrollCollapse: true,

    fixedColumns: {
      leftColumns: 5,
      rightColumns: 2
    },

    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",

    columnDefs: [
      { targets: moneyTargets, className:'text-end', render: d => money(d) }
    ],

    drawCallback: function(){
      const api = this.api();

      const sumDed = api.column(totalDedIdx,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);
      const sumTot = api.column(totalIdx,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);

      // ✅ update tfoot cells (last 2 cells)
      const $tfoot = $(api.table().footer());
      const $cells = $tfoot.find('tr.total-row td');

      // last 2 columns are: total deduction, total
      $cells.eq($cells.length - 2).html(money(sumDed));
      $cells.eq($cells.length - 1).html(money(sumTot));
    }
  });

  payrollTable.on('draw', function(){
    if (payrollTable.fixedColumns) payrollTable.fixedColumns().relayout();
  });

  $('#payrollSearch').on('keyup', function(){
    payrollTable.search(this.value).draw();
  });

  $('#btnPrint').on('click', () => window.print());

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

  $('#filterBranch, #filterDepartment, #filterMonth, #filterYear, #filterCutoff, #filterOnHold')
    .on('change', loadPayroll);

  loadPayroll();

  function loadPayroll(){
    ajaxRequest({
      method: 'GET',
      url: "{{ route('report.payroll.list') }}",
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
      },
      successCallback: function(res){
        const ok = (res?.success === true) || (res?.status === true);

        if(!ok){
          renderTable([]);
          renderExpenseSummary([]);
          return;
        }

        const rows     = Array.isArray(res?.data?.rows) ? res.data.rows : [];
        const expenses = Array.isArray(res?.data?.expenses) ? res.data.expenses : [];

        renderTable(rows);
        renderExpenseSummary(expenses);
      }
    });
  }

  function renderTable(rows){
    payrollTable.clear();

    rows.forEach((row, i) => {
      const cells = [];

      cells.push(i + 1);
      cells.push(row.employee_id ?? '');
      cells.push(row.acct_no ?? '');
      cells.push(row.employee_name ?? '');
      cells.push(row.salary ?? 0);

      BENEFIT_COLS.forEach(b => cells.push(row?.benefits?.[b.id] ?? 0));
      DEDUCTION_COLS.forEach(d => cells.push(row?.deductions?.[d.id] ?? 0));

      cells.push(row.total_deduction ?? 0);
      cells.push(row.total ?? 0);

      payrollTable.row.add(cells);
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