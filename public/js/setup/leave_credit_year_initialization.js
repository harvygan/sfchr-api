(function () {
  'use strict';

  const config = window.leaveCreditYearInitializationConfig || {};
  const tableElement = document.getElementById('leaveCreditYearInitializationTable');
  const modalElement = document.getElementById('leaveCreditYearInitializationModal');
  const modal = modalElement && window.bootstrap ? new bootstrap.Modal(modalElement) : null;
  let rows = Array.isArray(config.rows) ? config.rows.map(normalizeRow) : [];
  let initializationTable = null;
  let currentPreview = null;
  let manualPreviewBusy = false;

  function normalizeRow(row) {
    return { ...(row || {}), employee: { ...(row?.employee || {}), id: Number(row?.employee?.id) }, credit_year: Number(row?.credit_year) };
  }
  function initializeEmployeeFilters() {
    const $ = window.jQuery;
    if (!$?.fn?.select2) return;

    $('#leaveCreditYearInitializationBranchFilter').select2({
      width: '100%',
      placeholder: 'All Branch',
      allowClear: true,
    });
    $('#leaveCreditYearInitializationDepartmentFilter').select2({
      width: '100%',
      placeholder: 'All Department',
      allowClear: true,
    });
  }

  function registerEmployeeFilters() {
    const $ = window.jQuery;
    if (!$?.fn?.dataTable?.ext?.search) return;

    $.fn.dataTable.ext.search.push((settings, data, dataIndex, rowData) => {
      if (settings.nTable?.id !== 'leaveCreditYearInitializationTable') return true;
      const row = rowData || settings.aoData?.[dataIndex]?._aData || {};
      const employee = row.employee || {};
      const branch = document.getElementById('leaveCreditYearInitializationBranchFilter')?.value || '';
      const department = document.getElementById('leaveCreditYearInitializationDepartmentFilter')?.value || '';

      return (!branch || Number(employee.branch_id) === Number(branch))
        && (!department || Number(employee.department_id) === Number(department));
    });
  }
  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>'"]/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[character]));
  }
  function amount(value) { return value === null || value === undefined ? '—' : String(value); }
  function strategyLabel(strategy) { return strategy === 'annual_upfront' ? 'Annual Upfront' : strategy === 'monthly' ? 'Monthly' : String(strategy || ''); }
  function employeeUrl(template, id) { return String(template || '').replace('__EMPLOYEE__', String(id)); }
  function rowId(id) { return `leave-credit-year-initialization-${Number(id)}`; }
  function alert(title, message, icon) {
    if (window.Swal?.fire) return window.Swal.fire(title, message, icon);
    if (typeof window.swal === 'function') return window.swal(title, message, icon);
    window.alert(message || title); return Promise.resolve({ isDismissed: true });
  }
  async function request(url, options) {
    const response = await fetch(url, { headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '' }, ...options });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) { const error = new Error(payload.message || 'The request could not be completed.'); error.payload = payload; error.status = response.status; throw error; }
    return payload;
  }
  function safeError(error, fallback) {
    const validation = Object.values(error?.payload?.errors || {}).flat().filter(Boolean).map(String);
    const message = validation.length ? validation.join('<br>') : (error?.status >= 400 && error.status < 500 ? error?.payload?.message : fallback);
    return alert(error?.status === 422 ? 'Validation Error' : 'Error', message || fallback, 'error');
  }
  function statusBadge(row) {
    const style = row.status === 'ready' ? 'text-bg-success' : row.status === 'initialized' ? 'text-bg-primary' : row.status === 'reset' ? 'text-bg-warning' : 'text-bg-danger';
    return `<span class="badge ${style}">${escapeHtml(row.status_label || row.status)}</span>`;
  }
  function rowColumn(row, index, type) {
    const display = type === 'display' || type === undefined;
    if (index === 0) {
      const identity = [row.employee?.code, row.employee?.dtr_id ? `DTR ${row.employee.dtr_id}` : null].filter(Boolean).join(' · ');
      return display ? `<div class="cell-title">${escapeHtml(row.employee?.name)}</div><div class="cell-secondary">${escapeHtml(identity)}</div>` : `${row.employee?.name || ''} ${identity}`;
    }
    if (index === 1) return display ? `<div class="cell-title">${row.credit_year}</div><div class="cell-secondary">Current year</div>` : row.credit_year;
    if (index === 2) {
      const policy = row.policy?.name || (row.status === 'blocked' && row.blocker_code === 'no_policy' ? 'No Policy Configured' : '—');
      const detail = row.policy ? `${row.resolution_source_label || ''} · ${strategyLabel(row.accrual_method)}${row.resolved_effectivity_month_label ? ` · starts ${row.resolved_effectivity_month_label}` : ''}` : '';
      return display ? `<div class="cell-title">${escapeHtml(policy)}</div><div class="cell-secondary">${escapeHtml(detail)}</div>` : `${policy} ${detail}`;
    }
    if (index === 3) {
      const detail = row.status === 'blocked' ? row.blocker : (row.status === 'initialized' ? `${row.resolution_source_label || ''} authority` : (row.status === 'reset' ? 'Reset; reinitialization required' : 'Preview available'));
      return display ? `<div>${statusBadge(row)}</div><div class="cell-secondary mt-1">${escapeHtml(detail)}</div>` : `${row.status_label || ''} ${detail || ''}`;
    }
    if (index === 4) {
      const silAwareForSummary = row.domain_version === 2 || row.status === 'ready';
      const rateOrGrantForSummary = row.accrual_method === 'annual_upfront'
        ? `Annual Grant VL: ${amount(row.calculated_annual_grant_vl)} / SL: ${amount(row.calculated_annual_grant_sl)}${silAwareForSummary ? ` / SIL: ${amount(row.calculated_annual_grant_sil)}` : ''}`
        : `Monthly Rate VL: ${amount(row.vl_credit_amount)} / SL: ${amount(row.sl_credit_amount)}${silAwareForSummary ? ` / SIL: ${amount(row.sil_credit_amount)}` : ''}`;
      const openingForSummary = `Opening VL: ${amount(row.opening_vl)} / SL: ${amount(row.opening_sl)}${silAwareForSummary ? ` / SIL: ${amount(row.opening_sil)}` : ''}`;
      const carryoverForSummary = `Carryover VL: ${amount(row.carryover_vl)} / SL: ${amount(row.carryover_sl)}${silAwareForSummary ? ` / SIL: ${amount(row.carryover_sil)}` : ''}`;
      const currentForSummary = row.status === 'initialized'
        ? `Current Remaining VL: ${amount(row.current_remaining_vl)} / SL: ${amount(row.current_remaining_sl)}${silAwareForSummary ? ` / SIL: ${amount(row.current_remaining_sil)}` : ''}`
        : '';
      if (display) {
        return `<div class="cell-title">${escapeHtml(rateOrGrantForSummary)}</div><div class="cell-secondary">${escapeHtml(openingForSummary)}<br>${escapeHtml(carryoverForSummary)}${currentForSummary ? `<br>${escapeHtml(currentForSummary)}` : ''}</div>`;
      }
      return `${rateOrGrantForSummary} ${openingForSummary} ${carryoverForSummary} ${currentForSummary}`;
    }
    if (index === 4) {
      const values = `VL: ${amount(row.opening_vl)} · SL: ${amount(row.opening_sl)}${row.domain_version === 2 || row.status === 'ready' ? ` · SIL: ${amount(row.opening_sil)}` : ''}`;
      const carryover = row.status === 'ready' ? `Carryover VL ${amount(row.carryover_vl)} · SL ${amount(row.carryover_sl)} · SIL ${amount(row.carryover_sil)}` : '';
      return display ? `<div class="cell-title">${escapeHtml(values)}</div><div class="cell-secondary">${escapeHtml(carryover)}</div>` : `${values} ${carryover}`;
    }
    if (index === 5 && display) {
      if (row.status === 'initialized') {
        return row.reset_eligible && row.reset_fingerprint
          ? `<button type="button" class="btn btn-sm btn-outline-danger leave-credit-action-icon reset-year-initialization" data-employee-id="${row.employee.id}" title="Reset initialization" aria-label="Reset initialization"><i class="fas fa-rotate-left" aria-hidden="true"></i><span class="visually-hidden">Reset initialization</span></button>`
          : '<span class="text-muted small">No action</span>';
      }
      if (row.status === 'reset') {
        return row.reinitialize_eligible && row.reinitialize_fingerprint
          ? `<button type="button" class="btn btn-sm btn-outline-success leave-credit-action-icon reinitialize-year-initialization" data-employee-id="${row.employee.id}" title="Reinitialize leave credits" aria-label="Reinitialize leave credits"><i class="fas fa-rotate-right" aria-hidden="true"></i><span class="visually-hidden">Reinitialize leave credits</span></button>`
          : '<span class="text-muted small">No action</span>';
      }
      return `<button type="button" class="btn btn-sm ${row.status === 'ready' ? 'btn-outline-primary' : 'btn-outline-secondary'} leave-credit-action-icon preview-year-initialization" data-employee-id="${row.employee.id}" title="Preview initialization" aria-label="Preview initialization"><i class="fas fa-eye" aria-hidden="true"></i><span class="visually-hidden">Preview initialization</span></button>`;
    }
    return '';
  }
  function syncModalActions() {
    const confirm = document.getElementById('confirmLeaveCreditYearInitialization');
    const reset = document.getElementById('resetLeaveCreditYearInitialization');
    if (!confirm || !reset) return;
    const canInitialize = currentPreview?.status === 'ready';
    const canReset = currentPreview?.status === 'initialized' && currentPreview?.reset_eligible === true && !!currentPreview?.reset_fingerprint;
    const reinitialize = document.getElementById('reinitializeLeaveCreditYearInitialization');
    const canReinitialize = currentPreview?.status === 'reset' && currentPreview?.reinitialize_eligible === true && !!currentPreview?.reinitialize_fingerprint;
    confirm.disabled = !canInitialize;
    confirm.classList.toggle('d-none', !canInitialize);
    reset.disabled = !canReset;
    reset.classList.toggle('d-none', !canReset);
    if (reinitialize) {
      reinitialize.disabled = !canReinitialize;
      reinitialize.classList.toggle('d-none', !canReinitialize);
    }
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
      data: rows, rowId: row => rowId(row.employee.id),
      columns: [0, 1, 2, 3, 4, 5].map(index => ({ data: null, render: (data, type, row) => rowColumn(row, index, type) })),
      deferRender: true, paging: true, searching: true, ordering: true, lengthChange: true, autoWidth: false, responsive: false,
      layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
      pageLength: 10, lengthMenu: [10, 25, 50, 100], order: [[0, 'asc']],
      language: { emptyTable: 'No active employees are available for year initialization.', info: 'Showing _START_ to _END_ of _TOTAL_ entries', infoEmpty: 'Showing 0 to 0 of 0 entries', lengthMenu: '_MENU_ entries per page' },
      columnDefs: [{ targets: 5, orderable: false, searchable: false, className: 'text-end' }],
    });
    window.LeaveCreditDataTableFooter?.bind(dataTable);
    return dataTable;
  }
  function previewHtml(row) {
    const policy = row.policy?.name || 'No Policy Configured';
    const hasCurrentAuthority = row.authority_revision_id !== undefined && row.authority_revision_id !== null;
    const silAware = Number(row.domain_version) === 2 || row.status === 'ready';
    const domain = row.domain_label || (silAware ? 'SIL-aware' : 'Legacy');
    const dash = '—';
    const detail = (label, value) => `<div class="preview-detail"><dt class="preview-eyebrow mb-1">${escapeHtml(label)}</dt><dd class="preview-detail-value mb-0">${value}</dd></div>`;
    const textDetail = (label, value) => detail(label, escapeHtml(value ?? dash));
    const amountDetail = (label, value) => detail(label, escapeHtml(amount(value)));
    const panel = (icon, title, entries) => `<section class="preview-panel"><div class="preview-panel-heading"><span class="preview-section-icon" aria-hidden="true"><i class="fas ${icon}"></i></span><span>${escapeHtml(title)}</span></div><dl class="preview-detail-list">${entries.join('')}</dl></section>`;
    const blocker = row.blocker ? `<div class="alert alert-danger mb-3"><i class="fas fa-circle-exclamation me-2" aria-hidden="true"></i>${escapeHtml(row.blocker)}</div>` : '';
    const recoveryNotice = row.recovery_mode === 'partial_state'
      ? `<div class="alert alert-warning mb-3"><i class="fas fa-triangle-exclamation me-2" aria-hidden="true"></i>${escapeHtml(row.recovery_message || 'This legacy leave-credit row will be completed under the current policy and existing leave consumption will be reconciled.')}</div>`
      : '';
    const identity = [row.employee?.code, row.employee?.dtr_id ? `DTR ${row.employee.dtr_id}` : null].filter(Boolean).join(' · ');
    const policyItems = [
      ...(hasCurrentAuthority ? [
        textDetail('State', row.authority_state || row.status_label || dash),
        textDetail('Policy Revision', row.policy_revision_id ? `#${row.policy_revision_id} · revision ${row.policy_revision ?? dash}` : dash),
        textDetail('Authority Revision', row.authority_revision_id ? `#${row.authority_revision_id} · revision ${row.authority_revision ?? dash}` : dash),
      ] : []),
      textDetail('Domain', domain),
      textDetail('Resolution', row.resolution_source_label || dash),
      textDetail(hasCurrentAuthority ? 'Current Policy' : 'Policy', policy),
      textDetail('Accrual Strategy', row.accrual_method ? strategyLabel(row.accrual_method) : dash),
      textDetail('Effectivity', `${row.effectivity_label || dash}${row.resolved_effectivity_month_label ? ` · ${row.resolved_effectivity_month_label}` : ''}`),
    ];
    const period = row.accrual_method === 'annual_upfront' ? 'year' : 'month';
    const creditItems = [detail(hasCurrentAuthority ? 'Current Authority Credits' : 'Configured Credits', `VL ${escapeHtml(amount(row.vl_credit_amount))} · SL ${escapeHtml(amount(row.sl_credit_amount))}${silAware ? ` · SIL ${escapeHtml(amount(row.sil_credit_amount))}` : ''} / ${period}`)];
    if (row.accrual_method === 'annual_upfront') {
      creditItems.push(detail(hasCurrentAuthority ? 'Current Annual Grant' : 'Calculated Annual Grant', `VL ${escapeHtml(amount(row.calculated_annual_grant_vl))} · SL ${escapeHtml(amount(row.calculated_annual_grant_sl))}${silAware ? ` · SIL ${escapeHtml(amount(row.calculated_annual_grant_sil))}` : ''}${row.annual_proration_method ? ` · ${escapeHtml(row.annual_proration_method)}` : ''}`));
    }
    const balanceItems = [
      detail('Prior-year Remaining', `VL ${escapeHtml(amount(row.prior_remaining_vl))} · SL ${escapeHtml(amount(row.prior_remaining_sl))}`),
      detail('Prior Reservations', `VL ${escapeHtml(amount(row.prior_reserved_vl))} · SL ${escapeHtml(amount(row.prior_reserved_sl))}`),
    ];
    if (silAware) balanceItems.push(amountDetail('Prior SIL Remaining', row.prior_remaining_sil));
    balanceItems.push(
      detail('Carryover', `VL ${escapeHtml(amount(row.carryover_vl))} · SL ${escapeHtml(amount(row.carryover_sl))}${silAware ? ` · SIL ${escapeHtml(amount(row.carryover_sil))}` : ''}`),
      detail('Opening Balance', `VL ${escapeHtml(amount(row.opening_vl))} · SL ${escapeHtml(amount(row.opening_sl))}${silAware ? ` · SIL ${escapeHtml(amount(row.opening_sil))}` : ''}`),
    );
    const panels = [
      panel('fa-sliders-h', 'Policy and Effectivity', policyItems),
      panel(row.accrual_method === 'annual_upfront' ? 'fa-calendar-check' : 'fa-calendar-alt', hasCurrentAuthority ? 'Current Authority Credits' : 'Credit Configuration', creditItems),
      panel('fa-scale-balanced', 'Prior-year Balances', balanceItems),
    ];
    if (row.status === 'initialized' || row.status === 'reset') {
      const currentItems = [
        ...(hasCurrentAuthority ? [
          detail('Current Entitlement', `VL ${escapeHtml(amount(row.current_entitlement_vl))} · SL ${escapeHtml(amount(row.current_entitlement_sl))}${silAware ? ` · SIL ${escapeHtml(amount(row.current_entitlement_sil))}` : ''} · Total ${escapeHtml(amount(row.current_entitlement_total))}`),
          detail('Current Source Entitlement', `VL ${escapeHtml(amount(row.current_authority_credits?.entitlement_vl))} · SL ${escapeHtml(amount(row.current_authority_credits?.entitlement_sl))}${silAware ? ` · SIL ${escapeHtml(amount(row.current_authority_credits?.entitlement_sil))}` : ''} · Total ${escapeHtml(amount(row.current_authority_credits?.entitlement_total))}`),
        ] : []),
        detail('Current Remaining', `VL ${escapeHtml(amount(row.current_remaining_vl))} · SL ${escapeHtml(amount(row.current_remaining_sl))}${silAware ? ` · SIL ${escapeHtml(amount(row.current_remaining_sil))}` : ''}`),
        detail('Current Available', `VL ${escapeHtml(amount(row.current_available_vl))} · SL ${escapeHtml(amount(row.current_available_sl))}${silAware ? ` · SIL ${escapeHtml(amount(row.current_available_sil))}` : ''}`),
      ];
      if (row.consumed_total !== undefined) currentItems.push(detail('Authority Reconciliation', `Consumed ${escapeHtml(amount(row.consumed_total))} · Funded ${escapeHtml(amount(row.funded_total))} · Unpaid ${escapeHtml(amount(row.unpaid_total))} · Reserved ${escapeHtml(amount(row.reserved_total))}`));
      if (row.current_remaining_leave_value !== null && row.current_remaining_leave_value !== undefined) currentItems.push(amountDetail('Remaining Leave Value', row.current_remaining_leave_value));
      panels.push(panel('fa-chart-pie', hasCurrentAuthority ? 'Current Authority Balance' : 'Current-year Balance', currentItems));
    }
    if (row.status === 'initialized' && row.reset_preview) {
      const impact = row.reset_preview;
      const resetItems = [
        amountDetail('Projected Entitlement', impact.entitlement),
        amountDetail('Consumed Preserved as Unfunded', impact.consumed),
        amountDetail('Projected Funded', impact.funded),
        amountDetail('Projected Unfunded', impact.unfunded),
        amountDetail('Projected Reserved', impact.reserved),
        amountDetail('Projected Available', impact.available),
        textDetail('Payroll Impact', impact.released_payroll_impact ? 'Released-payroll correction required' : 'None identified'),
      ];
      panels.push(panel('fa-rotate-right', impact.title || 'Projected Reset Result', resetItems));
    }
    if (row.status === 'reset' && row.reinitialize_preview) {
      const impact = row.reinitialize_preview;
      const reinitializeItems = [
        textDetail('Current Reset State', `${impact.authority_state || 'reset'} · revision ${impact.authority_revision ?? dash}`),
        textDetail('Policy Being Used', impact.policy_name || (impact.policy_id ? `Policy #${impact.policy_id}` : dash)),
        textDetail('Policy Revision', impact.policy_revision_id ? `#${impact.policy_revision_id} · ${impact.policy_revision_hash || dash}` : (impact.policy_revision_hash || dash)),
        amountDetail('Projected Entitlement', impact.entitlement),
        amountDetail('Historical Consumed', impact.consumed),
        amountDetail('Projected Funded', impact.funded),
        amountDetail('Projected Unfunded', impact.unfunded),
        amountDetail('Projected Available', impact.available),
        amountDetail('DTR Impact', impact.dtr_impact),
        amountDetail('Reservation Impact', impact.reservation_impact),
        textDetail('Payroll Impact', impact.released_payroll_impact ? 'Released-payroll correction required' : (Array.isArray(impact.payroll_impact) && impact.payroll_impact.length ? 'Payroll impact recorded' : 'None identified')),
      ];
      panels.push(panel('fa-rotate-right', impact.title || 'Reinitialize Impact Preview', reinitializeItems));
    }
    const additionalItems = [];
    if (silAware && row.monetization_enabled) {
      const eligible = ['VL', 'SL', 'SIL'].filter(bucket => row['monetization_eligible_' + bucket.toLowerCase()]).join(', ') || 'None';
      additionalItems.push(textDetail('Leave Monetization', `Enabled · cutoff ${[row.monetization_cutoff_month, row.monetization_cutoff_day].filter(Boolean).join('/') || dash} · eligible ${eligible} · ${row.monetization_classification_label || 'Configured classification'}`));
    }
    if (row.status === 'initialized' && row.dtr_leave_credit_conversion_enabled) {
      additionalItems.push(textDetail('DTR Leave Credit Conversion', `Enabled · ${String(row.dtr_leave_credit_conversion_bucket || '').toUpperCase()}`));
    }
    if (additionalItems.length) panels.push(panel('fa-gear', 'Additional Settings', additionalItems));
    const manualOpening = row.status === 'ready'
      ? `<section class="manual-opening-panel">
          <div class="manual-opening-heading"><span class="preview-section-icon" aria-hidden="true"><i class="fas fa-pen-to-square"></i></span><span>Manual Opening</span></div>
          <div class="small text-muted mb-2">Opening is the balance brought into the credit year before current-year accrual or Annual Upfront grant. It equals Carryover / Brought Forward plus Manual Opening. Monthly accrual and Annual Upfront grant remain separate.</div>
          <div class="row g-2">
            <div class="col-md-3"><label class="form-label" for="manualOpeningVl">VL</label><input id="manualOpeningVl" class="form-control form-control-sm" inputmode="decimal" value="${escapeHtml(row.manual_opening_vl || '0.000')}"></div>
            <div class="col-md-3"><label class="form-label" for="manualOpeningSl">SL</label><input id="manualOpeningSl" class="form-control form-control-sm" inputmode="decimal" value="${escapeHtml(row.manual_opening_sl || '0.000')}"></div>
            <div class="col-md-3"><label class="form-label" for="manualOpeningSil">SIL</label><input id="manualOpeningSil" class="form-control form-control-sm" inputmode="decimal" value="${escapeHtml(silAware ? (row.manual_opening_sil || '0.000') : '0.000')}" ${silAware ? '' : 'disabled'}></div>
            <div class="col-md-3"><label class="form-label" for="manualOpeningReason">Reason <span class="text-muted">(Optional)</span></label><textarea id="manualOpeningReason" class="form-control form-control-sm" rows="1" maxlength="1000">${escapeHtml(row.manual_opening_reason || '')}</textarea></div>
          </div>
        </section>`
      : '';
    return `${blocker}${recoveryNotice}<section class="preview-summary">
      <div class="preview-summary-employee"><span class="preview-summary-avatar" aria-hidden="true"><i class="fas fa-user"></i></span><div class="min-w-0"><div class="preview-eyebrow">Employee</div><div class="preview-summary-name">${escapeHtml(row.employee?.name || dash)}</div><div class="preview-summary-meta">${escapeHtml(identity || 'Employee details')}</div></div></div>
      <div class="preview-summary-year"><div><span class="preview-eyebrow">Credit Year</span><strong>${escapeHtml(row.credit_year)}</strong></div>${statusBadge(row)}</div>
    </section><div class="preview-panels">${panels.join('')}</div>${manualOpening}`;
  }
  function manualOpeningPayload() {
    return {
      manual_opening_vl: document.getElementById('manualOpeningVl')?.value ?? '',
      manual_opening_sl: document.getElementById('manualOpeningSl')?.value ?? '',
      manual_opening_sil: document.getElementById('manualOpeningSil')?.value ?? '',
      manual_opening_reason: document.getElementById('manualOpeningReason')?.value ?? ''
    };
  }
  async function refreshManualPreview() {
    if (!currentPreview || currentPreview.status !== 'ready' || manualPreviewBusy) return true;
    manualPreviewBusy = true;
    try {
      const payload = await request(employeeUrl(config.routes?.previewInput, currentPreview.employee.id), {
        method: 'POST',
        body: JSON.stringify(manualOpeningPayload())
      });
      currentPreview = normalizeRow(payload.data);
      upsertRow(currentPreview);
      document.getElementById('leaveCreditYearInitializationPreview').innerHTML = previewHtml(currentPreview);
      syncModalActions();
      return true;
    } catch (error) {
      await safeError(error, 'Unable to refresh the manual opening preview.');
      return false;
    } finally {
      manualPreviewBusy = false;
    }
  }
  function upsertRow(row) {
    const employeeId = Number(row?.employee?.id);
    const index = rows.findIndex(item => Number(item.employee.id) === employeeId);
    const normalized = normalizeRow({
      ...(row || {}),
      employee: {
        ...(index === -1 ? {} : rows[index].employee),
        ...(row?.employee || {}),
      },
    });
    if (index === -1) { rows.push(normalized); initializationTable.row.add(normalized).draw(false); }
    else { rows[index] = normalized; const dataRow = initializationTable.row(`#${rowId(normalized.employee.id)}`); if (dataRow.any()) dataRow.data(normalized).draw(false); }
  }
  async function openPreview(employeeId) {
    try {
      const payload = await request(employeeUrl(config.routes?.preview, employeeId), { method: 'GET' });
      currentPreview = normalizeRow(payload.data);
      upsertRow(currentPreview);
      document.getElementById('leaveCreditYearInitializationPreview').innerHTML = previewHtml(currentPreview);
      syncModalActions();
      modal?.show();
    } catch (error) { await safeError(error, 'Unable to load the initialization preview. Please try again.'); }
  }
  function hideDetailsModal() {
    if (!modal || !modalElement || !modalElement.classList.contains('show')) return Promise.resolve();
    return new Promise(resolve => {
      modalElement.addEventListener('hidden.bs.modal', resolve, { once: true });
      modal.hide();
    });
  }
  function reopenDetailsModal() { modal?.show(); }
  async function confirmReset() {
    if (!currentPreview || currentPreview.status !== 'initialized' || !currentPreview.reset_eligible) return;
    const options = {
      icon: 'warning',
      title: `Reset leave credits for ${currentPreview.credit_year}?`,
      text: 'This creates a non-destructive Reset authority revision. Historical leave and DTR facts remain visible; a later reinitialization will reconcile them under the current policy.',
      input: 'textarea',
      inputLabel: 'Reason',
      inputPlaceholder: 'Enter the administrative correction reason',
      inputAttributes: { maxlength: '1000', 'aria-label': 'Reset reason' },
      inputValidator: value => value?.trim() ? undefined : 'A reason is required.',
      showCancelButton: true,
      confirmButtonText: 'Reset Initialization',
      cancelButtonText: 'Cancel'
    };
    await hideDetailsModal();
    const result = window.Swal?.fire
      ? await window.Swal.fire(options)
      : { isConfirmed: window.confirm(`${options.title}\n\n${options.text}`), value: window.prompt('Reason') };
    if (!result.isConfirmed) { reopenDetailsModal(); return; }
    const reason = String(result.value || '').trim();
    if (!reason) { reopenDetailsModal(); return; }
    try {
      const payload = await request(employeeUrl(config.routes?.reset, currentPreview.employee.id), {
        method: 'POST',
        body: JSON.stringify({ fingerprint: currentPreview.reset_fingerprint, reason })
      });
      currentPreview = normalizeRow(payload.data);
      upsertRow(currentPreview);
      await alert('Saved', payload.message || 'Leave-credit year reset successfully.', 'success');
    } catch (error) {
      if (error.status === 409 && error.payload?.data) {
        currentPreview = normalizeRow(error.payload.data);
        upsertRow(currentPreview);
        document.getElementById('leaveCreditYearInitializationPreview').innerHTML = previewHtml(currentPreview);
        syncModalActions();
      }
      await safeError(error, 'Unable to reset the leave-credit year. Please review the current status and try again.');
      reopenDetailsModal();
    }
  }
  async function confirmReinitialize() {
    if (!currentPreview || currentPreview.status !== 'reset' || !currentPreview.reinitialize_eligible) return;
    const options = {
      icon: 'warning',
      title: `Reinitialize leave credits for ${currentPreview.credit_year}?`,
      text: 'This creates a new authority revision under the current applicable policy and reconciles historical usage. Prior manual adjustments stay inactive until a new adjustment is posted.',
      input: 'textarea', inputLabel: 'Reason', inputPlaceholder: 'Enter the administrative reinitialization reason',
      inputAttributes: { maxlength: '1000', 'aria-label': 'Reinitialization reason' },
      inputValidator: value => value?.trim() ? undefined : 'A reason is required.',
      showCancelButton: true, confirmButtonText: 'Reinitialize', cancelButtonText: 'Cancel'
    };
    await hideDetailsModal();
    const result = window.Swal?.fire
      ? await window.Swal.fire(options)
      : { isConfirmed: window.confirm(`${options.title}\n\n${options.text}`), value: window.prompt('Reason') };
    if (!result.isConfirmed) { reopenDetailsModal(); return; }
    const reason = String(result.value || '').trim();
    if (!reason) { reopenDetailsModal(); return; }
    try {
      const payload = await request(employeeUrl(config.routes?.reinitialize, currentPreview.employee.id), {
        method: 'POST', body: JSON.stringify({ fingerprint: currentPreview.reinitialize_fingerprint, reason })
      });
      currentPreview = normalizeRow(payload.data); upsertRow(currentPreview); modal?.hide();
      await alert('Saved', payload.message || 'Leave-credit year reinitialized successfully.', 'success');
    } catch (error) {
      if (error.status === 409 && error.payload?.data) {
        currentPreview = normalizeRow(error.payload.data); upsertRow(currentPreview);
        document.getElementById('leaveCreditYearInitializationPreview').innerHTML = previewHtml(currentPreview);
        syncModalActions();
      }
      await safeError(error, 'Unable to reinitialize the leave-credit year. Please review the current status and try again.');
      reopenDetailsModal();
    }
  }
  async function confirmInitialization() {
    if (!currentPreview || currentPreview.status !== 'ready') return;
    if (!await refreshManualPreview()) return;
    const recoveringPartial = currentPreview.recovery_mode === 'partial_state';
    const options = {
      icon: 'warning',
      title: `${recoveringPartial ? 'Complete' : 'Initialize'} leave credits for ${currentPreview.credit_year}?`,
      text: recoveringPartial
        ? 'The existing legacy credit row will be completed under the current applicable policy. Existing leave consumption will be preserved and reconciled against that policy.'
        : "This creates the employee's immutable leave-credit year snapshot. Later policy changes will not alter this initialized year.",
      showCancelButton: true,
      confirmButtonText: recoveringPartial ? 'Complete Initialization' : 'Initialize',
      cancelButtonText: 'Cancel'
    };
    const confirmed = window.Swal?.fire ? (await window.Swal.fire(options)).isConfirmed === true : window.confirm(`${options.title}\n\n${options.text}`);
    if (!confirmed) return;
    try {
      const payload = await request(employeeUrl(config.routes?.initialize, currentPreview.employee.id), { method: 'POST', body: JSON.stringify({ fingerprint: currentPreview.fingerprint, ...manualOpeningPayload() }) });
      currentPreview = normalizeRow(payload.data); upsertRow(currentPreview); modal?.hide();
      await alert('Saved', payload.message || 'Leave-credit year initialized successfully.', 'success');
    } catch (error) {
      if (error.status === 409 && error.payload?.data) {
        currentPreview = normalizeRow(error.payload.data); upsertRow(currentPreview);
        document.getElementById('leaveCreditYearInitializationPreview').innerHTML = previewHtml(currentPreview);
        syncModalActions();
      }
      await safeError(error, 'Unable to initialize the leave-credit year. Please try again.');
    }
  }

  initializeEmployeeFilters();
  registerEmployeeFilters();
  initializationTable = initializeDataTable();
  const search = document.getElementById('leaveCreditYearInitializationSearch');
  search?.addEventListener('input', () => initializationTable?.search(search.value).draw());
  const $filters = window.jQuery;
  if ($filters) {
    $filters('#leaveCreditYearInitializationBranchFilter, #leaveCreditYearInitializationDepartmentFilter')
      .off('change.leaveCreditFilters')
      .on('change.leaveCreditFilters', () => initializationTable?.draw());
  }
  document.getElementById('leaveCreditYearInitializationBody')?.addEventListener('click', event => {
    const target = event.target instanceof Element ? event.target : null;
    const previewButton = target?.closest('.preview-year-initialization');
    const resetButton = target?.closest('.reset-year-initialization');
    const reinitializeButton = target?.closest('.reinitialize-year-initialization');
    if (previewButton) void openPreview(previewButton.dataset.employeeId);
    if (resetButton) void openPreview(resetButton.dataset.employeeId);
    if (reinitializeButton) void openPreview(reinitializeButton.dataset.employeeId);
  });
  document.getElementById('confirmLeaveCreditYearInitialization')?.addEventListener('click', confirmInitialization);
  document.getElementById('resetLeaveCreditYearInitialization')?.addEventListener('click', confirmReset);
  document.getElementById('reinitializeLeaveCreditYearInitialization')?.addEventListener('click', confirmReinitialize);
  document.getElementById('leaveCreditYearInitializationPreview')?.addEventListener('change', event => {
    if (event.target?.matches?.('#manualOpeningVl, #manualOpeningSl, #manualOpeningSil, #manualOpeningReason')) {
      void refreshManualPreview();
    }
  });
})();
