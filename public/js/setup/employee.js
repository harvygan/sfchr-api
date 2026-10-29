let EMPLOYEE_CACHE = [];
let superiorDT = null;
let SUPERIOR_MODAL_ROWS = [];
let EMPLOYEE_201_EXISTING_DOCUMENTS = [];
let EMPLOYEE_201_PENDING_DOCUMENTS = [];

const EMPLOYEE_CFG = window.employeeConfig || {};
const EMPLOYEE_ROUTES = EMPLOYEE_CFG.routes || {};
const EMPLOYEE_ROUTE_TEMPLATES = EMPLOYEE_CFG.routeTemplates || {};
const EMPLOYEE_PERMS = EMPLOYEE_CFG.permissions || {};
const superiorListUrl = EMPLOYEE_CFG.superiorListUrl || '';
const csrfToken = EMPLOYEE_CFG.csrfToken || '';

let employeeTable = null;

employeeTable = $('#employeeTable').DataTable({
  deferRender: true,
  processing: true,
  paging: true,
  searching: true,
  ordering: false,
  lengthChange: true,
  autoWidth: false,
  responsive: false,
  scrollX: false,
  dom: "<'dt-scroll'tr>",
  pageLength: 10,
  language: {
    emptyTable: 'No employees found.'
  },
  columnDefs: [
    { targets: 0, orderable: false, searchable: false, className: 'text-center' },
    { targets: 3, orderable: false },
    { targets: 13, orderable: false }
  ],
  drawCallback: function () {
    const api = this.api();
    const start = api.page.info().start;

    api.column(0, { page: 'current' }).nodes().each(function (cell, i) {
      cell.innerHTML = start + i + 1;
    });

    renderEmployeeFooter();
  },
  initComplete: function () {
    renderEmployeeFooter();
  }
});

employeeTable.columns.adjust();
renderEmployeeFooter();

function employeeFooterHost() {
  return document.querySelector('.employee-dt-bottom-host[data-table-host="employeeTable"]');
}

function employeePageButtons(currentPage, totalPages) {
  const pages = [];
  const start = Math.max(0, currentPage - 1);
  const end = Math.min(totalPages - 1, currentPage + 1);

  for (let i = start; i <= end; i += 1) {
    pages.push(i);
  }

  return pages;
}

function employeeFooterInfo(info) {
  if (!info || info.recordsDisplay === 0) {
    return 'Showing 0 to 0 of 0 entries';
  }

  return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
}

function renderEmployeeFooter() {
  const host = employeeFooterHost();

  if (!host || !employeeTable) {
    return;
  }

  const info = employeeTable.page.info();
  const currentLength = employeeTable.page.len();
  const currentPage = info.page;
  const totalPages = Math.max(info.pages, 1);
  const lastPage = Math.max(totalPages - 1, 0);

  const numberButtons = employeePageButtons(currentPage, totalPages)
    .map(function (pageIndex) {
      const active = pageIndex === currentPage ? ' is-active' : '';
      return `<button type="button" class="employee-dt-page-btn${active}" data-page="${pageIndex}">${pageIndex + 1}</button>`;
    })
    .join('');

  host.innerHTML = `
    <div class="employee-dt-bottom">
      <div class="employee-dt-footer__length">
        <label class="employee-dt-footer__label">
          <select class="employee-dt-footer__select form-select form-select-sm" data-role="length">
            <option value="10" ${currentLength === 10 ? 'selected' : ''}>10</option>
            <option value="25" ${currentLength === 25 ? 'selected' : ''}>25</option>
            <option value="50" ${currentLength === 50 ? 'selected' : ''}>50</option>
            <option value="100" ${currentLength === 100 ? 'selected' : ''}>100</option>
          </select>
          <span>entries per page</span>
        </label>
      </div>

      <div class="employee-dt-footer__info">
        ${employeeFooterInfo(info)}
      </div>

      <div class="employee-dt-footer__paginate">
        <button type="button" class="employee-dt-page-btn" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
        <button type="button" class="employee-dt-page-btn" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
        ${numberButtons}
        <button type="button" class="employee-dt-page-btn" data-page="next" ${currentPage >= lastPage ? 'disabled' : ''}>&rsaquo;</button>
        <button type="button" class="employee-dt-page-btn" data-page="last" ${currentPage >= lastPage ? 'disabled' : ''}>&raquo;</button>
      </div>
    </div>
  `;

  const lengthSelect = host.querySelector('[data-role="length"]');
  if (lengthSelect) {
    lengthSelect.addEventListener('change', function () {
      employeeTable.page.len(Number(this.value)).draw();
    });
  }

  host.querySelectorAll('[data-page]').forEach(function (button) {
    button.addEventListener('click', function () {
      const target = this.getAttribute('data-page');

      if (target === 'first') {
        employeeTable.page('first').draw('page');
        return;
      }

      if (target === 'prev') {
        employeeTable.page('previous').draw('page');
        return;
      }

      if (target === 'next') {
        employeeTable.page('next').draw('page');
        return;
      }

      if (target === 'last') {
        employeeTable.page('last').draw('page');
        return;
      }

      employeeTable.page(Number(target)).draw('page');
    });
  });
}

$(document).ready(function () {
  initPage();

  $('#employeeSearch').on('keyup', function () {
    employeeTable.search(this.value).draw();
  });

  $('#branch, #department, #filterType, #employeeRemark, #employeeTypeFilter, #workCategoryFilter').on('change', function () {
    applyEmployeeFilters();
  });

  const s2Base = { width: 'resolve', dropdownAutoWidth: false };
  $('#branch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
  $('#department').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
  $('#employeeRemark').select2({ ...s2Base, placeholder: 'All Remarks', allowClear: true });
  $('#filterType').select2({ ...s2Base, minimumResultsForSearch: Infinity });
  $('#employeeTypeFilter').select2({ ...s2Base, placeholder: 'All Employee Types', allowClear: true, minimumResultsForSearch: Infinity });
  $('#workCategoryFilter').select2({ ...s2Base, placeholder: 'All Work Categories', allowClear: true, minimumResultsForSearch: Infinity });

  initModalSelect2();

  $('#employeeModal').on('shown.bs.modal', function () {
    initModalSelect2();
  });

  $('#superiorModal').on('shown.bs.modal', function () {
    if (superiorDT) {
      superiorDT.columns.adjust().draw(false);
    }

    if ($.fn.select2) {
      const s2Base = { width: 'resolve', dropdownAutoWidth: false };

      if (!$('#employeeFilterBranch').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterBranch').select2({
          ...s2Base,
          placeholder: 'All Branch',
          allowClear: true,
          dropdownParent: $('#superiorModal')
        });
      }

      if (!$('#employeeFilterDepartment').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterDepartment').select2({
          ...s2Base,
          placeholder: 'All Department',
          allowClear: true,
          dropdownParent: $('#superiorModal')
        });
      }
    }
  });

  $('#employeeModalSearch').on('keyup', function () {
    if (superiorDT) {
      superiorDT.search(this.value).draw();
    }
  });

  $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
    renderSuperiorTable(SUPERIOR_MODAL_ROWS);
  });

  $('#superiorTable tbody').on('click', 'button[data-pick="1"]', function () {
    const id = $(this).data('id');
    const name = $(this).data('name');
    selectSuperior(id, name);
  });

  $('#EmployeeForm').on('submit', function (e) {
    e.preventDefault();

    const formData = new FormData(this);

    $.ajax({
      type: 'POST',
      url: EMPLOYEE_ROUTES.store,
      data: formData,
      processData: false,
      contentType: false,
      headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
      },
      success: function (res) {
        if (!res.status) {
          Swal.fire('Error', res.message || 'Failed to save employee.', 'error');
          return;
        }

        $('#employeeModal').modal('hide');

        Swal.fire({
          icon: 'success',
          title: res.message || 'Employee Saved!',
          timer: 1500,
          showConfirmButton: false
        });

        resetEmployeeFormUI();
        load_Employee();
      },
      error: function (xhr) {
        console.log('SAVE STATUS:', xhr.status);
        console.log('SAVE RESPONSE:', xhr.responseJSON || xhr.responseText);

        if (xhr.status === 422 && xhr.responseJSON?.errors) {
          const errs = xhr.responseJSON.errors;
          const firstKey = Object.keys(errs)[0];
          Swal.fire('Validation Error', errs[firstKey][0], 'warning');
          return;
        }

        Swal.fire(
          'Error',
          xhr.responseJSON?.message || 'Failed to save employee.',
          'error'
        );
      }
    });
  });

  $('#employee_photo').on('change', function () {
    previewEmployeePhoto(this);
  });

  $('#employeeTable tbody').on('change', '.emp-active-toggle', function () {
    const id = $(this).data('id');
    const active = $(this).is(':checked') ? 1 : 0;
    const url = EMPLOYEE_ROUTE_TEMPLATES.toggleActive.replace(':id', id);

    ajaxRequest({
      method: 'POST',
      url: url,
      data: { _token: csrfToken, active: active },
      successCallback: function (res) {
        if (!res.status) {
          Swal.fire('Error', res.message || 'Failed to update.', 'error');
          load_Employee();
        }
      },
      errorCallback: function (xhr) {
        console.log('TOGGLE STATUS:', xhr.status);
        console.log(xhr.responseJSON || xhr.responseText);
        Swal.fire('Error', xhr.responseJSON?.message || 'Failed to update.', 'error');
        load_Employee();
      }
    });
  });

  $('#EmployeeAccountForm').on('submit', function (e) {
    e.preventDefault();

    ajaxRequest({
      method: 'POST',
      url: EMPLOYEE_ROUTES.saveAccount,
      data: $(this).serialize(),
      successCallback: function (res) {
        if (res.status) {
          $('#employeeAccountModal').modal('hide');

          Swal.fire({
            icon: 'success',
            title: res.message || 'Account saved successfully.',
            timer: 1500,
            showConfirmButton: false
          });

          $('#EmployeeAccountForm')[0].reset();
          $('#account_employee_id').val('');
          load_Employee();
        } else {
          Swal.fire('Error', res.message || 'Failed to save account.', 'error');
        }
      },
      errorCallback: function (xhr) {
        console.log('ACCOUNT SAVE STATUS:', xhr.status);
        console.log(xhr.responseJSON || xhr.responseText);

        if (xhr.status === 422 && xhr.responseJSON?.errors) {
          const errs = xhr.responseJSON.errors;
          const firstKey = Object.keys(errs)[0];
          Swal.fire('Validation Error', errs[firstKey][0], 'warning');
          return;
        }

        Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save account.', 'error');
      }
    });
  });
});

// =========================
// INIT / LOADERS
// =========================
function initPage() {
  Promise.all([
    load_Branch(),
    load_Department(),
    load_employee_remarks(),
    load_Position(),
    load_TaxExemption(),
    load_Employee(),
    loademstatus(),
    loadSex()
  ]).catch(err => console.error(err));
}

function initModalSelect2() {
  const $modal = $('#employeeModal');
  const modalS2 = {
    width: '100%',
    dropdownParent: $modal
  };

  const $sex = $('#EmployeeForm select[name="sex"]');
  const $branch = $('#EmployeeForm select[name="branch"]');
  const $dept = $('#EmployeeForm select[name="department"]');
  const $pos = $('#EmployeeForm select[name="empos"]');
  const $rem = $('#EmployeeForm select[name="emremark"]');
  const $account = $('#EmployeeForm select[name="account_group"]');
  const $tax = $('#EmployeeForm select[name="taxexemp"]');
  const $status = $('#EmployeeForm select[name="cstatus"]');
  const $employeeType = $('#EmployeeForm select[name="employee_type"]');
  const $workCategory = $('#EmployeeForm select[name="work_category"]');

  if ($branch.length && !$branch.hasClass('select2-hidden-accessible')) $branch.select2(modalS2);
  if ($dept.length && !$dept.hasClass('select2-hidden-accessible')) $dept.select2(modalS2);
  if ($pos.length && !$pos.hasClass('select2-hidden-accessible')) $pos.select2(modalS2);
  if ($rem.length && !$rem.hasClass('select2-hidden-accessible')) $rem.select2(modalS2);
  if ($account.length && !$account.hasClass('select2-hidden-accessible')) $account.select2({ ...modalS2, placeholder: 'Select Account', allowClear: true });
  if ($tax.length && !$tax.hasClass('select2-hidden-accessible')) $tax.select2(modalS2);
  if ($status.length && !$status.hasClass('select2-hidden-accessible')) $status.select2(modalS2);
  if ($employeeType.length && !$employeeType.hasClass('select2-hidden-accessible')) $employeeType.select2({ ...modalS2, minimumResultsForSearch: Infinity });
  if ($workCategory.length && !$workCategory.hasClass('select2-hidden-accessible')) $workCategory.select2({ ...modalS2, minimumResultsForSearch: Infinity });
  if ($sex.length && !$sex.hasClass('select2-hidden-accessible')) $sex.select2(modalS2);
}

function load_Branch() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: EMPLOYEE_ROUTES.loadBranch,
      data: null,
      successCallback: function (res) {
        const branches =
          res?.data?.branches ||
          res?.data?.branch ||
          res?.data?.Branch ||
          res?.data?.Branches ||
          res?.branches ||
          res?.branch ||
          [];

        populateBranchDropdown(branches);

        resolve();
      },
      errorCallback: reject
    });
  });
}

function load_Department() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: EMPLOYEE_ROUTES.loadDepartment,
      data: null,
      successCallback: function (res) {
        const depts = res.data?.department || [];
        populateDepartmentDropdown(depts);

        resolve();
      },
      errorCallback: reject
    });
  });
}

function load_employee_remarks() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: EMPLOYEE_ROUTES.loadEmployeeRemark,
      data: null,
      successCallback: function (res) {
        const remarks = res.data?.EmployeeRemark || [];

        const $filter = $('#employeeRemark');
        $filter.empty().append('<option value="">All Remarks</option>');
        remarks.forEach(r => $filter.append(`<option value="${r.id}">${escapeHtml(r.title ?? '')}</option>`));
        $filter.trigger('change.select2');

        const $modal = $('#EmployeeForm select[name="emremark"]');
        if ($modal.length) {
          const current = $modal.val();
          $modal.empty().append('<option value="">Select Remark</option>');
          remarks.forEach(r => $modal.append(`<option value="${r.id}">${escapeHtml(r.title ?? '')}</option>`));
          if (current) $modal.val(String(current)).trigger('change');
        }

        resolve();
      },
      errorCallback: reject
    });
  });
}

function load_Position() {
  return new Promise((resolve) => {
    ajaxRequest({
      method: 'GET',
      url: EMPLOYEE_ROUTES.loadPosition,
      data: null,
      successCallback: function (res) {
        const positions = res.data?.position || res.data?.Position || res.data?.positions || [];
        const $pos = $('#EmployeeForm select[name="empos"]');

        if ($pos.length) {
          const current = $pos.val();
          $pos.empty().append('<option value="">Select Designation</option>');
          positions.forEach(p => $pos.append(`<option value="${p.id}">${escapeHtml(p.title ?? '')}</option>`));
          if (current) $pos.val(String(current)).trigger('change');
        }

        resolve();
      },
      errorCallback: function () { resolve(); }
    });
  });
}

function loademstatus() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: EMPLOYEE_ROUTES.loadEmstatus,
      data: null,
      successCallback: function (res) {
        const statusrows = res.data?.emstatus || [];
        const $status = $('#EmployeeForm select[name="cstatus"]');

        if ($status.length) {
          const current = $status.val();

          $status.empty().append('<option value="">Select Civil Status</option>');

          statusrows.forEach(s => {
            $status.append(`<option value="${s.id}">${escapeHtml(s.name ?? '')}</option>`);
          });

          if (current) $status.val(String(current)).trigger('change');
        }

        resolve();
      },
      errorCallback: reject
    });
  });
}

function load_TaxExemption() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: EMPLOYEE_ROUTES.loadTaxExemption,
      data: null,
      successCallback: function (res) {
        const taxRows = res.data?.taxExemptions || [];
        const $tax = $('#EmployeeForm select[name="taxexemp"]');

        if ($tax.length) {
          const current = $tax.val();

          $tax.empty().append('<option value="">Select Tax Exemption</option>');

          taxRows.forEach(t => {
            $tax.append(`<option value="${t.id}">${escapeHtml(t.taxtitle ?? '')}</option>`);
          });

          if (current) $tax.val(String(current)).trigger('change');
        }

        resolve();
      },
      errorCallback: reject
    });
  });
}

function loadSex() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: EMPLOYEE_ROUTES.loadSex,
      data: null,
      successCallback: function (res) {
        const rows = res.data?.sex || [];
        const $sex = $('#EmployeeForm select[name="sex"]');

        if ($sex.length) {
          const current = $sex.val();

          $sex.empty().append('<option value="">Select Sex</option>');

          rows.forEach(s => {
            $sex.append(`<option value="${s.id}">${escapeHtml(s.name ?? '')}</option>`);
          });

          if (current) $sex.val(String(current)).trigger('change');
        }

        resolve();
      },
      errorCallback: reject
    });
  });
}

function load_Employee() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: EMPLOYEE_ROUTES.loadEmployee,
      data: null,
      successCallback: function (res) {
        EMPLOYEE_CACHE = res.data?.Employee || [];
        applyEmployeeFilters();
        resolve();
      },
      errorCallback: reject
    });
  });
}

// =========================
// TABLE / FILTERS
// =========================
function employeeTypeLabel(value) {
  if (value === 'non_regularized') return 'Non-Regularized';
  if (value === 'outsourced') return 'Outsourced';
  if (value === 'key_personnel') return 'Key Personnel';
  return 'Regular';
}

function workCategoryLabel(value) {
  return value === 'non_office' ? 'Non-Office' : 'Office';
}

function resignationStatusLabel(status) {
  if (status === 'approved') return 'Resigned';
  if (status === 'disapproved') return 'Disapproved';
  if (status === 'cancelled') return 'Cancelled';
  return status ? 'Pending' : 'None';
}

function resignationBadgeClass(status) {
  if (status === 'approved') return 'bg-success';
  if (status === 'disapproved') return 'bg-danger';
  if (status === 'cancelled') return 'bg-secondary';
  if (status) return 'bg-warning text-dark';
  return 'bg-light text-muted border';
}

function employeeActiveBadge(value) {
  return String(value) === '1'
    ? '<span class="badge rounded-pill bg-success">Active</span>'
    : '<span class="badge rounded-pill bg-secondary">Non-Active</span>';
}

function latestResignation(row) {
  return row.latest_resignation || row.latestResignation || null;
}

function hasApprovedResignation(row) {
  return String(latestResignation(row)?.status || '').toLowerCase() === 'approved';
}

function effectiveEmployeeActive(row) {
  return !hasApprovedResignation(row) && String(row.emrem) === '1';
}

function employeeEmploymentBadge(row) {
  return effectiveEmployeeActive(row)
    ? '<span class="badge rounded-pill bg-success">Active</span>'
    : '<span class="badge rounded-pill bg-secondary">Non-Active</span>';
}

function parseEmployee(res) {
  const rows = res.map((row) => {
    const fullName = `${row.lname ?? ''}, ${row.fname ?? ''} ${row.mname ?? ''}`.trim();

    const activeCol = `
      <div class="form-check d-flex justify-content-center">
        <input class="form-check-input emp-active-toggle"
               type="checkbox"
               data-id="${row.id}"
               ${effectiveEmployeeActive(row) ? 'checked' : ''}
               ${hasApprovedResignation(row) ? 'disabled title="Employee is resigned from resignation transaction"' : ''}>
      </div>
    `;

    const actionBtns = `
      <div class="d-flex justify-content-end gap-1">
        ${EMPLOYEE_PERMS.update ? `
          <button type="button" title="Setup Account" class="btn btn-sm btn-outline-primary action-btn"
                  onclick="openEmployeeAccountModal('${row.id}')">
            <i class="fas fa-user-lock"></i>
          </button>
        ` : ''}

        ${EMPLOYEE_PERMS.update ? `
          <button type="button" title="Preview 201 File" class="btn btn-sm btn-outline-secondary action-btn"
                  onclick="openEmployee201Preview('${row.id}')">
            <i class="fas fa-print"></i>
          </button>
        ` : ''}

        ${EMPLOYEE_PERMS.update ? `
          <button type="button" title="Edit Employee" class="btn btn-sm btn-outline-success action-btn"
                  onclick="editEmployee('${row.id}')">
            <i class="fas fa-edit"></i>
          </button>
        ` : ''}

        ${EMPLOYEE_PERMS.delete ? `
          <button type="button" title="Delete Employee" class="btn btn-sm btn-outline-danger action-btn"
                  onclick="deleteEmployee('${row.id}')">
            <i class="fas fa-trash"></i>
          </button>
        ` : ''}
      </div>
    `;

    return [
      '', // temporary frontend numbering only
      `${row.dtrid ?? ''}`,
      `${row.ecode ?? ''}`,
      activeCol,
      fullName,
      employeeTypeLabel(row.employee_type || 'regular'),
      workCategoryLabel(row.work_category || 'office'),
      `${row.position?.title ?? ''}`,
      `${row.department?.name ?? ''}`,
      `${row.branch_detail?.name ?? row.branchDetail?.name ?? ''}`,
      employeeEmploymentBadge(row),
      `<span class="badge rounded-pill ${resignationBadgeClass(latestResignation(row)?.status)}">${resignationStatusLabel(latestResignation(row)?.status)}</span>`,
      `${latestResignation(row)?.dateeffect ?? row.lastdaywork ?? ''}`,
      actionBtns
    ];
  });

  employeeTable.clear().rows.add(rows).draw();
}

function applyEmployeeFilters() {
  const branchId = $('#branch').val();
  const deptId = $('#department').val();
  const filterType = $('#filterType').val();
  const remarkId = $('#employeeRemark').val();
  const employeeType = $('#employeeTypeFilter').val();
  const workCategory = $('#workCategoryFilter').val();

  const filtered = EMPLOYEE_CACHE.filter(row => {
    if (branchId && String(row.branch) !== String(branchId)) return false;
    if (deptId && String(row.dept) !== String(deptId)) return false;
    if (filterType === '1' && !effectiveEmployeeActive(row)) return false;
    if (filterType === '2' && effectiveEmployeeActive(row)) return false;
    if (remarkId && String(row.emremark) !== String(remarkId)) return false;
    if (employeeType && String(row.employee_type || 'regular') !== String(employeeType)) return false;
    if (workCategory && String(row.work_category || 'office') !== String(workCategory)) return false;

    return true;
  });

  parseEmployee(filtered);
}

// =========================
// SUPERIOR MODAL
// =========================
function openSuperiorModal() {
  const q = ($('#superior_name').val() || '').trim();

  $('#employeeModalSearch').val(q);
  $('#employeeFilterBranch').val('').trigger('change.select2');
  $('#employeeFilterDepartment').val('').trigger('change.select2');

  $('#superiorModal').modal('show');

  if (!superiorDT) {
    superiorDT = $('#superiorTable').DataTable({
      processing: false,
      paging: true,
      searching: true,
      ordering: true,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      scrollX: false,
      dom:
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
      language: {
        emptyTable: 'No employees found.'
      },
      columnDefs: [
        { targets: -1, orderable: false, searchable: false, className: 'text-center' }
      ]
    });
  }

  loadSuperiorList(q);
}

function loadSuperiorList(q = '') {
  ajaxRequest({
    method: 'GET',
    url: superiorListUrl,
    data: {
      branch_id: '',
      department_id: ''
    },
    successCallback: function (res) {
      const rows = res.data || [];
      SUPERIOR_MODAL_ROWS = rows;
      hydrateSuperiorFilters(rows);
      renderSuperiorTable(rows);

      if (superiorDT) {
        superiorDT.search(q).draw();
      }
    },
    errorCallback: function () {
      SUPERIOR_MODAL_ROWS = [];
      renderSuperiorTable([]);
    }
  });
}

function hydrateSuperiorFilters(rows) {
  const currentBranch = $('#employeeFilterBranch').val();
  const currentDept = $('#employeeFilterDepartment').val();

  $('#employeeFilterBranch').find('option:not(:first)').remove();
  $('#employeeFilterDepartment').find('option:not(:first)').remove();

  const seenBranches = new Set();
  const seenDepts = new Set();

  rows.forEach(r => {
    const branchId = String(r.branch_id ?? r.branchId ?? '');
    const branchName = r.branch ?? r.branch_name ?? '';

    if (branchId && branchName && !seenBranches.has(branchId)) {
      seenBranches.add(branchId);
      $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
    }

    const deptId = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');
    const deptName = r.department ?? r.department_name ?? '';

    if (deptId && deptName && !seenDepts.has(deptId)) {
      seenDepts.add(deptId);
      $('#employeeFilterDepartment').append(new Option(deptName, deptId, false, false));
    }
  });

  if (currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length) {
    $('#employeeFilterBranch').val(currentBranch);
  } else {
    $('#employeeFilterBranch').val('');
  }

  if (currentDept && $('#employeeFilterDepartment option[value="' + currentDept + '"]').length) {
    $('#employeeFilterDepartment').val(currentDept);
  } else {
    $('#employeeFilterDepartment').val('');
  }

  $('#employeeFilterBranch').trigger('change.select2');
  $('#employeeFilterDepartment').trigger('change.select2');
}

function renderSuperiorTable(rows) {
  if (!superiorDT) return;

  const branchId = $('#employeeFilterBranch').val();
  const deptId = $('#employeeFilterDepartment').val();

  const filtered = rows.filter(r => {
    const rowBranch = String(r.branch_id ?? r.branchId ?? '');
    const rowDept = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');

    if (branchId && rowBranch !== String(branchId)) return false;
    if (deptId && rowDept !== String(deptId)) return false;

    return true;
  });

  superiorDT.clear();

  filtered.forEach((r, idx) => {
    superiorDT.row.add([
      idx + 1,
      r.code ?? '',
      r.employee_name ?? '',
      r.designation ?? '',
      r.department_name ?? r.department ?? '',
      r.branch_name ?? r.branch ?? '',
      `<button type="button"
        class="btn btn-sm btn-outline-primary fw-semibold"
        data-pick="1"
        data-id="${r.id ?? ''}"
        data-name="${escapeHtml(r.employee_name ?? '')}">
        Select
      </button>`
    ]);
  });

  superiorDT.draw(false);
}

function selectSuperior(id, name) {
  $('#superid').val(id);
  $('#superior_name').val($('<div>').html(name).text());
  $('#superiorModal').modal('hide');
}

function clearSuperior() {
  $('#superid').val('');
  $('#superior_name').val('');
}

// =========================
// MODAL ACTIONS
// =========================
function resetEmployeeFormUI() {
  $('#EmployeeForm')[0].reset();
  $('#employee_id').val('');

  if ($('#superid').length) $('#superid').val('');
  if ($('#superior_name').length) $('#superior_name').val('');

  $('#EmployeeForm select[name="branch"]').val('').trigger('change');
  $('#EmployeeForm select[name="department"]').val('').trigger('change');
  $('#EmployeeForm select[name="empos"]').val('').trigger('change');
  $('#EmployeeForm select[name="emremark"]').val('').trigger('change');
  $('#EmployeeForm select[name="account_group"]').val('').trigger('change');
  $('#EmployeeForm select[name="taxexemp"]').val('').trigger('change');
  $('#EmployeeForm select[name="sex"]').val('').trigger('change');
  $('#EmployeeForm select[name="cstatus"]').val('').trigger('change');
  $('#EmployeeForm select[name="employee_type"]').val('regular').trigger('change');
  $('#EmployeeForm select[name="work_category"]').val('office').trigger('change');
  resetResignationInfoCard();

  $('#birthdate').val('');
  $('#age').val('');
  setEmployeePhotoPreview('');
  $('#employee_201_documents').val('');

  $('#dependentTable').empty();
  $('#designationTable').empty();
  EMPLOYEE_201_EXISTING_DOCUMENTS = [];
  EMPLOYEE_201_PENDING_DOCUMENTS = [];
  renderEmployee201Documents();
  syncEmployee201Summary();
  updateEmployee201Actions();

  const firstTab = document.querySelector('#employeeTab button[data-bs-target="#emp_info"]');
  if (firstTab) new bootstrap.Tab(firstTab).show();
}

function resetResignationInfoCard() {
  $('#resignationInfoCard').hide();
  $('[data-resign-field="employment_status"]')
    .attr('class', 'badge rounded-pill bg-success')
    .text('Active');
  $('[data-resign-field="status"]')
    .attr('class', 'badge rounded-pill bg-light text-muted border')
    .text('None');
  $('[data-resign-field="datefile"]').text('-');
  $('[data-resign-field="dateeffect"]').text('-');
  $('[data-resign-field="reason"]').text('-');
  $('[data-resign-field="approved_by"]').text('-');
  $('[data-resign-field="approved_at"]').text('-');
  $('[data-resign-field="action_remarks"]').text('-');
}

function userNameFromRelation(user) {
  if (!user) return '-';
  return user.fullname || user.username || user.uname || '-';
}

function fillResignationInfoCard(emp) {
  const resignation = latestResignation(emp);
  const isResigned = hasApprovedResignation(emp);
  const isInactive = isResigned || String(emp.emrem) !== '1';

  if (!resignation && !isInactive) {
    resetResignationInfoCard();
    return;
  }

  $('#resignationInfoCard').show();
  $('[data-resign-field="employment_status"]')
    .attr('class', `badge rounded-pill ${isInactive ? 'bg-secondary' : 'bg-success'}`)
    .text(isInactive ? 'Non-Active' : 'Active');
  $('[data-resign-field="status"]')
    .attr('class', `badge rounded-pill ${resignationBadgeClass(resignation?.status)}`)
    .text(resignationStatusLabel(resignation?.status));
  $('[data-resign-field="datefile"]').text(resignation?.datefile || emp.dateregsign || '-');
  $('[data-resign-field="dateeffect"]').text(resignation?.dateeffect || emp.lastdaywork || emp.inactive_date || '-');
  $('[data-resign-field="reason"]').text(resignation?.reason || emp.reasonforresign || emp.inactive_reason || '-');
  $('[data-resign-field="approved_by"]').text(resignation?.approved_by_name || userNameFromRelation(resignation?.approved_by || resignation?.approvedBy));
  $('[data-resign-field="approved_at"]').text(resignation?.approved_at || '-');
  $('[data-resign-field="action_remarks"]').text(resignation?.action_remarks || emp.inactive_reason || '-');
}

function EmployeeModal() {
  $('#employeeModalTitle').text('New Employee');
  resetEmployeeFormUI();
  $('#employeeModal').modal('show');
}

function setEmployeePhotoPreview(src) {
  const $img = $('#employeePhotoPreviewImage');
  const $placeholder = $('#employeePhotoPlaceholder');

  if (src) {
    $img.attr('src', src).show();
    $placeholder.hide();
  } else {
    $img.attr('src', '').hide();
    $placeholder.show();
  }

  syncEmployee201Summary();
}

function previewEmployeePhoto(input) {
  const file = input?.files?.[0];

  if (!file) {
    setEmployeePhotoPreview('');
    return;
  }

  const reader = new FileReader();
  reader.onload = function (e) {
    setEmployeePhotoPreview(e.target?.result || '');
  };
  reader.readAsDataURL(file);
}

function openEmployeeAccountModal(id) {
  const url = EMPLOYEE_ROUTE_TEMPLATES.accountData.replace(':id', id);

  ajaxRequest({
    method: 'GET',
    url: url,
    data: null,
    successCallback: function (res) {
      if (!res.status) return;

      const emp = res.data?.employee || {};

      $('#account_employee_id').val(emp.id ?? '');
      $('#accname').val(emp.accname ?? '');
      $('#accpass').val('');

      $('#employeeAccountModal').modal('show');
    },
    errorCallback: function (xhr) {
      console.log('ACCOUNT LOAD STATUS:', xhr.status);
      console.log(xhr.responseJSON || xhr.responseText);
      Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load account data.', 'error');
    }
  });
}

function findEmployeeNameById(id) {
  const r = EMPLOYEE_CACHE.find(x => String(x.id) === String(id));
  if (!r) return '';
  return `${r.lname ?? ''}, ${r.fname ?? ''} ${r.mname ?? ''}`.trim();
}

function renderDependentRows(children = []) {
  $('#dependentTable').empty();

  children.forEach(child => {
    $('#dependentTable').append(`
      <tr>
        <td>
          ${escapeHtml(child.name ?? '')}
          <input type="hidden" name="children_name[]" value="${escapeHtml(child.name ?? '')}">
        </td>
        <td>
          ${escapeHtml(child.bdate ?? '')}
          <input type="hidden" name="children_bdate[]" value="${escapeHtml(child.bdate ?? '')}">
        </td>
        <td class="text-center">
          <button type="button" class="btn btn-sm btn-danger" onclick="$(this).closest('tr').remove()">
            <i class="fa fa-trash"></i>
          </button>
        </td>
      </tr>
    `);
  });
}

function renderPreviousDesignationRows(rows = []) {
  $('#designationTable').empty();

  rows.forEach(row => {
    $('#designationTable').append(`
      <tr>
        <td>
          ${escapeHtml(row.name ?? '')}
          <input type="hidden" name="prev_designation_name[]" value="${escapeHtml(row.name ?? '')}">
        </td>
        <td>
          ${escapeHtml(row.dfr ?? '')}
          <input type="hidden" name="prev_designation_from[]" value="${escapeHtml(row.dfr ?? '')}">
        </td>
        <td>
          ${escapeHtml(row.dto ?? '')}
          <input type="hidden" name="prev_designation_to[]" value="${escapeHtml(row.dto ?? '')}">
        </td>
        <td class="text-center">
          <button type="button" class="btn btn-sm btn-danger" onclick="$(this).closest('tr').remove()">
            <i class="fa fa-trash"></i>
          </button>
        </td>
      </tr>
    `);
  });
}

function renderEmployee201Documents(existingDocuments = EMPLOYEE_201_EXISTING_DOCUMENTS) {
  const $list = $('#employee201DocumentList');
  const files = EMPLOYEE_201_PENDING_DOCUMENTS;

  EMPLOYEE_201_EXISTING_DOCUMENTS = Array.isArray(existingDocuments) ? existingDocuments : [];
  $list.empty();

  const getDocIcon = (ext = '') => {
    const e = String(ext).toLowerCase();
    if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(e)) return 'bi bi-file-earmark-image text-success';
    if (e === 'pdf') return 'bi bi-file-earmark-pdf text-danger';
    if (['doc', 'docx'].includes(e)) return 'bi bi-file-earmark-word text-primary';
    if (['xls', 'xlsx'].includes(e)) return 'bi bi-file-earmark-excel text-success';
    return 'bi bi-file-earmark-text text-secondary';
  };

  const items = [];

  EMPLOYEE_201_EXISTING_DOCUMENTS.forEach((doc, index) => {
    const ext = String(doc.original_name ?? '').split('.').pop();
    const openUrl = EMPLOYEE_ROUTE_TEMPLATES.open201Attachment
      .replace(':id', $('#employee_id').val() || '')
      .replace(':documentId', doc.id);
    items.push(`
      <div class="employee-doc-item" data-doc-kind="existing" data-doc-id="${doc.id}">
        <div class="employee-doc-icon">
          <i class="${getDocIcon(ext)}"></i>
        </div>
        <div class="flex-grow-1 min-w-0">
          <input type="hidden" name="existing_201_document_ids[]" value="${doc.id}">
          <div class="fw-semibold text-truncate" title="${escapeHtml(doc.original_name ?? 'Document')}">${escapeHtml(doc.original_name ?? 'Document')}</div>
          <small class="text-muted d-block">${escapeHtml(doc.formatted_size ?? 'Saved file')}</small>
        </div>
        <div class="employee-doc-actions">
          <a class="btn btn-sm btn-light border action-btn" href="${escapeHtml(openUrl)}" target="_blank" rel="noopener" title="View">
            <i class="fas fa-eye text-primary"></i>
          </a>
          <button type="button" class="btn btn-sm btn-light border action-btn" onclick="removeEmployee201ExistingDocument(${index})" title="Remove">
            <i class="fas fa-trash text-danger"></i>
          </button>
        </div>
      </div>
    `);
  });

  files.forEach((file, index) => {
    const ext = String(file.name).split('.').pop();
    const previewUrl = file.type.startsWith('image/') || file.type === 'application/pdf' ? URL.createObjectURL(file) : null;

    items.push(`
      <div class="employee-doc-item border-primary-subtle bg-primary-subtle bg-opacity-10" data-doc-kind="new" data-doc-index="${index}">
        <div class="employee-doc-icon">
          <i class="${getDocIcon(ext)}"></i>
        </div>
        <div class="flex-grow-1 min-w-0">
          <div class="fw-semibold text-truncate" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}</div>
          <div class="d-flex align-items-center gap-2">
             <small class="text-muted">${escapeHtml(formatFileSize(file.size))}</small>
             <span class="badge bg-primary text-white" style="font-size: 10px;">PENDING</span>
          </div>
        </div>
        <div class="employee-doc-actions">
          ${previewUrl ? `<a class="btn btn-sm btn-light border action-btn" href="${previewUrl}" target="_blank" rel="noopener" title="Preview"><i class="fas fa-eye text-primary"></i></a>` : ''}
          <button type="button" class="btn btn-sm btn-light border action-btn" onclick="removeEmployee201PendingDocument(${index})" title="Remove">
            <i class="fas fa-trash text-danger"></i>
          </button>
        </div>
      </div>
    `);
  });

  if (!items.length) {
    $list.html('<div class="employee-doc-empty"><i class="bi bi-cloud-upload d-block mb-2 fs-4 opacity-50"></i>No supporting documents uploaded yet.</div>');
  } else {
    $list.html(items.join(''));
  }

  updateEmployee201SelectedFilesText();
  syncEmployee201Summary();
  updateEmployee201Actions();
}

function removeEmployee201ExistingDocument(index) {
  EMPLOYEE_201_EXISTING_DOCUMENTS.splice(index, 1);
  renderEmployee201Documents();
}

function removeEmployee201PendingDocument(indexToRemove) {
  EMPLOYEE_201_PENDING_DOCUMENTS = EMPLOYEE_201_PENDING_DOCUMENTS.filter((_, index) => index !== indexToRemove);
  syncEmployee201PendingInput();
  renderEmployee201Documents();
}

function mergeEmployee201PendingDocuments(fileList) {
  const incomingFiles = Array.from(fileList || []);
  if (!incomingFiles.length) return;

  incomingFiles.forEach((file) => {
    const alreadyExists = EMPLOYEE_201_PENDING_DOCUMENTS.some((existing) =>
      existing.name === file.name &&
      existing.size === file.size &&
      existing.lastModified === file.lastModified
    );

    if (!alreadyExists) {
      EMPLOYEE_201_PENDING_DOCUMENTS.push(file);
    }
  });

  syncEmployee201PendingInput();
}

function syncEmployee201PendingInput() {
  const input = $('#employee_201_documents')[0];
  if (!input) return;

  const dt = new DataTransfer();
  EMPLOYEE_201_PENDING_DOCUMENTS.forEach((file) => dt.items.add(file));
  input.files = dt.files;
}

function updateEmployee201Actions(employeeId = $('#employee_id').val()) {
  const hasEmployeeId = Boolean(String(employeeId || '').trim());
  const hasPendingDocuments = EMPLOYEE_201_PENDING_DOCUMENTS.length > 0;

  $('#save201AttachmentsBtn').prop('disabled', !hasEmployeeId || !hasPendingDocuments);
  $('#employee201ActionHint').text(
    !hasEmployeeId
      ? 'Save the employee record first to enable attachments.'
      : hasPendingDocuments
        ? 'Click Save Attachments to store the selected files for this employee.'
        : 'Saved attachments will appear here whenever you reopen this employee.'
  );
}

function updateEmployee201SelectedFilesText() {
  return;
}

function triggerEmployee201Upload() {
  $('#employee_201_documents').trigger('click');
}

function saveEmployee201Attachments() {
  const employeeId = $('#employee_id').val();

  if (!employeeId) {
    Swal.fire('Save Required', 'Save the employee record first before uploading attachments.', 'info');
    return;
  }

  if (!EMPLOYEE_201_PENDING_DOCUMENTS.length) {
    Swal.fire('No Files Selected', 'Choose at least one attachment before saving.', 'info');
    return;
  }

  const url = EMPLOYEE_ROUTE_TEMPLATES.save201Attachments.replace(':id', employeeId);
  const formData = new FormData();

  EMPLOYEE_201_PENDING_DOCUMENTS.forEach((file) => {
    formData.append('employee_201_documents[]', file);
  });

  const $button = $('#save201AttachmentsBtn');
  const originalHtml = $button.html();
  $button.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

  $.ajax({
    type: 'POST',
    url: url,
    data: formData,
    processData: false,
    contentType: false,
    headers: {
      'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    },
    success: function (res) {
      if (!res.status) {
        Swal.fire('Error', res.message || 'Failed to save attachments.', 'error');
        return;
      }

      EMPLOYEE_201_PENDING_DOCUMENTS = [];
      syncEmployee201PendingInput();
      loadEmployee201Documents(employeeId);

      Swal.fire({
        icon: 'success',
        title: res.message || 'Attachments saved.',
        timer: 1500,
        showConfirmButton: false
      });
    },
    error: function (xhr) {
      if (xhr.status === 422 && xhr.responseJSON?.errors) {
        const errs = xhr.responseJSON.errors;
        const firstKey = Object.keys(errs)[0];
        Swal.fire('Validation Error', errs[firstKey][0], 'warning');
        return;
      }

      Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save attachments.', 'error');
    },
    complete: function () {
      $button.html(originalHtml);
      updateEmployee201Actions(employeeId);
    }
  });
}

function loadEmployee201Documents(employeeId = $('#employee_id').val()) {
  if (!employeeId) {
    EMPLOYEE_201_EXISTING_DOCUMENTS = [];
    renderEmployee201Documents([]);
    return;
  }

  const url = EMPLOYEE_ROUTE_TEMPLATES.list201Attachments.replace(':id', employeeId);

  ajaxRequest({
    method: 'GET',
    url: url,
    data: null,
    successCallback: function (res) {
      EMPLOYEE_201_EXISTING_DOCUMENTS = res.data?.documents || [];
      renderEmployee201Documents(EMPLOYEE_201_EXISTING_DOCUMENTS);
    },
    errorCallback: function () {
      EMPLOYEE_201_EXISTING_DOCUMENTS = [];
      renderEmployee201Documents([]);
    }
  });
}

function openEmployee201Preview(id = $('#employee_id').val()) {
  if (!id) {
    Swal.fire('Save Required', 'Save the employee record first before opening the 201 preview.', 'info');
    return;
  }

  const url = EMPLOYEE_ROUTE_TEMPLATES.preview201.replace(':id', id);
  window.open(url, '_blank', 'noopener');
}

function downloadEmployee201Pdf(id = $('#employee_id').val()) {
  if (!id) {
    Swal.fire('Save Required', 'Save the employee record first before printing the 201 file.', 'info');
    return;
  }

  const url = EMPLOYEE_ROUTE_TEMPLATES.pdf201.replace(':id', id);
  window.open(url, '_blank', 'noopener');
}

function syncEmployee201Summary() {
  const valueOrFallback = (value, fallback = 'N/A') => {
    const clean = String(value || '').trim();
    return clean || fallback;
  };

  const getSelectText = (name) => {
    const $select = $(`#EmployeeForm [name="${name}"]`);
    return $select.find('option:selected').text() || '';
  };

  const fullName = [
    $('#EmployeeForm input[name="fname"]').val(),
    $('#EmployeeForm input[name="mname"]').val(),
    $('#EmployeeForm input[name="lname"]').val()
  ].filter(Boolean).join(' ');

  const address = [
    $('#EmployeeForm input[name="street"]').val(),
    $('#EmployeeForm input[name="barangay"]').val(),
    $('#EmployeeForm input[name="municipality"]').val(),
    $('#EmployeeForm input[name="province"]').val(),
    $('#EmployeeForm input[name="zipcode"]').val()
  ].filter(Boolean).join(', ');

  const documentCount = EMPLOYEE_201_EXISTING_DOCUMENTS.length + EMPLOYEE_201_PENDING_DOCUMENTS.length;

  $('[data-201-full-name]').text(valueOrFallback(fullName, 'Not yet saved'));
  $('[data-201-address]').text(valueOrFallback(address));
  $('[data-201-contact]').text(valueOrFallback($('#EmployeeForm input[name="contactno"]').val()));
  $('[data-201-birthdate]').text(valueOrFallback($('#EmployeeForm input[name="birthdate"]').val()));
  $('[data-201-position]').text(valueOrFallback(getSelectText('empos').replace('Select Designation', '')));
  $('[data-201-department]').text(valueOrFallback(getSelectText('department').replace('Select Department', '')));
  $('[data-201-entrydate]').text(valueOrFallback($('#EmployeeForm input[name="entrydate"]').val()));
  $('[data-201-status]').text($('#EmployeeForm input[name="active"]').is(':checked') ? 'Active' : 'Inactive');
  $('[data-201-sssno]').text(valueOrFallback($('#EmployeeForm input[name="sssno"]').val()));
  $('[data-201-philno]').text(valueOrFallback($('#EmployeeForm input[name="philno"]').val()));
  $('[data-201-pagibigmid]').text(valueOrFallback($('#EmployeeForm input[name="pagibigmid"]').val()));
  $('[data-201-tin]').text(valueOrFallback($('#EmployeeForm input[name="tin"]').val()));
  $('[data-201-emergency-person]').text(valueOrFallback($('#EmployeeForm input[name="contactpemer"]').val()));
  $('[data-201-emergency-number]').text(valueOrFallback($('#EmployeeForm input[name="contactnoemer"]').val()));
  $('[data-201-photo-status]').text($('#employeePhotoPreviewImage').attr('src') ? 'Uploaded' : 'Not uploaded');
  $('[data-201-document-count]').text(`${documentCount} attached`);
}

function formatFileSize(bytes) {
  if (!bytes) return '0 B';
  const units = ['B', 'KB', 'MB', 'GB'];
  const power = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
  const value = bytes / (1024 ** power);
  return `${value.toFixed(power === 0 ? 0 : 1)} ${units[power]}`;
}

function addDependent() {
  const name = $('#dependentName').val().trim();
  const birth = $('#dependentBirth').val();

  if (!name) return;

  $('#dependentTable').append(`
    <tr>
      <td>
        ${escapeHtml(name)}
        <input type="hidden" name="children_name[]" value="${escapeHtml(name)}">
      </td>
      <td>
        ${escapeHtml(birth)}
        <input type="hidden" name="children_bdate[]" value="${escapeHtml(birth)}">
      </td>
      <td class="text-center">
        <button type="button" class="btn btn-sm btn-danger" onclick="$(this).closest('tr').remove()">
          <i class="fa fa-trash"></i>
        </button>
      </td>
    </tr>
  `);

  $('#dependentName').val('');
  $('#dependentBirth').val('');
}

function addDesignation() {
  const name = $('#designationName').val().trim();
  const from = $('#designationFrom').val();
  const to = $('#designationTo').val();

  if (!name) return;

  $('#designationTable').append(`
    <tr>
      <td>
        ${escapeHtml(name)}
        <input type="hidden" name="prev_designation_name[]" value="${escapeHtml(name)}">
      </td>
      <td>
        ${escapeHtml(from)}
        <input type="hidden" name="prev_designation_from[]" value="${escapeHtml(from)}">
      </td>
      <td>
        ${escapeHtml(to)}
        <input type="hidden" name="prev_designation_to[]" value="${escapeHtml(to)}">
      </td>
      <td class="text-center">
        <button type="button" class="btn btn-sm btn-danger" onclick="$(this).closest('tr').remove()">
          <i class="fa fa-trash"></i>
        </button>
      </td>
    </tr>
  `);

  $('#designationName').val('');
  $('#designationFrom').val('');
  $('#designationTo').val('');
}

function editEmployee(id) {
  const url = EMPLOYEE_ROUTE_TEMPLATES.edit.replace(':id', id);

  ajaxRequest({
    method: 'GET',
    url: url,
    data: null,
    successCallback: function (res) {
      if (!res.status) return;

      const emp = res.data?.employee || {};
      const info = emp.eminfo || {};

      $('#employeeModalTitle').text('Edit Employee');
      resetEmployeeFormUI();
      $('#employee_id').val(emp.id ?? '');

      $('#EmployeeForm input[name="lname"]').val(emp.lname ?? '');
      $('#EmployeeForm input[name="fname"]').val(emp.fname ?? '');
      $('#EmployeeForm input[name="mname"]').val(emp.mname ?? '');
      $('#EmployeeForm input[name="ecode"]').val(emp.ecode ?? '');
      $('#EmployeeForm input[name="dtrid"]').val(emp.dtrid ?? '');
      $('#EmployeeForm input[name="bankacc"]').val(emp.bankacc ?? '');

      $('#EmployeeForm select[name="taxexemp"]').val(String(emp.taxexemp ?? '')).trigger('change');
      $('#EmployeeForm input[name="sssno"]').val(emp.sssno ?? '');
      $('#EmployeeForm input[name="tin"]').val(emp.tin ?? '');
      $('#EmployeeForm input[name="philno"]').val(emp.philno ?? '');
      $('#EmployeeForm input[name="pagibigmid"]').val(emp.pagibigmid ?? '');
      $('#EmployeeForm input[name="pagibigtrack"]').val(emp.pagibigtrack ?? '');

      $('#EmployeeForm input[name="entrydate"]').val(emp.entrydate ?? '');
      $('#EmployeeForm input[name="dateperma"]').val(emp.dateperma ?? '');
      $('#EmployeeForm input[name="dateeffect"]').val(emp.dateeffect ?? '');
      $('#EmployeeForm select[name="employee_type"]').val(String(emp.employee_type ?? 'regular')).trigger('change');
      $('#EmployeeForm select[name="work_category"]').val(String(emp.work_category ?? 'office')).trigger('change');

      $('#EmployeeForm select[name="branch"]').val(String(emp.branch ?? '')).trigger('change');
      $('#EmployeeForm select[name="department"]').val(String(emp.dept ?? '')).trigger('change');
      $('#EmployeeForm select[name="empos"]').val(String(emp.empos ?? '')).trigger('change');
      $('#EmployeeForm select[name="emremark"]').val(String(emp.emremark ?? '')).trigger('change');
      $('#EmployeeForm select[name="account_group"]').val(String(emp.account_group ?? '')).trigger('change');

      $('#EmployeeForm input[name="active"]').prop('checked', String(emp.emrem) === '1');
      fillResignationInfoCard(emp);

      $('#superid').val(emp.superid ?? '');
      $('#superior_name').val(findEmployeeNameById(emp.superid ?? ''));

      $('#EmployeeForm input[name="street"]').val(info.street ?? '');
      $('#EmployeeForm input[name="barangay"]').val(info.barangay ?? '');
      $('#EmployeeForm input[name="municipality"]').val(info.municipality ?? '');
      $('#EmployeeForm input[name="province"]').val(info.province ?? '');
      $('#EmployeeForm input[name="zipcode"]').val(info.zipcode ?? '');
      $('#EmployeeForm input[name="citizenship"]').val(info.citizenship ?? '');

      $('#EmployeeForm input[name="birthdate"]').val(info.bdate ?? emp.bday ?? '');
      $('#EmployeeForm input[name="age"]').val(info.age ?? computeAge(info.bdate ?? emp.bday ?? ''));

      $('#EmployeeForm select[name="sex"]').val(String(info.sex ?? '')).trigger('change');
      $('#EmployeeForm select[name="cstatus"]').val(String(info.cstatus ?? '')).trigger('change');

      $('#EmployeeForm input[name="contactno"]').val(info.contactno ?? '');
      $('#EmployeeForm input[name="emailadd"]').val(info.emailadd ?? '');
      $('#EmployeeForm input[name="spousename"]').val(info.spousename ?? '');
      $('#EmployeeForm input[name="contactpemer"]').val(info.contactpemer ?? '');
      $('#EmployeeForm input[name="contactnoemer"]').val(info.contactnoemer ?? '');
      setEmployeePhotoPreview(info.photo_url ?? '');
      $('#employee_photo').val('');
      EMPLOYEE_201_EXISTING_DOCUMENTS = res.data?.documents || emp.employee_201_documents || emp.employee201Documents || [];
      EMPLOYEE_201_PENDING_DOCUMENTS = [];
      $('#employee_201_documents').val('');

      renderDependentRows(emp.children || []);
      renderPreviousDesignationRows(emp.previous_designations || emp.previousDesignations || []);
      renderEmployee201Documents();
      updateEmployee201Actions(emp.id ?? '');
      syncEmployee201Summary();

      $('#employeeModal').modal('show');
      loadEmployee201Documents(emp.id ?? '');
    },
    errorCallback: function (xhr) {
      console.log('EDIT STATUS:', xhr.status);
      console.log(xhr.responseJSON || xhr.responseText);
      Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load employee details.', 'error');
    }
  });
}

function deleteEmployee(id) {
  Swal.fire({
    icon: 'warning',
    title: 'Delete Employee?',
    text: 'This action cannot be undone.',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then((result) => {
    if (!result.isConfirmed) return;

    const url = EMPLOYEE_ROUTE_TEMPLATES.delete.replace(':id', id);

    ajaxRequest({
      method: 'DELETE',
      url: url,
      data: { _token: csrfToken },
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Deleted!', timer: 1200, showConfirmButton: false });
          load_Employee();
        } else {
          Swal.fire('Error', res.message || 'Delete failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        console.log('DELETE STATUS:', xhr.status);
        console.log(xhr.responseJSON || xhr.responseText);
        Swal.fire('Error', xhr.responseJSON?.message || 'Unable to delete employee.', 'error');
      }
    });
  });
}

function computeAge(dateString) {
  if (!dateString) return '';

  const today = new Date();
  const birthDate = new Date(dateString);

  if (isNaN(birthDate.getTime())) return '';

  let age = today.getFullYear() - birthDate.getFullYear();
  const monthDiff = today.getMonth() - birthDate.getMonth();

  if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
    age--;
  }

  return age >= 0 ? age : '';
}

$(document).on('change', '#birthdate', function () {
  const age = computeAge($(this).val());
  $('#age').val(age);
  syncEmployee201Summary();
});

$(document).on('input change', '#EmployeeForm input, #EmployeeForm select, #employee_201_documents', function () {
  if (this.id === 'employee_201_documents') {
    mergeEmployee201PendingDocuments(this.files);
    renderEmployee201Documents();
  } else {
    syncEmployee201Summary();
  }

  if ($(this).is('#employee_id')) {
    updateEmployee201Actions($(this).val());
  }
});

function populateBranchDropdown(branches) {
  const $filter = $('#branch');
  $filter.empty().append('<option value="">All Branch</option>');

  branches.forEach(b => {
    $filter.append(`<option value="${b.id}">${escapeHtml(b.name ?? b.title ?? '')}</option>`);
  });

  $filter.trigger('change.select2');

  const $modal = $('#EmployeeForm select[name="branch"]');
  if ($modal.length) {
    const current = $modal.val();
    $modal.empty().append('<option value="">Select Branch</option>');

    branches.forEach(b => {
      $modal.append(`<option value="${b.id}">${escapeHtml(b.name ?? b.title ?? '')}</option>`);
    });

    if (current) $modal.val(String(current)).trigger('change');
  }
}

function populateDepartmentDropdown(depts) {
  const $filter = $('#department');
  $filter.empty().append('<option value="">All Department</option>');

  depts.forEach(d => {
    $filter.append(`<option value="${d.id}">${escapeHtml(d.name ?? '')}</option>`);
  });

  $filter.trigger('change.select2');

  const $modalDept = $('#EmployeeForm select[name="department"]');
  if ($modalDept.length) {
    const current = $modalDept.val();
    $modalDept.empty().append('<option value="">Select Department</option>');

    depts.forEach(d => {
      $modalDept.append(`<option value="${d.id}">${escapeHtml(d.name ?? '')}</option>`);
    });

    if (current) $modalDept.val(String(current)).trigger('change');
  }
}

// =========================
// HELPERS
// =========================
function escapeHtml(str) {
  return String(str || '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

function escapeJs(str) {
  return String(str || '')
    .replaceAll('\\', '\\\\')
    .replaceAll("'", "\\'")
    .replaceAll('"', '\\"')
    .replaceAll('\n', ' ')
    .replaceAll('\r', ' ');
}

window.EmployeeModal = EmployeeModal;
window.openEmployeeAccountModal = openEmployeeAccountModal;
window.openSuperiorModal = openSuperiorModal;
window.clearSuperior = clearSuperior;
window.addDependent = addDependent;
window.addDesignation = addDesignation;
window.editEmployee = editEmployee;
window.deleteEmployee = deleteEmployee;
window.triggerEmployee201Upload = triggerEmployee201Upload;
window.saveEmployee201Attachments = saveEmployee201Attachments;
window.removeEmployee201ExistingDocument = removeEmployee201ExistingDocument;
window.removeEmployee201PendingDocument = removeEmployee201PendingDocument;
