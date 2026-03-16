@extends('layouts.app')

@section('title', 'Leave Credit Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lcsSearch{
    width:280px;
  }

  .lcs-num{
    text-align:right;
    font-variant-numeric: tabular-nums;
  }

  #leaveCreditSummaryTable thead th{
    vertical-align: bottom;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Summary</h5>
        <small class="text-muted">Summary of leave credits by employee • Filterable • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lcsSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnRefresh" type="button">
          <i class="bi bi-arrow-clockwise"></i> Refresh
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @isset($branches)
                @foreach($branches as $branch)
                  <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                @endforeach
              @endisset
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @isset($departments)
                @foreach($departments as $department)
                  <option value="{{ $department->id }}">{{ $department->name }}</option>
                @endforeach
              @endisset
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear">
              @for($y = $currentYear; $y >= $currentYear - 10; $y--)
                <option value="{{ $y }}" {{ $y == $currentYear ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Use the search box on the header to filter names fast.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="leaveCreditSummaryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="320">Name</th>
                <th width="130" class="text-end" id="thPrevRemVl">{{ now()->year - 1 }}<br>Rem.<br>VL</th>
                <th width="130" class="text-end" id="thPrevRemSl">{{ now()->year - 1 }}<br>Rem.<br>SL</th>
                <th width="140" class="text-end">Monthly<br>VL</th>
                <th width="140" class="text-end">Monthly<br>SL</th>
                <th width="150" class="text-end">Annually</th>
                <th width="130" class="text-end">Total</th>
                <th width="130" class="text-end">Used<br>VL</th>
                <th width="130" class="text-end">Used<br>SL</th>
                <th width="140" class="text-end">Rem.<br>Leave</th>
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

  const numFmt = (v) => {
    const n = toNum(v);

    if (n === 0) {
      return '0';
    }

    return n.toLocaleString(undefined, {
      minimumFractionDigits: 3,
      maximumFractionDigits: 3
    });
  };

  const table = $('#leaveCreditSummaryTable').DataTable({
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
      { targets: [2,3,4,5,6,7,8,9,10], className: 'text-end lcs-num', render: d => numFmt(d) },
      { targets: [0], className: 'text-start' },
      { targets: [1], className: 'text-start' },
    ],
    drawCallback: function () {
      $('#leaveCreditSummaryTable tbody tr.total-row').remove();

      const api = this.api();

      const sumTotal = api.column(7, { page: 'current' }).data()
        .reduce((a, b) => toNum(a) + toNum(b), 0);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td class="text-center fw-semibold">TOTAL</td>
          <td></td><td></td><td></td><td></td><td></td>
          <td class="text-end fw-semibold">${numFmt(sumTotal)}</td>
          <td></td><td></td><td></td>
        </tr>
      `);
    }
  });

  $('#lcsSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const select2Config = { width: 'resolve', dropdownAutoWidth: false };

  if ($.fn.select2) {
    $('#filterBranch').select2({
      ...select2Config,
      placeholder: 'All Branch',
      allowClear: true
    });

    $('#filterDepartment').select2({
      ...select2Config,
      placeholder: 'All Department',
      allowClear: true
    });

    $('#filterYear').select2({
      ...select2Config,
      minimumResultsForSearch: Infinity
    });
  }

  loadSummary();

  $('#filterBranch, #filterDepartment, #filterYear').on('change', loadSummary);
  $('#btnRefresh').on('click', loadSummary);

  $('#btnDownload').on('click', function () {
    window.location = "{{ route('report.LeaveCredit.summary.download') }}?" + buildParams();
  });

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      year: $('#filterYear').val(),
    });
  }

  function loadSummary(){
    const year = Number($('#filterYear').val());

    $('#thPrevRemVl').html((year - 1) + '<br>Rem.<br>VL');
    $('#thPrevRemSl').html((year - 1) + '<br>Rem.<br>SL');

    ajaxRequest({
      method: 'GET',
      url: "{{ route('report.LeaveCredit.summary.list') }}",
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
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
        toNum(r.prev_rem_vl ?? 0),
        toNum(r.prev_rem_sl ?? 0),
        toNum(r.monthly_vl ?? 0),
        toNum(r.monthly_sl ?? 0),
        toNum(r.annually ?? 0),
        toNum(r.total ?? 0),
        toNum(r.used_vl ?? 0),
        toNum(r.used_sl ?? 0),
        toNum(r.rem_leave ?? 0),
      ]);
    });

    table.draw();
  }

});
</script>
@endpush