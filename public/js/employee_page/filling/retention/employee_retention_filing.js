(function ($) {
    'use strict';

    const config = window.retentionFilingConfig;
    const filingModal = document.getElementById('retentionFilingModal');
    const table = $('#retentionFilingTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: { emptyTable: 'No retention filing found.' },
        columnDefs: [{ targets: [8], orderable: false, searchable: false, className: 'text-end' }]
    });

    function escapeHtml(value) {
        return $('<div>').text(value ?? '').html();
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function badge(status) {
        const colors = { pending: 'warning', approved: 'success', rejected: 'danger', cancelled: 'secondary', completed: 'info' };
        return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(status === 'rejected' ? 'Disapproved' : status || '')}</span>`;
    }

    function route(url, id) {
        return url.replace('__ID__', id);
    }

    function loadRows() {
        $.get(config.routes.list).done(function (response) {
            table.clear();
            (response.data || []).forEach(function (row) {
                table.row.add([
                    table.rows().count() + 1,
                    escapeHtml(row.reference_no),
                    escapeHtml(row.deduction_display),
                    escapeHtml(row.retention_type),
                    `${escapeHtml(row.start_label)} - ${escapeHtml(row.end_label)}`,
                    escapeHtml(row.department_approver),
                    badge(row.status),
                    escapeHtml(row.created_at),
                    `<div class="text-end"><button class="btn btn-sm btn-outline-primary btn-print-retention" data-id="${row.id}"><i class="bi bi-printer"></i> Print</button></div>`
                ]);
            });
            table.draw();
        });
    }

    function syncEndPeriod() {
        const value = String($('#retentionEndMonth').val() || '');
        const parts = value.split('-');
        $('#end_year').val(parts[0] || '');
        $('#end_month').val(parts[1] ? Number(parts[1]) : '');
    }

    function syncMethod() {
        const percentage = $('#deduction_method').val() === 'percentage';
        $('#retentionFixedAmountGroup').toggleClass('d-none', percentage);
        $('#retentionPercentageGroup').toggleClass('d-none', !percentage);
        $('#deduction_amount').prop('required', !percentage);
        $('#deduction_percentage').prop('required', percentage);
        $('#retentionSchedulePreview').addClass('d-none').empty();
    }

    function calculatePreview() {
        syncEndPeriod();
        const data = $('#retentionFilingForm').serialize() + '&_token=' + encodeURIComponent(config.csrfToken);
        return $.post(config.routes.preview, data).done(function (response) {
            const preview = response.data || {};
            $('#retentionStartCutoff').val(preview.start?.label || '-');
            const percentage = preview.percentage_preview;
            const summary = percentage
                ? `<strong>Preview only:</strong> ${money(percentage.reference_gross)} reference gross (${escapeHtml(percentage.source)}), estimated ${money(percentage.estimated_deduction)} per cutoff, ${preview.schedule_count} cutoff(s), estimated total ${money(percentage.estimated_total)}.`
                : `<strong>${preview.schedule_count} cutoff(s)</strong> — calculated total ${money(preview.calculated_total)}.`;
            $('#retentionSchedulePreview').removeClass('d-none').html(summary);
        }).fail(function (xhr) {
            const errors = xhr.responseJSON?.errors || {};
            Swal.fire('Unable to calculate', Object.values(errors)[0]?.[0] || xhr.responseJSON?.message || 'Please review the schedule.', 'error');
        });
    }

    $('#deduction_method').on('change', syncMethod);
    $('#retentionEndMonth').on('change', syncEndPeriod);
    $('#btnCalculateRetention').on('click', calculatePreview);

    $(document).on('click', '.btn-print-retention', function () {
        window.openPrintPreview(route(config.routes.print, $(this).data('id')), 'Retention Request Form Preview');
    });

    $('#retentionFilingSearch').on('input', function () {
        table.search(this.value).draw();
    });

    $('#retentionFilingStatus').on('change', function () {
        table.column(6).search(this.value === 'all' ? '' : this.value).draw();
    });

    $('#retentionFilingForm').on('submit', function (event) {
        event.preventDefault();
        syncEndPeriod();
        const form = this;
        if (!employeeSubmitGuardBegin(form)) return;

        $.post(config.routes.store, $(this).serialize() + '&_token=' + encodeURIComponent(config.csrfToken))
            .done(function (response) {
                employeeSubmitGuardEnd(form);
                bootstrap.Modal.getInstance(filingModal).hide();
                $('#retentionFilingForm')[0].reset();
                Swal.fire('Submitted', response.message || 'Retention request filed.', 'success');
                loadRows();
            })
            .fail(function (xhr) {
                employeeSubmitGuardEnd(form);
                const errors = xhr.responseJSON?.errors || {};
                Swal.fire('Unable to submit', Object.values(errors)[0]?.[0] || xhr.responseJSON?.message || 'Please review the request details.', 'error');
            });
    });

    loadRows();
    syncMethod();
})(jQuery);
