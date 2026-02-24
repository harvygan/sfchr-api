@extends('layouts.app')

@section('title', 'Contribution')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="contribution" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Contribution</h4>
        <small class="text-muted">
          Generate contribution reports by branch, department, period, and cut-off.
        </small>
      </div>

      {{-- ACTION BUTTONS (MOVED HERE) --}}
      <div class="d-flex gap-2">
         <button class="btn btn-primary" id="btnView" type="button">
                <i class="bi bi-search"></i> View
              </button>
        
              <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
                <i class="bi bi-download"></i> Download
              </button>
      </div>
    </div>
  </div>

  {{-- FILTERS --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="fw-semibold">
          Filter Contribution
          <span class="text-muted small ms-1">Choose scope and reporting period</span>
        </div>
        <button class="btn btn-sm btn-outline-secondary" id="btnReset">
          <i class="bi bi-arrow-counterclockwise"></i> Reset
        </button>
      </div>

      <div class="row g-3 align-items-end">

        {{-- Branch --}}
        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold">Branch</label>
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
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
        </div>

        {{-- Contribution --}}
        <div class="col-lg-4 col-md-12">
          <label class="form-label fw-semibold">Contribution</label>
          <select class="form-select" id="filterContribution">
            <option value="">All</option>
            <option value="SSS">SSS</option>
            <option value="PHIC">PhilHealth</option>
            <option value="HDMF">Pag-IBIG</option>
            <option value="TAX">Withholding Tax</option>
          </select>
        </div>

        {{-- Month + Year --}}
        <div class="col-lg-6 col-md-6">
          <label class="form-label fw-semibold">Monthly Period</label>
          <div class="d-flex gap-2">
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

            <select class="form-select" id="filterYear">
              <option>2026</option>
              <option>2025</option>
              <option>2024</option>
              <option>2023</option>
              <option>2022</option>
            </select>
          </div>
        </div>

        {{-- Cutoff --}}
        <div class="col-lg-6 col-md-6">
          <label class="form-label fw-semibold">Cutoff</label>
          <select class="form-select" id="filterCutoff">
            <option value="1">1st of the Month</option>
            <option value="15" selected>15th of the Month</option>
            <option value="30">End of the Month</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-semibold mb-0">Contribution List</h6>
        <span class="text-muted small">Use search or filters to find employees</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="contributionTable">
          <thead class="table-light">
            <tr>
              <th width="60">No.</th>
              <th width="160">ID Number</th>
              <th>Name</th>
              <th width="140" class="text-end">Employer</th>
              <th width="140" class="text-end">Employee</th>
              <th width="140" class="text-end">Total</th>
              <th width="170" class="text-end" id="contriHeader">Contribution</th>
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

  const toNum = v => isNaN(v = Number(v)) ? 0 : v;
  const money = v => toNum(v).toLocaleString(undefined,{minimumFractionDigits:2});

  const table = $('#contributionTable').DataTable({
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets:[3,4,5,6], className:'text-end', render: d => money(d) }
    ],
    footerCallback: function () {
      const api = this.api();
      const sum = i => api.column(i,{page:'current'}).data()
        .reduce((a,b)=>toNum(a)+toNum(b),0);

      $('#contributionTable tbody tr.total-row').remove();
      $(api.table().body()).append(`
        <tr class="total-row fw-bold">
          <td></td>
          <td></td>
          <td class="text-center">TOTAL</td>
          <td class="text-end">${money(sum(3))}</td>
          <td class="text-end">${money(sum(4))}</td>
          <td class="text-end">${money(sum(5))}</td>
          <td class="text-end">${money(sum(6))}</td>
        </tr>
      `);
    }
  });

  loadContribution();

  $('#btnView').on('click', loadContribution);
  $('#btnDownload').on('click', ()=>alert('Connect export route'));
  $('#btnReset').on('click', ()=>{ $('select').val(''); loadContribution(); });

  function loadContribution(){
    const map = {SSS:'SSS Contri',PHIC:'PhilHealth Contri',HDMF:'Pag-IBIG Contri',TAX:'Withholding Tax'};
    $('#contriHeader').text(map[$('#filterContribution').val()] || 'Contribution');

    ajaxRequest({
      method:'GET',
      url:'/report/contribution/list',
      data:{},
      successCallback:r=>render(r.data||[]),
      errorCallback:()=>render([])
    });
  }

  function render(rows){
    table.clear();
    rows.forEach((r,i)=>{
      const emp = toNum(r.employee_share);
      const emr = toNum(r.employer_share);
      const total = emp + emr;
      table.row.add([
        i+1,
        r.id_number ?? '',
        r.employee_name ?? '',
        emr, emp, total, total
      ]);
    });
    table.draw();
  }

});
</script>
@endpush
