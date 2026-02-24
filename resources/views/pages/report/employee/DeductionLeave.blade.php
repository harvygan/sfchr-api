@extends('layouts.app')

@section('title', 'Employees Deduction (Leave)')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="employee_deduction_leave" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1 text-uppercase">Employees Deduction (Leave)</h4>
      </div>

      {{-- Buttons at the TOP RIGHT --}}
      <div class="d-flex gap-2 leave-actions">
        <button class="btn btn-primary" id="btnView" type="button">
          <i class="bi bi-search"></i> View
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

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-0">Post Period</label>
        </div>

        {{-- Month --}}
        <div class="col-lg-2 col-md-3">
          <select class="form-select" id="filterMonth">
            <option value="01">January</option>
            <option value="02" selected>February</option>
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
          <select class="form-select" id="filterYear">
            <option value="2026">2026</option>
            <option value="2025">2025</option>
            <option value="2024">2024</option>
            <option value="2023" selected>2023</option>
            <option value="2022">2022</option>
            <option value="2021">2021</option>
            <option value="2020">2020</option>
            <option value="2019">2019</option>
            <option value="2018">2018</option>
          </select>
        </div>

        {{-- Cutoff --}}
        <div class="col-lg-4 col-md-4">
          <select class="form-select" id="filterCutoff">
            <option value="1">1st of the Month</option>
            <option value="15" selected>15th of the Month</option>
            <option value="30">30th of the Month</option>
          </select>
        </div>

        {{-- Reset --}}
        <div class="col-lg-2 col-md-12 d-flex justify-content-lg-end">
          <button class="btn btn-sm btn-outline-secondary" id="btnReset" type="button">
            <i class="bi bi-arrow-counterclockwise"></i> Reset
          </button>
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
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets:[2], className:'text-center' }
    ]
  });

  $('#btnView').on('click', loadLeaveDeductions);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect Leave Deduction export route here'));

  $('#btnReset').on('click', function () {
    $('#filterMonth').val('02');
    $('#filterYear').val('2023');
    $('#filterCutoff').val('15');
    loadLeaveDeductions();
  });

  // initial
  loadLeaveDeductions();

  function loadLeaveDeductions(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/leave-deduction/list', // <-- change to your real route
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
      },
      successCallback: function(res){
        render(res.data || []);
      },
      errorCallback: function(){
        render([]);
      }
    });
  }

  function render(rows){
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
