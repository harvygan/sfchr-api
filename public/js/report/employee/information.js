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

    function footerHost() {
        return document.querySelector('.dt-bottom-host[data-table-host="employeeInfoTable"]');
    }

    function pageButtons(currentPage, totalPages) {
        const pages = [];
        const start = Math.max(0, currentPage - 1);
        const end = Math.min(totalPages - 1, currentPage + 1);

        for (let i = start; i <= end; i++) {
            pages.push(i);
        }

        return pages;
    }

    function footerInfoText(info) {
        if (!info || info.recordsDisplay === 0) {
            return 'Showing 0 to 0 of 0 entries';
        }

        return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
    }

    function renderFooter() {
        if (!employeeInfoTable) return;

        const host = footerHost();
        if (!host) return;

        const info = employeeInfoTable.page.info();
        const currentLength = employeeInfoTable.page.len();
        const currentPage = info.page;
        const totalPages = Math.max(info.pages, 1);

        const numberButtons = pageButtons(currentPage, totalPages)
            .map(function (pageIndex) {
                const active = pageIndex === currentPage ? ' is-active' : '';
                return `<button type="button" class="dt-page-btn${active}" data-page="${pageIndex}">${pageIndex + 1}</button>`;
            })
            .join('');

        host.innerHTML = `
            <div class="dt-bottom">
                <div class="dt-footer__length">
                    <label class="dt-footer__label">
                        <select class="dt-footer__select form-select form-select-sm" data-role="length">
                            <option value="10" ${currentLength === 10 ? 'selected' : ''}>10</option>
                            <option value="25" ${currentLength === 25 ? 'selected' : ''}>25</option>
                            <option value="50" ${currentLength === 50 ? 'selected' : ''}>50</option>
                            <option value="100" ${currentLength === 100 ? 'selected' : ''}>100</option>
                        </select>
                        <span>entries per page</span>
                    </label>
                </div>

                <div class="dt-footer__info">
                    ${footerInfoText(info)}
                </div>

                <div class="dt-footer__paginate">
                    <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
                    <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
                    ${numberButtons}
                    <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="next" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&rsaquo;</button>
                    <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="last" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&raquo;</button>
                </div>
            </div>
        `;

        const lengthSelect = host.querySelector('[data-role="length"]');
        if (lengthSelect) {
            lengthSelect.addEventListener('change', function () {
                employeeInfoTable.page.len(Number(this.value)).draw();
            });
        }

        host.querySelectorAll('[data-page]').forEach(function (button) {
            button.addEventListener('click', function () {
                const target = this.getAttribute('data-page');

                if (target === 'first') {
                    employeeInfoTable.page('first').draw('page');
                    return;
                }

                if (target === 'prev') {
                    employeeInfoTable.page('previous').draw('page');
                    return;
                }

                if (target === 'next') {
                    employeeInfoTable.page('next').draw('page');
                    return;
                }

                if (target === 'last') {
                    employeeInfoTable.page('last').draw('page');
                    return;
                }

                employeeInfoTable.page(Number(target)).draw('page');
            });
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
            dom: "<'dt-scroll'tr>",
            columnDefs: [
                { targets: [9, 16, 17, 18], className: 'text-end' }
            ],
            language: {
                emptyTable: 'No employee records found.'
            },
            drawCallback: function () {
                renderFooter();
            },
            initComplete: function () {
                renderFooter();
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

        $('#filterEmployeeType').select2({
            ...s2,
            placeholder: 'All Employee Types',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });

        $('#filterWorkCategory').select2({
            ...s2,
            placeholder: 'All Work Categories',
            allowClear: true,
            minimumResultsForSearch: Infinity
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
            employee_type: $('#filterEmployeeType').val(),
            work_category: $('#filterWorkCategory').val(),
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
                pick(row, ['employee_type_label'], 'Regular'),
                pick(row, ['work_category_label'], 'Office'),
                pick(row, ['holiday_pay_eligible_label'], 'Yes'),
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

        employeeInfoTable.draw(false);
        renderFooter();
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
            employee_type: $('#filterEmployeeType').val(),
            work_category: $('#filterWorkCategory').val(),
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

        $('#filterStatus, #filterType, #filterBranch, #filterDepartment, #filterEmployeeType, #filterWorkCategory').on('change', autoReload);

        $('#btnPrint').on('click', function () {
            handlePrint();
        });

        $('#btnDownload').on('click', function () {
            handleDownload();
        });

        $(window).on('resize orientationchange', debounce(function () {
            if (employeeInfoTable) {
                employeeInfoTable.columns.adjust();
                renderFooter();
            }
        }, 120));
    }

    applyPermissions();
    initTable();
    initSelect2();
    bindEvents();
    loadEmployees();
});
