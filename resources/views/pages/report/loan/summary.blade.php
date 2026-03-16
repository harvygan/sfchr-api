@extends('layouts.app')

@section('title', 'Loan Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lsSearch{
    width:260px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="loan_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Summary</h5>
        <small class="text-muted">
          Filter by branch, department, and loan type then print or download
        </small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lsSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-2 align-items-end">

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Loan</label>
            <select class="form-select" id="filterLoan">
              <option value="">All Loan</option>
              @foreach($loans as $loan)
                <option value="{{ $loan->id }}">{{ $loan->name }}</option>
              @endforeach
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="loanSummaryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="200" class="text-end">Loan Amount</th>
                <th width="200" class="text-end">Amount Paid</th>
                <th width="200" class="text-end">Balance</th>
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

  const listUrl = @json(route('report.loan.summary.list'));
  const downloadUrl = @json(route('report.loan.summary.download'));

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) => {
    const n = toNum(v);

    if (n === 0) {
      return '0';
    }

    return n.toLocaleString(undefined, {
      minimumFractionDigits: 3,
      maximumFractionDigits: 3
    });
  };

  const table = $('#loanSummaryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    language: {
      emptyTable: 'No loan summary found.'
    },
    columnDefs: [
      { targets:[2,3,4], className:'text-end', render: d => money(d) }
    ]
  });

  $('#lsSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const s2 = { width:'resolve', dropdownAutoWidth:false };

  if($.fn.select2){
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
    $('#filterLoan').select2({ ...s2, placeholder:'All Loan', allowClear:true });
  }

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    window.location = downloadUrl + '?' + buildParams();
  });

  $('#filterBranch, #filterDepartment, #filterLoan').on('change', loadSummary);

  loadSummary();

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      loan_id: $('#filterLoan').val(),
    });
  }

  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: listUrl,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        loan_id: $('#filterLoan').val(),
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
      table.row.add([
        r.no ?? (i + 1),
        r.employee_name ?? r.name ?? '',
        toNum(r.loan_amount ?? 0),
        toNum(r.amount_paid ?? 0),
        toNum(r.balance ?? 0)
      ]);
    });

    table.draw();
  }

});
</script>
@endpush