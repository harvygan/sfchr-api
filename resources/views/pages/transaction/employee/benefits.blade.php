@extends('layouts.app')

@section('title', 'Employee Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #benefitsSearch{
    width:260px;
  }

  #employeeBenefits .table-scroll{
    max-height:62vh;
  }

  #benefitsTable{
    width:100% !important;
    margin:0 !important;
  }

  #benefitsTable th,
  #benefitsTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #benefitsTable thead th{
    position:sticky;
    top:0;
    z-index:20;
    background:#f8fafc !important;
    font-weight:700;
    box-shadow:inset 0 -1px 0 #dbe3ee;
  }

  #benefitsTable th.sticky-col-1,
  #benefitsTable td.sticky-col-1{
    position:sticky;
    left:0;
    z-index:25;
    background:#fff;
    min-width:90px;
    max-width:90px;
    box-shadow:1px 0 0 #e5e7eb;
  }

  #benefitsTable th.sticky-col-2,
  #benefitsTable td.sticky-col-2{
    position:sticky;
    left:90px;
    z-index:25;
    background:#fff;
    min-width:280px;
    max-width:280px;
    box-shadow:1px 0 0 #e5e7eb;
  }

  #benefitsTable thead th.sticky-col-1,
  #benefitsTable thead th.sticky-col-2{
    z-index:30;
    background:#f8fafc !important;
  }

  .name-cell{
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
    font-weight:600;
    color:#0f172a;
  }

  .benefit-input{
    min-width:120px;
    height:34px;
    text-align:right;
    border-radius:10px;
    border:1px solid #d7dee8;
    padding:6px 10px;
    background:#fff;
  }

  .benefit-input:focus{
    border-color:#3b82f6;
    box-shadow:0 0 0 .2rem rgba(59,130,246,.12);
  }

  .benefit-input.is-saving{
    background:#fff7ed;
    border-color:#fdba74;
  }

  .benefit-input.is-saved{
    background:#ecfdf5;
    border-color:#86efac;
  }

  .benefit-input.is-error{
    background:#fef2f2;
    border-color:#fca5a5;
  }

  .head-benefit{
    display:flex;
    flex-direction:column;
    gap:2px;
    min-width:130px;
  }

  .head-benefit .title{
    font-weight:700;
    line-height:1.15;
  }

  .head-benefit .meta{
    font-size:.72rem;
    color:#64748b;
    font-weight:600;
  }

  .text-total{
    font-weight:800;
    color:#0f172a;
  }

  .mini-note{
    font-size:.80rem;
    color:#64748b;
  }

  .table-empty{
    padding:30px 16px;
    text-align:center;
    color:#64748b;
    font-weight:600;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employeeBenefits" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Benefits</h5>
        <small class="text-muted">Manage employee benefit amounts per scheduled payroll period.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <input
          type="text"
          id="benefitsSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Schedule Type</label>
            <select class="form-select" id="filterPeriod">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th and 30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <div class="mini-note">
              Changes are saved automatically after you stop typing.
            </div>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div class="mini-note">
          Sticky columns: <b>ID</b> and <b>Name</b>
        </div>
        <div class="mini-note" id="benefitsSummary">Ready.</div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0" id="benefitsTable">
            <thead>
              <tr id="headerRow">
                <th class="sticky-col-1 text-center">ID</th>
                <th class="sticky-col-2">Name</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td colspan="2" class="table-empty">Loading...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
let benefitsDT = null;

$(document).ready(function () {
  loadBranches();
  loadDepartments();
  loadBenefits();

  $('#benefitsSearch').on('keyup', function () {
    if (benefitsDT) {
      benefitsDT.search(this.value).draw();
    }
  });

  $('#filterBranch').on('change', function () {
    loadDepartments();
    loadBenefits();
  });

  $('#filterDepartment, #filterPeriod').on('change', function () {
    loadBenefits();
  });

  $(document).on('input', '.benefit-input', function () {
    const $input = $(this);
    clearTimeout($input.data('timer'));

    const timer = setTimeout(() => {
      saveBenefitCell($input);
    }, 700);

    $input.data('timer', timer);
  });

  $(document).on('blur', '.benefit-input', function () {
    const $input = $(this);
    clearTimeout($input.data('timer'));
    saveBenefitCell($input);
  });
});

function escapeHtml(str) {
  return String(str ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

function toNumber(value) {
  const cleaned = String(value ?? '').replace(/,/g, '').trim();
  const num = parseFloat(cleaned);
  return isNaN(num) ? 0 : num;
}

function formatMoney(value) {
  return toNumber(value).toLocaleString(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

function loadBranches() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.employee.benefits.branches') }}",
    data: {},
    successCallback: function (res) {
      const rows = res.data || [];
      const $branch = $('#filterBranch');

      $branch.empty().append('<option value="">All Branch</option>');

      rows.forEach(row => {
        $branch.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
      });

      if ($.fn.select2 && !$branch.hasClass('select2-hidden-accessible')) {
        $branch.select2({
          width: 'resolve',
          dropdownAutoWidth: false,
          placeholder: 'All Branch',
          allowClear: true
        });
      } else if ($.fn.select2) {
        $branch.trigger('change.select2');
      }
    }
  });
}

function loadDepartments() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.employee.benefits.departments') }}",
    data: {
      branch_id: $('#filterBranch').val()
    },
    successCallback: function (res) {
      const rows = res.data || [];
      const $department = $('#filterDepartment');

      $department.empty().append('<option value="">All Department</option>');

      rows.forEach(row => {
        $department.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
      });

      if ($.fn.select2 && !$department.hasClass('select2-hidden-accessible')) {
        $department.select2({
          width: 'resolve',
          dropdownAutoWidth: false,
          placeholder: 'All Department',
          allowClear: true
        });
      } else if ($.fn.select2) {
        $department.trigger('change.select2');
      }
    }
  });
}

function loadBenefits() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.employee.benefits.list') }}",
    data: {
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      period: $('#filterPeriod').val()
    },
    successCallback: function (res) {
      renderBenefits(res.data || { headers: [], rows: [] });
    },
    errorCallback: function () {
      renderBenefits({ headers: [], rows: [] });
      Swal.fire('Error', 'Unable to load employee benefits.', 'error');
    }
  });
}

function renderBenefits(payload) {
  const headers = payload.headers || [];
  const rows = payload.rows || [];

  const $theadRow = $('#headerRow');
  const $tbody = $('#benefitsTable tbody');

  $theadRow.find('th.dynamic-col, th.total-col').remove();

  headers.forEach(header => {
    $theadRow.append(`
      <th class="dynamic-col text-end">
        <div class="head-benefit">
          <span class="title">${escapeHtml(header.name)}</span>
          <span class="meta">${escapeHtml(header.code || '')}</span>
        </div>
      </th>
    `);
  });

  $theadRow.append(`
    <th class="total-col text-end">
      <div class="head-benefit">
        <span class="title">Total</span>
        <span class="meta">Scheduled Benefits</span>
      </div>
    </th>
  `);

  if (benefitsDT) {
    benefitsDT.destroy();
    benefitsDT = null;
  }

  $tbody.empty();

  if (!rows.length) {
    $tbody.html(`
      <tr>
        <td colspan="${headers.length + 3}" class="table-empty">
          No employees found for the selected filter.
        </td>
      </tr>
    `);

    $('#benefitsSummary').text(`0 employee(s), ${headers.length} scheduled benefit(s).`);
    return;
  }

  rows.forEach((emp) => {
    let rowHtml = `
      <tr>
        <td class="sticky-col-1 text-center fw-semibold">${escapeHtml(emp.ecode ?? emp.id)}</td>
        <td class="sticky-col-2">
          <div class="name-cell">${escapeHtml(emp.name)}</div>
        </td>
    `;

    headers.forEach(header => {
      const amount = emp.benefits && emp.benefits[header.id] !== undefined
        ? emp.benefits[header.id]
        : 0;

      rowHtml += `
        <td class="text-end">
          <input
            type="number"
            class="form-control form-control-sm benefit-input"
            step="0.01"
            min="0"
            value="${toNumber(amount)}"
            data-employee-id="${emp.id}"
            data-benefit-id="${header.id}"
            data-original="${toNumber(amount)}"
          >
        </td>
      `;
    });

    rowHtml += `
        <td class="text-end text-total">${formatMoney(emp.total || 0)}</td>
      </tr>
    `;

    $tbody.append(rowHtml);
  });

  benefitsDT = $('#benefitsTable').DataTable({
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    pageLength: 25,
    autoWidth: false,
    info: true,
    scrollX: false,
    dom:
      "<'dt-scroll'tr>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    language: {
      emptyTable: 'No employee records found.'
    },
    columnDefs: [
      { targets: '_all', defaultContent: '' }
    ]
  });

  $('#benefitsSearch').trigger('keyup');
  $('#benefitsSummary').text(`${rows.length} employee(s), ${headers.length} scheduled benefit(s).`);
}

function saveBenefitCell($input) {
  const employeeId = $input.data('employee-id');
  const benefitId = $input.data('benefit-id');
  const value = toNumber($input.val());
  const original = toNumber($input.attr('data-original'));

  if (!employeeId || !benefitId) return;
  if (value === original) return;

  $input.removeClass('is-saved is-error').addClass('is-saving');

  ajaxRequest({
    method: 'POST',
    url: "{{ route('transaction.employee.benefits.save-cell') }}",
    data: {
      _token: "{{ csrf_token() }}",
      employee_id: employeeId,
      benefit_id: benefitId,
      amount: value,
      period: $('#filterPeriod').val()
    },
    successCallback: function (res) {
      $input.removeClass('is-saving is-error').addClass('is-saved');
      $input.attr('data-original', value);

      const $row = $input.closest('tr');
      $row.find('.text-total').text(formatMoney(res.data?.row_total ?? 0));

      setTimeout(() => {
        $input.removeClass('is-saved');
      }, 1200);
    },
    errorCallback: function (xhr) {
      $input.removeClass('is-saving is-saved').addClass('is-error');

      const msg = xhr?.responseJSON?.message || 'Failed to save benefit amount.';
      Swal.fire('Error', msg, 'error');

      setTimeout(() => {
        $input.removeClass('is-error');
      }, 1800);
    }
  });
}
</script>
@endpush