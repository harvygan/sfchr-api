(function ($) {
    'use strict';
    const config = window.retentionManagerApprovalConfig;
    const dataTableOptions = {
        pageLength: 10,
        dom: "<'dt-scroll't>",
        responsive: false,
        autoWidth: false,
        language: { emptyTable: 'No retention requests found.' }
    };
    const table = $('#retentionManagerTable').DataTable(dataTableOptions);
    const stopTable = $('#retentionManagerStopTable').DataTable({
        ...dataTableOptions,
        language: { emptyTable: 'No stop requests found.' }
    });
    window.LeaveCreditDataTableFooter?.bind(table);
    window.LeaveCreditDataTableFooter?.bind(stopTable);
    const route = (url, id) => url.replace('__ID__', id);
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    function badge(status) {
        const value = String(status || 'pending').toLowerCase();
        const color = value === 'approved' ? 'success' : value === 'rejected' ? 'danger' : 'warning text-dark';
        const label = value === 'rejected'
            ? 'Disapproved'
            : value.charAt(0).toUpperCase() + value.slice(1);
        return `<span class="badge rounded-pill bg-${color}">${escapeHtml(label)}</span>`;
    }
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
        if (!inModal) {
            return `<button class="btn btn-sm btn-outline-primary btn-view-retention-manager" data-id="${row.id}"><i class="bi bi-eye me-1"></i> View</button>`;
        }

        const buttons = [];
        if (row.can_reject && config.permissions.reject) {
            buttons.push(`<button class="btn btn-outline-danger approval-decision-btn approval-decision-disapprove btn-reject-retention-manager" data-id="${row.id}"><i class="fas fa-ban" aria-hidden="true"></i> Disapprove</button>`);
        }
        if (row.can_approve && config.permissions.approve) {
            buttons.push(`<button class="btn btn-success approval-decision-btn approval-decision-approve btn-approve-retention-manager" data-id="${row.id}"><i class="fas fa-check" aria-hidden="true"></i> Approve</button>`);
        }
        return buttons.join(' ');
    }

    function detail(label, value, className = '') {
        return `<div class="retention-detail-item ${className}"><div class="retention-detail-label">${escapeHtml(label)}</div><div class="retention-detail-value">${value}</div></div>`;
    }

    function cardHeader(icon, title, subtitle) {
        return `<div class="retention-detail-card-header"><i class="bi ${icon}"></i><div><h6>${escapeHtml(title)}</h6><p>${escapeHtml(subtitle)}</p></div></div>`;
    }

    function approvalItem(label, value) {
        return `<div class="retention-detail-approval-item"><div class="retention-detail-label">${escapeHtml(label)}</div><div class="retention-detail-value">${value}</div></div>`;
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
            table.columns.adjust();
            // The list request is also a page-read request through the middleware.
            // Refresh the shared ribbon marker after that read has been recorded.
            window.refreshNotifications?.();
        });
    }

    function loadStopRows() {
        $.get(config.routes.stopList).done(response => {
            stopTable.clear();
            (response.data || []).forEach(row => stopTable.row.add([
                escapeHtml(row.reference_no),
                escapeHtml(row.employee),
                escapeHtml(row.retention_reference),
                money(row.deduction_amount),
                escapeHtml(row.stop_reason),
                escapeHtml(row.requested_at),
                badge(row.status),
                `<button class="btn btn-sm btn-outline-success btn-approve-stop" data-id="${row.id}"><i class="bi bi-check-circle me-1"></i> Approve</button> <button class="btn btn-sm btn-outline-danger btn-reject-stop" data-id="${row.id}"><i class="bi bi-x-circle me-1"></i> Disapprove</button>`
            ]));
            stopTable.draw();
            stopTable.columns.adjust();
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
            const employeeName = row.employee_name || row.snapshots?.employee_name || 'Unknown employee';
            const employee = escapeHtml(employeeName);
            const department = escapeHtml(row.department || row.snapshots?.department || 'Not specified');
            const position = escapeHtml(row.position || row.snapshots?.position || 'Not specified');
            const start = escapeHtml(row.deduction_start_label || row.deduction_start_date || 'Not set');
            const end = escapeHtml(row.deduction_end_label || row.deduction_end_date || 'Not set');
            const purpose = escapeHtml(row.purpose || 'Employee retention savings request');
            const deductionMethod = row.deduction_method === 'percentage' ? 'Percentage of Gross Income' : 'Fixed Amount';
            const approver = escapeHtml(row.department_approver_name || row.department_approver || row.snapshots?.operations_manager || 'Not assigned');
            const isAdminCreated = row.request_origin === 'admin_created';
            const requestSource = isAdminCreated ? 'Admin Created' : 'Employee Filed';
            const filedBy = escapeHtml(row.filed_by || (isAdminCreated ? 'HR / Admin' : employeeName));
            const requestInformationSubtitle = isAdminCreated
                ? 'Created by HR/Admin for this employee.'
                : 'Details submitted by the employee.';

            $('#retentionManagerDetailsBody').html(`
                <div class="retention-detail-overview">
                    <div class="retention-detail-person">
                        <div class="retention-detail-person-icon"><i class="bi bi-person"></i></div>
                        <div class="min-w-0">
                            <div class="retention-detail-eyebrow">Employee</div>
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
                    <section class="retention-detail-card">
                        ${cardHeader('bi-file-earmark-text', 'Request information', requestInformationSubtitle)}
                        <div class="retention-detail-card-body">
                            <div class="retention-detail-grid">
                                ${detail('Purpose', purpose)}
                                ${detail('Deduction method', escapeHtml(deductionMethod))}
                                ${detail('Coverage', escapeHtml(frequencyLabel(row.deduction_frequency)))}
                                ${detail('Deduction weeks', escapeHtml(row.deduction_weeks || row.deduction_period_label || 'Not specified'))}
                                ${detail('Filed by', filedBy)}
                                ${detail('Request source', requestSource)}
                            </div>
                            <div class="retention-detail-note"><strong>Payroll period:</strong> ${start} - ${end}</div>
                        </div>
                    </section>

                    <section class="retention-detail-card">
                        ${cardHeader('bi-person-check', 'Approval routing', 'Confirm the request before forwarding it.')}
                        <div class="retention-detail-card-body">
                            <div class="retention-detail-approval-list">
                                ${approvalItem('Request status', badge(row.status))}
                                ${approvalItem('Retention type', escapeHtml(row.retention_type || 'Not specified'))}
                                ${approvalItem('Department approver', approver)}
                                ${approvalItem('Filed at', escapeHtml(row.created_at || 'Not available'))}
                            </div>
                        </div>
                    </section>
                </div>
            `);
            $('#retentionManagerDetailsFooter').html(`${actions(row, true)} <button class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Close</button>`);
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
    $('#retentionManagerSearch').on('input', function () {
        const activeTable = $('#retentionManagerStopView').hasClass('d-none') ? table : stopTable;
        activeTable.search(this.value).draw();
    });
    function setActiveRetentionTable(showStopRequests) {
        $('#retentionManagerStopView').toggleClass('d-none', !showStopRequests);
        $('#retentionManagerMainTableView').toggleClass('d-none', showStopRequests);
        $('#retentionManagerRequestsTab')
            .toggleClass('active', !showStopRequests)
            .attr('aria-selected', String(!showStopRequests));
        $('#retentionManagerStopTab')
            .toggleClass('active', showStopRequests)
            .attr('aria-selected', String(showStopRequests));

        const activeTable = showStopRequests ? stopTable : table;
        if (showStopRequests) loadStopRows();
        window.requestAnimationFrame(() => activeTable.columns.adjust().draw(false));
    }
    $('#retentionManagerRequestsTab').on('click', function () { setActiveRetentionTable(false); });
    $('#retentionManagerStopTab').on('click', function () { setActiveRetentionTable(true); });
    $(document).on('click','.btn-approve-stop',function(){ $.post(route(config.routes.stopApprove,$(this).data('id')),{_token:config.csrfToken}).done(()=>{Swal.fire('Approved','Stop request sent to HR.','success');loadStopRows();}).fail(xhr=>Swal.fire('Unable',xhr.responseJSON?.message||'Approval failed.','error')); });
    $(document).on('click','.btn-reject-stop',function(){const id=$(this).data('id');Swal.fire({title:'Disapprove stop request',input:'textarea',inputLabel:'Disapproval Reason',showCancelButton:true,confirmButtonText:'Disapprove'}).then(result=>{if(!result.isConfirmed||!result.value)return;$.post(route(config.routes.stopReject,id),{_token:config.csrfToken,rejection_reason:result.value}).done(()=>{Swal.fire('Disapproved','Stop request disapproved.','success');loadStopRows();});});});
    // The shared notification poller owns the unread marker. Pending totals from
    // the table endpoint must not recreate a dot after this page has been opened.
    $('#retentionManagerRequestsDot, #retentionManagerStopDot').addClass('d-none');
    $(window).on('resize.retentionManagerApproval', function () {
        const activeTable = $('#retentionManagerStopView').hasClass('d-none') ? table : stopTable;
        window.requestAnimationFrame(() => activeTable.columns.adjust());
    });
    loadStopRows();
    loadRows();
})(jQuery);
