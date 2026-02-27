@extends('layouts.app')

@section('title', 'DTR Post - Salary Overtime')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #dtr_salary_overtime .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  .ot-action-btn{
    width:34px; height:34px; padding:0;
    display:inline-flex; align-items:center; justify-content:center;
  }

  /* stop DataTables wrapper from causing spill */
  #dtr_salary_overtime .dataTables_wrapper,
  #dtr_salary_overtime .dataTables_scroll,
  #dtr_salary_overtime .dataTables_scrollBody{
    width:100% !important;
  }
  #dtr_salary_overtime .dataTables_scrollBody{
    overflow: visible !important; /* let OUR wrapper handle scroll */
  }

  /* table sizing */
  #overtimeTable{
    width:100% !important;
    margin:0 !important;
  }
  #overtimeTable th, #overtimeTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Employee style) ===== */
  .ot-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .ot-filters .form-select,
  .ot-filters .form-control{
    height:38px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_salary_overtime" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR POST - Salary Overtime</h5>
        <small class="text-muted">Select post period and cutoff, then view, download, or print overtime list.</small>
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
      <div class="ot-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-5 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth" style="min-width:160px;">
                @for($m = 1; $m <= 12; $m++)
                  <option value="{{ $m }}">{{ date('F', mktime(0,0,0,$m,1)) }}</option>
                @endfor
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear" style="min-width:140px;">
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
              <option value="15">15th of the Month</option>
              <option value="30" selected>30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-12 d-flex justify-content-lg-end">
            <button class="btn btn-outline-secondary btn-sm px-3" id="btnReset" type="button">
              <i class="bi bi-arrow-counterclockwise"></i> Reset
            </button>
          </div>

        </div>
      </div>

      <!-- Table (Employee structure: table-responsive + table-scroll) -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="overtimeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="200" class="text-end">Amount</th>
                <th width="200">Benefits</th>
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
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const table = $('#overtimeTable').DataTable({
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
      { targets:[2], className:'text-end', render: d => money(d) },
      { targets:[4], className:'text-center', orderable:false, searchable:false }
    ]
  });

  function loadOvertime() {
    $.ajax({
      url: "{{ route('report.DTRPost.OvertimeSalary.list') }}",
      method: "GET",
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
      },
      success: function (res) {
        renderTable(res.data || []);
      },
      error: function(){
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((row, index) => {
      table.row.add([
        index + 1,
        row.employee_name ?? '',
        toNum(row.amount ?? 0),
        row.benefit_name ?? 'Overtime',
        `
          <div class="d-flex justify-content-center gap-1">
            <button type="button" class="btn btn-sm btn-warning ot-action-btn" onclick="editOvertime(${row.id})" title="Edit">
              <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-danger ot-action-btn" onclick="deleteOvertime(${row.id})" title="Delete">
              <i class="bi bi-trash"></i>
            </button>
          </div>
        `
      ]);
    });

    table.draw();
  }

  // VIEW
  $('#btnView').on('click', loadOvertime);

  // PRINT
  $('#btnPrint').on('click', () => window.print());

  // DOWNLOAD
  $('#btnDownload').on('click', function(){
    const month  = $('#filterMonth').val();
    const year   = $('#filterYear').val();
    const cutoff = $('#filterCutoff').val();

    if (!month || !year || !cutoff) {
      alert('Please select filters first.');
      return;
    }

    const params = new URLSearchParams({ month, year, cutoff });
    window.location.href = "{{ route('report.DTRPost.OvertimeSalary.download') }}?" + params.toString();
  });

  // RESET
  $('#btnReset').on('click', function(){
    $('#filterMonth').val('1');
    $('#filterYear').val('{{ now()->year }}');
    $('#filterCutoff').val('30');
    loadOvertime();
  });

  // Auto reload on filter change (employee pattern)
  $('#filterMonth, #filterYear, #filterCutoff').on('change', loadOvertime);

  loadOvertime();
});

function editOvertime(id){
  console.log('Edit', id);
}

function deleteOvertime(id){
  console.log('Delete', id);
}
</script>
@endpush