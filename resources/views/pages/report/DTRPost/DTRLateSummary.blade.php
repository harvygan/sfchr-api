@extends('layouts.app')

@section('title', 'DTR Late Records')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* compact icon buttons like your screenshot */
  .icon-actions .btn{
    width: 42px;
    height: 38px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }

  /* make the big late table readable */
  #lateTable thead th{
    vertical-align: middle;
    text-align: center;
    white-space: nowrap;
  }
  #lateTable td{
    white-space: nowrap;
  }
  #lateTable .sticky-left{
    position: sticky;
    left: 0;
    background: #fff;
    z-index: 3;
  }
  #lateTable .sticky-left-2{
    position: sticky;
    left: 70px; /* width of No. col */
    background: #fff;
    z-index: 3;
  }
  #lateTable thead .sticky-left,
  #lateTable thead .sticky-left-2{
    background: #f8f9fa;
    z-index: 5;
  }

  /* little cells for AM/PM */
  #lateTable .mini{
    width: 40px;
    text-align: center;
    padding-left: .35rem;
    padding-right: .35rem;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_late_records" role="tabpanel">

        {{-- HEADER --}}
        <div class="payslip-header mb-3">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        
            {{-- LEFT: Title --}}
            <div>
              <h4 class="fw-bold mb-1 text-uppercase">DTR Late Records</h4>
              <small class="text-muted">
                Late / Undertime record per employee
              </small>
            </div>
        
            {{-- RIGHT: Buttons --}}
            <div class="d-flex gap-2 deduction-actions">
              <button class="btn btn-primary" id="btnView" type="button">
                <i class="bi bi-arrow-repeat"></i> View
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

        {{-- Branch --}}
        <div class="col-lg-3 col-md-6">
          <label class="form-label fw-semibold mb-1">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            <option>Alicia Branch</option>
            <option>Bambang Branch</option>
            <option>Cabagan Branch</option>
            <option>Cabatuan Branch</option>
            <option>Camalaniugan Branch</option>
            <option>Cauayan Branch</option>
            <option>Cordon Branch</option>
            <option>Corporate Office</option>
            <option>Echague Branch</option>
            <option>Ilagan Branch</option>
            <option>Luna Branch Lite</option>
            <option>Ramon Branch</option>
            <option>Reina Mercedes Branch Lite</option>
            <option>Roxas Branch</option>
            <option>San Manuel Branch</option>
            <option>San Mateo Branch</option>
            <option>Santiago Branch</option>
            <option>Solano Branch</option>
            <option>Tuguegarao Branch</option>
            <option>Tumauini Branch</option>
          </select>
        </div>

        {{-- Department --}}
        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold mb-1">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
        </div>

        {{-- Month --}}
        <div class="col-lg-2 col-md-4">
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
        <div class="col-lg-1 col-md-2">
          <label class="form-label fw-semibold mb-1">Year</label>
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

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="table-responsive">
        <table class="table table-bordered align-middle w-100" id="lateTable">
          <thead class="table-light" id="lateThead">
            {{-- built by JS based on month/year --}}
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
$(document).ready(function(){

  function daysInMonth(year, month){ // month: 1..12
    return new Date(year, month, 0).getDate();
  }

  function monthName(mm){
    const names = ["JANUARY","FEBRUARY","MARCH","APRIL","MAY","JUNE","JULY","AUGUST","SEPTEMBER","OCTOBER","NOVEMBER","DECEMBER"];
    return names[(Number(mm)||1)-1] || "";
  }

  function buildHeader(){
    const mm = $('#filterMonth').val();
    const yy = Number($('#filterYear').val());
    const dmax = daysInMonth(yy, Number(mm));

    // Row 1: title + right summary columns
    let row1 = `
      <tr>
        <th class="sticky-left" rowspan="3" style="width:70px;">No.</th>
        <th class="sticky-left-2" rowspan="3" style="min-width:220px;">Name</th>
        <th colspan="${dmax*2}" class="text-center">
          <div class="fw-bold">DTR Late/Under Time Record</div>
          <div class="small">FOR THE MONTH OF ${monthName(mm)}</div>
        </th>
        <th rowspan="3" style="min-width:110px;">Total</th>
        <th colspan="2" class="text-center" style="min-width:160px;">No. of Days</th>
      </tr>
    `;

    // Row 2: day numbers (each day spans 2: AM/PM)
    let row2 = `<tr>`;
    for(let d=1; d<=dmax; d++){
      row2 += `<th colspan="2" class="text-center">${d}</th>`;
    }
    row2 += `<th rowspan="2" class="mini">AM</th><th rowspan="2" class="mini">PM</th></tr>`;

    // Row 3: AM/PM labels under each day
    let row3 = `<tr>`;
    for(let d=1; d<=dmax; d++){
      row3 += `<th class="mini">AM</th><th class="mini">PM</th>`;
    }
    row3 += `</tr>`;

    $('#lateThead').html(row1 + row2 + row3);
  }

  // DataTable (use scrollX for wide table)
  const table = $('#lateTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true,
    autoWidth: false,
    language: { emptyTable: "No data available in table" }
  });

  // default to current month/year
  try{
    const d = new Date();
    $('#filterMonth').val(String(d.getMonth()+1).padStart(2,'0'));
    $('#filterYear').val(String(d.getFullYear()));
  }catch(e){}

  buildHeader();
  loadLate();

  $('#btnView').on('click', function(){
    buildHeader();
    loadLate();
  });

  $('#btnPrint').on('click', ()=>window.print());
  $('#btnDownload').on('click', ()=>alert('Connect export route here'));

  function loadLate(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/late/list', // <-- create this route
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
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

  // expected row example:
  // {
  //   employee_name: "...",
  //   days: { "1": {am: "0", pm:"1"}, "2": {am:"", pm:""} ... }, // values can be minutes or flags
  //   total: 0,
  //   days_am: 0,
  //   days_pm: 0
  // }
  function render(rows){
    table.clear();

    const mm = $('#filterMonth').val();
    const yy = Number($('#filterYear').val());
    const dmax = daysInMonth(yy, Number(mm));

    rows.forEach((r, idx)=>{
      const cells = [];
      cells.push(idx+1);
      cells.push(r.employee_name ?? r.name ?? '');

      const days = r.days || {};
      for(let d=1; d<=dmax; d++){
        const key = String(d);
        const v = days[key] || {};
        cells.push(v.am ?? '');
        cells.push(v.pm ?? '');
      }

      cells.push(r.total ?? '');
      cells.push(r.days_am ?? '');
      cells.push(r.days_pm ?? '');

      table.row.add(cells);
    });

    table.draw();

    // add sticky classes after draw (DataTables rebuilds DOM)
    $('#lateTable tbody tr').each(function(){
      $(this).find('td').eq(0).addClass('sticky-left');
      $(this).find('td').eq(1).addClass('sticky-left-2');
    });
  }

});
</script>
@endpush
