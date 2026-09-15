const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

const PERIOD_OPTIONS = {
    regular: [
        { value: '1', label: '15th of the Month' },
        { value: '2', label: '30th of the Month' },
        { value: '3', label: '15th & 30th of the Month' }
    ],
    weekly: [
        { value: '1', label: '1st Week' },
        { value: '2', label: '2nd Week' },
        { value: '3', label: '3rd Week' },
        { value: '4', label: '4th Week' },
        { value: '5', label: '5th Week' }
    ]
};

let benefitsDT = null;
let stickySyncFrame = null;

function ajaxRequestCompat(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
        success: function (response) {
            if (typeof options.successCallback === 'function') {
                options.successCallback(response);
            }
        },
        error: function (xhr) {
            if (typeof options.errorCallback === 'function') {
                options.errorCallback(xhr);
            }
        }
    });
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function toNumber(value) {
    const cleaned = String(value ?? '').replace(/,/g, '').trim();
    const num = parseFloat(cleaned);
    return Number.isNaN(num) ? 0 : num;
}

function formatMoney(value) {
    return toNumber(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function debounce(fn, delay = 250) {
    let timer;

    return function () {
        clearTimeout(timer);
        const args = arguments;
        const context = this;
        timer = setTimeout(function () {
            fn.apply(context, args);
        }, delay);
    };
}

function footerHost() {
    return document.querySelector('.dt-bottom-host[data-table-host="benefitsTable"]');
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
    if (!benefitsDT) return;

    const host = footerHost();
    if (!host) return;

    const info = benefitsDT.page.info();
    const currentLength = benefitsDT.page.len();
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
            benefitsDT.page.len(Number(this.value)).draw();
        });
    }

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') {
                benefitsDT.page('first').draw('page');
                return;
            }

            if (target === 'prev') {
                benefitsDT.page('previous').draw('page');
                return;
            }

            if (target === 'next') {
                benefitsDT.page('next').draw('page');
                return;
            }

            if (target === 'last') {
                benefitsDT.page('last').draw('page');
                return;
            }

            benefitsDT.page(Number(target)).draw('page');
        });
    });
}

function syncStickyHeader() {
    const table = document.getElementById('benefitsTable');
    if (!table || !table.tHead || !$(table).is(':visible')) return;

    const rows = Array.from(table.tHead.rows);
    let topOffset = 0;
    const totalRows = rows.length;

    rows.forEach(function (row, index) {
        const rowHeight = Math.ceil(row.getBoundingClientRect().height || row.offsetHeight || 0);
        const baseZ = 40 + (totalRows - index);

        Array.from(row.cells).forEach(function (cell) {
            cell.style.top = `${topOffset}px`;
            cell.style.zIndex = String(baseZ);
        });

        row.querySelectorAll('th.sticky-col-1, th.sticky-col-2').forEach(function (cell) {
            cell.style.zIndex = String(baseZ + 20);
        });

        topOffset += rowHeight;
    });
}

function queueStickyHeaderSync() {
    if (stickySyncFrame) {
        cancelAnimationFrame(stickySyncFrame);
    }

    stickySyncFrame = requestAnimationFrame(function () {
        stickySyncFrame = requestAnimationFrame(function () {
            syncStickyHeader();
            renderFooter();
        });
    });
}

function refreshPeriodOptions(preferredPeriod = '') {
    const scheduleType = $('#filterPayrollType').val() || 'regular';
    const options = PERIOD_OPTIONS[scheduleType] || PERIOD_OPTIONS.regular;
    const currentPeriod = String(preferredPeriod || $('#filterPeriod').val() || '');
    const fallbackPeriod = scheduleType === 'weekly' ? '1' : '3';
    const selectedPeriod = options.some((option) => option.value === currentPeriod)
        ? currentPeriod
        : fallbackPeriod;

    const $period = $('#filterPeriod');
    $period.empty();

    options.forEach(function (option) {
        $period.append(`<option value="${option.value}">${escapeHtml(option.label)}</option>`);
    });

    $period.val(selectedPeriod);

    if ($.fn.select2 && $period.hasClass('select2-hidden-accessible')) {
        $period.trigger('change.select2');
    }
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const options = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if (!$('#filterBranch').hasClass('select2-hidden-accessible')) {
        $('#filterBranch').select2({
            ...options,
            placeholder: 'All Branch',
            allowClear: true
        });
    }

    if (!$('#filterDepartment').hasClass('select2-hidden-accessible')) {
        $('#filterDepartment').select2({
            ...options,
            placeholder: 'All Department',
            allowClear: true
        });
    }

    if (!$('#filterPayrollType').hasClass('select2-hidden-accessible')) {
        $('#filterPayrollType').select2({
            ...options,
            minimumResultsForSearch: Infinity
        });
    }

    if (!$('#filterPeriod').hasClass('select2-hidden-accessible')) {
        $('#filterPeriod').select2({
            ...options,
            minimumResultsForSearch: Infinity
        });
    }
}

function loadBranches() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.branches,
        data: {},
        successCallback: function (res) {
            const rows = res.data || [];
            const $branch = $('#filterBranch');
            const current = $branch.val();

            $branch.empty().append('<option value="">All Branch</option>');

            rows.forEach(function (row) {
                $branch.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            if (current && $branch.find(`option[value="${current}"]`).length) {
                $branch.val(current);
            } else {
                $branch.val('');
            }

            if ($.fn.select2) {
                if (!$branch.hasClass('select2-hidden-accessible')) {
                    $branch.select2({
                        width: 'resolve',
                        dropdownAutoWidth: false,
                        placeholder: 'All Branch',
                        allowClear: true
                    });
                } else {
                    $branch.trigger('change.select2');
                }
            }
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load branches.', 'error');
        }
    });
}

function loadDepartments() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.departments,
        data: {
            branch_id: $('#filterBranch').val()
        },
        successCallback: function (res) {
            const rows = res.data || [];
            const $department = $('#filterDepartment');
            const current = $department.val();

            $department.empty().append('<option value="">All Department</option>');

            rows.forEach(function (row) {
                $department.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            if (current && $department.find(`option[value="${current}"]`).length) {
                $department.val(current);
            } else {
                $department.val('');
            }

            if ($.fn.select2) {
                if (!$department.hasClass('select2-hidden-accessible')) {
                    $department.select2({
                        width: 'resolve',
                        dropdownAutoWidth: false,
                        placeholder: 'All Department',
                        allowClear: true
                    });
                } else {
                    $department.trigger('change.select2');
                }
            }
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load departments.', 'error');
        }
    });
}

function initBenefitsTable() {
    if ($.fn.dataTable.isDataTable('#benefitsTable')) {
        $('#benefitsTable').DataTable().clear().destroy();
    }

    benefitsDT = $('#benefitsTable').DataTable({
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        pageLength: 25,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        info: true,
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No employee records found.'
        },
        columnDefs: [
            { targets: '_all', defaultContent: '' }
        ],
        drawCallback: function () {
            queueStickyHeaderSync();
        },
        initComplete: function () {
            queueStickyHeaderSync();
        }
    });

    applyTableSearch();
}

function resetBenefitsTableInstance() {
    if ($.fn.dataTable.isDataTable('#benefitsTable')) {
        $('#benefitsTable').DataTable().clear().destroy();
    }

    benefitsDT = null;
}

function applyTableSearch() {
    if (benefitsDT) {
        benefitsDT.search($('#benefitsSearch').val() || '').draw();
    }
}

function loadBenefits() {
    if (!PERMISSIONS.view) {
        renderBenefits({ headers: [], rows: [] });
        $('#benefitsSummary').text('You do not have permission to view this page.');
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            schedule_type: $('#filterPayrollType').val(),
            period: $('#filterPeriod').val()
        },
        successCallback: function (res) {
            renderBenefits(res.data || { headers: [], rows: [] });
        },
        errorCallback: function (xhr) {
            renderBenefits({ headers: [], rows: [] });
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load employee benefits.', 'error');
        }
    });
}

function renderBenefits(payload) {
    const headers = payload.headers || [];
    const rows = payload.rows || [];

    resetBenefitsTableInstance();

    const $theadRow = $('#headerRow');
    const $tbody = $('#benefitsTable tbody');

    let headerHtml = `
        <th class="sticky-col-1 text-center">ID</th>
        <th class="sticky-col-2">Name</th>
    `;

    headers.forEach(function (header) {
        headerHtml += `
            <th class="dynamic-col text-end">
                <div class="head-benefit">
                    <span class="title">${escapeHtml(header.name)}</span>
                    <span class="meta">${escapeHtml(header.code || '')}</span>
                </div>
            </th>
        `;
    });

    headerHtml += `
        <th class="total-col text-end">
            <div class="head-benefit">
                <span class="title">Total</span>
                <span class="meta">Scheduled Benefits</span>
            </div>
        </th>
    `;

    $theadRow.html(headerHtml);
    $tbody.empty();

    rows.forEach(function (emp) {
        let rowHtml = `
            <tr>
                <td class="sticky-col-1 text-center fw-semibold">${escapeHtml(emp.ecode ?? emp.id)}</td>
                <td class="sticky-col-2">
                    <div class="name-cell">${escapeHtml(emp.name)}</div>
                </td>
        `;

        headers.forEach(function (header) {
            const amount = emp.benefits && emp.benefits[header.id] !== undefined
                ? emp.benefits[header.id]
                : 0;

            const disabled = PERMISSIONS.edit ? '' : 'disabled';

            rowHtml += `
                <td class="text-end">
                    <input
                        type="number"
                        class="form-control form-control-sm benefit-input"
                        step="0.01"
                        min="0"
                        value="${toNumber(amount)}"
                        data-employee-id="${emp.id}"
                        data-benefit-id="${header.id}"
                        data-original="${toNumber(amount)}"
                        ${disabled}
                    >
                </td>
            `;
        });

        rowHtml += `
                <td class="text-end text-total">${formatMoney(emp.total || 0)}</td>
            </tr>
        `;

        $tbody.append(rowHtml);
    });

    initBenefitsTable();
    $('#benefitsSummary').text(`${rows.length} employee(s), ${headers.length} scheduled benefit(s).`);
    queueStickyHeaderSync();
}

function saveBenefitCell($input) {
    if (!PERMISSIONS.edit) {
        return;
    }

    const employeeId = $input.data('employee-id');
    const benefitId = $input.data('benefit-id');
    const value = toNumber($input.val());
    const original = toNumber($input.attr('data-original'));

    if (!employeeId || !benefitId) return;
    if (value === original) return;

    $input.removeClass('is-saved is-error').addClass('is-saving');

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.saveCell,
        data: {
            _token: CSRF,
            employee_id: employeeId,
            benefit_id: benefitId,
            amount: value,
            schedule_type: $('#filterPayrollType').val(),
            period: $('#filterPeriod').val()
        },
        successCallback: function (res) {
            $input.removeClass('is-saving is-error').addClass('is-saved');
            $input.attr('data-original', value);

            const $row = $input.closest('tr');
            $row.find('.text-total').text(formatMoney(res.data?.row_total ?? 0));

            setTimeout(function () {
                $input.removeClass('is-saved');
            }, 1200);
        },
        errorCallback: function (xhr) {
            $input.removeClass('is-saving is-saved').addClass('is-error');

            const msg = xhr?.responseJSON?.message || 'Failed to save benefit amount.';
            Swal.fire('Error', msg, 'error');

            setTimeout(function () {
                $input.removeClass('is-error');
                $input.val(original);
            }, 1800);
        }
    });
}

function bindEvents() {
    $('#benefitsSearch').on('keyup', function () {
        if (benefitsDT) {
            benefitsDT.search(this.value).draw();
        }
    });

    $('#filterBranch').on('change', function () {
        loadDepartments();
        loadBenefits();
    });

    $('#filterPayrollType').on('change', function () {
        refreshPeriodOptions();
        loadBenefits();
    });

    $('#filterDepartment, #filterPeriod').on('change', function () {
        loadBenefits();
    });

    $(document).on('input', '.benefit-input', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const $input = $(this);
        clearTimeout($input.data('timer'));

        const timer = setTimeout(function () {
            saveBenefitCell($input);
        }, 700);

        $input.data('timer', timer);
    });

    $(document).on('blur', '.benefit-input', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const $input = $(this);
        clearTimeout($input.data('timer'));
        saveBenefitCell($input);
    });

    $(window).on('resize orientationchange', debounce(function () {
        if (benefitsDT) {
            benefitsDT.columns.adjust();
            queueStickyHeaderSync();
        }
    }, 120));
}

$(document).ready(function () {
    refreshPeriodOptions();
    initSelect2();
    bindEvents();

    if (PERMISSIONS.view) {
        loadBranches();
        loadDepartments();
        loadBenefits();
    } else {
        renderBenefits({ headers: [], rows: [] });
        $('#benefitsSummary').text('You do not have permission to view this page.');
    }
});
