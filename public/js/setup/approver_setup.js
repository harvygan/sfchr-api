(function () {
  'use strict';

  let state = { assignments: [], branches: [], departments: [], employees: [], health: { scopes: [] }, pending_requests: [] };
  let selectedScope = null;
  let activeStatusFilter = '';
  let scopeTable = null;
  let pendingTable = null;
  let resizeTimer = null;
  const assignmentModalElement = document.getElementById('approverAssignmentModal');
  const assignmentModal = assignmentModalElement ? new bootstrap.Modal(assignmentModalElement) : null;
  const reassignmentModalElement = document.getElementById('approverReassignmentModal');
  const reassignmentModal = reassignmentModalElement ? new bootstrap.Modal(reassignmentModalElement) : null;
  const form = document.getElementById('approverAssignmentForm');

  async function request(url, options = {}) {
    const response = await fetch(url, { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() }, ...options });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw Object.assign(new Error(payload.message || 'Request failed.'), { payload, status: response.status });
    return payload;
  }

  function csrfToken() { return document.querySelector('meta[name="csrf-token"]')?.content || ''; }
  function jsonRequest(method, body) { return { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() }, body: JSON.stringify(body) }; }

  async function load() {
    const payload = await request(window.approverSetupRoutes.data);
    state = payload.data;
    fillSelect('branch_id', state.branches, row => row.name || row.code);
    fillSelect('department_id', state.departments, row => row.name || row.code);
    fillSelect('approver_employee_id', state.employees, employeeLabel);
    fillFilter('scopeBranchFilter', state.branches, 'All Branches');
    fillFilter('scopeDepartmentFilter', state.departments, 'All Departments');
    initializeEmployeeSearch();
    renderSummary();
    renderScopes();
    renderPendingRequests();
    if (selectedScope) refreshSelectedScope();
  }

  function fillSelect(name, rows, label) {
    const select = form?.elements[name];
    if (!select) return;
    const current = select.value;
    select.innerHTML = '<option value="">Select...</option>';
    rows.forEach(row => select.add(new Option(label(row), row.id)));
    if ([...select.options].some(option => option.value === current)) select.value = current;
  }

  function fillFilter(id, rows, placeholder) {
    const select = document.getElementById(id);
    if (!select) return;
    const current = select.value;
    select.innerHTML = `<option value="">${escapeHtml(placeholder)}</option>`;
    rows.forEach(row => select.add(new Option(row.name || row.code, row.id)));
    select.value = current;
  }

  function employeeLabel(row) {
    const context = [row.ecode, row.position].filter(Boolean).join(' · ');
    return `${row.name}${context ? ` — ${context}` : ''}`;
  }

  function initializeEmployeeSearch() {
    if (!window.jQuery || !jQuery.fn.select2) return;
    const select = jQuery(form.elements.approver_employee_id);
    if (select.hasClass('select2-hidden-accessible')) select.select2('destroy');
    select.select2({ width: '100%', dropdownParent: jQuery(assignmentModalElement), placeholder: 'Search employee...', allowClear: true });
  }

  function renderSummary() {
    const scopes = state.health?.scopes || [];
    document.getElementById('configuredScopeCount').textContent = state.health?.configured_scopes || 0;
    document.getElementById('missingPrimaryCount').textContent = state.health?.missing_primary_scopes || 0;
    document.getElementById('primaryUnavailableCount').textContent = state.health?.primary_unavailable_scopes || 0;
    document.getElementById('healthyScopeCount').textContent = scopes.filter(row => row.status === 'healthy').length;
    const pendingCount = document.getElementById('pendingReassignmentCount');
    if (pendingCount) pendingCount.textContent = String((state.pending_requests || []).length);
  }

  function renderScopes() {
    const scopes = state.health?.scopes || [];
    const configured = Number(state.health?.configured_scopes || 0);
    document.getElementById('approverScopeEmptyState').classList.toggle('d-none', configured !== 0 || scopes.length === 0);
    initializeScopeTable();
    if (!scopeTable) return;
    scopeTable.clear().rows.add(scopes.map(scopeRow)).draw();
    applyScopeFilters();
  }

  function scopeRow(row) {
    const assignments = assignmentsForScope(row).filter(item => ['current', 'scheduled'].includes(item.status));
    const primary = assignments.find(item => item.priority === 1 && item.status === 'current');
    const backups = assignments.filter(item => item.priority > 1);
    const backupNames = backups.length ? backups.map(item => `<span class="badge rounded-pill text-bg-light border me-1 mb-1">${escapeHtml(item.approver)}</span>`).join('') : '<span class="text-muted">—</span>';
    return [
      `<strong>${escapeHtml(row.branch)}</strong>`,
      `${escapeHtml(row.department)}<br><small class="text-muted">${row.employee_count} employee${row.employee_count === 1 ? '' : 's'}</small>`,
      primary ? `<span class="approver-assignment-name">${escapeHtml(primary.approver)}</span><br><small class="text-muted">${escapeHtml(primary.position || '')}</small>` : '<span class="text-muted">Not configured</span>',
      backupNames,
      scopeStatusBadge(row),
      `<button type="button" class="btn btn-sm btn-outline-${window.canManageApproverSetup ? 'primary' : 'secondary'}" data-configure-scope="${row.branch_id}:${row.department_id}">${window.canManageApproverSetup ? 'Configure' : 'View'}</button>`,
    ];
  }

  function initializeScopeTable() {
    if (!window.jQuery || !jQuery.fn.DataTable) return;
    if (scopeTable) return;
    if (jQuery.fn.dataTable.isDataTable('#approverHealthTable')) {
      scopeTable = jQuery('#approverHealthTable').DataTable();
      return;
    }
    scopeTable = jQuery('#approverHealthTable').DataTable({
      paging: true,
      searching: true,
      ordering: true,
      lengthChange: true,
      pageLength: 10,
      lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
      responsive: false,
      scrollX: true,
      scrollY: '40vh',
      scrollCollapse: true,
      autoWidth: false,
      order: [[0, 'asc'], [1, 'asc']],
      columnDefs: [{ targets: [3, 5], orderable: false }],
      language: {
        emptyTable: 'No active Branch / Department scopes found.',
        info: 'Showing _START_ to _END_ of _TOTAL_ scopes',
        infoEmpty: 'Showing 0 scopes',
        infoFiltered: '(filtered from _MAX_ scopes)',
        lengthMenu: 'Show _MENU_',
      },
    });
    scopeTable.on('draw', () => {
      updateScopeTableVisibility();
      scheduleTableHeight(scopeTable);
    });
    updateScopeTableVisibility();
    scheduleTableHeight(scopeTable);
  }

  function applyScopeFilters() {
    if (!scopeTable) return;
    const branch = selectedOptionText('scopeBranchFilter');
    const department = selectedOptionText('scopeDepartmentFilter');
    const status = activeStatusFilter || document.getElementById('scopeStatusFilter').value;
    const statusLabels = { healthy: 'Healthy', missing_primary: 'Missing Primary', primary_unavailable: 'Primary Unavailable', permission_issue: 'Permission Issue' };
    scopeTable.column(0).search(branch ? `^${regexEscape(branch)}$` : '', true, false);
    scopeTable.column(1).search(department ? `^${regexEscape(department)}` : '', true, false);
    scopeTable.column(2).search(status === 'configured' ? '^(?!Not configured$).+' : '', true, false);
    scopeTable.column(4).search(status && status !== 'configured' ? `^${regexEscape(statusLabels[status] || status)}` : '', true, false);
    scopeTable.page('first').draw();
  }

  function updateScopeTableVisibility() {
    if (!scopeTable) return;
    document.getElementById('approverScopeTableWrap').classList.remove('d-none');
    document.getElementById('approverScopeNoResults').classList.add('d-none');
  }

  function scheduleTableHeight(table) {
    if (!table) return;
    window.requestAnimationFrame(() => adjustTableHeight(table));
  }

  function adjustTableHeight(table) {
    const container = table.table().container();
    if (!container || container.offsetParent === null) return;
    const scrollBody = container.querySelector('.dt-scroll-body, .dataTables_scrollBody');
    if (!scrollBody) return;

    scrollBody.style.height = 'auto';
    scrollBody.style.maxHeight = 'none';

    const bodyRect = scrollBody.getBoundingClientRect();
    const containerRect = container.getBoundingClientRect();
    const footerHeight = Math.max(64, containerRect.bottom - bodyRect.bottom);
    const availableHeight = Math.floor(window.innerHeight - bodyRect.top - footerHeight - 16);
    const bodyHeight = Math.max(220, Math.min(availableHeight, 480));
    const bodyTable = scrollBody.querySelector('table');
    const contentHeight = Math.ceil(bodyTable?.getBoundingClientRect().height || scrollBody.scrollHeight);

    scrollBody.style.maxHeight = `${bodyHeight}px`;
    scrollBody.style.height = contentHeight > bodyHeight ? `${bodyHeight}px` : 'auto';
  }

  function scopeStatusBadge(row) {
    if (row.issue === 'Permission problem') return '<span class="badge text-bg-danger">Permission Issue</span>';
    if (row.status === 'missing_primary') return '<span class="badge text-bg-warning">Missing Primary</span>';
    if (row.status === 'primary_unavailable') return `<span class="badge text-bg-danger">Primary Unavailable</span>${row.issue ? `<br><small class="text-danger">${escapeHtml(row.issue)}</small>` : ''}`;
    return '<span class="badge text-bg-success">Healthy</span>';
  }

  function assignmentsForScope(scope) {
    return (state.assignments || []).filter(item => Number(item.branch_id) === Number(scope.branch_id) && Number(item.department_id) === Number(scope.department_id));
  }

  function openScope(scope, manual = false) {
    selectedScope = scope;
    form.reset();
    setSelectValue(form.elements.approver_employee_id, '');
    form.elements.branch_id.value = scope?.branch_id || '';
    form.elements.department_id.value = scope?.department_id || '';
    form.elements.branch_id.disabled = Boolean(scope) && !manual;
    form.elements.department_id.disabled = Boolean(scope) && !manual;
    document.getElementById('approverAssignmentErrors').classList.add('d-none');
    document.getElementById('assignmentEditor').classList.toggle('d-none', !manual);
    document.getElementById('approverHierarchySection').classList.toggle('d-none', !scope);
    document.getElementById('approverScopeFields').classList.toggle('d-none', Boolean(scope) && !manual);
    document.getElementById('approverAssignmentModalTitle').textContent = manual ? 'New Approver Assignment' : 'Configure Approvers';
    document.getElementById('approverScopeSubtitle').textContent = scope ? `${scope.branch} · ${scope.department}` : 'Choose a Branch and Department scope.';
    document.getElementById('assignmentRoleField').classList.remove('d-none');
    document.getElementById('assignmentRole').disabled = false;
    if (manual) { document.getElementById('assignmentRole').value = 'primary'; form.elements.effective_from.value = today(); syncRoleAvailability(); updatePriority(); }
    renderHierarchy();
    assignmentModal.show();
  }

  function refreshSelectedScope() {
    selectedScope = (state.health?.scopes || []).find(row => Number(row.branch_id) === Number(selectedScope.branch_id) && Number(row.department_id) === Number(selectedScope.department_id)) || selectedScope;
    renderHierarchy();
  }

  function renderHierarchy() {
    const list = document.getElementById('approverHierarchyList');
    if (!list || !selectedScope) return;
    const assignments = assignmentsForScope(selectedScope).sort((a, b) => a.priority - b.priority || String(a.effective_from).localeCompare(String(b.effective_from)));
    const active = assignments.filter(item => ['current', 'scheduled'].includes(item.status));
    const history = assignments.filter(item => !['current', 'scheduled'].includes(item.status));
    const primaries = active.filter(item => item.priority === 1);
    const primaryCards = primaries.length ? primaries.map(assignmentCard).join('') : '<div class="approver-hierarchy-card border-warning"><span class="badge text-bg-primary mb-2">PRIMARY</span><div class="approver-assignment-name text-muted">Not configured</div><small class="text-muted">This scope needs a Priority 1 Approver.</small></div>';
    const backupCards = active.filter(item => item.priority > 1).map(assignmentCard).join('');
    const historyMarkup = history.length ? `<details class="mt-3"><summary class="small fw-semibold text-muted">Assignment history (${history.length})</summary><div class="mt-2">${history.map(assignmentCard).join('')}</div></details>` : '';
    list.innerHTML = primaryCards + (backupCards || '<div class="small text-muted mt-3">No Backup Approvers configured.</div>') + historyMarkup;
    document.getElementById('assignPrimaryButton')?.classList.toggle('d-none', primaries.length > 0);
    document.getElementById('addBackupButton')?.classList.toggle('d-none', primaries.length === 0);
  }

  function assignmentCard(row) {
    const role = row.priority === 1 ? 'PRIMARY' : `BACKUP ${row.priority - 1}`;
    const actions = window.canManageApproverSetup ? `<div class="d-flex flex-wrap gap-1 mt-2">${row.status === 'scheduled' ? `<button type="button" class="btn btn-sm btn-outline-primary" data-edit-assignment="${row.id}">Edit Dates</button>` : ''}${['current', 'scheduled'].includes(row.status) ? `<button type="button" class="btn btn-sm btn-outline-warning" data-end-assignment="${row.id}">End Assignment</button><button type="button" class="btn btn-sm btn-outline-danger" data-deactivate-assignment="${row.id}">Deactivate</button>` : ''}</div>` : '';
    return `<div class="approver-hierarchy-card"><div class="d-flex flex-wrap justify-content-between gap-2"><div><span class="badge text-bg-${row.priority === 1 ? 'primary' : 'secondary'} me-1">${role}</span><span class="badge bg-${statusColor(row.status)}">${statusLabel(row.status)}</span></div><small class="text-muted">Priority ${row.priority}</small></div>
      <div class="approver-assignment-name mt-2">${escapeHtml(row.approver || '')}</div><div class="small text-muted">${escapeHtml(row.position || '')}</div><div class="small mt-1">Effective ${formatDate(row.effective_from)} – ${row.effective_to ? formatDate(row.effective_to) : 'Present'}</div>${actions}</div>`;
  }

  function beginAssignment(role, row = null) {
    if (!selectedScope) return;
    form.elements.id.value = row?.id || '';
    form.elements.branch_id.value = selectedScope.branch_id;
    form.elements.department_id.value = selectedScope.department_id;
    setSelectValue(form.elements.approver_employee_id, row?.approver_employee_id || '');
    form.elements.effective_from.value = row?.effective_from || today();
    form.elements.effective_to.value = row?.effective_to || '';
    document.getElementById('assignmentRole').value = role;
    document.getElementById('assignmentRole').disabled = Boolean(row);
    form.elements.approver_employee_id.disabled = Boolean(row);
    document.getElementById('assignmentRoleField').classList.toggle('d-none', Boolean(row));
    form.elements.priority.value = row?.priority || '';
    document.getElementById('assignmentEditorTitle').textContent = row ? `Edit ${row.role_label}` : (role === 'primary' ? 'Assign Primary Approver' : 'Add Backup Approver');
    document.getElementById('assignmentSubmitButton').textContent = row ? 'Save Dates' : (role === 'primary' ? 'Save Primary' : 'Save Backup');
    document.getElementById('approverAssignmentErrors').classList.add('d-none');
    document.getElementById('assignmentEditor').classList.remove('d-none');
    if (!row) updatePriority();
    document.getElementById('assignmentEditor').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function scopeFromForm() {
    const branchId = Number(form.elements.branch_id.value); const departmentId = Number(form.elements.department_id.value);
    if (!branchId || !departmentId) return null;
    return (state.health?.scopes || []).find(row => Number(row.branch_id) === branchId && Number(row.department_id) === departmentId)
      || { branch_id: branchId, department_id: departmentId, branch: optionText(form.elements.branch_id), department: optionText(form.elements.department_id) };
  }

  function syncRoleAvailability() {
    const scope = selectedScope || scopeFromForm();
    const hasPrimary = scope && assignmentsForScope(scope).some(item => item.priority === 1 && ['current', 'scheduled'].includes(item.status));
    const backupOption = document.querySelector('#assignmentRole option[value="backup"]');
    if (backupOption) backupOption.disabled = !hasPrimary;
    if (!hasPrimary && document.getElementById('assignmentRole').value === 'backup') document.getElementById('assignmentRole').value = 'primary';
  }

  function updatePriority() {
    syncRoleAvailability();
    const role = document.getElementById('assignmentRole').value; const scope = selectedScope || scopeFromForm();
    let priority = 1;
    if (role === 'backup') {
      priority = Math.max(1, ...(scope ? assignmentsForScope(scope).filter(item => ['current', 'scheduled'].includes(item.status)).map(item => Number(item.priority)) : [])) + 1;
      if (priority < 2) priority = 2;
    }
    form.elements.priority.value = priority;
    document.getElementById('assignmentPriorityHelp').textContent = role === 'primary' ? 'Priority 1 is assigned automatically.' : `Next available priority: ${priority} (Backup ${priority - 1}).`;
  }

  function closeEditor() {
    document.getElementById('assignmentEditor').classList.add('d-none'); document.getElementById('assignmentRole').disabled = false; form.elements.approver_employee_id.disabled = false; form.elements.id.value = '';
  }

  function renderPendingRequests() {
    const rows = state.pending_requests || [];
    initializePendingTable();
    if (!pendingTable) return;
    pendingTable.clear().rows.add(rows.map(pendingRow)).draw();
    document.getElementById('pendingReassignmentEmpty').classList.add('d-none');
  }

  function pendingRow(row, index) {
    const hasOwner = Number(row.owner_employee_id) > 0;
    return [
      escapeHtml(workflowLabel(row.workflow_type)),
      row.request_id,
      escapeHtml(row.employee || ''),
      escapeHtml([row.branch, row.department].filter(Boolean).join(' / ')),
      hasOwner ? escapeHtml(row.owner || '') : '<span class="badge text-bg-warning">Missing Owner</span><br><small class="text-muted">Reassignment requires an existing owner.</small>',
      `<button type="button" class="btn btn-sm btn-outline-warning" data-reassign-index="${index}" ${hasOwner ? '' : 'disabled'}>Reassign</button>`,
    ];
  }

  function initializePendingTable() {
    if (!window.jQuery || !jQuery.fn.DataTable) return;
    if (pendingTable) return;
    if (jQuery.fn.dataTable.isDataTable('#pendingApproverRequests')) {
      pendingTable = jQuery('#pendingApproverRequests').DataTable();
      return;
    }
    pendingTable = jQuery('#pendingApproverRequests').DataTable({
      paging: true,
      searching: true,
      ordering: true,
      lengthChange: true,
      pageLength: 10,
      lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
      responsive: false,
      scrollX: true,
      scrollY: '40vh',
      scrollCollapse: true,
      autoWidth: false,
      order: [[0, 'asc'], [1, 'asc']],
      columnDefs: [{ targets: 5, orderable: false }],
      language: {
        emptyTable: 'No pending Department approvals require reassignment.',
        info: 'Showing _START_ to _END_ of _TOTAL_ requests',
        infoEmpty: 'Showing 0 requests',
        infoFiltered: '(filtered from _MAX_ requests)',
        lengthMenu: 'Show _MENU_',
      },
    });
    pendingTable.on('draw', () => scheduleTableHeight(pendingTable));
    scheduleTableHeight(pendingTable);
  }

  function openReassignment(row) {
    const target = document.getElementById('approverReassignmentForm'); target.reset();
    target.elements.workflow_type.value = row.workflow_type; target.elements.request_id.value = row.request_id; target.elements.expected_current_approver_employee_id.value = row.owner_employee_id;
    document.getElementById('reassignWorkflow').textContent = workflowLabel(row.workflow_type); document.getElementById('reassignRequestId').textContent = row.request_id;
    document.getElementById('reassignEmployee').textContent = row.employee || '—'; document.getElementById('reassignScope').textContent = [row.branch, row.department].filter(Boolean).join(' / ') || '—'; document.getElementById('reassignOwner').textContent = row.owner || 'Missing Owner';
    reassignmentModal.show();
  }

  function friendlyError(error) {
    const messages = error.payload?.errors ? Object.values(error.payload.errors).flat().filter(Boolean) : [];
    const message = messages.join(' ') || error.payload?.message || error.message || 'Unable to save the assignment.';
    if (/permission/i.test(message)) { const employee = form.elements.approver_employee_id.selectedOptions[0]?.text?.split(' — ')[0] || 'This employee'; return `${employee} cannot be assigned as a Department Approver because the required approval permissions are incomplete.`; }
    return message;
  }

  function showErrors(error) { const message = friendlyError(error); const box = document.getElementById('approverAssignmentErrors'); box.textContent = message; box.classList.remove('d-none'); return message; }

  document.getElementById('newApproverAssignment')?.addEventListener('click', () => openScope(null, true));
  document.getElementById('configureFirstScope')?.addEventListener('click', () => { const first = (state.health?.scopes || []).find(row => row.status === 'missing_primary') || (state.health?.scopes || [])[0]; if (first) openScope(first); });
  document.querySelectorAll('[data-summary-filter]').forEach(button => button.addEventListener('click', () => { activeStatusFilter = button.dataset.summaryFilter === 'all' ? '' : button.dataset.summaryFilter; document.getElementById('scopeStatusFilter').value = activeStatusFilter; document.querySelectorAll('[data-summary-filter]').forEach(item => item.classList.toggle('active', item === button)); applyScopeFilters(); }));
  ['scopeBranchFilter', 'scopeDepartmentFilter', 'scopeStatusFilter'].forEach(id => document.getElementById(id)?.addEventListener('change', event => { if (id === 'scopeStatusFilter') { activeStatusFilter = event.target.value; document.querySelectorAll('[data-summary-filter]').forEach(item => item.classList.remove('active')); } applyScopeFilters(); }));
  document.querySelector('#approverHealthTable tbody')?.addEventListener('click', event => { const button = event.target.closest('[data-configure-scope]'); if (!button) return; const [branchId, departmentId] = button.dataset.configureScope.split(':').map(Number); const scope = (state.health?.scopes || []).find(row => Number(row.branch_id) === branchId && Number(row.department_id) === departmentId); if (scope) openScope(scope); });
  document.getElementById('assignPrimaryButton')?.addEventListener('click', () => beginAssignment('primary'));
  document.getElementById('addBackupButton')?.addEventListener('click', () => beginAssignment('backup'));
  document.getElementById('assignmentRole')?.addEventListener('change', updatePriority);
  form?.elements.branch_id.addEventListener('change', () => { selectedScope = scopeFromForm(); renderHierarchy(); updatePriority(); });
  form?.elements.department_id.addEventListener('change', () => { selectedScope = scopeFromForm(); document.getElementById('approverHierarchySection').classList.toggle('d-none', !selectedScope); renderHierarchy(); updatePriority(); });
  document.getElementById('closeAssignmentEditor')?.addEventListener('click', closeEditor); document.getElementById('cancelAssignmentEditor')?.addEventListener('click', closeEditor);

  document.getElementById('approverHierarchyList')?.addEventListener('click', async event => {
    const edit = event.target.closest('[data-edit-assignment]'); const end = event.target.closest('[data-end-assignment]'); const deactivate = event.target.closest('[data-deactivate-assignment]');
    if (edit) { const row = state.assignments.find(item => item.id === Number(edit.dataset.editAssignment)); if (row) beginAssignment(row.priority === 1 ? 'primary' : 'backup', row); return; }
    if (end) { const result = await Swal.fire({ title: 'End assignment', text: 'Choose the final effective date. Assignment history will be preserved.', input: 'date', showCancelButton: true, inputValidator: value => !value && 'Choose an end date.' }); if (result.isConfirmed) { try { await request(`${window.approverSetupRoutes.end}/${end.dataset.endAssignment}/end`, jsonRequest('POST', { effective_to: result.value })); await load(); } catch (error) { await Swal.fire({ icon: 'error', title: 'Unable to end assignment', text: friendlyError(error) }); } } return; }
    if (deactivate) { const result = await Swal.fire({ icon: 'warning', title: 'Deactivate assignment?', text: 'The historical assignment record will be preserved.', showCancelButton: true, confirmButtonText: 'Deactivate' }); if (result.isConfirmed) { try { await request(`${window.approverSetupRoutes.deactivate}/${deactivate.dataset.deactivateAssignment}/deactivate`, { method: 'POST' }); await load(); } catch (error) { await Swal.fire({ icon: 'error', title: 'Unable to deactivate assignment', text: friendlyError(error) }); } } }
  });

  form?.addEventListener('submit', async event => {
    event.preventDefault(); document.getElementById('approverAssignmentErrors').classList.add('d-none');
    const branchDisabled = form.elements.branch_id.disabled; const departmentDisabled = form.elements.department_id.disabled; const approverDisabled = form.elements.approver_employee_id.disabled;
    form.elements.branch_id.disabled = false; form.elements.department_id.disabled = false; form.elements.approver_employee_id.disabled = false;
    const data = Object.fromEntries(new FormData(form)); form.elements.branch_id.disabled = branchDisabled; form.elements.department_id.disabled = departmentDisabled; form.elements.approver_employee_id.disabled = approverDisabled; const id = data.id; delete data.id;
    try { await request(id ? `${window.approverSetupRoutes.update}/${id}` : window.approverSetupRoutes.store, jsonRequest(id ? 'PUT' : 'POST', data)); closeEditor(); await Swal.fire({ icon: 'success', title: id ? 'Assignment dates updated.' : 'Approver assignment saved.', timer: 1400, showConfirmButton: false }); await load(); }
    catch (error) { const message = showErrors(error); await Swal.fire({ icon: 'error', title: 'Assignment not saved', text: message }); }
  });

  document.querySelector('#pendingApproverRequests tbody')?.addEventListener('click', event => { const button = event.target.closest('[data-reassign-index]'); if (!button || button.disabled) return; const row = (state.pending_requests || [])[Number(button.dataset.reassignIndex)]; if (row) openReassignment(row); });
  if (window.jQuery) {
    jQuery('button[data-bs-toggle="tab"]').on('shown.bs.tab', event => {
      const target = jQuery(event.target).data('bs-target');
      window.setTimeout(() => {
        if (target === '#approverConfigurationPanel' && scopeTable) { scopeTable.columns.adjust(); scheduleTableHeight(scopeTable); }
        if (target === '#pendingReassignmentsPanel' && pendingTable) { pendingTable.columns.adjust(); scheduleTableHeight(pendingTable); }
      }, 0);
    });
  }
  window.addEventListener('resize', () => {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(() => {
      [scopeTable, pendingTable].forEach(table => {
        if (!table || table.table().container().offsetParent === null) return;
        table.columns.adjust();
        scheduleTableHeight(table);
      });
    }, 120);
  });
  document.getElementById('approverReassignmentForm')?.addEventListener('submit', async event => {
    event.preventDefault(); const reassignmentForm = event.currentTarget; const data = Object.fromEntries(new FormData(reassignmentForm)); const confirmation = await Swal.fire({ icon: 'warning', title: 'Reassign pending request?', text: 'The request will move to the next eligible configured Approver and an audit record will be written.', showCancelButton: true, confirmButtonText: 'Reassign' }); if (!confirmation.isConfirmed) return;
    try { const result = await request(window.approverSetupRoutes.reassign, jsonRequest('POST', data)); reassignmentModal.hide(); await Swal.fire({ icon: 'success', title: result.message }); reassignmentForm.reset(); await load(); }
    catch (error) { const stale = error.status === 409; await Swal.fire({ icon: 'error', title: stale ? 'Request already updated' : 'Reassignment failed', text: stale ? 'This request has already been reassigned or updated. Refresh the list and try again.' : (error.payload?.message || Object.values(error.payload?.errors || {}).flat().join(' ') || error.message) }); if (stale) { reassignmentModal.hide(); reassignmentForm.reset(); await load(); } }
  });

  function setSelectValue(select, value) { select.value = String(value ?? ''); if (window.jQuery && jQuery.fn.select2 && jQuery(select).hasClass('select2-hidden-accessible')) jQuery(select).trigger('change.select2'); }
  function statusColor(status) { return ({ current: 'success', scheduled: 'info text-dark', expired: 'secondary', deactivated: 'dark' })[status] || 'secondary'; }
  function statusLabel(status) { return ({ current: 'Active', scheduled: 'Future', expired: 'Ended', deactivated: 'Deactivated' })[status] || status; }
  function workflowLabel(value) { return String(value || '').split('_').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' '); }
  function formatDate(value) { if (!value) return ''; const date = new Date(`${value}T00:00:00`); return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }); }
  function selectedOptionText(id) { const select = document.getElementById(id); return select?.value ? (select.selectedOptions[0]?.text || '') : ''; }
  function regexEscape(value) { return String(value || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
  function optionText(select) { return select.selectedOptions[0]?.text || ''; }
  function today() { return new Date().toISOString().slice(0, 10); }
  function escapeHtml(value) { const node = document.createElement('div'); node.textContent = String(value ?? ''); return node.innerHTML; }

  load().catch(error => Swal.fire({ icon: 'error', title: 'Unable to load Approver Setup', text: error.message }));
})();
