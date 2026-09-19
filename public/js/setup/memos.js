let memoTable;
let memoRecords = [];
let memoCategories = [];
let memoSeverityLevels = [];
let employeeMemoOptions = [];
let memoBranchOptions = [];
let memoDepartmentOptions = [];
let selectedMemoEmployees = new Map();
let memoCreateModalInstance = null;
let memoEmployeePickerModalInstance = null;
let memoDecisionModalInstance = null;
let memoCategoriesModalInstance = null;
let memoSeveritiesModalInstance = null;
let returnToMemoCreateModal = false;
let memoAttachmentPreviewUrls = [];
let selectedMemoFiles = [];
const MEMO_ATTACHMENT_MAX_BYTES = 100 * 1024 * 1024;

$(document).ready(function () {
  const memoCreateModalEl = document.getElementById('memoCreateModal');
  const memoEmployeePickerModalEl = document.getElementById('memoEmployeePickerModal');
  const memoDecisionModalEl = document.getElementById('memoDecisionModal');
  const memoCategoriesModalEl = document.getElementById('memoCategoriesModal');
  const memoSeveritiesModalEl = document.getElementById('memoSeveritiesModal');

  memoCreateModalInstance = memoCreateModalEl ? new bootstrap.Modal(memoCreateModalEl) : null;
  memoEmployeePickerModalInstance = memoEmployeePickerModalEl ? new bootstrap.Modal(memoEmployeePickerModalEl) : null;
  memoDecisionModalInstance = memoDecisionModalEl ? new bootstrap.Modal(memoDecisionModalEl) : null;
  memoCategoriesModalInstance = memoCategoriesModalEl ? new bootstrap.Modal(memoCategoriesModalEl) : null;
  memoSeveritiesModalInstance = memoSeveritiesModalEl ? new bootstrap.Modal(memoSeveritiesModalEl) : null;

  memoTable = $('#memoTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    columnDefs: [
      { targets: [5, 6, 7, 9], className: 'text-center' },
      { targets: 9, className: 'text-end' }
    ]
  });

  $('#memoSearch').on('keyup', function () {
    memoTable.search(this.value).draw();
  });

  $('#btnCreateMemo').on('click', openMemoCreateModal);
  $('#btnManageMemoCategories').on('click', function () { memoCategoriesModalInstance?.show(); });
  $('#btnManageMemoSeverities').on('click', function () { memoSeveritiesModalInstance?.show(); });
  $('#memoCategoryFilter, #memoSeverityFilter, #memoStatusFilter').on('change', renderFilteredMemoTable);
  $('#memoMonthFilter, #memoYearFilter').on('change', loadMemos);
  $('#memoCategoryForm').on('submit', saveMemoCategory);
  $('#memoSeverityForm').on('submit', saveMemoSeverity);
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
  $('#memoDecisionForm').on('submit', function (e) {
    submitMemoDecision(e, { closeAfterSave: false, successTitle: 'Message Sent' });
  });
  $('#memoDecisionForm select[name="decision_type"]').on('change', toggleMemoSuspensionFields);
  $('#memoApplyDecisionButton').on('click', function () {
    submitMemoDecision(null, { closeAfterSave: true, successTitle: 'Decision Applied' });
  });
  $(document).on('click', '#memoAttachmentTrigger', function () {
    $('#memoAttachmentsInput').trigger('click');
  });
  $('#memoAttachmentsInput').on('change', function () {
    renderMemoAttachmentUploadPreview(this.files);
  });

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
  loadMemoCategories();
  loadMemoSeverityLevels();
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

  $('#memoCreateForm select[name="offense_category_id"], #memoCreateForm select[name="severity_level_id"]').select2({
    ...base,
    dropdownParent: $('#memoCreateModal')
  });

  $('#memoCategoryFilter, #memoSeverityFilter, #memoStatusFilter, #memoMonthFilter, #memoYearFilter').select2({
    ...base,
    allowClear: true
  });

  $('#memoDecisionForm select[name="decision_type"]').select2({
    ...base,
    placeholder: 'Select Decision',
    allowClear: true,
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

function loadMemoCategories() {
  ajaxRequest({
    method: 'GET',
    url: window.memoRoutes.categoriesLoad,
    successCallback: function (response) {
      memoCategories = response.data?.categories || [];
      const active = memoCategories.filter((item) => Boolean(item.is_active));
      const issueSelect = $('#memoCreateForm select[name="offense_category_id"]');
      const filterSelect = $('#memoCategoryFilter');
      issueSelect.find('option:not(:first)').remove();
      filterSelect.find('option:not(:first)').remove();
      active.forEach((item) => {
        issueSelect.append(new Option(item.name, item.id));
        filterSelect.append(new Option(item.name, item.id));
      });
      issueSelect.trigger('change.select2');
      filterSelect.trigger('change.select2');
      renderMemoCategoryRows();
    }
  });
}

function renderMemoCategoryRows() {
  const body = $('#memoCategoryBody').empty();
  memoCategories.forEach((item) => {
    body.append(`
      <tr>
        <td>${escapeHtml(item.name)}</td>
        <td>${escapeHtml(item.code || '-')}</td>
        <td>${item.is_active ? 'Active' : 'Inactive'}</td>
        <td class="text-end">
          <button type="button" class="btn btn-sm btn-outline-success" onclick="editMemoCategory(${item.id})">Edit</button>
          ${item.is_active
            ? `<button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteMemoCategory(${item.id})">Deactivate/Delete</button>`
            : `<button type="button" class="btn btn-sm btn-outline-primary" onclick="activateMemoCategory(${item.id})">Activate</button>`}
        </td>
      </tr>
    `);
  });
}

function saveMemoCategory(e) {
  e.preventDefault();
  const id = $('#memoCategoryForm input[name="id"]').val();
  ajaxRequest({
    method: id ? 'PUT' : 'POST',
    url: id ? window.memoRoutes.categoriesUpdate : window.memoRoutes.categoriesStore,
    data: $('#memoCategoryForm').serialize(),
    successCallback: function (response) {
      $('#memoCategoryForm')[0].reset();
      $('#memoCategoryForm input[name="id"]').val('');
      loadMemoCategories();
      Swal.fire({ icon: 'success', title: 'Saved', text: response.message, timer: 1400, showConfirmButton: false });
    },
    errorCallback: function (xhr) { Swal.fire('Error', buildValidationMessage(xhr) || 'Unable to save category.', 'error'); }
  });
}

function editMemoCategory(id) {
  const item = memoCategories.find((row) => Number(row.id) === Number(id));
  if (!item) return;
  $('#memoCategoryForm input[name="id"]').val(item.id);
  $('#memoCategoryForm input[name="name"]').val(item.name || '');
  $('#memoCategoryForm input[name="code"]').val(item.code || '');
  $('#memoCategoryForm input[name="description"]').val(item.description || '');
}

function deleteMemoCategory(id) {
  ajaxRequest({
    method: 'DELETE',
    url: window.memoRoutes.categoriesDelete,
    data: { id: id },
    successCallback: function (response) {
      loadMemoCategories();
      Swal.fire({ icon: 'success', title: 'Updated', text: response.message, timer: 1400, showConfirmButton: false });
    },
    errorCallback: function (xhr) { Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to remove category.', 'error'); }
  });
}

function activateMemoCategory(id) {
  const item = memoCategories.find((row) => Number(row.id) === Number(id));
  if (!item) return;
  ajaxRequest({
    method: 'PUT',
    url: window.memoRoutes.categoriesUpdate,
    data: { id: item.id, name: item.name, code: item.code || '', description: item.description || '', is_active: 1 },
    successCallback: function (response) {
      loadMemoCategories();
      Swal.fire({ icon: 'success', title: 'Activated', text: response.message, timer: 1400, showConfirmButton: false });
    }
  });
}

function loadMemoSeverityLevels() {
  ajaxRequest({
    method: 'GET',
    url: window.memoRoutes.severitiesLoad,
    successCallback: function (response) {
      memoSeverityLevels = response.data?.levels || [];
      const active = memoSeverityLevels.filter((item) => Boolean(item.is_active));
      const issueSelect = $('#memoCreateForm select[name="severity_level_id"]');
      const filterSelect = $('#memoSeverityFilter');
      issueSelect.find('option:not(:first)').remove();
      filterSelect.find('option:not(:first)').remove();
      active.forEach((item) => {
        issueSelect.append(new Option(item.name, item.id));
        filterSelect.append(new Option(item.name, item.id));
      });
      issueSelect.trigger('change.select2');
      filterSelect.trigger('change.select2');
      renderMemoSeverityRows();
    }
  });
}

function renderMemoSeverityRows() {
  const body = $('#memoSeverityBody').empty();
  memoSeverityLevels.forEach((item) => {
    body.append(`
      <tr>
        <td>${escapeHtml(item.name)}</td>
        <td><span class="badge bg-${escapeHtml(item.color || 'secondary')}-subtle text-${escapeHtml(item.color || 'secondary')}">${escapeHtml(item.color || 'secondary')}</span></td>
        <td>${item.is_active ? 'Active' : 'Inactive'}</td>
        <td class="text-end">
          <button type="button" class="btn btn-sm btn-outline-success" onclick="editMemoSeverity(${item.id})">Edit</button>
          ${item.is_active
            ? `<button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteMemoSeverity(${item.id})">Deactivate/Delete</button>`
            : `<button type="button" class="btn btn-sm btn-outline-primary" onclick="activateMemoSeverity(${item.id})">Activate</button>`}
        </td>
      </tr>
    `);
  });
}

function saveMemoSeverity(e) {
  e.preventDefault();
  const id = $('#memoSeverityForm input[name="id"]').val();
  ajaxRequest({
    method: id ? 'PUT' : 'POST',
    url: id ? window.memoRoutes.severitiesUpdate : window.memoRoutes.severitiesStore,
    data: $('#memoSeverityForm').serialize(),
    successCallback: function (response) {
      $('#memoSeverityForm')[0].reset();
      $('#memoSeverityForm input[name="id"]').val('');
      loadMemoSeverityLevels();
      Swal.fire({ icon: 'success', title: 'Saved', text: response.message, timer: 1400, showConfirmButton: false });
    },
    errorCallback: function (xhr) { Swal.fire('Error', buildValidationMessage(xhr) || 'Unable to save severity.', 'error'); }
  });
}

function editMemoSeverity(id) {
  const item = memoSeverityLevels.find((row) => Number(row.id) === Number(id));
  if (!item) return;
  $('#memoSeverityForm input[name="id"]').val(item.id);
  $('#memoSeverityForm input[name="name"]').val(item.name || '');
  $('#memoSeverityForm input[name="code"]').val(item.code || '');
  $('#memoSeverityForm select[name="color"]').val(item.color || 'secondary');
  $('#memoSeverityForm input[name="sort_order"]').val(item.sort_order || 0);
}

function deleteMemoSeverity(id) {
  ajaxRequest({
    method: 'DELETE',
    url: window.memoRoutes.severitiesDelete,
    data: { id: id },
    successCallback: function (response) {
      loadMemoSeverityLevels();
      Swal.fire({ icon: 'success', title: 'Updated', text: response.message, timer: 1400, showConfirmButton: false });
    },
    errorCallback: function (xhr) { Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to remove severity.', 'error'); }
  });
}

function activateMemoSeverity(id) {
  const item = memoSeverityLevels.find((row) => Number(row.id) === Number(id));
  if (!item) return;
  ajaxRequest({
    method: 'PUT',
    url: window.memoRoutes.severitiesUpdate,
    data: { id: item.id, name: item.name, code: item.code || '', color: item.color || 'secondary', sort_order: item.sort_order || 0, is_active: 1 },
    successCallback: function (response) {
      loadMemoSeverityLevels();
      Swal.fire({ icon: 'success', title: 'Activated', text: response.message, timer: 1400, showConfirmButton: false });
    }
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

function loadMemos(callback) {
  const month = $('#memoMonthFilter').val() || '';
  const year = $('#memoYearFilter').val() || '';

  ajaxRequest({
    method: 'GET',
    url: window.memoRoutes.load,
    data: { month, year },
    successCallback: function (response) {
      memoRecords = response.data?.memos || [];
      renderFilteredMemoTable();
      if (typeof callback === 'function') callback();
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load memos.', 'error');
    }
  });
}

function renderFilteredMemoTable() {
  const categoryId = String($('#memoCategoryFilter').val() || '');
  const severityId = String($('#memoSeverityFilter').val() || '');
  const status = String($('#memoStatusFilter').val() || '');
  const rows = memoRecords.filter((memo) => {
    if (categoryId && String(memo.offense_category_id || '') !== categoryId) return false;
    if (severityId && String(memo.severity_level_id || '') !== severityId) return false;
    if (status && String(memo.effective_status || '') !== status) return false;
    return true;
  });

  renderMemoTable(rows);
}

function renderMemoTable(records) {
  memoTable.clear().draw();

  const rows = records.map((memo, index) => {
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
      escapeHtml(memo.offense_category_name || 'Uncategorized'),
      `<div class="memo-description-preview">${escapeHtml(memo.description || '-')}</div>`,
      memoSeverityBadge(memo),
      memoStatusBadge(memo.response_status),
      memoDecisionBadge(memo),
      `<div>${escapeHtml(memo.assigned_at_label || '-')}</div><small class="text-muted">${escapeHtml(memo.assigned_by_name || '')}</small>`,
      actions
    ];
  });

  memoTable.rows.add(rows).draw();
}

function openMemoCreateModal() {
  $('#memoCreateForm')[0].reset();
  selectedMemoEmployees = new Map();
  selectedMemoFiles = [];
  $('#memoEmployeeBranchFilter').val('');
  $('#memoEmployeeDepartmentFilter').val('');
  $('#memoEmployeeSearch').val('');
  $('#memoSelectAllEmployees').prop('checked', false);
  $('#memoCreateForm select[name="offense_category_id"]').val('').trigger('change');
  $('#memoCreateForm select[name="severity_level_id"]').val('').trigger('change');
  resetMemoAttachmentUploadPreview();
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

  const oversizedFile = selectedMemoFiles.find((file) => file.size > MEMO_ATTACHMENT_MAX_BYTES);

  if (oversizedFile) {
    Swal.fire(
      'File Too Large',
      `${oversizedFile.name} is ${formatFileSize(oversizedFile.size)}. Maximum allowed size is 100 MB per file.`,
      'warning'
    );
    return;
  }

  const form = document.getElementById('memoCreateForm');
  const formData = new FormData(form);
  formData.delete('attachments[]');

  selectedMemoFiles.forEach((file) => {
    formData.append('attachments[]', file);
  });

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
  const attachments = Array.isArray(memo.attachments) ? memo.attachments : [];

  $('#memoDecisionMemoId').val(memo.id);
  $('#memoDecisionEmployee').text(memo.employee?.name || '-');
  $('#memoDecisionTitle').text(memo.title || '-');
  $('#memoDecisionConversation').html(renderMemoDecisionConversation(memo));
  $('#memoDecisionAttachments').html(renderMemoDecisionAttachments(attachments));
  $('#memoDecisionResponseAttachments').html('');
  $('#memoDecisionForm select[name="decision_type"]').val(memo.decision?.decision_type || '').trigger('change');
  $('#memoDecisionForm input[name="decided_at"]').val(memo.decision?.decided_at || new Date().toISOString().slice(0, 10));
  $('#memoDecisionForm input[name="suspension_start_date"]').val(memo.decision?.suspension_start_date || new Date().toISOString().slice(0, 10));
  $('#memoDecisionForm input[name="suspension_end_date"]').val(memo.decision?.suspension_end_date || '');
  $('#memoDecisionForm textarea[name="remarks"]').val('');
  toggleMemoSuspensionFields();
  memoDecisionModalInstance?.show();
}

function submitMemoDecision(e, options = {}) {
  e?.preventDefault();

  const closeAfterSave = options.closeAfterSave !== false;
  const successTitle = options.successTitle || 'Decision Saved';
  const memoId = $('#memoDecisionMemoId').val();
  const decisionType = $('#memoDecisionForm select[name="decision_type"]').val();

  if (decisionType === 'suspended') {
    const startDate = $('#memoDecisionForm input[name="suspension_start_date"]').val();
    const endDate = $('#memoDecisionForm input[name="suspension_end_date"]').val();

    if (!startDate || !endDate) {
      Swal.fire('Suspension dates required', 'Please select the suspension start date and end date.', 'warning');
      return;
    }

    if (endDate < startDate) {
      Swal.fire('Invalid suspension period', 'Suspension end date must be the same as or after the start date.', 'warning');
      return;
    }
  }

  ajaxRequest({
    method: 'POST',
    url: window.memoRoutes.decide,
    data: $('#memoDecisionForm').serialize(),
    successCallback: function (response) {
      if (closeAfterSave) {
        memoDecisionModalInstance?.hide();
      } else {
        // Clear message input for conversation
        $('#memoDecisionForm textarea[name="remarks"]').val('');
        // Refresh the conversation history
        loadMemos(() => {
          const updatedMemo = memoRecords.find(m => Number(m.id) === Number(memoId));
          if (updatedMemo) {
            $('#memoDecisionConversation').html(renderMemoDecisionConversation(updatedMemo));
            // Scroll to bottom
            const convoBox = document.getElementById('memoDecisionConversation');
            if (convoBox) convoBox.scrollTop = convoBox.scrollHeight;
          }
        });
      }
      Swal.fire({ icon: 'success', title: successTitle, text: response.message, timer: 1800, showConfirmButton: false });
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', buildValidationMessage(xhr) || 'Unable to save memo decision.', 'error');
    }
  });
}

function toggleMemoSuspensionFields() {
  const decisionType = $('#memoDecisionForm select[name="decision_type"]').val();
  const isSuspension = decisionType === 'suspended';
  const fields = $('#memoSuspensionDates');

  fields.toggleClass('d-none', !isSuspension);
  fields.find('input[name="suspension_start_date"], input[name="suspension_end_date"]').prop('required', isSuspension);

  if (!isSuspension) {
    fields.find('input[name="suspension_start_date"], input[name="suspension_end_date"]').val('');
  }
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

function memoSeverityBadge(memo) {
  const value = memo?.severity || '';
  const color = memo?.severity_color || (value === 'violation' ? 'danger' : value);
  const map = {
    info: 'bg-info-subtle text-info border border-info-subtle',
    warning: 'bg-warning-subtle text-warning border border-warning-subtle',
    violation: 'bg-danger-subtle text-danger border border-danger-subtle'
  };
  const label = memo?.severity_name || String(value || '').replace('_', ' ');
  const badgeClass = memo?.severity_color
    ? `bg-${color}-subtle text-${color} border border-${color}-subtle`
    : (map[value] || 'bg-secondary-subtle text-secondary border border-secondary-subtle');
  return `<span class="badge memo-severity-badge ${badgeClass}">${escapeHtml(label)}</span>`;
}

function memoStatusBadge(value) {
  const map = {
    pending: 'bg-secondary-subtle text-secondary border border-secondary-subtle',
    responded: 'bg-primary-subtle text-primary border border-primary-subtle',
    approved: 'bg-success-subtle text-success border border-success-subtle',
    under_review: 'bg-warning-subtle text-warning border border-warning-subtle',
    suspended: 'bg-danger-subtle text-danger border border-danger-subtle',
    rejected: 'bg-danger-subtle text-danger border border-danger-subtle'
  };
  const label = String(value || '').replace(/_/g, ' ');
  return `<span class="badge memo-status-badge ${map[value] || 'bg-secondary-subtle text-secondary border border-secondary-subtle'}">${capitalize(label)}</span>`;
}

function memoDecisionBadge(memo) {
  if (!memo?.decision_status || memo.decision_status === 'pending') {
    if (memo?.response_status !== 'responded') {
      return '<span class="badge memo-status-badge bg-secondary-subtle text-secondary border border-secondary-subtle">No Response Yet</span>';
    }

    return memoStatusBadge('pending');
  }

  return memoStatusBadge(memo.decision_status);
}

function resetMemoAttachmentUploadPreview() {
  selectedMemoFiles = [];
  revokeMemoAttachmentPreviewUrls();
  $('#memoAttachmentPreview').html(`
    <div class="memo-attachment-toolbar">
      <button type="button" class="memo-attachment-trigger" id="memoAttachmentTrigger">
        <i class="bi bi-paperclip"></i>
        <span>Choose Files</span>
      </button>
      <div class="memo-attachment-list">
        <span class="memo-attachment-empty">No files selected. Maximum 100 MB per file.</span>
      </div>
    </div>
  `);
  $('#memoAttachmentsInput').val('');
}

function renderMemoAttachmentUploadPreview(files) {
  const preview = $('#memoAttachmentPreview');
  const incomingFiles = Array.from(files || []);

  if (incomingFiles.length) {
    const existingKeys = new Set(
      selectedMemoFiles.map((file) => `${file.name}__${file.size}__${file.lastModified}`)
    );

    incomingFiles.forEach((file) => {
      const key = `${file.name}__${file.size}__${file.lastModified}`;

      if (!existingKeys.has(key)) {
        selectedMemoFiles.push(file);
        existingKeys.add(key);
      }
    });
  }

  revokeMemoAttachmentPreviewUrls();
  preview.html(`
    <div class="memo-attachment-toolbar">
      <button type="button" class="memo-attachment-trigger" id="memoAttachmentTrigger">
        <i class="bi bi-paperclip"></i>
        <span>${selectedMemoFiles.length ? 'Add More Files' : 'Choose Files'}</span>
      </button>
      <div class="memo-attachment-list"></div>
    </div>
  `);

  const list = preview.find('.memo-attachment-list');

  if (!selectedMemoFiles.length) {
    list.html('<span class="memo-attachment-empty">No files selected. Maximum 100 MB per file.</span>');
    $('#memoAttachmentsInput').val('');
    return;
  }

  selectedMemoFiles.forEach((file, index) => {
    const extension = String(file.name || '').split('.').pop().toLowerCase();
    const isImage = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'].includes(extension);
    const isVideo = ['mp4', 'mov', 'avi', 'webm', 'mkv', 'm4v', 'mpeg', 'mpg'].includes(extension);
    const item = $(`<div class="memo-attachment-preview-item"></div>`);
    const removeButton = $(`
      <button type="button" class="memo-attachment-remove" title="Remove file" aria-label="Remove file" data-index="${index}">
        <span aria-hidden="true">&times;</span>
      </button>
    `);

    if (isImage) {
      const objectUrl = URL.createObjectURL(file);
      memoAttachmentPreviewUrls.push(objectUrl);
      item.append(`<a href="${objectUrl}" target="_blank" class="memo-attachment-preview-link" title="${escapeHtml(file.name || '')} (${formatFileSize(file.size)})"><img src="${objectUrl}" alt="${escapeHtml(file.name || '')}"></a>`);
      item.append(removeButton);
      list.append(item);
      return;
    }

    if (isVideo) {
      const objectUrl = URL.createObjectURL(file);
      memoAttachmentPreviewUrls.push(objectUrl);
      item.append(`
        <a href="${objectUrl}" target="_blank" class="memo-attachment-preview-link" title="${escapeHtml(file.name || '')} (${formatFileSize(file.size)})">
          <video preload="metadata" muted>
            <source src="${objectUrl}">
          </video>
        </a>
      `);
      item.append(removeButton);
      list.append(item);
      return;
    }

    const objectUrl = URL.createObjectURL(file);
    memoAttachmentPreviewUrls.push(objectUrl);
    item.append(`
      <a href="${objectUrl}" target="_blank" class="memo-attachment-chip" title="${escapeHtml(file.name || '')} (${formatFileSize(file.size)})">
        <i class="bi bi-paperclip"></i><span>${escapeHtml(file.name || 'Attachment')}</span>
      </a>
    `);
    item.append(removeButton);
    list.append(item);
  });

  $('.memo-attachment-remove').off('click').on('click', function () {
    const index = Number($(this).data('index'));

    if (Number.isNaN(index)) {
      return;
    }

    selectedMemoFiles.splice(index, 1);
    renderMemoAttachmentUploadPreview([]);
  });
  $('#memoAttachmentsInput').val('');
}

function revokeMemoAttachmentPreviewUrls() {
  memoAttachmentPreviewUrls.forEach((url) => URL.revokeObjectURL(url));
  memoAttachmentPreviewUrls = [];
}

function renderMemoAttachmentPreview(file) {
  if (file?.is_image) {
    return `<a href="${file.url}" target="_blank" title="${escapeHtml(file.name || '')}"><img src="${file.url}" alt="${escapeHtml(file.name || '')}"></a>`;
  }

  if (file?.is_video) {
    const name = escapeHtml(file?.name || 'Video');

    return `<a href="${file?.url || '#'}" target="_blank" title="${name}">
      <video preload="metadata" muted>
        <source src="${file?.url || '#'}">
      </video>
    </a>`;
  }

  const name = escapeHtml(file?.name || 'Attachment');

  return `<a href="${file?.url || '#'}" target="_blank" class="memo-attachment-chip" title="${name}">
    <i class="bi bi-paperclip"></i><span>${name}</span>
  </a>`;
}

function renderMemoDecisionAttachments(attachments) {
  if (!attachments.length) {
    return '<span class="text-muted">No attachments uploaded.</span>';
  }

  return `<div class="memo-attachment-grid">${attachments.map(renderMemoAttachmentPreview).join('')}</div>`;
}

function renderMemoDecisionConversation(memo) {
  const messages = [];
  const adminName = escapeHtml(memo?.assigned_by_name || memo?.decision?.decided_by_name || 'Admin');
  const employeeName = escapeHtml(memo?.employee?.name || 'Employee');

  let anchorHtml = '';
  if (memo?.description) {
    anchorHtml = `
      <div class="memo-description-anchor p-3 mb-3 border-bottom bg-light-subtle rounded-3">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <span class="small fw-bold text-primary text-uppercase" style="letter-spacing: 0.5px; font-size: 0.7rem;">Original Memo</span>
          <span class="small text-muted" style="font-size: 0.65rem;">${escapeHtml(memo.assigned_at_label || '')}</span>
        </div>
        <div class="text-dark" style="line-height: 1.5; font-size: 0.95rem;">${escapeHtml(memo.description)}</div>
        <div class="mt-2 small text-muted">— Issued by ${adminName}</div>
      </div>
    `;
  }

  const responses = Array.isArray(memo?.responses) && memo.responses.length
    ? memo.responses
    : (memo?.response?.response_text ? [memo.response] : []);

  responses.forEach((response) => {
    const attachmentHtml = renderMemoInlineConversationAttachments(response.attachments || []);
    messages.push({
      role: 'employee',
      name: employeeName,
      text: `${escapeHtml(response.response_text || '')}${attachmentHtml}`,
      time: escapeHtml(response.responded_at_label || ''),
      sortTime: response.responded_at_sort || response.responded_at_label || ''
    });
  });

  const decisionMessages = Array.isArray(memo?.decision_messages) && memo.decision_messages.length
    ? memo.decision_messages
    : (memo?.decision?.remarks || memo?.decision?.decision_type ? [memo.decision] : []);

  decisionMessages.forEach((decisionMessage) => {
    const status = decisionMessage.decision_type || '';
    const map = {
      pending: 'bg-secondary-subtle text-secondary border border-secondary-subtle',
      responded: 'bg-primary-subtle text-primary border border-primary-subtle',
      approved: 'bg-success-subtle text-success border border-success-subtle',
      under_review: 'bg-warning-subtle text-warning border border-warning-subtle',
      suspended: 'bg-danger-subtle text-danger border border-danger-subtle',
      rejected: 'bg-danger-subtle text-danger border border-danger-subtle'
    };
    const badgeClass = map[status] || 'bg-secondary-subtle text-secondary border border-secondary-subtle';
    const suspensionRange = status === 'suspended' && decisionMessage.suspension_range_label
      ? `<div class="small text-danger mb-1"><i class="fas fa-calendar-alt me-1"></i>${escapeHtml(decisionMessage.suspension_range_label)}</div>`
      : '';
    const badgeHtml = `<div class="mb-1"><span class="badge ${badgeClass}" style="font-size: 0.65rem; padding: 0.25em 0.6em;">${capitalize(status.replace(/_/g, ' '))}</span></div>${suspensionRange}`;

    messages.push({
      role: 'admin',
      name: escapeHtml(decisionMessage.decided_by_name || memo.assigned_by_name || 'Admin'),
      text: `${badgeHtml}${escapeHtml(decisionMessage.remarks || '')}`,
      time: escapeHtml(decisionMessage.decided_at_label || ''),
      sortTime: decisionMessage.decided_at_sort || decisionMessage.decided_at_label || ''
    });
  });

  if (!messages.length) {
    return '<span class="text-muted">No messages yet.</span>';
  }

  messages.sort((a, b) => {
    const left = Date.parse(a.sortTime || '') || 0;
    const right = Date.parse(b.sortTime || '') || 0;
    return left - right;
  });

  return `<div class="memo-conversation-history-inner p-1">
    ${anchorHtml}
    <div class="d-flex flex-column gap-3">
      ${messages.map((message) => `
        <div class="memo-chat-item ${message.role}">
          <div class="memo-chat-meta">${message.name}${message.time ? ` • ${message.time}` : ''}</div>
          <div class="memo-chat-bubble">${message.text}</div>
        </div>
      `).join('')}
    </div>
  </div>`;
}

function buildValidationMessage(xhr) {
  if (xhr?.status === 422 && xhr.responseJSON?.errors) {
    const lines = [];

    Object.entries(xhr.responseJSON.errors).forEach(([field, messages]) => {
      messages.forEach((message) => {
        const match = field.match(/^attachments\.(\d+)$/);

        if (match && /failed to upload/i.test(message)) {
          const fileIndex = Number(match[1]);
          const file = selectedMemoFiles[fileIndex];
          const fileLabel = file?.name || `Attachment #${fileIndex + 1}`;
          lines.push(`${fileLabel} failed to upload. It may be larger than 100 MB.`);
          return;
        }

        lines.push(message);
      });
    });

    return lines.join('\n');
  }
  return xhr?.responseJSON?.message || '';
}

function renderMemoInlineConversationAttachments(attachments) {
  if (!Array.isArray(attachments) || !attachments.length) {
    return '';
  }

  return `<div class="memo-chat-attachments mt-2">${attachments.map(renderMemoConversationAttachmentLink).join('')}</div>`;
}

function renderMemoConversationAttachmentLink(file) {
  const name = escapeHtml(file?.name || 'Attachment');
  const type = escapeHtml(file?.extension ? file.extension.toUpperCase() : 'FILE');

  return `<a href="${file?.url || '#'}" target="_blank" class="memo-attachment-chip" title="${name}">
    <i class="bi bi-paperclip"></i><span>${name}</span><small class="ms-1 text-muted">${type}</small>
  </a>`;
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

function formatFileSize(bytes) {
  const size = Number(bytes || 0);

  if (size >= 1024 * 1024) {
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
  }

  if (size >= 1024) {
    return `${Math.round(size / 1024)} KB`;
  }

  return `${size} B`;
}

window.openMemoDecisionModal = openMemoDecisionModal;
window.deleteMemo = deleteMemo;
window.editMemoCategory = editMemoCategory;
window.deleteMemoCategory = deleteMemoCategory;
window.activateMemoCategory = activateMemoCategory;
window.editMemoSeverity = editMemoSeverity;
window.deleteMemoSeverity = deleteMemoSeverity;
window.activateMemoSeverity = activateMemoSeverity;
