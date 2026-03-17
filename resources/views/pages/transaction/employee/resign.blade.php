@extends('layouts.app')

@section('title', 'Employee Resign')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #erSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #employee_resign .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #resignTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #resignTable th, #resignTable td,
  #employeeTable th, #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .er-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .er-filters .form-select,
  .er-filters .form-control{
    height:38px;
  }

  .er-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .er-modal .col-form-label{
    font-weight:600;
    color:#374151;
  }

  .er-search-btn{
    width:44px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employee_resign" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Resign</h5>
        <small class="text-muted">Create resignation records and manage effectivity, remarks, and clearance.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <input
          type="text"
          id="erSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >


        <button type="button" class="btn btn-success btn-sm px-3 fw-semibold" id="btnAddNew">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="er-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-6 col-md-12">
            <label class="form-label fw-semibold mb-1">Date File</label>
            <div class="input-group">
              <span class="input-group-text fw-semibold">From</span>
              <input type="date" class="form-control" id="dateFrom" value="{{ date('Y-m-d') }}">
              <span class="input-group-text fw-semibold">To</span>
              <input type="date" class="form-control" id="dateTo" value="{{ date('Y-m-d') }}">
            </div>
          </div>

          <div class="col-lg-6 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Filter resignation records by filing date range.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="resignTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="80" class="text-center">No.</th>
              <th>Name</th>
              <th width="150">Date File</th>
              <th>Reason for Leaving</th>
              <th width="150">Effectivity</th>
              <th width="160">Remarks</th>
              <th width="160">Clearance</th>
              <th width="120" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade er-modal" id="resignModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-person-dash me-2 text-danger"></i>
            <span id="resignModalTitle">Add Record</span>
          </h5>
          <small class="text-muted">Manage employee resignation details</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Date Filling</label>
              <div class="col-md-9">
                <input type="date" class="form-control" id="mFilingDate">
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Name</label>
              <div class="col-md-9">
                <div class="input-group">
                  <input type="text" class="form-control bg-light" id="mName" placeholder="Select employee..." readonly>
                  <button class="btn btn-outline-primary er-search-btn" type="button" id="btnFindEmployee">
                    <i class="bi bi-search"></i>
                  </button>
                </div>
                <input type="hidden" id="mEmployeeId">
                <input type="hidden" id="mResignId">
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-start">
              <label class="col-md-3 col-form-label">Reason for Leave</label>
              <div class="col-md-9">
                <textarea class="form-control" id="mReason" rows="3" placeholder="Reason for leaving..."></textarea>
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Effective Date</label>
              <div class="col-md-9">
                <input type="date" class="form-control" id="mEffectiveDate">
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Remarks</label>
              <div class="col-md-9">
                <select class="form-select" id="mRemarks">
                  <option value="">-- Select Remarks --</option>
                  <option value="Pending">Pending</option>
                  <option value="Approved">Approved</option>
                  <option value="Denied">Denied</option>
                </select>
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Clearance</label>
              <div class="col-md-9">
                <select class="form-select" id="mClearance">
                  <option value="">-- Select Clearance --</option>
                  <option value="Pending">Pending</option>
                  <option value="Cleared">Cleared</option>
                  <option value="Uncleared">Uncleared</option>
                </select>
              </div>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button class="btn btn-warning text-white fw-semibold" type="button" id="btnModalSave">
          <i class="bi bi-save"></i> Save
        </button>
        <button class="btn btn-success text-white fw-semibold" type="button" id="btnModalNew">
          <i class="bi bi-plus-lg"></i> New
        </button>
        <button class="btn btn-danger fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="employeeListModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee for resignation record</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="employeeFilterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="employeeFilterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="employeeModalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="200">Designation</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer">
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

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  let EMPLOYEE_MODAL_ROWS = [];

  const resignModalEl = document.getElementById('resignModal');
  const resignModal = resignModalEl ? new bootstrap.Modal(resignModalEl) : null;

  const employeeModalEl = document.getElementById('employeeListModal');
  const employeeModal = employeeModalEl ? new bootstrap.Modal(employeeModalEl) : null;

  const resignDT = $('#resignTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    language: {
      emptyTable: 'No resignation records found.'
    },
    columnDefs: [
      { targets: [0, 7], className: 'text-center' }
    ]
  });

  const employeeDT = $('#employeeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    language: {
      emptyTable: 'No employees found.'
    },
    columnDefs: [
      { targets: -1, orderable: false, searchable: false, className: 'text-center' }
    ]
  });

  const s2Base = { width: 'resolve', dropdownAutoWidth: false };

  if ($.fn.select2) {
    $('#mRemarks').select2({
      ...s2Base,
      placeholder: '-- Select Remarks --',
      allowClear: true,
      dropdownParent: $('#resignModal')
    });

    $('#mClearance').select2({
      ...s2Base,
      placeholder: '-- Select Clearance --',
      allowClear: true,
      dropdownParent: $('#resignModal')
    });

    $('#employeeFilterBranch').select2({
      ...s2Base,
      placeholder: 'All Branch',
      allowClear: true,
      dropdownParent: $('#employeeListModal')
    });

    $('#employeeFilterDepartment').select2({
      ...s2Base,
      placeholder: 'All Department',
      allowClear: true,
      dropdownParent: $('#employeeListModal')
    });
  }

  $('#erSearch').on('keyup', function () {
    resignDT.search(this.value).draw();
  });

  $('#employeeModalSearch').on('keyup', function () {
    employeeDT.search(this.value).draw();
  });


  $('#btnAddNew').on('click', function () {
    resetResignModal();
    if (resignModal) {
      resignModal.show();
    }
  });

  $('#btnModalNew').on('click', function () {
    resetResignModal();
  });

  $('#btnFindEmployee').on('click', function () {
    if (employeeModal) {
      employeeModal.show();
    }

    $('#employeeModalSearch').val('');
    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');

    loadEmployees();
  });

  $('#btnModalSave').on('click', function () {
    saveResignation();
  });

  $('#dateFrom, #dateTo').on('change', function () {
    loadResignations();
  });

  $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
    renderEmployees(EMPLOYEE_MODAL_ROWS);
  });

  $(employeeModalEl).on('shown.bs.modal', function () {
    employeeDT.columns.adjust().draw(false);
  });

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function loadBranchesForModal() {
    ajaxRequest({
      method: 'GET',
      url: '/branches/list',
      data: {},
      successCallback: function (res) {
        const rows = res.data || res || [];
        const $branch = $('#employeeFilterBranch');

        $branch.empty().append('<option value="">All Branch</option>');

        rows.forEach(function (row) {
          const id = row.id ?? row.branch_id ?? '';
          const name = row.name ?? row.branch_name ?? '';

          $branch.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });

        if ($.fn.select2) {
          $branch.trigger('change.select2');
        }
      },
      errorCallback: function () {
        $('#employeeFilterBranch').html('<option value="">All Branch</option>');
        if ($.fn.select2) {
          $('#employeeFilterBranch').trigger('change.select2');
        }
      }
    });
  }

  function loadDepartmentsForModal(branchId) {
    ajaxRequest({
      method: 'GET',
      url: '/departments/list',
      data: {
        branch_id: branchId || ''
      },
      successCallback: function (res) {
        const rows = res.data || res || [];
        const $department = $('#employeeFilterDepartment');

        $department.empty().append('<option value="">All Department</option>');

        rows.forEach(function (row) {
          const id = row.id ?? row.department_id ?? '';
          const name = row.name ?? row.department_name ?? '';

          $department.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });

        if ($.fn.select2) {
          $department.trigger('change.select2');
        }
      },
      errorCallback: function () {
        $('#employeeFilterDepartment').html('<option value="">All Department</option>');
        if ($.fn.select2) {
          $('#employeeFilterDepartment').trigger('change.select2');
        }
      }
    });
  }

  function loadResignations() {
    ajaxRequest({
      method: 'GET',
      url: '/report/employee-resign/list',
      data: {
        date_from: $('#dateFrom').val(),
        date_to: $('#dateTo').val()
      },
      successCallback: function (res) {
        renderResignations(res.data || []);
      },
      errorCallback: function () {
        renderResignations([]);
      }
    });
  }

  function renderResignations(rows) {
    resignDT.clear();

    rows.forEach(function (row, index) {
      const id = row.id ?? row.resign_id ?? '';

      resignDT.row.add([
        index + 1,
        escapeHtml(row.employee_name ?? row.name ?? ''),
        escapeHtml(row.filing_date ?? row.date_file ?? ''),
        escapeHtml(row.reason ?? row.reason_for_leaving ?? ''),
        escapeHtml(row.effective_date ?? row.effectivity ?? ''),
        escapeHtml(row.remarks ?? ''),
        escapeHtml(row.clearance ?? ''),
        `<button class="btn btn-sm btn-outline-primary btnEdit" data-id="${id}">
            <i class="bi bi-pencil"></i>
         </button>`
      ]);
    });

    resignDT.draw(false);
    resignDT.columns.adjust().draw(false);
  }

  $(document).on('click', '.btnEdit', function () {
    const id = $(this).data('id');

    ajaxRequest({
      method: 'GET',
      url: '/report/employee-resign/get',
      data: { id: id },
      successCallback: function (res) {
        const row = res.data || res || {};
        fillResignModal(row);

        if (resignModal) {
          resignModal.show();
        }
      }
    });
  });

  function fillResignModal(row) {
    $('#resignModalTitle').text('Edit Record');
    $('#mResignId').val(row.id ?? row.resign_id ?? '');
    $('#mEmployeeId').val(row.employee_id ?? '');
    $('#mName').val(row.employee_name ?? row.name ?? '');
    $('#mFilingDate').val((row.filing_date ?? row.date_file ?? '').slice(0, 10));
    $('#mReason').val(row.reason ?? row.reason_for_leaving ?? '');
    $('#mEffectiveDate').val((row.effective_date ?? row.effectivity ?? '').slice(0, 10));
    $('#mRemarks').val(row.remarks ?? '').trigger('change');
    $('#mClearance').val(row.clearance ?? '').trigger('change');
  }

  function resetResignModal() {
    $('#resignModalTitle').text('Add Record');
    $('#mResignId').val('');
    $('#mEmployeeId').val('');
    $('#mName').val('');
    $('#mFilingDate').val(new Date().toISOString().slice(0, 10));
    $('#mReason').val('');
    $('#mEffectiveDate').val('');
    $('#mRemarks').val('').trigger('change');
    $('#mClearance').val('').trigger('change');
  }

  function saveResignation() {
    const isUpdate = !!$('#mResignId').val();

    const payload = {
      id: $('#mResignId').val(),
      employee_id: $('#mEmployeeId').val(),
      filing_date: $('#mFilingDate').val(),
      reason: $('#mReason').val(),
      effective_date: $('#mEffectiveDate').val(),
      remarks: $('#mRemarks').val(),
      clearance: $('#mClearance').val()
    };

    ajaxRequest({
      method: 'POST',
      url: isUpdate ? '/report/employee-resign/update' : '/report/employee-resign/store',
      data: payload,
      successCallback: function (res) {
        Swal.fire({
          icon: 'success',
          title: isUpdate ? 'Updated!' : 'Saved!',
          text: res.message || (isUpdate ? 'Record updated successfully.' : 'Record saved successfully.'),
          showConfirmButton: false,
          timer: 1800
        });

        if (resignModal) {
          resignModal.hide();
        }

        loadResignations();
      },
      errorCallback: function () {
        Swal.fire({
          icon: 'error',
          title: 'Failed',
          text: 'Unable to save record. Please try again.'
        });
      }
    });
  }

  function loadEmployees() {
    ajaxRequest({
      method: 'GET',
      url: '/employee/list',
      data: {},
      successCallback: function (res) {
        const rows = res.data || res || [];
        EMPLOYEE_MODAL_ROWS = rows;
        hydrateEmployeeFilters(rows);
        renderEmployees(rows);
      },
      errorCallback: function () {
        EMPLOYEE_MODAL_ROWS = [];
        renderEmployees([]);
      }
    });
  }

  function hydrateEmployeeFilters(rows) {
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDepartment = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    const seenBranches = new Set();
    const seenDepartments = new Set();

    rows.forEach(function (row) {
      const branchId = String(row.branch_id ?? row.branchId ?? '');
      const branchName = row.branch ?? row.branch_name ?? '';

      if (branchId && branchName && !seenBranches.has(branchId)) {
        seenBranches.add(branchId);
        $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
      }

      const departmentId = String(row.department_id ?? row.dept_id ?? row.departmentId ?? '');
      const departmentName = row.department ?? row.department_name ?? '';

      if (departmentId && departmentName && !seenDepartments.has(departmentId)) {
        seenDepartments.add(departmentId);
        $('#employeeFilterDepartment').append(new Option(departmentName, departmentId, false, false));
      }
    });

    if (currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length) {
      $('#employeeFilterBranch').val(currentBranch);
    } else {
      $('#employeeFilterBranch').val('');
    }

    if (currentDepartment && $('#employeeFilterDepartment option[value="' + currentDepartment + '"]').length) {
      $('#employeeFilterDepartment').val(currentDepartment);
    } else {
      $('#employeeFilterDepartment').val('');
    }

    $('#employeeFilterBranch').trigger('change.select2');
    $('#employeeFilterDepartment').trigger('change.select2');
  }

  function renderEmployees(rows) {
    const branchId = $('#employeeFilterBranch').val();
    const departmentId = $('#employeeFilterDepartment').val();

    const filtered = rows.filter(function (row) {
      const rowBranch = String(row.branch_id ?? row.branchId ?? '');
      const rowDepartment = String(row.department_id ?? row.dept_id ?? row.departmentId ?? '');

      if (branchId && rowBranch !== String(branchId)) return false;
      if (departmentId && rowDepartment !== String(departmentId)) return false;

      return true;
    });

    employeeDT.clear();

    filtered.forEach(function (row, index) {
      const id = row.id ?? row.employee_id ?? '';
      const code = row.code ?? row.emp_code ?? row.employee_code ?? row.id_number ?? '';
      const name = row.name ?? row.employee_name ?? row.full_name ?? '';
      const designation = row.designation ?? row.position ?? '';
      const department = row.department ?? row.department_name ?? '';
      const branch = row.branch ?? row.branch_name ?? '';

      employeeDT.row.add([
        index + 1,
        escapeHtml(code),
        escapeHtml(name),
        escapeHtml(designation),
        escapeHtml(department),
        escapeHtml(branch),
        `<button type="button"
                class="btn btn-sm btn-outline-primary fw-semibold"
                data-pick-emp="1"
                data-id="${id}"
                data-name="${escapeHtml(name)}">
            Select
         </button>`
      ]);
    });

    employeeDT.draw(false);
    employeeDT.columns.adjust().draw(false);
  }

  $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function (e) {
    e.preventDefault();

    const id = $(this).attr('data-id');
    const name = $(this).attr('data-name');

    $('#mEmployeeId').val(id);
    $('#mName').val($('<div>').html(name).text());

    if (employeeModal) {
      employeeModal.hide();
    }
  });

  loadBranchesForModal();
  loadDepartmentsForModal('');
  loadResignations();

});
</script>
@endpush