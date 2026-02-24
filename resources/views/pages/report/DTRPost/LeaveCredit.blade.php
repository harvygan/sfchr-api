@extends('layouts.app')

@section('title', 'Leave Credits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credits" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">DTR POST - Leave Credits</h4>
        <small class="text-muted">
          Select post period then view, download, or print leave credit balances.
        </small>
      </div>

      {{-- TOP BUTTONS (same style as your payslip) --}}
      <div class="d-flex gap-2 deduction-actions">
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

  {{-- FILTER BAR (like screenshot: Post Period + Month + Year + buttons already on top) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-center">

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">Post Period</label>
        </div>

        {{-- Month --}}
        <div class="col-lg-2 col-md-3">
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
          <select class="form-select" id="filterYear">
            <option>2026</option>
            <option>2025</option>
            <option>2024</option>
            <option>2023</option>
            <option>2022</option>
            <option>2021</option>
            <option>2020</option>
            <option>2019</option>
            <option>2018</option>
          </select>
        </div>

        {{-- Reset (right side) --}}
        <div class="col-lg-6 col-md-4 d-flex justify-content-lg-end">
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

      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-semibold mb-0">Leave Credits List</h6>
        <span class="text-muted small">Use search to find employees</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="leaveCreditsTable">
          <thead class="table-light">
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

  const table = $('#leaveCreditsTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: [2,3], className: 'text-end', render: d => fmt(d) }
    ],
    drawCallback: function () {
      // remove previous total row
      $('#leaveCreditsTable tbody tr.total-row').remove();

      const api = this.api();
      const sumCol = (i) => api.column(i,{page:'current'}).data()
        .reduce((a,b)=>toNum(a)+toNum(b),0);

      const sumSL = sumCol(2);
      const sumVL = sumCol(3);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td class="text-center">TOTAL</td>
          <td class="text-end">${fmt(sumSL)}</td>
          <td class="text-end">${fmt(sumVL)}</td>
        </tr>
      `);
    }
  });

  // set defaults to current month/year
  try{
    const d = new Date();
    $('#filterMonth').val(String(d.getMonth()+1).padStart(2,'0'));
    $('#filterYear').val(String(d.getFullYear()));
  }catch(e){}

  // events
  $('#btnView').on('click', loadLeaveCredits);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect export route here'));

  $('#btnReset').on('click', function(){
    $('#filterMonth').val('01');
    $('#filterYear').val('2026');
    loadLeaveCredits();
  });

  // initial load
  loadLeaveCredits();

  function loadLeaveCredits(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/leave-credits/list', // <-- create this route
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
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

    rows.forEach((row, i) => {
      table.row.add([
        i + 1,
        row.employee_name ?? '',
        toNum(row.sick_leave ?? row.sl ?? 0),
        toNum(row.vacation_leave ?? row.vl ?? 0),
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
