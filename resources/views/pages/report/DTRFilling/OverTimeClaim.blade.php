@extends('layouts.app')

@section('title', 'DTR Overtime Claim')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #otSearch{
    width:260px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="dtr_overtime_claim" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">List of Approved Overtime Claims</h5>
        <small class="text-muted">Select a filing date range first, then search an employee if needed.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="otSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">Filing Date From</label>
            <input type="date" class="form-control page-filter-control" id="filterFrom">
          </div>

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control page-filter-control" id="filterTo">
          </div>

          <div class="col-lg-6 col-md-4">
            <label class="form-label fw-semibold mb-1 d-none d-md-block">&nbsp;</label>
            <div class="text-muted small">No records will load until both dates are selected.</div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="overtimeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Name</th>
                <th width="160">Filing Date</th>
                <th width="170">Inclusive Date</th>
                <th>Accomplishment</th>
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

  $.fn.dataTable.ext.errMode = 'none';

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const table = $('#overtimeTable').DataTable({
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

    ajax: function(data, callback) {

      const from = $('#filterFrom').val();
      const to = $('#filterTo').val();

      if (!from || !to) {
        callback({
          draw: data.draw,
          recordsTotal: 0,
          recordsFiltered: 0,
          data: []
        });
        return;
      }

      $.ajax({
        url: '{{ route("report.DTRFilling.OverTimeClaim.list") }}',
        type: 'GET',
        dataType: 'json',
        data: {
          draw: data.draw,
          start: data.start,
          length: data.length,
          from: from,
          to: to,
          employee: $('#otSearch').val()
        },
        success: function(res) {
          callback(res);
        },
        error: function(xhr) {
          console.log('OT CLAIM LIST ERROR:', xhr.status, xhr.responseText);
          callback({
            draw: data.draw,
            recordsTotal: 0,
            recordsFiltered: 0,
            data: []
          });
        }
      });
    },

    columns: [
      {
        data: null,
        render: function (data, type, row, meta) {
          return meta.settings._iDisplayStart + meta.row + 1;
        }
      },
      { data: 'employee_name', defaultContent: 'EMID: -' },
      { data: 'filing_date', defaultContent: '-' },
      { data: 'inclusive_date', defaultContent: '-' },
      { data: 'accomplishment', defaultContent: '-' }
    ]
  });

  /* AUTO SET TODAY DATE */

  const today = new Date();
  const yyyy = today.getFullYear();
  const mm = String(today.getMonth() + 1).padStart(2, '0');
  const dd = String(today.getDate()).padStart(2, '0');
  const todayStr = `${yyyy}-${mm}-${dd}`;

  $('#filterFrom').val(todayStr);
  $('#filterTo').val(todayStr);

  table.ajax.reload();

  /* SEARCH */

  let tmr = null;

  function debounceReload(){
    clearTimeout(tmr);
    tmr = setTimeout(function () {
      table.ajax.reload();
    }, 400);
  }

  $('#otSearch').on('keyup', debounceReload);

  $('#filterFrom, #filterTo').on('change', function () {
    table.ajax.reload();
  });

  $('#btnPrint').on('click', () => window.print());

});
</script>
@endpush