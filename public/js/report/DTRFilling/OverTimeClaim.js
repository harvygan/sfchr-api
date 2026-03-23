(function ($) {
    'use strict';

    const OT_CLAIM_CFG = window.dtrFilingOverTimeClaimConfig || {};
    const OT_CLAIM_ROUTES = OT_CLAIM_CFG.routes || {};
    const OT_CLAIM_PERMISSIONS = OT_CLAIM_CFG.permissions || {};
    const OT_CLAIM_CSRF = OT_CLAIM_CFG.csrfToken || '';

    let overtimeTable = null;
    let reloadTimer = null;

    $(document).ready(function () {
        initDataTable();
        setDefaultDates();
        bindEvents();

        if (OT_CLAIM_PERMISSIONS.view) {
            overtimeTable.ajax.reload();
        }
    });

    function initDataTable() {
        $.fn.dataTable.ext.errMode = 'none';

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
            dom: dtDom,

            ajax: function (data, callback) {
                const from = $('#filterFrom').val();
                const to = $('#filterTo').val();

                if (!OT_CLAIM_PERMISSIONS.view) {
                    callback({
                        draw: data.draw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: []
                    });
                    return;
                }

                if (!from || !to) {
                    callback({
                        draw: data.draw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: []
                    });
                    return;
                }

                if (!OT_CLAIM_ROUTES.list) {
                    console.error('Overtime Claim list route is missing.');
                    callback({
                        draw: data.draw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: []
                    });
                    return;
                }

                $.ajax({
                    url: OT_CLAIM_ROUTES.list,
                    type: 'GET',
                    dataType: 'json',
                    headers: {
                        'X-CSRF-TOKEN': OT_CLAIM_CSRF
                    },
                    data: {
                        draw: data.draw,
                        start: data.start,
                        length: data.length,
                        from: from,
                        to: to,
                        employee: $('#otSearch').val()
                    },
                    success: function (response) {
                        callback(response);
                    },
                    error: function (xhr) {
                        console.log('OT CLAIM LIST ERROR:', xhr.status, xhr.responseText);
                        callback({
                            draw: data.draw,
                            recordsTotal: 0,
                            recordsFiltered: 0,
                            data: []
                        });
                    }
                });
            },

            columns: [
                {
                    data: null,
                    render: function (data, type, row, meta) {
                        return meta.settings._iDisplayStart + meta.row + 1;
                    }
                },
                { data: 'employee_name', defaultContent: 'EMID: -' },
                { data: 'filing_date', defaultContent: '-' },
                { data: 'inclusive_date', defaultContent: '-' },
                { data: 'accomplishment', defaultContent: '-' }
            ]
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
            debounceReload();
        });

        $('#filterFrom, #filterTo').on('change', function () {
            overtimeTable.ajax.reload();
        });

        $('#btnPrint').on('click', function () {
            if (!OT_CLAIM_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to print this report.', 'warning');
                } else {
                    alert('You do not have permission to print this report.');
                }
                return;
            }

            window.print();
        });
    }

    function debounceReload() {
        clearTimeout(reloadTimer);
        reloadTimer = setTimeout(function () {
            overtimeTable.ajax.reload();
        }, 400);
    }

    window.loadDtrFilingOverTimeClaim = function () {
        if (overtimeTable) {
            overtimeTable.ajax.reload();
        }
    };

})(jQuery);