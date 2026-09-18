$(function () {
    const config = window.retentionWithdrawalFilingConfig;
    const route = (url, id) => String(url || '').replace('__ID__', id);
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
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
        columnDefs: [{ targets: [7], orderable: false, searchable: false, className: 'text-end' }]
    });

    function load() {
        $.get(config.routes.list).done(response => {
            table.clear();
            (response.data || []).forEach((row, index) => table.row.add([
                index + 1,
                escapeHtml(row.created_at),
                money(row.requested_amount),
                escapeHtml((row.withdrawal_type || 'legacy').replaceAll('_', ' ')),
                escapeHtml(row.operations_manager),
                badge(row.operations_manager_status),
                badge(row.status),
                `<div class="text-end"><a class="btn btn-sm btn-outline-primary" target="_blank" href="${route(config.routes.print, row.id)}"><i class="bi bi-printer me-1"></i> Print</a></div>`
            ]));
            table.draw();
        }).fail(() => Swal.fire('Error', 'Unable to load retention withdrawal requests.', 'error'));
    }

    function loadDates() {
        $.get(config.routes.activeSetting).done(response => {
            $('#withdrawalDeductionStart').val(response.data?.deduction_start_cutoff || response.data?.deduction_start_date || '');
            $('#withdrawalDeductionEnd').val(response.data?.deduction_end_cutoff || response.data?.deduction_end_date || '');
        });
    }

    function toggleType() {
        const ending = $('input[name="withdrawal_type"]:checked').val() === 'end_retention';
        $('.continue-date').toggleClass('d-none', ending);
        $('.end-date').toggleClass('d-none', !ending);
        $('#withdrawalEffectiveEnd').prop('required', ending);
    }

    $('#retentionWithdrawalManager').select2({
        dropdownParent: $('#retentionWithdrawalFilingModal'),
        placeholder: 'Select Operations Manager',
        ajax: {
            url: config.routes.employees,
            dataType: 'json',
            delay: 250,
            data: params => ({ search: params.term || '' }),
            processResults: response => ({ results: (response.data || []).filter(row => String(row.id) !== String(config.employeeId || '')) })
        }
    });

    $('.withdrawal-type').on('change', toggleType);
    $('#retentionWithdrawalFilingModal').on('show.bs.modal', loadDates);
    $('#retentionWithdrawalSearch').on('input', function () { table.search(this.value).draw(); });
    $('#retentionWithdrawalStatus').on('change', function () {
        table.column(6).search(this.value === 'all' ? '' : this.value).draw();
    });

    $('#retentionWithdrawalFilingForm').on('submit', function (event) {
        event.preventDefault();
        if (String($('#retentionWithdrawalManager').val() || '') === String(config.employeeId || '')) {
            Swal.fire('Invalid Operations Manager', 'Please select a different employee as Operations Manager.', 'warning');
            return;
        }
        const form = this;
        if (!employeeSubmitGuardBegin(form)) return;

        $.post(config.routes.store, $(this).serialize())
            .done(response => {
                employeeSubmitGuardEnd(form);
                Swal.fire('Submitted', response.message || 'Retention withdrawal request submitted.', 'success');
                $('#retentionWithdrawalFilingModal').modal('hide');
                this.reset();
                toggleType();
                load();
            })
            .fail(xhr => { employeeSubmitGuardEnd(form); Swal.fire('Error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join('<br>') || 'Unable to submit request.', 'error'); });
    });

    toggleType();
    load();
});
