(function ($) {
    'use strict';

    const DTR_LATE_CFG = window.pageConfig || {};
    const DTR_LATE_ROUTES = DTR_LATE_CFG.routes || {};
    const DTR_LATE_PERMISSIONS = DTR_LATE_CFG.permissions || {};
    const DTR_LATE_CSRF = DTR_LATE_CFG.csrfToken || '';

    let dtrLateTable = null;

    $(document).ready(function () {
        function daysInMonth(year, month) {
            return new Date(year, month, 0).getDate();
        }

        function monthName(mm) {
            const names = [
                'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE',
                'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'
            ];

            return names[(Number(mm) || 1) - 1] || '';
        }

        function initSelect2() {
            const s2 = {
                width: 'resolve',
                dropdownAutoWidth: false
            };

            if (!$.fn.select2) return;

            $('#filterBranch').select2({
                ...s2,
                placeholder: 'All Branch',
                allowClear: true
            });

            $('#filterDepartment').select2({
                ...s2,
                placeholder: 'All Department',
                allowClear: true
            });

            $('#filterMonth').select2({
                ...s2,
                minimumResultsForSearch: Infinity
            });

            $('#filterYear').select2({
                ...s2,
                minimumResultsForSearch: Infinity
            });
        }

        function applyPermissions() {
            if (!DTR_LATE_PERMISSIONS.view) {
                $('#btnView').prop('disabled', true);
            }

            if (!DTR_LATE_PERMISSIONS.download) {
                $('#btnDownload').prop('disabled', true).hide();
            }

            if (!DTR_LATE_PERMISSIONS.print) {
                $('#btnPrint').prop('disabled', true).hide();
            }
        }

        function buildHeader() {
            const mm = $('#filterMonth').val();
            const yy = Number($('#filterYear').val());

            if (!mm || !yy) return;

            const dmax = daysInMonth(yy, Number(mm));

            let row1 = `
                <tr>
                    <th class="sticky-left col-no" rowspan="3">No.</th>
                    <th class="sticky-left-2 col-name" rowspan="3">Name</th>
                    <th colspan="${dmax * 2}" class="text-center">
                        <div class="fw-bold">DTR Late/Under Time Record</div>
                        <div class="small">FOR THE MONTH OF ${monthName(mm)}</div>
                    </th>
                    <th class="col-total" rowspan="3">Total</th>
                    <th colspan="2" class="text-center">No. of Days</th>
                </tr>
            `;

            let row2 = '<tr>';
            for (let d = 1; d <= dmax; d++) {
                row2 += `<th colspan="2" class="text-center">${d}</th>`;
            }
            row2 += '<th class="mini col-days" rowspan="2">AM</th><th class="mini col-days" rowspan="2">PM</th></tr>';

            let row3 = '<tr>';
            for (let d = 1; d <= dmax; d++) {
                row3 += '<th class="mini col-day">AM</th><th class="mini col-day">PM</th>';
            }
            row3 += '</tr>';

            $('#lateThead').html(row1 + row2 + row3);
        }

        function applyTableSearch() {
            if (dtrLateTable) {
                dtrLateTable.search($('#lateSearch').val() || '').draw();
            }
        }

        function initTable() {
            if ($.fn.dataTable.isDataTable('#lateTable')) {
                $('#lateTable').DataTable().destroy();
            }

            $('#lateTable tbody').empty();

            dtrLateTable = $('#lateTable').DataTable({
                deferRender: true,
                processing: true,
                paging: true,
                searching: true,
                ordering: false,
                lengthChange: true,
                autoWidth: true,
                responsive: false,
                scrollX: false,
                dom:
                    "<'dt-scroll'tr>" +
                    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
                language: {
                    emptyTable: 'No data available in table'
                },
                drawCallback: function () {
                    applyDynamicColumnClasses();
                }
            });

            applyTableSearch();
        }

        function rebuild() {
            buildHeader();
            initTable();
        }

        function getFilters() {
            return {
                branch_id: $('#filterBranch').val(),
                department_id: $('#filterDepartment').val(),
                month: $('#filterMonth').val(),
                year: $('#filterYear').val()
            };
        }

        function loadLate() {
            if (!DTR_LATE_PERMISSIONS.view) {
                render([]);
                return;
            }

            ajaxRequest({
                method: 'GET',
                url: DTR_LATE_ROUTES.list,
                data: getFilters(),
                successCallback: function (res) {
                    render(res.data || []);
                },
                errorCallback: function (err) {
                    console.error('DTRLateSummary list error', err);
                    render([]);
                }
            });
        }

        function applyDynamicColumnClasses() {
            const mm = $('#filterMonth').val();
            const yy = Number($('#filterYear').val());

            if (!mm || !yy) return;

            const dmax = daysInMonth(yy, Number(mm));
            const totalIndex = 2 + (dmax * 2);
            const amDaysIndex = totalIndex + 1;
            const pmDaysIndex = totalIndex + 2;

            $('#lateTable tbody tr').each(function () {
                const $td = $(this).find('td');

                $td.eq(0).addClass('sticky-left col-no');
                $td.eq(1).addClass('sticky-left-2 col-name');

                for (let i = 2; i < totalIndex; i++) {
                    $td.eq(i).addClass('col-day');
                }

                $td.eq(totalIndex).addClass('col-total');
                $td.eq(amDaysIndex).addClass('col-days');
                $td.eq(pmDaysIndex).addClass('col-days');
            });

            if (dtrLateTable) {
                dtrLateTable.columns.adjust();
            }
        }

        function render(rows) {
            if (!dtrLateTable) return;

            dtrLateTable.clear();

            const mm = $('#filterMonth').val();
            const yy = Number($('#filterYear').val());

            if (!mm || !yy) {
                dtrLateTable.draw();
                return;
            }

            const dmax = daysInMonth(yy, Number(mm));

            rows.forEach((r, idx) => {
                const cells = [];

                cells.push(`<div class="cell-value">${idx + 1}</div>`);
                cells.push(`<div class="employee-name">${r.employee_name ?? ''}</div>`);

                for (let d = 1; d <= dmax; d++) {
                    const dayKey = String(d).padStart(2, '0');
                    cells.push(`<span class="cell-value">${r.days?.[dayKey]?.am ?? ''}</span>`);
                    cells.push(`<span class="cell-value">${r.days?.[dayKey]?.pm ?? ''}</span>`);
                }

                cells.push(`<span class="cell-value fw-semibold">${r.total ?? ''}</span>`);
                cells.push(`<span class="cell-value">${r.days_am ?? 0}</span>`);
                cells.push(`<span class="cell-value">${r.days_pm ?? 0}</span>`);

                dtrLateTable.row.add(cells);
            });

            dtrLateTable.draw();
            applyTableSearch();
        }

        function setDefaultFilters() {
            try {
                const d = new Date();
                $('#filterMonth').val(String(d.getMonth() + 1).padStart(2, '0')).trigger('change');
                $('#filterYear').val(String(d.getFullYear())).trigger('change');
            } catch (e) {
                console.error('Failed to set default date filters.', e);
            }
        }

        function handleView() {
            rebuild();
            loadLate();
        }

        function handlePrint() {
            if (!DTR_LATE_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to print this report.', 'warning');
                } else {
                    alert('You do not have permission to print this report.');
                }
                return;
            }

            window.print();
        }

        function handleDownload() {
            if (!DTR_LATE_PERMISSIONS.download) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to download this report.', 'warning');
                } else {
                    alert('You do not have permission to download this report.');
                }
                return;
            }

            const params = new URLSearchParams({
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
                branch_id: $('#filterBranch').val() || '',
                department_id: $('#filterDepartment').val() || ''
            });

            window.location.href = `${DTR_LATE_ROUTES.download}?${params.toString()}`;
        }

        function bindEvents() {
            $('#lateSearch').on('keyup', function () {
                if (dtrLateTable) {
                    dtrLateTable.search(this.value).draw();
                }
            });

            $('#btnView').on('click', function () {
                handleView();
            });

            $('#btnPrint').on('click', function () {
                handlePrint();
            });

            $('#btnDownload').on('click', function () {
                handleDownload();
            });

            $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').on('change', function () {
                rebuild();
                loadLate();
            });
        }

        initSelect2();
        applyPermissions();
        setDefaultFilters();
        rebuild();
        loadLate();
        bindEvents();
    });

})(jQuery);