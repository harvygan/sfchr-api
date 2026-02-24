@extends('layouts.app')

@section('title', 'Official Business Time Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}"> 
<style>
  .deduction-actions .btn{
    height: 38px;
    padding: 0 14px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  .dataTables_wrapper .dataTables_paginate .paginate_button{
    padding: .25rem .6rem !important;
    margin-left: .15rem !important;
    border-radius: .4rem !important;
  }

  .dataTables_wrapper .dataTables_paginate .paginate_button.current{
    background: #0d6efd !important;
    color: #fff !important;
    border: 1px solid #0d6efd !important;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_official_business" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Official Business Time Report</h4>
        <small class="text-muted">Filter by date range, branch, department, and employee then print.</small>
      </div>

      <div class="d-flex gap-2 deduction-actions">
        <button class="btn btn-primary" id="btnSearch" type="button">
          <i class="bi bi-search"></i> Search
        </button>

        <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-end">

        {{-- From --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">From</label>
          <input type="date" class="form-control" id="filterFrom">
        </div>

        {{-- To --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">To</label>
          <input type="date" class="form-control" id="filterTo">
        </div>

        {{-- Branch --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            @foreach($branches as $branch)
              <option value="{{ $branch->id }}">{{ $branch->name }}</option>
            @endforeach
          </select>
        </div>

        {{-- Department --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
            @foreach($departments as $department)
              <option value="{{ $department->id }}">{{ $department->name }}</option>
            @endforeach
          </select>
        </div>

        {{-- Employee --}}
        <div class="col-lg-4 col-md-12">
          <label class="form-label fw-semibold">Employee</label>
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
        <h6 class="fw-semibold mb-0">Official Business List</h6>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="obTable">
          <thead class="table-light">
            <tr>
              <th rowspan="2" width="70">No.</th>
              <th rowspan="2" width="240">Name</th>
              <th rowspan="2" width="140">Date Filed</th>
              <th rowspan="2" width="260">Purpose</th>
              <th rowspan="2" width="140">Effectivity</th>
              <th colspan="2" class="text-center" width="200">AM</th>
              <th colspan="2" class="text-center" width="200">PM</th>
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
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const table = $('#obTable').DataTable({
    processing: true,
    paging: true,
    searching: false,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: [5,6,7,8], className: 'text-center' }
    ]
  });

  const today = new Date().toISOString().split('T')[0];
  $('#filterFrom').val(today);
  $('#filterTo').val(today);

  function loadOB(){
    ajaxRequest({
      method: 'GET',
      url: '{{ route("report.dtr-filling-official-business.list") }}',
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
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

  // Event bindings
  $('#btnSearch, #btnEmployeeSearch').on('click', loadOB);
  $('#filterEmployee').on('keypress', function(e){
    if(e.which === 13) loadOB();
  });

  $('#btnPrint').on('click', () => window.print());

  // Initial load
  loadOB();

});
</script>
@endpush
