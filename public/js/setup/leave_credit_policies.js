(function () {
  'use strict';

  const config = window.leaveCreditPolicyConfig || {};
  const form = document.getElementById('leaveCreditPolicyForm');
  const modalElement = document.getElementById('leaveCreditPolicyModal');
  const modal = modalElement && window.bootstrap ? new bootstrap.Modal(modalElement) : null;
  const operationalModalElement = document.getElementById('leaveCreditOperationalSettingsModal');
  const operationalModal = operationalModalElement && window.bootstrap ? new bootstrap.Modal(operationalModalElement) : null;
  const tableElement = document.getElementById('leaveCreditPoliciesTable');
  let editingPolicy = null;
  let operationalPolicy = null;
  let operationalPreview = null;

  const materialRevisionFields = [
    'accrual_method', 'vl_credit_amount', 'sl_credit_amount', 'sil_credit_amount',
    'effectivity_basis', 'effectivity_month', 'annual_proration_method',
    'vl_carryover_mode', 'vl_carryover_limit', 'sl_carryover_mode', 'sl_carryover_limit',
    'sil_carryover_mode', 'sil_carryover_limit',
  ];
  const operationalSettingsFields = [
    'remaining_value_eligible_vl', 'remaining_value_eligible_sl', 'remaining_value_eligible_sil',
    'dtr_leave_credit_conversion_enabled', 'dtr_leave_credit_conversion_eligible_vl',
    'dtr_leave_credit_conversion_eligible_sl', 'dtr_leave_credit_conversion_eligible_sil',
    'monetization_enabled', 'monetization_cutoff_month', 'monetization_payroll_cutoff',
    'monetization_eligible_vl', 'monetization_eligible_sl', 'monetization_eligible_sil',
    'monetization_classification',
  ];
  let policyTable = null;
  let defaultPolicyId = config.defaultPolicyId === null || config.defaultPolicyId === undefined
    ? null
    : Number(config.defaultPolicyId);
  let policies = (Array.isArray(config.policies) ? config.policies : []).map(normalizePolicy);

  const MONTH_NAMES = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];

  function normalizePolicy(policy) {
    const normalized = { ...(policy || {}) };
    normalized.id = Number(normalized.id);
    normalized.is_active = toBoolean(normalized.is_active);
    normalized.is_default = toBoolean(normalized.is_default);
    normalized.monetization_enabled = toBoolean(normalized.monetization_enabled);
    normalized.monetization_eligible_vl = toBoolean(normalized.monetization_eligible_vl);
    normalized.monetization_eligible_sl = toBoolean(normalized.monetization_eligible_sl);
    normalized.monetization_eligible_sil = toBoolean(normalized.monetization_eligible_sil);
    normalized.remaining_value_eligible_vl = normalized.remaining_value_eligible_vl === undefined
      ? true : toBoolean(normalized.remaining_value_eligible_vl);
    normalized.remaining_value_eligible_sl = normalized.remaining_value_eligible_sl === undefined
      ? true : toBoolean(normalized.remaining_value_eligible_sl);
    normalized.remaining_value_eligible_sil = normalized.remaining_value_eligible_sil === undefined
      ? true : toBoolean(normalized.remaining_value_eligible_sil);
    normalized.dtr_leave_credit_conversion_enabled = toBoolean(normalized.dtr_leave_credit_conversion_enabled);
    normalized.dtr_leave_credit_conversion_bucket = normalized.dtr_leave_credit_conversion_bucket || '';
    normalized.dtr_leave_credit_conversion_eligible_vl = normalized.dtr_leave_credit_conversion_eligible_vl === null || normalized.dtr_leave_credit_conversion_eligible_vl === undefined
      ? normalized.dtr_leave_credit_conversion_bucket === 'vl' : toBoolean(normalized.dtr_leave_credit_conversion_eligible_vl);
    normalized.dtr_leave_credit_conversion_eligible_sl = normalized.dtr_leave_credit_conversion_eligible_sl === null || normalized.dtr_leave_credit_conversion_eligible_sl === undefined
      ? normalized.dtr_leave_credit_conversion_bucket === 'sl' : toBoolean(normalized.dtr_leave_credit_conversion_eligible_sl);
    normalized.dtr_leave_credit_conversion_eligible_sil = normalized.dtr_leave_credit_conversion_eligible_sil === null || normalized.dtr_leave_credit_conversion_eligible_sil === undefined
      ? normalized.dtr_leave_credit_conversion_bucket === 'sil' : toBoolean(normalized.dtr_leave_credit_conversion_eligible_sil);
    return normalized;
  }

  function toBoolean(value) {
    return value === true || value === 1 || value === '1' || value === 'true';
  }

  function initializePolicySelect2() {
    const $ = window.jQuery;
    if (!$?.fn?.select2 || !form || !modalElement) return;

    $(form).find('select').each(function () {
      const $select = $(this);
      if ($select.hasClass('select2-hidden-accessible')) return;

      $select.select2({
        width: '100%',
        dropdownParent: $(modalElement),
        minimumResultsForSearch: 6,
      });
    });
  }

  function refreshPolicySelect2() {
    const $ = window.jQuery;
    if (!$?.fn?.select2 || !form) return;
    $(form).find('select.select2-hidden-accessible').trigger('change.select2');
  }

  function csrfToken() {
    return config.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
  }

  function policyUrl(template, id) {
    return String(template || '').replace('__POLICY__', String(id));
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

  function showAlert(title, message, icon) {
    if (typeof window.Swal !== 'undefined' && typeof window.Swal.fire === 'function') {
      return window.Swal.fire(title, message, icon);
    }
    if (typeof window.swal === 'function') {
      return window.swal(title, message, icon);
    }

    window.alert(message || title || 'The request could not be completed.');
    return Promise.resolve({ isDismissed: true });
  }

  function showAlertOptions(options) {
    if (typeof window.Swal !== 'undefined' && typeof window.Swal.fire === 'function') {
      return window.Swal.fire(options);
    }
    if (typeof window.swal === 'function') {
      return window.swal(options);
    }

    return Promise.resolve({ isConfirmed: window.confirm(`${options.title}\n\n${options.text || ''}`) });
  }

  function showSuccess(title, message) {
    return showAlert(title, message, 'success');
  }

  function fieldErrorMessages(error) {
    return Object.values(error?.payload?.errors || {})
      .flat()
      .filter(Boolean)
      .map(message => String(message));
  }

  function safeErrorMessage(error, fallback) {
    const messages = fieldErrorMessages(error);
    if (messages.length) return messages.join('\n');

    if (error?.status >= 400 && error.status < 500 && error?.payload?.message) {
      return String(error.payload.message);
    }

    return fallback;
  }

  function showRequestError(error, title, fallback) {
    const messages = fieldErrorMessages(error);
    return showAlert(title, messages.length ? messages.join('<br>') : safeErrorMessage(error, fallback), 'error');
  }

  function showErrors(error) {
    const target = document.getElementById('leaveCreditPolicyErrors');
    const messages = fieldErrorMessages(error);
    const message = safeErrorMessage(error, 'Unable to save the policy. Please review the form and try again.');
    if (!target) {
      void showRequestError(error, error?.status === 422 ? 'Validation Error' : 'Error', message);
      return;
    }
    target.innerHTML = messages.length
      ? messages.map(message => `<div>${escapeHtml(message)}</div>`).join('')
      : escapeHtml(message);
    target.classList.remove('d-none');
    void showRequestError(error, error?.status === 422 ? 'Validation Error' : 'Error', message);
  }

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>'"]/g, character => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'
    }[character]));
  }

  function setVisibility(element, visible) {
    if (!element) return;
    element.classList.toggle('is-hidden', !visible);
  }

  function formatAmount(value) {
    const amount = Number(value);
    return Number.isFinite(amount) ? amount.toFixed(3) : '0.000';
  }

  function sameValue(left, right) {
    return String(left ?? '') === String(right ?? '');
  }

  function checkedValue(field) {
    return field?.checked ? '1' : '0';
  }

  function hasMaterialRevisionChange(policy, body) {
    if (!policy) return false;
    return materialRevisionFields.some(field => !sameValue(policy?.[field], body?.[field]));
  }

  function hasOperationalSettingsChange(policy, body, policyForm) {
    if (!policy) return false;
    return operationalSettingsFields.some(field => {
      const checkbox = policyForm?.querySelector(`input[type="checkbox"][name="${field}"]`);
      const next = checkbox ? checkedValue(checkbox) : body?.[field];
      const previous = typeof policy?.[field] === 'boolean' ? (policy[field] ? '1' : '0') : policy?.[field];
      return !sameValue(previous, next);
    });
  }

  function carryoverLabel(policy, bucket) {
    const mode = policy[`${bucket}_carryover_mode`];
    if (mode === 'unlimited') return 'Unlimited';
    if (mode === 'capped') return `Capped ${formatAmount(policy[`${bucket}_carryover_limit`])}`;
    return 'Disabled';
  }

  function effectivityLabel(policy) {
    if (policy.effectivity_basis === 'hire_month') {
      return {
        display: '<div class="policy-cell-title">Hire Month</div><div class="policy-cell-secondary">Uses employee entry date</div>',
        text: 'Hire Month Uses employee entry date',
      };
    }

    if (policy.effectivity_basis === 'configured_month') {
      const month = Number(policy.effectivity_month);
      const monthName = MONTH_NAMES[month - 1] || 'Configured Month';
      return {
        display: `<div class="policy-cell-title">Configured Month</div><div class="policy-cell-secondary">${escapeHtml(monthName)}</div>`,
        text: `Configured Month ${monthName}`,
      };
    }

    return {
      display: '<div class="policy-cell-title">Calendar Year</div><div class="policy-cell-secondary">January</div>',
      text: 'Calendar Year January',
    };
  }

  function policyColumn(policy, index, type) {
    const display = type === 'display' || type === undefined;

    if (index === 0) {
      const name = escapeHtml(policy.name || '');
      const description = policy.description
        ? `<div class="policy-cell-secondary">${escapeHtml(policy.description)}</div>`
        : '';
      const text = `${policy.name || ''} ${policy.description || ''}`.trim();
      return display
        ? `<div class="policy-cell-title">${name}</div>${description}`
        : text;
    }

    if (index === 1) {
      const annual = policy.accrual_method === 'annual_upfront';
      const method = annual ? 'Annual Upfront' : 'Monthly';
      const unit = annual ? 'year' : 'month';
      const displayValue = `<div class="policy-cell-title">${method}</div>`
        + `<div class="policy-cell-secondary">VL: ${formatAmount(policy.vl_credit_amount)} / ${unit}<br>SL: ${formatAmount(policy.sl_credit_amount)} / ${unit}<br>SIL: ${formatAmount(policy.sil_credit_amount)} / ${unit}</div>`
        + (annual ? '<span class="badge text-bg-info mt-1">Operational</span>' : '');
      const text = `${method} VL ${formatAmount(policy.vl_credit_amount)} ${unit} SL ${formatAmount(policy.sl_credit_amount)} ${unit} SIL ${formatAmount(policy.sil_credit_amount)} ${unit}`;
      return display ? displayValue : text;
    }

    if (index === 2) {
      const effectivity = effectivityLabel(policy);
      return display ? effectivity.display : effectivity.text;
    }

    if (index === 3) {
      const vl = carryoverLabel(policy, 'vl');
      const sl = carryoverLabel(policy, 'sl');
      const sil = carryoverLabel(policy, 'sil');
      return display
        ? `<div class="policy-cell-secondary">VL: ${escapeHtml(vl)}<br>SL: ${escapeHtml(sl)}<br>SIL: ${escapeHtml(sil)}</div>`
        : `VL ${vl} SL ${sl} SIL ${sil}`;
    }

    if (index === 4) {
      const status = policy.is_active
        ? '<span class="badge text-bg-success">Active</span>'
        : '<span class="badge text-bg-secondary">Inactive</span>';
      const defaultBadge = policy.is_default
        ? '<span class="badge text-bg-primary">Company Default</span>'
        : '';
      const monetization = policy.monetization_enabled
        ? `<span class="badge text-bg-warning">Monetization ${escapeHtml(policy.monetization_classification_label || 'Enabled')}</span>`
        : '<span class="badge text-bg-light text-dark">Monetization Disabled</span>';
      const text = `${policy.is_active ? 'Active' : 'Inactive'} ${policy.is_default ? 'Company Default' : ''} ${policy.monetization_enabled ? 'Monetization Enabled' : 'Monetization Disabled'}`.trim();
      return display
        ? `<div class="policy-status-list">${status}${defaultBadge}${monetization}</div>`
        : text;
    }

    if (index === 5) {
      return display && config.canManage
        ? `<div class="d-flex flex-wrap justify-content-end gap-1"><button type="button" class="btn btn-sm btn-outline-primary leave-credit-action-icon policy-action-icon edit-leave-credit-policy" data-policy-id="${Number(policy.id)}" title="Edit policy" aria-label="Edit policy"><i class="fas fa-edit" aria-hidden="true"></i><span class="visually-hidden">Edit policy</span></button><button type="button" class="btn btn-sm btn-outline-secondary leave-credit-action-icon policy-action-icon apply-leave-credit-operational-settings" data-policy-id="${Number(policy.id)}" title="Apply operational settings" aria-label="Apply operational settings"><i class="fas fa-cogs" aria-hidden="true"></i><span class="visually-hidden">Apply operational settings</span></button><button type="button" class="btn btn-sm btn-outline-danger leave-credit-action-icon policy-action-icon delete-leave-credit-policy" data-policy-id="${Number(policy.id)}" title="Delete policy" aria-label="Delete policy"><i class="fas fa-trash-alt" aria-hidden="true"></i><span class="visually-hidden">Delete policy</span></button></div>`
        : '';
    }

    return '';
  }

  function policyRowId(id) {
    return `leave-credit-policy-${Number(id)}`;
  }

  function initializePolicyDataTable() {
    const $ = window.jQuery;
    if (!$ || !$.fn || typeof $.fn.DataTable !== 'function' || !tableElement) return null;

    if ($.fn.DataTable.isDataTable(tableElement)) {
      const dataTable = $(tableElement).DataTable();
      window.LeaveCreditDataTableFooter?.bind(dataTable);
      return dataTable;
    }

    const dataTable = $(tableElement).DataTable({
      data: policies,
      rowId: row => policyRowId(row.id),
      columns: [0, 1, 2, 3, 4, 5].map(index => ({
        data: null,
        render: (data, type, row) => policyColumn(row, index, type),
      })),
      deferRender: true,
      paging: true,
      searching: true,
      ordering: true,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
      pageLength: 10,
      lengthMenu: [10, 25, 50, 100],
      order: [[0, 'asc']],
      language: {
        emptyTable: 'No leave-credit policies configured yet.',
        info: 'Showing _START_ to _END_ of _TOTAL_ entries',
        infoEmpty: 'Showing 0 to 0 of 0 entries',
        lengthMenu: '_MENU_ entries per page',
        search: 'Search:',
      },
      columnDefs: [
        { targets: 5, orderable: false, searchable: false, className: 'text-end' },
      ],
    });
    window.LeaveCreditDataTableFooter?.bind(dataTable);
    return dataTable;
  }

  function findPolicy(id) {
    return policies.find(policy => Number(policy.id) === Number(id)) || null;
  }

  function updateDefaultSummary(policy) {
    const nameElement = document.getElementById('companyDefaultPolicyName');
    const badgeElement = document.getElementById('companyDefaultPolicyBadge');
    if (nameElement) nameElement.textContent = policy ? policy.name : 'No Default Policy';
    if (badgeElement) {
      badgeElement.textContent = policy
        ? (policy.accrual_method === 'annual_upfront' ? 'Annual Upfront Default' : 'Monthly Default')
        : 'Not configured';
      badgeElement.className = policy ? 'badge text-bg-success' : 'badge text-bg-secondary';
    }
  }

  function syncDefaultSelector() {
    const select = document.getElementById('companyDefaultPolicy');
    if (!select) return;

    select.innerHTML = '';
    select.appendChild(new Option('No Default Policy', ''));
    policies
      .filter(policy => policy.is_active && ['monthly', 'annual_upfront'].includes(policy.accrual_method))
      .sort((left, right) => String(left.name).localeCompare(String(right.name)))
      .forEach(policy => {
        select.appendChild(new Option(policy.name, String(policy.id), false, Number(policy.id) === defaultPolicyId));
      });

    select.value = defaultPolicyId === null ? '' : String(defaultPolicyId);
    if (select.value !== String(defaultPolicyId ?? '')) select.value = '';
    const clearButton = document.getElementById('clearCompanyDefaultButton');
    if (clearButton) clearButton.disabled = defaultPolicyId === null;

    const $ = window.jQuery;
    if ($ && $.fn && typeof $.fn.select2 === 'function') {
      const $select = $(select);
      if (!$select.hasClass('select2-hidden-accessible')) {
        $select.select2({
          width: '100%',
          minimumResultsForSearch: Infinity,
          placeholder: 'Select default policy',
        });
      }
      $select.val(select.value).trigger('change');
    }
  }

  function redrawDefaultBadges() {
    policies.forEach(policy => {
      policy.is_default = defaultPolicyId !== null && Number(policy.id) === defaultPolicyId;
    });

    if (!policyTable) return;
    policyTable.rows().every(function () {
      const rowPolicy = this.data();
      if (!rowPolicy) return;
      rowPolicy.is_default = defaultPolicyId !== null && Number(rowPolicy.id) === defaultPolicyId;
      this.data(rowPolicy);
    });
    policyTable.draw(false);
  }

  function updateDefaultState(nextId) {
    defaultPolicyId = nextId === null || nextId === undefined || nextId === '' ? null : Number(nextId);
    redrawDefaultBadges();
    updateDefaultSummary(findPolicy(defaultPolicyId));
    syncDefaultSelector();
  }

  function upsertPolicy(policy) {
    const normalized = normalizePolicy(policy);
    normalized.is_default = defaultPolicyId !== null
      ? Number(normalized.id) === defaultPolicyId
      : normalized.is_default;
    const existingIndex = policies.findIndex(item => Number(item.id) === Number(normalized.id));

    if (existingIndex === -1) {
      policies.push(normalized);
      policyTable?.row.add(normalized).draw(false);
    } else {
      policies[existingIndex] = normalized;
      const row = policyTable?.row(`#${policyRowId(normalized.id)}`);
      if (row?.any()) row.data(normalized).draw(false);
    }

    syncDefaultSelector();
    updateDefaultSummary(findPolicy(defaultPolicyId));
  }

  function resetPolicyForm() {
    editingPolicy = null;
    form?.reset();
    const id = document.getElementById('leaveCreditPolicyId');
    if (id) id.value = '';
    const title = document.getElementById('leaveCreditPolicyModalTitle');
    if (title) title.textContent = 'New Leave Credit Policy';
    document.getElementById('leaveCreditPolicyEditWarning')?.classList.add('d-none');
    const errors = document.getElementById('leaveCreditPolicyErrors');
    if (errors) {
      errors.classList.add('d-none');
      errors.innerHTML = '';
    }
    syncForm();
    refreshPolicySelect2();
  }

  function bindPolicySearch() {
    const input = document.getElementById('leaveCreditPolicySearch');
    if (!input || !policyTable) return;

    const currentSearch = policyTable.search();
    if (typeof currentSearch === 'string') input.value = currentSearch;
    input.addEventListener('input', () => policyTable.search(input.value).draw());
  }

  function syncForm() {
    if (!form) return;
    const revisionOptions = document.getElementById('leaveCreditPolicyRevisionOptions');
    const revisionScope = form.elements.revision_scope;
    const revisionYear = form.elements.credit_year;
    const revisionReason = form.elements.revision_reason;
    const editing = Boolean(editingPolicy);
    revisionOptions?.classList.toggle('d-none', !editing);
    [revisionScope, revisionYear, revisionReason].forEach(field => { if (field) field.disabled = !editing; });
    if (editing && revisionScope?.value === 'next_year' && revisionYear && !revisionYear.value) {
      revisionYear.value = String(new Date().getFullYear() + 1);
    }
    const accrual = form.elements.accrual_method.value;
    const effectivity = form.elements.effectivity_basis.value;
    const annual = accrual === 'annual_upfront';
    const configured = effectivity === 'configured_month';

    document.getElementById('annualOptions')?.classList.toggle('is-hidden', !annual);
    document.getElementById('annualHelp')?.classList.toggle('d-none', !annual);
    document.getElementById('monthlyHelp')?.classList.toggle('d-none', annual);
    document.getElementById('leaveCreditPolicyProration').disabled = !annual;
    document.getElementById('leaveCreditPolicyProration').required = annual;
    document.getElementById('vlAmountLabel').textContent = annual ? 'Annual VL Grant' : 'Monthly VL Credit';
    document.getElementById('slAmountLabel').textContent = annual ? 'Annual SL Grant' : 'Monthly SL Credit';
    document.getElementById('silAmountLabel').textContent = annual ? 'Annual SIL Grant' : 'Monthly SIL Credit';

    setVisibility(document.getElementById('configuredMonthWrap'), configured);
    document.getElementById('leaveCreditPolicyMonth').disabled = !configured;
    document.getElementById('leaveCreditPolicyMonth').required = configured;
    const effectivityHelp = document.getElementById('effectivityHelp');
    if (effectivityHelp) {
      effectivityHelp.textContent = effectivity === 'hire_month'
        ? 'Uses employee entry date during year initialization.'
        : effectivity === 'configured_month'
          ? 'Credits begin in the selected month.'
          : 'Calendar Year policies begin in January.';
    }

    document.querySelectorAll('.carryover-mode').forEach(select => {
      const capped = select.value === 'capped';
      const target = document.getElementById(select.dataset.limitTarget);
      const wrapper = target?.closest('.carryover-limit-wrap');
      setVisibility(wrapper, capped);
      if (target) {
        target.disabled = !capped;
        target.required = capped;
        if (!capped) target.value = '';
      }
    });

    const monetizationEnabled = document.getElementById('leaveCreditPolicyMonetizationEnabled')?.checked === true;
    const monetizationOptions = document.getElementById('leaveCreditPolicyMonetizationOptions');
    monetizationOptions?.classList.toggle('is-hidden', !monetizationEnabled);
    ['monetization_cutoff_month', 'monetization_payroll_cutoff', 'monetization_classification'].forEach(name => {
      const field = form.elements[name];
      if (field) field.disabled = !monetizationEnabled;
      if (field) field.required = monetizationEnabled;
    });
    form.querySelectorAll('.monetization-eligible').forEach(field => { field.disabled = !monetizationEnabled; });

    const dtrEnabled = document.getElementById('leaveCreditPolicyDtrConversionEnabled')?.checked === true;
    const dtrOptions = document.getElementById('leaveCreditPolicyDtrConversionOptions');
    dtrOptions?.classList.toggle('is-hidden', !dtrEnabled);
    form.querySelectorAll('.dtr-conversion-eligible').forEach(field => { field.disabled = !dtrEnabled; });
  }

  function openEditor(policy) {
    if (!form || !modal) return;
    editingPolicy = policy || null;
    form.reset();
    document.getElementById('leaveCreditPolicyId').value = policy?.id || '';
    document.getElementById('leaveCreditPolicyModalTitle').textContent = policy ? 'Edit Leave Credit Policy' : 'New Leave Credit Policy';
    document.getElementById('leaveCreditPolicyEditWarning').classList.toggle('d-none', !policy);
    form.elements.name.value = policy?.name || '';
    form.elements.description.value = policy?.description || '';
    form.elements.accrual_method.value = policy?.accrual_method || 'monthly';
    form.elements.vl_credit_amount.value = policy?.vl_credit_amount || '0.000';
    form.elements.sl_credit_amount.value = policy?.sl_credit_amount || '0.000';
    form.elements.sil_credit_amount.value = policy?.sil_credit_amount || '0.000';
    form.elements.effectivity_basis.value = policy?.effectivity_basis || 'calendar_year';
    form.elements.effectivity_month.value = policy?.effectivity_month || '';
    form.elements.annual_proration_method.value = policy?.annual_proration_method || '';
    form.elements.vl_carryover_mode.value = policy?.vl_carryover_mode || 'disabled';
    form.elements.vl_carryover_limit.value = policy?.vl_carryover_limit || '';
    form.elements.sl_carryover_mode.value = policy?.sl_carryover_mode || 'disabled';
    form.elements.sl_carryover_limit.value = policy?.sl_carryover_limit || '';
    form.elements.sil_carryover_mode.value = policy?.sil_carryover_mode || 'disabled';
    form.elements.sil_carryover_limit.value = policy?.sil_carryover_limit || '';
    document.getElementById('leaveCreditPolicyMonetizationEnabled').checked = Boolean(policy?.monetization_enabled);
    form.elements.monetization_cutoff_month.value = policy?.monetization_cutoff_month || '';
    form.elements.monetization_payroll_cutoff.value = policy?.monetization_payroll_cutoff || '';
    form.elements.monetization_classification.value = policy?.monetization_classification || '';
    form.querySelector('input[type="checkbox"][name="monetization_eligible_vl"]').checked = Boolean(policy?.monetization_eligible_vl);
    form.querySelector('input[type="checkbox"][name="monetization_eligible_sl"]').checked = Boolean(policy?.monetization_eligible_sl);
    form.querySelector('input[type="checkbox"][name="monetization_eligible_sil"]').checked = Boolean(policy?.monetization_eligible_sil);
    document.getElementById('leaveCreditPolicyValueVl').checked = policy?.remaining_value_eligible_vl !== false;
    document.getElementById('leaveCreditPolicyValueSl').checked = policy?.remaining_value_eligible_sl !== false;
    document.getElementById('leaveCreditPolicyValueSil').checked = policy?.remaining_value_eligible_sil !== false;
    document.getElementById('leaveCreditPolicyDtrConversionEnabled').checked = Boolean(policy?.dtr_leave_credit_conversion_enabled);
    form.querySelector('input[type="checkbox"][name="dtr_leave_credit_conversion_eligible_vl"]').checked = Boolean(policy?.dtr_leave_credit_conversion_eligible_vl);
    form.querySelector('input[type="checkbox"][name="dtr_leave_credit_conversion_eligible_sl"]').checked = Boolean(policy?.dtr_leave_credit_conversion_eligible_sl);
    form.querySelector('input[type="checkbox"][name="dtr_leave_credit_conversion_eligible_sil"]').checked = Boolean(policy?.dtr_leave_credit_conversion_eligible_sil);
    form.elements.is_active.value = policy ? (policy.is_active ? '1' : '0') : '1';
    if (form.elements.revision_scope) form.elements.revision_scope.value = 'current_year';
    if (form.elements.credit_year) form.elements.credit_year.value = String(new Date().getFullYear());
    if (form.elements.revision_reason) form.elements.revision_reason.value = '';
    document.getElementById('leaveCreditPolicyErrors')?.classList.add('d-none');
    syncForm();
    refreshPolicySelect2();
    modal.show();
  }

  function resetOperationalPreview() {
    operationalPreview = null;
    const summary = document.getElementById('leaveCreditOperationalSettingsSummary');
    const locked = document.getElementById('leaveCreditOperationalSettingsLocked');
    const applyButton = document.getElementById('applyLeaveCreditOperationalSettingsButton');
    if (summary) summary.textContent = 'Choose a credit year and preview before applying.';
    if (locked) {
      locked.textContent = '';
      locked.classList.add('d-none');
    }
    if (applyButton) applyButton.disabled = true;
  }

  function openOperationalSettings(policy) {
    if (!operationalModal || !policy) return;
    operationalPolicy = policy;
    document.getElementById('leaveCreditOperationalSettingsPolicyName').textContent = policy.name || '';
    document.getElementById('leaveCreditOperationalSettingsYear').value = String(new Date().getFullYear());
    document.getElementById('leaveCreditOperationalSettingsReason').value = '';
    resetOperationalPreview();
    operationalModal.show();
    void loadOperationalPreview();
  }

  async function loadOperationalPreview() {
    if (!operationalPolicy) return;
    const year = Number(document.getElementById('leaveCreditOperationalSettingsYear')?.value);
    if (!Number.isInteger(year) || year < 2000 || year > 2100) return;
    try {
      const payload = await request(policyUrl(config.routes?.operationalPreview, operationalPolicy.id), {
        method: 'POST',
        body: JSON.stringify({ credit_year: year }),
      });
      operationalPreview = payload.data || null;
      const summary = document.getElementById('leaveCreditOperationalSettingsSummary');
      const locked = document.getElementById('leaveCreditOperationalSettingsLocked');
      const applyButton = document.getElementById('applyLeaveCreditOperationalSettingsButton');
      if (summary) {
        summary.textContent = operationalPreview?.no_op_reason
          || `Eligible snapshots: ${operationalPreview?.eligible_snapshots || 0}. Will update: ${operationalPreview?.will_update || 0}. Locked monetization: ${operationalPreview?.locked_monetization || 0}. Skipped: ${operationalPreview?.skipped || 0}.`;
      }
      const lockedDetails = (operationalPreview?.details || [])
        .filter(detail => detail.monetization_locked || detail.skip_reason)
        .map(detail => detail.skip_reason || detail.monetization_lock_reason || `Snapshot ${detail.snapshot_id}: monetization settings locked.`);
      if (locked && lockedDetails.length) {
        locked.textContent = [...new Set(lockedDetails)].join(' ');
        locked.classList.remove('d-none');
      }
      if (applyButton) applyButton.disabled = (operationalPreview?.will_update || 0) < 1;
    } catch (error) {
      await showRequestError(error, error?.status === 422 ? 'Validation Error' : 'Error', 'Unable to preview operational settings.');
    }
  }

  async function applyOperationalSettings() {
    if (!operationalPolicy || !operationalPreview) return;
    const year = Number(document.getElementById('leaveCreditOperationalSettingsYear')?.value);
    const reason = String(document.getElementById('leaveCreditOperationalSettingsReason')?.value || '').trim();
    if (!reason) {
      await showAlert('Apply Reason Required', 'Enter an Apply Reason before applying operational settings.', 'warning');
      return;
    }
    const confirmation = await showAlertOptions({
      icon: 'warning',
      title: 'Apply operational settings?',
      text: `This will amend eligible initialized snapshots for ${year}. Entitlement and historical transaction facts remain unchanged. Reason: ${reason}`,
      showCancelButton: true,
      confirmButtonText: 'Apply Operational Settings',
      cancelButtonText: 'Cancel',
    });
    if (confirmation.isConfirmed !== true) return;
    try {
      const payload = await request(policyUrl(config.routes?.operationalApply, operationalPolicy.id), {
        method: 'POST',
        body: JSON.stringify({ credit_year: year, reason }),
      });
      operationalPreview = payload.data || operationalPreview;
      operationalModal?.hide();
      await showSuccess('Applied', payload.message || 'Operational settings amendment applied.');
    } catch (error) {
      await showRequestError(error, error?.status === 422 ? 'Validation Error' : 'Error', 'Unable to apply operational settings.');
    }
  }

  async function savePolicy(event) {
    event.preventDefault();
    const body = Object.fromEntries(new FormData(form).entries());
    [
      'monetization_eligible_vl',
      'monetization_eligible_sl',
      'monetization_eligible_sil',
      'dtr_leave_credit_conversion_eligible_vl',
      'dtr_leave_credit_conversion_eligible_sl',
      'dtr_leave_credit_conversion_eligible_sil',
    ].forEach(name => {
      const checkbox = form.querySelector(`input[type="checkbox"][name="${name}"]`);
      body[name] = checkbox?.checked ? 1 : 0;
    });
    delete body.id;
    const wasEditing = Boolean(editingPolicy);
    const materialChange = hasMaterialRevisionChange(editingPolicy, body);
    const operationalChange = hasOperationalSettingsChange(editingPolicy, body, form);
    const url = wasEditing ? policyUrl(config.routes?.update, editingPolicy.id) : config.routes?.store;
    const method = wasEditing ? 'PUT' : 'POST';
    try {
      if (materialChange && !String(body.revision_reason || '').trim()) {
        const reasonField = form.elements.revision_reason;
        reasonField?.focus();
        const validationError = new Error('A reason is required for a material policy revision.');
        validationError.status = 422;
        validationError.payload = { message: validationError.message, errors: { revision_reason: [validationError.message] } };
        throw validationError;
      }
      if (materialChange && config.routes?.revisionPreview) {
        const scope = String(body.revision_scope || 'current_year');
        const year = Number(body.credit_year || new Date().getFullYear());
        const previewPayload = await request(policyUrl(config.routes.revisionPreview, editingPolicy.id), {
          method: 'POST', body: JSON.stringify({ scope, credit_year: year })
        });
        const impact = previewPayload.data || {};
        const confirmation = await showAlertOptions({
          icon: 'warning',
          title: scope === 'current_year' ? 'Apply current-year policy revision?' : 'Schedule next-year policy revision?',
          text: `Affected initialized employees: ${impact.affected || 0}. Historical consumption: ${formatAmount((impact.consumed_units || 0) / 1000)} days. Pending reservations will be repriced; released payroll impacts require correction records.`,
          showCancelButton: true, confirmButtonText: scope === 'current_year' ? 'Reconcile Current Year' : 'Schedule Revision', cancelButtonText: 'Cancel'
        });
        if (confirmation.isConfirmed !== true) return;
      }
      const payload = await request(url, { method, body: JSON.stringify(body) });
      if (!payload.data || payload.data.id === undefined) {
        throw new Error('The server returned an incomplete policy.');
      }
      modal?.hide();
      resetPolicyForm();
      upsertPolicy(payload.data);
      await showSuccess(
        wasEditing ? 'Updated' : 'Saved',
        payload.message || (wasEditing ? 'Policy updated successfully.' : 'Policy created successfully.')
      );
      if (wasEditing && operationalChange) openOperationalSettings(findPolicy(payload.data.id));
    } catch (error) {
      showErrors(error);
    }
  }

  async function saveDefault() {
    const id = document.getElementById('companyDefaultPolicy')?.value;
    if (!id) return clearDefault();
    const policy = findPolicy(id);
    if (!policy) return;
    try {
      const payload = await request(policyUrl(config.routes?.setDefault, id), { method: 'POST', body: '{}' });
      updateDefaultState(payload.data?.default_policy_id ?? id);
      await showSuccess('Saved', payload.message || 'Company default policy updated successfully.');
    } catch (error) {
      await showRequestError(error, error?.status === 422 ? 'Validation Error' : 'Error', 'Unable to update the company default policy. Please try again.');
    }
  }

  async function confirmClearDefault() {
    const text = 'Employees without an override will have no default policy for future leave-credit year initialization.';
    if (typeof window.Swal === 'undefined' || typeof window.Swal.fire !== 'function') {
      return window.confirm('Clear the company default policy?\n\n' + text);
    }

    const result = await showAlertOptions({
      icon: 'warning',
      title: 'Clear company default policy?',
      text,
      showCancelButton: true,
      confirmButtonText: 'Clear Default',
      cancelButtonText: 'Cancel',
    });

    return result.isConfirmed === true;
  }

  async function clearDefault() {
    if (!(await confirmClearDefault())) return;
    try {
      const payload = await request(config.routes?.clearDefault, { method: 'POST', body: '{}' });
      updateDefaultState(payload.data?.default_policy_id ?? null);
      await showSuccess('Saved', payload.message || 'Company default policy cleared successfully.');
    } catch (error) {
      await showRequestError(error, error?.status === 422 ? 'Validation Error' : 'Error', 'Unable to clear the company default policy. Please try again.');
    }
  }

  async function deletePolicy(policy) {
    if (!policy || !config.routes?.destroy) return;

    const confirmation = await showAlertOptions({
      icon: 'warning',
      title: `Delete ${policy.name}?`,
      text: 'This policy can only be deleted when it is not assigned to an employee and is not used by the company default or leave-credit history.',
      showCancelButton: true,
      confirmButtonText: 'Delete Policy',
      cancelButtonText: 'Cancel',
    });
    if (confirmation.isConfirmed !== true) return;

    try {
      const payload = await request(policyUrl(config.routes.destroy, policy.id), {
        method: 'DELETE',
        body: '{}',
      });

      policies = policies.filter(item => Number(item.id) !== Number(policy.id));
      const row = policyTable?.row(`#${policyRowId(policy.id)}`);
      if (row?.any()) row.remove().draw(false);
      if (defaultPolicyId === Number(policy.id)) defaultPolicyId = null;
      syncDefaultSelector();
      updateDefaultSummary(findPolicy(defaultPolicyId));
      await showSuccess('Deleted', payload.message || 'Leave-credit policy deleted successfully.');
    } catch (error) {
      await showRequestError(error, error?.status === 422 ? 'Validation Error' : 'Error', 'Unable to delete the leave-credit policy.');
    }
  }

  initializePolicySelect2();
  policyTable = initializePolicyDataTable();
  updateDefaultSummary(findPolicy(defaultPolicyId));
  syncDefaultSelector();
  bindPolicySearch();

  document.getElementById('newLeaveCreditPolicyButton')?.addEventListener('click', () => openEditor(null));
  document.getElementById('saveCompanyDefaultButton')?.addEventListener('click', saveDefault);
  document.getElementById('clearCompanyDefaultButton')?.addEventListener('click', clearDefault);
  document.getElementById('leaveCreditPoliciesBody')?.addEventListener('click', event => {
    const button = event.target instanceof Element ? event.target.closest('.edit-leave-credit-policy') : null;
    if (button) {
      openEditor(findPolicy(button.dataset.policyId));
      return;
    }
    const applyButton = event.target instanceof Element ? event.target.closest('.apply-leave-credit-operational-settings') : null;
    if (applyButton) {
      openOperationalSettings(findPolicy(applyButton.dataset.policyId));
      return;
    }
    const deleteButton = event.target instanceof Element ? event.target.closest('.delete-leave-credit-policy') : null;
    if (deleteButton) deletePolicy(findPolicy(deleteButton.dataset.policyId));
  });
  document.getElementById('previewLeaveCreditOperationalSettingsButton')?.addEventListener('click', loadOperationalPreview);
  document.getElementById('applyLeaveCreditOperationalSettingsButton')?.addEventListener('click', applyOperationalSettings);
  form?.addEventListener('submit', savePolicy);
  form?.elements.revision_scope?.addEventListener('change', event => {
    const year = form.elements.credit_year;
    if (event.target.value === 'next_year' && year) year.value = String(new Date().getFullYear() + 1);
    syncForm();
  });
  const $ = window.jQuery;
  if ($) {
    // Select2 emits its change events through jQuery, so bind the conditional
    // policy controls through jQuery as well. Native listeners miss these
    // events and leave dependent inputs hidden after a selection.
    $(form?.elements.accrual_method).on('change', syncForm);
    $(form?.elements.effectivity_basis).on('change', syncForm);
    $(form).find('.carryover-mode').on('change', syncForm);
  } else {
    form?.elements.accrual_method?.addEventListener('change', syncForm);
    form?.elements.effectivity_basis?.addEventListener('change', syncForm);
    form?.querySelectorAll('.carryover-mode').forEach(select => select.addEventListener('change', syncForm));
  }
  document.getElementById('leaveCreditPolicyMonetizationEnabled')?.addEventListener('change', syncForm);
  document.getElementById('leaveCreditPolicyDtrConversionEnabled')?.addEventListener('change', syncForm);
})();
