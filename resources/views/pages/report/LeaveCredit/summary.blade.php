@extends('layouts.app')

@section('title', 'Leave Credit Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit_summary" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Leave Credit Summary</h4>
        <small class="text-muted">Summary of leave credits by employee</small>
      </div>
    </div>
  </div>

  {{-- FILTER BAR (Branch / Department / Year + Refresh button) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-end">

        <div class="col-lg-3 col-md-6">
          <label class="form-label fw-semibold">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
          </select>
        </div>

        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
        </div>

        <div class="col-lg-2 col-md-4">
          <label class="form-label fw-semibold">Year</label>
          <select class="form-select" id="filterYear">
            <option value="2026" selected>2026</option>
            <option value="2025">2025</option>
            <option value="2024">2024</option>
            <option value="2023">2023</option>
            <option value="2022">2022</option>
          </select>
        </div>

        <div class="col-lg-3 col-md-8">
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
        <table class="table table-hover align-middle w-100" id="leaveCreditSummaryTable">
          <thead class="table-light">
            <tr>
              <th width="70">No.</th>
              <th>Name</th>
              <th width="130">2025<br>Rem.<br>VL</th>
              <th width="130">2025<br>Rem.<br>SL</th>
              <th width="140">Monthly<br>VL</th>
              <th width="140">Monthly<br>SL</th>
              <th width="150">Annually</th>
              <th width="130">Total</th>
              <th width="130">Used<br>VL</th>
              <th width="130">Used<br>SL</th>
              <th width="140">Rem.<br>Leave</th>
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

  const toNum = v => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const table = $('#leaveCreditSummaryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: true,        // screenshot shows sorting arrows
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets: [2,3,4,5,6,7,8,9,10], className: 'lc-num' }
    ]
  });

  $('#btnRefresh').on('click', loadSummary);

  // optional: auto reload when filters change
  $('#filterBranch, #filterDepartment, #filterYear').on('change', loadSummary);

  // initial load
  loadSummary();

  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/summary/list', // <-- change to your real route
      data: {
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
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
        toNum(r.prev_rem_vl ?? r.rem_vl_2025 ?? 0),
        toNum(r.prev_rem_sl ?? r.rem_sl_2025 ?? 0),
        toNum(r.monthly_vl ?? 0),
        toNum(r.monthly_sl ?? 0),
        toNum(r.annually ?? 0),
        toNum(r.total ?? 0),
        toNum(r.used_vl ?? 0),
        toNum(r.used_sl ?? 0),
        toNum(r.rem_leave ?? r.remaining_leave ?? 0),
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
