@extends('layouts.app')

@section('title', 'Generate Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #paySalarySearch{
    width:280px;
  }

  .salary-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:nowrap;
    overflow-x:auto;
    padding-bottom:2px;
  }

  .salary-filter-item{
    flex:1 1 0;
    min-width:160px;
  }

  .salary-filter-item.w-branch,
  .salary-filter-item.w-dept{
    flex:1.2 1 0;
    min-width:220px;
  }

  .salary-filter-item.w-month{
    min-width:180px;
  }

  .salary-filter-item.w-year{
    flex:0 0 120px;
    min-width:120px;
  }

  .salary-filter-item.w-period{
    min-width:180px;
  }

  .salary-filter-item.w-hold{
    flex:0 0 120px;
    min-width:120px;
  }

  #salaryTable{
    width:max-content !important;
    min-width:100%;
    margin:0 !important;
    border-collapse:separate;
    border-spacing:0;
  }

  #salaryTable th,
  #salaryTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.9rem;
    border:none !important;
  }

  #salaryTable thead th{
    position:sticky;
    top:0;
    z-index:9;
    background:#f8fafc !important;
    box-shadow:inset 0 -1px 0 #dbe3ee;
  }

  #salaryTable .sticky-no,
  #salaryTable .sticky-name,
  #salaryTable .sticky-salary,
  #salaryTable .sticky-total{
    position:sticky !important;
    background:#fff !important;
    z-index:7;
  }

  #salaryTable thead .sticky-no,
  #salaryTable thead .sticky-name,
  #salaryTable thead .sticky-salary,
  #salaryTable thead .sticky-total{
    background:#f8fafc !important;
    z-index:11;
  }

  #salaryTable .sticky-no{
    left:0;
    width:70px;
    min-width:70px;
    text-align:center;
  }

  #salaryTable .sticky-name{
    left:70px;
    width:260px;
    min-width:260px;
  }

  #salaryTable .sticky-salary{
    left:330px;
    width:150px;
    min-width:150px;
  }

  #salaryTable .sticky-total{
    right:0;
    width:150px;
    min-width:150px;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .employee-pill{
    display:inline-flex;
    align-items:center;
    justify-content:flex-start;
    width:230px;
    max-width:230px;
    min-height:34px;
    padding:0 12px;
    border-radius:999px;
    font-size:.84rem;
    font-weight:700;
    background:#eff6ff;
    color:#1d4ed8;
    border:1px solid #bfdbfe;
    text-decoration:none;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    transition:all .15s ease;
  }

  .employee-pill:hover{
    background:#dbeafe;
    border-color:#93c5fd;
    color:#1e40af;
  }

  .value-pill{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:96px;
    padding:6px 10px;
    border-radius:999px;
    font-size:.78rem;
    font-weight:700;
    background:#eff6ff;
    color:#1d4ed8;
    border:1px solid #bfdbfe;
    text-decoration:none;
    cursor:pointer;
    transition:all .15s ease;
  }

  .value-pill:hover{
    background:#dbeafe;
    border-color:#93c5fd;
    color:#1e40af;
  }

  .value-zero{
    color:#94a3b8;
    font-weight:600;
  }

  .value-text{
    color:#111827;
    font-weight:600;
  }

  .salary-detail-table th,
  .salary-detail-table td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #generateSingleEmployeeName{
    line-height:1.15;
    color:#0f172a;
  }

  .payroll-page-filters .form-select,
  .payroll-page-filters .form-control{
    height:40px;
  }

  .table-scroll::-webkit-scrollbar{
    width:10px;
    height:10px;
  }

  .table-scroll::-webkit-scrollbar-thumb{
    background:#cbd5e1;
    border-radius:999px;
  }

  .table-scroll::-webkit-scrollbar-track{
    background:#f1f5f9;
  }

  @media (max-width: 991.98px){
    #salaryTable .sticky-name{
      width:220px;
      min-width:220px;
    }

    #salaryTable .sticky-salary{
      left:290px;
    }

    .employee-pill{
      width:200px;
      max-width:200px;
    }
  }
</style>
@endpush

@section('content')
<div id="payrollsalary" role="tabpanel" class="page-section">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Generate Salary</h5>
        <small class="text-muted">Payroll rows auto-load when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-warning" type="button" onclick="openSalaryGenerateModal()">
          <i class="bi bi-lightning-charge"></i> Generate
        </button>

        <div class="btn-group">
          <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('csv')">CSV</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('xls')">XLS</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('word')">Word</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('pdf')">PDF</a></li>
          </ul>
        </div>

        <button class="btn btn-success" type="button" onclick="printPayroll()">
          <i class="bi bi-printer"></i> Print
        </button>

        <input
          type="text"
          id="paySalarySearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters payroll-page-filters">
        <div class="salary-filters-row">
          <div class="salary-filter-item w-branch">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="payBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="salary-filter-item w-dept">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="payDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="salary-filter-item w-month">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select id="payMonth" class="form-select">
              @php
                $months = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
                $mNow = (int) date('n');
                $yNow = (int) date('Y');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="salary-filter-item w-year">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="payYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="salary-filter-item w-period">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select id="payCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="salary-filter-item w-hold">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check d-flex align-items-center" style="height:40px;">
              <input class="form-check-input" type="checkbox" id="payOnHold" value="1">
              <label class="form-check-label ms-2" for="payOnHold">Yes</label>
            </div>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="salaryTable">
            <thead class="table-light text-uppercase small"></thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryGenerateModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0" id="salaryGenerateModalTitle">Generate Payroll</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <input type="hidden" id="genEmployeeId">

        <div id="generateSingleEmployeeWrap" class="text-center mb-3" style="display:none;">
          <div class="fs-2 fw-bold" id="generateSingleEmployeeName"></div>
        </div>

        <div class="row g-3 mb-3" id="generateScopeFilters">
          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="genPayBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="genPayDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Base Date From</label>
            <input type="date" id="baseDateFrom" class="form-control">
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Base Date To</label>
            <input type="date" id="baseDateTo" class="form-control">
          </div>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select id="genPayMonth" class="form-select">
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-2">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="genPayYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="genPayCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-md-3 d-grid">
            <button type="button" class="btn btn-primary" onclick="storePayrollSalary()">
              <i class="bi bi-lightning-charge"></i> Generate
            </button>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0" id="salaryDetailTitle">SSS Contribution Breakdown</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-3" id="salaryDetailEmployee">Employee</div>

        <div class="table-responsive">
          <table class="table table-bordered salary-detail-table mb-0">
            <thead class="table-light">
              <tr>
                <th style="width:70px;">No.</th>
                <th>Title</th>
                <th style="width:160px;" class="text-end">Amount</th>
              </tr>
            </thead>
            <tbody id="salaryDetailTbody">
              <tr>
                <td colspan="3" class="text-center text-muted">No detail available.</td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <th colspan="2" class="text-end">Total</th>
                <th class="text-end" id="salaryDetailTotal">0.00</th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  let salaryGenerateModal;
  let salaryDetailModal;
  let salaryDT;
  let salaryLoadTimer = null;
  let salaryRequestCounter = 0;
  let salaryColumns = [];

  $(document).ready(function () {
    salaryGenerateModal = new bootstrap.Modal(document.getElementById('salaryGenerateModal'));
    salaryDetailModal = new bootstrap.Modal(document.getElementById('salaryDetailModal'));

    if ($.fn.select2) {
      const s2Base = { width: 'resolve', dropdownAutoWidth: false };
      $('#payBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
      $('#payDept').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
      $('#payMonth, #payYear, #payCutoff').select2({ ...s2Base, minimumResultsForSearch: Infinity });
      $('#genPayBranch').select2({ ...s2Base, dropdownParent: $('#salaryGenerateModal'), placeholder: 'All Branch', allowClear: true });
      $('#genPayDept').select2({ ...s2Base, dropdownParent: $('#salaryGenerateModal'), placeholder: 'All Department', allowClear: true });
      $('#genPayMonth, #genPayYear, #genPayCutoff').select2({ ...s2Base, dropdownParent: $('#salaryGenerateModal'), minimumResultsForSearch: Infinity });
    }

    initSalaryDataTable();

    $('#paySalarySearch').on('keyup', function () {
      salaryDT.search(this.value).draw();
    });

    $('#payBranch, #payDept, #payMonth, #payYear, #payCutoff, #payOnHold').on('change', function () {
      autoLoadPayrollSalary();
    });

    $('#genPayMonth, #genPayYear, #genPayCutoff').on('change', function () {
      syncBaseDates();
    });

    syncGenerateModalWithMainFilters();
    syncBaseDates();
    viewPayrollSalary();
  });

  function initSalaryDataTable() {
    salaryDT = $('#salaryTable').DataTable({
      destroy: true,
      deferRender: true,
      paging: true,
      searching: true,
      ordering: false,
      autoWidth: false,
      responsive: false,
      scrollX: false,
      pageLength: 10,
      dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
      language: {
        emptyTable: 'No employee salary rows found.'
      }
    });
  }

  function autoLoadPayrollSalary() {
    clearTimeout(salaryLoadTimer);
    salaryLoadTimer = setTimeout(function () {
      viewPayrollSalary();
    }, 180);
  }

  function getPayrollFilters() {
    return {
      branch: $('#payBranch').val() || '',
      department: $('#payDept').val() || '',
      month: $('#payMonth').val(),
      year: $('#payYear').val(),
      cutoff: $('#payCutoff').val(),
      on_hold: $('#payOnHold').is(':checked') ? 1 : 0,
    };
  }

  function getGenerateFilters() {
    return {
      generate_branch: $('#genPayBranch').val() || '',
      generate_department: $('#genPayDept').val() || '',
      generate_employee_id: $('#genEmployeeId').val() || '',
      month: $('#genPayMonth').val(),
      year: $('#genPayYear').val(),
      cutoff: $('#genPayCutoff').val(),
      on_hold: $('#payOnHold').is(':checked') ? 1 : 0,
      base_date_from: $('#baseDateFrom').val(),
      base_date_to: $('#baseDateTo').val(),
    };
  }

  function syncGenerateModalWithMainFilters() {
    $('#genPayBranch').val($('#payBranch').val()).trigger('change');
    $('#genPayDept').val($('#payDept').val()).trigger('change');
    $('#genPayMonth').val($('#payMonth').val()).trigger('change');
    $('#genPayYear').val($('#payYear').val()).trigger('change');
    $('#genPayCutoff').val($('#payCutoff').val()).trigger('change');
  }

  function syncBaseDates() {
    const month = parseInt($('#genPayMonth').val() || $('#payMonth').val(), 10);
    const year = parseInt($('#genPayYear').val() || $('#payYear').val(), 10);
    const cutoff = String($('#genPayCutoff').val() || $('#payCutoff').val() || '1');

    if (!month || !year) {
      return;
    }

    const daysInMonth = new Date(year, month, 0).getDate();
    let fromDate = '';
    let toDate = '';

    if (cutoff === '1') {
      fromDate = `${year}-${String(month).padStart(2, '0')}-01`;
      toDate = `${year}-${String(month).padStart(2, '0')}-15`;
    } else if (cutoff === '2') {
      fromDate = `${year}-${String(month).padStart(2, '0')}-16`;
      toDate = `${year}-${String(month).padStart(2, '0')}-${String(daysInMonth).padStart(2, '0')}`;
    } else {
      fromDate = `${year}-${String(month).padStart(2, '0')}-01`;
      toDate = `${year}-${String(month).padStart(2, '0')}-${String(daysInMonth).padStart(2, '0')}`;
    }

    $('#baseDateFrom').val(fromDate);
    $('#baseDateTo').val(toDate);
  }

  function openSalaryGenerateModal(employeeId = '', employeeName = '') {
    syncGenerateModalWithMainFilters();
    syncBaseDates();

    $('#genEmployeeId').val(employeeId || '');

    if (employeeId) {
      $('#salaryGenerateModalTitle').text('Generate Payroll');
      $('#generateSingleEmployeeWrap').show();
      $('#generateSingleEmployeeName').text(employeeName || 'Employee');
      $('#generateScopeFilters').hide();
    } else {
      $('#salaryGenerateModalTitle').text('Generate Payroll');
      $('#generateSingleEmployeeWrap').hide();
      $('#generateSingleEmployeeName').text('');
      $('#generateScopeFilters').show();
    }

    salaryGenerateModal.show();
  }

  function renderSalaryHead(columns) {
    salaryColumns = columns || [];

    let html = '<tr>' +
      '<th class="sticky-no">No.</th>' +
      '<th class="sticky-name">Name</th>';

    salaryColumns.forEach(function (column, index) {
      const extraClass = index === 0 ? ' sticky-salary' : '';
      html += `<th class="text-end${extraClass}">${escapeHtml(column.label || '')}</th>`;
    });

    html += '<th class="text-end sticky-total">Total</th></tr>';
    $('#salaryTable thead').html(html);
  }

  function rebuildSalaryTable(columns) {
    if ($.fn.DataTable.isDataTable('#salaryTable')) {
      salaryDT.destroy();
    }

    renderSalaryHead(columns || []);
    $('#salaryTable tbody').empty();

    const defs = [
      { targets: 0, className: 'sticky-no text-center' },
      { targets: 1, className: 'sticky-name' }
    ];

    (columns || []).forEach(function (_column, index) {
      defs.push({
        targets: index + 2,
        className: 'num' + (index === 0 ? ' sticky-salary' : '')
      });
    });

    defs.push({ targets: (columns || []).length + 2, className: 'sticky-total num fw-semibold' });

    salaryDT = $('#salaryTable').DataTable({
      destroy: true,
      deferRender: true,
      paging: true,
      searching: true,
      ordering: false,
      autoWidth: false,
      responsive: false,
      scrollX: false,
      pageLength: 10,
      dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
      language: {
        emptyTable: 'No employee salary rows found.'
      },
      columnDefs: defs
    });
  }

  function renderSalaryRows(columns, list) {
    rebuildSalaryTable(columns || []);
    salaryDT.clear();

    (list || []).forEach(function (row, idx) {
      salaryDT.row.add(buildSalaryRow(row, idx, columns || []));
    });

    salaryDT.draw(false);
    salaryDT.columns.adjust().draw(false);

    if ($('#paySalarySearch').val()) {
      salaryDT.search($('#paySalarySearch').val()).draw();
    }
  }

  function buildSalaryRow(row, idx, columns) {
    const cells = [
      escapeHtml(String(row.no ?? (idx + 1))),
      `<button type="button" class="employee-pill" onclick="openSalaryGenerateModal('${escapeJs(row.employee_id ?? '')}','${escapeJs(row.employee_name ?? '')}')">${escapeHtml(row.employee_name ?? '')}</button>`
    ];

    (columns || []).forEach(function (column) {
      cells.push(renderAmountCell(row, column));
    });

    cells.push(`<span class="value-text">${escapeHtml(formatMoney(row.total ?? 0))}</span>`);
    return cells;
  }

  function renderAmountCell(row, column) {
    const cell = row.cells?.[column.key] || {};
    const amount = Number(cell.amount ?? row.amounts?.[column.key] ?? 0);
    const text = cell.text || formatMoney(amount);

    if (amount <= 0) {
      return `<span class="value-zero">${escapeHtml(text)}</span>`;
    }

    if (cell.clickable) {
      return `<span class="value-pill" onclick="openSalaryDetail(${Number(row.employee_id || 0)}, '${escapeJs(column.key)}')">${escapeHtml(text)}</span>`;
    }

    return `<span class="value-text">${escapeHtml(text)}</span>`;
  }

  function viewPayrollSalary() {
    const requestId = ++salaryRequestCounter;

    ajaxRequest({
      method: 'GET',
      url: @json(route('transaction.payroll.salary.load')),
      data: getPayrollFilters(),
      successCallback: function (res) {
        if (requestId !== salaryRequestCounter) {
          return;
        }

        renderSalaryRows(res.data?.columns || [], res.data?.list || []);
      },
      errorCallback: function (xhr) {
        if (requestId !== salaryRequestCounter) {
          return;
        }

        renderSalaryRows([], []);
        Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load salary rows.', 'error');
      }
    });
  }

  function storePayrollSalary() {
    ajaxRequest({
      method: 'POST',
      url: @json(route('transaction.payroll.salary.store')),
      data: {
        _token: '{{ csrf_token() }}',
        ...getGenerateFilters()
      },
      successCallback: function (res) {
        Swal.fire('Generated', res.message ?? 'Payroll generated.', 'success');
        salaryGenerateModal.hide();

        if (!$('#genEmployeeId').val()) {
          $('#payBranch').val($('#genPayBranch').val()).trigger('change');
          $('#payDept').val($('#genPayDept').val()).trigger('change');
        }

        $('#payMonth').val($('#genPayMonth').val()).trigger('change');
        $('#payYear').val($('#genPayYear').val()).trigger('change');
        $('#payCutoff').val($('#genPayCutoff').val()).trigger('change');

        viewPayrollSalary();
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Payroll generation failed.', 'error');
      }
    });
  }

  function openSalaryDetail(employeeId, columnKey) {
    ajaxRequest({
      method: 'GET',
      url: '{{ url('/transaction/payroll/salary/detail') }}',
      data: {
        ...getPayrollFilters(),
        employee_id: employeeId,
        column: columnKey,
      },
      successCallback: function (res) {
        const data = res.data || {};
        const list = data.list || [];

        $('#salaryDetailTitle').text((data.label || 'SSS Contribution') + ' Breakdown');
        $('#salaryDetailEmployee').text(data.employee_name || 'Employee');
        $('#salaryDetailTotal').text(data.total_text || '0.00');

        if (!list.length) {
          $('#salaryDetailTbody').html(`
            <tr>
              <td colspan="3" class="text-center text-muted">No detail available.</td>
            </tr>
          `);
        } else {
          let html = '';
          list.forEach(function (row) {
            html += `
              <tr>
                <td>${escapeHtml(String(row.no ?? ''))}</td>
                <td>${escapeHtml(row.title ?? '')}</td>
                <td class="text-end">${escapeHtml(row.amount_text ?? '0.00')}</td>
              </tr>
            `;
          });
          $('#salaryDetailTbody').html(html);
        }

        salaryDetailModal.show();
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load salary detail.', 'error');
      }
    });
  }

  function downloadPayroll(type) {
    const qs = new URLSearchParams(getPayrollFilters()).toString();
    const url = @json(route('transaction.payroll.salary.download', ['type' => '__TYPE__'])).replace('__TYPE__', type) + '?' + qs;
    window.location.href = url;
  }

  function printPayroll() {
    const qs = new URLSearchParams(getPayrollFilters()).toString();
    window.open(@json(route('transaction.payroll.salary.print')) + '?' + qs, '_blank');
  }

  function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function escapeJs(str) {
    return String(str ?? '')
      .replaceAll('\\', '\\\\')
      .replaceAll("'", "\\'")
      .replaceAll('"', '\\"')
      .replaceAll('\n', '\\n')
      .replaceAll('\r', '\\r');
  }
</script>
@endpush
