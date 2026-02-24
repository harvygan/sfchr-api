@extends('layouts.app')

@section('title', 'DTR Post - Salary Overtime')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_salary_overtime" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1 text-uppercase">DTR POST - SALARY OVERTIME</h4>
        <small class="text-muted">
          Select post period and cutoff, then view, download, or print overtime list.
        </small>
      </div>

      {{-- TOP BUTTONS --}}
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

  {{-- FILTER BAR (Post Period) --}}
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

        {{-- Cutoff --}}
        <div class="col-lg-3 col-md-4">
          <select class="form-select" id="filterCutoff">
            <option value="1">1st of the Month</option>
            <option value="15">15th of the Month</option>
            <option value="30" selected>30th of the Month</option>
          </select>
        </div>

        {{-- Reset (right) --}}
        <div class="col-lg-3 col-md-12 d-flex justify-content-lg-end">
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
        <table class="table table-hover align-middle w-100" id="overtimeTable">
          <thead class="table-light">
            <tr>
              <th width="80">No.</th>
              <th>Name</th>
              <th width="200" class="text-end">Amount</th>
              <th width="260">Benefits</th>
              <th width="140">Action</th>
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

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const table = $('#overtimeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: 2, className: 'text-end', render: d => money(d) },
      { targets: 4, orderable: false, searchable: false }
    ]
  });

  // default current month/year
  try {
    const d = new Date();
    $('#filterMonth').val(String(d.getMonth()+1).padStart(2,'0'));
    $('#filterYear').val(String(d.getFullYear()));
  } catch(e){}

  // buttons
  $('#btnView').on('click', loadOvertime);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect download/export route here'));

  $('#btnReset').on('click', function(){
    $('#filterMonth').val('01');
    $('#filterYear').val('2026');
    $('#filterCutoff').val('30');
    loadOvertime();
  });

  // initial load
  loadOvertime();

  function loadOvertime(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/overtime/list', // <-- create this route
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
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
        toNum(row.amount ?? row.total_amount ?? 0),
        row.benefit_name ?? row.benefits ?? 'Overtime',
        `
          <div class="d-flex gap-2 ot-actions">
            <button class="btn btn-warning btn-sm" type="button" onclick="editOvertime(${row.id})" title="Edit">
              <i class="bi bi-pencil-square"></i>
            </button>
            <button class="btn btn-danger btn-sm" type="button" onclick="deleteOvertime(${row.id})" title="Delete">
              <i class="bi bi-x-lg"></i>
            </button>
          </div>
        `
      ]);
    });

    table.draw();
  }

});

function editOvertime(id){
  console.log('edit overtime', id);
}

function deleteOvertime(id){
  console.log('delete overtime', id);
}
</script>
@endpush
