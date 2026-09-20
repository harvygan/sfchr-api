(() => {
  const cfg = window.governmentLoanEmployeeConfig;
  if (!cfg) return;

  const form = document.querySelector('#governmentLoanFilingForm');
  const agency = document.querySelector('#governmentLoanAgency');
  const type = document.querySelector('#governmentLoanType');
  const error = document.querySelector('#governmentLoanFilingError');
  const detailBody = document.querySelector('#governmentLoanEmployeeDetailBody');
  const governmentLoanTable = $('#governmentLoanEmployeeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    language: { emptyTable: 'No government loan requests found.' },
    columnDefs: [{ targets: [6], orderable: false, searchable: false, className: 'text-end' }]
  });

  const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const escapeHtml = value => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const endpoint = (url, id) => url.replace('__ID__', id);
  const attachmentEndpoint = (loanId, attachmentId) => cfg.routes.attachment.replace('__LOAN__', loanId).replace('__ATTACHMENT__', attachmentId);
  const message = data => data?.message || Object.values(data?.errors || {}).flat().join(' ') || 'The request could not be completed.';
  const label = value => {
    if (value === 'cutoff') return 'Regular Cut-off';
    if (value === 'weekly') return 'Weekly';
    if (value === 'whole_month') return '15th & 30th of the Month';
    return escapeHtml(String(value || '-').replaceAll('_', ' ').replace(/\b\w/g, char => char.toUpperCase()));
  };

  function period(value) {
    if (!value) return '-';
    const month = new Date(2000, Number(value.month) - 1, 1).toLocaleString(undefined, { month: 'long' });
    return value.label || `${month} ${value.year} - ${Number(value.cutoff) === 1 ? '15th' : '30th'} Cut-off`;
  }

  function detailMarkup(row) {
    const schedules = row.schedules || [];
    schedules.forEach(item => { if (!item.period) item.period = 'Payroll period unavailable'; });
    const summary = row.schedule_summary || { total_scheduled: 0, official_total: row.official_total_payable || 0, difference: 0 };
    const attachments = row.attachments || [];
    const stat = (title, value) => `<div class="col-md-3"><div class="border rounded p-3 h-100"><div class="small text-muted text-uppercase">${title}</div><div class="fw-semibold mt-1">${value}</div></div></div>`;

    return `
      <div class="filing-section">
        <div class="filing-section-title">General</div>
        <div class="row g-3">
          ${stat('Agency / Type', `${escapeHtml(row.agency || '-')} / ${escapeHtml(row.loan_type || '-')}`)}
          ${stat('Application Reference', escapeHtml(row.application_reference || '-'))}
          ${stat('Application Date', escapeHtml(row.application_date || '-'))}
          ${stat('Official Reference', escapeHtml(row.official_loan_reference || '-'))}
          ${stat('Status', `${label(row.status)} / ${label(row.agency_status)}`)}
          ${stat('Requested Loan Amount', `&#8369;${money(row.requested_principal)}`)}
          ${stat('Approved Loan Amount', row.approved_principal == null ? '-' : `&#8369;${money(row.approved_principal)}`)}
          ${stat('Amount Paid', `&#8369;${money(row.amount_paid)}`)}
          ${stat('Outstanding Balance', `&#8369;${money(row.outstanding_balance)}`)}
          <div class="col-12"><div class="border rounded p-3"><div class="small text-muted text-uppercase">Application Remarks</div><div class="mt-1">${escapeHtml(row.employee_remarks || '-')}</div></div></div>
        </div>
      </div>
      <div class="filing-section">
        <div class="filing-section-title">Official Terms</div>
        <div class="row g-3">
          ${stat('Total Loan Amount with Interest', row.official_total_payable == null ? 'Pending' : `&#8369;${money(row.official_total_payable)}`)}
          ${stat('Monthly Amortization', row.official_monthly_amortization == null ? '-' : `&#8369;${money(row.official_monthly_amortization)}`)}
          ${stat('Coverage Type', label(row.coverage_type || row.frequency))}
          ${stat('Interest', row.interest_rate_percent == null ? '-' : `${money(row.interest_rate_percent)}% / &#8369;${money(row.interest_amount)}`)}
          ${stat('Fees / Penalties', `&#8369;${money(row.fees)} / &#8369;${money(row.penalties)}`)}
          ${stat('Prior Balance', `&#8369;${money(row.prior_balance)}`)}
          ${stat('First Amortization', period(row.start))}
          ${stat('Planned End', period(row.planned_end))}
          ${stat('Number of Months', row.original_month_count ?? '-')}
          ${stat('Payroll Periods', row.original_cutoff_count ?? schedules.length)}
        </div>
      </div>
      <div class="filing-section">
        <div class="filing-section-title">Certification</div>
        <div class="row g-3">
          ${stat('Certification Reference', escapeHtml(row.certification_reference || '-'))}
          ${stat('Certification Date', escapeHtml(row.employer_certified_at || '-'))}
          ${stat('Agency Approval Date', escapeHtml(row.agency_approved_at || '-'))}
          ${stat('Department Approval', escapeHtml(row.department_approved_at || '-'))}
        </div>
      </div>
      <div class="filing-section">
        <div class="filing-section-title">Attachments</div>
        ${attachments.length ? attachments.map(file => `<a class="btn btn-outline-secondary btn-sm me-2 mb-2" href="${attachmentEndpoint(row.id, file.id)}"><i class="bi bi-paperclip"></i> ${escapeHtml(file.original_filename)}</a>`).join('') : '<div class="text-muted">No attachments.</div>'}
      </div>
      <div class="filing-section">
        <div class="filing-section-title">Amortization Schedule</div>
        <div class="table-responsive" style="max-height:460px">
          <table class="table table-sm table-bordered align-middle">
            <thead class="table-light sticky-top"><tr><th>No.</th><th>Payroll Period</th><th>Loan Month</th><th class="text-end">Scheduled Amount</th><th>Status</th></tr></thead>
            <tbody>${schedules.map(item => `<tr><td>${item.cutoff_sequence}</td><td>${escapeHtml(item.period)}</td><td>Month ${item.monthly_sequence}</td><td class="text-end">&#8369;${money(item.scheduled_amount)}</td><td>${label(item.status_display)}</td></tr>`).join('') || '<tr><td colspan="5" class="text-center text-muted">Schedule will be available after activation.</td></tr>'}</tbody>
            <tfoot class="table-light"><tr><th colspan="3">Total Scheduled</th><th class="text-end">&#8369;${money(summary.total_scheduled)}</th><th></th></tr><tr><th colspan="3">Official Total</th><th class="text-end">&#8369;${money(summary.official_total)}</th><th></th></tr><tr><th colspan="3">Difference</th><th class="text-end">&#8369;${money(summary.difference)}</th><th></th></tr></tfoot>
          </table>
        </div>
      </div>`;
  }

  agency?.addEventListener('change', () => {
    type.innerHTML = '<option value="">Select loan type</option>';
    (cfg.types[agency.value] || []).forEach(row => type.add(new Option(row.name, row.id)));
  });

  async function load() {
    try {
      const response = await fetch(cfg.routes.list, { headers: { Accept: 'application/json' } });
      const payload = await response.json();
      governmentLoanTable.clear();
      (payload.data || []).forEach((row, index) => governmentLoanTable.row.add([
        index + 1,
        escapeHtml(row.agency || ''),
        escapeHtml(row.loan_type || ''),
        `&#8369;${money(row.requested_principal)}`,
        label(row.status),
        label(row.agency_status),
        `<button class="btn btn-outline-primary btn-sm" data-show="${row.id}"><i class="bi bi-eye me-1"></i> View</button>`
      ]));
      governmentLoanTable.draw();
    } catch (exception) {
      Swal.fire('Error', 'Unable to load government loan requests.', 'error');
    }
  }

  $('#governmentLoanSearch').on('input', function () {
    governmentLoanTable.search(this.value).draw();
  });

  $('#governmentLoanStatus').on('change', function () {
    governmentLoanTable.column(4).search(this.value === 'all' ? '' : this.value).draw();
  });

  form?.addEventListener('submit', async event => {
    event.preventDefault();
    error.classList.add('d-none');
    if (!employeeSubmitGuardBegin(form)) return;

    try {
      const response = await fetch(cfg.routes.store, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
        body: new FormData(form)
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok) {
        employeeSubmitGuardEnd(form);
        error.textContent = message(payload);
        error.classList.remove('d-none');
        return;
      }
      employeeSubmitGuardEnd(form);
      form.reset();
      const applicationDate = form.elements.application_date;
      if (applicationDate) applicationDate.value = cfg.applicationDate;
      bootstrap.Modal.getInstance(document.querySelector('#governmentLoanFilingModal'))?.hide();
      Swal.fire('Submitted', payload.message || 'Government loan request submitted.', 'success');
      await load();
    } catch (exception) {
      employeeSubmitGuardEnd(form);
      error.textContent = 'The request could not be confirmed. Please check your requests before trying again.';
      error.classList.remove('d-none');
    }
  });

  $('#governmentLoanEmployeeTable tbody').on('click', '[data-show]', async function () {
    const id = this.dataset.show;
    detailBody.innerHTML = '<div class="text-center py-5 text-muted">Loading...</div>';
    new bootstrap.Modal(document.querySelector('#governmentLoanEmployeeDetailModal')).show();
    const response = await fetch(endpoint(cfg.routes.show, id), { headers: { Accept: 'application/json' } });
    const payload = await response.json().catch(() => ({}));
    detailBody.innerHTML = response.ok ? detailMarkup(payload.data) : `<div class="alert alert-danger">${escapeHtml(message(payload))}</div>`;
  });

  load();
})();
