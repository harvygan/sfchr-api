$(function () {
    const config = window.companyLoanPrintConfig || {};
    const routes = config.routes || {};
    const permissions = config.permissions || {};
    const filterState = window.HrmisFilterState?.create(config.filterState || {});
    const scheduleReload = window.HrmisFilterState?.createReloadScheduler(loadRows) || loadRows;

    if ($.fn.select2) {
        $('#companyLoanReportStatus').select2({ width: '100%', minimumResultsForSearch: Infinity, allowClear: true, placeholder: 'All Statuses' });
        $('#companyLoanReportBranch, #companyLoanReportDepartment').select2({ width: '100%', minimumResultsForSearch: Infinity, allowClear: true });
    }

    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
    const badge = status => {
        const colors = {
            approved: 'success',
            rejected: 'danger',
            pending: 'warning',
            pending_department: 'warning',
            pending_hr: 'info'
        };
        const labels = {
            approved: 'Approved',
            rejected: 'Disapproved',
            pending: 'Pending',
            pending_department: 'Pending Department Approval',
            pending_hr: 'Pending HR Review'
        };

        return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(labels[status] || status || '-')}</span>`;
    };

    const table = $('#companyLoanReportTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        dom: "<'dt-scroll'tr>",
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
        language: {
            emptyTable: 'No company loan request forms found.',
            info: 'Showing _START_ to _END_ of _TOTAL_ entries',
            infoEmpty: 'Showing 0 to 0 of 0 entries',
            lengthMenu: '_MENU_ entries per page'
        },
        columnDefs: [
            { targets: [1, 2], className: 'text-end' },
            { targets: [7], className: 'text-end', orderable: false, searchable: false }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(table);

    function filters() {
        return {
            status: $('#companyLoanReportStatus').val(),
            date_from: $('#companyLoanReportFrom').val(),
            date_to: $('#companyLoanReportTo').val(),
            branch_id: $('#companyLoanReportBranch').val(),
            department_id: $('#companyLoanReportDepartment').val()
        };
    }

    function saveFilters() { filterState?.save(filters()); }

    function restoreFilters() {
        const saved = filterState?.load() || {};
        if (!saved || typeof saved !== 'object') return;
        window.HrmisFilterState?.restoreSelectValue('#companyLoanReportStatus', saved.status || 'all');
        window.HrmisFilterState?.restoreSelectValue('#companyLoanReportBranch', saved.branch_id || '');
        window.HrmisFilterState?.restoreSelectValue('#companyLoanReportDepartment', saved.department_id || '');
        $('#companyLoanReportFrom').val(saved.date_from || '');
        $('#companyLoanReportTo').val(saved.date_to || '');
        $('#companyLoanReportStatus, #companyLoanReportBranch, #companyLoanReportDepartment').trigger('change.select2');
    }

    function loadRows() {
        $.get(routes.list, filters()).done(response => {
            table.clear();
            (response.data || []).forEach(row => {
                table.row.add([
                    escapeHtml(row.employee),
                    money(row.requested_amount),
                    row.approved_amount === null ? '—' : money(row.approved_amount),
                    escapeHtml(row.department_approver || '—'),
                    badge(row.department_status),
                    badge(row.workflow_status),
                    escapeHtml(row.requested_at),
                    permissions.print
                        ? `<div class="d-flex justify-content-end"><a class="btn btn-sm btn-outline-secondary companyLoan-report-action-btn" target="_blank" rel="noopener" href="${routes.print.replace('__ID__', row.id)}" title="Print company loan request form" aria-label="Print company loan request form"><i class="fas fa-print" aria-hidden="true"></i></a></div>`
                        : ''
                ]);
            });
            table.draw();
        });
    }

    $('#companyLoanReportSearch').on('keyup', function () {
        table.search(this.value).draw();
    });

    $('#companyLoanReportStatus, #companyLoanReportFrom, #companyLoanReportTo, #companyLoanReportBranch, #companyLoanReportDepartment').on('change', function () {
        saveFilters();
        scheduleReload();
    });
    $('#companyLoanReportStatus, #companyLoanReportBranch, #companyLoanReportDepartment').on('select2:clear', function () {
        if (this === document.getElementById('companyLoanReportStatus')) $('#companyLoanReportStatus').val('all').trigger('change.select2');
        saveFilters();
        scheduleReload();
    });
    $('#companyLoanReportResetFilters').on('click', function () {
        filterState?.clear();
        $('#companyLoanReportStatus').val('all').trigger('change.select2');
        $('#companyLoanReportBranch, #companyLoanReportDepartment').val('').trigger('change.select2');
        $('#companyLoanReportFrom, #companyLoanReportTo').val('');
        scheduleReload();
    });

    restoreFilters();
    loadRows();
});
