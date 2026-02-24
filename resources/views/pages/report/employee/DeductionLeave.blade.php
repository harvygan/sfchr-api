@extends('layouts.app')

@section('title', 'Employees Deduction (Leave)')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .leave-actions .btn{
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
<div class="tab-pane fade show active" id="employee_deduction_leave" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

      <div>
        <h4 class="fw-bold mb-1 text-uppercase">Employees Deduction (Leave)</h4>
        <small class="text-muted">Filter by post period and then search.</small>
      </div>

      <div class="d-flex gap-2 leave-actions">
        <button class="btn btn-primary" id="btnSearch" type="button">
          <i class="bi bi-search"></i> Search
        </button>
        <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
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
      <div class="row g-3 align-items-center">

        {{-- Month --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">Month</label>
          <select class="form-select" id="filterMonth">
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
        </div>

        {{-- Year --}}
        <div class="col-lg-2 col-md-2">
          <label class="form-label fw-semibold mb-1">Year</label>
          <select class="form-select" id="filterYear">
            @for($y = 2018; $y <= 2026; $y++)
              <option value="{{ $y }}" {{ $y==2023 ? 'selected' : '' }}>{{ $y }}</option>
            @endfor
          </select>
        </div>

        {{-- Cutoff --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">Cutoff</label>
          <select class="form-select" id="filterCutoff">
            <option value="1">1st of the Month</option>
            <option value="15" selected>15th of the Month</option>
            <option value="30">30th of the Month</option>
          </select>
        </div>

        {{-- Employee --}}
        <div class="col-lg-6 col-md-4">
          <label class="form-label fw-semibold mb-1">Employee</label>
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

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="leaveDeductionTable">
          <thead class="table-light">
            <tr>
              <th width="80">No.</th>
              <th>Name</th>
              <th width="160">No. of Days</th>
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
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const table = $('#leaveDeductionTable').DataTable({
    processing: true,
    paging: true,
    searching: false, // handled via inputs
    ordering: false,
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets:[2], className:'text-center' }
    ]
  });

  // Initial load
  loadLeaveDeductions();

  // Event bindings
  $('#btnSearch, #btnEmployeeSearch').on('click', loadLeaveDeductions);
  $('#filterMonth, #filterYear, #filterCutoff').on('change', loadLeaveDeductions);
  $('#filterEmployee').on('keypress', function(e){
    if(e.which === 13) loadLeaveDeductions();
  });

  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect Leave Deduction export route here'));

  function loadLeaveDeductions(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/leave-deduction/list', // verify your backend route
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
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
