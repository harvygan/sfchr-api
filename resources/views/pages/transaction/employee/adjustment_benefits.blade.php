@extends('layouts.app')

@section('title', 'Adjustment Benefit')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #benefitSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #benefitTable th,
  #benefitTable td,
  #employeeTable th,
  #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .table-action{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }

  .period-badge{
    display:inline-flex;
    align-items:center;
    padding:6px 10px;
    border-radius:999px;
    font-size:.78rem;
    font-weight:600;
    background:#eff6ff;
    color:#1d4ed8;
    border:1px solid #bfdbfe;
  }

  .empty-state{
    text-align:center;
    padding:40px 20px;
    color:#64748b;
  }

  .empty-state i{
    font-size:2rem;
    color:#cbd5e1;
    margin-bottom:10px;
    display:block;
  }

  #abAmount,
  #ebAmount{
    text-align:right;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="adjustment_benefit" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Adjustment Benefit</h5>
        <small class="text-muted">Manage employee benefit adjustments by payroll period.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="benefitSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >

        @can('create adjustment benefit')
        <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" id="btnAddNew">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              <option value="">All</option>
              @foreach(range(1,12) as $m)
                <option value="{{ $m }}">
                  {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="filterYear">
              <option value="">All</option>
              @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                <option value="{{ $y }}">{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select class="form-select" id="filterPeriod">
              <option value="">All</option>
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Records refresh automatically when filters change.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="benefitTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Employee Name</th>
                <th class="text-end">Amount</th>
                <th>Benefit Type</th>
                <th>Month</th>
                <th>Year</th>
                <th>Period</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div id="benefitEmptyState" class="empty-state d-none">
        <i class="bi bi-inbox"></i>
        <div class="fw-semibold mb-1">No adjustment benefits found</div>
        <div class="small">Try changing filters or add a new record.</div>
      </div>

    </div>
  </div>
</div>

{{-- ADD MODAL --}}
<div class="modal fade" id="addBenefitModal" tabindex="-1" aria-labelledby="addBenefitModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-0" id="addBenefitModalLabel">Add Record</h5>
          <small class="text-muted">Create a new adjustment benefit entry</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4 bg-light">
        <form id="addBenefitForm">
          @csrf

          <div class="bg-white rounded-3 p-3 shadow-sm">
            <div class="row g-3">

              <div class="col-12">
                <label for="abBenefit" class="form-label fw-semibold">Benefit</label>
                <select class="form-select" id="abBenefit" name="benefitid">
                  <option value="">Select benefit</option>
                  @foreach($benefits as $benefit)
                    <option value="{{ $benefit->id }}">
                      {{ $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Benefit '.$benefit->id }}
                    </option>
                  @endforeach
                </select>
              </div>

              <div class="col-12">
                <label class="form-label fw-semibold">Employee</label>

                <input type="hidden" id="abEmployeeId" name="emid">

                <div class="input-group">
                  <input
                    type="text"
                    class="form-control"
                    id="abEmployeeName"
                    placeholder="Select employee..."
                    readonly
                  >

                  <button
                    type="button"
                    class="btn btn-outline-primary"
                    id="btnPickEmployee"
                    title="Search employee"
                  >
                    <i class="bi bi-search"></i> Pick
                  </button>
                </div>
              </div>

              <div class="col-md-4">
                <label for="abAmount" class="form-label fw-semibold">Amount</label>
                <input type="text" class="form-control" id="abAmount" name="amt" placeholder="0.00" autocomplete="off">
              </div>

              <div class="col-md-3">
                <label for="abMonth" class="form-label fw-semibold">Month</label>
                <select class="form-select" id="abMonth" name="mnth">
                  <option value="">Month</option>
                  @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}">
                      {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                    </option>
                  @endfor
                </select>
              </div>

              <div class="col-md-2">
                <label for="abYear" class="form-label fw-semibold">Year</label>
                <select class="form-select" id="abYear" name="yr">
                  <option value="">Year</option>
                  @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                    <option value="{{ $y }}">{{ $y }}</option>
                  @endfor
                </select>
              </div>

              <div class="col-md-3">
                <label for="abPeriod" class="form-label fw-semibold">Period</label>
                <select class="form-select" id="abPeriod" name="period">
                  <option value="">Select period</option>
                  <option value="1">15th of the Month</option>
                  <option value="2">30th of the Month</option>
                </select>
              </div>

            </div>
          </div>
        </form>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="btnSaveBenefit">
          <i class="bi bi-save me-1"></i> Save
        </button>
      </div>

    </div>
  </div>
</div>

{{-- EDIT MODAL --}}
<div class="modal fade" id="editBenefitModal" tabindex="-1" aria-labelledby="editBenefitModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-0" id="editBenefitModalLabel">Edit Record</h5>
          <small class="text-muted">Update adjustment benefit entry</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4 bg-light">
        <form id="editBenefitForm">
          @csrf
          <input type="hidden" id="ebId" name="id">

          <div class="bg-white rounded-3 p-3 shadow-sm">
            <div class="row g-3">

              <div class="col-12">
                <label for="ebBenefit" class="form-label fw-semibold">Benefit</label>
                <select class="form-select" id="ebBenefit" name="benefitid">
                  <option value="">Select benefit</option>
                  @foreach($benefits as $benefit)
                    <option value="{{ $benefit->id }}">
                      {{ $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Benefit '.$benefit->id }}
                    </option>
                  @endforeach
                </select>
              </div>

              <div class="col-12">
                <label class="form-label fw-semibold">Employee</label>

                <input type="hidden" id="ebEmployeeId" name="emid">

                <div class="input-group">
                  <input
                    type="text"
                    class="form-control"
                    id="ebEmployeeName"
                    placeholder="Select employee..."
                    readonly
                  >

                  <button
                    type="button"
                    class="btn btn-outline-primary"
                    id="btnPickEmployeeEdit"
                    title="Search employee"
                  >
                    <i class="bi bi-search"></i> Pick
                  </button>
                </div>
              </div>

              <div class="col-md-4">
                <label for="ebAmount" class="form-label fw-semibold">Amount</label>
                <input type="text" class="form-control" id="ebAmount" name="amt" placeholder="0.00" autocomplete="off">
              </div>

              <div class="col-md-3">
                <label for="ebMonth" class="form-label fw-semibold">Month</label>
                <select class="form-select" id="ebMonth" name="mnth">
                  <option value="">Month</option>
                  @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}">
                      {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                    </option>
                  @endfor
                </select>
              </div>

              <div class="col-md-2">
                <label for="ebYear" class="form-label fw-semibold">Year</label>
                <select class="form-select" id="ebYear" name="yr">
                  <option value="">Year</option>
                  @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                    <option value="{{ $y }}">{{ $y }}</option>
                  @endfor
                </select>
              </div>

              <div class="col-md-3">
                <label for="ebPeriod" class="form-label fw-semibold">Period</label>
                <select class="form-select" id="ebPeriod" name="period">
                  <option value="">Select period</option>
                  <option value="1">15th of the Month</option>
                  <option value="2">30th of the Month</option>
                </select>
              </div>

            </div>
          </div>
        </form>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="btnUpdateBenefit">
          <i class="bi bi-save me-1"></i> Update
        </button>
      </div>

    </div>
  </div>
</div>

{{-- EMPLOYEE PICKER MODAL --}}
<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <h5 class="modal-title fw-bold">Employee List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">

        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-4">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All</option>
            </select>
          </div>

          <div class="col-lg-4">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All</option>
            </select>
          </div>

          <div class="col-lg-4 d-flex justify-content-lg-end">
            <input
              type="text"
              id="employeeModalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
              style="width:280px;"
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="180">Designation</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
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

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const monthNames = {
    1: 'January',
    2: 'February',
    3: 'March',
    4: 'April',
    5: 'May',
    6: 'June',
    7: 'July',
    8: 'August',
    9: 'September',
    10: 'October',
    11: 'November',
    12: 'December'
  };

  let activeEmployeeTarget = 'add';
  let employeeRowsCache = [];

  function money(value) {
    const num = Number(String(value ?? 0).replace(/,/g, ''));
    return isNaN(num) ? '0.00' : num.toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function monthLabel(month) {
    const parsed = parseInt(month, 10);
    return monthNames[parsed] ?? month ?? '';
  }

  function periodLabel(period) {
    if (String(period) === '1') return '15th of the Month';
    if (String(period) === '2') return '30th of the Month';
    return 'All';
  }

  function toastSuccess(message) {
    Swal.fire({
      icon: 'success',
      title: 'Success',
      text: message,
      timer: 1600,
      showConfirmButton: false
    });
  }

  function toastError(message) {
    Swal.fire({
      icon: 'error',
      title: 'Error',
      text: message
    });
  }

  function restrictMoneyInput(selector) {
    $(document).on('input', selector, function () {
      let value = $(this).val();
      value = value.replace(/[^0-9.]/g, '');

      const parts = value.split('.');
      if (parts.length > 2) {
        value = parts[0] + '.' + parts.slice(1).join('');
      }

      const fixedParts = value.split('.');
      if (fixedParts[1]) {
        fixedParts[1] = fixedParts[1].substring(0, 2);
        value = fixedParts[0] + '.' + fixedParts[1];
      }

      $(this).val(value);
    });

    $(document).on('blur', selector, function () {
      let value = $(this).val().replace(/,/g, '').trim();

      if (value === '' || isNaN(value)) {
        $(this).val('');
        return;
      }

      $(this).val(parseFloat(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      }));
    });
  }

  restrictMoneyInput('#abAmount');
  restrictMoneyInput('#ebAmount');

  const benefitTable = $('#benefitTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    language: {
      emptyTable: 'No records available for the selected period.'
    },
    columnDefs: [
      { targets: [0], className: 'text-center' },
      { targets: [2], className: 'text-end' },
      { targets: [7], className: 'text-center' }
    ]
  });

  const employeeTable = $('#employeeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    columnDefs: [
      { targets: [6], orderable: false, searchable: false, className: 'text-center' }
    ]
  });

  const addBenefitModal = new bootstrap.Modal(document.getElementById('addBenefitModal'));
  const editBenefitModal = new bootstrap.Modal(document.getElementById('editBenefitModal'));
  const empModalEl = document.getElementById('employeeModal');
  const empModal = new bootstrap.Modal(empModalEl);

  if ($.fn.select2) {
    const s2Base = { width: 'resolve', dropdownAutoWidth: false };

    $('#filterMonth').select2({
      ...s2Base,
      placeholder: 'All',
      allowClear: true,
      minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
      ...s2Base,
      placeholder: 'All',
      allowClear: true,
      minimumResultsForSearch: Infinity
    });

    $('#filterPeriod').select2({
      ...s2Base,
      placeholder: 'All',
      allowClear: true,
      minimumResultsForSearch: Infinity
    });

    $('#abBenefit, #abMonth, #abYear, #abPeriod').select2({
      ...s2Base,
      dropdownParent: $('#addBenefitModal')
    });

    $('#ebBenefit, #ebMonth, #ebYear, #ebPeriod').select2({
      ...s2Base,
      dropdownParent: $('#editBenefitModal')
    });

    $('#empFilterBranch').select2({
      ...s2Base,
      placeholder: 'All',
      allowClear: true,
      dropdownParent: $('#employeeModal')
    });

    $('#empFilterDepartment').select2({
      ...s2Base,
      placeholder: 'All',
      allowClear: true,
      dropdownParent: $('#employeeModal')
    });
  }

  function renderActionButtons(row) {
    let html = `<div class="d-inline-flex gap-1">`;

    @can('update adjustment benefit')
    html += `
      <button
        type="button"
        class="btn btn-sm btn-outline-success table-action btn-edit"
        data-id="${row.id}"
        title="Edit"
      >
        <i class="bi bi-pencil-square"></i>
      </button>
    `;
    @endcan

    @can('delete adjustment benefit')
    html += `
      <button
        type="button"
        class="btn btn-sm btn-outline-danger table-action btn-delete"
        data-id="${row.id}"
        title="Delete"
      >
        <i class="bi bi-trash"></i>
      </button>
    `;
    @endcan

    html += `</div>`;
    return html;
  }

  function renderBenefits(rows = []) {
    benefitTable.clear();

    rows.forEach(function (row, index) {
      benefitTable.row.add([
        index + 1,
        row.employee_name ?? '',
        money(row.amt ?? 0),
        row.benefit_name ?? '',
        monthLabel(row.mnth),
        row.yr ?? '',
        `<span class="period-badge">${periodLabel(row.period)}</span>`,
        renderActionButtons(row)
      ]);
    });

    benefitTable.draw(false);

    if (rows.length === 0) {
      $('#benefitEmptyState').removeClass('d-none');
    } else {
      $('#benefitEmptyState').addClass('d-none');
    }
  }

  function loadBenefits() {
    $.ajax({
      url: '{{ route("transaction.employee.adjustment_benefits.list") }}',
      method: 'GET',
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        period: $('#filterPeriod').val()
      },
      beforeSend: function () {
        renderBenefits([]);
      },
      success: function (res) {
        renderBenefits(res.data ?? []);
      },
      error: function (xhr) {
        console.error('loadBenefits error:', xhr.responseText || xhr);
        renderBenefits([]);
        toastError(xhr.responseJSON?.message ?? 'Failed to load adjustment benefit records.');
      }
    });
  }

  function populateEmployeeFilters(rows = []) {
    const currentBranch = $('#empFilterBranch').val();
    const currentDepartment = $('#empFilterDepartment').val();

    $('#empFilterBranch').find('option:not(:first)').remove();
    $('#empFilterDepartment').find('option:not(:first)').remove();

    const branches = new Map();
    const departments = new Map();

    rows.forEach(function (r) {
      const branchId = r.branch_id ?? r.branchId ?? '';
      const branchName = r.branch ?? r.branch_name ?? '';

      if (branchId && branchName && !branches.has(String(branchId))) {
        branches.set(String(branchId), branchName);
      }

      const departmentId = r.department_id ?? r.dept_id ?? r.departmentId ?? '';
      const departmentName = r.department ?? r.department_name ?? '';

      if (departmentId && departmentName && !departments.has(String(departmentId))) {
        departments.set(String(departmentId), departmentName);
      }
    });

    branches.forEach(function (name, id) {
      $('#empFilterBranch').append(new Option(name, id, false, false));
    });

    departments.forEach(function (name, id) {
      $('#empFilterDepartment').append(new Option(name, id, false, false));
    });

    if (currentBranch && $('#empFilterBranch option[value="' + currentBranch + '"]').length) {
      $('#empFilterBranch').val(currentBranch);
    } else {
      $('#empFilterBranch').val('');
    }

    if (currentDepartment && $('#empFilterDepartment option[value="' + currentDepartment + '"]').length) {
      $('#empFilterDepartment').val(currentDepartment);
    } else {
      $('#empFilterDepartment').val('');
    }

    $('#empFilterBranch').trigger('change.select2');
    $('#empFilterDepartment').trigger('change.select2');
  }

  function renderEmployees(rows = []) {
    employeeTable.clear();

    const branchFilter = $('#empFilterBranch').val();
    const departmentFilter = $('#empFilterDepartment').val();

    const filteredRows = rows.filter(function (r) {
      const rowBranch = String(r.branch_id ?? r.branchId ?? '');
      const rowDepartment = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');

      if (branchFilter && rowBranch !== String(branchFilter)) return false;
      if (departmentFilter && rowDepartment !== String(departmentFilter)) return false;

      return true;
    });

    filteredRows.forEach(function (r, i) {
      const id = r.id ?? r.employee_id ?? '';
      const code = r.code ?? r.employee_code ?? r.emp_code ?? r.id_number ?? '';
      const name = r.employee_name ?? r.name ?? '';
      const designation = r.designation ?? r.position ?? '';
      const department = r.department ?? r.department_name ?? '';
      const branch = r.branch ?? r.branch_name ?? '';

      employeeTable.row.add([
        i + 1,
        code,
        name,
        designation,
        department,
        branch,
        `<button
          type="button"
          class="btn btn-sm btn-outline-primary fw-semibold"
          data-pick-emp="1"
          data-id="${id}"
          data-name="${String(name).replace(/"/g, '&quot;')}"
        >
          Select
        </button>`
      ]);
    });

    employeeTable.draw(false);
    employeeTable.columns.adjust().draw(false);
  }

  function loadEmployees() {
    $.ajax({
      url: '{{ route("transaction.employee.adjustment_benefits.employee-list") }}',
      method: 'GET',
      success: function (res) {
        employeeRowsCache = res.data ?? [];
        populateEmployeeFilters(employeeRowsCache);
        renderEmployees(employeeRowsCache);
      },
      error: function (xhr) {
        console.error('loadEmployees error:', xhr.responseText || xhr);
        employeeRowsCache = [];
        populateEmployeeFilters([]);
        renderEmployees([]);
        toastError(xhr.responseJSON?.message ?? 'Failed to load employees.');
      }
    });
  }

  function resetAddForm() {
    $('#addBenefitForm')[0].reset();
    $('#abEmployeeId').val('');
    $('#abEmployeeName').val('');

    if ($.fn.select2) {
      $('#abBenefit').val('').trigger('change');
      $('#abMonth').val('').trigger('change');
      $('#abYear').val('').trigger('change');
      $('#abPeriod').val('').trigger('change');
    }
  }

  $('#benefitSearch').on('keyup', function () {
    benefitTable.search(this.value).draw();
  });

  $('#employeeModalSearch').on('keyup', function () {
    employeeTable.search(this.value).draw();
  });

  $('#filterMonth, #filterYear, #filterPeriod').on('change', function () {
    loadBenefits();
  });

  $('#btnAddNew').on('click', function () {
    resetAddForm();
    addBenefitModal.show();
  });

  $('#btnPickEmployee').on('click', function () {
    activeEmployeeTarget = 'add';
    $('#employeeModalSearch').val('');
    employeeTable.search('').draw();

    if ($.fn.select2) {
      $('#empFilterBranch').val('').trigger('change');
      $('#empFilterDepartment').val('').trigger('change');
    }

    loadEmployees();
    empModal.show();
  });

  $('#btnPickEmployeeEdit').on('click', function () {
    activeEmployeeTarget = 'edit';
    $('#employeeModalSearch').val('');
    employeeTable.search('').draw();

    if ($.fn.select2) {
      $('#empFilterBranch').val('').trigger('change');
      $('#empFilterDepartment').val('').trigger('change');
    }

    loadEmployees();
    empModal.show();
  });

  $('#empFilterBranch, #empFilterDepartment').on('change', function () {
    renderEmployees(employeeRowsCache);
  });

  $(empModalEl).on('shown.bs.modal', function () {
    employeeTable.columns.adjust().draw(false);
  });

  $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function () {
    const id = $(this).attr('data-id');
    const name = $(this).attr('data-name');

    if (activeEmployeeTarget === 'edit') {
      $('#ebEmployeeId').val(id);
      $('#ebEmployeeName').val($('<div>').html(name).text());
    } else {
      $('#abEmployeeId').val(id);
      $('#abEmployeeName').val($('<div>').html(name).text());
    }

    empModal.hide();
  });

  $('#btnSaveBenefit').on('click', function () {
    const formData = {
      benefitid: $('#abBenefit').val(),
      emid: $('#abEmployeeId').val(),
      amt: $('#abAmount').val().replace(/,/g, ''),
      mnth: $('#abMonth').val(),
      yr: $('#abYear').val(),
      period: $('#abPeriod').val(),
      _token: '{{ csrf_token() }}'
    };

    $.ajax({
      url: '{{ route("transaction.employee.adjustment_benefits.store") }}',
      method: 'POST',
      data: formData,
      success: function (res) {
        addBenefitModal.hide();
        loadBenefits();
        toastSuccess(res.message ?? 'Saved successfully.');
      },
      error: function (xhr) {
        console.error(xhr);
        toastError(xhr.responseJSON?.message ?? 'Failed to save record.');
      }
    });
  });

  $(document).on('click', '.btn-edit', function () {
    const id = $(this).data('id');

    $.ajax({
      url: '{{ url("transaction/employee/adjustment_benefits") }}/' + id,
      method: 'GET',
      success: function (res) {
        const row = res.data ?? {};

        $('#ebId').val(row.id ?? '');
        $('#ebEmployeeId').val(row.emid ?? '');
        $('#ebEmployeeName').val(row.employee_name ?? '');
        $('#ebAmount').val(money(row.amt ?? 0));

        if ($.fn.select2) {
          $('#ebBenefit').val(String(row.benefitid ?? '')).trigger('change');
          $('#ebMonth').val(String(row.mnth ?? '')).trigger('change');
          $('#ebYear').val(String(row.yr ?? '')).trigger('change');
          $('#ebPeriod').val(String(row.period ?? '')).trigger('change');
        } else {
          $('#ebBenefit').val(row.benefitid ?? '');
          $('#ebMonth').val(row.mnth ?? '');
          $('#ebYear').val(row.yr ?? '');
          $('#ebPeriod').val(row.period ?? '');
        }

        editBenefitModal.show();
      },
      error: function (xhr) {
        console.error(xhr);
        toastError(xhr.responseJSON?.message ?? 'Failed to fetch record.');
      }
    });
  });

  $('#btnUpdateBenefit').on('click', function () {
    const id = $('#ebId').val();

    const formData = {
      benefitid: $('#ebBenefit').val(),
      emid: $('#ebEmployeeId').val(),
      amt: $('#ebAmount').val().replace(/,/g, ''),
      mnth: $('#ebMonth').val(),
      yr: $('#ebYear').val(),
      period: $('#ebPeriod').val(),
      _token: '{{ csrf_token() }}',
      _method: 'PUT'
    };

    $.ajax({
      url: '{{ url("transaction/employee/adjustment_benefits/update") }}/' + id,
      method: 'POST',
      data: formData,
      success: function (res) {
        editBenefitModal.hide();
        loadBenefits();
        toastSuccess(res.message ?? 'Record updated successfully.');
      },
      error: function (xhr) {
        console.error(xhr);
        toastError(xhr.responseJSON?.message ?? 'Failed to update record.');
      }
    });
  });

  $(document).on('click', '.btn-delete', function () {
    const id = $(this).data('id');

    Swal.fire({
      icon: 'warning',
      title: 'Delete this record?',
      text: 'This action cannot be undone.',
      showCancelButton: true,
      confirmButtonText: 'Yes, delete',
      cancelButtonText: 'Cancel',
      reverseButtons: true
    }).then((result) => {
      if (!result.isConfirmed) return;

      $.ajax({
        url: '{{ url("transaction/employee/adjustment_benefits/delete") }}/' + id,
        method: 'POST',
        data: {
          _token: '{{ csrf_token() }}',
          _method: 'DELETE'
        },
        success: function (res) {
          loadBenefits();
          toastSuccess(res.message ?? 'Record deleted successfully.');
        },
        error: function (xhr) {
          console.error(xhr);
          toastError(xhr.responseJSON?.message ?? 'Failed to delete record.');
        }
      });
    });
  });

  loadBenefits();
});
</script>
@endpush