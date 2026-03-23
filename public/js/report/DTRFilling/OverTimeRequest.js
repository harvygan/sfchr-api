(function ($) {
    'use strict';

    const OT_REQUEST_CFG = window.dtrFilingOverTimeRequestConfig || {};
    const OT_REQUEST_ROUTES = OT_REQUEST_CFG.routes || {};
    const OT_REQUEST_PERMISSIONS = OT_REQUEST_CFG.permissions || {};
    const OT_REQUEST_CSRF = OT_REQUEST_CFG.csrfToken || '';

    let overtimeTable = null;
    let loadTimer = null;

    $(document).ready(function () {
        initDataTable();
        setDefaultDates();
        bindEvents();

        if (OT_REQUEST_PERMISSIONS.view) {
            loadOvertime();
        } else {
            renderTable([]);
        }
    });

    function initDataTable() {
        const dtDom =
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

        overtimeTable = $('#overtimeTable').DataTable({
            deferRender: true,
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: dtDom
        });
    }

    function setDefaultDates() {
        const today = new Date();
        const yyyy = today.getFullYear();
        const mm = String(today.getMonth() + 1).padStart(2, '0');
        const dd = String(today.getDate()).padStart(2, '0');
        const todayStr = `${yyyy}-${mm}-${dd}`;

        if (!$('#filterFrom').val()) {
            $('#filterFrom').val(todayStr);
        }

        if (!$('#filterTo').val()) {
            $('#filterTo').val(todayStr);
        }
    }

    function bindEvents() {
        $('#otSearch').on('keyup', function () {
            overtimeTable.search(this.value).draw();
            debounceLoad();
        });

        $('#filterFrom, #filterTo').on('change', function () {
            loadOvertime();
        });

        $('#btnPrint').on('click', function () {
            if (!OT_REQUEST_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to download or print overtime request reports.', 'warning');
                } else {
                    alert('You do not have permission to download or print overtime request reports.');
                }
                return;
            }

            window.print();
        });
    }

    function debounceLoad() {
        clearTimeout(loadTimer);
        loadTimer = setTimeout(function () {
            loadOvertime();
        }, 350);
    }

    function loadOvertime() {
        if (!OT_REQUEST_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        if (!OT_REQUEST_ROUTES.list) {
            console.error('Overtime Request list route is missing.');
            renderTable([]);
            return;
        }

        $.ajax({
            url: OT_REQUEST_ROUTES.list,
            type: 'GET',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': OT_REQUEST_CSRF
            },
            data: {
                from: $('#filterFrom').val(),
                to: $('#filterTo').val(),
                employee: $('#otSearch').val()
            },
            success: function (response) {
                renderTable(response.data || []);
            },
            error: function (xhr) {
                console.log('OT REQUEST LIST ERROR:', xhr.status, xhr.responseText);
                renderTable([]);
            }
        });
    }

    function renderTable(rows) {
        overtimeTable.clear();

        rows.forEach(function (row, index) {
            overtimeTable.row.add([
                index + 1,
                row.employee_name ?? 'EMID: -',
                row.filing_date ?? '-',
                row.inclusive_date ?? '-',
                row.purpose ?? '-',
                row.target ?? '-'
            ]);
        });

        overtimeTable.draw();

        const keyword = $('#otSearch').val();
        if (keyword) {
            overtimeTable.search(keyword).draw(false);
        }
    }

    window.loadDtrFilingOverTimeRequest = loadOvertime;

})(jQuery);