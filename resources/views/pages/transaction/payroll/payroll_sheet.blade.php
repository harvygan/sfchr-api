@extends('layouts.app')

@section('title', 'Payroll Sheet')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #payrollSheetSearch{
    width:280px;
  }

  #payrollSheetTable{
    width:max-content !important;
    min-width:100%;
    margin:0 !important;
    border-collapse:separate;
    border-spacing:0;
  }

  #payrollSheetTable th,
  #payrollSheetTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.9rem;
    background-clip:padding-box;
  }

  #payrollSheetTable thead th{
    position:sticky;
    top:0;
    z-index:15;
    background:#f8fafc !important;
    box-shadow:inset 0 -1px 0 rgba(15, 23, 42, .08);
  }

  #payrollSheetTable tfoot td{
    position:sticky;
    bottom:0;
    z-index:14;
    background:#f8fafc !important;
    font-weight:700;
    border-top:2px solid rgba(15, 23, 42, .12);
    box-shadow:inset 0 1px 0 rgba(15, 23, 42, .08);
  }

  .payroll-sheet-status{
    display:none;
    padding:10px 12px;
    font-size:.875rem;
    color:#64748b;
  }

  .payroll-sheet-status.is-visible{
    display:block;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .ps-sticky-left,
  .ps-sticky-right{
    position:sticky !important;
    background:#fff;
  }

  #payrollSheetTable tbody .ps-sticky-left,
  #payrollSheetTable tbody .ps-sticky-right{
    z-index:12;
  }

  #payrollSheetTable thead .ps-sticky-left,
  #payrollSheetTable thead .ps-sticky-right{
    background:#f8fafc !important;
    z-index:25 !important;
  }

  #payrollSheetTable tfoot .ps-sticky-left,
  #payrollSheetTable tfoot .ps-sticky-right{
    background:#f8fafc !important;
    z-index:24 !important;
  }

  .ps-col-no{
    min-width:60px;
    width:60px;
    left:0;
  }

  .ps-col-hold{
    min-width:70px;
    width:70px;
    left:60px;
  }

  .ps-col-id{
    min-width:110px;
    width:110px;
    left:130px;
  }

  .ps-col-acct{
    min-width:140px;
    width:140px;
    left:240px;
  }

  .ps-col-name{
    min-width:190px;
    width:190px;
    left:380px;
  }

  .ps-col-salary{
    min-width:125px;
    width:125px;
    left:570px;
  }

  .ps-col-total{
    min-width:140px;
    width:140px;
    right:0;
  }

  .ps-sticky-left{
    box-shadow:1px 0 0 rgba(15, 23, 42, .08);
  }

  .ps-sticky-right{
    box-shadow:-1px 0 0 rgba(15, 23, 42, .08);
  }

  @media (max-width:1200px){
    .ps-col-name{
      min-width:170px;
      width:170px;
      left:380px;
    }

    .ps-col-salary{
      left:550px;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="payroll_sheet" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll Sheet</h5>
        <small class="text-muted">Legacy-compatible payroll sheet from payrelease.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-warning btn-sm px-3" id="btnReleasePayrollSheet" type="button">
          <i class="fas fa-paper-plane me-1"></i> Release
        </button>

        <div class="btn-group">
          <button class="btn btn-primary btn-sm px-3 dropdown-toggle" data-bs-toggle="dropdown" type="button">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item payroll-sheet-download" href="javascript:void(0)" data-type="csv">CSV</a></li>
            <li><a class="dropdown-item payroll-sheet-download" href="javascript:void(0)" data-type="xls">XLS</a></li>
            <li><a class="dropdown-item payroll-sheet-download" href="javascript:void(0)" data-type="word">Word</a></li>
            <li><a class="dropdown-item payroll-sheet-download" href="javascript:void(0)" data-type="pdf">PDF</a></li>
          </ul>
        </div>

        <button class="btn btn-success btn-sm px-3" id="btnPrintPayrollSheet" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <input
          type="text"
          id="payrollSheetSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="psBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="psDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select id="psMonth" class="form-select">
              @php
                $months = [
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ];
                $mNow = (int) date('n');
                $yNow = (int) date('Y');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="psYear" class="form-select">
              @for($year = $yNow; $year >= $yNow - 15; $year--)
                <option value="{{ $year }}" @selected($year === $yNow)>{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select id="psCutoff" class="form-select">
              @foreach(($periods ?? []) as $periodId => $periodTitle)
                <option value="{{ $periodId }}">{{ $periodTitle }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check d-flex align-items-center" style="height:40px;">
              <input class="form-check-input" type="checkbox" id="psOnHold" value="1">
              <label class="form-check-label ms-2" for="psOnHold">Yes</label>
            </div>
          </div>

        </div>
      </div>

      <div class="payroll-sheet-status is-visible" id="payrollSheetStatus">Loading payroll sheet...</div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="payrollSheetTable">
            <thead class="table-light text-uppercase small"></thead>
            <tbody></tbody>
            <tfoot></tfoot>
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
  const loadUrl = @json(route('transaction.payroll.payroll_sheet.load'));
  const releaseUrl = @json(route('transaction.payroll.payroll_sheet.release'));
  const toggleHoldUrl = @json(route('transaction.payroll.payroll_sheet.toggle_hold'));
  const printUrl = @json(route('transaction.payroll.payroll_sheet.print'));
  const downloadBaseUrl = @json(route('transaction.payroll.payroll_sheet.download', 'TYPE'));
  const csrfToken = @json(csrf_token());

  let payrollTable = null;
  let requestSequence = 0;

  const select2Config = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  $('#psBranch').select2({ ...select2Config, placeholder: 'All Branch', allowClear: true });
  $('#psDept').select2({ ...select2Config, placeholder: 'All Department', allowClear: true });
  $('#psMonth').select2({ ...select2Config, minimumResultsForSearch: Infinity });
  $('#psYear').select2({ ...select2Config, minimumResultsForSearch: Infinity });
  $('#psCutoff').select2({ ...select2Config, minimumResultsForSearch: Infinity });

  $('#psBranch, #psDept, #psMonth, #psYear, #psCutoff, #psOnHold').on('change', function () {
    loadPayrollSheet();
  });

  $('#payrollSheetSearch').on('keyup', function () {
    if (payrollTable) {
      payrollTable.search(this.value).draw();
    }
  });

  $('#btnReleasePayrollSheet').on('click', function () {
    ajaxRequest({
      method: 'POST',
      url: releaseUrl,
      data: Object.assign({ _token: csrfToken }, filters()),
      successCallback: function (response) {
        Swal.fire('Released', response.message || 'Payroll released successfully.', 'success');
        loadPayrollSheet();
      }
    });
  });

  $('#btnPrintPayrollSheet').on('click', function () {
    window.open(printUrl + '?' + $.param(filters()), '_blank');
  });

  $(document).on('click', '.payroll-sheet-download', function () {
    const type = $(this).data('type');
    window.location.href = downloadBaseUrl.replace('TYPE', type) + '?' + $.param(filters());
  });

  $('#payrollSheetTable').on('change', '.js-toggle-hold', function () {
    const checkbox = $(this);
    const employeeId = checkbox.data('employee-id');
    const onHold = checkbox.is(':checked') ? 1 : 0;

    ajaxRequest({
      method: 'POST',
      url: toggleHoldUrl,
      data: {
        _token: csrfToken,
        employee_id: employeeId,
        month: $('#psMonth').val(),
        year: $('#psYear').val(),
        cutoff: $('#psCutoff').val(),
        on_hold: onHold
      },
      successCallback: function () {
        loadPayrollSheet();
      },
      errorCallback: function () {
        loadPayrollSheet();
      }
    });
  });

  loadPayrollSheet();

  function filters() {
    return {
      branch: $('#psBranch').val(),
      department: $('#psDept').val(),
      month: $('#psMonth').val(),
      year: $('#psYear').val(),
      cutoff: $('#psCutoff').val(),
      on_hold: $('#psOnHold').is(':checked') ? 1 : 0
    };
  }

  function money(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    const safe = isNaN(number) ? 0 : number;

    return safe.toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function setStatus(message, visible) {
    $('#payrollSheetStatus').text(message);
    $('#payrollSheetStatus').toggleClass('is-visible', !!visible);
  }

  function destroyTable() {
    if ($.fn.DataTable.isDataTable('#payrollSheetTable')) {
      $('#payrollSheetTable').DataTable().destroy();
    }

    payrollTable = null;
    $('#payrollSheetTable thead').empty();
    $('#payrollSheetTable tbody').empty();
    $('#payrollSheetTable tfoot').empty();
  }

  function amountColumnClass(index) {
    let classes = '';
    if (index === 0) {
      classes += ' ps-sticky-left ps-col-salary';
    }
    return classes;
  }

  function buildHeader(columns) {
    let html = '<tr>' +
      '<th class="ps-sticky-left ps-col-no text-center">No.</th>' +
      '<th class="ps-sticky-left ps-col-hold text-center">Hold</th>' +
      '<th class="ps-sticky-left ps-col-id">ID</th>' +
      '<th class="ps-sticky-left ps-col-acct">Acct #</th>' +
      '<th class="ps-sticky-left ps-col-name">Name</th>';

    columns.forEach(function (column, index) {
      html += '<th class="text-end' + amountColumnClass(index) + '">' + escapeHtml(column.label) + '</th>';
    });

    html += '<th class="text-end">Total Deduction</th>' +
            '<th class="text-end ps-sticky-right ps-col-total">Total</th>' +
            '</tr>';

    return html;
  }

  function buildRows(columns, rows) {
    return rows.map(function (row) {
      let html = '<tr>' +
        '<td class="text-center ps-sticky-left ps-col-no">' + row.no + '</td>' +
        '<td class="text-center ps-sticky-left ps-col-hold"><input type="checkbox" class="form-check-input js-toggle-hold" data-employee-id="' + row.employee_id + '" ' + (Number(row.hold) === 1 ? 'checked' : '') + '></td>' +
        '<td class="ps-sticky-left ps-col-id">' + escapeHtml(row.employee_code || '') + '</td>' +
        '<td class="ps-sticky-left ps-col-acct">' + escapeHtml(row.acct_no || '') + '</td>' +
        '<td class="ps-sticky-left ps-col-name">' + escapeHtml(row.employee_name || '') + '</td>';

      columns.forEach(function (column, index) {
        const value = ((row.cells || {})[column.key] || 0);
        html += '<td class="text-end num' + amountColumnClass(index) + '">' + money(value) + '</td>';
      });

      html += '<td class="text-end num">' + money(row.deduction_total || 0) + '</td>' +
              '<td class="text-end num fw-semibold ps-sticky-right ps-col-total">' + money(row.total || 0) + '</td>' +
              '</tr>';

      return html;
    }).join('');
  }

  function buildFooter(columns, totals) {
    let html = '<tr>' +
      '<td class="ps-sticky-left ps-col-no"></td>' +
      '<td class="ps-sticky-left ps-col-hold"></td>' +
      '<td class="ps-sticky-left ps-col-id"></td>' +
      '<td class="ps-sticky-left ps-col-acct"></td>' +
      '<td class="text-center ps-sticky-left ps-col-name">Total</td>';

    columns.forEach(function (column, index) {
      html += '<td class="text-end num' + amountColumnClass(index) + '">' + money((totals || {})[column.key] || 0) + '</td>';
    });

    html += '<td class="text-end num">' + money((totals || {}).deduction_total || 0) + '</td>' +
            '<td class="text-end num ps-sticky-right ps-col-total">' + money((totals || {}).total || 0) + '</td>' +
            '</tr>';

    return html;
  }

  function renderTable(payload) {
    destroyTable();

    const columns = payload.columns || [];
    const rows = payload.rows || [];
    const totals = payload.totals || {};

    $('#payrollSheetTable thead').html(buildHeader(columns));
    $('#payrollSheetTable tbody').html(buildRows(columns, rows));
    $('#payrollSheetTable tfoot').html(buildFooter(columns, totals));

    payrollTable = $('#payrollSheetTable').DataTable({
      destroy: true,
      paging: true,
      searching: true,
      ordering: false,
      info: true,
      autoWidth: false,
      responsive: false,
      processing: false,
      lengthChange: true,
      pageLength: 10,
      dom: "<'dt-scroll'tr>" +
           "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
      language: {
        emptyTable: 'No payroll rows found for the selected filters.'
      },
      columnDefs: [
        { targets: 0, className: 'text-center' },
        { targets: 1, className: 'text-center' }
      ]
    });

    if ($('#payrollSheetSearch').val()) {
      payrollTable.search($('#payrollSheetSearch').val()).draw();
    }

    payrollTable.on('draw', function () {
      $('#payrollSheetTable tfoot').html(buildFooter(columns, totals));
    });

    payrollTable.columns.adjust().draw(false);
    setStatus('', false);
  }

  function loadPayrollSheet() {
    requestSequence += 1;
    const currentRequest = requestSequence;

    setStatus('Loading payroll sheet...', true);

    ajaxRequest({
      method: 'GET',
      url: loadUrl,
      data: filters(),
      successCallback: function (response) {
        if (currentRequest !== requestSequence) {
          return;
        }

        renderTable(response.data || { columns: [], rows: [], totals: {} });
      },
      errorCallback: function () {
        if (currentRequest !== requestSequence) {
          return;
        }

        destroyTable();
        setStatus('Failed to load payroll sheet.', true);
      }
    });
  }

  function escapeHtml(value) {
    return String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  $(window).on('resize', function () {
    if (payrollTable) {
      payrollTable.columns.adjust().draw(false);
    }
  });
});
</script>
@endpush
