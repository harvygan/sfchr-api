(function ($) {
    'use strict';
    const config = window.retentionManagerApprovalConfig;
    const table = $('#retentionManagerTable').DataTable({ pageLength: 10 });
    const route = (url, id) => url.replace('__ID__', id);
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const badge = status => `<span class="badge bg-${{ pending: 'warning', approved: 'success', rejected: 'danger' }[status] || 'secondary'}">${escapeHtml(status)}</span>`;

    function actions(row, inModal) {
        const buttons = [`<button class="btn btn-sm btn-outline-primary btn-view-retention-manager" data-id="${row.id}">View</button>`];
        if (!inModal) return buttons.join(' ');
        buttons.length = 0;
        if (row.can_approve && config.permissions.approve) buttons.push(`<button class="btn btn-sm btn-outline-success btn-approve-retention-manager" data-id="${row.id}">Approve</button>`);
        if (row.can_reject && config.permissions.reject) buttons.push(`<button class="btn btn-sm btn-outline-danger btn-reject-retention-manager" data-id="${row.id}">Disapprove</button>`);
        return buttons.join(' ');
    }

    function loadRows() {
        $.get(config.routes.list, { status: $('#retentionManagerStatus').val() }).done(function (response) {
            table.clear();
            (response.data || []).forEach(row => table.row.add([
                escapeHtml(row.reference_no), escapeHtml(row.employee_name), money(row.deduction_amount),
                escapeHtml(row.retention_type), `${escapeHtml(row.deduction_start_date)} - ${escapeHtml(row.deduction_end_date)}`,
                badge(row.status), actions(row, false)
            ]));
            table.draw();
        });
    }

    function approve(id) {
        Swal.fire({ title: 'Approve retention request?', text: 'This will activate the employee payroll retention deduction.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Approve' })
            .then(result => {
                if (!result.isConfirmed) return;
                $.post(route(config.routes.approve, id), { _token: config.csrfToken }).done(response => {
                    $('#retentionManagerDetailsModal').modal('hide');
                    Swal.fire('Approved', response.message, 'success'); loadRows();
                }).fail(xhr => Swal.fire('Unable to approve', xhr.responseJSON?.message || 'Approval failed.', 'error'));
            });
    }

    $(document).on('click', '.btn-view-retention-manager', function () {
        $.get(route(config.routes.show, $(this).data('id'))).done(function (response) {
            const row = response.data;
            $('#retentionManagerDetailsBody').html(`<dl class="row mb-0">
                <dt class="col-sm-4">Reference No.</dt><dd class="col-sm-8">${escapeHtml(row.reference_no)}</dd>
                <dt class="col-sm-4">Employee</dt><dd class="col-sm-8">${escapeHtml(row.employee_name)}</dd>
                <dt class="col-sm-4">Department / Position</dt><dd class="col-sm-8">${escapeHtml(row.department)} / ${escapeHtml(row.position)}</dd>
                <dt class="col-sm-4">Retention Amount</dt><dd class="col-sm-8">${money(row.deduction_amount)}</dd>
                <dt class="col-sm-4">Retention Type</dt><dd class="col-sm-8">${escapeHtml(row.retention_type)}</dd>
                <dt class="col-sm-4">Duration</dt><dd class="col-sm-8">${escapeHtml(row.deduction_start_date)} - ${escapeHtml(row.deduction_end_date)}</dd>
                <dt class="col-sm-4">Purpose / Remarks</dt><dd class="col-sm-8">${escapeHtml(row.purpose)}</dd>
                <dt class="col-sm-4">Status</dt><dd class="col-sm-8">${badge(row.status)}</dd>
            </dl>`);
            $('#retentionManagerDetailsFooter').html(actions(row, true) + ' <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>');
            $('#retentionManagerDetailsModal').modal('show');
        });
    });
    $(document).on('click', '.btn-approve-retention-manager', function () { approve($(this).data('id')); });
    $(document).on('click', '.btn-reject-retention-manager', function () { $('#retentionManagerRejectId').val($(this).data('id')); $('#retentionManagerRejectReason').val(''); $('#retentionManagerRejectModal').modal('show'); });
    $('#retentionManagerRejectForm').on('submit', function (event) {
        event.preventDefault();
        $.post(route(config.routes.reject, $('#retentionManagerRejectId').val()), { _token: config.csrfToken, rejection_reason: $('#retentionManagerRejectReason').val() })
            .done(response => { $('#retentionManagerRejectModal').modal('hide'); $('#retentionManagerDetailsModal').modal('hide'); Swal.fire('Rejected', response.message, 'success'); loadRows(); })
            .fail(xhr => Swal.fire('Unable to reject', xhr.responseJSON?.message || 'Rejection failed.', 'error'));
    });
    $('#retentionManagerStatus').on('change', loadRows);
    loadRows();
})(jQuery);
