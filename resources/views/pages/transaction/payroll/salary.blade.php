@extends('layouts.app')

@section('title', 'Generate Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .payroll-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:wrap;
  }

  .payroll-filters-row .filter-item{ flex:1 1 180px; min-width:180px; }
  .payroll-filters-row .filter-item.w-220{ min-width:220px; }
  .payroll-filters-row .filter-item.w-160{ min-width:160px; }
  .payroll-filters-row .filter-item.w-120{ min-width:120px; max-width:120px; }
  .payroll-filters-row .filter-item.w-auto{ flex:0 0 auto; min-width:110px; }

  .salary-summary-strip{
    display:flex;
    justify-content:flex-end;
    margin-top:16px;
  }

  .salary-summary-box{
    min-width:200px;
    border:1px solid #e2e8f0;
    border-radius:14px;
    padding:12px 16px;
    background:#f8fafc;
    text-align:right;
  }

  .salary-summary-box .label{
    display:block;
    font-size:.8rem;
    text-transform:uppercase;
    color:#64748b;
    font-weight:700;
  }

  .salary-summary-box .amount{
    display:block;
    font-size:1.8rem;
    line-height:1.1;
    font-weight:800;
    color:#0f172a;
  }

  #salaryTable{
    width:100% !important;
  }

  #salaryTable th,
  #salaryTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #salaryTable th.text-end,
  #salaryTable td.text-end{
    text-align:right !important;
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

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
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
          style="width:280px;"
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="payroll-filters-row">
          <div class="filter-item w-220">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="payBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="filter-item w-220">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="payDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="filter-item w-auto">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check d-flex align-items-center" style="height:38px;">
              <input class="form-check-input" type="checkbox" id="payOnHold" value="1">
              <label class="form-check-label ms-2" for="payOnHold">Yes</label>
            </div>
          </div>

          <div class="filter-item w-160">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select id="payMonth" class="form-select">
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

          <div class="filter-item w-120">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="payYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="filter-item w-160">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="payCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="salaryTable">
          <thead class="table-light text-uppercase small">
            <tr id="salaryHeadRow">
              <th style="width:70px;">No.</th>
              <th style="min-width:280px;">Name</th>
              <th style="width:160px;" class="text-end">Total</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

      <div class="salary-summary-strip">
        <div class="salary-summary-box">
          <span class="label">Grand Total</span>
          <span class="amount" id="payrollGrandTotalText">0.00</span>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryGenerateModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">Generate Payroll</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="row g-3 mb-3">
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
@endsection

@push('scripts')
<script>
  let salaryGenerateModal = null;
  let salaryDT = null;
  let salaryLoadTimer = null;
  let salaryRequestCounter = 0;
  let salarySuppressAutoLoad = false;

  $(document).ready(function () {
    salaryGenerateModal = new bootstrap.Modal(document.getElementById('salaryGenerateModal'));

    if ($.fn.select2) {
      const s2Base = { width: 'resolve', dropdownAutoWidth: false };

      $('#payBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
      $('#payDept').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
      $('#payMonth').select2({ ...s2Base, minimumResultsForSearch: Infinity });
      $('#payYear').select2({ ...s2Base, minimumResultsForSearch: Infinity });
      $('#payCutoff').select2({ ...s2Base, minimumResultsForSearch: Infinity });

      $('#genPayBranch').select2({ ...s2Base, dropdownParent: $('#salaryGenerateModal'), placeholder: 'All Branch', allowClear: true });
      $('#genPayDept').select2({ ...s2Base, dropdownParent: $('#salaryGenerateModal'), placeholder: 'All Department', allowClear: true });
      $('#genPayMonth').select2({ ...s2Base, dropdownParent: $('#salaryGenerateModal'), minimumResultsForSearch: Infinity });
      $('#genPayYear').select2({ ...s2Base, dropdownParent: $('#salaryGenerateModal'), minimumResultsForSearch: Infinity });
      $('#genPayCutoff').select2({ ...s2Base, dropdownParent: $('#salaryGenerateModal'), minimumResultsForSearch: Infinity });
    }

    $('#paySalarySearch').on('keyup', function () {
      if (salaryDT) {
        salaryDT.search(this.value).draw();
      }
    });

    $('#payBranch, #payDept, #payMonth, #payYear, #payCutoff, #payOnHold').on('change', function () {
      if (salarySuppressAutoLoad) {
        return;
      }
      autoLoadPayrollSalary();
    });

    $('#genPayMonth, #genPayYear, #genPayCutoff').on('change', function () {
      syncBaseDates();
    });

    syncGenerateModalWithMainFilters();
    syncBaseDates();
    buildSalaryTable([], []);
    loadPayrollSalary();
  });

  function toArray(value) {
    if (Array.isArray(value)) {
      return value;
    }

    if (value && typeof value === 'object') {
      return Object.values(value);
    }

    return [];
  }

  function extractPayload(res) {
    if (res && res.data && typeof res.data === 'object') {
      return res.data;
    }

    if (res && typeof res === 'object') {
      return res;
    }

    return {};
  }

  function autoLoadPayrollSalary() {
    clearTimeout(salaryLoadTimer);
    salaryLoadTimer = setTimeout(function () {
      loadPayrollSalary();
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
      month: $('#genPayMonth').val(),
      year: $('#genPayYear').val(),
      cutoff: $('#genPayCutoff').val(),
      on_hold: $('#payOnHold').is(':checked') ? 1 : 0,
      base_date_from: $('#baseDateFrom').val(),
      base_date_to: $('#baseDateTo').val(),
    };
  }

  function setSelectValue(selector, value) {
    $(selector).val(value);
    if ($.fn.select2 && $(selector).data('select2')) {
      $(selector).trigger('change.select2');
    } else {
      $(selector).trigger('change');
    }
  }

  function syncGenerateModalWithMainFilters() {
    setSelectValue('#genPayBranch', $('#payBranch').val());
    setSelectValue('#genPayDept', $('#payDept').val());
    setSelectValue('#genPayMonth', $('#payMonth').val());
    setSelectValue('#genPayYear', $('#payYear').val());
    setSelectValue('#genPayCutoff', $('#payCutoff').val());
  }

  function syncBaseDates() {
    const month = parseInt($('#genPayMonth').val() || $('#payMonth').val(), 10);
    const year = parseInt($('#genPayYear').val() || $('#payYear').val(), 10);
    const cutoff = String($('#genPayCutoff').val() || $('#payCutoff').val() || '1');

    if (!month || !year) {
      return;
    }

    const daysInMonth = new Date(year, month, 0).getDate();
    const mm = String(month).padStart(2, '0');

    let fromDate = '';
    let toDate = '';

    if (cutoff === '1') {
      fromDate = `${year}-${mm}-01`;
      toDate = `${year}-${mm}-15`;
    } else if (cutoff === '2') {
      fromDate = `${year}-${mm}-16`;
      toDate = `${year}-${mm}-${String(daysInMonth).padStart(2, '0')}`;
    } else {
      fromDate = `${year}-${mm}-01`;
      toDate = `${year}-${mm}-${String(daysInMonth).padStart(2, '0')}`;
    }

    $('#baseDateFrom').val(fromDate);
    $('#baseDateTo').val(toDate);
  }

  function openSalaryGenerateModal() {
    syncGenerateModalWithMainFilters();
    syncBaseDates();
    salaryGenerateModal.show();
  }

  function destroySalaryTable() {
    if ($.fn.DataTable.isDataTable('#salaryTable')) {
      $('#salaryTable').DataTable().clear().destroy();
    }
  }

  function buildSalaryTable(columns, rows) {
    destroySalaryTable();

    const safeColumns = toArray(columns);
    const safeRows = toArray(rows);

    let thead = '<thead class="table-light text-uppercase small"><tr>';
    thead += '<th style="width:70px;">No.</th>';
    thead += '<th style="min-width:280px;">Name</th>';

    safeColumns.forEach(function (column) {
      thead += `<th class="text-end" style="min-width:140px;">${escapeHtml(column.label || '')}</th>`;
    });

    thead += '<th style="width:160px;" class="text-end">Total</th>';
    thead += '</tr></thead>';

    let tbody = '<tbody>';

    safeRows.forEach(function (row, idx) {
      tbody += '<tr>';
      tbody += `<td>${escapeHtml(String(row.no ?? (idx + 1)))}</td>`;
      tbody += `<td>${escapeHtml(row.employee_name ?? row.name ?? '')}</td>`;

      safeColumns.forEach(function (column) {
        const key = column.key || '';
        const raw = row.amounts && row.amounts[key] !== undefined ? row.amounts[key] : 0;
        const value = Number(raw || 0);
        tbody += `<td class="text-end">${escapeHtml(value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }))}</td>`;
      });

      const total = Number(row.total ?? 0);
      const totalText = row.total_text ?? total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      tbody += `<td class="text-end fw-semibold">${escapeHtml(totalText)}</td>`;
      tbody += '</tr>';
    });

    tbody += '</tbody>';

    $('#salaryTable').html(thead + tbody);

    salaryDT = $('#salaryTable').DataTable({
      destroy: true,
      deferRender: true,
      processing: false,
      paging: true,
      searching: true,
      ordering: false,
      autoWidth: false,
      responsive: false,
      scrollX: true,
      pageLength: 10,
      language: {
        emptyTable: 'No employee salary rows found.'
      },
      dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>"
    });

    const searchValue = $('#paySalarySearch').val() || '';
    if (searchValue) {
      salaryDT.search(searchValue).draw();
    }

    salaryDT.columns.adjust().draw(false);
  }

  function loadPayrollSalary() {
    const requestId = ++salaryRequestCounter;

    ajaxRequest({
      method: 'GET',
      url: @json(route('transaction.payroll.salary.load')),
      data: getPayrollFilters(),
      successCallback: function (res) {
        if (requestId !== salaryRequestCounter) {
          return;
        }

        const payload = extractPayload(res);
        const columns = toArray(payload.columns);
        const list = toArray(payload.list);

        console.log('PAYROLL LOAD RESPONSE:', res);
        console.log('PAYROLL COLUMNS:', columns);
        console.log('PAYROLL LIST:', list);

        buildSalaryTable(columns, list);
        $('#payrollGrandTotalText').text(payload.grand_total || '0.00');
      },
      errorCallback: function (xhr) {
        if (requestId !== salaryRequestCounter) {
          return;
        }

        buildSalaryTable([], []);
        $('#payrollGrandTotalText').text('0.00');

        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load payroll salary.', 'error');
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
        salarySuppressAutoLoad = true;

        setSelectValue('#payBranch', $('#genPayBranch').val());
        setSelectValue('#payDept', $('#genPayDept').val());
        setSelectValue('#payMonth', $('#genPayMonth').val());
        setSelectValue('#payYear', $('#genPayYear').val());
        setSelectValue('#payCutoff', $('#genPayCutoff').val());

        salarySuppressAutoLoad = false;
        salaryGenerateModal.hide();

        Swal.fire('Generated', res.message ?? 'Payroll generated.', 'success');

        setTimeout(function () {
          loadPayrollSalary();
        }, 200);
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Payroll generation failed.', 'error');
      }
    });
  }

  function downloadPayroll(type) {
    const qs = new URLSearchParams(getPayrollFilters()).toString();
    const url = @json(route('transaction.payroll.salary.download', ['type' => '__TYPE__']))
      .replace('__TYPE__', type) + '?' + qs;

    window.location.href = url;
  }

  function printPayroll() {
    const qs = new URLSearchParams(getPayrollFilters()).toString();
    const url = @json(route('transaction.payroll.salary.print')) + '?' + qs;
    window.open(url, '_blank');
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }
</script>
@endpush