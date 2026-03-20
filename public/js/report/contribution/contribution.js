$(document).ready(function () {
    const contributionConfig = window.contributionConfig || {};

    const listUrl = contributionConfig.listUrl || '';
    const downloadUrl = contributionConfig.downloadUrl || '';
    const canDownload = Boolean(contributionConfig.canDownload);
    const canViewReport = Boolean(contributionConfig.canViewReport);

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

    $('#filterBranch').select2({ ...s2, placeholder: 'All Branch', allowClear: true });
    $('#filterDepartment').select2({ ...s2, placeholder: 'All Department', allowClear: true });
    $('#filterContribution').select2({ ...s2, placeholder: 'All Contribution', allowClear: true });
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });

    const table = $('#contributionTable').DataTable({
        deferRender: true,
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
                targets: [3, 4, 5],
                className: 'text-end',
                render: function (data) {
                    return money(data);
                }
            }
        ],
        drawCallback: function () {
            $('#contributionTable tbody tr.total-row').remove();

            const api = this.api();
            const sumEmployer = api.column(3, { page: 'current' }).data().reduce((a, b) => toNum(a) + toNum(b), 0);
            const sumEmployee = api.column(4, { page: 'current' }).data().reduce((a, b) => toNum(a) + toNum(b), 0);
            const sumTotal = api.column(5, { page: 'current' }).data().reduce((a, b) => toNum(a) + toNum(b), 0);

            $(api.table().body()).append(`
                <tr class="total-row fw-bold">
                    <td></td>
                    <td></td>
                    <td class="text-center">TOTAL</td>
                    <td class="text-end">${money(sumEmployer)}</td>
                    <td class="text-end">${money(sumEmployee)}</td>
                    <td class="text-end">${money(sumTotal)}</td>
                </tr>
            `);
        }
    });

    $('#contributionSearch').on('keyup', function () {
        table.search(this.value).draw();
    });

    if (canViewReport) {
        $('#btnView').on('click', loadContribution);

        $('#filterBranch, #filterDepartment, #filterContribution, #filterMonth, #filterYear, #filterCutoff')
            .on('change', function () {
                loadContribution();
            });

        loadContribution();
    }

    if (canDownload) {
        $('#btnDownload').on('click', function () {
            const params = $.param({
                branch_id: $('#filterBranch').val(),
                department_id: $('#filterDepartment').val(),
                contribution_id: $('#filterContribution').val(),
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val()
            });

            window.location = downloadUrl + '?' + params;
        });
    }

    function loadContribution() {
        $.ajax({
            method: 'GET',
            url: listUrl,
            data: {
                branch_id: $('#filterBranch').val(),
                department_id: $('#filterDepartment').val(),
                contribution_id: $('#filterContribution').val(),
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                cutoff: $('#filterCutoff').val()
            },
            success: function (res) {
                render(res.data || []);
            },
            error: function (xhr) {
                console.error('Contribution load error:', xhr.responseText);
                render([]);
            }
        });
    }

    function render(rows) {
        table.clear();

        rows.forEach(function (r, i) {
            table.row.add([
                i + 1,
                r.id_number ?? '',
                r.employee_name ?? '',
                toNum(r.employer_share ?? 0),
                toNum(r.employee_share ?? 0),
                toNum(r.total ?? 0)
            ]);
        });

        table.draw();
    }
});