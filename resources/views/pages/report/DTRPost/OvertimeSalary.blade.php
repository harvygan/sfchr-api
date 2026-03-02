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

  /* header search */
  #otSearch{
    height:38px;
    width:260px;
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
    overflow: visible !important;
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

  /* ✅ Keep month+year in one line nicely */
  .ot-period{
    display:flex;
    gap:.5rem;
    flex-wrap:nowrap;
    align-items:center;
  }
  .ot-period .form-select{ min-width: 140px; }

  @media (max-width: 576px){
    .ot-period{ flex-wrap:wrap; }
    .ot-period .form-select{ width:100%; }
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
        <small class="text-muted">Select post period and cutoff, then download or print overtime list.</small>
      </div>

      <!-- ✅ Search restored + Buttons -->
      <div class="d-flex align-items-center gap-2">
        <input type="text" id="otSearch" class="form-control form-control-sm" placeholder="Search employee...">

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters -->
      <div class="ot-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-5 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <div class="ot-period">
              <select class="form-select" id="filterMonth">
                @for($m = 1; $m <= 12; $m++)
                  <option value="{{ $m }}">{{ date('F', mktime(0,0,0,$m,1)) }}</option>
                @endfor
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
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

          <!-- ✅ Reset removed -->
        </div>
      </div>

      <!-- Table -->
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

  // ===== Select2 (Employee style) =====
  const s2 = { width: 'resolve', dropdownAutoWidth: false };

  if ($.fn.select2) {
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });
  }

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

  // ✅ Header Search connected to DataTables
  $('#otSearch').on('keyup', function(){
    table.search(this.value).draw();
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
      const id = row.id ?? '';
      table.row.add([
        index + 1,
        row.employee_name ?? '',
        toNum(row.amount ?? 0),
        row.benefit_name ?? 'Overtime',
        `
          <div class="d-flex justify-content-center gap-1">
            <button type="button" class="btn btn-sm btn-warning ot-action-btn" onclick="editOvertime('${id}')" title="Edit">
              <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-danger ot-action-btn" onclick="deleteOvertime('${id}')" title="Delete">
              <i class="bi bi-trash"></i>
            </button>
          </div>
        `
      ]);
    });

    table.draw();
  }

  // ✅ Set defaults properly (current month/year + cutoff 30)
  try{
    const d = new Date();
    $('#filterMonth').val(String(d.getMonth()+1)).trigger('change');
    $('#filterYear').val(String(d.getFullYear())).trigger('change');
  }catch(e){}
  $('#filterCutoff').val('30').trigger('change');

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

  // Auto reload
  $('#filterMonth, #filterYear, #filterCutoff').on('change', loadOvertime);

  loadOvertime();
});

// keep global (called by onclick)
function editOvertime(id){
  console.log('Edit', id);
}

function deleteOvertime(id){
  console.log('Delete', id);
}
</script>
@endpush