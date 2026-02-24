@extends('layouts.app')

@section('title', 'DTR Filing Leave')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .deduction-actions .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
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
<div class="tab-pane fade show active" id="dtr_filing_leave" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1 text-uppercase">DTR FILING - LEAVE REPORT</h4>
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
          <div class="input-group">
            <input type="date" class="form-control" id="filterFrom">
          </div>
        </div>

        {{-- To --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">To</label>
          <div class="input-group">
            <input type="date" class="form-control" id="filterTo">
          </div>
        </div>

        {{-- Branch --}}
        <div class="col-lg-2 col-md-3">
          <lab class="form-label fw-semibold">Branch</label>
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
          <label class="form-label fw-semibold">Employee Name</label>
          <div class="input-group">
            <input type="text" class="form-control" id="filterEmployee" placeholder="Employee Name">
            <button class="btn btn-outline-secondary" type="button" id="btnEmployeeSearch" title="Search employee">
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
        <h6 class="fw-semibold mb-0">Leave Filing List</h6>
        <span class="text-muted small">Use search box to filter results</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="leaveTable">
          <thead class="table-light">
            <tr>
              <th width="70">No.</th>
              <th>Name</th>
              <th width="160">Filing Date</th>
              <th>Purpose</th>
              <th width="160">Date From</th>
              <th width="160">Date To</th>
              <th width="140">No of Day(s)</th>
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

  const table = $('#leaveTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    lengthChange: true
  });

  // Default dates to today
  const today = new Date().toISOString().split('T')[0];
  $('#filterFrom').val(today);
  $('#filterTo').val(today);

  // Load data
  function loadLeaves() {
    $.ajax({
      url: '{{ route("report.dtr-filling-leave.list") }}',
      type: 'GET',
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
        employee: $('#filterEmployee').val()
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
    rows.forEach((r, i) => {
      table.row.add([
        i + 1,
        r.employee_name,
        r.filing_date,
        r.purpose,
        r.date_from,
        r.date_to,
        r.no_of_days
      ]);
    });
    table.draw();
  }

  // Event handlers
  $('#btnSearch, #btnEmployeeSearch').click(loadLeaves);

  $('#btnPrint').click(function(){
    window.print();
  });

  // Initial load
  loadLeaves();

});
</script>
@endpush
