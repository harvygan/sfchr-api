(function () {
  'use strict';

  const config = window.leaveCreditPolicyOverrideConfig || {};
  const tableElement = document.getElementById('leaveCreditPolicyOverridesTable');
  const form = document.getElementById('leaveCreditPolicyOverrideForm');
  const modalElement = document.getElementById('leaveCreditPolicyOverrideModal');
  const modal = modalElement && window.bootstrap ? new bootstrap.Modal(modalElement) : null;
  let assignmentTable = null;
  let editingAssignment = null;
  let assignments = Array.isArray(config.assignments) ? config.assignments.map(normalizeAssignment) : [];
  const employees = Array.isArray(config.employees) ? config.employees : [];
  const policies = Array.isArray(config.policies) ? config.policies : [];

  function normalizeAssignment(assignment) {
    const normalized = { ...(assignment || {}) };
    normalized.id = Number(normalized.id);
    normalized.employee = { ...(normalized.employee || {}), id: Number(normalized.employee?.id) };
    normalized.policy = { ...(normalized.policy || {}), id: Number(normalized.policy?.id) };
    normalized.effective_from_year = Number(normalized.effective_from_year);
    return normalized;
  }

  function initializeEmployeeFilters() {
    const $ = window.jQuery;
    if (!$?.fn?.select2) return;

    $('#leaveCreditPolicyOverrideBranchFilter').select2({
      width: '100%',
      placeholder: 'All Branch',
      allowClear: true,
    });
    $('#leaveCreditPolicyOverrideDepartmentFilter').select2({
      width: '100%',
      placeholder: 'All Department',
      allowClear: true,
    });
  }

  function registerEmployeeFilters() {
    const $ = window.jQuery;
    if (!$?.fn?.dataTable?.ext?.search) return;

    $.fn.dataTable.ext.search.push((settings, data, dataIndex, rowData) => {
      if (settings.nTable?.id !== 'leaveCreditPolicyOverridesTable') return true;
      const row = rowData || settings.aoData?.[dataIndex]?._aData || {};
      const employee = row.employee || {};
      const branch = document.getElementById('leaveCreditPolicyOverrideBranchFilter')?.value || '';
      const department = document.getElementById('leaveCreditPolicyOverrideDepartmentFilter')?.value || '';

      return (!branch || Number(employee.branch_id) === Number(branch))
        && (!department || Number(employee.department_id) === Number(department));
    });
  }

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>'"]/g, character => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'
    }[character]));
  }

  function formatAmount(value) {
    const amount = Number(value);
    return Number.isFinite(amount) ? amount.toFixed(3) : '0.000';
  }

  function assignmentUrl(template, id) {
    return String(template || '').replace('__ASSIGNMENT__', String(id));
  }

  function csrfToken() {
    return config.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
  }

  async function request(url, options) {
    const response = await fetch(url, {
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
        ...(options?.headers || {}),
      },
      ...options,
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
      const error = new Error(payload.message || 'The request could not be completed.');
      error.payload = payload;
      error.status = response.status;
      throw error;
    }
    return payload;
  }

  function alert(title, message, icon) {
    if (window.Swal?.fire) return window.Swal.fire(title, message, icon);
    if (typeof window.swal === 'function') return window.swal(title, message, icon);
    window.alert(message || title);
    return Promise.resolve({ isDismissed: true });
  }

  function errorMessages(error) {
    return Object.values(error?.payload?.errors || {}).flat().filter(Boolean).map(String);
  }

  function showError(error, fallback) {
    const messages = errorMessages(error);
    const safeMessage = messages.length
      ? messages.join('<br>')
      : (error?.status >= 400 && error.status < 500 && error?.payload?.message ? String(error.payload.message) : fallback);
    return alert(error?.status === 422 ? 'Validation Error' : 'Error', safeMessage, 'error');
  }

  function showFormError(error) {
    const target = document.getElementById('leaveCreditPolicyOverrideErrors');
    const messages = errorMessages(error);
    if (target) {
      target.innerHTML = (messages.length ? messages : ['Unable to save the employee override. Please review the form and try again.'])
        .map(message => `<div>${escapeHtml(message)}</div>`).join('');
      target.classList.remove('d-none');
    }
    void showError(error, 'Unable to save the employee override. Please review the form and try again.');
  }

  function rowId(id) {
    return `leave-credit-policy-override-${Number(id)}`;
  }

  function assignmentColumn(assignment, index, type) {
    const display = type === 'display' || type === undefined;
    if (index === 0) {
      const identity = [assignment.employee?.code, assignment.employee?.dtr_id ? `DTR ${assignment.employee.dtr_id}` : null].filter(Boolean).join(' · ');
      return display
        ? `<div class="cell-title">${escapeHtml(assignment.employee?.name)}</div><div class="cell-secondary">${escapeHtml(identity)}</div>`
        : `${assignment.employee?.name || ''} ${identity}`;
    }
    if (index === 1) {
      const policy = assignment.policy || {};
      const annual = policy.accrual_method === 'annual_upfront';
      const method = annual ? 'Annual Upfront' : 'Monthly';
      const unit = annual ? 'year' : 'month';
      return display
        ? `<div class="cell-title">${escapeHtml(policy.name)}</div><div class="cell-secondary">${method}<br>VL: ${formatAmount(policy.vl_credit_amount)} / ${unit} · SL: ${formatAmount(policy.sl_credit_amount)} / ${unit} · SIL: ${formatAmount(policy.sil_credit_amount)} / ${unit}</div>`
        : `${policy.name || ''} ${method} VL ${formatAmount(policy.vl_credit_amount)} SL ${formatAmount(policy.sl_credit_amount)} SIL ${formatAmount(policy.sil_credit_amount)}`;
    }
    if (index === 2) {
      return display ? `<div class="cell-title">${assignment.effective_from_year}</div><div class="cell-secondary">Current or future years only</div>` : assignment.effective_from_year;
    }
    if (index === 3) {
      const resolution = assignment.resolution || {};
      const badge = resolution.valid === false ? 'text-bg-danger' : resolution.source === 'employee_override' ? 'text-bg-primary' : resolution.source === 'company_default' ? 'text-bg-success' : 'text-bg-secondary';
      const policyName = resolution.policy_name ? `<div class="cell-secondary">${escapeHtml(resolution.policy_name)}</div>` : '';
      const initialized = assignment.initialized_years?.length ? `Initialized: ${assignment.initialized_years.join(', ')}` : 'No initialized years';
      return display
        ? `<div class="status-list"><span class="badge ${badge}">${escapeHtml(resolution.source_label || 'No Policy Configured')}</span></div>${policyName}<div class="cell-secondary">For ${resolution.target_year}: ${escapeHtml(initialized)}</div>`
        : `${resolution.source_label || ''} ${resolution.policy_name || ''} ${initialized}`;
    }
    if (index === 4) {
      const assigner = assignment.assigned_by_name ? `By ${assignment.assigned_by_name}` : '';
      return display
        ? `<div class="cell-title">${escapeHtml(assignment.assigned_at_label || '—')}</div><div class="cell-secondary">${escapeHtml(assigner)}</div>`
        : `${assignment.assigned_at_label || ''} ${assigner}`;
    }
    if (index === 5 && display) {
      return `<div class="d-flex justify-content-end gap-1"><button type="button" class="btn btn-sm btn-outline-primary leave-credit-action-icon edit-policy-override" data-assignment-id="${assignment.id}" title="Edit override" aria-label="Edit override"><i class="fas fa-edit" aria-hidden="true"></i><span class="visually-hidden">Edit override</span></button><button type="button" class="btn btn-sm btn-outline-danger leave-credit-action-icon clear-policy-override" data-assignment-id="${assignment.id}" title="Clear override" aria-label="Clear override"><i class="fas fa-eraser" aria-hidden="true"></i><span class="visually-hidden">Clear override</span></button></div>`;
    }
    return '';
  }

  function initializeDataTable() {
    const $ = window.jQuery;
    if (!$ || !$.fn || typeof $.fn.DataTable !== 'function' || !tableElement) return null;
    if ($.fn.DataTable.isDataTable(tableElement)) {
      const dataTable = $(tableElement).DataTable();
      window.LeaveCreditDataTableFooter?.bind(dataTable);
      return dataTable;
    }

    const dataTable = $(tableElement).DataTable({
      data: assignments,
      rowId: row => rowId(row.id),
      columns: [0, 1, 2, 3, 4, 5].map(index => ({ data: null, render: (data, type, row) => assignmentColumn(row, index, type) })),
      deferRender: true,
      paging: true,
      searching: true,
      ordering: true,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      scrollX: true,
      scrollY: window.LeaveCreditDataTableViewport?.initialHeight,
      scrollCollapse: true,
      layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
      pageLength: 10,
      lengthMenu: [10, 25, 50, 100],
      order: [[0, 'asc']],
      language: { emptyTable: 'No employee policy overrides configured yet.', info: 'Showing _START_ to _END_ of _TOTAL_ entries', infoEmpty: 'Showing 0 to 0 of 0 entries', lengthMenu: '_MENU_ entries per page' },
      columnDefs: [{ targets: 5, orderable: false, searchable: false, className: 'text-end' }],
    });
    window.LeaveCreditDataTableViewport?.bind(dataTable);
    window.LeaveCreditDataTableFooter?.bind(dataTable);
    return dataTable;
  }

  function findAssignment(id) {
    return assignments.find(assignment => Number(assignment.id) === Number(id)) || null;
  }

  function syncEmployeeOptions(selectedId) {
    const select = document.getElementById('overrideEmployee');
    if (!select) return;
    const $ = window.jQuery;
    if ($?.fn?.select2 && $(select).hasClass('select2-hidden-accessible')) {
      $(select).select2('destroy');
    }
    select.innerHTML = '<option value="">Select employee...</option>';
    employees
      .filter(employee => employee.active && (!employee.has_assignment || Number(employee.id) === Number(selectedId)))
      .forEach(employee => select.appendChild(new Option(`${employee.name}${employee.code ? ` · ${employee.code}` : ''}`, String(employee.id))));
    select.value = selectedId ? String(selectedId) : '';
    if ($?.fn?.select2) {
      $(select).select2({
        width: '100%',
        dropdownParent: $('#leaveCreditPolicyOverrideModal'),
        placeholder: 'Search employee...',
        allowClear: true,
      });
      $(select).val(selectedId ? String(selectedId) : '').trigger('change');
    }
  }

  function syncPolicyOptions(selectedId) {
    const select = document.getElementById('overridePolicy');
    if (!select) return;
    select.innerHTML = '<option value="">Select active policy...</option>';
    policies.forEach(policy => select.appendChild(new Option(policy.name, String(policy.id))));
    select.value = selectedId ? String(selectedId) : '';
  }

  function updatePreview() {
    const target = document.getElementById('overridePreview');
    const employeeId = document.getElementById('overrideEmployee')?.value;
    const policyId = document.getElementById('overridePolicy')?.value;
    const year = Number(document.getElementById('overrideEffectiveYear')?.value || config.currentYear);
    const employee = employees.find(item => Number(item.id) === Number(employeeId)) || editingAssignment?.employee;
    const policy = policies.find(item => Number(item.id) === Number(policyId));
    if (!target || !employee || !policy) {
      if (target) target.textContent = 'Select an employee and policy to preview the future resolution.';
      return;
    }
    const initialized = editingAssignment?.initialized_years?.length ? ` Existing initialized years (${editingAssignment.initialized_years.join(', ')}) remain unchanged.` : '';
    const fallback = config.companyDefault?.name || 'No Policy Configured';
    target.textContent = `Future resolution: ${policy.name} as Employee Override from ${year}. Before ${year}, fallback is ${fallback}.${initialized}`;
  }

  function resetForm() {
    editingAssignment = null;
    form?.reset();
    document.getElementById('leaveCreditPolicyAssignmentId').value = '';
    document.getElementById('leaveCreditPolicyOverrideModalTitle').textContent = 'Assign Employee Policy Override';
    document.getElementById('overrideEmployee').disabled = false;
    document.getElementById('overrideEmployeeHelp').textContent = 'Only active employees without an override are available for new assignments.';
    document.getElementById('overrideEffectiveYear').value = String(config.currentYear);
    document.getElementById('leaveCreditPolicyOverrideErrors').classList.add('d-none');
    document.getElementById('leaveCreditPolicyOverrideErrors').innerHTML = '';
    syncEmployeeOptions(null);
    syncPolicyOptions(null);
    updatePreview();
  }

  function openEditor(assignment) {
    resetForm();
    editingAssignment = assignment || null;
    if (assignment) {
      document.getElementById('leaveCreditPolicyAssignmentId').value = String(assignment.id);
      document.getElementById('leaveCreditPolicyOverrideModalTitle').textContent = 'Edit Employee Policy Override';
      syncEmployeeOptions(assignment.employee.id);
      document.getElementById('overrideEmployee').disabled = true;
      document.getElementById('overrideEmployeeHelp').textContent = 'Employee identity is fixed. Clear this override to assign a different employee.';
      syncPolicyOptions(assignment.policy.id);
      document.getElementById('overrideEffectiveYear').value = String(assignment.effective_from_year);
    }
    updatePreview();
    modal?.show();
  }

  function upsertAssignment(assignment) {
    const normalized = normalizeAssignment(assignment);
    const index = assignments.findIndex(item => Number(item.id) === normalized.id);
    if (index === -1) {
      assignments.push(normalized);
      assignmentTable.row.add(normalized).draw(false);
    } else {
      assignments[index] = normalized;
      const row = assignmentTable.row(`#${rowId(normalized.id)}`);
      if (row.any()) row.data(normalized).draw(false);
    }
    const employee = employees.find(item => Number(item.id) === normalized.employee.id);
    if (employee) employee.has_assignment = true;
  }

  async function saveAssignment(event) {
    event.preventDefault();
    const wasEditing = Boolean(editingAssignment);
    const body = Object.fromEntries(new FormData(form).entries());
    if (wasEditing) delete body.employee_id;
    const url = wasEditing ? assignmentUrl(config.routes?.update, editingAssignment.id) : config.routes?.store;
    try {
      const payload = await request(url, { method: wasEditing ? 'PUT' : 'POST', body: JSON.stringify(body) });
      if (!payload.data?.id) throw new Error('The server returned an incomplete assignment.');
      upsertAssignment(payload.data);
      modal?.hide();
      resetForm();
      await alert(wasEditing ? 'Updated' : 'Saved', payload.message || (wasEditing ? 'Employee policy override updated.' : 'Employee policy override assigned.'), 'success');
    } catch (error) {
      showFormError(error);
    }
  }

  async function confirmClear() {
    const options = { icon: 'warning', title: 'Clear employee policy override?', text: 'This employee will fall back to the company default for future uninitialized leave-credit years.', showCancelButton: true, confirmButtonText: 'Clear Override', cancelButtonText: 'Cancel' };
    if (window.Swal?.fire) return (await window.Swal.fire(options)).isConfirmed === true;
    return window.confirm(`${options.title}\n\n${options.text}`);
  }

  async function clearAssignment(assignment) {
    if (!assignment || !(await confirmClear())) return;
    try {
      const payload = await request(assignmentUrl(config.routes?.clear, assignment.id), { method: 'POST', body: '{}' });
      const row = assignmentTable.row(`#${rowId(assignment.id)}`);
      if (row.any()) row.remove().draw(false);
      assignments = assignments.filter(item => Number(item.id) !== Number(assignment.id));
      const employee = employees.find(item => Number(item.id) === Number(payload.data?.employee_id ?? assignment.employee.id));
      if (employee) employee.has_assignment = false;
      await alert('Saved', payload.message || 'Employee policy override cleared.', 'success');
    } catch (error) {
      await showError(error, 'Unable to clear the employee policy override. Please try again.');
    }
  }

  initializeEmployeeFilters();
  registerEmployeeFilters();
  assignmentTable = initializeDataTable();
  window.LeaveCreditDataTableViewport?.bind(assignmentTable);
  resetForm();

  const search = document.getElementById('leaveCreditPolicyOverrideSearch');
  search?.addEventListener('input', () => assignmentTable?.search(search.value).draw());
  const $filters = window.jQuery;
  if ($filters) {
    $filters('#leaveCreditPolicyOverrideBranchFilter, #leaveCreditPolicyOverrideDepartmentFilter')
      .off('change.leaveCreditFilters')
      .on('change.leaveCreditFilters', () => assignmentTable?.draw());
  }
  document.getElementById('assignLeaveCreditPolicyButton')?.addEventListener('click', () => openEditor(null));
  form?.addEventListener('submit', saveAssignment);
  document.getElementById('overrideEmployee')?.addEventListener('change', updatePreview);
  document.getElementById('overridePolicy')?.addEventListener('change', updatePreview);
  document.getElementById('overrideEffectiveYear')?.addEventListener('input', updatePreview);
  document.getElementById('leaveCreditPolicyOverridesBody')?.addEventListener('click', event => {
    const edit = event.target instanceof Element ? event.target.closest('.edit-policy-override') : null;
    const clear = event.target instanceof Element ? event.target.closest('.clear-policy-override') : null;
    if (edit) openEditor(findAssignment(edit.dataset.assignmentId));
    if (clear) void clearAssignment(findAssignment(clear.dataset.assignmentId));
  });
})();
