(() => {
    'use strict';

    const config = window.governmentLoanApprovalConfig;
    if (!config) return;

    const table = $('#governmentLoanApprovalTable').DataTable({
        pageLength: 10,
        dom: "<'dt-scroll't><'dt-bottom'lip>",
        language: { emptyTable: 'No government loan requests found.' }
    });
    const error = document.querySelector('#governmentLoanApprovalError');
    const detailBody = document.querySelector('#governmentLoanApprovalDetailBody');
    const route = (url, id) => url.replace('__ID__', id);
    const attachmentRoute = (loanId, attachmentId) => config.routes.attachment
        .replace('__LOAN__', loanId)
        .replace('__ATTACHMENT__', attachmentId);
    const money = value => Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
    const escapeHtml = value => $('<div>').text(value ?? '').html();

    if ($.fn.select2 && !$('#governmentLoanApprovalStatus').hasClass('select2-hidden-accessible')) {
        $('#governmentLoanApprovalStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    const statusLabel = status => ({
        pending_department_approval: 'Pending',
        pending_admin: 'Approved',
        rejected: 'Disapproved',
        active: 'Active',
        completed: 'Completed',
        cancelled: 'Cancelled'
    }[status] || status || 'Unknown');

    const statusBadge = status => {
        const color = status === 'pending_department_approval'
            ? 'warning text-dark'
            : status === 'rejected'
                ? 'danger'
                : status === 'pending_admin'
                    ? 'success'
                    : 'secondary';

        return `<span class="badge rounded-pill bg-${color}">${escapeHtml(statusLabel(status))}</span>`;
    };

    const actions = row => {
        const buttons = [
            `<button class="btn btn-sm btn-outline-primary government-loan-view" data-action="view" data-id="${row.id}"><i class="bi bi-eye me-1"></i>View</button>`
        ];

        if (row.status === 'pending_department_approval') {
            buttons.push(`<button class="btn btn-sm btn-success" data-action="approve" data-id="${row.id}"><i class="bi bi-check-circle me-1"></i>Approve</button>`);
            buttons.push(`<button class="btn btn-sm btn-outline-danger" data-action="reject" data-id="${row.id}"><i class="bi bi-x-circle me-1"></i>Disapprove</button>`);
        }

        return buttons.join(' ');
    };

    const showError = data => {
        if (!error) return;
        error.textContent = data?.message || Object.values(data?.errors || {}).flat().join(' ') || 'Action failed.';
        error.classList.remove('d-none');
    };

    async function load() {
        try {
            error?.classList.add('d-none');
            const query = new URLSearchParams({
                status: $('#governmentLoanApprovalStatus').val() || 'pending'
            });
            const response = await fetch(`${config.routes.list}?${query}`, {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (!response.ok) throw data;

            table.clear();
            (data.data || []).forEach(row => table.row.add([
                escapeHtml(row.employee || ''),
                escapeHtml(row.agency || ''),
                escapeHtml(row.loan_type || ''),
                `PHP ${money(row.requested_principal)}`,
                escapeHtml(row.application_date || ''),
                actions(row)
            ]));
            table.draw();
        } catch (requestError) {
            table.clear().draw();
            showError(requestError);
        }
    }

    async function showDetails(id) {
        try {
            const response = await fetch(route(config.routes.show, id), {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                showError(data);
                return;
            }

            const row = data.data;
            const files = (row.attachments || []).map(file => `
                <a class="btn btn-outline-secondary btn-sm me-2 mb-2" href="${attachmentRoute(row.id, file.id)}">
                    <i class="bi bi-paperclip me-1"></i>${escapeHtml(file.original_filename)}
                </a>
            `).join('') || '<span class="text-muted">No attachments.</span>';

            detailBody.innerHTML = `
                <dl class="row mb-3">
                    <dt class="col-sm-4">Employee</dt><dd class="col-sm-8">${escapeHtml(row.employee)}</dd>
                    <dt class="col-sm-4">Agency / Loan Type</dt><dd class="col-sm-8">${escapeHtml(row.agency)} / ${escapeHtml(row.loan_type)}</dd>
                    <dt class="col-sm-4">Application Reference</dt><dd class="col-sm-8">${escapeHtml(row.application_reference || '—')}</dd>
                    <dt class="col-sm-4">Requested Amount</dt><dd class="col-sm-8">PHP ${money(row.requested_principal)}</dd>
                    <dt class="col-sm-4">Application Date</dt><dd class="col-sm-8">${escapeHtml(row.application_date)}</dd>
                    <dt class="col-sm-4">Filing Date</dt><dd class="col-sm-8">${escapeHtml(row.filed_at)}</dd>
                    <dt class="col-sm-4">Status</dt><dd class="col-sm-8">${statusBadge(row.status)}</dd>
                    <dt class="col-sm-4">Approver Source</dt><dd class="col-sm-8">${escapeHtml(String(row.department_approver_source || '—').replaceAll('_', ' '))}</dd>
                    <dt class="col-sm-4">Employee Remarks</dt><dd class="col-sm-8">${escapeHtml(row.employee_remarks || '—')}</dd>
                </dl>
                <h6>Supporting Documents</h6>
                ${files}
                <div class="alert alert-info mt-3 mb-0">Official agency terms are recorded by Admin after Department approval.</div>
            `;

            bootstrap.Modal.getOrCreateInstance(document.querySelector('#governmentLoanApprovalDetailModal')).show();
        } catch (requestError) {
            showError(requestError);
        }
    }

    $('#governmentLoanApprovalTable tbody').on('click', '[data-action]', async function () {
        const action = this.dataset.action;
        const id = this.dataset.id;
        error?.classList.add('d-none');

        if (action === 'view') {
            await showDetails(id);
            return;
        }

        let requestBody = null;
        if (action === 'approve' && window.Swal) {
            const confirmation = await Swal.fire({
                icon: 'question',
                title: 'Approve Government Loan Request?',
                text: 'You are about to endorse this Government Loan request for Admin processing.',
                showCancelButton: true,
                confirmButtonText: 'Approve',
                cancelButtonText: 'Cancel'
            });
            if (!confirmation.isConfirmed) return;
        }

        if (action === 'reject') {
            const rejection = await Swal.fire({
                title: 'Disapprove Government Loan Request?',
                input: 'textarea',
                inputLabel: 'Disapproval Reason',
                inputValidator: value => !String(value || '').trim() ? 'A disapproval reason is required.' : undefined,
                showCancelButton: true,
                confirmButtonText: 'Disapprove',
                confirmButtonColor: '#dc3545'
            });
            if (!rejection.isConfirmed) return;
            requestBody = JSON.stringify({ rejection_reason: rejection.value });
        }

        try {
            const response = await fetch(route(config.routes[action], id), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': config.csrf
                },
                body: requestBody
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw data;

            if (window.Swal) {
                await Swal.fire({
                    icon: 'success',
                    title: action === 'approve' ? 'Government Loan request approved.' : 'Government Loan request disapproved.',
                    timer: 1800,
                    showConfirmButton: false
                });
            }
            await load();
        } catch (requestError) {
            showError(requestError);
            if (window.Swal) {
                Swal.fire({
                    icon: 'error',
                    title: 'Unable to complete request.',
                    text: requestError?.message || 'Please try again.'
                });
            }
        }
    });

    $('#governmentLoanApprovalStatus').on('change', load);
    $('#governmentLoanApprovalSearch').on('input', function () {
        table.search(this.value).draw();
    });

    load();
})();
