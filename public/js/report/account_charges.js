(function ($) {
    'use strict';
    const CFG = window.pageConfig || {};
    const ROUTES = CFG.routes || {};
    const filterState = window.HrmisFilterState?.create(CFG.filterState || {});
    let table;
    let reloadTimer = null;

    const escapeHtml = value => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
    const money = value => value === null || value === undefined || value === '' ? '-' : Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const title = value => String(value || '-').replaceAll('_', ' ').replace(/\b\w/g, letter => letter.toUpperCase());
    const statusBadge = value => {
        const state = String(value || '-').toLowerCase();
        const color = ['approved', 'authorized', 'completed', 'fully_paid'].includes(state) ? 'success'
            : ['rejected', 'declined'].includes(state) ? 'danger'
                : ['pending', 'pending_employee_authorization', 'pending_department_approval', 'not_activated'].includes(state) ? 'warning text-dark' : 'secondary';
        return `<span class="badge bg-${color}">${escapeHtml(title(state))}</span>`;
    };
    const route = (template, id) => String(template || '').replace('__ID__', encodeURIComponent(id));

    function filters() {
        return {
            search: $('#accountChargesSearch').val(), category: $('#accountChargeCategory').val(),
            date_from: $('#accountChargeDateFrom').val(), date_to: $('#accountChargeDateTo').val(),
            department_status: $('#accountChargeDepartmentStatus').val(), employee_status: $('#accountChargeEmployeeStatus').val(),
            financial_status: $('#accountChargeFinancialStatus').val(),
            branch_id: $('#accountChargeBranch').val(), department_id: $('#accountChargeDepartment').val()
        };
    }

    function saveFilters() {
        const current = filters();
        delete current.search;
        filterState?.save(current);
    }
    function scheduleLoad() {
        clearTimeout(reloadTimer);
        reloadTimer = setTimeout(loadRows, 0);
    }
    function restoreFilters() {
        const saved = filterState?.load() || {};
        if (!saved || typeof saved !== 'object') return;
        const fields = {
            accountChargeCategory: ['category', 'all'],
            accountChargeDepartmentStatus: ['department_status', 'all'],
            accountChargeEmployeeStatus: ['employee_status', 'all'],
            accountChargeFinancialStatus: ['financial_status', 'all'],
            accountChargeBranch: ['branch_id', ''],
            accountChargeDepartment: ['department_id', '']
        };
        Object.entries(fields).forEach(([id, [key, fallback]]) => window.HrmisFilterState?.restoreSelectValue('#' + id, saved[key] || fallback));
        $('#accountChargeDateFrom').val(saved.date_from || '');
        $('#accountChargeDateTo').val(saved.date_to || '');
        Object.keys(fields).forEach(id => $('#' + id).trigger('change.select2'));
    }

    function initTable() {
        table = $('#accountChargesTable').DataTable({
            paging: true, searching: false, ordering: false, lengthChange: true, info: true,
            responsive: false, autoWidth: false, scrollX: false, pageLength: 10,
            dom: 't',
            language: { emptyTable: 'No General Account Charge requests found.' },
            columnDefs: [
                { targets: [3, 4, 8, 9], className: 'text-end' },
                { targets: [-1], orderable: false, searchable: false, className: 'text-end' }
            ]
        });

        window.LeaveCreditDataTableFooter?.bind(table);
    }

    function loadRows() {
        $.get(ROUTES.list, filters()).done(response => {
            table.clear();
            (response.data || []).forEach(row => table.row.add([
                escapeHtml(row.reference_no),
                `${escapeHtml(row.employee_code)} ${escapeHtml(row.employee_name)}`.trim(),
                escapeHtml(row.category_label), `PHP ${money(row.total_charge)}`,
                escapeHtml(row.number_of_installments ?? '—'), escapeHtml(row.frequency_label),
                statusBadge(row.department_approval_status), statusBadge(row.employee_authorization_status),
                money(row.paid_amount), money(row.remaining_balance), statusBadge(row.financial_status),
                escapeHtml(row.filed_at),
                `<div class="account-charges-report-actions"><button type="button" class="btn btn-sm btn-outline-primary account-charges-report-action-btn btn-account-charge-detail" data-id="${Number(row.id)}" title="View details" aria-label="View details"><i class="fas fa-eye" aria-hidden="true"></i></button><button type="button" class="btn btn-sm btn-outline-secondary account-charges-report-action-btn btn-account-charge-print" data-id="${Number(row.id)}" title="Print Authorization to Deduct" aria-label="Print Authorization to Deduct"><i class="fas fa-print" aria-hidden="true"></i></button></div>`
            ]));
            table.draw();
        }).fail(xhr => window.Swal?.fire('Error', xhr.responseJSON?.message || 'Failed to load Account Charges.', 'error'));
    }

    function panel(titleText, body, icon = 'fa-file-alt') {
        return `<section class="account-charge-details-panel"><div class="account-charge-details-panel-header"><span class="account-charge-details-panel-icon"><i class="fas ${icon}" aria-hidden="true"></i></span><div><h6>${escapeHtml(titleText)}</h6></div></div><div class="account-charge-details-panel-body">${body}</div></section>`;
    }

    function fields(items) {
        return `<div class="account-charge-details-grid">${items.map(([label, value]) => `<div class="account-charge-details-value-block"><div class="account-charge-details-label">${escapeHtml(label)}</div><div class="account-charge-details-value">${value ?? '—'}</div></div>`).join('')}</div>`;
    }

    function recordTable(headers, rows, empty) {
        return `<div class="account-charge-details-table-wrap"><table class="table table-sm table-bordered align-middle account-charge-details-table"><thead class="table-light"><tr>${headers.map(header => `<th>${escapeHtml(header)}</th>`).join('')}</tr></thead><tbody>${rows.length ? rows.join('') : `<tr><td colspan="${headers.length}" class="text-muted text-center">${escapeHtml(empty || 'No records.')}</td></tr>`}</tbody></table></div>`;
    }

    function renderDetails(row) {
        const requestFields = fields([
            ['Reference', escapeHtml(row.reference_no)], ['Company', escapeHtml(row.company)],
            ['Department', escapeHtml(row.department)],
            ['Reason', escapeHtml(row.description)], ['Incident date', escapeHtml(row.incident_date || 'Not specified')],
            ['Filed by', escapeHtml(row.filed_by)], ['Filed at', escapeHtml(row.filed_at)], ['Filing remarks', escapeHtml(row.filing_remarks || '—')]
        ]);
        const departmentFields = fields([
            ['Status', statusBadge(row.department_approval_status)], ['Assigned approver', escapeHtml(row.department_approver || '—')],
            ['Decision by', escapeHtml(row.department_approved_by || row.department_action_user || '—')],
            ['Decision date', escapeHtml(row.department_decided_at || '—')], ['Remarks', escapeHtml(row.department_approval_remarks || '—')]
        ]);
        const employeeFields = fields([
            ['Authorization status', statusBadge(row.employee_authorization_status)], ['Decision date', escapeHtml(row.employee_decided_at || '—')],
            ['Employee remarks', escapeHtml(row.employee_remarks || '—')], ['Authorization statement version', escapeHtml(row.authorization_statement_version || '—')],
            ['Authorization evidence', escapeHtml(row.authorization_statement || '—')], ['Decision IP', escapeHtml(row.employee_decision_ip || '—')]
        ]);
        const financialFields = fields([
            ['Paid', money(row.paid_amount)], ['Remaining balance', money(row.remaining_balance)],
            ['Account charge ID', escapeHtml(row.account_charge_id || '—')]
        ]);
        const scheduleRows = (row.schedule || []).map(item => `<tr><td>${escapeHtml(item.installment)}</td><td>${escapeHtml(item.period)}</td><td class="text-end">${money(item.amount)}</td><td class="text-end">${money(item.deducted)}</td><td>${escapeHtml(item.status)}</td></tr>`);
        const deductionRows = (row.deductions || []).map(item => `<tr><td>${escapeHtml(item.period)}</td><td class="text-end">${money(item.amount)}</td><td>${escapeHtml(item.status)}</td><td>${escapeHtml(item.posted_at)}</td><td>${escapeHtml(item.reversed_at || '—')}</td></tr>`);
        const historyRows = [...(row.histories || []).map(item => ({ date: item.created_at, event: item.event, remarks: item.remarks, actor: item.actor })), ...(row.charge_histories || []).map(item => ({ date: item.created_at, event: item.event, remarks: item.remarks, actor: item.actor }))]
            .sort((a, b) => String(a.date).localeCompare(String(b.date)))
            .map(item => `<tr><td>${escapeHtml(item.date)}</td><td>${escapeHtml(title(item.event))}</td><td>${escapeHtml(item.remarks || '—')}</td><td>${escapeHtml(item.actor || '—')}</td></tr>`);
        const identity = `<section class="account-charge-details-hero"><div class="account-charge-details-hero-main"><div class="account-charge-details-hero-icon"><i class="fas fa-user" aria-hidden="true"></i></div><div><span class="account-charge-details-eyebrow">Account charge request</span><h4>${escapeHtml(row.employee_name || 'Employee')}</h4><p>${escapeHtml(row.employee_code || '—')}${row.category_label ? ` · ${escapeHtml(row.category_label)}` : ''}</p></div></div><div class="account-charge-details-hero-amount"><span>Total charge</span><strong>PHP ${money(row.total_charge)}</strong><div class="account-charge-details-hero-status"><span>Financial status</span>${statusBadge(row.financial_status)}</div></div></section>`;
        const approvals = `<div class="account-charge-details-panels">${panel('Department Approval', departmentFields, 'fa-user-check')}${panel('Employee Authorization', employeeFields, 'fa-file-signature')}</div>`;
        const financial = `<div class="account-charge-details-panels">${panel('Financial Account Charge', financialFields, 'fa-wallet')}${panel('Installment Schedule', recordTable(['No.', 'Payroll Period', 'Amount', 'Deducted', 'Status'], scheduleRows, 'No financial schedule exists before employee authorization.'), 'fa-calendar-alt')}</div>`;
        $('#accountChargeDetailsBody').html([
            identity,
            panel('Request Information', requestFields, 'fa-clipboard-list'),
            approvals,
            financial,
            panel('Released Payroll Deductions', recordTable(['Payroll Period', 'Amount', 'Status', 'Posted At', 'Reversed At'], deductionRows, 'No released payroll deduction has posted.'), 'fa-file-invoice-dollar'),
            panel('History', recordTable(['Date', 'Event', 'Remarks', 'Actor'], historyRows, 'No history recorded.'), 'fa-history')
        ].join(''));
        $('#accountChargeDetailsModal').modal('show');
    }

    $(function () {
        if ($.fn.select2) {
            $('#accountChargeCategory').select2({ width: '100%', allowClear: true, placeholder: 'All categories' });
            $('#accountChargeDepartmentStatus,#accountChargeEmployeeStatus,#accountChargeFinancialStatus').select2({ width: '100%', minimumResultsForSearch: Infinity, allowClear: true });
            $('#accountChargeBranch,#accountChargeDepartment').select2({ width: '100%', minimumResultsForSearch: Infinity, allowClear: true });
        }
        initTable();
        restoreFilters();
        loadRows();
        let searchTimer;
        $('#accountChargesSearch').on('input', function () { clearTimeout(searchTimer); searchTimer = setTimeout(loadRows, 250); });
        $('#accountChargeCategory,#accountChargeDateFrom,#accountChargeDateTo,#accountChargeDepartmentStatus,#accountChargeEmployeeStatus,#accountChargeFinancialStatus,#accountChargeBranch,#accountChargeDepartment').on('change', function () { saveFilters(); scheduleLoad(); });
        $('#accountChargeCategory,#accountChargeDepartmentStatus,#accountChargeEmployeeStatus,#accountChargeFinancialStatus,#accountChargeBranch,#accountChargeDepartment').on('select2:clear', function () {
            if (this.id === 'accountChargeCategory' || this.id.includes('Status')) $(this).val('all');
            else $(this).val('');
            $(this).trigger('change.select2');
            saveFilters();
            scheduleLoad();
        });
        $('#accountChargeResetFilters').on('click', function () {
            filterState?.clear();
            $('#accountChargeCategory,#accountChargeDepartmentStatus,#accountChargeEmployeeStatus,#accountChargeFinancialStatus').val('all').trigger('change.select2');
            $('#accountChargeBranch,#accountChargeDepartment').val('').trigger('change.select2');
            $('#accountChargeDateFrom,#accountChargeDateTo').val('');
            scheduleLoad();
        });
        $(document).on('click', '.btn-account-charge-detail', function () {
            $.get(route(ROUTES.show, $(this).data('id'))).done(response => renderDetails(response.data || {}))
                .fail(xhr => window.Swal?.fire('Error', xhr.responseJSON?.message || 'Failed to load Account Charge details.', 'error'));
        });
        $(document).on('click', '.btn-account-charge-print', function () {
            const url = route(ROUTES.print, $(this).data('id'));
            if (typeof window.openPrintPreview === 'function') {
                window.openPrintPreview(url, 'Account Charge Print Preview');
            } else {
                window.open(url, '_blank', 'noopener');
            }
        });
    });
})(jQuery);
