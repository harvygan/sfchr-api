(function ($) {
    'use strict';
    const config = window.retentionManagerApprovalConfig;
    const table = $('#retentionManagerTable').DataTable({ pageLength: 10 });
    const stopTable = $('#retentionManagerStopTable').DataTable({ pageLength: 10 });
    const route = (url, id) => url.replace('__ID__', id);
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const badge = status => `<span class="badge bg-${{ pending: 'warning', approved: 'success', rejected: 'danger' }[status] || 'secondary'}">${escapeHtml(status === 'rejected' ? 'Disapproved' : status)}</span>`;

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
                escapeHtml(row.reference_no), escapeHtml(row.employee_name), escapeHtml(row.deduction_display),
                escapeHtml(row.retention_type), `${escapeHtml(row.deduction_start_label || row.deduction_start_date)} - ${escapeHtml(row.deduction_end_label || row.deduction_end_date)}`,
                badge(row.status), actions(row, false)
            ]));
            table.draw();
        });
    }

    function loadStopRows() { $.get(config.routes.stopList).done(response => { stopTable.clear(); (response.data||[]).forEach(row => stopTable.row.add([escapeHtml(row.reference_no),escapeHtml(row.employee),escapeHtml(row.retention_reference),money(row.deduction_amount),escapeHtml(row.stop_reason),escapeHtml(row.requested_at),badge(row.status),`<button class="btn btn-sm btn-outline-success btn-approve-stop" data-id="${row.id}">Approve</button> <button class="btn btn-sm btn-outline-danger btn-reject-stop" data-id="${row.id}">Disapprove</button>`])); stopTable.draw(); $('#retentionManagerStopCount').text((response.data||[]).length); }); }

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
                <dt class="col-sm-4">Deduction</dt><dd class="col-sm-8">${escapeHtml(row.deduction_display)}</dd>
                <dt class="col-sm-4">Retention Type</dt><dd class="col-sm-8">${escapeHtml(row.retention_type)}</dd>
                <dt class="col-sm-4">Cutoff Schedule</dt><dd class="col-sm-8">${escapeHtml(row.deduction_start_label || row.deduction_start_date)} - ${escapeHtml(row.deduction_end_label || row.deduction_end_date)}</dd>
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
            .done(response => { $('#retentionManagerRejectModal').modal('hide'); $('#retentionManagerDetailsModal').modal('hide'); Swal.fire('Disapproved', response.message, 'success'); loadRows(); })
            .fail(xhr => Swal.fire('Unable to disapprove', xhr.responseJSON?.message || 'Disapproval failed.', 'error'));
    });
    $('#retentionManagerStatus').on('change', loadRows);
    $('#retentionManagerStopToggle').on('click', function(){const stop=$('#retentionManagerStopView').hasClass('d-none');$('#retentionManagerStopView').toggleClass('d-none',!stop);$('#retentionManagerTable').closest('.table-responsive').toggleClass('d-none',stop);$('#retentionManagerTitle').text(stop?'Stop Retention Requests':'Retention Authorization Requests');if(stop){loadStopRows();stopTable.columns.adjust();}else{table.columns.adjust();}});
    $(document).on('click','.btn-approve-stop',function(){ $.post(route(config.routes.stopApprove,$(this).data('id')),{_token:config.csrfToken}).done(()=>{Swal.fire('Approved','Stop request sent to HR.','success');loadStopRows();}).fail(xhr=>Swal.fire('Unable',xhr.responseJSON?.message||'Approval failed.','error')); });
    $(document).on('click','.btn-reject-stop',function(){const id=$(this).data('id');Swal.fire({title:'Disapprove stop request',input:'textarea',inputLabel:'Disapproval Reason',showCancelButton:true,confirmButtonText:'Disapprove'}).then(result=>{if(!result.isConfirmed||!result.value)return;$.post(route(config.routes.stopReject,id),{_token:config.csrfToken,rejection_reason:result.value}).done(()=>{Swal.fire('Disapproved','Stop request disapproved.','success');loadStopRows();});});});
    loadRows();
})(jQuery);
