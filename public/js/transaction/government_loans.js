(() => {
  const cfg = window.governmentLoanAdminConfig;
  if (!cfg) return;

  const form = document.querySelector('#governmentLoanTermsForm');
  const tableElement = document.querySelector('#governmentLoanAdminTable');
  const table = $('#governmentLoanAdminTable').DataTable({
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    autoWidth: false,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    language: { emptyTable: 'No Government Loan applications found for the selected filters.' },
    columnDefs: [{ targets: [0, 7], orderable: false, searchable: false }, { targets: [4, 7], className: 'text-end' }],
  });
  const pageError = document.querySelector('#governmentLoanAdminError');
  const termsError = document.querySelector('#governmentLoanTermsError');
  const requestSummary = document.querySelector('#governmentLoanRequestSummary');
  const detailBody = document.querySelector('#governmentLoanAdminDetailBody');
  const scheduleBody = document.querySelector('#governmentLoanScheduleBody');
  const status = document.querySelector('#governmentLoanStatus');
  const agencyStatus = document.querySelector('#governmentLoanAgencyStatus');
  const tableSearch = document.querySelector('#governmentLoanAdminSearch');
  const mode = form.elements.calculator_mode;
  const coverage = form.elements.coverage_type;
  const monthlyGroup = document.querySelector('#governmentLoanMonthlyGroup');
  const termGroup = document.querySelector('#governmentLoanTermGroup');
  const monthly = form.elements.official_monthly_amortization;
  const term = form.elements.term_months;
  const interestCollapse = document.querySelector('#governmentLoanInterestCharges');
  const estimatedTotal = document.querySelector('#governmentLoanEstimatedTotal');
  const useEstimateButton = document.querySelector('#governmentLoanUseEstimate');
  const preview = document.querySelector('#governmentLoanPreview');
  const startPeriod = document.querySelector('#governmentLoanStartPeriod');
  const autoStartPeriod = document.querySelector('#governmentLoanAutoStartPeriod');
  const startMonth = document.querySelector('#governmentLoanStartMonth');
  const startPayPeriod = document.querySelector('#governmentLoanStartPayPeriod');
  const manualStartFields = document.querySelector('#governmentLoanManualStartFields');
  const startPeriodLabel = document.querySelector('#governmentLoanStartPeriodLabel');
  const plannedEnd = document.querySelector('#governmentLoanPlannedEnd');
  const plannedEndMode = form.elements.planned_end_mode;
  const fixedEndGroup = document.querySelector('#governmentLoanFixedEndGroup');
  const plannedEndYear = form.elements.planned_end_year;
  const plannedEndMonth = form.elements.planned_end_month;
  const plannedEndPeriod = form.elements.planned_end_payroll_period;
  const plannedEndPeriodLabel = document.querySelector('#governmentLoanPlannedEndPeriodLabel');
  const resetPlannedEnd = document.querySelector('#governmentLoanResetPlannedEnd');
  const regularPeriods = document.querySelector('#governmentLoanRegularPeriods');
  const weeklyPeriods = document.querySelector('#governmentLoanWeeklyPeriods');
  const selectionTitle = document.querySelector('#governmentLoanSelectionTitle');
  let latestEstimate = null;
  let previewTimer = null;
  let estimateTimer = null;
  let previewSequence = 0;
  let latestPreview = null;
  const queuePreview = () => { clearTimeout(previewTimer); previewTimer = setTimeout(() => refreshPreview(), 250); };
  const queueEstimate = () => { clearTimeout(estimateTimer); estimateTimer = setTimeout(refreshEstimate, 250); };

  const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const escapeHtml = value => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const endpoint = (url, id) => url.replace('__ID__', id);
  const attachmentEndpoint = (loanId, attachmentId) => cfg.routes.attachment.replace('__LOAN__', loanId).replace('__ATTACHMENT__', attachmentId);
  const message = data => data?.message || Object.values(data?.errors || {}).flat().join(' ') || 'The request could not be completed.';
  const label = value => escapeHtml(String(value || '-').replaceAll('_', ' ').replace(/\b\w/g, char => char.toUpperCase()));
  const coverageLabel = value => value === 'weekly' ? 'Weekly' : value === 'whole_month' ? '15th & 30th of the Month' : value === 'cutoff' ? 'Regular Cut-off' : label(value);
  const selectedPeriodLabel = (value, coverageType) => {
    const periodValue = Number(value);
    if (coverageType === 'weekly') {
      const week = periodValue - 3;
      const suffix = week === 1 ? 'st' : week === 2 ? 'nd' : week === 3 ? 'rd' : 'th';
      return String(week) + suffix + ' Week';
    }
    return periodValue === 1 ? '15th Cut-off' : periodValue === 2 ? '30th Cut-off' : '15th & 30th of the Month';
  };

  function period(value) {
    return value?.label || '-';
  }

  function formData() {
    const values = Object.fromEntries(new FormData(form).entries());
    values.selected_periods = coverage.value === 'whole_month'
      ? []
      : [...form.querySelectorAll('input[name="selected_periods[]"]:checked')].map(input => Number(input.value));
    values.calculator_mode = mode.value;
    values.planned_end_mode = plannedEndMode.value;
    return values;
  }

  function setMessage(target, data) {
    target.textContent = message(data);
    target.classList.remove('d-none');
  }

  function syncManualStartFields() {
    const manual = !autoStartPeriod.checked;
    const isWeekly = coverage.value === 'weekly';
    const isWhole = coverage.value === 'whole_month';
    const current = String(startPayPeriod.value || '');
    const options = isWhole
      ? [[3, '15th & 30th of the Month']]
      : isWeekly
        ? [[1, '1st Week'], [2, '2nd Week'], [3, '3rd Week'], [4, '4th Week']]
        : [[1, '15th of the Month'], [2, '30th of the Month']];

    startPayPeriod.innerHTML = '';
    options.forEach(option => startPayPeriod.add(new Option(option[1], option[0])));
    startPayPeriod.value = options.some(option => String(option[0]) === current) ? current : String(options[0][0]);
    startPeriodLabel.textContent = isWhole ? 'Start Period' : isWeekly ? 'Start Week' : 'Start Cut-off';
    manualStartFields.classList.toggle('d-none', !manual);
    startMonth.disabled = !manual;
    startPayPeriod.disabled = !manual;
    startMonth.required = manual;
    startPayPeriod.required = manual;
  }

  function syncRegularFrequencyAvailability() {
    const atomicInputs = [...form.querySelectorAll('input[name="selected_periods[]"][value="1"], input[name="selected_periods[]"][value="2"]')];
    const unavailable = coverage.value === 'weekly' || coverage.value === 'whole_month';

    atomicInputs.forEach(input => {
      input.disabled = unavailable;
      input.closest('label')?.classList.toggle('d-none', unavailable);
    });
  }

  function setCoverageInputs(reset = false) {
    const isWeekly = coverage.value === 'weekly';
    const isWhole = coverage.value === 'whole_month';
    regularPeriods.classList.toggle('d-none', isWeekly || isWhole);
    weeklyPeriods.classList.toggle('d-none', !isWeekly);
    selectionTitle.textContent = isWeekly ? 'Deduction Weeks' : isWhole ? 'Legacy Monthly Deduction' : 'Deduction Cut-offs';
    if (reset) form.querySelectorAll('input[name="selected_periods[]"]').forEach(input => { input.checked = false; });
    syncRegularFrequencyAvailability();
    syncPlannedEndPeriods();
    syncManualStartFields();
  }

  function syncPlannedEndPeriods() {
    const isWeekly = coverage.value === 'weekly';
    const isWhole = coverage.value === 'whole_month';
    plannedEndPeriodLabel.textContent = isWeekly ? 'End Week' : isWhole ? 'End Period' : 'End Cut-off';
    plannedEndPeriod.disabled = isWhole;
    plannedEndPeriod.closest('.col-md-6')?.classList.toggle('d-none', isWhole);
    const selected = [...form.querySelectorAll('input[name="selected_periods[]"]:checked')].map(input => Number(input.value));
    const current = Number(plannedEndPeriod.value);
    plannedEndPeriod.innerHTML = '<option value="">Select period</option>';
    selected.forEach(value => {
      const option = document.createElement('option');
      option.value = String(value);
      option.textContent = selectedPeriodLabel(value, coverage.value);
      plannedEndPeriod.appendChild(option);
    });
    if (isWhole) {
      plannedEndPeriod.innerHTML = '<option value="3">15th & 30th of the Month</option>';
      plannedEndPeriod.value = '3';
    } else if (selected.includes(current)) {
      plannedEndPeriod.value = String(current);
    } else if (plannedEndMode.value === 'fixed' && current) {
      plannedEndMode.value = 'auto';
      plannedEndYear.value = '';
      plannedEndMonth.value = '';
      plannedEndPeriod.value = '';
      fixedEndGroup.classList.add('d-none');
      preview.textContent = 'Planned End was reset because the repayment coverage changed.';
    }
    fixedEndGroup.classList.toggle('d-none', plannedEndMode.value !== 'fixed');
    plannedEndYear.required = plannedEndMode.value === 'fixed';
    plannedEndMonth.required = plannedEndMode.value === 'fixed';
    plannedEndPeriod.required = plannedEndMode.value === 'fixed' && !isWhole;
  }

  function syncMode() {
    const fixed = plannedEndMode.value === 'fixed';
    const termMode = mode.value === 'term';
    monthlyGroup.classList.toggle('d-none', termMode && !fixed);
    termGroup.classList.toggle('d-none', !termMode && !fixed);
    monthly.readOnly = fixed;
    term.readOnly = fixed;
    monthly.required = !fixed && !termMode;
    term.required = !fixed && termMode;
    mode.disabled = fixed;
  }

  function defaultPeriods(row) {
    if (row.coverage_type === 'whole_month') return [];
    if (Array.isArray(row.selected_periods) && row.selected_periods.length) return row.selected_periods.map(Number);
    if (row.frequency === 'monthly_first_cutoff') return [1];
    if (row.frequency === 'monthly_month_end') return [2];
    return row.frequency === 'weekly' ? [4, 5, 6, 7] : [1, 2];
  }

  function summaryMarkup(row) {
    row = row || {};
    const attachments = row.attachments || [];
    const attachmentText = attachments.length
      ? attachments.map(file => `<a href="${attachmentEndpoint(row.id, file.id)}">${escapeHtml(file.original_filename)}</a>`).join(', ')
      : 'None';
    return `<div class="row g-3"><div class="col-md-3"><strong>Employee</strong><div>${escapeHtml(row.employee || '-')}</div></div><div class="col-md-3"><strong>Department</strong><div>${escapeHtml(row.department || '-')}</div></div><div class="col-md-3"><strong>Agency / Loan Type</strong><div>${escapeHtml(row.agency || '-')} / ${escapeHtml(row.loan_type || '-')}</div></div><div class="col-md-3"><strong>Current Status</strong><div>${label(row.status)}</div></div><div class="col-md-3"><strong>Requested Loan Amount</strong><div>₱${money(row.requested_principal)}</div></div><div class="col-md-3"><strong>Application Date</strong><div>${escapeHtml(row.application_date || '-')}</div></div><div class="col-md-3"><strong>Department Approval</strong><div>${escapeHtml(row.department_approved_at || '-')}</div></div><div class="col-md-3"><strong>Department Approver</strong><div>${escapeHtml(row.department_approver || '-')}</div></div><div class="col-12"><strong>Application Attachment</strong><div>${attachmentText}</div></div></div>`;
  }

  function scheduleTable(result) {
    const rawCoverageType = result.coverage_type;
    result.selected_periods = result.selected_period_labels || (result.selected_periods || []).map(value => selectedPeriodLabel(value, rawCoverageType));
    result.coverage_type = coverageLabel(rawCoverageType);
    let running = 0;
    (result.rows || []).forEach(item => { if (!item.period) item.period = 'Payroll period unavailable'; });
    const rows = (result.rows || []).map(item => {
      running += Number(item.scheduled_amount || 0);
      return `<tr><td>${item.cutoff_sequence}</td><td>${escapeHtml(item.period || `${item.year}-${item.month}-${item.cutoff}`)}</td><td>${item.monthly_sequence}</td><td class="text-end">₱${money(item.scheduled_amount)}</td><td class="text-end">₱${money(running)}</td></tr>`;
    }).join('');
    return `<div class="row g-3 mb-3"><div class="col-md-3"><strong>Coverage Type</strong><div>${label(result.coverage_type)}</div></div><div class="col-md-3"><strong>Selected Periods</strong><div>${(result.selected_periods || []).join(', ') || 'Not applicable — one monthly obligation'}</div></div><div class="col-md-3"><strong>Start Period</strong><div>${period(result.start_period)}</div></div><div class="col-md-3"><strong>Planned End</strong><div>${period(result.planned_end)}</div></div></div><div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>No.</th><th>Payroll Period</th><th>Monthly Sequence</th><th class="text-end">Scheduled</th><th class="text-end">Running</th></tr></thead><tbody>${rows}</tbody><tfoot><tr><th colspan="3">Total Scheduled</th><th class="text-end">₱${money(result.official_total_payable)}</th><th></th></tr></tfoot></table></div>`;
  }

  function humanizeScheduleTable(container) {
    container.querySelectorAll('th').forEach(header => {
      if (header.textContent.trim() === 'Monthly Sequence') header.textContent = 'Loan Month';
    });
    container.querySelectorAll('tbody tr').forEach(row => {
      const cell = row.cells?.[2];
      if (cell && /^\d+$/.test(cell.textContent.trim())) cell.textContent = 'Month ' + cell.textContent.trim();
    });
  }

  function detailMarkup(row) {
    const attachments = row.attachments || [];
    const schedules = row.schedules || [];
    const summary = row.schedule_summary || { total_scheduled: 0, official_total: row.official_total_payable || 0, difference: 0 };
    const rawCoverageType = row.coverage_type || row.frequency;
    row.coverage_type = coverageLabel(rawCoverageType);
    if (!row.selected_period_labels?.length) row.selected_period_labels = (row.selected_periods || []).map(value => selectedPeriodLabel(value, rawCoverageType));
    const selectedPeriods = row.selected_period_labels?.length ? row.selected_period_labels : (row.selected_periods || []);
    return `<div class="row g-3 mb-4"><div class="col-md-3"><strong>Employee</strong><div>${escapeHtml(row.employee)}</div></div><div class="col-md-3"><strong>Department</strong><div>${escapeHtml(row.department || '-')}</div></div><div class="col-md-3"><strong>Agency / Loan Type</strong><div>${escapeHtml(row.agency)} / ${escapeHtml(row.loan_type)}</div></div><div class="col-md-3"><strong>Status</strong><div>${label(row.status)} / ${label(row.agency_status)}</div></div><div class="col-md-3"><strong>Requested Loan Amount</strong><div>₱${money(row.requested_principal)}</div></div><div class="col-md-3"><strong>Application Date</strong><div>${escapeHtml(row.application_date || '-')}</div></div><div class="col-md-3"><strong>Department Approval</strong><div>${escapeHtml(row.department_approved_at || '-')}</div></div><div class="col-md-3"><strong>Department Approver</strong><div>${escapeHtml(row.department_approver || '-')}</div></div><div class="col-12"><strong>Historical Application Reference</strong><div>${escapeHtml(row.application_reference || '-')}</div></div><div class="col-12"><strong>Historical Employee Remarks</strong><div>${escapeHtml(row.employee_remarks || '-')}</div></div></div><h6>Official Terms</h6><div class="row g-3 mb-4"><div class="col-md-3"><strong>Coverage</strong><div>${label(row.coverage_type || row.frequency)}</div></div><div class="col-md-3"><strong>Selected Periods</strong><div>${escapeHtml(selectedPeriods.join(', ') || '-')}</div></div><div class="col-md-3"><strong>Official Reference</strong><div>${escapeHtml(row.official_loan_reference || '-')}</div></div><div class="col-md-3"><strong>Approved Loan Amount</strong><div>${row.approved_principal == null ? '-' : `₱${money(row.approved_principal)}`}</div></div><div class="col-md-3"><strong>Total Loan Amount with Interest</strong><div>${row.official_total_payable == null ? '-' : `₱${money(row.official_total_payable)}`}</div></div><div class="col-md-3"><strong>Monthly Amortization</strong><div>${row.official_monthly_amortization == null ? '-' : `₱${money(row.official_monthly_amortization)}`}</div></div><div class="col-md-3"><strong>Start Period</strong><div>${period(row.start)}</div></div><div class="col-md-3"><strong>Planned End</strong><div>${period(row.planned_end)}</div></div><div class="col-md-3"><strong>Paid</strong><div>₱${money(row.amount_paid)}</div></div><div class="col-md-3"><strong>Outstanding</strong><div>₱${money(row.outstanding_balance)}</div></div><div class="col-md-3"><strong>Certification Reference</strong><div>${escapeHtml(row.certification_reference || '-')}</div></div><div class="col-md-3"><strong>Certification Remarks</strong><div>${escapeHtml(row.certification_remarks || '-')}</div></div></div><h6>Attachments</h6><div class="mb-4">${attachments.length ? attachments.map(file => `<a class="btn btn-outline-secondary btn-sm me-2 mb-2" href="${attachmentEndpoint(row.id, file.id)}">${escapeHtml(file.original_filename)}</a>`).join('') : '<span class="text-muted">No attachments.</span>'}</div><h6>Amortization Schedule</h6><div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>No.</th><th>Payroll Period</th><th>Monthly Sequence</th><th class="text-end">Scheduled</th><th class="text-end">Running</th><th class="text-end">Remaining</th><th>Status</th></tr></thead><tbody>${schedules.map(item => `<tr><td>${item.cutoff_sequence}</td><td>${escapeHtml(item.period)}</td><td>${item.monthly_sequence}</td><td class="text-end">₱${money(item.scheduled_amount)}</td><td class="text-end">₱${money(item.running_total)}</td><td class="text-end">₱${money(item.remaining_after)}</td><td>${label(item.status_display)}</td></tr>`).join('') || '<tr><td colspan="7" class="text-center text-muted">No activated schedule yet.</td></tr>'}</tbody><tfoot><tr><th colspan="3">Total Scheduled / Official / Difference</th><th colspan="4">₱${money(summary.total_scheduled)} / ₱${money(summary.official_total)} / ₱${money(summary.difference)}</th></tr></tfoot></table></div>`;
  }

  async function fetchJson(url, options = {}) {
    const response = await fetch(url, options);
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw data;
    return data.data;
  }

  async function fetchDetail(id) { return fetchJson(endpoint(cfg.routes.show, id), { headers: { Accept: 'application/json' } }); }

  async function openDetailModal(id) {
    const modal = bootstrap.Modal.getOrCreateInstance(document.querySelector('#governmentLoanAdminDetailModal'));
    detailBody.innerHTML = '<div class="text-center py-5 text-muted">Loading...</div>';
    modal.show();
    try {
      detailBody.innerHTML = detailMarkup(await fetchDetail(id));
      humanizeScheduleTable(detailBody);
    } catch (data) {
      detailBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(message(data))}</div>`;
      setMessage(pageError, data);
    }
  }

  async function openProcessModal(id) {
    const modal = bootstrap.Modal.getOrCreateInstance(document.querySelector('#governmentLoanTermsModal'));
    termsError.classList.add('d-none');
    termsError.textContent = '';
    requestSummary.innerHTML = '<div class="text-center py-3 text-muted">Loading request details...</div>';
    modal.show();
    try {
      fillForm(await fetchDetail(id));
    } catch (data) {
      setMessage(termsError, data);
    }
  }

  async function load() {
    try {
      const query = new URLSearchParams({ status: status?.value || 'pending_admin' });
      if (agencyStatus?.value && agencyStatus.value !== 'all') query.set('agency_status', agencyStatus.value);
      const rows = await fetchJson(`${cfg.routes.list}?${query.toString()}`, { headers: { Accept: 'application/json' } });
      table.clear();
      (rows || []).forEach((row, index) => table.row.add([index + 1, escapeHtml(row.employee || ''), escapeHtml(row.agency || ''), escapeHtml(row.loan_type || ''), `₱${money(row.requested_principal)}`, label(row.status), label(row.agency_status), `<button class="btn btn-outline-primary btn-sm" data-view="${row.id}">View Details</button> ${row.status === 'pending_admin' ? `<button class="btn btn-primary btn-sm" data-process="${row.id}">Process</button> <button class="btn btn-outline-danger btn-sm" data-reject="${row.id}">Disapprove</button>` : ''}`]));
      table.draw();
    } catch (data) { setMessage(pageError, data); }
  }

  async function refreshPreview(showFull = false) {
    const values = formData();
    const fixed = values.planned_end_mode === 'fixed';
    const manualStartReady = values.auto_start_period !== '0'
      || (values.start_month && values.start_pay_period);
    if (!values.government_loan_id || !values.approved_principal || !values.official_total_payable || !manualStartReady || (values.coverage_type !== 'whole_month' && !values.selected_periods.length) || (!fixed && (values.calculator_mode === 'term' ? !values.term_months : !values.official_monthly_amortization)) || (fixed && (!values.planned_end_year || !values.planned_end_month || (values.coverage_type !== 'whole_month' && !values.planned_end_payroll_period)))) {
      preview.textContent = 'Complete the authoritative schedule inputs to calculate a preview.';
      return;
    }
    const requestId = ++previewSequence;
    try {
      const result = await fetchJson(cfg.routes.preview, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify(values) });
      if (requestId !== previewSequence) return;
      latestPreview = result;
      startPeriod.textContent = period(result.start_period);
      plannedEnd.textContent = period(result.planned_end);
      if (fixed || mode.value === 'term') monthly.value = result.official_monthly_amortization;
      if (fixed || mode.value !== 'term') term.value = result.effective_term_months || result.month_count;
      preview.textContent = (result.effective_term_months || result.month_count) + " month(s), " + (result.eligible_installments || result.cutoff_count) + " payroll period(s), exact total ₱" + money(result.official_total_payable);
      if (showFull) { scheduleBody.innerHTML = scheduleTable(result); humanizeScheduleTable(scheduleBody); bootstrap.Modal.getOrCreateInstance(document.querySelector('#governmentLoanScheduleModal')).show(); }
    } catch (data) {
      if (requestId === previewSequence) { preview.textContent = message(data); startPeriod.textContent = 'Unable to calculate'; plannedEnd.textContent = 'Unable to calculate'; }
    }
  }

  async function refreshEstimate() {
    const values = formData();
    if (!values.government_loan_id || !values.approved_principal || values.interest_rate_percent === '') { estimatedTotal.textContent = 'Estimated total: —'; useEstimateButton.disabled = true; return; }
    try {
      const result = await fetchJson(cfg.routes.estimate, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify(values) });
      latestEstimate = result;
      form.elements.interest_amount.value = result.interest;
      estimatedTotal.textContent = `Estimated total: ₱${money(result.estimated_total)} (Principal ₱${money(result.principal)} + Interest ₱${money(result.interest)} + Fees ₱${money(result.fees)})`;
      useEstimateButton.disabled = false;
    } catch (data) { estimatedTotal.textContent = message(data); useEstimateButton.disabled = true; }
  }

  function fillForm(row) {
    form.reset();
    form.elements.government_loan_id.value = row.id;
    requestSummary.innerHTML = summaryMarkup(row);
    document.querySelector('#governmentLoanOfficialReference').textContent = row.official_loan_reference || 'Generated upon activation';
    form.elements.agency_status.value = row.agency_status || 'pending';
    form.elements.agency_approved_at.value = row.agency_approved_at || '';
    form.elements.approved_principal.value = row.approved_principal ?? row.requested_principal ?? '';
    form.elements.official_total_payable.value = row.official_total_payable ?? row.approved_principal ?? row.requested_principal ?? '';
    form.elements.interest_rate_percent.value = row.interest_rate_percent ?? '';
    form.elements.interest_amount.value = row.interest_amount ?? '';
    form.elements.fees.value = row.fees ?? 0;
    form.elements.penalties.value = row.penalties ?? 0;
    form.elements.prior_balance.value = row.prior_balance ?? 0;
    form.elements.calculator_mode.value = row.official_term_months ? 'term' : 'monthly_amount';
    form.elements.term_months.value = row.official_term_months ?? row.original_month_count ?? '';
    form.elements.official_monthly_amortization.value = row.official_monthly_amortization ?? '';
    plannedEndMode.value = row.planned_end_mode || 'auto';
    plannedEndYear.value = row.planned_end?.year ?? '';
    plannedEndMonth.value = row.planned_end?.month ?? '';
    plannedEndPeriod.value = row.planned_end?.payroll_period ?? row.planned_end?.cutoff ?? '';
    autoStartPeriod.checked = true;
    startMonth.value = '';
    startPayPeriod.innerHTML = '';
    const legacyWholeMonthOption = coverage.querySelector('option[value="whole_month"]');
    if (row.coverage_type === 'whole_month' && !legacyWholeMonthOption) {
      coverage.add(new Option('15th & 30th of the Month (legacy)', 'whole_month'));
    } else if (row.coverage_type !== 'whole_month' && legacyWholeMonthOption) {
      legacyWholeMonthOption.remove();
    }
    coverage.value = row.coverage_type || 'cutoff';
    setCoverageInputs(true);
    const selected = new Set(defaultPeriods(row));
    form.querySelectorAll('input[name="selected_periods[]"]').forEach(input => { input.checked = selected.has(Number(input.value)); });
    const savedStart = row.start;
    const hasSavedStart = row.status === 'pending_admin' && savedStart?.year && savedStart?.month;
    autoStartPeriod.checked = !hasSavedStart;
    startMonth.value = hasSavedStart
      ? `${savedStart.year}-${String(savedStart.month).padStart(2, '0')}`
      : '';
    startPayPeriod.value = hasSavedStart
      ? (coverage.value === 'weekly' ? Number(savedStart.week ?? (Number(savedStart.cutoff) - 3)) : Number(savedStart.cutoff))
      : '';
    syncManualStartFields();
    syncRegularFrequencyAvailability();
    syncPlannedEndPeriods();
    plannedEndYear.value = row.planned_end?.year ?? '';
    plannedEndMonth.value = row.planned_end?.month ?? '';
    plannedEndPeriod.value = row.planned_end?.payroll_period ?? row.planned_end?.cutoff ?? '';
    syncPlannedEndPeriods();
    if (plannedEndMode.value === 'fixed' && !plannedEndPeriod.value && latestPreview?.planned_end) {
      plannedEndYear.value = latestPreview.planned_end.year;
      plannedEndMonth.value = latestPreview.planned_end.month;
      plannedEndPeriod.value = latestPreview.planned_end.payroll_period || latestPreview.planned_end.cutoff;
    }
    syncMode();
    const hasCharges = Number(row.interest_amount || 0) !== 0 || Number(row.interest_rate_percent || 0) !== 0 || Number(row.fees || 0) !== 0 || Number(row.penalties || 0) !== 0 || Number(row.prior_balance || 0) !== 0;
    if (hasCharges) bootstrap.Collapse.getOrCreateInstance(interestCollapse, { toggle: false }).show();
    termsError.classList.add('d-none');
    preview.textContent = 'Calculating server-authoritative preview...';
    refreshEstimate();
    refreshPreview();
  }

  status?.addEventListener('change', load);
  agencyStatus?.addEventListener('change', load);
  tableSearch?.addEventListener('input', () => table.search(tableSearch.value).draw());
  coverage.addEventListener('change', () => { setCoverageInputs(true); queuePreview(); });
  autoStartPeriod.addEventListener('change', () => { syncManualStartFields(); queuePreview(); });
  startMonth.addEventListener('input', queuePreview);
  startPayPeriod.addEventListener('change', queuePreview);
  mode.addEventListener('change', () => { syncMode(); queuePreview(); });
  plannedEndMode.addEventListener('change', () => {
    syncPlannedEndPeriods();
    syncMode();
    if (plannedEndMode.value === 'fixed' && !plannedEndPeriod.value && latestPreview?.planned_end) {
      plannedEndYear.value = latestPreview.planned_end.year;
      plannedEndMonth.value = latestPreview.planned_end.month;
      plannedEndPeriod.value = latestPreview.planned_end.payroll_period || latestPreview.planned_end.cutoff;
      syncPlannedEndPeriods();
    }
    queuePreview();
  });
  resetPlannedEnd.addEventListener('click', () => {
    plannedEndMode.value = 'auto';
    plannedEndYear.value = '';
    plannedEndMonth.value = '';
    plannedEndPeriod.value = '';
    syncPlannedEndPeriods();
    syncMode();
    queuePreview();
  });
  form.querySelectorAll('input[name="selected_periods[]"]').forEach(input => input.addEventListener('change', () => {
    syncRegularFrequencyAvailability();
    syncPlannedEndPeriods();
    queuePreview();
  }));
  plannedEndYear.addEventListener('input', queuePreview);
  plannedEndMonth.addEventListener('change', queuePreview);
  plannedEndPeriod.addEventListener('change', queuePreview);
  ['approved_principal', 'official_total_payable', 'official_monthly_amortization', 'term_months'].forEach(name => form.elements[name].addEventListener('input', queuePreview));
  ['approved_principal', 'interest_rate_percent', 'fees'].forEach(name => form.elements[name].addEventListener('input', queueEstimate));
  form.elements.agency_status.addEventListener('change', () => { if (form.elements.agency_status.value === 'approved' && !form.elements.agency_approved_at.value) form.elements.agency_approved_at.value = new Date().toISOString().slice(0, 10); });
  useEstimateButton.addEventListener('click', () => { if (!latestEstimate) return; form.elements.official_total_payable.value = latestEstimate.estimated_total; queuePreview(); });
  document.querySelector('#governmentLoanPreviewButton').addEventListener('click', () => refreshPreview(true));

  tableElement.addEventListener('click', async event => {
    const action = window.GovernmentLoanActionDispatch?.fromTarget(event.target, tableElement);
    if (!action || !tableElement.contains(action.element)) return;
    if (!action.id) {
      setMessage(pageError, { message: 'The selected Government Loan could not be identified.' });
      return;
    }
    try {
      if (action.type === 'view') { await openDetailModal(action.id); return; }
      if (action.type === 'process') { await openProcessModal(action.id); return; }
      if (action.type === 'reject') {
        const confirmation = await Swal.fire({ title: 'Disapprove Government Loan?', input: 'textarea', inputLabel: 'Disapproval Reason', inputValidator: value => !String(value || '').trim() ? 'A disapproval reason is required.' : undefined, showCancelButton: true, confirmButtonText: 'Disapprove', confirmButtonColor: '#dc3545' });
        if (!confirmation.isConfirmed) return;
        await fetchJson(endpoint(cfg.routes.reject, action.id), { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify({ rejection_reason: confirmation.value }) });
        await load();
      }
    } catch (data) { setMessage(pageError, data); }
  });

  document.querySelector('#governmentLoanSaveButton').addEventListener('click', async () => {
    try { await fetchJson(endpoint(cfg.routes.update, form.elements.government_loan_id.value), { method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify(formData()) }); await Swal.fire({ icon: 'success', title: 'Processing details saved.', timer: 1600, showConfirmButton: false }); await load(); }
    catch (data) { setMessage(termsError, data); }
  });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    try {
      const values = formData();
      const confirmation = await Swal.fire({ icon: 'question', title: 'Activate Government Loan?', html: `<div class="text-start">Total Loan Amount with Interest: <strong>₱${money(values.official_total_payable)}</strong><br>Start Period: <strong>${escapeHtml(startPeriod.textContent)}</strong><br><small>The server will recalculate the schedule at activation.</small></div>`, showCancelButton: true, confirmButtonText: 'Activate', cancelButtonText: 'Cancel' });
      if (!confirmation.isConfirmed) return;
      await fetchJson(endpoint(cfg.routes.activate, values.government_loan_id), { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify(values) });
      bootstrap.Modal.getInstance(document.querySelector('#governmentLoanTermsModal'))?.hide();
      await Swal.fire({ icon: 'success', title: 'Government Loan activated successfully.', timer: 1800, showConfirmButton: false });
      await load();
    } catch (data) { setMessage(termsError, data); }
  });

  setCoverageInputs();
  syncMode();
  load();
})();
