const DEDUCTION_LEAVE_CFG = window.pageConfig || {};
const DEDUCTION_LEAVE_ROUTES = DEDUCTION_LEAVE_CFG.routes || {};
const DEDUCTION_LEAVE_PERMISSIONS = DEDUCTION_LEAVE_CFG.permissions || {};
const DEDUCTION_LEAVE_CSRF = DEDUCTION_LEAVE_CFG.csrfToken || '';

let leaveDeductionTable = null;

$(document).ready(function () {
    function debounce(fn, delay = 350) {
        let timer;

        return function () {
            clearTimeout(timer);
            const args = arguments;
            const context = this;

            timer = setTimeout(() => fn.apply(context, args), delay);
        };
    }

    function initTable() {
        leaveDeductionTable = $('#leaveDeductionTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: "<'dt-scroll'tr>",
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            columnDefs: [
                { targets: [2], className: 'text-center' },
                { targets: [4], className: 'text-end' }
            ],
            language: {
                emptyTable: 'No deduction leave records found.'
            }
        });

        if (window.LeaveCreditDataTableFooter) {
            window.LeaveCreditDataTableFooter.bind(leaveDeductionTable);
        }
    }

    function initSelect2() {
        const s2 = {
            width: 'resolve',
            dropdownAutoWidth: false
        };

        if (!$.fn.select2) return;

        $('#filterMonth').select2({
            ...s2,
            placeholder: 'All Month',
            allowClear: true
        });

        $('#filterYear').select2({
            ...s2,
            placeholder: 'All Year',
            allowClear: true
        });

        $('#filterCutoff').select2({
            ...s2,
            placeholder: 'All Cutoff',
            allowClear: true
        });
    }

    function applyPermissions() {
        if (!DEDUCTION_LEAVE_PERMISSIONS.view) {
            $('#leaveSearch').prop('disabled', true);
        }

        if (!DEDUCTION_LEAVE_PERMISSIONS.download) {
            $('#btnDownload').prop('disabled', true).hide();
        }

        if (!DEDUCTION_LEAVE_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function getFilters() {
        return {
            month: $('#filterMonth').val() || '',
            year: $('#filterYear').val() || '',
            cutoff: $('#filterCutoff').val() || '',
            search: $('#leaveSearch').val() || ''
        };
    }

    function loadLeaveDeductions() {
        if (!DEDUCTION_LEAVE_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        if (typeof ajaxRequest === 'function') {
            ajaxRequest({
                method: 'GET',
                url: DEDUCTION_LEAVE_ROUTES.list,
                data: getFilters(),
                successCallback: function (res) {
                    renderTable(res.data || []);
                },
                errorCallback: function (xhr) {
                    console.error(xhr);
                    renderTable([]);
                }
            });

            return;
        }

        $.ajax({
            method: 'GET',
            url: DEDUCTION_LEAVE_ROUTES.list,
            data: getFilters(),
            headers: {
                'X-CSRF-TOKEN': DEDUCTION_LEAVE_CSRF
            },
            success: function (res) {
                renderTable(res.data || []);
            },
            error: function (xhr) {
                console.error(xhr);
                renderTable([]);
            }
        });
    }

    function renderTable(rows) {
        leaveDeductionTable.clear();

        rows.forEach((row, index) => {
            leaveDeductionTable.row.add([
                index + 1,
                row.employee_name ?? '',
                row.no_of_days ?? '',
                row.remarks ?? '',
                row.computation ?? ''
            ]);
        });

        leaveDeductionTable.draw();

        const keyword = $('#leaveSearch').val();
        if (keyword) {
            leaveDeductionTable.search(keyword).draw(false);
        }
    }

    function handleDownload() {
        if (!DEDUCTION_LEAVE_PERMISSIONS.download) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to download this report.'
                });
            }
            return;
        }

        const params = new URLSearchParams({
            month: $('#filterMonth').val() || '',
            year: $('#filterYear').val() || '',
            cutoff: $('#filterCutoff').val() || '',
            search: $('#leaveSearch').val() || ''
        });

        window.location.href = `${DEDUCTION_LEAVE_ROUTES.download}?${params.toString()}`;
    }

    function handlePrint() {
        if (!DEDUCTION_LEAVE_PERMISSIONS.print) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to print this report.'
                });
            }
            return;
        }

        window.print();
    }

    function bindEvents() {
        $('#leaveSearch').on('keyup', debounce(function () {
            loadLeaveDeductions();
        }, 300));

        const autoReload = debounce(function () {
            loadLeaveDeductions();
        }, 300);

        $('#filterMonth, #filterYear, #filterCutoff').on('change', autoReload);

        $('#btnPrint').on('click', function () {
            handlePrint();
        });

        $('#btnDownload').on('click', function () {
            handleDownload();
        });
    }

    applyPermissions();
    initTable();
    initSelect2();
    bindEvents();
    loadLeaveDeductions();
});
