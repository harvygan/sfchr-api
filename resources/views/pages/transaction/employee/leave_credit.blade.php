@extends('layouts.app')

@section('title', 'Leave Credit')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #leaveSearch { width: 260px; }

  #leave_credit .dataTables_wrapper,
  #leave_credit .dataTables_scroll,
  #leave_credit .dataTables_scrollBody{
    width:100% !important;
  }

  #leave_credit .dataTables_scrollBody{
    overflow:visible !important;
  }

  #leaveTable{
    width:100% !important;
    margin:0 !important;
  }

  #leaveTable th,
  #leaveTable td{
    vertical-align:middle;
  }

  #leaveTable thead th{
    white-space:nowrap;
    font-weight:800;
  }

  #leaveTable tbody td{
    white-space:nowrap;
  }

  .lc-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .lc-filters .form-select,
  .lc-filters .form-control{
    height:38px;
  }

  .lc-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .lc-input{
    height:34px;
    padding:6px 10px;
    text-align:right;
    min-width:120px;
  }

  .lc-select{
    height:34px;
    min-width:140px;
  }

  .lc-apply-btn{
    min-width:38px;
    height:30px;
    padding:0 10px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:8px;
    font-size:.82rem;
    font-weight:700;
    border:none;
    color:#fff;
    box-shadow:none;
  }

  .lc-apply-btn i{
    font-size:.9rem;
  }

  .lc-apply-btn-vl{
    background:#0d6efd;
  }

  .lc-apply-btn-vl:hover{
    background:#0b5ed7;
  }

  .lc-apply-btn-sl{
    background:#198754;
  }

  .lc-apply-btn-sl:hover{
    background:#157347;
  }

  .th-flex{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:8px;
  }

  .lc-status{
    font-size:.82rem;
    color:#64748b;
  }

  .lc-readonly{
    font-weight:700;
    text-align:right;
    display:block;
  }

  #monthlyLeaveModal .modal-content{
    border-radius:14px;
  }

  #monthlyLeaveModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e5e7eb;
  }

  #monthlyLeaveModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e5e7eb;
  }

  #monthlyLeaveModalLabel small{
    display:block;
    font-size:.78rem;
    font-weight:500;
    color:#64748b;
    margin-top:2px;
  }

  #mlSingleInput{
    text-align:right;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit</h5>
        <small class="text-muted">Filter by branch, department, year, and mode. Changes save automatically.</small>
      </div>

      <div class="d-flex align-items-center gap-3 flex-wrap justify-content-end">
        <div class="lc-status" id="autoSaveStatus">Auto-save ready</div>

        <input
          type="text"
          id="leaveSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="lc-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="filterYear">
              @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>
                  {{ $y }}
                </option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Mode</label>
            <select class="form-select" id="filterMode">
              <option value="annually" selected>Annually</option>
              <option value="monthly">Monthly</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="leaveTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="80" class="text-center">No.</th>
              <th>Name</th>
              <th width="140" class="text-center" id="thRemVL">{{ date('Y') - 1 }}<br>Rem. VL</th>
              <th width="140" class="text-center" id="thRemSL">{{ date('Y') - 1 }}<br>Rem. SL</th>

              <th width="170" class="text-center">
                <div class="th-flex">
                  <span>Monthly<br>VL</span>
                  <button class="lc-apply-btn lc-apply-btn-vl" type="button" id="btnMonthlyVL" title="Apply Vacation Leave to all rows">
                    <i class="bi bi-plus-lg"></i>
                  </button>
                </div>
              </th>

              <th width="170" class="text-center">
                <div class="th-flex">
                  <span>Monthly<br>SL</span>
                  <button class="lc-apply-btn lc-apply-btn-sl" type="button" id="btnMonthlySL" title="Apply Sick Leave to all rows">
                    <i class="bi bi-plus-lg"></i>
                  </button>
                </div>
              </th>

              <th width="140" class="text-center">Annually</th>
              <th width="140" class="text-center">Total</th>
              <th width="170" class="text-center">Effectivity</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="monthlyLeaveModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-semibold mb-0" id="monthlyLeaveModalLabel">Monthly Leave</h5>
          <small id="monthlyLeaveModalSubtext">Apply value to all rows</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" id="mlTargetField" value="monthly_vl">

        <div class="row g-3">
          <div class="col-12">
            <label class="form-label fw-semibold" id="mlSingleLabel">Vacation Leave</label>
            <input type="number" step="0.001" min="0" class="form-control" id="mlSingleInput" value="">
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-primary fw-semibold" type="button" id="btnMlOk">
          <i class="bi bi-check2-square"></i> Apply
        </button>
        <button class="btn btn-outline-secondary fw-semibold" type="button" data-bs-dismiss="modal">
          Close
        </button>
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const monthlyLeaveModalEl = document.getElementById('monthlyLeaveModal');
  const monthlyLeaveModal = monthlyLeaveModalEl ? new bootstrap.Modal(monthlyLeaveModalEl) : null;

  const branchUrl = @json(route('transaction.employee.leave_credit.branches'));
  const departmentUrl = @json(route('transaction.employee.leave_credit.departments'));
  const listUrl = @json(route('transaction.employee.leave_credit.list'));
  const saveUrl = @json(route('transaction.employee.leave_credit.save'));

  let autoSaveTimer = null;
  let isSaving = false;

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  function setAutoSaveStatus(message, type = 'idle') {
    const $status = $('#autoSaveStatus');
    $status.text(message);

    if (type === 'saving') {
      $status.css('color', '#2563eb');
    } else if (type === 'saved') {
      $status.css('color', '#16a34a');
    } else if (type === 'error') {
      $status.css('color', '#dc2626');
    } else {
      $status.css('color', '#64748b');
    }
  }

  function money(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    const finalValue = isNaN(number) ? 0 : number;

    if (finalValue === 0) {
      return '0';
    }

    return finalValue.toLocaleString(undefined, {
      minimumFractionDigits: 3,
      maximumFractionDigits: 3
    });
  }

  function toNumber(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    return isNaN(number) ? 0 : number;
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  const leaveDT = $('#leaveTable').DataTable({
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
      { targets: [0], className: 'text-center' },
      { targets: [2, 3, 4, 5, 6, 7], className: 'text-end' },
      { targets: [8], className: 'text-center' }
    ],
    language: {
      emptyTable: 'No leave credit records found.'
    }
  });

  const s2Base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  if ($.fn.select2) {
    $('#filterBranch').select2({
      ...s2Base,
      placeholder: 'All Branch',
      allowClear: true
    });

    $('#filterDepartment').select2({
      ...s2Base,
      placeholder: 'All Department',
      allowClear: true
    });

    $('#filterYear').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });

    $('#filterMode').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });
  }

  $('#leaveSearch').on('keyup', function () {
    leaveDT.search(this.value).draw();
  });

  $('#filterBranch').on('change', function () {
    loadDepartments($(this).val(), function () {
      loadLeaveCredits();
    });
  });

  $('#filterDepartment, #filterYear, #filterMode').on('change', function () {
    loadLeaveCredits();
  });

  $('#btnMonthlyVL').on('click', function () {
    $('#mlTargetField').val('monthly_vl');
    $('#mlSingleLabel').text('Vacation Leave');
    $('#monthlyLeaveModalLabel').text('Apply Monthly VL');
    $('#monthlyLeaveModalSubtext').text('Apply Vacation Leave value to all rows');
    $('#mlSingleInput').val('');
    if (monthlyLeaveModal) {
      monthlyLeaveModal.show();
    }
  });

  $('#btnMonthlySL').on('click', function () {
    $('#mlTargetField').val('monthly_sl');
    $('#mlSingleLabel').text('Sick Leave');
    $('#monthlyLeaveModalLabel').text('Apply Monthly SL');
    $('#monthlyLeaveModalSubtext').text('Apply Sick Leave value to all rows');
    $('#mlSingleInput').val('');
    if (monthlyLeaveModal) {
      monthlyLeaveModal.show();
    }
  });

  $('#btnMlOk').on('click', function () {
    const value = toNumber($('#mlSingleInput').val());
    const targetField = $('#mlTargetField').val();

    $(`.lc-field[data-field="${targetField}"]`).each(function () {
      $(this).val(value).trigger('change');
    });

    if (monthlyLeaveModal) {
      monthlyLeaveModal.hide();
    }
  });

  $(document).on('change input', '.lc-field', function () {
    updateComputedFields($(this).closest('tr'));
    scheduleAutoSave();
  });

  function scheduleAutoSave() {
    clearTimeout(autoSaveTimer);
    setAutoSaveStatus('Changes detected…', 'idle');

    autoSaveTimer = setTimeout(function () {
      saveLeaveCredits();
    }, 700);
  }

  function loadBranches() {
    ajaxRequest({
      method: 'GET',
      url: branchUrl,
      data: {},
      successCallback: function (res) {
        const rows = res.data || [];
        const $branch = $('#filterBranch');

        $branch.empty().append('<option value="">All Branch</option>');

        rows.forEach(function (row) {
          $branch.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
        });

        if ($.fn.select2) {
          $branch.trigger('change.select2');
        }

        loadDepartments($branch.val(), function () {
          loadLeaveCredits();
        });
      },
      errorCallback: function () {
        $('#filterBranch').html('<option value="">All Branch</option>');
        loadLeaveCredits();
      }
    });
  }

  function loadDepartments(branchId, callback = null) {
    ajaxRequest({
      method: 'GET',
      url: departmentUrl,
      data: {
        branch_id: branchId || ''
      },
      successCallback: function (res) {
        const rows = res.data || [];
        const $department = $('#filterDepartment');

        $department.empty().append('<option value="">All Department</option>');

        rows.forEach(function (row) {
          $department.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
        });

        if ($.fn.select2) {
          $department.trigger('change.select2');
        }

        if (typeof callback === 'function') {
          callback();
        }
      },
      errorCallback: function () {
        $('#filterDepartment').html('<option value="">All Department</option>');

        if (typeof callback === 'function') {
          callback();
        }
      }
    });
  }

  function loadLeaveCredits() {
    const year = parseInt($('#filterYear').val(), 10) || new Date().getFullYear();

    $('#thRemVL').html(`${year - 1}<br>Rem. VL`);
    $('#thRemSL').html(`${year - 1}<br>Rem. SL`);
    setAutoSaveStatus('Loading…', 'saving');

    ajaxRequest({
      method: 'GET',
      url: listUrl,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        year: $('#filterYear').val(),
        mode: $('#filterMode').val()
      },
      successCallback: function (res) {
        renderLeave(res.data || []);
        setAutoSaveStatus('Auto-save ready', 'idle');
      },
      errorCallback: function () {
        renderLeave([]);
        setAutoSaveStatus('Failed to load', 'error');
      }
    });
  }

  function makeInput(employeeId, field, value) {
    const numberValue = toNumber(value);

    return `
      <input
        type="number"
        step="0.001"
        min="0"
        class="form-control form-control-sm lc-input lc-field"
        data-emp-id="${employeeId}"
        data-field="${field}"
        value="${numberValue}"
      >
    `;
  }

  function makeEffectivity(employeeId, value) {
    const months = [
      'January', 'February', 'March', 'April', 'May', 'June',
      'July', 'August', 'September', 'October', 'November', 'December'
    ];

    const currentValue = String(value || '').toLowerCase();

    return `
      <select
        class="form-select form-select-sm lc-select lc-field"
        data-emp-id="${employeeId}"
        data-field="effectivity"
      >
        <option value="" ${currentValue === '' ? 'selected' : ''}>Select month</option>
        ${months.map(function (month) {
          const selected = currentValue === month.toLowerCase() ? 'selected' : '';
          return `<option value="${month}" ${selected}>${month}</option>`;
        }).join('')}
      </select>
    `;
  }

  function renderLeave(rows) {
    leaveDT.clear();

    rows.forEach(function (row, index) {
      const employeeId = row.employee_id ?? '';
      const employeeName = row.employee_name ?? '';
      const remVl = row.rem_vl ?? 0;
      const remSl = row.rem_sl ?? 0;
      const monthlyVl = row.monthly_vl ?? 0;
      const monthlySl = row.monthly_sl ?? 0;
      const annually = row.annually ?? 0;
      const total = row.total ?? 0;
      const effectivity = row.effectivity ?? '';

      leaveDT.row.add([
        index + 1,
        escapeHtml(employeeName),
        makeInput(employeeId, 'rem_vl', remVl),
        makeInput(employeeId, 'rem_sl', remSl),
        makeInput(employeeId, 'monthly_vl', monthlyVl),
        makeInput(employeeId, 'monthly_sl', monthlySl),
        `<div class="text-end lc-annually lc-readonly">${money(annually)}</div>`,
        `<div class="text-end lc-total lc-readonly">${money(total)}</div>`,
        makeEffectivity(employeeId, effectivity)
      ]);
    });

    leaveDT.draw(false);
    leaveDT.columns.adjust().draw(false);

    $('#leaveTable tbody tr').each(function () {
      updateComputedFields($(this));
    });
  }

  function getMonthsCovered(effectivity) {
    const map = {
      'january': 1,
      'february': 2,
      'march': 3,
      'april': 4,
      'may': 5,
      'june': 6,
      'july': 7,
      'august': 8,
      'september': 9,
      'october': 10,
      'november': 11,
      'december': 12
    };

    const monthNumber = map[String(effectivity || '').toLowerCase()] || 0;

    if (!monthNumber) {
      return 0;
    }

    return Math.max(13 - monthNumber, 0);
  }

  function updateComputedFields($row) {
    const remVl = toNumber($row.find('.lc-field[data-field="rem_vl"]').val());
    const remSl = toNumber($row.find('.lc-field[data-field="rem_sl"]').val());
    const monthlyVl = toNumber($row.find('.lc-field[data-field="monthly_vl"]').val());
    const monthlySl = toNumber($row.find('.lc-field[data-field="monthly_sl"]').val());
    const effectivity = $row.find('.lc-field[data-field="effectivity"]').val() || '';
    const mode = $('#filterMode').val();

    let annually = 0;

    if (mode === 'monthly') {
      annually = monthlyVl + monthlySl;
    } else {
      annually = (monthlyVl + monthlySl) * getMonthsCovered(effectivity);
    }

    const total = remVl + remSl + annually;

    $row.find('.lc-annually').text(money(annually));
    $row.find('.lc-total').text(money(total));
  }

  function saveLeaveCredits() {
    if (isSaving) {
      return;
    }

    const payload = [];

    $('#leaveTable tbody tr').each(function () {
      const $row = $(this);
      const employeeId = $row.find('.lc-field').first().data('emp-id');

      if (!employeeId) {
        return;
      }

      payload.push({
        employee_id: employeeId,
        rem_vl: toNumber($row.find('.lc-field[data-field="rem_vl"]').val()),
        rem_sl: toNumber($row.find('.lc-field[data-field="rem_sl"]').val()),
        monthly_vl: toNumber($row.find('.lc-field[data-field="monthly_vl"]').val()),
        monthly_sl: toNumber($row.find('.lc-field[data-field="monthly_sl"]').val()),
        effectivity: $row.find('.lc-field[data-field="effectivity"]').val() || ''
      });
    });

    if (!payload.length) {
      return;
    }

    isSaving = true;
    setAutoSaveStatus('Saving…', 'saving');

    ajaxRequest({
      method: 'POST',
      url: saveUrl,
      data: {
        year: $('#filterYear').val(),
        items: payload,
        _token: '{{ csrf_token() }}'
      },
      successCallback: function (res) {
        isSaving = false;
        setAutoSaveStatus(res.message || 'Saved', 'saved');
      },
      errorCallback: function (xhr) {
        isSaving = false;
        setAutoSaveStatus('Save failed', 'error');

        if (xhr?.responseJSON?.message) {
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: xhr.responseJSON.message
          });
        }
      }
    });
  }

  loadBranches();

});
</script>
@endpush