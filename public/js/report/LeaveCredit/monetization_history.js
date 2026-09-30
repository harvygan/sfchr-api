(function () {
    const config = window.pageConfig || {};
    const tableElement = document.querySelector('#lcmhTable');
    const tableSearch = document.querySelector('#lcmhSearch');
    let dataTable = null;
    const esc = (value) => $('<div>').text(value ?? '').html();
    const num = (value, digits = 3) => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: digits, maximumFractionDigits: digits });

    function initializeMonetizationFilters() {
        if (!window.jQuery?.fn?.select2) return;

        $('#lcmhBucket, #lcmhStatus').each(function () {
            const select = $(this);
            if (select.hasClass('select2-hidden-accessible')) return;

            select.select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                dropdownParent: $('#leave_credit_monetization_history'),
            });
        });
    }

    function filters() {
        const result = {};
        [['employee_id', '#lcmhEmployee'], ['credit_year', '#lcmhYear'], ['bucket', '#lcmhBucket'], ['status', '#lcmhStatus']].forEach(([key, selector]) => {
            const value = document.querySelector(selector)?.value;
            if (value) result[key] = value;
        });
        return result;
    }

    function initializeMonetizationTable() {
        if (!window.jQuery?.fn?.DataTable || !tableElement || dataTable) return;

        dataTable = $(tableElement).DataTable({
            paging: true,
            searching: true,
            ordering: true,
            lengthChange: true,
            info: true,
            responsive: false,
            autoWidth: false,
            scrollX: false,
            dom: 't',
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            language: {
                emptyTable: 'No monetization history found for the selected filters.',
                info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                infoEmpty: 'Showing 0 to 0 of 0 entries',
                lengthMenu: '_MENU_ entries per page',
            },
            columnDefs: [
                { targets: [3, 4, 5, 6], className: 'text-end' },
                { targets: 10, orderable: false, searchable: false, className: 'text-end' },
            ],
        });

        window.LeaveCreditDataTableFooter?.bind(dataTable);
    }

    function render(rows) {
        window.lcmhRows = rows;
        initializeMonetizationTable();
        if (!dataTable) return;

        const tableRows = rows.map((row) => [
            `${esc(row.employee_no)}<br><small class="text-muted">${esc(row.employee_name)}</small>`,
            `${esc(row.cutoff_date)}<br><small class="text-muted">${esc(row.credit_year)}</small>`,
            `<span class="badge text-bg-secondary">${esc(row.bucket)}</span>`,
            num(row.available_units),
            num(row.monetized_units),
            num(row.daily_salary, 2),
            num(row.monetized_value, 2),
            `${esc(row.classification_label || '—')}<br><small class="text-muted">${row.is_taxable ? 'Taxable' : 'Non-taxable'} / ${row.is_contribution_bearing ? 'Contribution-bearing' : 'Non-contribution-bearing'}</small>`,
            esc(row.payroll_run_key || '—'),
            `${esc(row.status)}${row.reversal_of_id ? `<br><small>reversal of #${esc(row.reversal_of_id)}</small>` : ''}`,
            actionHtml(row),
        ]);

        dataTable.clear();
        if (tableRows.length) dataTable.rows.add(tableRows);
        dataTable.draw();
        if (tableSearch) dataTable.search(tableSearch.value).draw();
    }

    function actionHtml(row) {
        if (row.can_reverse) {
            return `<button type="button" class="btn btn-sm btn-outline-danger lcmh-reverse" data-event="${esc(row.id)}">Reverse</button>`;
        }

        return row.reversal_blocked_reason
            ? `<span class="text-muted small">${esc(row.reversal_blocked_reason)}</span>`
            : '<span class="text-muted small">No action</span>';
    }

    function reverseUrl(id) {
        return String(config.routes?.reverse || '').replace('__EVENT__', String(id));
    }

    function reverseRow(row) {
        const details = [
            `Employee: ${row.employee_no || row.employee_id}`,
            `Credit year: ${row.credit_year}`,
            `Cutoff: ${row.cutoff_date}`,
            `Bucket: ${row.bucket}`,
            `Units: ${num(row.monetized_units)}`,
            `Daily salary: ${num(row.daily_salary, 2)}`,
            `Value: ${num(row.monetized_value, 2)}`,
            `Classification: ${row.classification_label || '—'}`,
            `Payroll: ${row.payroll_run_key || '—'}`,
            `Status: ${row.status}`
        ].join('<br>');

        if (window.Swal?.fire) {
            window.Swal.fire({
                icon: 'warning',
                title: 'Reverse monetization event?',
                html: `<div class="text-start small mb-3">${details}</div>`,
                input: 'textarea',
                inputLabel: 'Reason',
                inputPlaceholder: 'Enter the reversal reason...',
                inputAttributes: { maxlength: 1000, 'aria-label': 'Reversal reason' },
                inputValidator: (value) => String(value || '').trim() ? undefined : 'A reversal reason is required.',
                showCancelButton: true,
                confirmButtonText: 'Reverse',
                confirmButtonColor: '#dc3545'
            }).then((result) => {
                if (result.isConfirmed) submitReversal(row, result.value);
            });
            return;
        }

        const reason = window.prompt('Enter the reversal reason:');
        if (reason && reason.trim()) submitReversal(row, reason);
    }

    function submitReversal(row, reason) {
        const button = document.querySelector(`.lcmh-reverse[data-event="${String(row.id)}"]`);
        if (button) {
            button.disabled = true;
            button.textContent = 'Reversing...';
        }

        $.ajax({
            url: reverseUrl(row.id),
            type: 'POST',
            data: { _token: config.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '', reason }
        }).done((response) => {
            if (window.Swal?.fire) window.Swal.fire('Reversed', response.message || 'The monetization event was reversed.', 'success');
            load();
        }).fail((xhr) => {
            if (window.Swal?.fire) window.Swal.fire('Unable to reverse', xhr.responseJSON?.message || 'Refresh the history and try again.', 'error');
            if (button) {
                button.disabled = false;
                button.textContent = 'Reverse';
            }
        });
    }

    function load() {
        $.get(config.routes.list, filters()).done((response) => render(response.data || [])).fail(() => render([]));
    }

    $(function () {
        initializeMonetizationFilters();
        initializeMonetizationTable();
        $('#lcmhEmployee, #lcmhYear, #lcmhBucket, #lcmhStatus').on('change', load);
        $('#lcmhSearch').on('input', function () {
            if (dataTable) dataTable.search(this.value).draw();
        });
        $(document).on('click', '.lcmh-reverse', function () {
            const eventId = Number(this.dataset.event || 0);
            const row = (window.lcmhRows || []).find(item => Number(item.id) === eventId);
            if (row) reverseRow(row);
        });
        load();
    });
}());
