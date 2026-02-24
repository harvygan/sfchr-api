@extends('layouts.app')

@section('title', 'DTR Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Header buttons */
  .header-actions .btn{
    height: 38px;
    padding: 0 14px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
  }

  /* Date input styling */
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
        <small class="text-muted">Filter by filing date or employee name to view approved overtime requests.</small>
      </div>

      {{-- Header Buttons --}}
      <div class="d-flex gap-2 header-actions">
        <button class="btn btn-primary" id="btnView" type="button">
          <i class="bi bi-search"></i> Search
        </button>

        <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER CARD --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-end">

        {{-- Filing Date From --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">Filing Date From</label>
          <input type="date" class="form-control" id="filterFrom">
        </div>

        {{-- Filing Date To --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">To</label>
          <input type="date" class="form-control" id="filterTo">
        </div>

        {{-- Employee Name --}}
        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold mb-1">Employee Name</label>
          <div class="input-group">
            <input type="text" class="form-control" id="filterEmployee" placeholder="Type name">
            <button class="btn btn-outline-secondary" type="button" id="btnEmployeeSearch">
              <i class="bi bi-search"></i>
            </button>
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
        <span class="text-muted small">Filters above control table results</span>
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
    searching: false, // disable built-in search
    ordering: false,
    lengthChange: true
  });

  // Default "To" date = today
  const d = new Date();
  const pad = (n)=>String(n).padStart(2,'0');
  const today = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
  $('#filterTo').val(today);

  // Load table data
  function loadOvertime(){

    ajaxRequest({
      method: 'GET',
      url: "{{ route('report.dtr-filling-overtime-request.list') }}", // replace with your route
      data: {
        from: $('#filterFrom').val(),
        to: $('#filterTo').val(),
        employee: $('#filterEmployee').val()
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

  // Button bindings
  $('#btnView').on('click', loadOvertime);
  $('#btnEmployeeSearch').on('click', loadOvertime);

  // Enter key triggers search
  $('#filterEmployee').on('keypress', function(e){
    if(e.which === 13) loadOvertime();
  });

  // Print
  $('#btnPrint').on('click', () => window.print());

  // Initial load
  loadOvertime();

});
</script>
@endpush
