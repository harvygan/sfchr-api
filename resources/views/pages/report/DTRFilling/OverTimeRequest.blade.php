@extends('layouts.app')

@section('title', 'DTR Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* keep header actions aligned nicely  */
  .header-actions .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  /* optional: make date input  */
  .date-group .form-control{
    height: 38px; 
  }
  .date-group .input-group-text{
    height: 38px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_overtime_request" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">List of Approved Overtime</h4>
        <small class="text-muted">
          Filter by filling date to view approved overtime requests.
        </small>
      </div>

      {{-- TOP BUTTONS (like other pages) --}}
      <div class="d-flex gap-2 header-actions">
        <button class="btn btn-primary" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>
      </div>
    </div>
  </div>

  {{-- FILTERS --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="fw-semibold">
          Filter
          <span class="text-muted small ms-1">Choose filling date range</span>
        </div>
        <button class="btn btn-sm btn-outline-secondary" id="btnReset" type="button">
          <i class="bi bi-arrow-counterclockwise"></i> Reset
        </button>
      </div>

      <div class="row g-3 align-items-end">

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">Filling Date</label>
        </div>

        {{-- From --}}
        <div class="col-lg-4 col-md-5">
          <label class="form-label fw-semibold">From</label>
          <div class="input-group date-group">
            <input type="date" class="form-control" id="filterFrom">
          </div>
        </div>

        {{-- To --}}
        <div class="col-lg-4 col-md-5">
          <label class="form-label fw-semibold">To</label>
          <div class="input-group date-group">
            <input type="date" class="form-control" id="filterTo">
          </div>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-semibold mb-0">Approved Overtime List</h6>
        <span class="text-muted small">Use search to find employees</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="overtimeTable">
          <thead class="table-light">
            <tr>
              <th width="70">No.</th>
              <th>Name</th>
              <th width="160">Filing Date</th>
              <th width="170">Inclusive Date</th>
              <th>Purpose</th>
              <th width="170">Target</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const table = $('#overtimeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true
  });

  // optional default dates
  try{
    const d = new Date();
    const pad = (n)=>String(n).padStart(2,'0');
    const today = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
    $('#filterTo').val(today);
  }catch(e){}

  $('#btnView').on('click', loadOvertime);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect download/export route here'));

  $('#btnReset').on('click', function(){
    $('#filterFrom').val('');
    $('#filterTo').val('');
    loadOvertime();
  });

  // initial load
  loadOvertime();

  function loadOvertime(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/overtime/approved/list', // <-- change to your real route
      data: {
        from: $('#filterFrom').val(),
        to: $('#filterTo').val(),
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

    rows.forEach((row, i) => {
      table.row.add([
        i + 1,
        row.employee_name ?? '',
        row.filing_date ?? '',
        row.inclusive_date ?? '',
        row.purpose ?? '',
        row.target ?? ''
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
