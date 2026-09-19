(() => {
  const cfg = window.governmentLoanAdminConfig; if (!cfg) return;
  const body = document.querySelector('#governmentLoanAdminTable tbody');
  const tableElement = document.querySelector('#governmentLoanAdminTable');
  const tableSearch = document.querySelector('#governmentLoanAdminSearch');
  const status = document.querySelector('#governmentLoanAdminStatus');
  const agencyStatus = document.querySelector('#governmentLoanAdminAgencyStatus');
  const form = document.querySelector('#governmentLoanTermsForm');
  const preview = document.querySelector('#governmentLoanPreview');
  const pageError = document.querySelector('#governmentLoanAdminError');
  const termsError = document.querySelector('#governmentLoanTermsError');
  const detailBody = document.querySelector('#governmentLoanAdminDetailBody');
  const scheduleBody = document.querySelector('#governmentLoanScheduleBody');
  const mode = form.elements.calculator_mode;
  const monthly = form.elements.official_monthly_amortization;
  const term = form.elements.term_months;
  const activateButton = document.querySelector('#governmentLoanActivateButton');
  const previewButton = document.querySelector('#governmentLoanPreviewButton');
  const startCutoff = form.elements.start_cutoff;
  const startAvailability = document.querySelector('#governmentLoanStartAvailability');
  const estimatedTotal = document.querySelector('#governmentLoanEstimatedTotal');
  const useEstimateButton = document.querySelector('#governmentLoanUseEstimateButton');
  let latestSchedule = null;
  let latestEstimate = null;
  let previewTimer = null;
  let estimateTimer = null;
  let hasAvailableStart = false;

  function initializeLoanFilters() {
    const $ = window.jQuery;
    if (!$?.fn?.select2) return;

    $('#governmentLoanAdminStatus, #governmentLoanAdminAgencyStatus').each(function () {
      const select = $(this);
      if (select.hasClass('select2-hidden-accessible')) return;

      select.select2({
        width: '100%',
        minimumResultsForSearch: Infinity,
        dropdownParent: $('#governmentLoanAdminPage'),
      });
    });
  }

  const endpoint = (url, id) => url.replace('__ID__', id);
  const attachmentEndpoint = (loanId, attachmentId) => cfg.routes.attachment.replace('__LOAN__', loanId).replace('__ATTACHMENT__', attachmentId);
  const money = value => Number(value || 0).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
  const escapeHtml = value => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const label = value => escapeHtml(String(value === 'rejected' ? 'Disapproved' : value || '—').replaceAll('_',' ').replace(/\b\w/g, char => char.toUpperCase()));
  const statusBadge = value => {
    const normalized = String(value || '').toLowerCase();
    const tone = {
      pending_admin: 'warning', pending: 'warning',
      active: 'success', approved: 'success',
      completed: 'primary',
      rejected: 'danger', declined: 'danger',
      cancelled: 'secondary',
    }[normalized] || 'secondary';
    return `<span class="badge text-bg-${tone}">${label(value)}</span>`;
  };
  const message = data => data?.message || Object.values(data?.errors || {}).flat().join(' ') || 'Action failed.';
  const formData = () => Object.fromEntries(new FormData(form).entries());
  const period = value => value ? `${new Date(2000, Number(value.month)-1, 1).toLocaleString(undefined,{month:'long'})} ${value.year} — ${Number(value.cutoff) === 1 ? '15th' : '30th'} Cutoff` : '—';

  function showTermsError(data) {
    termsError.textContent = message(data); termsError.classList.remove('d-none');
  }

  function syncActionState() {
    const approved = form.elements.agency_status.value === 'approved';
    form.elements.agency_approved_at.required = approved;
    activateButton.disabled = !approved || !hasAvailableStart || !startCutoff.value;
    previewButton.disabled = !hasAvailableStart || !startCutoff.value;
    activateButton.title = !approved ? 'Agency Status must be Approved before activation.' : (!hasAvailableStart ? 'Select an available unreleased payroll cutoff.' : '');
  }

  function syncCalculatorMode() {
    const termMode = mode.value === 'term';
    monthly.readOnly = termMode;
    term.readOnly = !termMode;
    monthly.required = !termMode;
    term.required = termMode;
    document.querySelector('[data-monthly-mode-help]').textContent = termMode ? 'Calculated from Official Total and Term.' : 'Enter the agency monthly amount.';
    document.querySelector('[data-term-mode-help]').textContent = termMode ? 'Enter the official number of months.' : 'Derived from the authoritative schedule.';
  }

  function scheduleTable(result) {
    let runningCents = 0;
    const totalCents = Math.round(Number(result.official_total_payable) * 100);
    const rows = (result.rows || []).map(row => {
      const amountCents = Math.round(Number(row.scheduled_amount) * 100);
      runningCents += amountCents;
      return `<tr><td>${row.cutoff_sequence}</td><td>${row.year}</td><td>${new Date(2000,row.month-1,1).toLocaleString(undefined,{month:'long'})}</td><td>${row.cutoff === 1 ? '15th' : '30th'}</td><td>${row.monthly_sequence}</td><td class="text-end">₱${money(row.scheduled_amount)}</td><td class="text-end">₱${money(runningCents/100)}</td><td class="text-end">₱${money(Math.max(0,totalCents-runningCents)/100)}</td></tr>`;
    }).join('');
    const difference = runningCents - totalCents;
    return `<div class="row g-2 mb-3"><div class="col-md-3"><strong>Monthly Amortization</strong><div>₱${money(result.official_monthly_amortization)}</div></div><div class="col-md-3"><strong>Term</strong><div>${result.month_count} month(s)</div></div><div class="col-md-3"><strong>Payroll Cutoffs</strong><div>${result.cutoff_count}</div></div><div class="col-md-3"><strong>Planned End</strong><div>${period(result.planned_end)}</div></div></div><div class="table-responsive" style="max-height:520px"><table class="table table-sm table-bordered align-middle"><thead class="table-light sticky-top"><tr><th>No.</th><th>Year</th><th>Month</th><th>Cutoff</th><th>Monthly Sequence</th><th class="text-end">Scheduled Amount</th><th class="text-end">Running Total</th><th class="text-end">Remaining After Payment</th></tr></thead><tbody>${rows}</tbody><tfoot class="table-light"><tr><th colspan="5">Total Scheduled</th><th class="text-end">₱${money(runningCents/100)}</th><th colspan="2"></th></tr><tr><th colspan="5">Official Total</th><th class="text-end">₱${money(totalCents/100)}</th><th colspan="2"></th></tr><tr><th colspan="5">Difference</th><th class="text-end">₱${money(difference/100)}</th><th colspan="2"></th></tr><tr><th colspan="5">Final Installment</th><th class="text-end">₱${money(result.final_payment)}</th><th colspan="2"></th></tr></tfoot></table></div>`;
  }

  function detailMarkup(row) {
    const attachments = row.attachments || [];
    const schedules = row.schedules || [];
    const summary = row.schedule_summary || {total_scheduled:0,official_total:row.official_total_payable || 0,difference:0};
    return `<div class="row g-3 mb-4"><div class="col-md-4"><strong>Employee</strong><div>${escapeHtml(row.employee)}</div></div><div class="col-md-4"><strong>Agency / Loan Type</strong><div>${escapeHtml(row.agency)} / ${escapeHtml(row.loan_type)}</div></div><div class="col-md-4"><strong>Status</strong><div>${label(row.status)} / ${label(row.agency_status)}</div></div><div class="col-md-4"><strong>Application Reference</strong><div>${escapeHtml(row.application_reference || '—')}</div></div><div class="col-md-4"><strong>Requested</strong><div>₱${money(row.requested_principal)}</div></div><div class="col-md-4"><strong>Department Approval</strong><div>${escapeHtml(row.department_approved_at || '—')} (${escapeHtml(row.department_approver || '—')})</div></div><div class="col-12"><strong>Employee Remarks</strong><div>${escapeHtml(row.employee_remarks || '—')}</div></div></div>
      <h6>Certification and Official Terms</h6><div class="row g-3 mb-4"><div class="col-md-3"><strong>Certification</strong><div>${escapeHtml(row.certification_reference || '—')}</div></div><div class="col-md-3"><strong>Agency Approval</strong><div>${escapeHtml(row.agency_approved_at || '—')}</div></div><div class="col-md-3"><strong>Official Reference</strong><div>${escapeHtml(row.official_loan_reference || '—')}</div></div><div class="col-md-3"><strong>Approved Principal</strong><div>${row.approved_principal == null ? '—' : `₱${money(row.approved_principal)}`}</div></div><div class="col-md-3"><strong>Official Total</strong><div>${row.official_total_payable == null ? '—' : `₱${money(row.official_total_payable)}`}</div></div><div class="col-md-3"><strong>Monthly</strong><div>${row.official_monthly_amortization == null ? '—' : `₱${money(row.official_monthly_amortization)}`}</div></div><div class="col-md-3"><strong>First Period</strong><div>${period(row.start)}</div></div><div class="col-md-3"><strong>Planned End</strong><div>${period(row.planned_end)}</div></div><div class="col-md-3"><strong>Paid</strong><div>₱${money(row.amount_paid)}</div></div><div class="col-md-3"><strong>Outstanding</strong><div>₱${money(row.outstanding_balance)}</div></div></div>
      <h6>Attachments</h6><div class="mb-4">${attachments.length ? attachments.map(file => `<a class="btn btn-outline-secondary btn-sm me-2 mb-2" href="${attachmentEndpoint(row.id,file.id)}"><i class="bi bi-paperclip"></i> ${escapeHtml(file.original_filename)}</a>`).join('') : '<span class="text-muted">No attachments.</span>'}</div>
      <h6>Amortization Schedule</h6><div class="table-responsive" style="max-height:480px"><table class="table table-sm table-bordered"><thead class="table-light sticky-top"><tr><th>No.</th><th>Payroll Period</th><th>Monthly Sequence</th><th class="text-end">Scheduled</th><th class="text-end">Running</th><th class="text-end">Remaining</th><th>Status</th></tr></thead><tbody>${schedules.map(item => `<tr><td>${item.cutoff_sequence}</td><td>${escapeHtml(item.period)}</td><td>${item.monthly_sequence}</td><td class="text-end">₱${money(item.scheduled_amount)}</td><td class="text-end">₱${money(item.running_total)}</td><td class="text-end">₱${money(item.remaining_after)}</td><td>${label(item.status_display)}</td></tr>`).join('') || '<tr><td colspan="7" class="text-center text-muted">No activated schedule yet.</td></tr>'}</tbody><tfoot class="table-light"><tr><th colspan="3">Total Scheduled / Official / Difference</th><th colspan="4">₱${money(summary.total_scheduled)} / ₱${money(summary.official_total)} / ₱${money(summary.difference)}</th></tr></tfoot></table></div>`;
  }

  function refreshGovernmentLoanTable() {
    const $ = window.jQuery;
    if (!$ || !$.fn || typeof $.fn.DataTable !== 'function' || !tableElement) return;
    if ($.fn.DataTable.isDataTable(tableElement)) $(tableElement).DataTable().destroy();

    const dataTable = $(tableElement).DataTable({
      paging: true,
      searching: true,
      ordering: true,
      lengthChange: true,
      autoWidth: false,
      dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
      pageLength: 10,
      lengthMenu: [10, 25, 50, 100],
      language: {
        emptyTable: 'No government loan applications found for the selected filters.',
        info: 'Showing _START_ to _END_ of _TOTAL_ entries',
        infoEmpty: 'Showing 0 to 0 of 0 entries',
        lengthMenu: '_MENU_ entries per page',
      },
      columnDefs: [
        { targets: 0, orderable: false, searchable: false, className: 'text-center' },
        { targets: 4, className: 'text-end' },
        { targets: 7, orderable: false, searchable: false, className: 'text-end' },
      ],
    });
    if (tableSearch) dataTable.search(tableSearch.value).draw();
  }

  async function load() {
    const query = new URLSearchParams({status: status.value, agency_status: agencyStatus.value});
    const data = await (await fetch(`${cfg.routes.list}?${query.toString()}`, {headers:{Accept:'application/json'}})).json();
    const rows = data.data || [];
    if (!rows.length) {
      body.innerHTML = '';
      refreshGovernmentLoanTable();
      return;
    }
    body.innerHTML = rows.map((row, index) => `<tr><td class="text-center text-muted">${index + 1}</td><td>${escapeHtml(row.employee || '')}</td><td>${escapeHtml(row.agency || '')}</td><td>${escapeHtml(row.loan_type || '')}</td><td class="text-end text-nowrap">₱${money(row.requested_principal)}</td><td>${statusBadge(row.status)}</td><td>${statusBadge(row.agency_status)}</td><td class="text-end text-nowrap"><button class="btn btn-outline-primary btn-sm" data-view="${row.id}">View Details</button> ${row.status === 'pending_admin' ? `<button class="btn btn-primary btn-sm" data-terms="${row.id}">Process</button> <button class="btn btn-outline-danger btn-sm" data-disapprove="${row.id}">Disapprove</button>` : ''}</td></tr>`).join('');
    refreshGovernmentLoanTable();
  }

  async function fetchDetail(id) {
    const response = await fetch(endpoint(cfg.routes.show,id), {headers:{Accept:'application/json'}});
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw data;
    return data.data;
  }

  function ensureSelectOption(select, value) {
    if (!value || [...select.options].some(option => option.value === String(value))) return;
    select.add(new Option(String(value), String(value)));
  }

  async function refreshAvailableCutoffs(preferredCutoff = null) {
    const id = document.querySelector('#governmentLoanAdminId').value;
    const year = form.elements.start_year.value;
    const month = form.elements.start_month.value;
    const frequency = form.elements.frequency.value;
    const previous = preferredCutoff ?? startCutoff.value;
    hasAvailableStart = false;
    startCutoff.disabled = true;
    startCutoff.innerHTML = '<option value="">Checking available cutoffs…</option>';
    startAvailability.textContent = 'Checking released payroll for this employee…';
    syncActionState();
    if (!id || !year || !month || !frequency) {
      startCutoff.innerHTML = '<option value="">Select year, month, and frequency</option>';
      startAvailability.textContent = 'Available cutoffs are checked against released employee payroll.';
      return;
    }
    const url = `${endpoint(cfg.routes.availableStartCutoffs,id)}?year=${encodeURIComponent(year)}&month=${encodeURIComponent(month)}&frequency=${encodeURIComponent(frequency)}`;
    const response = await fetch(url,{headers:{Accept:'application/json'}});
    const data = await response.json().catch(()=>({}));
    if(!response.ok){startCutoff.innerHTML='<option value="">Unable to load cutoffs</option>';startAvailability.textContent=message(data);syncActionState();return;}
    const options = data.data?.available_cutoffs || [];
    startCutoff.innerHTML = '<option value="">Select cutoff</option>' + options.map(item=>`<option value="${item.cutoff}">${escapeHtml(item.label)}</option>`).join('');
    hasAvailableStart = options.length > 0;
    startCutoff.disabled = !hasAvailableStart;
    if (options.some(item=>String(item.cutoff)===String(previous))) startCutoff.value=String(previous);
    else if (!preferredCutoff && options.length) startCutoff.value=String(options[0].cutoff);
    const released = data.data?.released_cutoffs || [];
    startAvailability.textContent = hasAvailableStart
      ? (released.length ? `Released cutoff(s) excluded: ${released.map(item=>item===1?'15th':'30th').join(', ')}.` : 'Both payroll cutoffs are currently available, subject to frequency.')
      : 'No available payroll cutoff remains for the selected month.';
    syncActionState();
    if (startCutoff.value) queuePreview(); else { latestSchedule=null; preview.textContent='Select an available payroll cutoff before previewing.'; }
  }

  async function fillForm(row) {
    form.reset();
    document.querySelector('#governmentLoanAdminId').value = row.id;
    ['agency_status','agency_approved_at','certification_reference','certification_remarks','official_loan_reference','approved_principal','official_total_payable','official_monthly_amortization','frequency','interest_rate_percent','interest_amount','fees','penalties','prior_balance'].forEach(name => {
      if (!form.elements[name]) return;
      if (row[name] != null) form.elements[name].value = row[name];
      else if (['fees','penalties','prior_balance'].includes(name)) form.elements[name].value = 0;
    });
    if (row.start) {
      ensureSelectOption(form.elements.start_year,row.start.year);
      form.elements.start_year.value=row.start.year;
      form.elements.start_month.value=row.start.month;
    }
    mode.value = 'monthly_amount';
    term.value = row.original_month_count ?? '';
    termsError.classList.add('d-none'); latestSchedule = null; syncCalculatorMode(); queueEstimate();
    await refreshAvailableCutoffs(row.start?.cutoff ?? null);
  }

  async function refreshPreview(showFull = false) {
    const values = formData();
    const required = [values.official_total_payable, values.frequency, values.start_year, values.start_month, values.start_cutoff, values.calculator_mode === 'term' ? values.term_months : values.official_monthly_amortization];
    if (!hasAvailableStart || required.some(value => value === '' || value == null)) { preview.textContent='Complete the schedule fields and select an available payroll cutoff.'; latestSchedule=null; return; }
    const response=await fetch(cfg.routes.preview,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf},body:JSON.stringify(values)});
    const data=await response.json().catch(()=>({}));
    if(!response.ok){preview.textContent=message(data);latestSchedule=null;if(response.status===422)refreshAvailableCutoffs(startCutoff.value);return;}
    latestSchedule=data.data;
    if (mode.value === 'term') monthly.value=data.data.official_monthly_amortization; else term.value=data.data.month_count;
    preview.innerHTML=`<strong>${data.data.month_count} months</strong> / <strong>${data.data.cutoff_count} cutoffs</strong>; planned end <strong>${period(data.data.planned_end)}</strong>; final installment <strong>₱${money(data.data.final_payment)}</strong>; exact total <strong>₱${money(data.data.official_total_payable)}</strong>.`;
    if(showFull){scheduleBody.innerHTML=scheduleTable(data.data);new bootstrap.Modal(document.querySelector('#governmentLoanScheduleModal')).show();}
  }

  async function refreshEstimate() {
    const values=formData();
    if (!values.approved_principal || values.interest_rate_percent === '') { estimatedTotal.textContent='—'; useEstimateButton.disabled=true; latestEstimate=null; return; }
    const response=await fetch(cfg.routes.estimate,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf},body:JSON.stringify(values)});
    const data=await response.json().catch(()=>({}));
    if(!response.ok){estimatedTotal.textContent=message(data);useEstimateButton.disabled=true;return;}
    latestEstimate=data.data; form.elements.interest_amount.value=data.data.interest; estimatedTotal.textContent=`₱${money(data.data.estimated_total)} (Principal ₱${money(data.data.principal)} + Interest ₱${money(data.data.interest)} + Fees ₱${money(data.data.fees)})`; useEstimateButton.disabled=false;
  }

  const queuePreview = () => { clearTimeout(previewTimer); previewTimer=setTimeout(()=>refreshPreview(false),300); };
  const queueEstimate = () => { clearTimeout(estimateTimer); estimateTimer=setTimeout(refreshEstimate,300); };

  status?.addEventListener('change', load);
  agencyStatus?.addEventListener('change', load);
  tableSearch?.addEventListener('input', () => {
    const $ = window.jQuery;
    if ($?.fn?.DataTable && tableElement && $.fn.DataTable.isDataTable(tableElement)) {
      $(tableElement).DataTable().search(tableSearch.value).draw();
    }
  });
  body?.addEventListener('click', async event => {
    const viewId=event.target.dataset.view; const termsId=event.target.dataset.terms; const disapproveId=event.target.dataset.disapprove;
    try {
      if(viewId){detailBody.innerHTML='<div class="text-center py-5 text-muted">Loading…</div>';new bootstrap.Modal(document.querySelector('#governmentLoanAdminDetailModal')).show();detailBody.innerHTML=detailMarkup(await fetchDetail(viewId));}
      if(termsId){await fillForm(await fetchDetail(termsId));new bootstrap.Modal(document.querySelector('#governmentLoanTermsModal')).show();}
      if(disapproveId){
        const confirmation=window.Swal?await Swal.fire({title:'Disapprove Government Loan?',input:'textarea',inputLabel:'Disapproval Reason',inputValidator:value=>!String(value||'').trim()?'A disapproval reason is required.':undefined,showCancelButton:true,confirmButtonText:'Disapprove',confirmButtonColor:'#dc3545'}):null;
        if(!confirmation?.isConfirmed)return;
        const response=await fetch(endpoint(cfg.routes.reject,disapproveId),{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf},body:JSON.stringify({rejection_reason:confirmation.value})});
        const data=await response.json().catch(()=>({}));
        if(!response.ok)throw data;
        await Swal.fire({icon:'success',title:data.message||'Government Loan disapproved.',timer:1800,showConfirmButton:false});
        await load();
      }
    } catch (data) { pageError.textContent=message(data);pageError.classList.remove('d-none'); }
  });
  mode.addEventListener('change',()=>{syncCalculatorMode();queuePreview();});
  form.elements.frequency.addEventListener('change',()=>refreshAvailableCutoffs());
  ['start_year','start_month'].forEach(name=>form.elements[name].addEventListener('change',()=>refreshAvailableCutoffs()));
  startCutoff.addEventListener('change',()=>{syncActionState();queuePreview();});
  ['official_total_payable','official_monthly_amortization','term_months'].forEach(name=>form.elements[name].addEventListener('input',queuePreview));
  ['approved_principal','interest_rate_percent','fees'].forEach(name=>form.elements[name].addEventListener('input',queueEstimate));
  form.elements.agency_status.addEventListener('change',syncActionState);
  useEstimateButton.addEventListener('click',()=>{if(!latestEstimate)return;form.elements.official_total_payable.value=latestEstimate.estimated_total;queuePreview();});
  document.querySelector('#governmentLoanPreviewButton')?.addEventListener('click',()=>refreshPreview(true));
  document.querySelector('#governmentLoanSaveButton')?.addEventListener('click', async () => {
    termsError.classList.add('d-none'); const id=document.querySelector('#governmentLoanAdminId').value;
    const response=await fetch(endpoint(cfg.routes.update,id),{method:'PUT',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf},body:JSON.stringify(formData())});
    const data=await response.json().catch(()=>({})); if(!response.ok){showTermsError(data);if(response.status===422)refreshAvailableCutoffs(startCutoff.value);return;} preview.textContent='Processing details saved. Agency approval and complete official terms are still required for activation.'; if(window.Swal) Swal.fire({icon:'success',title:'Processing details saved.',timer:1800,showConfirmButton:false}); await load();
  });
  form?.addEventListener('submit', async event => {
    event.preventDefault(); termsError.classList.add('d-none'); const id=document.querySelector('#governmentLoanAdminId').value;
    if(!hasAvailableStart || !startCutoff.value){showTermsError({message:'No available payroll cutoff remains for the selected month.'});return;}
    if(window.Swal){const confirmation=await Swal.fire({icon:'question',title:'Activate Government Loan?',html:`<div class="text-start">Official Total: <strong>₱${money(form.elements.official_total_payable.value)}</strong><br>Monthly Amortization: <strong>₱${money(monthly.value)}</strong><br>Start: <strong>${period({year:form.elements.start_year.value,month:form.elements.start_month.value,cutoff:startCutoff.value})}</strong><br><small>This will create the official amortization schedule.</small></div>`,showCancelButton:true,confirmButtonText:'Activate',cancelButtonText:'Cancel'});if(!confirmation.isConfirmed)return;}
    const response=await fetch(endpoint(cfg.routes.activate,id),{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf},body:JSON.stringify(formData())});
    const data=await response.json().catch(()=>({})); if(!response.ok){showTermsError(data);if(window.Swal)Swal.fire({icon:'error',title:'Unable to activate.',text:message(data)});if(response.status===422)refreshAvailableCutoffs(startCutoff.value);return;} bootstrap.Modal.getInstance(document.querySelector('#governmentLoanTermsModal'))?.hide(); if(window.Swal)await Swal.fire({icon:'success',title:'Government Loan activated successfully.'}); await load();
  });
  initializeLoanFilters();
  syncCalculatorMode(); syncActionState(); load();
})();
