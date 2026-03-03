@extends('layouts.app')

@section('title', 'Leave Credits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #leave_credits .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* header search */
  #lcSearch{
    height:38px;
    width:260px;
  }

  /* stop DataTables wrapper from causing spill */
  #leave_credits .dataTables_wrapper,
  #leave_credits .dataTables_scroll,
  #leave_credits .dataTables_scrollBody{
    width:100% !important;
  }
  #leave_credits .dataTables_scrollBody{
    overflow: visible !important;
  }

  /* table sizing */
  #leaveCreditsTable{
    width:100% !important;
    margin:0 !important;
  }
  #leaveCreditsTable th, #leaveCreditsTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block ===== */
  .lc-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .lc-filters .form-select,
  .lc-filters .form-control{
    height:38px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credits" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR POST - Leave Credits</h5>
        <small class="text-muted">Select post period then download or print leave credit balances.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lcSearch" class="form-control form-control-sm" placeholder="Search employee...">

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="lc-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <div class="d-flex gap-2">

              <select class="form-select" id="filterMonth" style="min-width:160px;">
                <option value="" selected>All Month</option>
                @foreach([
                  '01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May',
                  '06'=>'June','07'=>'July','08'=>'August','09'=>'September','10'=>'October',
                  '11'=>'November','12'=>'December'
                ] as $k=>$m)
                  <option value="{{ $k }}">{{ $m }}</option>
                @endforeach
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear" style="min-width:140px;">
                <option value="" selected>All Year</option>
                @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                  <option value="{{ $year }}">{{ $year }}</option>
                @endfor
              </select>

            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="leaveCreditsTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="220" class="text-end">Sick Leave</th>
                <th width="220" class="text-end">Vacation Leave</th>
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

  const fmt = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const s2 = { width: 'resolve', dropdownAutoWidth: false };

  if ($.fn.select2) {
    $('#filterMonth').select2({ ...s2, placeholder:'All Month', allowClear:true, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, placeholder:'All Year', allowClear:true, minimumResultsForSearch: Infinity });
  }

  const table = $('#leaveCreditsTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets: [2,3], className: 'text-end', render: d => fmt(d) }
    ],
    drawCallback: function () {
      $('#leaveCreditsTable tbody tr.total-row').remove();

      const api = this.api();
      const sumCol = (i) => api.column(i,{page:'current'}).data()
        .reduce((a,b)=>toNum(a)+toNum(b),0);

      const sumSL = sumCol(2);
      const sumVL = sumCol(3);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td class="text-center fw-semibold">TOTAL</td>
          <td class="text-end fw-semibold">${fmt(sumSL)}</td>
          <td class="text-end fw-semibold">${fmt(sumVL)}</td>
        </tr>
      `);
    }
  });

  $('#lcSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', () => {
    const qs = $.param({
      month: $('#filterMonth').val(),
      year: $('#filterYear').val()
    });
    window.location = "{{ route('report.DTRPost.LeaveCredit.download') }}?" + qs;
  });

  $('#filterMonth, #filterYear').on('change', loadLeaveCredits);

  loadLeaveCredits();

  function loadLeaveCredits(){
    $.ajax({
      url: "{{ route('report.DTRPost.LeaveCredit.list') }}",
      type: "GET",
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
      },
      success: function(res){
        renderTable(res.data || []);
      },
      error: function(xhr){
        console.log('LEAVE LIST ERROR:', xhr.status, xhr.responseText);
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((row, i) => {
      table.row.add([
        i + 1,
        row.employee_name ?? '',
        toNum(row.sick_leave ?? 0),
        toNum(row.vacation_leave ?? 0),
      ]);
    });

    table.draw();
  }

});
</script>
@endpush