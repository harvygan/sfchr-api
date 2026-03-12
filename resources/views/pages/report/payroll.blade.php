@extends('layouts.app')

@section('title', 'Payroll')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="https://cdn.datatables.net/fixedcolumns/4.3.0/css/fixedColumns.dataTables.min.css">

<style>
  #payrollSearch{
    width:280px;
  }

  .ps-action-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
  }

  #payroll .dataTables_scrollFoot,
  #payroll .dataTables_scrollFootInner{
    display:none !important;
    height:0 !important;
    overflow:hidden !important;
  }

  #payroll .dataTables_scrollHead{
    position:sticky;
    top:0;
    z-index:60;
    background:#f8fafc;
  }

  #payroll .dataTables_scrollBody{
    position:relative;
    z-index:1 !important;
  }

  #payroll .dtfc-fixed-left,
  #payroll .dtfc-fixed-right{
    z-index:30 !important;
    background:#fff;
  }

  #payroll table.dataTable thead th{
    background:#f8fafc;
    white-space:nowrap;
    vertical-align:middle;
  }

  #payroll table.dataTable tbody td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #payroll tbody tr.total-row td{
    font-weight:700;
    background:#fff;
    border-top:2px solid rgba(15,23,42,.12);
  }

  .expense-summary{
    margin-top:16px;
    border-top:1px solid rgba(15,23,42,.10);
    padding-top:12px;
  }

  .expense-row{
    display:flex;
    justify-content:space-between;
    gap:16px;
    padding:6px 0;
    font-weight:600;
  }

  .expense-row .amount{
    min-width:180px;
    text-align:right;
    font-variant-numeric:tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="payroll" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll</h5>
        <small class="text-muted">Period-based • Released payroll • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="payrollSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrintPage" type="button">
          <i class="bi bi-printer"></i> Print All
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth">
                @foreach([
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ] as $val => $label)
                  <option value="{{ $val }}" @selected($val === (int) now()->format('n'))>{{ $label }}</option>
                @endforeach
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}" @selected($year === $currentYear)>{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Period</label>
            <select class="form-select" id="filterPeriod"></select>
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="filterOnHold">
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="payrollTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="120">ID</th>
                <th width="180">Acct #</th>
                <th width="320">Name</th>
                <th width="160" class="text-end">Salary</th>
                <th width="160" class="text-end">Total Deduction</th>
                <th width="150" class="text-end">Total</th>
              </tr>
            </thead>
            <tbody></tbody>
            <tfoot></tfoot>
          </table>
        </div>
      </div>

      <div class="expense-summary" id="expenseSummary" style="display:none;"></div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.datatables.net/fixedcolumns/4.3.0/js/dataTables.fixedColumns.min.js"></script>
<script src="https://cdn.datatables.net/fixedheader/3.4.0/js/dataTables.fixedHeader.min.js"></script>

<script>
$(document).ready(function () {

  const periodsUrl = @json(route('report.payroll.periods'));
  const listUrl = @json(route('report.payroll.list'));
  const downloadUrl = @json(route('report.payroll.download'));

  let table = null;
  let currentColumns = [];
  let currentTotals = {};

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });

  const select2Config = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  function handleAjaxError(xhr){
    if (xhr && xhr.status === 401) {
      alert('Your session has expired. Please log in again.');
      window.location.reload();
      return;
    }

    if (xhr && xhr.status === 422) {
      return;
    }

    alert('An error occurred while loading payroll data.');
  }

  $('#filterBranch').select2({
    ...select2Config,
    placeholder: 'All Branch',
    allowClear: true
  });

  $('#filterDepartment').select2({
    ...select2Config,
    placeholder: 'All Department',
    allowClear: true
  });

  $('#filterMonth').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  $('#filterYear').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  $('#filterPeriod').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  initTable();

  $('#payrollSearch').on('keyup', function(){
    if (table) {
      table.search(this.value).draw();
    }
  });

  $('#btnPrintPage').on('click', function(){
    const periodId = $('#filterPeriod').val();
    if(!periodId){
      alert('Please select a payroll period first.');
      return;
    }

    window.print();
  });

  $('#btnDownload').on('click', function () {
    const periodId = $('#filterPeriod').val();
    if(!periodId){
      alert('Please select a payroll period first.');
      return;
    }

    window.location = downloadUrl + '?' + buildParams();
  });

  $('#filterBranch, #filterDepartment, #filterOnHold').on('change', function () {
    loadPayroll();
  });

  $('#filterMonth, #filterYear').on('change', function () {
    loadPeriods();
  });

  loadPeriods();

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      period_id: $('#filterPeriod').val(),
      on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    });
  }

  function initTable(){
    table = $('#payrollTable').DataTable({
      paging: true,
      searching: true,
      ordering: false,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      scrollX: true,
      scrollCollapse: true,
      fixedColumns: {
        leftColumns: 5,
        rightColumns: 2
      },
      dom:
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
      language: {
        emptyTable: 'No data available in table'
      },
      columnDefs: [
        { targets: [4,5,6], className: 'text-end' }
      ]
    });
  }

  function rebuildTable(columns){
    if ($.fn.DataTable.isDataTable('#payrollTable')) {
      table.destroy();
    }

    currentColumns = columns;

    const $thead = $('#payrollTable thead');
    const $tbody = $('#payrollTable tbody');

    $tbody.empty();
    $('#payrollTable tfoot').empty();

    if (!columns.length) {
      $thead.html(`
        <tr>
          <th width="70">No.</th>
          <th width="120">ID</th>
          <th width="180">Acct #</th>
          <th width="320">Name</th>
          <th width="160" class="text-end">Salary</th>
          <th width="160" class="text-end">Total Deduction</th>
          <th width="150" class="text-end">Total</th>
        </tr>
      `);
    } else {
      $thead.html(`
        <tr>
          <th width="70">No.</th>
          <th width="120">ID</th>
          <th width="180">Acct #</th>
          <th width="320">Name</th>
          ${columns.map(col => `<th class="text-end">${escapeHtml(col.name)}</th>`).join('')}
        </tr>
      `);
    }

    table = $('#payrollTable').DataTable({
      paging: true,
      searching: true,
      ordering: false,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      scrollX: true,
      scrollCollapse: true,
      fixedColumns: {
        leftColumns: 5,
        rightColumns: 2
      },
      dom:
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
      language: {
        emptyTable: 'No data available in table'
      },
      columnDefs: [
        {
          targets: columns.length ? [...Array(columns.length).keys()].map(i => i + 4) : [4,5,6],
          className: 'text-end'
        }
      ]
    });

    if ($('#payrollSearch').val()) {
      table.search($('#payrollSearch').val()).draw();
    }
  }

  function loadPeriods(){
    ajaxRequest({
      method: 'GET',
      url: periodsUrl,
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
      },
      successCallback: function (res) {
        const rows = Array.isArray(res?.data) ? res.data : [];
        renderPeriods(rows);
      },
      errorCallback: function (xhr) {
        renderPeriods([]);
        renderTable([], [], {});
        renderExpenseSummary([]);
        handleAjaxError(xhr);
      }
    });
  }

  function renderPeriods(rows){
    const $period = $('#filterPeriod');
    const prev = $period.val();

    if ($period.hasClass('select2-hidden-accessible')) {
      $period.select2('destroy');
    }

    $period.off('change.payrollPeriod select2:select.payrollPeriod');

    $period.empty();

    if (!rows.length) {
      $period.append('<option value="">No period</option>');
    } else {
      rows.forEach((row, index) => {
        const selected = prev ? String(prev) === String(row.id) : index === 0;
        $period.append(
          $('<option>', {
            value: row.id,
            text: row.title,
            selected
          })
        );
      });
    }

    $period.select2({
      ...select2Config,
      minimumResultsForSearch: Infinity
    });

    $period.on('change.payrollPeriod select2:select.payrollPeriod', function () {
      loadPayroll();
    });

    setTimeout(function () {
      loadPayroll();
    }, 0);
  }

  function loadPayroll() {
    const periodId = $('#filterPeriod').val();

    if(!periodId){
      renderTable([], [], {});
      renderExpenseSummary([]);
      return;
    }

    ajaxRequest({
      method: 'GET',
      url: listUrl,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        period_id: periodId,
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
      },
      successCallback: function (res) {
        const ok = (res?.success === true) || (res?.status === true);

        if (!ok) {
          renderTable([], [], {});
          renderExpenseSummary([]);
          return;
        }

        const payload = res?.data || {};

        renderTable(
          payload.columns || [],
          payload.rows || [],
          payload.totals || {}
        );

        renderExpenseSummary(
          payload.expenses ||
          payload.expense_summary ||
          payload.expenseSummary ||
          payload.summary ||
          []
        );
      },
      errorCallback: function (xhr) {
        renderTable([], [], {});
        renderExpenseSummary([]);
        handleAjaxError(xhr);
      }
    });
  }

  function renderTable(columns, rows, totals) {
    const normalizedColumns = Array.isArray(columns) ? columns : [];
    const normalizedRows = Array.isArray(rows) ? rows : [];
    currentTotals = totals || {};

    const needRebuild =
      JSON.stringify(currentColumns.map(x => x.key || x.name || x)) !==
      JSON.stringify(normalizedColumns.map(x => x.key || x.name || x));

    if (needRebuild || !$.fn.DataTable.isDataTable('#payrollTable')) {
      rebuildTable(normalizedColumns);
    }

    table.clear();

    if (!normalizedColumns.length) {
      normalizedRows.forEach((row, i) => {
        table.row.add([
          row.no ?? (i + 1),
          escapeHtml(row.employee_code ?? ''),
          escapeHtml(row.acct_no ?? ''),
          escapeHtml(row.employee_name ?? ''),
          money(row.salary ?? row?.cells?.salary ?? 0),
          money(row.total_deduction ?? row?.cells?.total_deduction ?? 0),
          money(row.total ?? row?.cells?.total ?? 0)
        ]);
      });

      table.row.add([
        '',
        '',
        '',
        'TOTAL',
        money(currentTotals.salary ?? 0),
        money(currentTotals.total_deduction ?? 0),
        money(currentTotals.total ?? 0)
      ]);
    } else {
      normalizedRows.forEach((row, i) => {
        const cells = normalizedColumns.map((col) => {
          let value = row?.cells?.[col.key];

          if (value === undefined || value === null) {
            value = row?.[col.key];
          }

          if ((value === undefined || value === null) && col.key === 'total_deduction') {
            value = row.total_deduction;
          }

          if ((value === undefined || value === null) && col.key === 'total') {
            value = row.total;
          }

          return money(value ?? 0);
        });

        table.row.add([
          row.no ?? (i + 1),
          escapeHtml(row.employee_code ?? ''),
          escapeHtml(row.acct_no ?? ''),
          escapeHtml(row.employee_name ?? ''),
          ...cells
        ]);
      });

      table.row.add([
        '',
        '',
        '',
        'TOTAL',
        ...normalizedColumns.map(col => money(currentTotals?.[col.key] ?? 0))
      ]);
    }

    table.draw();
    $('#payrollTable tbody tr:last').addClass('total-row');
  }

  function renderExpenseSummary(items){
    const $box = $('#expenseSummary');
    $box.empty();

    const rows = Array.isArray(items) ? items : [];

    if (!rows.length) {
      $box.hide();
      return;
    }

    rows.forEach(x => {
      $box.append(`
        <div class="expense-row">
          <div class="label">${escapeHtml(x.label ?? x.name ?? x.title ?? '')}</div>
          <div class="amount">${money(x.amount ?? x.total ?? x.value ?? 0)}</div>
        </div>
      `);
    });

    $box.show();
  }

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

});
</script>
@endpush

