$(document).ready(function () {
    const summaryConfig = window.contributionSummaryConfig || {};

    const dataUrl = summaryConfig.dataUrl || '';
    const downloadUrl = summaryConfig.downloadUrl || '';
    const canViewSummary = Boolean(summaryConfig.canViewSummary);
    const canDownloadSummary = Boolean(summaryConfig.canDownloadSummary);

    let table = null;
    let lastPayload = {
        mode: null,
        title: 'Contribution Summary',
        rows: [],
        totals: { total: 0 }
    };

    const summaryPeriodOptions = {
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

    const s2 = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterContribution').select2({ ...s2, placeholder: 'Select Contribution', allowClear: true });
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterScheduleType').select2({ ...s2, minimumResultsForSearch: Infinity });
    syncSummaryPeriodOptions();
    $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });

    $('#contriSummarySearch').on('keyup', function () {
        if (table) {
            table.search(this.value).draw();
        }
    });

    if (canViewSummary) {
        $('#filterContribution, #filterMonth, #filterYear, #filterCutoff').on('change', function () {
            loadSummary();
        });

        $('#filterScheduleType').on('change', function () {
            syncSummaryPeriodOptions();
            loadSummary();
        });

        loadSummary();
    }

    if (canDownloadSummary) {
        $('#btnDownload').on('click', function () {
            const params = new URLSearchParams({
                contribution_id: $('#filterContribution').val(),
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val(),
                schedule_type: $('#filterScheduleType').val()
            });

            window.location = downloadUrl + '?' + params.toString();
        });
    }

    function destroyTable() {
        if ($.fn.DataTable.isDataTable('#contributionSummaryTable')) {
            $('#contributionSummaryTable').DataTable().destroy();
        }

        table = null;
        $('#contributionSummaryTable thead').empty();
        $('#contributionSummaryTable tbody').empty();
    }

    function buildHead(payload) {
        if (payload.mode === 'tax') {
            return `
                <tr class="table-title-row">
                    <th colspan="3" id="tblTitle">${escapeHtml(payload.title || 'Contribution Summary')}</th>
                </tr>
                <tr class="text-uppercase small">
                    <th width="80">No.</th>
                    <th>Branch</th>
                    <th width="220" class="text-end">WithHolding Tax</th>
                </tr>
            `;
        }

        return `
            <tr class="table-title-row">
                <th colspan="5" id="tblTitle">${escapeHtml(payload.title || 'Contribution Summary')}</th>
            </tr>
            <tr class="text-uppercase small">
                <th width="80">No.</th>
                <th>Branch</th>
                <th width="180" class="text-end">Employer</th>
                <th width="180" class="text-end">Employee</th>
                <th width="180" class="text-end">Total</th>
            </tr>
        `;
    }

    function buildRows(payload) {
        const rows = payload.rows || [];

        if (payload.mode === 'tax') {
            return rows.map((r) => ([
                r.no,
                r.branch_name ?? '',
                toNum(r.withholding_tax ?? 0)
            ]));
        }

        return rows.map((r) => ([
            r.no,
            r.branch_name ?? '',
            toNum(r.employer_share ?? 0),
            toNum(r.employee_share ?? 0),
            toNum(r.total ?? 0)
        ]));
    }

    function drawTotalRow(payload) {
        $('#contributionSummaryTable tbody tr.total-row').remove();

        const api = table;
        if (!api) {
            return;
        }

        if (payload.mode === 'tax') {
            const sumTax = api.column(2, { page: 'current' }).data()
                .reduce((a, b) => toNum(a) + toNum(b), 0);

            $(api.table().body()).append(`
                <tr class="total-row">
                    <td></td>
                    <td class="text-center">TOTAL</td>
                    <td class="text-end">${money(sumTax)}</td>
                </tr>
            `);

            return;
        }

        const sumEmployer = api.column(2, { page: 'current' }).data()
            .reduce((a, b) => toNum(a) + toNum(b), 0);
        const sumEmployee = api.column(3, { page: 'current' }).data()
            .reduce((a, b) => toNum(a) + toNum(b), 0);
        const sumTotal = api.column(4, { page: 'current' }).data()
            .reduce((a, b) => toNum(a) + toNum(b), 0);

        $(api.table().body()).append(`
            <tr class="total-row">
                <td></td>
                <td class="text-center">TOTAL</td>
                <td class="text-end">${money(sumEmployer)}</td>
                <td class="text-end">${money(sumEmployee)}</td>
                <td class="text-end">${money(sumTotal)}</td>
            </tr>
        `);
    }

    function render(payload) {
        destroyTable();

        const safePayload = payload || {
            mode: null,
            title: 'Contribution Summary',
            rows: [],
            totals: { total: 0 }
        };

        lastPayload = safePayload;
        $('#contributionSummaryTable thead').html(buildHead(safePayload));

        table = $('#contributionSummaryTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: "<'dt-scroll'tr>",
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            columnDefs: safePayload.mode === 'tax'
                ? [
                    { targets: [2], className: 'text-end', render: function (data) { return money(data); } }
                ]
                : [
                    { targets: [2, 3, 4], className: 'text-end', render: function (data) { return money(data); } }
                ],
            language: {
                emptyTable: safePayload.mode ? 'No records available for the selected filters.' : 'Please select a contribution.'
            },
            drawCallback: function () {
                drawTotalRow(safePayload);
            }
        });

        window.LeaveCreditDataTableFooter?.bind(table);

        const dataRows = buildRows(safePayload);
        table.rows.add(dataRows).draw();

        if ($('#contriSummarySearch').val()) {
            table.search($('#contriSummarySearch').val()).draw();
        }
    }

    function loadSummary() {
        $.ajax({
            method: 'GET',
            url: dataUrl,
            data: {
                contribution_id: $('#filterContribution').val(),
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val(),
                schedule_type: $('#filterScheduleType').val()
            },
            success: function (res) {
                render(res.data || null);
            },
            error: function () {
                render({
                    mode: null,
                    title: 'Contribution Summary',
                    rows: [],
                    totals: { total: 0 }
                });
            }
        });
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function syncSummaryPeriodOptions() {
        const scheduleType = $('#filterScheduleType').val() === 'weekly' ? 'weekly' : 'regular';
        const options = summaryPeriodOptions[scheduleType];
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
});
