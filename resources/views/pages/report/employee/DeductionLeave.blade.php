@extends('layouts.app')

@section('title', 'Employees Deduction (Leave)')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Header button sizing (Employee style) ===== */
  #employee_deduction_leave .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #leaveSearch{ height:38px; }

  /* ===== Filters block (Employee style) ===== */
  .leave-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .leave-filters .form-select,
  .leave-filters .form-control{
    height:38px;
  }

  /* Prevent double scroll issue */
  #employee_deduction_leave .dataTables_wrapper,
  #employee_deduction_leave .dataTables_scroll,
  #employee_deduction_leave .dataTables_scrollBody{
    width:100% !important;
  }
  #employee_deduction_leave .dataTables_scrollBody{
    overflow: visible !important;
  }
  #leaveDeductionTable{
    width:100% !important;
    margin:0 !important;
  }
  #leaveDeductionTable th,
  #leaveDeductionTable td{
    white-space: nowrap;
    vertical-align: middle;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="employee_deduction_leave" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- ===== Header (Employee structure) ===== -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employees Deduction (Leave)</h5>
        <small class="text-muted">Filter by post period. Results update automatically.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="leaveSearch" class="form-control form-control-sm"
               placeholder="Search name..." style="width:260px;">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- ===== Filters (Employee style) ===== -->
      <div class="leave-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              @foreach([
                '01'=>'January','02'=>'February','03'=>'March','04'=>'April',
                '05'=>'May','06'=>'June','07'=>'July','08'=>'August',
                '09'=>'September','10'=>'October','11'=>'November','12'=>'December'
              ] as $val=>$label)
                <option value="{{ $val }}">{{ $label }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-2">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="filterYear">
              @php $currentYear = now()->year; @endphp
              @for($y = $currentYear; $y >= $currentYear - 8; $y--)
                <option value="{{ $y }}">{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="1">1st</option>
              <option value="15" selected>15th</option>
              <option value="30">30th</option>
            </select>
          </div>

        </div>
      </div>

      <!-- ===== Table ===== -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="leaveDeductionTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="160" class="text-center">No. of Days</th>
                <th>Remarks</th>
                <th width="220">Computation</th>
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

  function debounce(fn, delay=350){
    let t;
    return function(){
      clearTimeout(t);
      const args = arguments;
      t = setTimeout(()=>fn.apply(this,args), delay);
    }
  }

  const table = $('#leaveDeductionTable').DataTable({
    processing: true,
    paging: true,
    searching: true, // header search uses this
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets:[2], className:'text-center' }
    ]
  });

  // ✅ Select2 for filters (safe)
  const s2 = { width:'resolve', dropdownAutoWidth:false };
  if($.fn.select2){
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });
  }

  // Header search (the only search)
  $('#leaveSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const autoReload = debounce(loadLeaveDeductions, 300);
  $('#filterMonth, #filterYear, #filterCutoff').on('change', autoReload);

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    const params = new URLSearchParams({
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val(),
      search: $('#leaveSearch').val() // optional: include the header search text
    });

    window.location.href =
      '/transaction/dtr/leave-deduction/download?' + params.toString();
  });

  loadLeaveDeductions();

  function loadLeaveDeductions(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/leave-deduction/list',
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val()
      },
      successCallback: function(res){
        renderTable(res.data || []);
      },
      errorCallback: function(){
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();
    rows.forEach((r, i) => {
      table.row.add([
        i + 1,
        r.employee_name ?? r.name ?? '',
        r.no_of_days ?? r.days ?? '',
        r.remarks ?? '',
        r.computation ?? ''
      ]);
    });
    table.draw();
  }

});
</script>
@endpush