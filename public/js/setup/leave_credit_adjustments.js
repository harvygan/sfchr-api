(function () {
  'use strict';

  const config = window.leaveCreditAdjustmentConfig || {};
  const tableElement = document.getElementById('leaveCreditAdjustmentsTable');
  const addForm = document.getElementById('leaveCreditAdjustmentForm');
  const reverseForm = document.getElementById('leaveCreditAdjustmentReversalForm');
  const addModalElement = document.getElementById('leaveCreditAdjustmentModal');
  const reverseModalElement = document.getElementById('leaveCreditAdjustmentReversalModal');
  const addModal = addModalElement && window.bootstrap ? new bootstrap.Modal(addModalElement) : null;
  const reverseModal = reverseModalElement && window.bootstrap ? new bootstrap.Modal(reverseModalElement) : null;
  let adjustments = Array.isArray(config.adjustments) ? config.adjustments.map(normalizeAdjustment) : [];
  const targets = Array.isArray(config.targets) ? config.targets : [];
  let adjustmentTable = null;
  let addPreview = null;
  let reversePreview = null;
  let reversingAdjustment = null;

  function normalizeAdjustment(adjustment) {
    const normalized = { ...(adjustment || {}) };
    normalized.id = Number(normalized.id);
    normalized.snapshot_id = Number(normalized.snapshot_id);
    normalized.employee = { ...(normalized.employee || {}), id: Number(normalized.employee?.id) };
    normalized.credit_year = Number(normalized.credit_year);
    normalized.reverses_adjustment_id = normalized.reverses_adjustment_id === null ? null : Number(normalized.reverses_adjustment_id);
    normalized.reversal_id = normalized.reversal_id === null ? null : Number(normalized.reversal_id);
    return normalized;
  }

  function initializeEmployeeFilters() {
    const $ = window.jQuery;
    if (!$?.fn?.select2) return;

    $('#leaveCreditAdjustmentBranchFilter').select2({
      width: '100%',
      placeholder: 'All Branch',
      allowClear: true,
    });
    $('#leaveCreditAdjustmentDepartmentFilter').select2({
      width: '100%',
      placeholder: 'All Department',
      allowClear: true,
    });
  }

  function registerEmployeeFilters() {
    const $ = window.jQuery;
    if (!$?.fn?.dataTable?.ext?.search) return;

    $.fn.dataTable.ext.search.push((settings, data, dataIndex, rowData) => {
      if (settings.nTable?.id !== 'leaveCreditAdjustmentsTable') return true;
      const row = rowData || settings.aoData?.[dataIndex]?._aData || {};
      const employee = row.employee || {};
      const branch = document.getElementById('leaveCreditAdjustmentBranchFilter')?.value || '';
      const department = document.getElementById('leaveCreditAdjustmentDepartmentFilter')?.value || '';

      return (!branch || Number(employee.branch_id) === Number(branch))
        && (!department || Number(employee.department_id) === Number(department));
    });
  }

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>'"]/g, character => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'
    }[character]));
  }

  function routeUrl(template, id) {
    return String(template || '').replace('__ADJUSTMENT__', String(id));
  }

  function rowId(id) {
    return `leave-credit-adjustment-${Number(id)}`;
  }

  function signedAmount(value) {
    const text = String(value ?? '0.000');
    return text.startsWith('-') || text === '0.000' ? text : `+${text}`;
  }

  function deltaClass(value) {
    const text = String(value ?? '0.000');
    return text.startsWith('-') ? 'delta-negative' : text === '0.000' ? 'text-muted' : 'delta-positive';
  }

  function alert(title, message, icon) {
    if (window.Swal?.fire) return window.Swal.fire(title, message, icon);
    if (typeof window.swal === 'function') return window.swal(title, message, icon);
    window.alert(message || title);
    return Promise.resolve({ isDismissed: true });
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

  function errorMessages(error) {
    return Object.values(error?.payload?.errors || {}).flat().filter(Boolean).map(String);
  }

  function showError(error, fallback, target) {
    const messages = errorMessages(error);
    const safe = messages.length
      ? messages
      : [error?.status >= 400 && error.status < 500 && error?.payload?.message ? String(error.payload.message) : fallback];
    if (target) {
      target.innerHTML = safe.map(message => `<div>${escapeHtml(message)}</div>`).join('');
      target.classList.remove('d-none');
    }
    return alert(error?.status === 422 ? 'Validation Error' : 'Error', safe.join('<br>'), 'error');
  }

  function adjustmentColumn(adjustment, index, type) {
    const display = type === 'display' || type === undefined;
    if (index === 0) {
      const identity = adjustment.employee?.code || '';
      return display
        ? `<div class="cell-title">${escapeHtml(adjustment.employee?.name)}</div><div class="cell-secondary">${escapeHtml(identity)}</div>`
        : `${adjustment.employee?.name || ''} ${identity}`;
    }
    if (index === 1) {
      const policy = adjustment.policy_name || adjustment.source_label || '';
      return display
        ? `<div class="cell-title">${adjustment.credit_year}</div><div class="cell-secondary">${escapeHtml(adjustment.source_label)} · ${escapeHtml(policy)}</div>`
        : `${adjustment.credit_year} ${adjustment.source_label || ''} ${policy}`;
    }
    if (index === 2) {
      const vl = signedAmount(adjustment.vl_amount);
      const sl = signedAmount(adjustment.sl_amount);
      const sil = signedAmount(adjustment.sil_amount);
      return display
        ? `<div class="cell-title ${deltaClass(adjustment.vl_amount)}">VL: ${escapeHtml(vl)}</div><div class="cell-secondary ${deltaClass(adjustment.sl_amount)}">SL: ${escapeHtml(sl)}</div><div class="cell-secondary ${deltaClass(adjustment.sil_amount)}">SIL: ${escapeHtml(sil)}</div>`
        : `VL ${vl} SL ${sl} SIL ${sil}`;
    }
    if (index === 3) {
      return display
        ? `<div class="cell-title">${escapeHtml(adjustment.effective_date_label || adjustment.effective_date)}</div><div class="cell-secondary text-wrap">${escapeHtml(adjustment.reason)}</div>`
        : `${adjustment.effective_date || ''} ${adjustment.reason || ''}`;
    }
    if (index === 4) {
      const badge = adjustment.status === 'active' ? 'text-bg-success' : adjustment.status === 'reversed' ? 'text-bg-secondary' : 'text-bg-warning';
      const actor = adjustment.created_by_name ? `By ${adjustment.created_by_name}` : 'Actor no longer available';
      const reference = adjustment.reverses_adjustment_id ? `Reverses adjustment #${adjustment.reverses_adjustment_id}` : '';
      return display
        ? `<div><span class="badge ${badge}">${escapeHtml(adjustment.status_label)}</span></div><div class="cell-secondary mt-1">${escapeHtml(adjustment.created_at_label || '')}<br>${escapeHtml(actor)}${reference ? `<br>${escapeHtml(reference)}` : ''}</div>`
        : `${adjustment.status_label || ''} ${adjustment.created_at_label || ''} ${actor} ${reference}`;
    }
    if (index === 5 && display) {
      return adjustment.can_reverse
        ? `<button type="button" class="btn btn-sm btn-outline-danger leave-credit-action-icon reverse-leave-credit-adjustment" data-adjustment-id="${adjustment.id}" title="Reverse adjustment" aria-label="Reverse adjustment"><i class="fas fa-rotate-left" aria-hidden="true"></i><span class="visually-hidden">Reverse adjustment</span></button>`
        : '<span class="text-muted small">No action</span>';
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
      data: adjustments,
      rowId: row => rowId(row.id),
      columns: [0, 1, 2, 3, 4, 5].map(index => ({ data: null, render: (data, type, row) => adjustmentColumn(row, index, type) })),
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
      order: [[3, 'desc'], [4, 'desc']],
      language: {
        emptyTable: 'No leave-credit adjustments have been posted yet.',
        info: 'Showing _START_ to _END_ of _TOTAL_ entries',
        infoEmpty: 'Showing 0 to 0 of 0 entries',
        lengthMenu: '_MENU_ entries per page',
      },
      columnDefs: [{ targets: 5, orderable: false, searchable: false, className: 'text-end' }],
    });
    window.LeaveCreditDataTableViewport?.bind(dataTable);
    window.LeaveCreditDataTableFooter?.bind(dataTable);
    return dataTable;
  }

  function findAdjustment(id) {
    return adjustments.find(adjustment => adjustment.id === Number(id)) || null;
  }

  function upsertAdjustment(adjustment) {
    const normalized = normalizeAdjustment(adjustment);
    const index = adjustments.findIndex(item => item.id === normalized.id);
    if (index === -1) {
      adjustments.push(normalized);
      adjustmentTable?.row.add(normalized).draw(false);
    } else {
      adjustments[index] = normalized;
      const row = adjustmentTable?.row(`#${rowId(normalized.id)}`);
      if (row?.any()) row.data(normalized).draw(false);
    }
  }

  function populateTargets() {
    const select = document.getElementById('adjustmentSnapshot');
    if (!select) return;
    const $ = window.jQuery;
    if ($?.fn?.select2 && $(select).hasClass('select2-hidden-accessible')) {
      $(select).select2('destroy');
    }
    select.innerHTML = '<option value="">Select initialized employee/year...</option>';
    targets
      .slice()
      .sort((left, right) => String(left.employee?.name || '').localeCompare(String(right.employee?.name || '')))
      .forEach(target => {
        const domain = target.is_sil_aware ? 'SIL-aware' : 'Legacy';
        const detail = [target.employee?.name, target.employee?.code, target.credit_year, domain, target.source_label].filter(Boolean).join(' · ');
        const option = new Option(detail, String(target.snapshot_id));
        option.dataset.silAware = target.is_sil_aware ? '1' : '0';
        select.appendChild(option);
      });
    if ($?.fn?.select2) {
      $(select).select2({
        width: '100%',
        dropdownParent: $('#leaveCreditAdjustmentModal'),
        placeholder: 'Search employee/year...',
        allowClear: true,
      });
    }
  }

  function syncSilInput() {
    const select = document.getElementById('adjustmentSnapshot');
    const input = document.getElementById('adjustmentSilAmount');
    const field = document.getElementById('adjustmentSilField');
    const enabled = select?.selectedOptions?.[0]?.dataset?.silAware === '1';
    if (input) {
      input.disabled = !enabled;
      if (!enabled) input.value = '0.000';
    }
    field?.classList.toggle('d-none', !enabled);
  }

  function clearErrors(target) {
    if (!target) return;
    target.innerHTML = '';
    target.classList.add('d-none');
  }

  function invalidateAddPreview() {
    addPreview = null;
    const preview = document.getElementById('leaveCreditAdjustmentPreview');
    const confirm = document.getElementById('confirmLeaveCreditAdjustment');
    preview?.classList.add('d-none');
    if (confirm) { confirm.disabled = true; confirm.classList.add('d-none'); }
  }

  function invalidateReversePreview() {
    reversePreview = null;
    const preview = document.getElementById('leaveCreditAdjustmentReversalPreview');
    const confirm = document.getElementById('confirmLeaveCreditAdjustmentReversal');
    preview?.classList.add('d-none');
    if (confirm) { confirm.disabled = true; confirm.classList.add('d-none'); }
  }

  function resetAddForm() {
    addForm?.reset();
    populateTargets();
    const date = document.getElementById('adjustmentEffectiveDate');
    if (date) date.value = config.today || '';
    const vl = document.getElementById('adjustmentVlAmount');
    const sl = document.getElementById('adjustmentSlAmount');
    const sil = document.getElementById('adjustmentSilAmount');
    if (vl) vl.value = '0.000';
    if (sl) sl.value = '0.000';
    if (sil) sil.value = '0.000';
    syncSilInput();
    clearErrors(document.getElementById('leaveCreditAdjustmentErrors'));
    invalidateAddPreview();
  }

  function balanceRows(preview) {
    return `<div class="row g-3">
      <div class="col-md-6"><h6>Current</h6><dl class="row adjustment-preview-grid mb-0"><dt class="col-6">VL Remaining</dt><dd class="col-6">${escapeHtml(preview.current?.remaining_vl)}</dd><dt class="col-6">SL Remaining</dt><dd class="col-6">${escapeHtml(preview.current?.remaining_sl)}</dd><dt class="col-6">SIL Remaining</dt><dd class="col-6">${escapeHtml(preview.current?.remaining_sil)}</dd><dt class="col-6">VL Available</dt><dd class="col-6">${escapeHtml(preview.current?.available_vl)}</dd><dt class="col-6">SL Available</dt><dd class="col-6">${escapeHtml(preview.current?.available_sl)}</dd><dt class="col-6">SIL Available</dt><dd class="col-6">${escapeHtml(preview.current?.available_sil)}</dd><dt class="col-6">Reserved</dt><dd class="col-6">VL ${escapeHtml(preview.current?.reserved_vl)} · SL ${escapeHtml(preview.current?.reserved_sl)} · SIL ${escapeHtml(preview.current?.reserved_sil)}</dd></dl></div>
      <div class="col-md-6"><h6>Projected</h6><dl class="row adjustment-preview-grid mb-0"><dt class="col-6">VL Remaining</dt><dd class="col-6">${escapeHtml(preview.projected?.remaining_vl)}</dd><dt class="col-6">SL Remaining</dt><dd class="col-6">${escapeHtml(preview.projected?.remaining_sl)}</dd><dt class="col-6">SIL Remaining</dt><dd class="col-6">${escapeHtml(preview.projected?.remaining_sil)}</dd><dt class="col-6">VL Available</dt><dd class="col-6">${escapeHtml(preview.projected?.available_vl)}</dd><dt class="col-6">SL Available</dt><dd class="col-6">${escapeHtml(preview.projected?.available_sl)}</dd><dt class="col-6">SIL Available</dt><dd class="col-6">${escapeHtml(preview.projected?.available_sil)}</dd></dl></div>
    </div>`;
  }

  function previewHtml(preview) {
    const warnings = (preview.warnings || []).map(message => `<div class="alert alert-warning py-2 mb-2">${escapeHtml(message)}</div>`).join('');
    const blockers = Object.values(preview.blockers || {}).map(message => `<div class="alert alert-danger py-2 mb-2">${escapeHtml(message)}</div>`).join('');
    const target = preview.target || {};
    const domain = target.is_sil_aware ? 'SIL-aware' : 'Legacy';
    return `${warnings}${blockers}<div class="small mb-3"><strong>${escapeHtml(target.employee?.name)}</strong> · ${target.credit_year} · ${domain} · ${escapeHtml(target.source_label)} · ${escapeHtml(target.policy_name || '')}<br><span class="text-muted">Effective ${escapeHtml(preview.entered?.effective_date)} · VL ${escapeHtml(signedAmount(preview.entered?.vl_amount))} · SL ${escapeHtml(signedAmount(preview.entered?.sl_amount))} · SIL ${escapeHtml(signedAmount(preview.entered?.sil_amount))}</span></div>${balanceRows(preview)}`;
  }

  function addBody() {
    const body = Object.fromEntries(new FormData(addForm).entries());
    body.sil_amount = body.sil_amount ?? '0.000';
    return body;
  }

  async function prepareAddPreview() {
    clearErrors(document.getElementById('leaveCreditAdjustmentErrors'));
    try {
      const payload = await request(config.routes?.preview, { method: 'POST', body: JSON.stringify(addBody()) });
      addPreview = payload.data;
      const target = document.getElementById('leaveCreditAdjustmentPreview');
      const confirm = document.getElementById('confirmLeaveCreditAdjustment');
      if (target) { target.innerHTML = previewHtml(addPreview); target.classList.remove('d-none'); }
      if (confirm) { confirm.disabled = !addPreview?.can_post; confirm.classList.toggle('d-none', !addPreview?.can_post); }
    } catch (error) {
      invalidateAddPreview();
      await showError(error, 'Unable to prepare the adjustment preview. Please review the form and try again.', document.getElementById('leaveCreditAdjustmentErrors'));
    }
  }

  async function confirmation(title, text, confirmButtonText, danger) {
    const options = { icon: 'warning', title, text, showCancelButton: true, confirmButtonText, cancelButtonText: 'Cancel', confirmButtonColor: danger ? '#dc3545' : undefined };
    if (window.Swal?.fire) return (await window.Swal.fire(options)).isConfirmed === true;
    return window.confirm(`${title}\n\n${text}`);
  }

  async function postAdjustment() {
    if (!addPreview?.can_post || !addPreview.fingerprint) return;
    const deficit = (addPreview.warnings || []).some(message => String(message).includes('negative leave-credit balance'));
    const text = deficit
      ? 'This correction creates a negative leave-credit balance. Finalized consumption remains unchanged. Post this audited deficit?'
      : 'Post this immutable leave-credit delta? The yearly snapshot and initialization values will not change.';
    if (!(await confirmation('Post leave credit adjustment?', text, 'Post Adjustment', deficit))) return;
    try {
      const payload = await request(config.routes?.store, { method: 'POST', body: JSON.stringify({ ...addBody(), fingerprint: addPreview.fingerprint }) });
      if (!payload.data?.adjustment?.id) throw new Error('The server returned an incomplete adjustment.');
      upsertAdjustment(payload.data.adjustment);
      addModal?.hide();
      resetAddForm();
      await alert('Saved', payload.message || 'Leave-credit adjustment posted successfully.', 'success');
    } catch (error) {
      if (error?.status === 409 && error?.payload?.data) {
        addPreview = error.payload.data;
        const preview = document.getElementById('leaveCreditAdjustmentPreview');
        if (preview) { preview.innerHTML = previewHtml(addPreview); preview.classList.remove('d-none'); }
      } else {
        invalidateAddPreview();
      }
      await showError(error, 'Unable to post the leave-credit adjustment. Please review the current preview and try again.', document.getElementById('leaveCreditAdjustmentErrors'));
    }
  }

  function openReversal(adjustment) {
    reversingAdjustment = adjustment;
    reverseForm?.reset();
    clearErrors(document.getElementById('leaveCreditAdjustmentReversalErrors'));
    invalidateReversePreview();
    const original = document.getElementById('leaveCreditAdjustmentOriginal');
    if (original) original.innerHTML = `<div class="alert alert-light border mb-0"><strong>Original adjustment #${adjustment.id}</strong><br>VL ${escapeHtml(signedAmount(adjustment.vl_amount))} · SL ${escapeHtml(signedAmount(adjustment.sl_amount))} · SIL ${escapeHtml(signedAmount(adjustment.sil_amount))}<br>Effective ${escapeHtml(adjustment.effective_date_label || adjustment.effective_date)}<br><span class="text-muted">${escapeHtml(adjustment.reason)}</span></div>`;
    reverseModal?.show();
  }

  async function prepareReversePreview() {
    if (!reversingAdjustment) return;
    clearErrors(document.getElementById('leaveCreditAdjustmentReversalErrors'));
    const reason = document.getElementById('adjustmentReversalReason')?.value || '';
    try {
      const payload = await request(routeUrl(config.routes?.reversalPreview, reversingAdjustment.id), { method: 'POST', body: JSON.stringify({ reason }) });
      reversePreview = payload.data;
      const target = document.getElementById('leaveCreditAdjustmentReversalPreview');
      const confirm = document.getElementById('confirmLeaveCreditAdjustmentReversal');
      if (target) { target.innerHTML = previewHtml(reversePreview); target.classList.remove('d-none'); }
      if (confirm) { confirm.disabled = !reversePreview?.can_post; confirm.classList.toggle('d-none', !reversePreview?.can_post); }
    } catch (error) {
      invalidateReversePreview();
      await showError(error, 'Unable to prepare the reversal preview. Please try again.', document.getElementById('leaveCreditAdjustmentReversalErrors'));
    }
  }

  async function postReversal() {
    if (!reversingAdjustment || !reversePreview?.can_post || !reversePreview.fingerprint) return;
    if (!(await confirmation('Reverse this leave credit adjustment?', 'A new inverse adjustment dated today will be posted. The original ledger row will remain unchanged.', 'Reverse Adjustment', true))) return;
    const reason = document.getElementById('adjustmentReversalReason')?.value || '';
    try {
      const payload = await request(routeUrl(config.routes?.reverse, reversingAdjustment.id), { method: 'POST', body: JSON.stringify({ reason, fingerprint: reversePreview.fingerprint }) });
      if (!payload.data?.original?.id || !payload.data?.reversal?.id) throw new Error('The server returned incomplete reversal data.');
      upsertAdjustment(payload.data.original);
      upsertAdjustment(payload.data.reversal);
      reverseModal?.hide();
      reversingAdjustment = null;
      invalidateReversePreview();
      await alert('Saved', payload.message || 'Leave-credit adjustment reversed successfully.', 'success');
    } catch (error) {
      if (error?.status === 409 && error?.payload?.data) {
        reversePreview = error.payload.data;
        const preview = document.getElementById('leaveCreditAdjustmentReversalPreview');
        if (preview) { preview.innerHTML = previewHtml(reversePreview); preview.classList.remove('d-none'); }
      } else {
        invalidateReversePreview();
      }
      await showError(error, 'Unable to reverse the leave-credit adjustment. Please review the current state and try again.', document.getElementById('leaveCreditAdjustmentReversalErrors'));
    }
  }

  initializeEmployeeFilters();
  registerEmployeeFilters();
  adjustmentTable = initializeDataTable();
  window.LeaveCreditDataTableViewport?.bind(adjustmentTable);
  populateTargets();
  resetAddForm();

  const search = document.getElementById('leaveCreditAdjustmentSearch');
  search?.addEventListener('input', () => adjustmentTable?.search(search.value).draw());
  const $filters = window.jQuery;
  if ($filters) {
    $filters('#leaveCreditAdjustmentBranchFilter, #leaveCreditAdjustmentDepartmentFilter')
      .off('change.leaveCreditFilters')
      .on('change.leaveCreditFilters', () => adjustmentTable?.draw());
  }
  document.getElementById('addLeaveCreditAdjustmentButton')?.addEventListener('click', () => { resetAddForm(); addModal?.show(); });
  document.getElementById('previewLeaveCreditAdjustment')?.addEventListener('click', () => void prepareAddPreview());
  document.getElementById('confirmLeaveCreditAdjustment')?.addEventListener('click', () => void postAdjustment());
  document.getElementById('previewLeaveCreditAdjustmentReversal')?.addEventListener('click', () => void prepareReversePreview());
  document.getElementById('confirmLeaveCreditAdjustmentReversal')?.addEventListener('click', () => void postReversal());
  addForm?.addEventListener('input', invalidateAddPreview);
  addForm?.addEventListener('change', invalidateAddPreview);
  const adjustmentSnapshot = document.getElementById('adjustmentSnapshot');
  if (adjustmentSnapshot) {
    if (window.jQuery) {
      window.jQuery(adjustmentSnapshot).on('change.leaveCreditAdjustment', syncSilInput);
    } else {
      adjustmentSnapshot.addEventListener('change', syncSilInput);
    }
  }
  syncSilInput();
  reverseForm?.addEventListener('input', invalidateReversePreview);
  document.getElementById('leaveCreditAdjustmentsBody')?.addEventListener('click', event => {
    const button = event.target instanceof Element ? event.target.closest('.reverse-leave-credit-adjustment') : null;
    if (button) {
      const adjustment = findAdjustment(button.dataset.adjustmentId);
      if (adjustment?.can_reverse) openReversal(adjustment);
    }
  });
})();
