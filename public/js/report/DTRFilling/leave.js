(function ($) {
    'use strict';

    const PAGE_CFG = window.dtrFilingLeaveConfig || {};
    const PAGE_ROUTES = PAGE_CFG.routes || {};
    const PAGE_PERMISSIONS = PAGE_CFG.permissions || {};
    const PAGE_CSRF = PAGE_CFG.csrfToken || '';

    let leaveTable;
    let loadTimer = null;

    $(document).ready(function () {
        initSelect2();
        initDataTable();
        setDefaultDates();
        bindEvents();

        if (PAGE_PERMISSIONS.view) {
            loadLeaves();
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

        leaveTable = $('#leaveTable').DataTable({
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
        try {
            const today = new Date().toISOString().split('T')[0];

            if (!$('#filterFrom').val()) {
                $('#filterFrom').val(today);
            }

            if (!$('#filterTo').val()) {
                $('#filterTo').val(today);
            }
        } catch (error) {
            console.warn('Unable to set default dates:', error);
        }
    }

    function bindEvents() {
        $('#leaveSearch').on('keyup', function () {
            leaveTable.search(this.value).draw();
            debounceLoad();
        });

        $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', function () {
            loadLeaves();
        });

        $('#btnPrint').on('click', function () {
            if (!PAGE_PERMISSIONS.print) {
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
            loadLeaves();
        }, 400);
    }

    function loadLeaves() {
        if (!PAGE_ROUTES.list) {
            console.error('DTR Filing Leave list route is missing.');
            renderTable([]);
            return;
        }

        $.ajax({
            url: PAGE_ROUTES.list,
            type: 'GET',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': PAGE_CSRF
            },
            data: {
                date_from: $('#filterFrom').val(),
                date_to: $('#filterTo').val(),
                branch: $('#filterBranch').val(),
                department: $('#filterDepartment').val(),
                employee: $('#leaveSearch').val()
            },
            success: function (response) {
                renderTable(response.data || []);
            },
            error: function (xhr) {
                console.log('LEAVE LIST ERROR:', xhr.status, xhr.responseText);
                renderTable([]);
            }
        });
    }

    function renderTable(rows) {
        leaveTable.clear();

        rows.forEach(function (row, index) {
            leaveTable.row.add([
                index + 1,
                row.employee_name ?? '',
                row.filing_date ?? '',
                row.purpose ?? '',
                row.date_from ?? '',
                row.date_to ?? '',
                row.no_of_days ?? ''
            ]);
        });

        leaveTable.draw();

        const keyword = $('#leaveSearch').val();
        if (keyword) {
            leaveTable.search(keyword).draw(false);
        }
    }

    window.loadDtrFilingLeaveReport = loadLeaves;

})(jQuery);