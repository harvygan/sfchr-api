@extends('layouts.app')

@section('title', 'Official Business Time Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #obSearch{
    width:260px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="dtr_official_business" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Official Business Time Report</h5>
        <small class="text-muted">Filter by date range, branch, department then print.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="obSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">From</label>
            <input type="date" class="form-control page-filter-control" id="filterFrom">
          </div>

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control page-filter-control" id="filterTo">
          </div>

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="obTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th rowspan="2" width="70">No.</th>
                <th rowspan="2" width="240">Name</th>
                <th rowspan="2" width="140">Date Filed</th>
                <th rowspan="2" width="260">Purpose</th>
                <th rowspan="2" width="180">Effectivity</th>
                <th colspan="2" class="text-center">AM</th>
                <th colspan="2" class="text-center">PM</th>
                <th rowspan="2" width="220">Superior</th>
              </tr>
              <tr>
                <th class="text-center">IN</th>
                <th class="text-center">OUT</th>
                <th class="text-center">IN</th>
                <th class="text-center">OUT</th>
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

  const s2 = { width: 'resolve', dropdownAutoWidth: false };
  if($.fn.select2){
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
  }

  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

  const table = $('#obTable').DataTable({
    deferRender: true,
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
      { targets: [5,6,7,8], className: 'text-center' }
    ]
  });

  try{
    const today = new Date().toISOString().split('T')[0];
    if(!$('#filterFrom').val()) $('#filterFrom').val(today);
    if(!$('#filterTo').val()) $('#filterTo').val(today);
  }catch(e){}

  let tmr = null;
  function debounceLoad(){
    clearTimeout(tmr);
    tmr = setTimeout(loadOB, 350);
  }

  $('#obSearch').on('keyup', debounceLoad);
  $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', loadOB);

  $('#btnPrint').on('click', () => window.print());

  loadOB();

  function loadOB(){
    $.ajax({
      url: '{{ route("report.DTRFilling.OfficialBusiness.list") }}',
      type: 'GET',
      dataType: 'json',
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
        employee: $('#obSearch').val()
      },
      success: function(res){
        renderTable(res.data || []);
      },
      error: function(xhr){
        console.log('OB LIST ERROR:', xhr.status, xhr.responseText);
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((r, i) => {
      table.row.add([
        i + 1,
        r.employee_name ?? '',
        r.date_filed ?? '',
        r.purpose ?? '',
        r.effectivity ?? '',
        r.am_in ?? '',
        r.am_out ?? '',
        r.pm_in ?? '',
        r.pm_out ?? '',
        r.superior ?? ''
      ]);
    });

    table.draw();
  }

});
</script>
@endpush