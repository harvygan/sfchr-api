(function ($) {
    'use strict';

    const OB_CFG = window.dtrFilingOfficialBusinessConfig || {};
    const OB_ROUTES = OB_CFG.routes || {};
    const OB_PERMISSIONS = OB_CFG.permissions || {};
    const OB_CSRF = OB_CFG.csrfToken || '';

    let obTable = null;
    let loadTimer = null;

    $(document).ready(function () {
        initSelect2();
        initDataTable();
        setDefaultDates();
        bindEvents();

        if (OB_PERMISSIONS.view) {
            loadOB();
        } else {
            renderTable([]);
        }
    });

    function initSelect2() {
        const s2Config = {
            width: 'resolve',
            dropdownAutoWidth: false
        };

        if ($.fn.select2) {
            $('#filterBranch').select2({
                ...s2Config,
                placeholder: 'All Branch',
                allowClear: true
            });

            $('#filterDepartment').select2({
                ...s2Config,
                placeholder: 'All Department',
                allowClear: true
            });
        }
    }

    function initDataTable() {
        const dtDom =
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

        obTable = $('#obTable').DataTable({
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
            console.warn('Unable to set default OB dates:', error);
        }
    }

    function bindEvents() {
        $('#obSearch').on('keyup', function () {
            debounceLoad();
        });

        $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', function () {
            loadOB();
        });

        $('#btnPrint').on('click', function () {
            if (!OB_PERMISSIONS.print) {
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

    function debounceLoad() {
        clearTimeout(loadTimer);
        loadTimer = setTimeout(function () {
            loadOB();
        }, 350);
    }

    function loadOB() {
        if (!OB_ROUTES.list) {
            console.error('Official Business list route is missing.');
            renderTable([]);
            return;
        }

        $.ajax({
            url: OB_ROUTES.list,
            type: 'GET',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': OB_CSRF
            },
            data: {
                date_from: $('#filterFrom').val(),
                date_to: $('#filterTo').val(),
                branch: $('#filterBranch').val(),
                department: $('#filterDepartment').val(),
                employee: $('#obSearch').val()
            },
            success: function (response) {
                renderTable(response.data || []);
            },
            error: function (xhr) {
                console.log('OB LIST ERROR:', xhr.status, xhr.responseText);
                renderTable([]);
            }
        });
    }

    function renderTable(rows) {
        obTable.clear();

        rows.forEach(function (row, index) {
            obTable.row.add([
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

        obTable.draw();
    }

    window.loadDtrFilingOfficialBusiness = loadOB;

})(jQuery);