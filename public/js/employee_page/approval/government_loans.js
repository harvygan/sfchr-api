(() => {
  const cfg = window.governmentLoanApprovalConfig; if (!cfg) return;
  const body = document.querySelector('#governmentLoanApprovalTable tbody');
  const error = document.querySelector('#governmentLoanApprovalError');
  const detailBody = document.querySelector('#governmentLoanApprovalDetailBody');
  const endpoint = (url, id) => url.replace('__ID__', id);
  const attachmentEndpoint = (loanId, attachmentId) => cfg.routes.attachment.replace('__LOAN__', loanId).replace('__ATTACHMENT__', attachmentId);
  const money = value => Number(value || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
  const escapeHtml = value => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const showError = data => { error.textContent = data?.message || Object.values(data?.errors || {}).flat().join(' ') || 'Action failed.'; error.classList.remove('d-none'); };

  async function load() {
    const data = await (await fetch(cfg.routes.list, {headers:{Accept:'application/json'}})).json();
    body.innerHTML = (data.data || []).map(row => `<tr><td>${escapeHtml(row.employee || '')}</td><td>${escapeHtml(row.agency || '')}</td><td>${escapeHtml(row.loan_type || '')}</td><td>₱${money(row.requested_principal)}</td><td>${escapeHtml(row.application_date || '')}</td><td><button class="btn btn-outline-primary btn-sm" data-action="view" data-id="${row.id}">View Details</button> <button class="btn btn-success btn-sm" data-action="approve" data-id="${row.id}">Approve</button> <button class="btn btn-outline-danger btn-sm" data-action="reject" data-id="${row.id}">Disapprove</button></td></tr>`).join('');
  }

  body?.addEventListener('click', async event => {
    const {action, id} = event.target.dataset; if (!action) return; error.classList.add('d-none');
    if (action === 'view') {
      const response = await fetch(endpoint(cfg.routes.show, id), {headers:{Accept:'application/json'}});
      const data = await response.json().catch(() => ({}));
      if (!response.ok) { showError(data); return; }
      const row = data.data;
      const files = (row.attachments || []).map(file => `<a class="btn btn-outline-secondary btn-sm me-2 mb-2" href="${attachmentEndpoint(row.id, file.id)}"><i class="bi bi-paperclip"></i> ${escapeHtml(file.original_filename)}</a>`).join('') || '<span class="text-muted">No attachments.</span>';
      detailBody.innerHTML = `<dl class="row mb-3"><dt class="col-sm-4">Employee</dt><dd class="col-sm-8">${escapeHtml(row.employee)}</dd><dt class="col-sm-4">Agency / Loan Type</dt><dd class="col-sm-8">${escapeHtml(row.agency)} / ${escapeHtml(row.loan_type)}</dd><dt class="col-sm-4">Application Reference</dt><dd class="col-sm-8">${escapeHtml(row.application_reference || '—')}</dd><dt class="col-sm-4">Requested Amount</dt><dd class="col-sm-8">₱${money(row.requested_principal)}</dd><dt class="col-sm-4">Application Date</dt><dd class="col-sm-8">${escapeHtml(row.application_date)}</dd><dt class="col-sm-4">Filing Date</dt><dd class="col-sm-8">${escapeHtml(row.filed_at)}</dd><dt class="col-sm-4">Approver Source</dt><dd class="col-sm-8">${escapeHtml(String(row.department_approver_source || '—').replaceAll('_',' '))}</dd><dt class="col-sm-4">Employee Remarks</dt><dd class="col-sm-8">${escapeHtml(row.employee_remarks || '—')}</dd></dl><h6>Supporting Documents</h6>${files}<div class="alert alert-info mt-3 mb-0">Official agency terms are recorded by Admin after Department approval.</div>`;
      new bootstrap.Modal(document.querySelector('#governmentLoanApprovalDetailModal')).show();
      return;
    }
    let requestBody = null;
    if (action === 'approve' && window.Swal) {
      const confirmation = await Swal.fire({
        icon: 'question', title: 'Approve Government Loan Request?',
        text: 'You are about to endorse this Government Loan request for Admin processing.',
        showCancelButton: true, confirmButtonText: 'Approve', cancelButtonText: 'Cancel'
      });
      if (!confirmation.isConfirmed) return;
    }
    if (action === 'reject') {
      if (window.Swal) {
        const rejection = await Swal.fire({title:'Disapprove Government Loan Request?',input:'textarea',inputLabel:'Disapproval Reason',inputValidator:value=>!String(value||'').trim()?'A disapproval reason is required.':undefined,showCancelButton:true,confirmButtonText:'Disapprove',confirmButtonColor:'#dc3545'});
        if (!rejection.isConfirmed) return;
        requestBody = JSON.stringify({rejection_reason: rejection.value});
      } else {
        showError({message:'Disapproval requires the application confirmation dialog.'}); return;
      }
    }
    const response = await fetch(endpoint(cfg.routes[action], id), {method:'POST', headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf}, body:requestBody});
    const data = await response.json().catch(() => ({})); if (!response.ok) { showError(data); if(window.Swal)Swal.fire({icon:'error',title:'Unable to complete request.',text:data?.message || Object.values(data?.errors || {}).flat().join(' ')}); return; }
    if(window.Swal)await Swal.fire({icon:'success',title:action==='approve'?'Government Loan request approved.':'Government Loan request disapproved.',timer:1800,showConfirmButton:false});
    await load();
  });
  load();
})();
