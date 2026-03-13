@extends('layouts.app')

@section('title', 'DTR Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #otSearch{
    width:260px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="dtr_overtime_request" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">List of Approved Overtime</h5>
        <small class="text-muted">Filter by filing date then print. Use search to find an employee.</small>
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
            <div class="text-muted small">Tip: Type an employee name in the search box above.</div>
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

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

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
  });

  const today = new Date();
  const yyyy = today.getFullYear();
  const mm = String(today.getMonth() + 1).padStart(2, '0');
  const dd = String(today.getDate()).padStart(2, '0');
  const todayStr = `${yyyy}-${mm}-${dd}`;

  $('#filterFrom').val(todayStr);
  $('#filterTo').val(todayStr);

  let tmr = null;
  function debounceLoad(){
    clearTimeout(tmr);
    tmr = setTimeout(loadOvertime, 350);
  }

  $('#otSearch').on('keyup', function(){
    table.search(this.value).draw();
    debounceLoad();
  });

  $('#filterFrom, #filterTo').on('change', loadOvertime);

  $('#btnPrint').on('click', () => window.print());

  loadOvertime();

  function loadOvertime(){
    $.ajax({
      url: "{{ route('report.DTRFilling.OverTimeRequest.list') }}",
      type: "GET",
      dataType: "json",
      data: {
        from: $('#filterFrom').val(),
        to: $('#filterTo').val(),
        employee: $('#otSearch').val()
      },
      success: function(res){
        renderTable(res.data || []);
      },
      error: function(xhr){
        console.log('OT REQUEST LIST ERROR:', xhr.status, xhr.responseText);
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((row, i) => {
      table.row.add([
        i + 1,
        row.employee_name ?? 'EMID: -',
        row.filing_date ?? '-',
        row.inclusive_date ?? '-',
        row.purpose ?? '-',
        row.target ?? '-'
      ]);
    });

    table.draw();

    const kw = $('#otSearch').val();
    if (kw) {
      table.search(kw).draw(false);
    }
  }

});
</script>
@endpush