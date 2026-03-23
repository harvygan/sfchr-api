(function ($) {
    'use strict';

    const TO_CFG = window.dtrFilingTravelOrderConfig || {};
    const TO_ROUTES = TO_CFG.routes || {};
    const TO_PERMISSIONS = TO_CFG.permissions || {};
    const TO_CSRF = TO_CFG.csrfToken || '';

    let travelOrderTable = null;
    let loadTimer = null;

    $(document).ready(function () {
        initSelect2();
        initDataTable();
        setDefaultDates();
        bindEvents();

        if (TO_PERMISSIONS.view) {
            loadTravelOrders();
        } else {
            renderTravelOrders([]);
        }
    });

    function initSelect2() {
        const select2Config = {
            width: 'resolve',
            dropdownAutoWidth: false
        };

        if ($.fn.select2) {
            $('#filterBranch').select2({
                ...select2Config,
                placeholder: 'All Branch',
                allowClear: true
            });

            $('#filterDepartment').select2({
                ...select2Config,
                placeholder: 'All Department',
                allowClear: true
            });
        }
    }

    function initDataTable() {
        const dtDom =
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

        travelOrderTable = $('#toTable').DataTable({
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
            columnDefs: [
                { targets: [5, 6, 7, 8], className: 'text-center' }
            ]
        });
    }

    function setDefaultDates() {
        try {
            const today = new Date().toISOString().split('T')[0];

            if (!$('#filterFrom').val()) {
                $('#filterFrom').val(today);
            }

            if (!$('#filterTo').val()) {
                $('#filterTo').val(today);
            }
        } catch (error) {
            console.warn('Unable to set default travel order dates:', error);
        }
    }

    function bindEvents() {
        $('#toSearch').on('keyup', function () {
            travelOrderTable.search(this.value).draw();
            debounceLoad();
        });

        $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', function () {
            loadTravelOrders();
        });

        $('#btnPrint').on('click', function () {
            if (!TO_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to download or print travel order reports.', 'warning');
                } else {
                    alert('You do not have permission to download or print travel order reports.');
                }
                return;
            }

            window.print();
        });
    }

    function debounceLoad() {
        clearTimeout(loadTimer);
        loadTimer = setTimeout(function () {
            loadTravelOrders();
        }, 400);
    }

    function loadTravelOrders() {
        if (!TO_PERMISSIONS.view) {
            renderTravelOrders([]);
            return;
        }

        if (!TO_ROUTES.list) {
            console.error('Travel Order list route is missing.');
            renderTravelOrders([]);
            return;
        }

        $.ajax({
            url: TO_ROUTES.list,
            type: 'GET',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': TO_CSRF
            },
            data: {
                date_from: $('#filterFrom').val(),
                date_to: $('#filterTo').val(),
                branch: $('#filterBranch').val(),
                department: $('#filterDepartment').val(),
                employee: $('#toSearch').val()
            },
            success: function (response) {
                renderTravelOrders(response.data || []);
            },
            error: function (xhr) {
                console.log('TRAVEL ORDER LIST ERROR:', xhr.status, xhr.responseText);
                renderTravelOrders([]);
            }
        });
    }

    function renderTravelOrders(rows) {
        travelOrderTable.clear();

        rows.forEach(function (row, index) {
            travelOrderTable.row.add([
                index + 1,
                row.employee_name ?? '',
                row.date_filed ?? '',
                row.purpose ?? '',
                row.effectivity ?? '',
                row.am_in ?? '',
                row.am_out ?? '',
                row.pm_in ?? '',
                row.pm_out ?? '',
                row.superior ?? ''
            ]);
        });

        travelOrderTable.draw();

        const keyword = $('#toSearch').val();
        if (keyword) {
            travelOrderTable.search(keyword).draw(false);
        }
    }

    window.loadDtrFilingTravelOrder = loadTravelOrders;

})(jQuery);