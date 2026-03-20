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

        <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" id="btnAddNew">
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
              <label class="col-md-3 col-form-label">Date Filing</label>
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
                  <option value="1">Pending</option>
                  <option value="2">Cleared</option>
                  <option value="3">Uncleared</option>
                </select>
              </div>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button class="btn btn-primary text-white fw-semibold" type="button" id="btnModalSave">
          <i class="bi bi-save"></i> Save
        </button>
        <button class="btn btn-secondary fw-semibold" type="button" data-bs-dismiss="modal">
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

  const resignBaseUrl = @json(url('transaction/employee/resign'));
  const resignIndexUrl = @json(route('transaction.employee.resign.index'));
  const resignStoreUrl = @json(route('transaction.employee.resign.store'));
  const resignEmployeesUrl = @json(route('transaction.employee.resign.employees'));
  const resignRemarksUrl = @json(route('transaction.employee.resign.remarks'));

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

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function loadRemarksOptions(callback = null) {
    ajaxRequest({
      method: 'GET',
      url: resignRemarksUrl,
      data: {},
      successCallback: function (res) {
        const list = res.data || [];
        const select = $('#mRemarks');

        select.empty().append('<option value="">-- Select Remarks --</option>');

        list.forEach(function (row) {
          select.append(`<option value="${row.id}">${escapeHtml(row.title)}</option>`);
        });

        if ($.fn.select2) {
          select.trigger('change.select2');
        }

        if (typeof callback === 'function') {
          callback();
        }
      },
      errorCallback: function () {
        $('#mRemarks').html('<option value="">-- Select Remarks --</option>');
        if ($.fn.select2) {
          $('#mRemarks').trigger('change.select2');
        }
      }
    });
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

  function fillResignModal(row) {
    $('#resignModalTitle').text('Edit Record');
    $('#mResignId').val(row.id ?? '');
    $('#mEmployeeId').val(row.employee_id ?? '');
    $('#mName').val(row.employee_name ?? '');
    $('#mFilingDate').val((row.filing_date ?? '').slice(0, 10));
    $('#mReason').val(row.reason ?? '');
    $('#mEffectiveDate').val((row.effective_date ?? '').slice(0, 10));
    $('#mRemarks').val(String(row.remarks_id ?? '')).trigger('change');
    $('#mClearance').val(String(row.clearance_id ?? '')).trigger('change');
  }

  function renderResignations(rows) {
    resignDT.clear();

    rows.forEach(function (row, index) {
      const id = row.id ?? '';

      resignDT.row.add([
        index + 1,
        escapeHtml(row.employee_name ?? ''),
        escapeHtml(row.filing_date ?? ''),
        escapeHtml(row.reason ?? ''),
        escapeHtml(row.effective_date ?? ''),
        escapeHtml(row.remarks ?? ''),
        escapeHtml(row.clearance ?? ''),
        `<button class="btn btn-sm btn-outline-success btnEdit" data-id="${id}">
            <i class="fas fa-edit"></i>
         </button>`
      ]);
    });

    resignDT.draw(false);
    resignDT.columns.adjust().draw(false);
  }

  function loadResignations() {
    ajaxRequest({
      method: 'GET',
      url: resignIndexUrl,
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

  function hydrateEmployeeFilters(branches, departments) {
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDepartment = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    branches.forEach(function (row) {
      $('#employeeFilterBranch').append(new Option(row.name, row.id, false, false));
    });

    departments.forEach(function (row) {
      $('#employeeFilterDepartment').append(new Option(row.name, row.id, false, false));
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
    employeeDT.clear();

    rows.forEach(function (row, index) {
      employeeDT.row.add([
        index + 1,
        escapeHtml(row.code ?? ''),
        escapeHtml(row.name ?? ''),
        escapeHtml(row.designation ?? ''),
        escapeHtml(row.department_name ?? ''),
        escapeHtml(row.branch_name ?? ''),
        `<button type="button"
                class="btn btn-sm btn-outline-primary fw-semibold"
                data-pick-emp="1"
                data-id="${row.id}"
                data-name="${escapeHtml(row.name ?? '')}">
            Select
         </button>`
      ]);
    });

    employeeDT.draw(false);
    employeeDT.columns.adjust().draw(false);
  }

  function loadEmployees() {
    ajaxRequest({
      method: 'GET',
      url: resignEmployeesUrl,
      data: {
        search: $('#employeeModalSearch').val(),
        branch_id: $('#employeeFilterBranch').val(),
        department_id: $('#employeeFilterDepartment').val()
      },
      successCallback: function (res) {
        const employees = res.data?.employees || [];
        const branches = res.data?.branches || [];
        const departments = res.data?.departments || [];

        hydrateEmployeeFilters(branches, departments);
        renderEmployees(employees);
      },
      errorCallback: function () {
        renderEmployees([]);
      }
    });
  }

  function saveResignation() {
    const isUpdate = !!$('#mResignId').val();
    const id = $('#mResignId').val();

    const payload = {
      employee_id: $('#mEmployeeId').val(),
      filing_date: $('#mFilingDate').val(),
      reason: $('#mReason').val(),
      effective_date: $('#mEffectiveDate').val(),
      remarks_id: $('#mRemarks').val(),
      clearance: $('#mClearance').val()
    };

    ajaxRequest({
      method: 'POST',
      url: isUpdate ? `${resignBaseUrl}/${id}` : resignStoreUrl,
      data: isUpdate ? { ...payload, _method: 'PUT' } : payload,
      successCallback: function (res) {
        Swal.fire({
          icon: 'success',
          title: isUpdate ? 'Updated!' : 'Saved!',
          text: res.message || (isUpdate ? 'Record updated successfully.' : 'Record saved successfully.'),
          showConfirmButton: false,
          timer: 1800
        });

        resignModal?.hide();
        loadResignations();
      },
      errorCallback: function (xhr) {
        let msg = 'Unable to save record. Please try again.';

        if (xhr?.status === 422) {
          const errors = xhr.responseJSON?.errors || {};
          const first = Object.values(errors)[0];
          if (Array.isArray(first) && first[0]) {
            msg = first[0];
          }
        }

        Swal.fire({
          icon: 'error',
          title: 'Failed',
          text: msg
        });
      }
    });
  }

  $('#erSearch').on('keyup', function () {
    resignDT.search(this.value).draw();
  });

  $('#btnAddNew').on('click', function () {
    resetResignModal();
    resignModal?.show();
  });

  $('#btnModalNew').on('click', function () {
    resetResignModal();
  });

  $('#btnFindEmployee').on('click', function () {
    $('#employeeModalSearch').val('');
    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');
    loadEmployees();
    employeeModal?.show();
  });

  $('#btnModalSave').on('click', function () {
    saveResignation();
  });

  $('#dateFrom, #dateTo').on('change', function () {
    loadResignations();
  });

  $('#employeeModalSearch').on('keyup', function () {
    loadEmployees();
  });

  $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
    loadEmployees();
  });

  $(employeeModalEl).on('shown.bs.modal', function () {
    employeeDT.columns.adjust().draw(false);
  });

  $(document).on('click', '.btnEdit', function () {
    const id = $(this).data('id');

    ajaxRequest({
      method: 'GET',
      url: `${resignBaseUrl}/${id}`,
      data: {},
      successCallback: function (res) {
        fillResignModal(res.data || {});
        resignModal?.show();
      }
    });
  });

  $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function (e) {
    e.preventDefault();

    const id = $(this).attr('data-id');
    const name = $(this).attr('data-name');

    $('#mEmployeeId').val(id);
    $('#mName').val($('<div>').html(name).text());

    employeeModal?.hide();
  });

  loadRemarksOptions();
  loadResignations();
});
</script>
@endpush