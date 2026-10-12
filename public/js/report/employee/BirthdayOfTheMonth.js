const BIRTHDAY_MONTH_CFG = window.pageConfig || {};
const BIRTHDAY_MONTH_ROUTES = BIRTHDAY_MONTH_CFG.routes || {};
const BIRTHDAY_MONTH_PERMISSIONS = BIRTHDAY_MONTH_CFG.permissions || {};
const BIRTHDAY_MONTH_CSRF = BIRTHDAY_MONTH_CFG.csrfToken || '';

let birthdayMonthTable = null;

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
        birthdayMonthTable = $('#birthdayMonthTable').DataTable({
            processing: false,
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
                { targets: [4], className: 'text-end' }
            ],
            language: {
                emptyTable: 'No birthday celebrants found.'
            }
        });

        if (window.LeaveCreditDataTableFooter) {
            window.LeaveCreditDataTableFooter.bind(birthdayMonthTable);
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
    }

    function applyPermissions() {
        if (!BIRTHDAY_MONTH_PERMISSIONS.view) {
            $('#bomSearch').prop('disabled', true);
        }

        if (!BIRTHDAY_MONTH_PERMISSIONS.download) {
            $('#btnDownload').prop('disabled', true).hide();
        }

        if (!BIRTHDAY_MONTH_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function getFilters() {
        return {
            month: $('#filterMonth').val() || null,
            branch: $('#filterBranch').val() || null,
            department: $('#filterDepartment').val() || null,
            employee: $('#bomSearch').val() || null
        };
    }

    function renderTable(rows) {
        birthdayMonthTable.clear();

        rows.forEach((row, index) => {
            const dob = row.bdate ?? '';
            const dtrId = row.dtrid ?? '';
            const fname = row.fname ?? '';
            const lname = row.lname ?? '';
            const name = `${lname}, ${fname}`.replace(/^,\s*/, '').trim();
            const age = row.age ?? '';

            birthdayMonthTable.row.add([
                index + 1,
                dtrId,
                name,
                dob,
                age
            ]);
        });

        birthdayMonthTable.draw();
    }

    function loadBirthdays() {
        if (!BIRTHDAY_MONTH_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        if (typeof ajaxRequest === 'function') {
            ajaxRequest({
                method: 'GET',
                url: BIRTHDAY_MONTH_ROUTES.list,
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
            url: BIRTHDAY_MONTH_ROUTES.list,
            data: getFilters(),
            headers: {
                'X-CSRF-TOKEN': BIRTHDAY_MONTH_CSRF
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

    function handleDownload() {
        if (!BIRTHDAY_MONTH_PERMISSIONS.download) {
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
            branch: $('#filterBranch').val() || '',
            department: $('#filterDepartment').val() || '',
            employee: $('#bomSearch').val() || ''
        });

        window.location.href = `${BIRTHDAY_MONTH_ROUTES.download}?${params.toString()}`;
    }

    function handlePrint() {
        if (!BIRTHDAY_MONTH_PERMISSIONS.print) {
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
        $('#bomSearch').on('keyup', debounce(function () {
            loadBirthdays();
        }, 300));

        const autoReload = debounce(function () {
            loadBirthdays();
        }, 300);

        $('#filterMonth, #filterBranch, #filterDepartment').on('change', autoReload);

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
    loadBirthdays();
});
