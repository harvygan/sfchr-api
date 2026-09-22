$(function () {
    const config = window.retentionWithdrawalFilingConfig;
    const route = (url, id) => String(url || '').replace('__ID__', id);
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let availableBalance = 0;
    const badge = status => {
        const value = String(status || '-');
        const color = value === 'approved' || value === 'released' ? 'success' : value === 'rejected' ? 'danger' : 'warning';
        return `<span class="badge bg-${color}">${escapeHtml(value === 'rejected' ? 'Disapproved' : value)}</span>`;
    };

    const table = $('#retentionWithdrawalFilingTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: { emptyTable: 'No retention withdrawal requests found.' },
        columnDefs: [{ targets: [6], orderable: false, searchable: false, className: 'text-end' }]
    });

    function load() {
        $.get(config.routes.list).done(response => {
            table.clear();
            (response.data || []).forEach((row, index) => table.row.add([
                index + 1,
                escapeHtml(row.created_at),
                money(row.requested_amount),
                escapeHtml(row.operations_manager),
                badge(row.operations_manager_status),
                badge(row.status),
                `<div class="text-end"><a class="btn btn-sm btn-outline-primary" target="_blank" href="${route(config.routes.print, row.id)}"><i class="bi bi-printer me-1"></i> Print</a></div>`
            ]));
            table.draw();
        }).fail(() => Swal.fire('Error', 'Unable to load retention withdrawal requests.', 'error'));
    }

    function loadBalance() {
        $.get(config.routes.activeSetting).done(response => {
            availableBalance = Math.max(0, Number(response.data?.available_balance || 0));
            $('#withdrawalAvailableBalance, #withdrawalPreviewBalance').text(money(availableBalance));
            $('#withdrawalRequestedAmount').attr('max', availableBalance.toFixed(2));
            syncWithdrawalPreview();
        });
    }

    function syncWithdrawalPreview() {
        const approver = $('#retentionWithdrawalFilingModal [data-approver-display]').text().trim();
        $('#withdrawalAvailableBalance, #withdrawalPreviewBalance').text(money(availableBalance));
        $('#withdrawalPreviewAmount').text(money($('#withdrawalRequestedAmount').val()));
        $('#withdrawalPreviewApprover').text(approver || 'Resolving...');
    }

    if ($.fn.select2) {
        $('#retentionWithdrawalStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    $('#retentionWithdrawalFilingModal').on('input change', '#withdrawalRequestedAmount', syncWithdrawalPreview);
    $('#retentionWithdrawalFilingModal').on('show.bs.modal', loadBalance);
    $('#retentionWithdrawalFilingModal').on('shown.bs.modal', function () {
        const body = this.querySelector('.modal-body');
        if (body) body.scrollTop = 0;
    });
    $('#retentionWithdrawalSearch').on('input', function () { table.search(this.value).draw(); });
    $('#retentionWithdrawalStatus').on('change', function () {
        table.column(5).search(this.value === 'all' ? '' : this.value).draw();
    });

    const approverDisplay = document.querySelector('#retentionWithdrawalFilingModal [data-approver-display]');
    if (approverDisplay && window.MutationObserver) {
        new MutationObserver(syncWithdrawalPreview).observe(approverDisplay, { childList: true, characterData: true, subtree: true });
    }

    $('#retentionWithdrawalFilingForm').on('submit', function (event) {
        event.preventDefault();
        const form = this;
        if (!employeeSubmitGuardBegin(form)) return;

        $.post(config.routes.store, $(this).serialize())
            .done(response => {
                employeeSubmitGuardEnd(form);
                Swal.fire('Submitted', response.message || 'Retention withdrawal request submitted.', 'success');
                $('#retentionWithdrawalFilingModal').modal('hide');
                this.reset();
                syncWithdrawalPreview();
                load();
            })
            .fail(xhr => { employeeSubmitGuardEnd(form); Swal.fire('Error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join('<br>') || 'Unable to submit request.', 'error'); });
    });

    syncWithdrawalPreview();
    load();
});
