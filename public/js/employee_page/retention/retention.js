const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
let retentionTransactionsTable = null;
let retentionWithdrawalsTable = null;
let retentionProjectedTable = null;
let retentionAuthorizationsTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function deductionDisplay(row) {
    return row?.deduction_method === 'percentage'
        ? `${Number(row.deduction_percentage || 0).toLocaleString(undefined, { maximumFractionDigits: 4 })}% of Gross Income`
        : money(row?.deduction_amount);
}

function authorizedDisplay(row) {
    return row?.deduction_method === 'percentage' ? 'No fixed target' : money(row?.authorized_amount);
}

function projectionDisplay(amount, percentage) {
    if (!percentage) return money(amount);
    return Number(amount || 0) > 0 ? `${percentage} — ${money(amount)}` : `${percentage} — Calculated at payroll`;
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { pending: 'warning', approved: 'info', rejected: 'danger', released: 'success', active: 'success', inactive: 'secondary', completed: 'success', posted: 'success', projected: 'secondary', deferred_minimum_take_home: 'warning', reversed: 'warning', stopped: 'dark' };
    const labels = { rejected: 'Disapproved', posted: 'Deducted', projected: 'Scheduled', deferred_minimum_take_home: 'Deferred — Minimum Take-Home', reversed: 'Reversed', stopped: 'Stopped', completed: 'Completed' };
    const fallback = String(status || '').replaceAll('_', ' ');
    const label = labels[status] || (fallback ? fallback.charAt(0).toUpperCase() + fallback.slice(1) : '');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label)}</span>`;
}

function sourceLabel(value) {
    return { admin_created: 'HR Filed', employee_filed: 'Employee Filed' }[value] || String(value || '-').replaceAll('_', ' ');
}

function adjustTable(table) {
    if (!table) return;
    table.columns.adjust();
    if (table.responsive && typeof table.responsive.recalc === 'function') table.responsive.recalc();
}

function request(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: { 'X-CSRF-TOKEN': CSRF },
        success: options.successCallback,
        error: options.errorCallback
    });
}

function validationError(xhr, fallback) {
    if (xhr?.status === 422) {
        const errors = xhr.responseJSON?.errors || {};
        const message = Object.values(errors).map(item => item?.[0]).filter(Boolean).join('<br>');
        Swal.fire('Validation Error', message || fallback, 'error');
        return;
    }

    Swal.fire('Error', xhr?.responseJSON?.message || fallback, 'error');
}

function initTables() {
    retentionTransactionsTable = $('#retentionTransactionsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No retention transactions found.' }
    });

    retentionWithdrawalsTable = $('#retentionWithdrawalsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No withdrawal requests found.' }
    });
    retentionProjectedTable = $('#retentionProjectedTable').DataTable({
        paging: true, searching: false, ordering: false, autoWidth: false,
        columns: [
            { data: 'installment' },
            { data: 'payroll_date' },
            { data: 'cutoff_label' },
            { data: 'semi_monthly_amount' },
            { data: 'monthly_amount' },
            { data: 'projected_total' },
            { data: 'authorization_count' },
            { data: 'status' }
        ],
        language: { emptyTable: 'No Retention deduction schedule is available.' }
    });
    retentionAuthorizationsTable = $('#retentionAuthorizationsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        columns: [
            { data: 'reference' },
            { data: 'source' },
            { data: 'authorized' },
            { data: 'deduction' },
            { data: 'coverage' },
            { data: 'deduction_weeks' },
            { data: 'contributed' },
            { data: 'remaining' },
            { data: 'status' },
            { data: 'actions', orderable: false, searchable: false }
        ],
        language: { emptyTable: 'No Retention authorizations found.' }
    });
}

function loadSummary() {
    request({
        method: 'GET',
        url: ROUTES.summary,
        successCallback: function (response) {
            const row = response.data || {};
            $('#retentionBalance').text(money(row.balance));
            $('#retentionPending').text(row.pending_requests || 0);
            $('#retentionWithdrawn').text(money(row.total_withdrawn));
            $('#retentionExpected15th').text(money(row.configured_15th_amount));
            $('#retentionExpectedMonthEnd').text(money(row.configured_month_end_amount));
            $('#retentionActiveAuthorizations').text(row.active_authorizations || 0);
        }
    });
}

function loadTransactions() {
    request({
        method: 'GET',
        url: ROUTES.transactions,
        successCallback: function (response) {
            retentionTransactionsTable.clear();
            (response.data || []).forEach(function (row) {
                retentionTransactionsTable.row.add([
                    escapeHtml(row.created_at || ''),
                    escapeHtml(String(row.transaction_type || '').replaceAll('_', ' ')),
                    escapeHtml(row.payroll_period_label || ''),
                    money(row.amount),
                    money(row.running_balance),
                    escapeHtml(row.remarks || '')
                ]);
            });
            retentionTransactionsTable.draw();
        }
    });
}

function loadWithdrawals() {
    request({
        method: 'GET',
        url: ROUTES.withdrawals,
        successCallback: function (response) {
            retentionWithdrawalsTable.clear();
            (response.data || []).forEach(function (row) {
                retentionWithdrawalsTable.row.add([
                    escapeHtml(row.created_at || ''),
                    money(row.requested_amount),
                    money(row.current_balance_at_request),
                    badge(row.status),
                    escapeHtml(row.request_reason || ''),
                    escapeHtml(row.rejection_reason || '')
                ]);
            });
            retentionWithdrawalsTable.draw();
        }
    });
}

function loadBreakdown() {
    request({ method: 'GET', url: ROUTES.breakdown, successCallback: function (response) {
        const data = response.data || {};
        $('#retentionProjectionSummary').text((data.projected || []).length ? 'Scheduled and completed payroll deductions across Retention authorizations.' : 'No Retention deduction schedule is available.');
        retentionProjectedTable.clear();
        (data.projected || []).forEach((row, index) => retentionProjectedTable.row.add({
            installment: index + 1,
            payroll_date: escapeHtml(row.payroll_date || ''),
            cutoff_label: escapeHtml(row.cutoff_label || ''),
            semi_monthly_amount: projectionDisplay(row.semi_monthly_amount, row.semi_monthly_percentage_display),
            monthly_amount: projectionDisplay(row.monthly_amount, row.monthly_percentage_display),
            projected_total: projectionDisplay(row.projected_total, row.percentage_display),
            authorization_count: row.authorization_count || 0,
            status: badge(row.status)
        }));
        retentionProjectedTable.draw();
    }});
}

function loadAuthorizations() {
    request({method:'GET',url:ROUTES.authorizations,successCallback:function(response){ retentionAuthorizationsTable.clear(); (response.data||[]).forEach(row=>retentionAuthorizationsTable.row.add({
        reference: escapeHtml(row.reference_no || '-'),
        source: escapeHtml(sourceLabel(row.request_origin)),
        authorized: authorizedDisplay(row),
        deduction: deductionDisplay(row),
        coverage: escapeHtml(row.coverage_label || '-'),
        deduction_weeks: escapeHtml(row.deduction_weeks || row.deduction_period_label || '-'),
        contributed: money(row.total_contributed),
        remaining: money(row.remaining_authorized),
        status: badge(row.stop_status === 'approved' ? 'stopped' : row.status),
        actions: `<button type="button" class="btn btn-sm btn-outline-primary btn-retention-auth-details" data-id="${row.setting_id}">View Details</button>`
    })); retentionAuthorizationsTable.draw(); }});
}

function showAuthorizationLegacy(id) {
    request({method:'GET',url:ROUTES.authorizationDetails.replace('__ID__',id),successCallback:function(response){const data=response.data||{};const a=data.authorization||{};const p=data.progress||{};const projected=(data.projected||[]).map(row=>{const percentage=row.deduction_method==='percentage';const method=percentage?`${row.deduction_percentage}% of Gross Income`:'Fixed amount per Cut-off';const amount=row.actual_amount!==null&&row.actual_amount!==undefined?money(row.actual_amount):(Number(row.deferred_amount||0)>0?money(row.deferred_amount):(percentage?'Calculated at payroll':money(row.amount)));return `<tr><td>${row.installment}</td><td>${escapeHtml(row.scheduled_date)}</td><td>${escapeHtml(row.payroll_cutoff)}</td><td>${escapeHtml(method)}</td><td>${escapeHtml(amount)}</td><td>${escapeHtml(percentage?'No fixed target':money(row.projected_remaining))}</td><td>${escapeHtml(row.status_display||row.status)}</td></tr>`;}).join('')||'<tr><td colspan="7">No deduction schedule is available.</td></tr>';const stop=(a.status==='active'&&a.stop_status!=='pending_manager'&&a.stop_status!=='pending_hr')?`<button type="button" class="btn btn-warning btn-request-retention-stop" data-id="${id}">Request to Stop Retention</button>`:'';$('#retentionAuthorizationDetailsBody').html(`<div class="row g-3 mb-3">${[['Reference',a.reference_no],['Authorized',authorizedDisplay(a)],['Deduction',deductionDisplay(a)],['Coverage',a.coverage_label],['Deduction Weeks',a.deduction_weeks||a.deduction_period_label||'-'],['Start Period',a.deduction_start_date],['Status',a.status],['Contributed',money(p.total_contributed)],['Remaining',a.deduction_method === 'percentage' ? 'No fixed target' : money(p.remaining_authorized)],['Employee-wide Available',money(p.employee_available_balance)]].map(x=>`<div class="col-md-4"><small class="text-muted">${x[0]}</small><div class="fw-semibold">${escapeHtml(x[1])}</div></div>`).join('')}</div><h6>Deduction Schedule</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>No.</th><th>Month / Cut-off</th><th>Cut-off</th><th>Method</th><th>Actual / Deferred Amount</th><th>Remaining</th><th>Status</th></tr></thead><tbody>${projected}</tbody></table></div><h6>Actual Payroll Deductions</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Amount</th><th>Run</th><th>Balance</th></tr></thead><tbody>${(data.actual||[]).map(row=>`<tr><td>${escapeHtml(row.date)}</td><td>${money(row.amount)}</td><td>${escapeHtml(row.payroll_run_key||'')}</td><td>${money(row.running_balance)}</td></tr>`).join('')||'<tr><td colspan="4">No actual payroll deductions have been posted.</td></tr>'}</tbody></table></div>${stop}`);$('#retentionAuthorizationDetailsModal').modal('show');}});
}

// Canonical employee-facing authorization details. Keep coverage and the
// normalized period selections visible instead of the legacy frequency text.
function showAuthorization(id) {
    request({method:'GET',url:ROUTES.authorizationDetails.replace('__ID__',id),successCallback:function(response){
        const data=response.data||{}; const a=data.authorization||{}; const p=data.progress||{};
        const projected=(data.projected||[]).map(row=>{
            const percentage=row.deduction_method==='percentage';
            const method=percentage?`${row.deduction_percentage}% of Gross Income`:'Fixed amount per Cut-off';
            const amount=row.actual_amount!==null&&row.actual_amount!==undefined?money(row.actual_amount):(Number(row.deferred_amount||0)>0?money(row.deferred_amount):(percentage?'Calculated at payroll':money(row.amount)));
            return `<tr><td>${row.installment}</td><td>${escapeHtml(row.scheduled_date)}</td><td>${escapeHtml(row.payroll_cutoff)}</td><td>${escapeHtml(method)}</td><td>${escapeHtml(amount)}</td><td>${escapeHtml(percentage?'No fixed target':money(row.projected_remaining))}</td><td>${escapeHtml(row.status_display||row.status)}</td></tr>`;
        }).join('')||'<tr><td colspan="7">No deduction schedule is available.</td></tr>';
        const stop=(a.status==='active'&&a.stop_status!=='pending_manager'&&a.stop_status!=='pending_hr')?`<button type="button" class="btn btn-warning btn-request-retention-stop" data-id="${id}">Request to Stop Retention</button>`:'';
        const details=[['Reference',a.reference_no],['Authorized',authorizedDisplay(a)],['Deduction',deductionDisplay(a)],['Coverage',a.coverage_label],['Deduction Weeks',a.deduction_weeks||a.deduction_period_label||'-'],['Start Period',a.deduction_start_date],['Status',a.status],['Contributed',money(p.total_contributed)],['Remaining',a.deduction_method==='percentage'?'No fixed target':money(p.remaining_authorized)],['Employee-wide Available',money(p.employee_available_balance)]];
        $('#retentionAuthorizationDetailsBody').html(`<div class="row g-3 mb-3">${details.map(x=>`<div class="col-md-4"><small class="text-muted">${x[0]}</small><div class="fw-semibold">${escapeHtml(x[1])}</div></div>`).join('')}</div><h6>Deduction Schedule</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>No.</th><th>Month / Cut-off</th><th>Cut-off</th><th>Method</th><th>Actual / Deferred Amount</th><th>Remaining</th><th>Status</th></tr></thead><tbody>${projected}</tbody></table></div><h6>Actual Payroll Deductions</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Amount</th><th>Run</th><th>Balance</th></tr></thead><tbody>${(data.actual||[]).map(row=>`<tr><td>${escapeHtml(row.date)}</td><td>${money(row.amount)}</td><td>${escapeHtml(row.payroll_run_key||'')}</td><td>${money(row.running_balance)}</td></tr>`).join('')||'<tr><td colspan="4">No actual payroll deductions have been posted.</td></tr>'}</tbody></table></div>${stop}`);
        $('#retentionAuthorizationDetailsModal').modal('show');
    }});
}

function showStopRequest(id) {
    request({ method: 'GET', url: ROUTES.authorizationDetails.replace('__ID__', id), successCallback: function (response) {
        const data = response.data || {};
        const a = data.authorization || {};
        const p = data.progress || {};
        $('#retentionStopSettingId').val(id);
        $('#retentionStopReason').val('').removeClass('is-invalid');
        $('#retentionStopConfirmed').prop('checked', false).removeClass('is-invalid');
        $('#retentionStopReasonError, #retentionStopConfirmedError').text('');
        $('#retentionStopRequestError').addClass('d-none').text('');
        $('#retentionStopAuthorizationSummary').html([
            ['Reference', a.reference_no], ['Authorized Amount', authorizedDisplay(a)],
            ['Deduction', deductionDisplay(a)], ['Coverage', a.coverage_label],
            ['Deduction Weeks', a.deduction_weeks || a.deduction_period_label || '-'], ['Start Period', a.deduction_start_date], ['Total Contributed', money(p.total_contributed)],
            ['Remaining Authorized', a.deduction_method === 'percentage' ? 'No fixed target' : money(p.remaining_authorized)], ['Status', a.status],
            ['Operations Manager', a.operations_manager || '-']
        ].map(item => `<div class="col-md-4"><small class="text-muted">${escapeHtml(item[0])}</small><div class="fw-semibold">${escapeHtml(item[1] ?? '-')}</div></div>`).join(''));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('retentionStopRequestModal')).show();
    }, errorCallback: function (xhr) { validationError(xhr, 'Unable to load this Retention authorization.'); } });
}

function submitStopRequest(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = $('#retentionStopSubmitButton');
    const reason = $('#retentionStopReason');
    const confirmed = $('#retentionStopConfirmed');
    reason.removeClass('is-invalid');
    confirmed.removeClass('is-invalid');
    $('#retentionStopReasonError, #retentionStopConfirmedError').text('');
    if (!form.checkValidity()) {
        if (!reason.val().trim()) { reason.addClass('is-invalid'); $('#retentionStopReasonError').text('A reason is required.'); }
        if (!confirmed.prop('checked')) { confirmed.addClass('is-invalid'); $('#retentionStopConfirmedError').text('Please confirm your understanding.'); }
        return;
    }

    button.prop('disabled', true).data('original-text', button.text()).html('<span class="spinner-border spinner-border-sm me-1"></span>Submitting...');
    request({
        method: 'POST',
        url: ROUTES.requestStop.replace('__ID__', $('#retentionStopSettingId').val()),
        data: { stop_reason: reason.val().trim(), confirmed: 1 },
        successCallback: function () {
            button.prop('disabled', false).text(button.data('original-text') || 'Submit Stop Retention Request');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('retentionStopRequestModal')).hide();
            Swal.fire('Submitted', 'Deductions continue until final HR approval.', 'success');
            loadSummary();
            loadAuthorizations();
            showAuthorization($('#retentionStopSettingId').val());
        },
        errorCallback: function (xhr) {
            button.prop('disabled', false).text(button.data('original-text') || 'Submit Stop Retention Request');
            const errors = xhr.responseJSON?.errors || {};
            if (errors.stop_reason?.[0]) { reason.addClass('is-invalid'); $('#retentionStopReasonError').text(errors.stop_reason[0]); }
            if (errors.confirmed?.[0]) { confirmed.addClass('is-invalid'); $('#retentionStopConfirmedError').text(errors.confirmed[0]); }
            if (xhr.status !== 422) validationError(xhr, 'Unable to submit Stop Retention Request.');
        }
    });
}

function reloadAll() {
    loadSummary();
    loadTransactions();
    loadWithdrawals();
    loadBreakdown();
    loadAuthorizations();
    $(document).on('click','.btn-retention-auth-details',function(){showAuthorization($(this).data('id'));});
    $(document).on('click', '.btn-request-retention-stop', function () { showStopRequest($(this).data('id')); });
    $('#retentionStopRequestForm').on('submit', submitStopRequest);
}

$(function () {
    initTables();
    reloadAll();
    $('#retentionTabs').on('shown.bs.tab', 'button[data-bs-toggle="tab"]', function (event) {
        const target = $(event.target).data('bs-target');
        const table = target === '#retentionTransactionsPane' ? retentionTransactionsTable
            : target === '#retentionAuthorizationsPane' ? retentionAuthorizationsTable
                : target === '#retentionWithdrawalsPane' ? retentionWithdrawalsTable : retentionProjectedTable;
        window.setTimeout(() => adjustTable(table), 0);
    });

});
