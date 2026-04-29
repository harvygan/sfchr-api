let memoTable;
let memoRecords = [];
let employeeMemoOptions = [];
let memoBranchOptions = [];
let memoDepartmentOptions = [];
let selectedMemoEmployees = new Map();
let memoCreateModalInstance = null;
let memoEmployeePickerModalInstance = null;
let memoDecisionModalInstance = null;
let returnToMemoCreateModal = false;

$(document).ready(function () {
  const memoCreateModalEl = document.getElementById('memoCreateModal');
  const memoEmployeePickerModalEl = document.getElementById('memoEmployeePickerModal');
  const memoDecisionModalEl = document.getElementById('memoDecisionModal');

  memoCreateModalInstance = memoCreateModalEl ? new bootstrap.Modal(memoCreateModalEl) : null;
  memoEmployeePickerModalInstance = memoEmployeePickerModalEl ? new bootstrap.Modal(memoEmployeePickerModalEl) : null;
  memoDecisionModalInstance = memoDecisionModalEl ? new bootstrap.Modal(memoDecisionModalEl) : null;

  memoTable = $('#memoTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    columnDefs: [
      { targets: [4, 5, 6, 8, 9], className: 'text-center' },
      { targets: 9, className: 'text-end' }
    ]
  });

  $('#memoSearch').on('keyup', function () {
    memoTable.search(this.value).draw();
  });

  $('#btnCreateMemo').on('click', openMemoCreateModal);
  $('#btnOpenMemoEmployeeModal').on('click', function () {
    returnToMemoCreateModal = true;
    memoCreateModalInstance?.hide();
    setTimeout(() => {
      memoEmployeePickerModalInstance?.show();
    }, 180);
  });
  $('#btnApplyMemoEmployees').on('click', function () {
    syncSelectedMemoEmployees();
    returnToMemoCreateModal = true;
    memoEmployeePickerModalInstance?.hide();
  });
  $('#memoCreateForm').on('submit', submitMemoCreate);
  $('#memoDecisionForm').on('submit', submitMemoDecision);

  $('#memoEmployeeBranchFilter, #memoEmployeeDepartmentFilter').on('change', renderMemoEmployeePickerTable);
  $('#memoEmployeeSearch').on('keyup', renderMemoEmployeePickerTable);
  $('#memoSelectAllEmployees').on('change', toggleSelectAllMemoEmployees);

  if (memoEmployeePickerModalEl) {
    memoEmployeePickerModalEl.addEventListener('hidden.bs.modal', function () {
      if (returnToMemoCreateModal) {
        returnToMemoCreateModal = false;
        setTimeout(() => {
          memoCreateModalInstance?.show();
        }, 180);
      }
    });
  }

  loadMemoEmployees();
  loadMemos();
  initMemoSelect2();
});

function initMemoSelect2() {
  if (!$.fn.select2) {
    return;
  }

  const base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  $('#memoEmployeeBranchFilter').select2({
    ...base,
    placeholder: 'All Branch',
    allowClear: true,
    dropdownParent: $('#memoEmployeePickerModal')
  });

  $('#memoEmployeeDepartmentFilter').select2({
    ...base,
    placeholder: 'All Department',
    allowClear: true,
    dropdownParent: $('#memoEmployeePickerModal')
  });

  $('#memoCreateForm select[name="severity"]').select2({
    ...base,
    minimumResultsForSearch: Infinity,
    dropdownParent: $('#memoCreateModal')
  });

  $('#memoDecisionForm select[name="decision_type"]').select2({
    ...base,
    minimumResultsForSearch: Infinity,
    dropdownParent: $('#memoDecisionModal')
  });
}

function loadMemoEmployees() {
  ajaxRequest({
    method: 'GET',
    url: window.memoRoutes.employees,
    successCallback: function (response) {
      employeeMemoOptions = response.data?.employees || [];
      memoBranchOptions = response.data?.branches || [];
      memoDepartmentOptions = response.data?.departments || [];

      fillMemoEmployeeFilters();
      renderMemoEmployeePickerTable();
      syncSelectedMemoEmployees();
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load employees.', 'error');
    }
  });
}

function fillMemoEmployeeFilters() {
  const branchSelect = $('#memoEmployeeBranchFilter');
  const departmentSelect = $('#memoEmployeeDepartmentFilter');

  branchSelect.find('option:not(:first)').remove();
  departmentSelect.find('option:not(:first)').remove();

  memoBranchOptions.forEach((branch) => {
    branchSelect.append(new Option(branch.name, branch.id, false, false));
  });

  memoDepartmentOptions.forEach((department) => {
    departmentSelect.append(new Option(department.name, department.id, false, false));
  });
}

function renderMemoEmployeePickerTable() {
  const branchId = String($('#memoEmployeeBranchFilter').val() || '');
  const departmentId = String($('#memoEmployeeDepartmentFilter').val() || '');
  const keyword = String($('#memoEmployeeSearch').val() || '').trim().toLowerCase();

  const filtered = employeeMemoOptions.filter((employee) => {
    if (branchId && String(employee.branch_id || '') !== branchId) return false;
    if (departmentId && String(employee.department_id || '') !== departmentId) return false;

    if (!keyword) return true;

    return [
      employee.ecode,
      employee.name,
      employee.department_name,
      employee.branch_name
    ].filter(Boolean).join(' ').toLowerCase().includes(keyword);
  });

  const tbody = $('#memoEmployeePickerTableBody');
  tbody.empty();

  if (!filtered.length) {
    tbody.html('<tr><td colspan="5" class="text-center text-muted py-4">No employees found.</td></tr>');
    $('#memoSelectAllEmployees').prop('checked', false);
    updateMemoSelectedCount();
    return;
  }

  filtered.forEach((employee) => {
    const isChecked = selectedMemoEmployees.has(Number(employee.id));
    tbody.append(`
      <tr>
        <td class="text-center">
          <input
            class="form-check-input memo-employee-checkbox"
            type="checkbox"
            value="${employee.id}"
            ${isChecked ? 'checked' : ''}
          >
        </td>
        <td>${escapeHtml(employee.ecode || '-')}</td>
        <td>
          <div class="fw-semibold">${escapeHtml(employee.name || '-')}</div>
        </td>
        <td>${escapeHtml(employee.department_name || '-')}</td>
        <td>${escapeHtml(employee.branch_name || '-')}</td>
      </tr>
    `);
  });

  $('.memo-employee-checkbox').off('change').on('change', function () {
    const employeeId = Number($(this).val());
    const employee = employeeMemoOptions.find((item) => Number(item.id) === employeeId);

    if (!employee) return;

    if ($(this).is(':checked')) {
      selectedMemoEmployees.set(employeeId, employee);
    } else {
      selectedMemoEmployees.delete(employeeId);
    }

    syncMemoSelectAllState(filtered);
    updateMemoSelectedCount();
  });

  syncMemoSelectAllState(filtered);
  updateMemoSelectedCount();
}

function toggleSelectAllMemoEmployees() {
  const shouldSelect = $('#memoSelectAllEmployees').is(':checked');
  $('.memo-employee-checkbox').each(function () {
    const employeeId = Number($(this).val());
    const employee = employeeMemoOptions.find((item) => Number(item.id) === employeeId);

    if (!employee) return;

    $(this).prop('checked', shouldSelect);

    if (shouldSelect) {
      selectedMemoEmployees.set(employeeId, employee);
    } else {
      selectedMemoEmployees.delete(employeeId);
    }
  });

  updateMemoSelectedCount();
}

function syncMemoSelectAllState(filtered) {
  if (!filtered.length) {
    $('#memoSelectAllEmployees').prop('checked', false);
    return;
  }

  const allVisibleSelected = filtered.every((employee) => selectedMemoEmployees.has(Number(employee.id)));
  $('#memoSelectAllEmployees').prop('checked', allVisibleSelected);
}

function syncSelectedMemoEmployees() {
  const summary = $('#memoRecipientSummary');
  const inputsWrap = $('#memoSelectedEmployeeInputs');
  const employees = Array.from(selectedMemoEmployees.values()).sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')));

  inputsWrap.empty();

  if (!employees.length) {
    summary.text('No employees selected.');
    return;
  }

  employees.forEach((employee) => {
    inputsWrap.append(`<input type="hidden" name="employee_ids[]" value="${employee.id}">`);
  });

  const firstFew = employees.slice(0, 4).map((employee) => escapeHtml(employee.name || employee.text || `Employee #${employee.id}`));
  const remaining = employees.length - firstFew.length;
  summary.html(`
    <div class="fw-semibold">${employees.length} employee${employees.length === 1 ? '' : 's'} selected</div>
    <small class="text-muted">${firstFew.join(', ')}${remaining > 0 ? ` and ${remaining} more` : ''}</small>
  `);

  updateMemoSelectedCount();
}

function updateMemoSelectedCount() {
  const count = selectedMemoEmployees.size;
  $('#memoEmployeeSelectedCount').text(`${count} selected`);
}

function loadMemos() {
  ajaxRequest({
    method: 'GET',
    url: window.memoRoutes.load,
    successCallback: function (response) {
      memoRecords = response.data?.memos || [];
      renderMemoTable(memoRecords);
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load memos.', 'error');
    }
  });
}

function renderMemoTable(records) {
  memoTable.clear().draw();

  const rows = records.map((memo, index) => {
    const attachment = memo.attachment_url
      ? `<a href="${memo.attachment_url}" target="_blank" class="btn btn-sm btn-outline-secondary">View</a>`
      : '<span class="text-muted">-</span>';

    const actions = `
      <button type="button" class="btn btn-sm btn-outline-primary me-1" onclick="openMemoDecisionModal(${memo.id})">
        <i class="fas fa-eye"></i>
      </button>
      <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteMemo(${memo.id}, '${escapeQuote(memo.title)}')">
        <i class="fas fa-trash"></i>
      </button>
    `;

    return [
      index + 1,
      `<div class="fw-semibold">${escapeHtml(memo.employee?.name || '-')}</div><small class="text-muted">${escapeHtml(memo.employee?.ecode || '')}</small>`,
      `<div class="fw-semibold">${escapeHtml(memo.title || '-')}</div>`,
      `<div class="memo-description-preview">${escapeHtml(memo.description || '-')}</div>`,
      memoSeverityBadge(memo.severity),
      memoStatusBadge(memo.response_status),
      memoStatusBadge(memo.effective_status),
      `<div>${escapeHtml(memo.assigned_at_label || '-')}</div><small class="text-muted">${escapeHtml(memo.assigned_by_name || '')}</small>`,
      attachment,
      actions
    ];
  });

  memoTable.rows.add(rows).draw();
}

function openMemoCreateModal() {
  $('#memoCreateForm')[0].reset();
  selectedMemoEmployees = new Map();
  $('#memoEmployeeBranchFilter').val('');
  $('#memoEmployeeDepartmentFilter').val('');
  $('#memoEmployeeSearch').val('');
  $('#memoSelectAllEmployees').prop('checked', false);
  renderMemoEmployeePickerTable();
  syncSelectedMemoEmployees();
  memoCreateModalInstance?.show();
}

function submitMemoCreate(e) {
  e.preventDefault();

  if (!selectedMemoEmployees.size) {
    Swal.fire('Required', 'Please select at least one employee.', 'warning');
    return;
  }

  const form = document.getElementById('memoCreateForm');
  const formData = new FormData(form);

  ajaxRequest({
    method: 'POST',
    url: window.memoRoutes.store,
    data: formData,
    processData: false,
    contentType: false,
    successCallback: function (response) {
      memoCreateModalInstance?.hide();
      Swal.fire({ icon: 'success', title: 'Memo Assigned', text: response.message, timer: 1800, showConfirmButton: false });
      loadMemos();
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', buildValidationMessage(xhr) || 'Unable to assign memo.', 'error');
    }
  });
}

function openMemoDecisionModal(id) {
  const memo = memoRecords.find((item) => Number(item.id) === Number(id));
  if (!memo) return;

  $('#memoDecisionMemoId').val(memo.id);
  $('#memoDecisionEmployee').text(memo.employee?.name || '-');
  $('#memoDecisionTitle').text(memo.title || '-');
  $('#memoDecisionDescription').text(memo.description || '-');
  $('#memoDecisionResponse').text(memo.response?.response_text || 'No response submitted yet.');
  $('#memoDecisionForm select[name="decision_type"]').val(memo.decision?.decision_type || (memo.response ? 'approved' : 'under_review'));
  $('#memoDecisionForm input[name="decided_at"]').val(memo.decision?.decided_at || new Date().toISOString().slice(0, 10));
  $('#memoDecisionForm textarea[name="remarks"]').val(memo.decision?.remarks || '');
  memoDecisionModalInstance?.show();
}

function submitMemoDecision(e) {
  e.preventDefault();

  ajaxRequest({
    method: 'POST',
    url: window.memoRoutes.decide,
    data: $('#memoDecisionForm').serialize(),
    successCallback: function (response) {
      memoDecisionModalInstance?.hide();
      Swal.fire({ icon: 'success', title: 'Decision Saved', text: response.message, timer: 1800, showConfirmButton: false });
      loadMemos();
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', buildValidationMessage(xhr) || 'Unable to save memo decision.', 'error');
    }
  });
}

function deleteMemo(id, title) {
  Swal.fire({
    icon: 'warning',
    title: 'Delete memo?',
    text: `Delete "${title}"?`,
    showCancelButton: true,
    confirmButtonText: 'Delete',
    cancelButtonText: 'Cancel'
  }).then((result) => {
    if (!result.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: window.memoRoutes.delete,
      data: { memo_id: id },
      successCallback: function (response) {
        Swal.fire({ icon: 'success', title: 'Deleted', text: response.message, timer: 1600, showConfirmButton: false });
        loadMemos();
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to delete memo.', 'error');
      }
    });
  });
}

function memoSeverityBadge(value) {
  const map = {
    info: 'bg-info-subtle text-info border border-info-subtle',
    warning: 'bg-warning-subtle text-warning border border-warning-subtle',
    violation: 'bg-danger-subtle text-danger border border-danger-subtle'
  };
  const label = String(value || '').replace('_', ' ');
  return `<span class="badge memo-severity-badge ${map[value] || 'bg-secondary-subtle text-secondary border border-secondary-subtle'}">${capitalize(label)}</span>`;
}

function memoStatusBadge(value) {
  const map = {
    pending: 'bg-secondary-subtle text-secondary border border-secondary-subtle',
    responded: 'bg-primary-subtle text-primary border border-primary-subtle',
    approved: 'bg-success-subtle text-success border border-success-subtle',
    under_review: 'bg-warning-subtle text-warning border border-warning-subtle',
    suspended: 'bg-danger-subtle text-danger border border-danger-subtle',
    rejected: 'bg-dark-subtle text-dark border border-dark-subtle'
  };
  const label = String(value || '').replace(/_/g, ' ');
  return `<span class="badge memo-status-badge ${map[value] || 'bg-secondary-subtle text-secondary border border-secondary-subtle'}">${capitalize(label)}</span>`;
}

function buildValidationMessage(xhr) {
  if (xhr?.status === 422 && xhr.responseJSON?.errors) {
    return Object.values(xhr.responseJSON.errors).flat().join('\n');
  }
  return xhr?.responseJSON?.message || '';
}

function escapeHtml(value) {
  return $('<div>').text(value ?? '').html();
}

function escapeQuote(value) {
  return String(value ?? '').replace(/'/g, "\\'");
}

function capitalize(value) {
  return String(value || '').replace(/\b\w/g, (ch) => ch.toUpperCase());
}

window.openMemoDecisionModal = openMemoDecisionModal;
window.deleteMemo = deleteMemo;
