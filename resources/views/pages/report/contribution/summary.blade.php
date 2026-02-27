@extends('layouts.app')

@section('title', 'Contribution Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #contribution_summary .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #contriSummarySearch{ height:38px; }

  /* ===== Filters block inside the main card (Employee style) ===== */
  .cs-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .cs-filters .form-select,
  .cs-filters .form-control{
    height:38px;
  }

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

  /* prevent overflow issues */
  #contribution_summary .dataTables_wrapper,
  #contribution_summary .dataTables_scroll,
  #contribution_summary .dataTables_scrollBody{
    width:100% !important;
  }
  #contribution_summary .dataTables_scrollBody{
    overflow: visible !important;
  }
  #contributionSummaryTable{
    width:100% !important;
    margin:0 !important;
  }
  #contributionSummaryTable th, #contributionSummaryTable td{
    white-space: nowrap;
    vertical-align: middle;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="contribution_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Contribution Summary</h5>
        <small class="text-muted">Summary totals for the selected period and cutoff.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="contriSummarySearch" class="form-control form-control-sm"
               placeholder="Search branch..." style="width:260px;">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
        
        <button class="btn btn-outline-secondary btn-sm" id="btnReset" type="button">
          <i class="bi bi-arrow-counterclockwise"></i> Reset
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Employee-style) -->
      <div class="cs-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Contribution</label>
            <select class="form-select" id="filterContribution">
              <option value="">All Contribution</option>
              @foreach($contributions as $contri)
                <option value="{{ $contri->name }}">{{ $contri->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select class="form-select" id="filterMonth">
              <option value="">All Month</option>
              @for($m=1;$m<=12;$m++)
                <option value="{{ str_pad($m,2,'0',STR_PAD_LEFT) }}">
                  {{ DateTime::createFromFormat('!m',$m)->format('F') }}
                </option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-4">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear">
              <option value="">All Year</option>
              @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-8">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="">All Period</option>
              <option value="1">1st of the Month</option>
              <option value="15" selected>15th of the Month</option>
              <option value="30">End of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <!-- Table (Employee structure: responsive + table-scroll) -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="contributionSummaryTable">
            <thead class="table-light">
              <tr class="table-title-row">
                <th colspan="3" id="tblTitle">Contribution Summary</th>
              </tr>
              <tr class="text-uppercase small">
                <th width="80">No.</th>
                <th>Branch</th>
                <th width="180" class="text-end">Total</th>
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
  
  // ✅ Select2 for filters
const s2 = { width: 'resolve', dropdownAutoWidth: false };

$('#filterContribution').select2({ ...s2, placeholder: 'All Contribution', allowClear: true });
$('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
$('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
$('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const titleMap = {
    SSS:  "SSS Contribution",
    PHIC: "PhilHealth Contribution",
    HDMF: "Pag-ibig Contribution",
    TAX:  "Withholding Tax"
  };

  const table = $('#contributionSummaryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets:[2], className:'text-end', render: d => money(d) }
    ],
    drawCallback: function(){
      $('#contributionSummaryTable tbody tr.total-row').remove();
      const api = this.api();
      const sumTotal = api.column(2,{page:'current'}).data()
        .reduce((a,b)=>toNum(a)+toNum(b),0);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td class="text-center">TOTAL</td>
          <td class="text-end">${money(sumTotal)}</td>
        </tr>
      `);
    }
  });

  // ✅ header search like employee
  $('#contriSummarySearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // ✅ AUTO reload (remove View button behavior)
  $('#filterContribution, #filterMonth, #filterYear, #filterCutoff').on('change', function(){
    loadSummary();
  });

  // Download
  $('#btnDownload').on('click', function(){
    const params = new URLSearchParams({
      contribution: $('#filterContribution').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val()
    });

    window.location = "{{ route('report.contribution.summary.download') }}?" + params.toString();
  });

  // Reset
  $('#btnReset').on('click', function(){
    $('#filterContribution').val('');
    $('#filterMonth').val('');
    $('#filterYear').val('');
    $('#filterCutoff').val('15');

    $('#contriSummarySearch').val('');
    table.search('').draw();

    loadSummary();
  });

  // initial load
  loadSummary();

  function loadSummary(){
    const key = $('#filterContribution').val();
    $('#tblTitle').text(titleMap[key] || 'Contribution Summary');

    ajaxRequest({
      method: 'GET',
      url: '/report/contribution/summary-data',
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
      const total = toNum(r.total ?? (toNum(r.employer_share) + toNum(r.employee_share)));
      table.row.add([
        i + 1,
        r.branch_name ?? '',
        total
      ]);
    });

    table.draw();
  }

});
</script>
@endpush