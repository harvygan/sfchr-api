@extends('layouts.app')

@section('title', 'DTR Post - Salary Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #dtr_salary_deduction .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* stop DataTables wrapper from causing spill */
  #dtr_salary_deduction .dataTables_wrapper,
  #dtr_salary_deduction .dataTables_scroll,
  #dtr_salary_deduction .dataTables_scrollBody{
    width:100% !important;
  }
  #dtr_salary_deduction .dataTables_scrollBody{
    overflow: visible !important; /* let OUR wrapper handle scroll */
  }

  /* table sizing */
  #deductionTable{
    width:100% !important;
    margin:0 !important;
  }
  #deductionTable th, #deductionTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Employee style) ===== */
  .dsd-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .dsd-filters .form-select,
  .dsd-filters .form-control{
    height:38px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_salary_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR POST - Salary Deduction</h5>
        <small class="text-muted">Select post period then view, download, or print salary deduction details.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-primary btn-sm px-3" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Employee-style block) -->
      <div class="dsd-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth" style="min-width:160px;">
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
              <select class="form-select" id="filterYear" name="year" style="min-width:120px;">
                @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                  <option value="{{ $year }}">{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="1">1st of the Month</option>
              <option value="15" selected>15th of the Month</option>
              <option value="30">End of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <!-- Table (Employee structure: table-responsive + table-scroll) -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="deductionTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="220" class="text-end">Amount</th>
                <th>Deduction</th>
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

  const money = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return (isNaN(n) ? 0 : n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  const table = $('#deductionTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets: [2], className: 'text-end', render: d => money(d) }
    ]
  });

  // optional: set to current month/year
  try {
    const d = new Date();
    $('#filterMonth').val(String(d.getMonth() + 1).padStart(2,'0'));
    $('#filterYear').val(String(d.getFullYear()));
  } catch(e){}

  $('#btnView').on('click', loadDeductions);
  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    window.location = '/report/dtr-post-deduction-salary/download?' + $.param({
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val()
    });
  });

  // auto reload on filter change (employee pattern)
  $('#filterMonth, #filterYear, #filterCutoff').on('change', loadDeductions);

  // initial load
  loadDeductions();

  function loadDeductions(){
    $.ajax({
      url: '/report/dtr-post-deduction-salary/list',
      type: 'GET',
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
      },
      success: function(res){
        renderTable(res.data || []);
      },
      error: function(){
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((row, i) => {
      table.row.add([
        i + 1,
        row.employee_name ?? '',
        row.amount ?? 0,
        row.deduction_name ?? '',
      ]);
    });

    table.draw();
  }

});
</script>
@endpush