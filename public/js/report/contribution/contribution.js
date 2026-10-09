$(document).ready(function () {
    const contributionConfig = window.contributionConfig || {};

    const listUrl = contributionConfig.listUrl || '';
    const downloadUrl = contributionConfig.downloadUrl || '';
    const canDownload = Boolean(contributionConfig.canDownload);
    const canViewReport = Boolean(contributionConfig.canViewReport);

    let table = null;
    let currentDataset = {
        columns: [],
        rows: [],
        totals: {},
        meta: {}
    };

    const contributionPeriodOptions = {
        regular: [
            { value: '1', label: '15th of the Month' },
            { value: '2', label: '30th of the Month' },
            { value: '3', label: '15th and 30th of the Month' }
        ],
        weekly: [
            { value: '1', label: '1st Week' },
            { value: '2', label: '2nd Week' },
            { value: '3', label: '3rd Week' },
            { value: '4', label: '4th Week' },
            { value: '5', label: '5th Week' }
        ]
    };

    const toNum = (v) => {
        const n = Number(String(v ?? 0).replace(/,/g, ''));
        return isNaN(n) ? 0 : n;
    };

    const money = (v) =>
        toNum(v).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

    const escapeHtml = (value) =>
        String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

    const s2 = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterBranch').select2({ ...s2, placeholder: 'All Branch', allowClear: true });
    $('#filterDepartment').select2({ ...s2, placeholder: 'All Department', allowClear: true });
    $('#filterContribution').select2({ ...s2, placeholder: 'Select Contribution', allowClear: true });
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterScheduleType').select2({ ...s2, minimumResultsForSearch: Infinity });
    syncContributionPeriodOptions();
    $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });

    $('#contributionSearch').on('keyup', function () {
        if (table) {
            table.search(this.value).draw();
        }
    });

    if (canViewReport) {

        $('#filterBranch, #filterDepartment, #filterContribution, #filterMonth, #filterYear, #filterCutoff')
            .on('change', function () {
                loadContribution();
            });

        $('#filterScheduleType').on('change', function () {
            syncContributionPeriodOptions();
            loadContribution();
        });
    }

    if (canDownload) {
        $('#btnDownload').on('click', function () {
            const contributionId = $('#filterContribution').val();
            if (!contributionId) {
                Swal.fire('Contribution', 'Please select a contribution first.', 'warning');
                return;
            }

            const params = $.param({
                branch_id: $('#filterBranch').val(),
                department_id: $('#filterDepartment').val(),
                contribution_id: contributionId,
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val(),
                schedule_type: $('#filterScheduleType').val()
            });

            window.location = downloadUrl + '?' + params;
        });
    }

    function destroyTable() {
        if ($.fn.DataTable.isDataTable('#contributionTable')) {
            $('#contributionTable').DataTable().destroy();
        }

        table = null;
        $('#contributionTable thead').empty();
        $('#contributionTable tbody').empty();
        $('#contributionTable tfoot').empty();
    }

    function buildHeader(columns) {
        const cells = columns.map((column) => {
            const className = column.class || '';
            return `<th class="${className}">${escapeHtml(column.label)}</th>`;
        }).join('');

        return `<tr>${cells}</tr>`;
    }

    function buildRows(dataset) {
        return (dataset.rows || []).map((row) => {
            if (row.kind === 'branch_header') {
                const cells = (dataset.columns || []).map((column, index) => {
                    if (index === 1) {
                        return `<td class="group-label">${escapeHtml(row.label || '')}</td>`;
                    }

                    return '<td aria-hidden="true"></td>';
                }).join('');

                return `
                    <tr class="group-row">
                        ${cells}
                    </tr>
                `;
            }

            if (row.kind === 'subtotal') {
                const cells = dataset.columns.map((column) => {
                    const key = column.key;

                    if (key === 'employee_name') {
                        return '<td class="text-center">T O T A L</td>';
                    }

                    if (key === 'no' || key === 'id_number') {
                        return '<td></td>';
                    }

                    const value = row.cells?.[key] ?? '';
                    const className = column.class || '';
                    return `<td class="${className}">${column.type === 'amount' ? money(value) : escapeHtml(value)}</td>`;
                }).join('');

                return `<tr class="subtotal-row">${cells}</tr>`;
            }

            const cells = dataset.columns.map((column) => {
                const value = row.cells?.[column.key] ?? '';
                const className = column.class || '';
                return `<td class="${className}">${column.type === 'amount' ? money(value) : escapeHtml(value)}</td>`;
            }).join('');

            return `<tr>${cells}</tr>`;
        }).join('');
    }

    function buildFooter(dataset) {
        if (dataset.meta?.grouped) {
            return '';
        }

        const cells = dataset.columns.map((column) => {
            const key = column.key;

            if (key === 'employee_name') {
                return '<td class="text-center">T O T A L</td>';
            }

            if (key === 'no' || key === 'id_number') {
                return '<td></td>';
            }

            const value = dataset.totals?.[key] ?? '';
            const className = column.class || '';
            return `<td class="${className}">${column.type === 'amount' ? money(value) : escapeHtml(value)}</td>`;
        }).join('');

        return `<tr>${cells}</tr>`;
    }

    function showEmptyState(message) {
        destroyTable();

        const columns = [
            { key: 'no', label: 'No.', type: 'text', class: 'text-center' },
            { key: 'message', label: 'Message', type: 'text' }
        ];

        currentDataset = { columns, rows: [], totals: {}, meta: {} };
        $('#contributionTable thead').html(buildHeader(columns));
        $('#contributionTable tbody').html(
            `<tr><td colspan="${columns.length}" class="text-center text-muted">${escapeHtml(message)}</td></tr>`
        );
        $('#contributionTable tfoot').empty();
        document.querySelector('[data-table-host="contributionTable"]')?.replaceChildren();
    }

    function rebuildTable(dataset) {
        destroyTable();
        currentDataset = dataset || { columns: [], rows: [], totals: {}, meta: {} };

        $('#contributionTable thead').html(buildHeader(currentDataset.columns || []));
        $('#contributionTable tbody').html(buildRows(currentDataset));
        $('#contributionTable tfoot').html(buildFooter(currentDataset));

        table = $('#contributionTable').DataTable({
            deferRender: true,
            processing: false,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: "<'dt-scroll'tr>",
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            language: {
                emptyTable: 'No records available for the selected period.'
            },
            columnDefs: (currentDataset.columns || []).map((column, index) => ({
                targets: index,
                className: column.class || ''
            }))
        });

        window.LeaveCreditDataTableFooter?.bind(table);

        if ($('#contributionSearch').val()) {
            table.search($('#contributionSearch').val()).draw();
        }

        table.columns.adjust().draw(false);
    }

    function loadContribution() {
        const contributionId = $('#filterContribution').val();

        if (!contributionId) {
            showEmptyState('Please select a contribution.');
            return;
        }

        $.ajax({
            method: 'GET',
            url: listUrl,
            data: {
                branch_id: $('#filterBranch').val(),
                department_id: $('#filterDepartment').val(),
                contribution_id: contributionId,
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val(),
                schedule_type: $('#filterScheduleType').val()
            },
            success: function (res) {
                rebuildTable(res.data || { columns: [], rows: [], totals: {}, meta: {} });
            },
            error: function (xhr) {
                console.error('Contribution load error:', xhr.responseText);
                showEmptyState('Unable to load the selected contribution report.');
                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load contribution report.', 'error');
            }
        });
    }

    function syncContributionPeriodOptions() {
        const scheduleType = $('#filterScheduleType').val() === 'weekly' ? 'weekly' : 'regular';
        const options = contributionPeriodOptions[scheduleType];
        const current = String($('#filterCutoff').val() || '1');
        const selected = options.some(option => option.value === current) ? current : options[0].value;

        if ($('#filterCutoff').hasClass('select2-hidden-accessible')) {
            $('#filterCutoff').select2('destroy');
        }

        $('#filterCutoff').empty();
        options.forEach(function (option) {
            $('#filterCutoff').append($('<option>', {
                value: option.value,
                text: option.label,
                selected: option.value === selected
            }));
        });

        $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });
    }

    if (canViewReport) {
        loadContribution();
    }
});
