@extends('layouts.app')

@section('title', 'Leave Credit Monthly')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit_monthly" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Leave Credit Monthly</h4>
        <small class="text-muted">Monthly leave credits (Vacation Leave / Sick Leave)</small>
      </div>
    </div>
  </div>

  {{-- FILTER BAR (Department / Month / Year + Refresh) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-end">

        <div class="col-lg-5 col-md-6">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
        </div>

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">Month</label>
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

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">Year</label>
          <select class="form-select" id="filterYear">
            @for($y = date('Y'); $y >= 2014; $y--)
              <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>{{ $y }}</option>
            @endfor
          </select>
        </div>

        <div class="col-lg-3 col-md-12">
          <label class="form-label fw-semibold d-none d-lg-block">&nbsp;</label>
          <div class="d-flex justify-content-lg-start lc-actions">
            <button class="btn btn-success fw-semibold" id="btnRefresh" type="button">
              <i class="bi bi-arrow-clockwise"></i> Refresh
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
        <table class="table table-hover align-middle w-100" id="leaveCreditMonthlyTable">
          <thead class="table-light">
            <tr>
              <th width="90">No.</th>
              <th>Name</th>
              <th width="220">Vacation Leave</th>
              <th width="220">Sick Leave</th>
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

  const table = $('#leaveCreditMonthlyTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets: [2,3], className: 'lc-num' }
    ]
  });

  $('#btnRefresh').on('click', loadMonthly);
  $('#filterDepartment, #filterMonth, #filterYear').on('change', loadMonthly);

  // initial
  loadMonthly();

  function loadMonthly(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/monthly/list', // <-- change to your real route
      data: {
        department: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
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
        r.employee_name ?? '',
        r.vacation_leave ?? r.vl ?? 0,
        r.sick_leave ?? r.sl ?? 0,
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
