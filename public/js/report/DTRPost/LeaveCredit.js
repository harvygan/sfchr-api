const LEAVE_CREDIT_CFG = window.pageConfig || {};
const LEAVE_CREDIT_ROUTES = LEAVE_CREDIT_CFG.routes || {};
const LEAVE_CREDIT_PERMISSIONS = LEAVE_CREDIT_CFG.permissions || {};
const LEAVE_CREDIT_CSRF = LEAVE_CREDIT_CFG.csrfToken || '';

let leaveCreditsTable = null;

$(document).ready(function () {
    const toNum = (value) => {
        const number = Number(String(value ?? 0).replace(/,/g, ''));
        return Number.isNaN(number) ? 0 : number;
    };

    const fmt = (value) => {
        return toNum(value).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    };

    function initSelect2() {
        const s2 = {
            width: 'resolve',
            dropdownAutoWidth: false
        };

        if (!$.fn.select2) return;

        $('#filterMonth').select2({
            ...s2,
            placeholder: 'All Month',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });

        $('#filterYear').select2({
            ...s2,
            placeholder: 'All Year',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });
    }

    function applyPermissions() {
        if (!LEAVE_CREDIT_PERMISSIONS.view) {
            $('#lcSearch').prop('disabled', true);
        }

        if (!LEAVE_CREDIT_PERMISSIONS.download) {
            $('#btnDownload').prop('disabled', true).hide();
        }

        if (!LEAVE_CREDIT_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function initTable() {
        leaveCreditsTable = $('#leaveCreditsTable').DataTable({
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
            columnDefs: [
                {
                    targets: [2, 3, 4],
                    className: 'text-end',
                    render: function (data) {
                        return fmt(data);
                    }
                }
            ],
            drawCallback: function () {
                $('#leaveCreditsTable tbody tr.total-row').remove();

                const api = this.api();

                const sumCol = (index) => {
                    return api.column(index, { page: 'current' }).data().reduce((a, b) => {
                        return toNum(a) + toNum(b);
                    }, 0);
                };

                const sumSL = sumCol(2);
                const sumVL = sumCol(3);
                const sumSIL = sumCol(4);

                $(api.table().body()).append(`
                    <tr class="total-row">
                        <td></td>
                        <td class="text-center fw-semibold">TOTAL</td>
                        <td class="text-end fw-semibold">${fmt(sumSL)}</td>
                        <td class="text-end fw-semibold">${fmt(sumVL)}</td>
                        <td class="text-end fw-semibold">${fmt(sumSIL)}</td>
                    </tr>
                `);
            }
        });

        window.LeaveCreditDataTableFooter?.bind(leaveCreditsTable);
    }

    function getFilters() {
        return {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val()
        };
    }

    function renderTable(rows) {
        leaveCreditsTable.clear();

        rows.forEach((row, index) => {
            leaveCreditsTable.row.add([
                index + 1,
                row.employee_name ?? '',
                toNum(row.sick_leave ?? 0),
                toNum(row.vacation_leave ?? 0),
                toNum(row.sil_leave ?? 0)
            ]);
        });

        leaveCreditsTable.draw();
    }

    function loadLeaveCredits() {
        if (!LEAVE_CREDIT_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        $.ajax({
            url: LEAVE_CREDIT_ROUTES.list,
            type: 'GET',
            data: getFilters(),
            headers: {
                'X-CSRF-TOKEN': LEAVE_CREDIT_CSRF
            },
            success: function (res) {
                renderTable(res.data || []);
            },
            error: function (xhr) {
                renderTable([]);
            }
        });
    }

    function handleDownload() {
        if (!LEAVE_CREDIT_PERMISSIONS.download) {
            if (typeof swal === 'function') {
                swal('Unauthorized', 'You do not have permission to download this report.', 'warning');
            }
            return;
        }

        const queryString = $.param({
            month: $('#filterMonth').val(),
            year: $('#filterYear').val()
        });

        window.location.href = `${LEAVE_CREDIT_ROUTES.download}?${queryString}`;
    }

    function handlePrint() {
        if (!LEAVE_CREDIT_PERMISSIONS.print) {
            if (typeof swal === 'function') {
                swal('Unauthorized', 'You do not have permission to print this report.', 'warning');
            }
            return;
        }

        window.print();
    }

    function bindEvents() {
        $('#lcSearch').on('keyup', function () {
            leaveCreditsTable.search(this.value).draw();
        });

        $('#btnDownload').on('click', function () {
            handleDownload();
        });

        $('#btnPrint').on('click', function () {
            handlePrint();
        });

        $('#filterMonth, #filterYear').on('change', function () {
            loadLeaveCredits();
        });
    }

    initSelect2();
    applyPermissions();
    initTable();
    bindEvents();
    loadLeaveCredits();
});
