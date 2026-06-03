(function ($) {
    'use strict';

    const config = window.retentionFilingConfig;
    const picker = new bootstrap.Modal(document.getElementById('retentionEmployeePickerModal'));
    const filingModal = document.getElementById('retentionFilingModal');
    const table = $('#retentionFilingTable').DataTable({ order: [[6, 'desc']], pageLength: 10 });
    let searchTimer = null;

    function escapeHtml(value) {
        return $('<div>').text(value ?? '').html();
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function badge(status) {
        const colors = { pending: 'warning', approved: 'success', rejected: 'danger', cancelled: 'secondary', completed: 'info' };
        return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(status || '')}</span>`;
    }

    function route(url, id) {
        return url.replace('__ID__', id);
    }

    function loadRows() {
        $.get(config.routes.list).done(function (response) {
            table.clear();
            (response.data || []).forEach(function (row) {
                table.row.add([
                    escapeHtml(row.reference_no),
                    money(row.deduction_amount),
                    escapeHtml(row.retention_type),
                    `${escapeHtml(row.deduction_start_date)} - ${escapeHtml(row.deduction_end_date)}`,
                    escapeHtml(row.operations_manager),
                    badge(row.status),
                    escapeHtml(row.created_at),
                    `<div class="text-end"><button class="btn btn-sm btn-outline-primary btn-print-retention" data-id="${row.id}">Print</button></div>`
                ]);
            });
            table.draw();
        });
    }

    function loadEmployees(search) {
        $.get(config.routes.employees, { search: search || '' }).done(function (response) {
            const html = (response.data || []).map(function (employee) {
                const isSelf = String(employee.id) === String(config.employeeId || '');
                return `<tr><td>${escapeHtml(employee.code)}</td><td>${escapeHtml(employee.name)}</td><td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary btn-pick-manager" data-id="${employee.id}" data-name="${escapeHtml(employee.name)}">Select</button></td></tr>`;
            }).filter(function (rowHtml, index) {
                const employee = (response.data || [])[index] || {};
                return String(employee.id) !== String(config.employeeId || '');
            }).join('');
            $('#retentionEmployeePickerTable tbody').html(html || '<tr><td colspan="3" class="text-muted">No employees found.</td></tr>');
        });
    }

    $('#btnPickOperationsManager').on('click', function () {
        $('#retentionEmployeeSearch').val('');
        loadEmployees('');
        picker.show();
    });

    $('#btnClearOperationsManager').on('click', function () {
        $('#operations_manager_employee_id, #operations_manager_name').val('');
    });

    $('#retentionEmployeeSearch').on('input', function () {
        clearTimeout(searchTimer);
        const value = this.value;
        searchTimer = setTimeout(function () { loadEmployees(value); }, 250);
    });

    $(document).on('click', '.btn-pick-manager', function () {
        $('#operations_manager_employee_id').val($(this).data('id'));
        $('#operations_manager_name').val($(this).data('name'));
        picker.hide();
    });

    $(document).on('click', '.btn-print-retention', function () {
        window.openPrintPreview(route(config.routes.print, $(this).data('id')), 'Retention Request Form Preview');
    });

    $('#retentionFilingForm').on('submit', function (event) {
        event.preventDefault();
        if (String($('#operations_manager_employee_id').val() || '') === String(config.employeeId || '')) {
            Swal.fire('Invalid Operations Manager', 'Please select a different employee as Operations Manager.', 'warning');
            return;
        }
        const button = $('#btnSubmitRetentionFiling').prop('disabled', true);
        $.post(config.routes.store, $(this).serialize() + '&_token=' + encodeURIComponent(config.csrfToken))
            .done(function (response) {
                bootstrap.Modal.getInstance(filingModal).hide();
                $('#retentionFilingForm')[0].reset();
                Swal.fire('Submitted', response.message || 'Retention request filed.', 'success');
                loadRows();
            })
            .fail(function (xhr) {
                const errors = xhr.responseJSON?.errors || {};
                Swal.fire('Unable to submit', Object.values(errors)[0]?.[0] || xhr.responseJSON?.message || 'Please review the request details.', 'error');
            })
            .always(function () { button.prop('disabled', false); });
    });

    loadRows();
})(jQuery);
