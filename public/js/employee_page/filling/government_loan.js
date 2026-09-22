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

  const filingModal = $('#governmentLoanFilingModal');
  if (window.jQuery && $.fn.select2) {
    $('#governmentLoanStatus').select2({ width: '100%', minimumResultsForSearch: Infinity });
    $('#governmentLoanAgency').select2({ width: '100%', dropdownParent: filingModal, placeholder: 'Select agency', allowClear: true });
    $('#governmentLoanType').select2({ width: '100%', dropdownParent: filingModal, placeholder: 'Select loan type', allowClear: true });
  }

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
    const section = (icon, title, body) => `<section class="government-loan-detail-section"><div class="government-loan-detail-section-header"><i class="bi ${icon}" aria-hidden="true"></i><h6>${title}</h6></div><div class="government-loan-detail-section-body">${body}</div></section>`;
    const stat = (title, value) => `<div class="government-loan-detail-item"><span class="government-loan-detail-item-label">${title}</span><div class="government-loan-detail-item-value">${value}</div></div>`;
    const grid = values => `<div class="government-loan-detail-grid">${values.join('')}</div>`;
    const overview = grid([
      stat('Employee', escapeHtml(row.employee || '-')),
      stat('Agency', escapeHtml(row.agency || '-')),
      stat('Loan type', escapeHtml(row.loan_type || '-')),
      stat('Application reference', escapeHtml(row.application_reference || '-')),
      stat('Application date', escapeHtml(row.application_date || '-')),
      stat('Official reference', escapeHtml(row.official_loan_reference || '-')),
      stat('Request status', label(row.status)),
      stat('Agency status', label(row.agency_status)),
      stat('Requested amount', `&#8369;${money(row.requested_principal)}`),
      stat('Approved amount', row.approved_principal == null ? '-' : `&#8369;${money(row.approved_principal)}`),
      stat('Amount paid', `&#8369;${money(row.amount_paid)}`),
      stat('Outstanding balance', `&#8369;${money(row.outstanding_balance)}`)
    ]) + `<div class="government-loan-detail-note mt-3"><strong>Application remarks</strong><br>${escapeHtml(row.employee_remarks || 'No remarks provided.')}</div>`;
    const terms = grid([
      stat('Total payable', row.official_total_payable == null ? 'Pending' : `&#8369;${money(row.official_total_payable)}`),
      stat('Monthly amortization', row.official_monthly_amortization == null ? '-' : `&#8369;${money(row.official_monthly_amortization)}`),
      stat('Coverage type', label(row.coverage_type || row.frequency)),
      stat('Interest', row.interest_rate_percent == null ? '-' : `${money(row.interest_rate_percent)}% / &#8369;${money(row.interest_amount)}`),
      stat('Fees / penalties', `&#8369;${money(row.fees)} / &#8369;${money(row.penalties)}`),
      stat('Prior balance', `&#8369;${money(row.prior_balance)}`),
      stat('First amortization', escapeHtml(period(row.start))),
      stat('Planned end', escapeHtml(period(row.planned_end))),
      stat('Number of months', row.original_month_count ?? '-'),
      stat('Payroll periods', row.original_cutoff_count ?? schedules.length)
    ]);
    const certifications = grid([
      stat('Certification reference', escapeHtml(row.certification_reference || '-')),
      stat('Certification date', escapeHtml(row.employer_certified_at || '-')),
      stat('Agency approval date', escapeHtml(row.agency_approved_at || '-')),
      stat('Department approval', escapeHtml(row.department_approved_at || '-'))
    ]);
    const attachmentContent = attachments.length
      ? attachments.map(file => `<a class="btn btn-outline-primary btn-sm me-2 mb-2" href="${attachmentEndpoint(row.id, file.id)}"><i class="bi bi-paperclip me-1"></i>${escapeHtml(file.original_filename)}</a>`).join('')
      : '<div class="text-muted">No attachments were uploaded.</div>';
    const scheduleRows = schedules.map(item => `<tr><td>${escapeHtml(item.cutoff_sequence)}</td><td>${escapeHtml(item.period)}</td><td>Month ${escapeHtml(item.monthly_sequence)}</td><td class="text-end">&#8369;${money(item.scheduled_amount)}</td><td>${label(item.status_display)}</td></tr>`).join('') || '<tr><td colspan="5" class="text-center text-muted py-4">Schedule will be available after activation.</td></tr>';
    const schedule = `<div class="table-responsive" style="max-height:460px"><table class="table table-sm align-middle mb-0"><thead class="table-light sticky-top"><tr><th>No.</th><th>Payroll period</th><th>Loan month</th><th class="text-end">Scheduled amount</th><th>Status</th></tr></thead><tbody>${scheduleRows}</tbody><tfoot class="table-light"><tr><th colspan="3">Total Scheduled</th><th class="text-end">&#8369;${money(summary.total_scheduled)}</th><th></th></tr><tr><th colspan="3">Official total</th><th class="text-end">&#8369;${money(summary.official_total)}</th><th></th></tr><tr><th colspan="3">Difference</th><th class="text-end">&#8369;${money(summary.difference)}</th><th></th></tr></tfoot></table></div>`;

    return `<div class="government-loan-detail">${section('bi-file-earmark-text', 'Request overview', overview)}${section('bi-calculator', 'Official terms', terms)}${section('bi-check2-circle', 'Certification and approvals', certifications)}${section('bi-paperclip', 'Attachments', attachmentContent)}${section('bi-calendar3', 'Amortization Schedule', schedule)}</div>`;
  }

  const loanTypesForAgency = value => {
    const items = cfg.types?.[String(value)] ?? cfg.types?.[value] ?? [];
    return Array.isArray(items) ? items : Object.values(items);
  };

  const populateLoanTypes = () => {
    if (!agency || !type) return;
    const options = loanTypesForAgency(agency.value);
    if (window.jQuery && $.fn.select2) {
      $(type).empty().append(new Option('Select loan type', '', true, true));
      options.forEach(row => $(type).append(new Option(row.name, row.id)));
      $(type).trigger('change');
      return;
    }
    type.innerHTML = '<option value="">Select loan type</option>';
    options.forEach(row => type.add(new Option(row.name, row.id)));
  };

  if (window.jQuery && $.fn.select2) {
    $('#governmentLoanAgency').on('change', populateLoanTypes);
  } else {
    agency?.addEventListener('change', populateLoanTypes);
  }
  populateLoanTypes();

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
      if (window.jQuery && $.fn.select2) {
        $('#governmentLoanAgency').val('').trigger('change');
        $('#governmentLoanType').val('').trigger('change');
      }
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
