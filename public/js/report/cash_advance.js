$(function () {
    const config = window.cashAdvancePrintConfig || {};
    const routes = config.routes || {};
    const permissions = config.permissions || {};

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

        return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(status === 'rejected' ? 'Disapproved' : status || '-')}</span>`;
    };

    const table = $('#valeReportTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        pageLength: 10,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No Vale requests found.' }
    });

    function filters() {
        return {
            status: $('#valeReportStatus').val(),
            date_from: $('#valeReportFrom').val(),
            date_to: $('#valeReportTo').val()
        };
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
                        ? `<div class="d-flex justify-content-end"><a class="btn btn-sm btn-outline-primary" target="_blank" href="${routes.print.replace('__ID__', row.id)}">Print</a></div>`
                        : ''
                ]);
            });
            table.draw();
        });
    }

    $('#valeReportSearch').on('keyup', function () {
        table.search(this.value).draw();
    });

    $('#valeReportStatus, #valeReportFrom, #valeReportTo').on('change', loadRows);

    loadRows();
});
