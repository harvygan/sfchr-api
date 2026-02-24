@extends('layouts.app')

@section('title', 'Contribution Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Title row inside thead */
  .table-title-row th{
    font-weight: 800;
    text-align: center;
    font-size: 18px;
    padding: 18px 12px !important;
  }

  /* TOTAL row appended in tbody */
  #contributionSummaryTable tbody tr.total-row td{
    font-weight: 800;
    background: #fafafa;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="contribution_summary" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Contribution Summary</h4>
        <small class="text-muted">
          Summary totals for the selected period and cutoff.
        </small>
      </div>

      {{-- TOP BUTTONS  --}}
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

  {{-- FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-center">

        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold mb-1">Contribution</label>
          <select class="form-select" id="filterContribution">
            <option value="">All</option>
            <option value="SSS">SSS</option>
            <option value="PHIC">PhilHealth</option>
            <option value="HDMF">Pag-IBIG</option>
            <option value="TAX">Withholding Tax</option>
          </select>
        </div>

        <div class="col-lg-2 col-md-6">
          <label class="form-label fw-semibold mb-1">Monthly Period</label>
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

        <div class="col-lg-2 col-md-4">
          <label class="form-label fw-semibold mb-1">&nbsp;</label>
          <select class="form-select" id="filterYear">
            <option value="2026">2026</option>
            <option value="2025">2025</option>
            <option value="2024">2024</option>
            <option value="2023">2023</option>
            <option value="2022">2022</option>
          </select>
        </div>

        <div class="col-lg-3 col-md-8">
          <label class="form-label fw-semibold mb-1">&nbsp;</label>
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

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="contributionSummaryTable">
          <thead class="table-light">
            {{-- TITLE ROW INSIDE TABLE --}}
            <tr class="table-title-row">
              <th colspan="5" id="tblTitle">Contribution Summary</th>
            </tr>

            <tr>
              <th width="80">No.</th>
              <th>Branch</th>
              <th width="180" class="text-end">Employer</th>
              <th width="180" class="text-end">Employee</th>
              <th width="180" class="text-end">Total</th>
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

  const titleMap = {
    SSS: "SSS Contribution",
    PHIC: "PhilHealth Contribution",
    HDMF: "Pag-ibig Contribution",
    TAX: "Withholding Tax"
  };

  const table = $('#contributionSummaryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets:[2,3,4], className:'text-end', render: d => money(d) }
    ],
    drawCallback: function(){
      // rebuild TOTAL row every draw
      $('#contributionSummaryTable tbody tr.total-row').remove();

      const api = this.api();
      const sumEmployer = api.column(2,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);
      const sumEmployee = api.column(3,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);
      const sumTotal    = api.column(4,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td class="text-center">TOTAL</td>
          <td class="text-end">${money(sumEmployer)}</td>
          <td class="text-end">${money(sumEmployee)}</td>
          <td class="text-end">${money(sumTotal)}</td>
        </tr>
      `);
    }
  });

  // bind buttons
  $('#btnView, #btnViewInline').on('click', loadSummary);
  $('#btnDownload, #btnDownloadInline').on('click', function(){
    alert('Connect summary export route here');
  });

  // initial load
  loadSummary();

  function loadSummary(){
    const key = $('#filterContribution').val();
    $('#tblTitle').text(titleMap[key] || 'Contribution Summary');

    ajaxRequest({
      method: 'GET',
      url: '/report/contribution/summary',
      data: {
        contribution: $('#filterContribution').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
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
      const emp = toNum(r.employee_share);
      const emr = toNum(r.employer_share);
      const total = toNum(r.total ?? (emp + emr));

      table.row.add([
        i + 1,
        r.branch_name ?? '',
        emr,
        emp,
        total
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
