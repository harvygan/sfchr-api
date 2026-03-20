$(document).ready(function () {
    const summaryConfig = window.contributionSummaryConfig || {};

    const dataUrl = summaryConfig.dataUrl || '';
    const downloadUrl = summaryConfig.downloadUrl || '';
    const canViewSummary = Boolean(summaryConfig.canViewSummary);
    const canDownloadSummary = Boolean(summaryConfig.canDownloadSummary);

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

    $('#filterContribution').select2({ ...s2, placeholder: 'All Contribution', allowClear: true });
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });

    const table = $('#contributionSummaryTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        columnDefs: [
            {
                targets: [2],
                className: 'text-end',
                render: function (data) {
                    return money(data);
                }
            }
        ],
        drawCallback: function () {
            $('#contributionSummaryTable tbody tr.total-row').remove();

            const api = this.api();
            const sumTotal = api.column(2, { page: 'current' }).data()
                .reduce((a, b) => toNum(a) + toNum(b), 0);

            $(api.table().body()).append(`
                <tr class="total-row">
                    <td></td>
                    <td class="text-center">TOTAL</td>
                    <td class="text-end">${money(sumTotal)}</td>
                </tr>
            `);
        }
    });

    $('#contriSummarySearch').on('keyup', function () {
        table.search(this.value).draw();
    });

    if (canViewSummary) {
        $('#filterContribution, #filterMonth, #filterYear, #filterCutoff').on('change', function () {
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
                cutoff: $('#filterCutoff').val()
            });

            window.location = downloadUrl + '?' + params.toString();
        });
    }

    function loadSummary() {
        const selectedText = $('#filterContribution option:selected').text().trim();

        $('#tblTitle').text(
            selectedText && selectedText !== 'All Contribution'
                ? selectedText + ' Summary'
                : 'Contribution Summary'
        );

        ajaxRequest({
            method: 'GET',
            url: dataUrl,
            data: {
                contribution_id: $('#filterContribution').val(),
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val()
            },
            successCallback: function (res) {
                render(res.data || []);
            },
            errorCallback: function () {
                render([]);
            }
        });
    }

    function render(rows) {
        table.clear();

        rows.forEach(function (r, i) {
            const total = toNum(r.total ?? (toNum(r.employer_share) + toNum(r.employee_share)));

            table.row.add([
                i + 1,
                r.branch_name ?? '',
                total
            ]);
        });

        table.draw();
    }
});