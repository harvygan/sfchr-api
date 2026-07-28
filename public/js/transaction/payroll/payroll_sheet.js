// /public/js/transaction/payroll/payroll_sheet.js
const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let payrollSheetTable = null;
let payrollSheetRequestSequence = 0;
const TABLE_IDS = ['payrollSheetTable'];
const stickySyncFrames = {};

$(document).ready(function () {
    initPayrollSheetSelect2();
    bindPayrollSheetEvents();
    bindResizeEvents();
    applyPayrollSheetPermissions();
    syncPayrollSheetCoverageDates();
    adjustVisibleTables();
    queueAllTableSync();

    if (PERMISSIONS.view) {
        loadPayrollSheet();
    } else {
        setPayrollSheetStatus('You do not have permission to view payroll sheet.', true);
        destroyPayrollSheetTable();
    }
});

function dtDom() {
    return "<'dt-scroll'tr>";
}

function initPayrollSheetSelect2() {
    const select2Config = {
        width: '100%',
        dropdownAutoWidth: false
    };

    if ($.fn.select2) {
        $('#psBranch').select2({ ...select2Config, placeholder: 'All Branch', allowClear: true });
        $('#psDept').select2({ ...select2Config, placeholder: 'All Department', allowClear: true });
        $('#psMonth').select2({ ...select2Config, minimumResultsForSearch: Infinity });
        $('#psYear').select2({ ...select2Config, minimumResultsForSearch: Infinity });
        $('#psCutoff').select2({ ...select2Config, minimumResultsForSearch: Infinity });
        $('#psCoverageType').select2({ ...select2Config, minimumResultsForSearch: Infinity });
    }
}

function bindPayrollSheetEvents() {
    $('#psBranch, #psDept, #psMonth, #psYear, #psCutoff, #psCoverageType, #psCoverageFrom, #psCoverageTo, #psOnHold').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        if (['psMonth', 'psYear', 'psCutoff', 'psCoverageType'].includes(this.id)) {
            syncPayrollSheetCoverageDates();
        }

        loadPayrollSheet();
    });

    $('#payrollSheetSearch').on('keyup', function () {
        if (payrollSheetTable) {
            payrollSheetTable.search(this.value).draw();
        }
    });

    $('#btnReleasePayrollSheet').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        payrollSheetAjax({
            method: 'POST',
            url: ROUTES.release,
            data: { ...getPayrollSheetFilters(), _token: CSRF },
            successCallback: function (response) {
                Swal.fire('Released', response.message || 'Payroll released successfully.', 'success');
                loadPayrollSheet();
            }
        });
    });

    $('#btnPrintPayrollSheet').on('click', function () {
        if (!PERMISSIONS.view || !ROUTES.print) {
            return;
        }

        window.open(`${ROUTES.print}?${$.param(getPayrollSheetFilters())}`, '_blank');
    });

    $(document).on('click', '.payroll-sheet-download', function (e) {
        e.preventDefault();

        if (!PERMISSIONS.download || !ROUTES.download) {
            return;
        }

        const type = $(this).data('type');
        const url = ROUTES.download.replace('__TYPE__', String(type));

        window.location.href = `${url}?${$.param(getPayrollSheetFilters())}`;
    });

    $('#payrollSheetTable').on('change', '.js-toggle-hold', function () {
        if (!PERMISSIONS.edit) {
            $(this).prop('checked', !$(this).is(':checked'));
            return;
        }

        const checkbox = $(this);
        const employeeId = checkbox.data('employee-id');

        payrollSheetAjax({
            method: 'POST',
            url: ROUTES.toggleHold,
            data: {
                _token: CSRF,
                employee_id: employeeId,
                month: $('#psMonth').val(),
                year: $('#psYear').val(),
                cutoff: $('#psCutoff').val(),
                payroll_coverage_type: $('#psCoverageType').val() || 'cutoff',
                base_date_from: $('#psCoverageFrom').val() || '',
                base_date_to: $('#psCoverageTo').val() || '',
                on_hold: checkbox.is(':checked') ? 1 : 0
            },
            successCallback: function () {
                loadPayrollSheet();
            },
            errorCallback: function () {
                loadPayrollSheet();
            }
        });
    });
}

function bindResizeEvents() {
    const onResize = debounce(function () {
        adjustVisibleTables();
        queueAllTableSync();
    }, 120);

    $(window).on('resize orientationchange', onResize);
}

function debounce(fn, wait) {
    let timer = null;

    return function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), wait);
    };
}

function applyPayrollSheetPermissions() {
    $('#btnReleasePayrollSheet').toggle(!!PERMISSIONS.create);
    $('#payrollSheetDownloadGroup').toggle(!!PERMISSIONS.download);
    $('#btnPrintPayrollSheet').toggle(!!PERMISSIONS.view);
    $('#payrollSheetSearch').prop('disabled', !PERMISSIONS.view);
    $('#psBranch, #psDept, #psMonth, #psYear, #psCutoff, #psCoverageType, #psCoverageFrom, #psCoverageTo, #psOnHold').prop('disabled', !PERMISSIONS.view);
}

function getPayrollSheetFilters() {
    return {
        branch: $('#psBranch').val(),
        department: $('#psDept').val(),
        month: $('#psMonth').val(),
        year: $('#psYear').val(),
        cutoff: $('#psCutoff').val(),
        payroll_coverage_type: $('#psCoverageType').val() || 'cutoff',
        base_date_from: $('#psCoverageFrom').val() || '',
        base_date_to: $('#psCoverageTo').val() || '',
        on_hold: $('#psOnHold').is(':checked') ? 1 : 0
    };
}

function computePayrollSheetCoverageDates() {
    const month = parseInt($('#psMonth').val(), 10);
    const year = parseInt($('#psYear').val(), 10);
    const cutoff = String($('#psCutoff').val() || '1');
    const coverageType = String($('#psCoverageType').val() || 'cutoff');

    if (!month || !year) {
        return { fromDate: '', toDate: '' };
    }

    const monthPadded = String(month).padStart(2, '0');
    const daysInMonth = new Date(year, month, 0).getDate();

    if (coverageType === 'weekly') {
        return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-07` };
    }

    if (cutoff === '1') {
        return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-15` };
    }

    if (cutoff === '2') {
        return { fromDate: `${year}-${monthPadded}-16`, toDate: `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}` };
    }

    return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}` };
}

function syncPayrollSheetCoverageDates() {
    const dates = computePayrollSheetCoverageDates();
    $('.ps-coverage-range').toggle(($('#psCoverageType').val() || 'cutoff') !== 'cutoff');
    $('#psCoverageFrom').val(dates.fromDate);
    $('#psCoverageTo').val(dates.toDate);
}

function loadPayrollSheet() {
    payrollSheetRequestSequence += 1;
    const currentRequest = payrollSheetRequestSequence;

    setPayrollSheetStatus('Loading payroll sheet...', true);

    payrollSheetAjax({
        method: 'GET',
        url: ROUTES.load,
        data: getPayrollSheetFilters(),
        successCallback: function (response) {
            if (currentRequest !== payrollSheetRequestSequence) {
                return;
            }

            renderPayrollSheetTable((response && response.data) || {
                columns: [],
                rows: [],
                totals: {}
            });
        },
        errorCallback: function () {
            if (currentRequest !== payrollSheetRequestSequence) {
                return;
            }

            destroyPayrollSheetTable();
            setPayrollSheetStatus('Failed to load payroll sheet.', true);
        }
    });
}

function renderPayrollSheetTable(payload) {
    destroyPayrollSheetTable();

    const columns = payload.columns || [];
    const rows = payload.rows || [];
    const totals = payload.totals || {};

    $('#payrollSheetTable thead').html(buildPayrollSheetHeader(columns));
    $('#payrollSheetTable tbody').html(buildPayrollSheetRows(columns, rows));
    $('#payrollSheetTable tfoot').empty();

    payrollSheetTable = $('#payrollSheetTable').DataTable({
        destroy: true,
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        processing: false,
        lengthChange: true,
        pageLength: 10,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No payroll rows found for the selected filters.'
        },
        columnDefs: [
            { targets: 0, className: 'text-center', width: '60px' },
            { targets: 1, className: 'text-center', width: '70px' },
            { targets: 2, width: '110px' },
            { targets: 3, width: '140px' },
            { targets: 4, width: '220px' },
            { targets: 5, width: '125px' },
            { targets: -1, width: '140px' }
        ],
        drawCallback: function () {
            appendPayrollSheetTotalRow(columns, totals);
            $('#payrollSheetTable .js-toggle-hold').prop('disabled', !PERMISSIONS.edit);
            queueTableSync('payrollSheetTable');
        },
        initComplete: function () {
            queueTableSync('payrollSheetTable');
        }
    });

    if ($('#payrollSheetSearch').val()) {
        payrollSheetTable.search($('#payrollSheetSearch').val()).draw();
    } else {
        appendPayrollSheetTotalRow(columns, totals);
    }

    payrollSheetTable.columns.adjust().draw(false);
    adjustVisibleTables();
    queueTableSync('payrollSheetTable');
    setPayrollSheetStatus('', false);
}

function destroyPayrollSheetTable() {
    if ($.fn.DataTable.isDataTable('#payrollSheetTable')) {
        $('#payrollSheetTable').DataTable().destroy();
    }

    payrollSheetTable = null;
    $('#payrollSheetTable thead').empty();
    $('#payrollSheetTable tbody').empty();
    $('#payrollSheetTable tfoot').empty();

    const host = footerHost('payrollSheetTable');
    if (host) {
        host.innerHTML = '';
    }
}

function buildPayrollSheetHeader(columns) {
    let html = '<tr>'
        + '<th class="ps-col-no text-center">No.</th>'
        + '<th class="ps-col-hold text-center">Hold</th>'
        + '<th class="ps-col-id">ID</th>'
        + '<th class="ps-col-acct">Acct #</th>'
        + '<th class="ps-col-name">Name</th>';

    columns.forEach(function (column, index) {
        html += `<th class="text-end${getPayrollSheetAmountColumnClass(index)}">${escapePayrollSheetHtml(column.label)}</th>`;
    });

    html += '<th class="text-end">Total Deduction</th>'
        + '<th class="text-end ps-col-total">Total</th>'
        + '</tr>';

    return html;
}

function buildPayrollSheetRows(columns, rows) {
    return rows.map(function (row) {
        let html = '<tr>'
            + `<td class="text-center ps-col-no">${row.no || ''}</td>`
            + `<td class="text-center ps-col-hold"><input type="checkbox" class="form-check-input js-toggle-hold" data-employee-id="${row.employee_id || ''}" ${Number(row.hold) === 1 ? 'checked' : ''} ${PERMISSIONS.edit ? '' : 'disabled'}></td>`
            + `<td class="ps-col-id">${escapePayrollSheetHtml(row.employee_code || '')}</td>`
            + `<td class="ps-col-acct">${escapePayrollSheetHtml(row.acct_no || '')}</td>`
            + `<td class="ps-col-name">${escapePayrollSheetHtml(row.employee_name || '')}</td>`;

        columns.forEach(function (column, index) {
            const value = ((row.cells || {})[column.key] || 0);
            html += `<td class="text-end num${getPayrollSheetAmountColumnClass(index)}">${formatPayrollSheetMoney(value)}</td>`;
        });

        html += `<td class="text-end num">${formatPayrollSheetMoney(row.deduction_total || 0)}</td>`
            + `<td class="text-end num fw-semibold ps-col-total">${formatPayrollSheetMoney(row.total || 0)}</td>`
            + '</tr>';

        return html;
    }).join('');
}

function buildPayrollSheetTotalRow(columns, totals) {
    let html = '<tr class="total-row">'
        + '<td class="ps-col-no"></td>'
        + '<td class="ps-col-hold"></td>'
        + '<td class="ps-col-id"></td>'
        + '<td class="ps-col-acct"></td>'
        + '<td class="text-center ps-col-name">Total</td>';

    columns.forEach(function (column, index) {
        html += `<td class="text-end num${getPayrollSheetAmountColumnClass(index)}">${formatPayrollSheetMoney((totals || {})[column.key] || 0)}</td>`;
    });

    html += `<td class="text-end num">${formatPayrollSheetMoney((totals || {}).deduction_total || 0)}</td>`
        + `<td class="text-end num ps-col-total">${formatPayrollSheetMoney((totals || {}).total || 0)}</td>`
        + '</tr>';

    return html;
}

function appendPayrollSheetTotalRow(columns, totals) {
    $('#payrollSheetTable tbody tr.total-row').remove();
    $('#payrollSheetTable tbody').append(buildPayrollSheetTotalRow(columns, totals));
}

function getPayrollSheetAmountColumnClass(index) {
    return index === 0 ? ' ps-col-salary' : '';
}

function formatPayrollSheetMoney(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    const safe = Number.isNaN(number) ? 0 : number;

    return safe.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function setPayrollSheetStatus(message, visible) {
    $('#payrollSheetStatus').text(message);
    $('#payrollSheetStatus').toggleClass('is-visible', !!visible);
}

function adjustVisibleTables() {
    window.requestAnimationFrame(function () {
        if ($.fn.dataTable) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }

        syncVisibleStickyHeaders();
        renderAllFooters();
    });
}

function queueTableSync(tableIdOrSelector) {
    const selector = tableIdOrSelector.startsWith('#') ? tableIdOrSelector : `#${tableIdOrSelector}`;
    const key = selector;

    if (stickySyncFrames[key]) {
        cancelAnimationFrame(stickySyncFrames[key]);
    }

    stickySyncFrames[key] = requestAnimationFrame(function () {
        stickySyncFrames[key] = requestAnimationFrame(function () {
            syncStickyHeader(selector);
            renderFooter(selector);
        });
    });
}

function queueAllTableSync() {
    TABLE_IDS.forEach(function (id) {
        queueTableSync(id);
    });
}

function syncStickyHeader(selector) {
    const $table = $(selector);

    if (!$table.length || !$table.is(':visible')) {
        return;
    }

    const table = $table.get(0);
    const rows = Array.from(table.tHead?.rows || []);

    if (!rows.length) {
        return;
    }

    let topOffset = 0;
    const totalRows = rows.length;

    rows.forEach(function (row, index) {
        const rowHeight = Math.ceil(row.getBoundingClientRect().height || row.offsetHeight || 0);
        const baseZ = 40 + (totalRows - index);

        Array.from(row.cells).forEach(function (cell) {
            cell.style.top = `${topOffset}px`;
            cell.style.zIndex = String(baseZ);
        });

        topOffset += rowHeight;
    });
}

function syncVisibleStickyHeaders() {
    $('table:visible').each(function () {
        queueTableSync(this.id);
    });
}

function getTableApiById(tableId) {
    if (tableId === 'payrollSheetTable') {
        return payrollSheetTable;
    }

    return null;
}

function footerHost(tableId) {
    return document.querySelector(`.dt-bottom-host[data-table-host="${tableId}"]`);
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

function renderFooter(selector) {
    const $table = $(selector);
    if (!$table.length) {
        return;
    }

    const tableId = $table.attr('id');
    const dt = getTableApiById(tableId);
    const host = footerHost(tableId);

    if (!dt || !host) {
        return;
    }

    const info = dt.page.info();
    const currentLength = dt.page.len();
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
            dt.page.len(Number(this.value)).draw();
        });
    }

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') {
                dt.page('first').draw('page');
                return;
            }

            if (target === 'prev') {
                dt.page('previous').draw('page');
                return;
            }

            if (target === 'next') {
                dt.page('next').draw('page');
                return;
            }

            if (target === 'last') {
                dt.page('last').draw('page');
                return;
            }

            dt.page(Number(target)).draw('page');
        });
    });
}

function renderAllFooters() {
    TABLE_IDS.forEach(function (id) {
        renderFooter(`#${id}`);
    });
}

function escapePayrollSheetHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function payrollSheetAjax(options) {
    if (typeof ajaxRequest === 'function') {
        ajaxRequest(options);
        return;
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'Accept': 'application/json'
        },
        success: function (response) {
            if (typeof options.successCallback === 'function') {
                options.successCallback(response);
            }
        },
        error: function (xhr) {
            if (typeof options.errorCallback === 'function') {
                options.errorCallback(xhr);
                return;
            }

            Swal.fire('Error', 'Something went wrong.', 'error');
        }
    });
}
