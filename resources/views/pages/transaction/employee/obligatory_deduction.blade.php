@extends('layouts.app')

@section('title', 'Obligatory Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #odSearch{
    width:260px;
  }

  #obligatory_deduction .card-header .btn,
  #obligatory_deduction .modal-footer .btn,
  #obligatory_deduction .modal-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #obligTable,
  #additionalTable{
    width:100% !important;
    margin:0 !important;
  }

  #obligTable th, #obligTable td,
  #additionalTable th, #additionalTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #obligatory_deduction .dataTables_wrapper,
  #obligatory_deduction .dataTables_scroll,
  #obligatory_deduction .dataTables_scrollBody{
    width:100% !important;
  }

  #obligatory_deduction .dataTables_scrollBody{
    overflow:visible !important;
  }

  .od-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .od-filters .form-select,
  .od-filters .form-control{
    height:38px;
  }

  .od-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .od-input{
    height:34px;
    min-width:140px;
    text-align:right;
    padding:6px 10px;
  }

  .od-modal-note{
    font-size:.83rem;
    color:#64748b;
  }

  .od-status{
    font-size:.82rem;
    color:#64748b;
  }

  .od-money{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Obligatory Deduction</h5>
        <small class="text-muted">Legacy PS behavior: BS + dynamic deduction columns. Additional entries are editable.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <div class="od-status" id="odStatus">Ready</div>

        <input
          type="text"
          id="odSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnAdditional" type="button">
          <i class="bi bi-plus-circle"></i> Additional
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="od-filters">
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

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select class="form-select" id="filterPeriod">
              <option value="15" selected>15th of the Month</option>
              <option value="30">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Auto-load on filter change
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="obligTable">
          <thead class="table-light text-uppercase small">
            <tr id="obligHeadRow">
              <th width="80" class="text-center">No.</th>
              <th>Name</th>
              <th width="160" class="text-center">BS</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="additionalModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Additional Deduction</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-8 col-md-12">
          </div>

          <div class="col-lg-4 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="additionalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
              style="width:260px;"
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="additionalTable">
            <thead class="table-light text-uppercase small">
              <tr id="additionalHeadRow">
                <th width="80" class="text-center">No.</th>
                <th>Name</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-warning fw-semibold" type="button" id="btnAdditionalSave">
          <i class="bi bi-save"></i> Save
        </button>
        <button class="btn btn-danger fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const branchesUrl = @json(route('transaction.employee.obligatory_deduction.branches'));
  const departmentsUrl = @json(route('transaction.employee.obligatory_deduction.departments'));
  const listUrl = @json(route('transaction.employee.obligatory_deduction.list'));
  const updateUrl = @json(route('transaction.employee.obligatory_deduction.update'));
  const additionalListUrl = @json(route('transaction.employee.obligatory_deduction.additional.list'));
  const additionalSaveUrl = @json(route('transaction.employee.obligatory_deduction.additional.save'));

  const additionalModalEl = document.getElementById('additionalModal');
  const additionalModal = additionalModalEl ? new bootstrap.Modal(additionalModalEl) : null;

  let obligDT = null;
  let addDT = null;
  let currentColumns = [];
  let currentAdditionalColumns = [];

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  function setStatus(message, type = 'idle') {
    const $status = $('#odStatus');
    $status.text(message);

    if (type === 'loading') {
      $status.css('color', '#2563eb');
    } else if (type === 'success') {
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

    return finalValue.toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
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

  function buildMainHead(columns) {
    let html = `
      <tr id="obligHeadRow">
        <th width="80" class="text-center">No.</th>
        <th>Name</th>
        <th width="160" class="text-center">BS</th>
    `;

    columns.forEach(function (col) {
      html += `<th class="text-center">${escapeHtml(col.code ?? '')}</th>`;
    });

    html += `</tr>`;
    $('#obligHeadRow').replaceWith(html);
  }

  function buildAdditionalHead(columns) {
    let html = `
      <tr id="additionalHeadRow">
        <th width="80" class="text-center">No.</th>
        <th>Name</th>
    `;

    columns.forEach(function (col) {
      html += `<th class="text-center">${escapeHtml(col.code ?? '')}</th>`;
    });

    html += `</tr>`;
    $('#additionalHeadRow').replaceWith(html);
  }

  function initMainTable() {
    if ($.fn.DataTable.isDataTable('#obligTable')) {
      $('#obligTable').DataTable().destroy();
    }

    obligDT = $('#obligTable').DataTable({
      paging: true,
      searching: true,
      ordering: true,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      scrollX: true,
      dom: dtDom,
      language: {
        emptyTable: 'No obligatory deduction records found.'
      },
      columnDefs: [
        { targets: [0], className: 'text-center' },
        { targets: '_all', defaultContent: '' }
      ]
    });
  }

  function initAdditionalTable() {
    if ($.fn.DataTable.isDataTable('#additionalTable')) {
      $('#additionalTable').DataTable().destroy();
    }

    addDT = $('#additionalTable').DataTable({
      paging: true,
      searching: true,
      ordering: true,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      scrollX: true,
      dom: dtDom,
      language: {
        emptyTable: 'No additional entries found.'
      },
      columnDefs: [
        { targets: [0], className: 'text-center' },
        { targets: '_all', defaultContent: '' }
      ]
    });
  }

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

    $('#filterPeriod').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });
  }

  $('#odSearch').on('keyup', function () {
    if (obligDT) {
      obligDT.search(this.value).draw();
    }
  });

  $('#additionalSearch').on('keyup', function () {
    if (addDT) {
      addDT.search(this.value).draw();
    }
  });

  $('#filterBranch').on('change', function () {
    loadDepartments($(this).val(), function () {
      autoUpdateAndLoad();
    });
  });

  $('#filterDepartment, #filterPeriod').on('change', function () {
    autoUpdateAndLoad();
  });

  $('#btnAdditional').on('click', function () {
    if (additionalModal) {
      additionalModal.show();
    }
    $('#additionalSearch').val('');
    loadAdditional();
  });

  $('#btnAdditionalSave').on('click', function () {
    saveAdditional();
  });

  $(additionalModalEl).on('shown.bs.modal', function () {
    if (addDT) {
      addDT.columns.adjust().draw(false);
    }
  });

  function loadBranches() {
    ajaxRequest({
      method: 'GET',
      url: branchesUrl,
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
          autoUpdateAndLoad();
        });
      },
      errorCallback: function () {
        $('#filterBranch').html('<option value="">All Branch</option>');
        if ($.fn.select2) {
          $('#filterBranch').trigger('change.select2');
        }
      }
    });
  }

  function loadDepartments(branchId, callback = null) {
    ajaxRequest({
      method: 'GET',
      url: departmentsUrl,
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
        if ($.fn.select2) {
          $('#filterDepartment').trigger('change.select2');
        }

        if (typeof callback === 'function') {
          callback();
        }
      }
    });
  }

  function autoUpdateAndLoad() {
    setStatus('Updating…', 'loading');

    ajaxRequest({
      method: 'POST',
      url: updateUrl,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        period: $('#filterPeriod').val(),
        _token: '{{ csrf_token() }}'
      },
      successCallback: function () {
        loadObligatory();
      },
      errorCallback: function (xhr) {
        setStatus('Update failed', 'error');

        Swal.fire({
          icon: 'error',
          title: 'Failed',
          text: xhr?.responseJSON?.message || 'Unable to update obligatory deductions.'
        });
      }
    });
  }

  function loadObligatory() {
    setStatus('Loading…', 'loading');

    ajaxRequest({
      method: 'GET',
      url: listUrl,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        period: $('#filterPeriod').val()
      },
      successCallback: function (res) {
        currentColumns = res.columns || [];
        buildMainHead(currentColumns);
        initMainTable();
        renderObligatory(res.data || []);
        setStatus('Loaded', 'success');
      },
      errorCallback: function (xhr) {
        console.error(xhr);
        buildMainHead([]);
        initMainTable();
        renderObligatory([]);
        setStatus('Failed to load', 'error');
      }
    });
  }

  function renderObligatory(rows) {
    obligDT.clear();

    rows.forEach(function (row) {
      const line = [
        row.no ?? '',
        escapeHtml(row.employee_name ?? ''),
        `<div class="od-money">${money(row.bs ?? 0)}</div>`
      ];

      currentColumns.forEach(function (col) {
        line.push(`<div class="od-money">${money((row.values || {})[col.id] ?? 0)}</div>`);
      });

      obligDT.row.add(line);
    });

    obligDT.draw(false);
    obligDT.columns.adjust().draw(false);
  }

  function loadAdditional() {
    ajaxRequest({
      method: 'GET',
      url: additionalListUrl,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        period: $('#filterPeriod').val()
      },
      successCallback: function (res) {
        currentAdditionalColumns = res.columns || [];
        buildAdditionalHead(currentAdditionalColumns);
        initAdditionalTable();
        renderAdditional(res.data || []);
      },
      errorCallback: function (xhr) {
        console.error(xhr);
        buildAdditionalHead([]);
        initAdditionalTable();
        renderAdditional([]);
      }
    });
  }

  function makeAdditionalInput(employeeId, deductionId, value) {
    return `
      <input
        type="number"
        step="0.01"
        min="0"
        class="form-control form-control-sm od-input additional-field"
        data-emp-id="${employeeId}"
        data-deduction-id="${deductionId}"
        value="${toNumber(value)}"
      >
    `;
  }

  function renderAdditional(rows) {
    addDT.clear();

    rows.forEach(function (row) {
      const line = [
        row.no ?? '',
        escapeHtml(row.employee_name ?? '')
      ];

      currentAdditionalColumns.forEach(function (col) {
        line.push(
          makeAdditionalInput(
            row.employee_id,
            col.id,
            (row.values || {})[col.id] ?? 0
          )
        );
      });

      addDT.row.add(line);
    });

    addDT.draw(false);
    addDT.columns.adjust().draw(false);
  }

  function saveAdditional() {
    const payload = [];

    $('#additionalTable tbody tr').each(function () {
      const $inputs = $(this).find('.additional-field');
      if (!$inputs.length) return;

      const employeeId = $inputs.first().data('emp-id');
      const row = {
        employee_id: employeeId,
        values: {}
      };

      $inputs.each(function () {
        const deductionId = $(this).data('deduction-id');
        row.values[deductionId] = toNumber($(this).val());
      });

      payload.push(row);
    });

    ajaxRequest({
      method: 'POST',
      url: additionalSaveUrl,
      data: {
        period: $('#filterPeriod').val(),
        items: payload,
        _token: '{{ csrf_token() }}'
      },
      successCallback: function (res) {
        Swal.fire({
          icon: 'success',
          title: 'Saved!',
          text: res.message || 'Additional deduction saved.',
          timer: 1500,
          showConfirmButton: false
        });

        if (additionalModal) {
          additionalModal.hide();
        }

        loadObligatory();
      },
      errorCallback: function (xhr) {
        Swal.fire({
          icon: 'error',
          title: 'Failed',
          text: xhr?.responseJSON?.message || 'Unable to save additional deduction.'
        });
      }
    });
  }

  loadBranches();
});
</script>
@endpush