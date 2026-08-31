(() => {
  const cfg = window.governmentLoanEmployeeConfig;
  if (!cfg) return;
  const table = document.querySelector('#governmentLoanEmployeeTable tbody');
  const form = document.querySelector('#governmentLoanFilingForm');
  const agency = document.querySelector('#governmentLoanAgency');
  const type = document.querySelector('#governmentLoanType');
  const error = document.querySelector('#governmentLoanFilingError');
  const detailBody = document.querySelector('#governmentLoanEmployeeDetailBody');
  const money = value => Number(value || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
  const escapeHtml = value => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const endpoint = (url, id) => url.replace('__ID__', id);
  const attachmentEndpoint = (loanId, attachmentId) => cfg.routes.attachment.replace('__LOAN__', loanId).replace('__ATTACHMENT__', attachmentId);
  const message = data => data?.message || Object.values(data?.errors || {}).flat().join(' ') || 'The request could not be completed.';
  const label = value => escapeHtml(String(value || '—').replaceAll('_', ' ').replace(/\b\w/g, char => char.toUpperCase()));

  function period(value) {
    if (!value) return '—';
    const month = new Date(2000, Number(value.month) - 1, 1).toLocaleString(undefined, {month: 'long'});
    return `${month} ${value.year} — ${Number(value.cutoff) === 1 ? '15th' : '30th'} Cutoff`;
  }

  function detailMarkup(row) {
    const schedules = row.schedules || [];
    const summary = row.schedule_summary || {total_scheduled: 0, official_total: row.official_total_payable || 0, difference: 0};
    const attachments = row.attachments || [];
    const stat = (title, value) => `<div class="col-md-3"><div class="border rounded p-3 h-100"><div class="small text-muted text-uppercase">${title}</div><div class="fw-semibold mt-1">${value}</div></div></div>`;
    return `
      <h6>General</h6><div class="row g-2 mb-4">
        ${stat('Agency / Type', `${escapeHtml(row.agency || '—')} / ${escapeHtml(row.loan_type || '—')}`)}
        ${stat('Application Reference', escapeHtml(row.application_reference || '—'))}${stat('Application Date', escapeHtml(row.application_date || '—'))}${stat('Official Reference', escapeHtml(row.official_loan_reference || '—'))}${stat('Status', `${label(row.status)} / ${label(row.agency_status)}`)}
        ${stat('Requested Amount', `₱${money(row.requested_principal)}`)}${stat('Approved Principal', row.approved_principal == null ? '—' : `₱${money(row.approved_principal)}`)}${stat('Amount Paid', `₱${money(row.amount_paid)}`)}${stat('Outstanding Balance', `₱${money(row.outstanding_balance)}`)}
        <div class="col-12"><div class="border rounded p-3"><div class="small text-muted text-uppercase">Application Remarks</div><div class="mt-1">${escapeHtml(row.employee_remarks || '—')}</div></div></div>
      </div>
      <h6>Official Terms</h6><div class="row g-2 mb-4">
        ${stat('Official Total Payable', row.official_total_payable == null ? 'Pending' : `₱${money(row.official_total_payable)}`)}${stat('Monthly Amortization', row.official_monthly_amortization == null ? '—' : `₱${money(row.official_monthly_amortization)}`)}${stat('Frequency', label(row.frequency))}${stat('Interest', row.interest_rate_percent == null ? '—' : `${money(row.interest_rate_percent)}% / ₱${money(row.interest_amount)}`)}
        ${stat('Fees / Penalties', `₱${money(row.fees)} / ₱${money(row.penalties)}`)}${stat('Prior Balance', `₱${money(row.prior_balance)}`)}${stat('First Amortization', period(row.start))}${stat('Planned End', period(row.planned_end))}${stat('Number of Months', row.original_month_count ?? '—')}${stat('Payroll Cutoffs', row.original_cutoff_count ?? schedules.length)}
      </div>
      <h6>Certification</h6><div class="row g-2 mb-4">${stat('Certification Reference', escapeHtml(row.certification_reference || '—'))}${stat('Certification Date', escapeHtml(row.employer_certified_at || '—'))}${stat('Agency Approval Date', escapeHtml(row.agency_approved_at || '—'))}${stat('Department Approval', escapeHtml(row.department_approved_at || '—'))}</div>
      <div class="mb-4"><h6>Attachments</h6>${attachments.length ? attachments.map(file => `<a class="btn btn-outline-secondary btn-sm me-2 mb-2" href="${attachmentEndpoint(row.id, file.id)}"><i class="bi bi-paperclip"></i> ${escapeHtml(file.original_filename)}</a>`).join('') : '<div class="text-muted">No attachments.</div>'}</div>
      <h6>Amortization Schedule</h6><div class="table-responsive" style="max-height:460px"><table class="table table-sm table-bordered align-middle"><thead class="table-light sticky-top"><tr><th>No.</th><th>Payroll Period</th><th>Year</th><th>Month</th><th>Cutoff</th><th>Monthly Sequence</th><th class="text-end">Scheduled Amount</th><th>Status</th></tr></thead><tbody>
        ${schedules.map(item => `<tr><td>${item.cutoff_sequence}</td><td>${escapeHtml(item.period)}</td><td>${item.year}</td><td>${item.month}</td><td>${item.cutoff === 1 ? '15th' : '30th'}</td><td>${item.monthly_sequence}</td><td class="text-end">₱${money(item.scheduled_amount)}</td><td>${label(item.status_display)}</td></tr>`).join('') || '<tr><td colspan="8" class="text-center text-muted">Schedule will be available after activation.</td></tr>'}
      </tbody><tfoot class="table-light"><tr><th colspan="6">Total Scheduled</th><th class="text-end">₱${money(summary.total_scheduled)}</th><th></th></tr><tr><th colspan="6">Official Total</th><th class="text-end">₱${money(summary.official_total)}</th><th></th></tr><tr><th colspan="6">Difference</th><th class="text-end">₱${money(summary.difference)}</th><th></th></tr></tfoot></table></div>`;
  }

  agency?.addEventListener('change', () => {
    type.innerHTML = '<option value="">Select loan type</option>';
    (cfg.types[agency.value] || []).forEach(row => type.add(new Option(row.name, row.id)));
  });

  async function load() {
    const response = await fetch(cfg.routes.list, {headers: {'Accept': 'application/json'}});
    const payload = await response.json();
    table.innerHTML = (payload.data || []).map(row => `<tr><td>${escapeHtml(row.agency || '')}</td><td>${escapeHtml(row.loan_type || '')}</td><td>${escapeHtml(row.application_reference || '')}</td><td>₱${money(row.requested_principal)}</td><td>${label(row.status)}</td><td>${label(row.agency_status)}</td><td><button class="btn btn-outline-primary btn-sm" data-show="${row.id}">View Details</button></td></tr>`).join('');
  }

  form?.addEventListener('submit', async event => {
    event.preventDefault(); error.classList.add('d-none');
    const response = await fetch(cfg.routes.store, {method: 'POST', headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf}, body: new FormData(form)});
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) { error.textContent = message(payload); error.classList.remove('d-none'); return; }
    form.reset(); bootstrap.Modal.getInstance(document.querySelector('#governmentLoanFilingModal'))?.hide(); await load();
  });

  table?.addEventListener('click', async event => {
    const id = event.target.dataset.show; if (!id) return;
    detailBody.innerHTML = '<div class="text-center py-5 text-muted">Loading…</div>';
    new bootstrap.Modal(document.querySelector('#governmentLoanEmployeeDetailModal')).show();
    const response = await fetch(endpoint(cfg.routes.show, id), {headers: {'Accept': 'application/json'}});
    const payload = await response.json().catch(() => ({}));
    detailBody.innerHTML = response.ok ? detailMarkup(payload.data) : `<div class="alert alert-danger">${escapeHtml(message(payload))}</div>`;
  });
  load();
})();
