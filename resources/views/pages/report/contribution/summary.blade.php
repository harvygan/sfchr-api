@extends('layouts.app')

@section('title', 'Contribution Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #contriSummarySearch{
    width:260px;
  }

  .table-title-row th{
    font-weight:800;
    text-align:center;
    font-size:18px;
    padding:18px 12px !important;
  }

  #contributionSummaryTable tbody tr.total-row td{
    font-weight:800;
    background:#fafafa;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="contribution_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Contribution Summary</h5>
        <small class="text-muted">Summary totals for the selected period and cutoff.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="contriSummarySearch"
               class="form-control form-control-sm table-search"
               placeholder="Search branch...">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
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

  $('#contriSummarySearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  $('#filterContribution, #filterMonth, #filterYear, #filterCutoff').on('change', function(){
    loadSummary();
  });

  $('#btnDownload').on('click', function(){
    const params = new URLSearchParams({
      contribution: $('#filterContribution').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val()
    });

    window.location = "{{ route('report.contribution.summary.download') }}?" + params.toString();
  });

  loadSummary();

  function loadSummary(){
    const key = $('#filterContribution').val();
    $('#tblTitle').text(titleMap[key] || 'Contribution Summary');

    ajaxRequest({
      method: 'GET',
      url: "{{ route('report.contribution.summary.data') }}",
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