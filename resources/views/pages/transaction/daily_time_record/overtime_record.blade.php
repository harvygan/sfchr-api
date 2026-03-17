@extends('layouts.app')

@section('title', 'Overtime Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #otSearch{
    width:260px;
  }

  #overtimerecord .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #overtimerecord .dataTables_wrapper,
  #overtimerecord .dataTables_scroll,
  #overtimerecord .dataTables_scrollBody{
    width:100% !important;
  }

  #overtimerecord .dataTables_scrollBody{
    overflow:visible !important;
  }

  #otTable{
    width:100% !important;
    margin:0 !important;
  }

  #otTable th,
  #otTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .ot-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .ot-filters .form-select,
  .ot-filters .form-control{
    height:38px;
  }

  .ot-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .ot-num{
    text-align:center;
    font-variant-numeric:tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="overtimerecord" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Overtime Record</h5>
        <small class="text-muted">Monitor employee overtime counts per monthly period.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="otSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="ot-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="otBranch">
              <option value="">All Branch</option>
              @foreach($branches as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="otDepartment">
              <option value="">All Department</option>
              @foreach($departments as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="otMonth">
              @php
                $months = [
                  1 => 'January',
                  2 => 'February',
                  3 => 'March',
                  4 => 'April',
                  5 => 'May',
                  6 => 'June',
                  7 => 'July',
                  8 => 'August',
                  9 => 'September',
                  10 => 'October',
                  11 => 'November',
                  12 => 'December'
                ];
                $curM = (int) date('n');
                $curY = (int) date('Y');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="otYear">
              @for($y = $curY - 10; $y <= $curY; $y++)
                <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="otCutoff">
              <option value="15" selected>15th of the Month</option>
              <option value="30">30th of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="otTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="120">Em ID</th>
              <th>Name</th>
              <th width="160" class="text-center">No. of OT</th>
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

  const loadUrl = @json(route('transaction.daily_time_record.overtime_record.load'));

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const otTable = $('#otTable').DataTable({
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
    pageLength: 10,
    language: {
      emptyTable: 'No overtime records found.'
    },
    columnDefs: [
      { targets: [3], className: 'ot-num' }
    ]
  });

  const s2Base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  if ($.fn.select2) {
    $('#otBranch').select2({
      ...s2Base,
      placeholder: 'All Branch',
      allowClear: true
    });

    $('#otDepartment').select2({
      ...s2Base,
      placeholder: 'All Department',
      allowClear: true
    });

    $('#otMonth').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });

    $('#otYear').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });

    $('#otCutoff').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });
  }

  $('#otSearch').on('keyup', function () {
    otTable.search(this.value).draw();
  });

  $('#otBranch, #otDepartment, #otMonth, #otYear, #otCutoff').on('change', function () {
    loadOtRecord();
  });

  loadOtRecord();

  function getOtFilters() {
    return {
      branch: $('#otBranch').val(),
      department: $('#otDepartment').val(),
      month: $('#otMonth').val(),
      year: $('#otYear').val(),
      cutoff: $('#otCutoff').val()
    };
  }

  function loadOtRecord() {
    ajaxRequest({
      method: 'GET',
      url: loadUrl,
      data: getOtFilters(),
      successCallback: function (res) {
        const list = res.data?.list || res.list || res.data || [];

        const rows = list.map(function (r, idx) {
          return [
            idx + 1,
            escapeHtml(r.emp_id ?? r.em_id ?? r.employee_id ?? ''),
            escapeHtml(r.name ?? r.emp_name ?? r.employee_name ?? ''),
            escapeHtml(r.no_ot ?? r.ot_count ?? r.total_ot ?? 0)
          ];
        });

        otTable.clear().rows.add(rows).draw(false);
        otTable.columns.adjust().draw(false);
      },
      errorCallback: function () {
        otTable.clear().draw(false);
        Swal.fire('Error', 'Unable to load overtime record.', 'error');
      }
    });
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

});
</script>
@endpush