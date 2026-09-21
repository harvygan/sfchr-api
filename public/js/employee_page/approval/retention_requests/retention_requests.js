(function ($) {
    'use strict';
    const config = window.retentionManagerApprovalConfig;
    const table = $('#retentionManagerTable').DataTable({ pageLength: 10 });
    const stopTable = $('#retentionManagerStopTable').DataTable({ pageLength: 10 });
    const route = (url, id) => url.replace('__ID__', id);
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const badge = status => `<span class="badge bg-${{ pending: 'warning', approved: 'success', rejected: 'danger' }[status] || 'secondary'}">${escapeHtml(status === 'rejected' ? 'Disapproved' : status)}</span>`;
    const frequencyLabel = frequency => ({
        weekly: 'Weekly',
        semi_monthly: '15th and 30th Cut-off',
        monthly_first_cutoff: '15th of the Month',
        monthly_month_end: '30th of the Month'
    }[frequency] || frequency || 'Not specified');

    if ($.fn.select2 && !$('#retentionManagerStatus').hasClass('select2-hidden-accessible')) {
        $('#retentionManagerStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    function actions(row, inModal) {
        const buttons = [`<button class="btn btn-sm btn-outline-primary btn-view-retention-manager" data-id="${row.id}"><i class="bi bi-eye me-1"></i>View</button>`];
        if (!inModal) return buttons.join(' ');
        buttons.length = 0;
        if (row.can_approve && config.permissions.approve) buttons.push(`<button class="btn btn-success btn-approve-retention-manager" data-id="${row.id}"><i class="bi bi-check2-circle me-1"></i>Approve</button>`);
        if (row.can_reject && config.permissions.reject) buttons.push(`<button class="btn btn-outline-danger btn-reject-retention-manager" data-id="${row.id}"><i class="bi bi-x-circle me-1"></i>Disapprove</button>`);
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
            const employee = escapeHtml(row.employee_name || 'Unknown employee');
            const department = escapeHtml(row.department || 'Not specified');
            const position = escapeHtml(row.position || 'Not specified');
            const start = escapeHtml(row.deduction_start_label || row.deduction_start_date || 'Not set');
            const end = escapeHtml(row.deduction_end_label || row.deduction_end_date || 'Not set');
            const purpose = escapeHtml(row.purpose || 'Employee retention savings request');

            $('#retentionManagerDetailsBody').html(`
                <div class="retention-detail-overview">
                    <div class="retention-detail-person">
                        <span class="retention-detail-person-icon"><i class="bi bi-person"></i></span>
                        <div class="min-w-0">
                            <span class="retention-detail-eyebrow">Employee request</span>
                            <div class="retention-detail-person-name">${employee}</div>
                            <div class="retention-detail-person-meta">${department} <span class="mx-1">•</span> ${position}</div>
                        </div>
                    </div>
                    <div class="retention-detail-amount">
                        <span>Requested deduction</span>
                        <strong>${escapeHtml(row.deduction_display || '0.00')}</strong>
                        <div class="retention-detail-reference">${escapeHtml(row.reference_no || 'No reference')}</div>
                    </div>
                </div>

                <div class="retention-detail-panels">
                    <section class="retention-detail-card retention-detail-card--wide">
                        <div class="retention-detail-card-header">
                            <i class="bi bi-file-earmark-text"></i>
                            <div><h6>Request summary</h6><p>Review the deduction request before taking action.</p></div>
                        </div>
                        <div class="retention-detail-card-body">
                            <div class="retention-detail-grid">
                                <div class="retention-detail-item"><span>Reference number</span><strong>${escapeHtml(row.reference_no || 'Not set')}</strong></div>
                                <div class="retention-detail-item"><span>Status</span><strong>${badge(row.status)}</strong></div>
                                <div class="retention-detail-item"><span>Deduction method</span><strong>${escapeHtml(row.deduction_method === 'percentage' ? 'Percentage of Gross Income' : 'Fixed Amount')}</strong></div>
                                <div class="retention-detail-item"><span>Retention type</span><strong>${escapeHtml(row.retention_type || 'Not specified')}</strong></div>
                                <div class="retention-detail-item"><span>Coverage</span><strong>${escapeHtml(frequencyLabel(row.deduction_frequency))}</strong></div>
                                <div class="retention-detail-item"><span>Filed at</span><strong>${escapeHtml(row.created_at || 'Not available')}</strong></div>
                            </div>
                        </div>
                    </section>

                    <section class="retention-detail-card">
                        <div class="retention-detail-card-header">
                            <i class="bi bi-person-badge"></i>
                            <div><h6>Employee information</h6><p>Employee details attached to this request.</p></div>
                        </div>
                        <div class="retention-detail-card-body">
                            <div class="retention-detail-grid">
                                <div class="retention-detail-item"><span>Employee</span><strong>${employee}</strong></div>
                                <div class="retention-detail-item"><span>Department</span><strong>${department}</strong></div>
                                <div class="retention-detail-item"><span>Position</span><strong>${position}</strong></div>
                            </div>
                        </div>
                    </section>

                    <section class="retention-detail-card">
                        <div class="retention-detail-card-header">
                            <i class="bi bi-calendar3"></i>
                            <div><h6>Payroll schedule</h6><p>When the deduction is expected to run.</p></div>
                        </div>
                        <div class="retention-detail-card-body">
                            <div class="retention-detail-grid">
                                <div class="retention-detail-item"><span>Start period</span><strong>${start}</strong></div>
                                <div class="retention-detail-item"><span>End period</span><strong>${end}</strong></div>
                            </div>
                        </div>
                    </section>

                    <section class="retention-detail-card retention-detail-card--wide">
                        <div class="retention-detail-card-header">
                            <i class="bi bi-chat-left-text"></i>
                            <div><h6>Purpose and remarks</h6><p>Additional context provided by the employee.</p></div>
                        </div>
                        <div class="retention-detail-card-body"><p class="retention-detail-purpose">${purpose}</p></div>
                    </section>
                </div>
            `);
            $('#retentionManagerDetailsFooter').html(actions(row, true) + ' <button class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i>Close</button>');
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
