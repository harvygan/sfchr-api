$(function () {
    const config = window.cashAdvancePrintConfig || {};
    const routes = config.routes || {};
    const permissions = config.permissions || {};
    const filterState = window.HrmisFilterState?.create(config.filterState || {});
    const scheduleReload = window.HrmisFilterState?.createReloadScheduler(loadRows) || loadRows;

    if ($.fn.select2) {
        $('#valeReportStatus').select2({ width: '100%', minimumResultsForSearch: Infinity, allowClear: true, placeholder: 'All Statuses' });
        $('#valeReportBranch, #valeReportDepartment').select2({ width: '100%', minimumResultsForSearch: Infinity, allowClear: true });
    }

    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
    const badge = status => {
        const colors = {
            approved: 'success',
            fully_paid: 'success',
            rejected: 'danger',
            ongoing: 'primary',
            pending: 'warning'
        };
        const labels = {
            approved: 'Approved',
            fully_paid: 'Fully Paid',
            rejected: 'Disapproved',
            ongoing: 'Ongoing',
            pending: 'Pending'
        };

        return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(labels[status] || status || '-')}</span>`;
    };

    const table = $('#valeReportTable').DataTable({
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
            emptyTable: 'No cash advance request forms found.',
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
            status: $('#valeReportStatus').val(),
            date_from: $('#valeReportFrom').val(),
            date_to: $('#valeReportTo').val(),
            branch_id: $('#valeReportBranch').val(),
            department_id: $('#valeReportDepartment').val()
        };
    }

    function saveFilters() { filterState?.save(filters()); }

    function restoreFilters() {
        const saved = filterState?.load() || {};
        if (!saved || typeof saved !== 'object') return;
        window.HrmisFilterState?.restoreSelectValue('#valeReportStatus', saved.status || 'all');
        window.HrmisFilterState?.restoreSelectValue('#valeReportBranch', saved.branch_id || '');
        window.HrmisFilterState?.restoreSelectValue('#valeReportDepartment', saved.department_id || '');
        $('#valeReportFrom').val(saved.date_from || '');
        $('#valeReportTo').val(saved.date_to || '');
        $('#valeReportStatus, #valeReportBranch, #valeReportDepartment').trigger('change.select2');
    }

    function loadRows() {
        $.get(routes.list, filters()).done(response => {
            table.clear();
            (response.data || []).forEach(row => {
                table.row.add([
                    escapeHtml(row.employee),
                    money(row.requested_amount),
                    money(row.approved_amount),
                    escapeHtml(row.operations_manager),
                    badge(row.operations_manager_status),
                    badge(row.status),
                    escapeHtml(row.requested_at),
                    permissions.print
                        ? `<div class="d-flex justify-content-end"><a class="btn btn-sm btn-outline-secondary vale-report-action-btn" target="_blank" rel="noopener" href="${routes.print.replace('__ID__', row.id)}" title="Print cash advance request form" aria-label="Print cash advance request form"><i class="fas fa-print" aria-hidden="true"></i></a></div>`
                        : ''
                ]);
            });
            table.draw();
        });
    }

    $('#valeReportSearch').on('keyup', function () {
        table.search(this.value).draw();
    });

    $('#valeReportStatus, #valeReportFrom, #valeReportTo, #valeReportBranch, #valeReportDepartment').on('change', function () {
        saveFilters();
        scheduleReload();
    });
    $('#valeReportStatus, #valeReportBranch, #valeReportDepartment').on('select2:clear', function () {
        if (this === document.getElementById('valeReportStatus')) $('#valeReportStatus').val('all').trigger('change.select2');
        saveFilters();
        scheduleReload();
    });
    $('#valeReportResetFilters').on('click', function () {
        filterState?.clear();
        $('#valeReportStatus').val('all').trigger('change.select2');
        $('#valeReportBranch, #valeReportDepartment').val('').trigger('change.select2');
        $('#valeReportFrom, #valeReportTo').val('');
        scheduleReload();
    });

    restoreFilters();
    loadRows();
});
