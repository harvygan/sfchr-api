const EMPLOYEE_INFORMATION_CFG = window.pageConfig || {};
const EMPLOYEE_INFORMATION_ROUTES = EMPLOYEE_INFORMATION_CFG.routes || {};
const EMPLOYEE_INFORMATION_PERMISSIONS = EMPLOYEE_INFORMATION_CFG.permissions || {};
const EMPLOYEE_INFORMATION_CSRF = EMPLOYEE_INFORMATION_CFG.csrfToken || '';

let employeeInfoTable = null;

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

    function pick(obj, keys, fallback = '') {
        for (const key of keys) {
            if (
                obj &&
                obj[key] !== undefined &&
                obj[key] !== null &&
                String(obj[key]).trim() !== ''
            ) {
                return obj[key];
            }
        }

        return fallback;
    }

    function money(value) {
        const number = parseFloat(value);
        if (Number.isNaN(number)) return '';

        return number.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function initTable() {
        employeeInfoTable = $('#employeeInfoTable').DataTable({
            processing: false,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom:
                "<'dt-scroll'tr>" +
                "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
            columnDefs: [
                { targets: [9, 13, 14, 15], className: 'text-end' }
            ],
            language: {
                emptyTable: 'No employee records found.'
            }
        });
    }

    function initSelect2() {
        const s2 = {
            width: 'resolve',
            dropdownAutoWidth: false
        };

        if (!$.fn.select2) return;

        $('#filterStatus').select2({
            ...s2,
            minimumResultsForSearch: Infinity
        });

        $('#filterType').select2({
            ...s2,
            placeholder: 'All',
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
        if (!EMPLOYEE_INFORMATION_PERMISSIONS.view) {
            $('#empHeaderSearch').prop('disabled', true);
        }

        if (!EMPLOYEE_INFORMATION_PERMISSIONS.download) {
            $('#btnDownload').prop('disabled', true).hide();
        }

        if (!EMPLOYEE_INFORMATION_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function getFilters() {
        return {
            status: $('#filterStatus').val(),
            type: $('#filterType').val(),
            branch: $('#filterBranch').val(),
            department: $('#filterDepartment').val(),
            employee: $('#empHeaderSearch').val()
        };
    }

    function loadEmployees() {
        if (!EMPLOYEE_INFORMATION_PERMISSIONS.view) {
            render([]);
            return;
        }

        if (typeof ajaxRequest === 'function') {
            ajaxRequest({
                method: 'GET',
                url: EMPLOYEE_INFORMATION_ROUTES.list,
                data: getFilters(),
                successCallback: function (res) {
                    render(res.data || []);
                },
                errorCallback: function (xhr) {
                    console.error(xhr);
                    render([]);
                }
            });

            return;
        }

        $.ajax({
            method: 'GET',
            url: EMPLOYEE_INFORMATION_ROUTES.list,
            data: getFilters(),
            headers: {
                'X-CSRF-TOKEN': EMPLOYEE_INFORMATION_CSRF
            },
            success: function (res) {
                render(res.data || []);
            },
            error: function (xhr) {
                console.error(xhr);
                render([]);
            }
        });
    }

    function render(rows) {
        employeeInfoTable.clear();

        rows.forEach((row, index) => {
            const fullname = `${pick(row, ['lname'])}, ${pick(row, ['fname'])} ${pick(row, ['mname'])}`
                .replace(/\s+/g, ' ')
                .trim();

            const deptBranch = `${pick(row, ['branch_name'])} ${pick(row, ['department_name'])}`
                .replace(/\s+/g, ' ')
                .trim();

            const totalComp =
                parseFloat(row.salary_grade_amount || 0) +
                parseFloat(row.benefits_amount || 0);

            employeeInfoTable.row.add([
                index + 1,
                fullname.replace(/,\s*$/, ''),
                pick(row, ['ecode', 'dtrid'], ''),
                pick(row, ['present_address'], ''),
                pick(row, ['designation'], ''),
                pick(row, ['contactno'], ''),
                pick(row, ['entrydate'], ''),
                pick(row, ['dateperma'], ''),
                pick(row, ['bdate'], ''),
                pick(row, ['age'], ''),
                pick(row, ['sex'], ''),
                pick(row, ['cstatus'], ''),
                deptBranch,
                money(pick(row, ['salary_grade_amount'], 0)),
                money(pick(row, ['benefits_amount'], 0)),
                money(totalComp),
                pick(row, ['dateeffect'], ''),
                pick(row, ['sssno'], ''),
                pick(row, ['philno'], ''),
                pick(row, ['pagibigtrack'], ''),
                pick(row, ['pagibigmid'], ''),
                pick(row, ['tin'], '')
            ]);
        });

        employeeInfoTable.draw();
    }

    function handleDownload() {
        if (!EMPLOYEE_INFORMATION_PERMISSIONS.download) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to download this report.'
                });
            }
            return;
        }

        const params = $.param({
            status: $('#filterStatus').val(),
            type: $('#filterType').val(),
            branch: $('#filterBranch').val(),
            department: $('#filterDepartment').val(),
            employee: $('#empHeaderSearch').val()
        });

        window.location.href = `${EMPLOYEE_INFORMATION_ROUTES.download}?${params}`;
    }

    function handlePrint() {
        if (!EMPLOYEE_INFORMATION_PERMISSIONS.print) {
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
        $('#empHeaderSearch').on('keyup', function () {
            employeeInfoTable.search(this.value).draw();
        });

        const autoReload = debounce(function () {
            loadEmployees();
        }, 300);

        $('#filterStatus, #filterType, #filterBranch, #filterDepartment').on('change', autoReload);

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
    loadEmployees();
});