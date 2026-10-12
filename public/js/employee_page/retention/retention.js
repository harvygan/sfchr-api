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

function badge(status, displayLabel = null) {
    const colors = { pending: 'warning', approved: 'info', rejected: 'danger', released: 'success', active: 'success', inactive: 'secondary', completed: 'success', posted: 'success', projected: 'secondary', projected_with_carryover: 'info', deferred_higher_priority: 'warning', deferred_multiple_constraints: 'warning', deferred_payroll_constraint: 'warning', deferred_minimum_take_home: 'warning', partially_deferred: 'warning', reversed: 'warning', stopped: 'dark' };
    const labels = { rejected: 'Disapproved', posted: 'Deducted', projected: 'Scheduled', projected_with_carryover: 'Scheduled + Carried Forward', deferred_minimum_take_home: 'Deferred — Minimum Take-Home', reversed: 'Reversed', stopped: 'Stopped', completed: 'Completed' };
    const fallback = String(status || '').replaceAll('_', ' ');
    const label = displayLabel || { ended: 'Ended', cancelled: 'Cancelled' }[status] || labels[status] || (fallback ? fallback.charAt(0).toUpperCase() + fallback.slice(1) : '');
    const color = { ended: 'dark', cancelled: 'secondary' }[status] || colors[status] || 'secondary';
    return `<span class="badge bg-${color}">${escapeHtml(label)}</span>`;
}

function sourceLabel(value) {
    return { admin_created: 'HR Filed', employee_filed: 'Employee Filed' }[value] || String(value || '-').replaceAll('_', ' ');
}

function retentionAuthorizationActions(row) {
    const settingId = escapeHtml(row.setting_id || '');
    const requestId = escapeHtml(row.id || '');
    const stopStatus = String(row.stop_status || '').toLowerCase();
    const canRequestStop = String(row.status || '').toLowerCase() === 'active'
        && !['pending', 'pending_manager', 'pending_hr', 'approved'].includes(stopStatus);

    return `
        <div class="retention-table-actions">
            <button type="button"
                    class="btn btn-sm btn-outline-primary retention-table-action-btn btn-retention-auth-details"
                    data-setting-id="${settingId}"
                    data-request-id="${requestId}"
                    title="View authorization details"
                    aria-label="View authorization details">
                <i class="fas fa-eye" aria-hidden="true"></i>
            </button>
            ${canRequestStop ? `
                <button type="button"
                        class="btn btn-sm btn-outline-warning retention-table-action-btn btn-request-retention-stop"
                        data-id="${settingId}"
                        title="Request to stop retention"
                        aria-label="Request to stop retention">
                    <i class="fas fa-pause-circle" aria-hidden="true"></i>
                </button>` : ''}
        </div>`;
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

function setupRetentionTableControls(table, tableId) {
    const $lengthHost = $(`[data-retention-table-length="${tableId}"]`);
    const $info = $(`[data-retention-table-info="${tableId}"]`);
    const $pagination = $(`[data-retention-table-pagination="${tableId}"]`);
    const lengthValues = [10, 25, 50, 100];

    const $lengthSelect = $('<select>', {
        class: 'form-select form-select-sm retention-table-length-select',
        'aria-label': 'Entries per page'
    });

    lengthValues.forEach(function (value) {
        $lengthSelect.append($('<option>', { value: value, text: value }));
    });

    $lengthHost.empty().append(
        $('<label>', { class: 'mb-0 d-inline-flex align-items-center gap-2' })
            .append($lengthSelect)
            .append($('<span>', { text: 'entries per page' }))
    );

    $lengthSelect.on('change', function () {
        table.page.len(Number(this.value)).draw();
    });

    function pageButton(label, page, disabled, active, ariaLabel) {
        const $button = $('<button>', {
            type: 'button',
            class: active ? 'active' : '',
            text: label,
            'aria-label': ariaLabel || label,
            disabled: disabled
        });

        if (!disabled && !active) {
            $button.on('click', function () {
                table.page(page).draw('page');
            });
        }

        return $button;
    }

    function drawControls() {
        const info = table.page.info();
        const total = Number(info.recordsDisplay || 0);
        const start = total ? info.start + 1 : 0;
        const end = total ? info.end : 0;

        $info.text(`Showing ${start} to ${end} of ${total} entries`);
        $lengthSelect.val(String(info.length));

        $pagination.empty();
        const currentPage = Number(info.page || 0);
        const pageCount = Number(info.pages || 0);

        $pagination
            .append(pageButton('\u00AB', 0, pageCount === 0 || currentPage === 0, false, 'First page'))
            .append(pageButton('\u2039', currentPage - 1, pageCount === 0 || currentPage === 0, false, 'Previous page'));

        if (pageCount > 0) {
            const pages = [];
            if (pageCount <= 5) {
                for (let page = 0; page < pageCount; page += 1) pages.push(page);
            } else {
                pages.push(0);
                if (currentPage > 2) pages.push('ellipsis-start');
                for (let page = Math.max(1, currentPage - 1); page <= Math.min(pageCount - 2, currentPage + 1); page += 1) {
                    pages.push(page);
                }
                if (currentPage < pageCount - 3) pages.push('ellipsis-end');
                pages.push(pageCount - 1);
            }

            pages.forEach(function (page) {
                if (typeof page !== 'number') {
                    $pagination.append($('<span>', { class: 'px-1 text-muted', text: '\u2026' }));
                    return;
                }

                $pagination.append(pageButton(String(page + 1), page, false, page === currentPage, `Page ${page + 1}`));
            });
        }

        $pagination
            .append(pageButton('\u203A', currentPage + 1, pageCount === 0 || currentPage >= pageCount - 1, false, 'Next page'))
            .append(pageButton('\u00BB', pageCount - 1, pageCount === 0 || currentPage >= pageCount - 1, false, 'Last page'));
    }

    table.on('draw', drawControls);
    drawControls();
}

function activeRetentionTable() {
    const target = $('#retentionTabs .nav-link.active').data('bs-target');

    if (target === '#retentionAuthorizationsPane') return retentionAuthorizationsTable;
    if (target === '#retentionWithdrawalsPane') return retentionWithdrawalsTable;
    if (target === '#retentionProjectedPane') return retentionProjectedTable;

    return retentionTransactionsTable;
}

function setupRetentionGlobalSearch() {
    $('#retentionGlobalSearch').on('input', function () {
        const table = activeRetentionTable();
        if (table) table.search(this.value).draw();
    });
}

function initTables() {
    const tableOptions = {
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        dom: "<'dt-scroll'tr>",
        language: {
            search: 'Search:'
        }
    };

    retentionTransactionsTable = $('#retentionTransactionsTable').DataTable({
        ...tableOptions,
        language: { ...tableOptions.language, emptyTable: 'No payroll retention transactions have been posted yet.' }
    });
    window.LeaveCreditDataTableFooter?.bind(retentionTransactionsTable);

    retentionWithdrawalsTable = $('#retentionWithdrawalsTable').DataTable({
        ...tableOptions,
        language: { ...tableOptions.language, emptyTable: 'No withdrawal requests found.' }
    });
    window.LeaveCreditDataTableFooter?.bind(retentionWithdrawalsTable);

    retentionProjectedTable = $('#retentionProjectedTable').DataTable({
        ...tableOptions,
        columns: [
            { data: 'installment' },
            { data: 'payroll_date' },
            { data: 'cutoff_label' },
            { data: 'semi_monthly_amount' },
            { data: 'monthly_amount' },
            { data: 'deferred_amount' },
            { data: 'carryover_amount' },
            { data: 'projected_total' },
            { data: 'authorization_count' },
            { data: 'status' }
        ],
        language: { ...tableOptions.language, emptyTable: 'No Retention deduction schedule is available.' }
    });
    window.LeaveCreditDataTableFooter?.bind(retentionProjectedTable);

    retentionAuthorizationsTable = $('#retentionAuthorizationsTable').DataTable({
        ...tableOptions,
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
        language: { ...tableOptions.language, emptyTable: 'No Retention authorizations found.' }
    });
    window.LeaveCreditDataTableFooter?.bind(retentionAuthorizationsTable);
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
        retentionProjectedTable.clear();
        (data.projected || []).forEach((row, index) => retentionProjectedTable.row.add({
            installment: index + 1,
            payroll_date: escapeHtml(row.payroll_date || ''),
            cutoff_label: escapeHtml(row.cutoff_label || ''),
            semi_monthly_amount: projectionDisplay(row.semi_monthly_amount, row.semi_monthly_percentage_display),
            monthly_amount: projectionDisplay(row.monthly_amount, row.monthly_percentage_display),
            deferred_amount: money(row.deferred_amount),
            carryover_amount: money(row.carryover_amount),
            projected_total: projectionDisplay(row.projected_total, row.percentage_display),
            authorization_count: row.authorization_count || 0,
            status: badge(row.status, row.status_display)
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
        actions: retentionAuthorizationActions(row)
    })); retentionAuthorizationsTable.draw(); }});
}

function showAuthorizationLegacy(id) {
    request({method:'GET',url:ROUTES.authorizationDetails.replace('__ID__',id),successCallback:function(response){const data=response.data||{};const a=data.authorization||{};const p=data.progress||{};const projected=(data.projected||[]).map(row=>{const percentage=row.deduction_method==='percentage';const method=percentage?`${row.deduction_percentage}% of Gross Income`:'Fixed amount per Cut-off';const amount=row.actual_amount!==null&&row.actual_amount!==undefined?money(row.actual_amount):(Number(row.deferred_amount||0)>0?money(row.deferred_amount):(percentage?'Calculated at payroll':money(row.amount)));return `<tr><td>${row.installment}</td><td>${escapeHtml(row.scheduled_date)}</td><td>${escapeHtml(row.payroll_cutoff)}</td><td>${escapeHtml(method)}</td><td>${escapeHtml(amount)}</td><td>${escapeHtml(percentage?'No fixed target':money(row.projected_remaining))}</td><td>${escapeHtml(row.status_display||row.status)}</td></tr>`;}).join('')||'<tr><td colspan="7">No deduction schedule is available.</td></tr>';$('#retentionAuthorizationDetailsBody').html(`<div class="row g-3 mb-3">${[['Reference',a.reference_no],['Authorized',authorizedDisplay(a)],['Deduction',deductionDisplay(a)],['Coverage',a.coverage_label],['Deduction Weeks',a.deduction_weeks||a.deduction_period_label||'-'],['Start Period',a.deduction_start_date],['Status',a.status],['Contributed',money(p.total_contributed)],['Remaining',a.deduction_method === 'percentage' ? 'No fixed target' : money(p.remaining_authorized)],['Employee-wide Available',money(p.employee_available_balance)]].map(x=>`<div class="col-md-4"><small class="text-muted">${x[0]}</small><div class="fw-semibold">${escapeHtml(x[1])}</div></div>`).join('')}</div><h6>Deduction Schedule</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>No.</th><th>Month / Cut-off</th><th>Cut-off</th><th>Method</th><th>Actual / Deferred Amount</th><th>Remaining</th><th>Status</th></tr></thead><tbody>${projected}</tbody></table></div><h6>Actual Payroll Deductions</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Amount</th><th>Run</th><th>Balance</th></tr></thead><tbody>${(data.actual||[]).map(row=>`<tr><td>${escapeHtml(row.date)}</td><td>${money(row.amount)}</td><td>${escapeHtml(row.payroll_run_key||'')}</td><td>${money(row.running_balance)}</td></tr>`).join('')||'<tr><td colspan="4">No actual payroll deductions have been posted.</td></tr>'}</tbody></table></div>`);$('#retentionAuthorizationDetailsModal').modal('show');}});
}

function retentionDetailsCardHeader(title, subtitle, icon) {
    return `
        <div class="retention-details-card-header">
            <div class="retention-details-card-icon"><i class="fas ${icon}" aria-hidden="true"></i></div>
            <div>
                <h6 class="retention-details-card-title">${escapeHtml(title)}</h6>
                <small class="retention-details-card-subtitle">${escapeHtml(subtitle)}</small>
            </div>
        </div>`;
}

function retentionDetailsCard(title, subtitle, icon, body, className = '') {
    return `
        <section class="retention-details-card ${className}">
            ${retentionDetailsCardHeader(title, subtitle, icon)}
            <div class="retention-details-card-body">${body}</div>
        </section>`;
}

function retentionDetailsInfo(label, value, className = '') {
    const displayValue = value === null || value === undefined || String(value).trim() === '' ? '-' : value;
    return `
        <div class="retention-details-info-item ${className}">
            <div class="retention-details-info-label">${escapeHtml(label)}</div>
            <div class="retention-details-info-value">${displayValue}</div>
        </div>`;
}

// Canonical employee-facing authorization details. Keep coverage and the
// normalized period selections visible instead of the legacy frequency text.
function showAuthorization(settingId, requestId) {
    const hasSetting = Number(settingId || 0) > 0;
    const id = hasSetting ? settingId : requestId;
    const detailsRoute = hasSetting ? ROUTES.authorizationDetails : ROUTES.requestAuthorizationDetails;

    if (!id || !detailsRoute) {
        validationError(null, 'This retention authorization has no detail record available.');
        return;
    }

    request({method:'GET',url:detailsRoute.replace('__ID__',id),successCallback:function(response){
        const data=response.data||{}; const a=data.authorization||{}; const p=data.progress||{};
        const authorizationStatus = a.stop_status === 'approved' ? 'stopped' : (a.status || 'pending');
        const employeeName = a.employee_name || CFG.employeeName || 'Employee';
        const authorizationMeta = [a.coverage_label, a.deduction_frequency_label].filter(Boolean).join(' • ');
        const projected=(data.projected||[]).map(row=>{
            const percentage=row.deduction_method==='percentage';
            const method=percentage?`${row.deduction_percentage}% of Gross Income`:'Fixed amount per Cut-off';
            const carryover=Number(row.carryover_amount||0);
            const amount=row.actual_amount!==null&&row.actual_amount!==undefined?money(row.actual_amount):(Number(row.deferred_amount||0)>0?money(row.deferred_amount):(percentage?'Calculated at payroll':money(row.amount)));
            const projectedTotal=row.projected_total!==null&&row.projected_total!==undefined?money(row.projected_total):(percentage?(carryover>0?`Calculated at payroll + ${money(carryover)}`:'Calculated at payroll'):'-');
            return `<tr><td>${escapeHtml(row.installment)}</td><td>${escapeHtml(row.scheduled_date)}</td><td>${escapeHtml(row.payroll_cutoff)}</td><td>${escapeHtml(method)}</td><td>${escapeHtml(amount)}</td><td>${money(row.deferred_amount)}</td><td>${money(carryover)}</td><td>${escapeHtml(projectedTotal)}</td><td>${escapeHtml(percentage?'No fixed target':money(row.projected_remaining))}</td><td>${escapeHtml(row.status_display||row.status)}</td></tr>`;
        }).join('')||'<tr><td colspan="10">No deduction schedule is available.</td></tr>';
        const actualRows=(data.actual||[]).map(row=>`<tr><td>${escapeHtml(row.date)}</td><td>${money(row.amount)}</td><td>${escapeHtml(row.payroll_run_key||'')}</td><td>${money(row.running_balance)}</td></tr>`).join('')||'<tr><td colspan="4" class="retention-details-empty">No actual payroll deductions have been posted.</td></tr>';

        const detailsBody = $('#retentionAuthorizationDetailsBody');
        detailsBody.empty().html(`
            <div class="retention-details-hero">
                <div class="retention-details-hero-main">
                    <div class="retention-details-avatar"><i class="fas fa-piggy-bank" aria-hidden="true"></i></div>
                    <div>
                        <div class="retention-details-eyebrow">Retention Authorization</div>
                        <div class="retention-details-person-name">${escapeHtml(employeeName)}</div>
                        <h3 class="retention-details-reference">${escapeHtml(a.reference_no || 'Authorization')}</h3>
                        <div class="retention-details-meta">${escapeHtml(authorizationMeta || 'Payroll retention deduction')}</div>
                    </div>
                </div>
                <div class="retention-details-hero-status">
                    ${badge(authorizationStatus)}
                    <small>Current authorization status</small>
                </div>
            </div>

            <div class="retention-details-content-grid">
                ${retentionDetailsCard('Authorization information', 'How this payroll deduction is configured', 'fa-file-alt', `
                    <div class="retention-details-info-grid">
                        ${retentionDetailsInfo('Reference', escapeHtml(a.reference_no))}
                        ${retentionDetailsInfo('Deduction method', escapeHtml(deductionDisplay(a)))}
                        ${retentionDetailsInfo('Coverage', escapeHtml(a.coverage_label))}
                        ${retentionDetailsInfo('Deduction weeks', escapeHtml(a.deduction_weeks || a.deduction_period_label || '-'))}
                        ${retentionDetailsInfo('Start period', escapeHtml(a.deduction_start_date))}
                        ${retentionDetailsInfo('Start mode', a.start_period_mode === 'manual' ? 'Manual selection' : 'Automatic from payroll state')}
                        ${retentionDetailsInfo('Source', escapeHtml(a.request_origin === 'employee_filed' ? 'Employee Filed' : 'HR Filed'))}
                        ${retentionDetailsInfo('Operations manager', escapeHtml(a.operations_manager || '-'), 'retention-details-info-item--wide')}
                    </div>
                `)}

                ${retentionDetailsCard('Payroll activity', 'Current deduction progress and approval context', 'fa-chart-line', `
                    <div class="retention-details-info-grid">
                        ${retentionDetailsInfo('Status', escapeHtml(authorizationStatus))}
                        ${retentionDetailsInfo('Successful deductions', escapeHtml(p.successful_deductions || 0))}
                        ${retentionDetailsInfo('Last deduction', escapeHtml(p.last_successful_deduction || '-'))}
                        ${retentionDetailsInfo('Employee-wide available', money(p.employee_available_balance))}
                        ${retentionDetailsInfo('Contributed', money(p.total_contributed))}
                        ${retentionDetailsInfo('Remaining', a.deduction_method === 'percentage' ? 'No fixed target' : money(p.remaining_authorized))}
                    </div>
                `)}
            </div>

            <section class="retention-details-card">
                ${retentionDetailsCardHeader('Deduction schedule', 'Scheduled payroll periods for this authorization', 'fa-calendar-alt')}
                <div class="retention-details-table-wrap retention-details-table-wrap--schedule table-responsive">
                    <table class="table table-hover retention-details-table">
                        <thead><tr><th>No.</th><th>Month / Cut-off</th><th>Cut-off</th><th>Method</th><th>Actual / Scheduled</th><th>Deferred Amount</th><th>Carryover Added</th><th>Projected Total</th><th>Remaining</th><th>Status</th></tr></thead>
                        <tbody>${projected}</tbody>
                    </table>
                </div>
            </section>

            <section class="retention-details-card">
                ${retentionDetailsCardHeader('Actual payroll deductions', 'Posted deductions from completed payroll runs', 'fa-money-check-alt')}
                <div class="retention-details-table-wrap retention-details-table-wrap--actual table-responsive">
                    <table class="table table-hover retention-details-table" style="min-width: 620px;">
                        <thead><tr><th>Date</th><th>Amount</th><th>Payroll run</th><th>Running balance</th></tr></thead>
                        <tbody>${actualRows}</tbody>
                    </table>
                </div>
            </section>
            `);
        $('#retentionAuthorizationDetailsModal').modal('show');
    }, errorCallback: function (xhr) {
        validationError(xhr, 'Unable to load this retention authorization.');
    }});
}

function showStopRequest(id) {
    request({ method: 'GET', url: ROUTES.authorizationDetails.replace('__ID__', id), successCallback: function (response) {
        const data = response.data || {};
        const a = data.authorization || {};
        const p = data.progress || {};
        const employeeName = a.employee_name || CFG.employeeName || 'Employee';
        const authorizationMeta = [a.coverage_label, a.deduction_frequency_label].filter(Boolean).join(' • ');
        $('#retentionStopSettingId').val(id);
        $('#retentionStopReason').val('').removeClass('is-invalid');
        $('#retentionStopConfirmed').prop('checked', false).removeClass('is-invalid');
        $('#retentionStopReasonError, #retentionStopConfirmedError').text('');
        $('#retentionStopRequestError').addClass('d-none').text('');
        $('#retentionStopAuthorizationSummary').html(`
            <div class="retention-stop-hero">
                <div class="retention-stop-hero-main">
                    <div class="retention-stop-avatar"><i class="fas fa-piggy-bank" aria-hidden="true"></i></div>
                    <div>
                        <div class="retention-stop-eyebrow">Retention authorization</div>
                        <div class="retention-stop-person-name">${escapeHtml(employeeName)}</div>
                        <div class="retention-stop-reference">${escapeHtml(a.reference_no || 'Authorization')}</div>
                        <div class="retention-stop-meta">${escapeHtml(authorizationMeta || 'Payroll retention deduction')}</div>
                    </div>
                </div>
                <div class="retention-stop-hero-status">
                    <span class="retention-stop-status-pill">${escapeHtml(a.status || 'active')}</span>
                    <small>Current authorization status</small>
                </div>
            </div>
            <div class="retention-stop-summary-grid">
                ${[
                    ['Authorized amount', authorizedDisplay(a)], ['Deduction', deductionDisplay(a)], ['Coverage', a.coverage_label],
                    ['Deduction weeks', a.deduction_weeks || a.deduction_period_label || '-'], ['Start period', a.deduction_start_date], ['Total contributed', money(p.total_contributed)],
                    ['Remaining authorized', a.deduction_method === 'percentage' ? 'No fixed target' : money(p.remaining_authorized)], ['Operations manager', a.operations_manager || '-']
                ].map(item => `<div class="retention-stop-summary-item"><div class="retention-stop-summary-label">${escapeHtml(item[0])}</div><div class="retention-stop-summary-value">${escapeHtml(item[1] ?? '-')}</div></div>`).join('')}
            </div>`);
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
    $(document).on('click','.btn-retention-auth-details',function(){showAuthorization($(this).data('setting-id'), $(this).data('request-id'));});
    $(document).on('click', '.btn-request-retention-stop', function () { showStopRequest($(this).data('id')); });
    $('#retentionStopRequestForm').on('submit', submitStopRequest);
    $('#retentionAuthorizationDetailsModal').on('shown.bs.modal', function () {
        const body = this.querySelector('.modal-body');
        if (body) body.scrollTop = 0;
    });
}

$(function () {
    initTables();
    setupRetentionGlobalSearch();
    reloadAll();
    $('#retentionTabs').on('shown.bs.tab', 'button[data-bs-toggle="tab"]', function (event) {
        const target = $(event.target).data('bs-target');
        const table = target === '#retentionTransactionsPane' ? retentionTransactionsTable
            : target === '#retentionAuthorizationsPane' ? retentionAuthorizationsTable
                : target === '#retentionWithdrawalsPane' ? retentionWithdrawalsTable : retentionProjectedTable;
        $('#retentionGlobalSearch').val(table ? table.search() : '');
        window.setTimeout(() => adjustTable(table), 0);
    });

});
