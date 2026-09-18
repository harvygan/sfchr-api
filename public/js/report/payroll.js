const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const PAYROLL_REPORT_FILTER_STATE_KEY = 'hrmis.payroll-report.filter-state.v1';

let payrollTable = null;
let payrollColumns = [];
let payrollTotals = {};
let stickySyncFrame = null;
let payrollCoverageRuns = [];
let payrollReportPendingPeriod = '';
let payrollReportRestoredManualCoverage = false;
let payrollReportManualCoverage = false;

$(document).ready(function () {
    initPayrollPage();
});

function initPayrollPage() {
    initSelect2();
    restorePayrollReportFilterState();
    initPayrollTable();
    bindPayrollEvents();
    applyPermissionUI();
    syncPayrollReportCoverageDates();
    savePayrollReportFilterState();

    if (!PERMISSIONS.view) {
        renderPayrollTable([], [], {});
        renderExpenseSummary([]);
        return;
    }

    loadPeriods();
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

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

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

    $('#filterMonth').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterPeriod').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterCoverageType').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterCoverageRun').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });
}

function bindPayrollEvents() {
    $('#payrollSearch').on('keyup', function () {
        if (payrollTable) {
            payrollTable.search(this.value).draw();
        }
    });

    $('#btnPrintPage').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        const periodId = $('#filterPeriod').val();
        if (!periodId) {
            alert('Please select a payroll period first.');
            return;
        }

        window.open(ROUTES.printUbReplenishment + '?' + buildPayrollParams(), '_blank');
    });

    $('#btnUbReplenishmentSettings').on('click', openUbReplenishmentSettings);
    $('#ubReplenishmentSettingsForm').on('submit', function (event) {
        event.preventDefault();
        saveUbReplenishmentSettings();
    });
    $('#btnPayrollLetterSettings').on('click', openPayrollLetterSettings);
    $('input[name="letter_settings_scope"]').on('change', function () {
        const branch = $('input[name="letter_settings_scope"]:checked').val() === 'branch';
        $('#payrollLetterBranchWrap').toggleClass('d-none', !branch);
        $('#payrollLetterBranch').prop('required', branch);
        if ($('#payrollLetterSettingsModal').hasClass('show')) loadPayrollLetterSettings();
    });
    $('#payrollLetterBranch').on('change', function () { if ($('#payrollLetterSettingsModal').hasClass('show')) loadPayrollLetterSettings(); });
    $('#payrollLetterSettingsForm').on('submit', function (event) { event.preventDefault(); savePayrollLetterSettings(); });

    $('#btnDownload').on('click', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        const periodId = $('#filterPeriod').val();
        if (!periodId) {
            alert('Please select a payroll period first.');
            return;
        }

        window.location.href = ROUTES.download + '?' + buildPayrollParams();
    });

    $('#btnDownloadUbReplenishment').on('click', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        const periodId = $('#filterPeriod').val();
        if (!periodId) {
            alert('Please select a payroll period first.');
            return;
        }

        window.location.href = ROUTES.downloadUbReplenishment + '?' + buildPayrollParams();
    });

    $('#btnDownloadPayrollLetter, #btnDownloadPayrollLetterPdf').on('click', function (event) {
        event.preventDefault();
        if (!PERMISSIONS.download || !$('#filterPeriod').val()) {
            alert('Please select a payroll period first.');
            return;
        }
        const route = this.id === 'btnDownloadPayrollLetter' ? ROUTES.downloadPayrollLetter : ROUTES.downloadPayrollLetterPdf;
        window.location.href = route + '?' + buildPayrollParams();
    });

    $('#filterBranch, #filterDepartment, #filterCoverageFrom, #filterCoverageTo').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        if (this.id === 'filterCoverageFrom' || this.id === 'filterCoverageTo') {
            payrollReportManualCoverage = true;
            $('#filterCoverageRun').val('').trigger('change.select2');
            $('#payrollCoverageRunNote').html('<i class="bi bi-info-circle me-1"></i>Using the manually selected payroll coverage.');
        }
        savePayrollReportFilterState();
        loadPayroll();
    });

    $('#filterMonth, #filterYear').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        syncPayrollReportCoverageDates();
        savePayrollReportFilterState();
        loadPeriods();
    });

    $('#filterOnHold').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        savePayrollReportFilterState();
        loadCoverageRuns();
    });

    $('#filterCoverageRun').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        const selectedIndex = $(this).val();
        if (selectedIndex === '') {
            payrollReportManualCoverage = true;
            syncPayrollReportCoverageDates();
            savePayrollReportFilterState();
            $('#payrollCoverageRunNote').html('<i class="bi bi-info-circle me-1"></i>Using the manually selected payroll coverage.');
            loadPayroll();
            return;
        }

        applyCoverageRun(payrollCoverageRuns[Number(selectedIndex)]);
        savePayrollReportFilterState();
        loadPayroll();
    });

    $('#filterCoverageType').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        syncPayrollReportCoverageDates();
        payrollReportManualCoverage = true;
        $('#filterCoverageRun').val('').trigger('change.select2');
        savePayrollReportFilterState();
        $('#payrollCoverageRunNote').html('<i class="bi bi-info-circle me-1"></i>Using the manually selected payroll coverage.');
        loadPeriods();
    });

    $(window).on('resize orientationchange', debounce(function () {
        if (payrollTable) {
            payrollTable.columns.adjust();
            queueStickyHeaderSync();
        }
    }, 120));
}

function applyPermissionUI() {
    if (!PERMISSIONS.download) {
        $('#payrollDownloadGroup').hide();
    }

    if (!PERMISSIONS.manageUbSettings) {
        $('#btnUbReplenishmentSettings').hide();
    }

    if (!PERMISSIONS.manageLetterSettings) {
        $('#btnPayrollLetterSettings').hide();
    }

    if (!PERMISSIONS.view) {
        $('#btnPrintPage').hide();
        $('#payrollSearch').prop('disabled', true);
        $('#filterBranch').prop('disabled', true).trigger('change.select2');
        $('#filterDepartment').prop('disabled', true).trigger('change.select2');
        $('#filterMonth').prop('disabled', true).trigger('change.select2');
        $('#filterYear').prop('disabled', true).trigger('change.select2');
        $('#filterPeriod').prop('disabled', true).trigger('change.select2');
        $('#filterCoverageType').prop('disabled', true).trigger('change.select2');
        $('#filterCoverageRun').prop('disabled', true).trigger('change.select2');
        $('#filterCoverageFrom').prop('disabled', true);
        $('#filterCoverageTo').prop('disabled', true);
        $('#filterOnHold').prop('disabled', true);
        $('#btnUbReplenishmentSettings').hide();
    }
}

function getPayrollReportFilters() {
    return {
        branch_id: $('#filterBranch').val() || '',
        department_id: $('#filterDepartment').val() || '',
        month: $('#filterMonth').val() || '',
        year: $('#filterYear').val() || '',
        period_id: $('#filterPeriod').val() || '',
        payroll_coverage_type: $('#filterCoverageType').val() || 'cutoff',
        base_date_from: $('#filterCoverageFrom').val() || '',
        base_date_to: $('#filterCoverageTo').val() || '',
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    };
}

function restorePayrollReportFilterState() {
    let saved;

    try {
        saved = JSON.parse(window.localStorage.getItem(PAYROLL_REPORT_FILTER_STATE_KEY) || 'null');
    } catch (error) {
        return false;
    }

    if (!saved || typeof saved !== 'object') {
        return false;
    }

    const selectValues = {
        '#filterBranch': saved.branch,
        '#filterDepartment': saved.department,
        '#filterMonth': saved.month,
        '#filterYear': saved.year,
        '#filterCoverageType': saved.coverageType
    };

    Object.entries(selectValues).forEach(function ([selector, value]) {
        const $select = $(selector);
        if (value === undefined || value === null) {
            return;
        }

        const hasOption = $select.find('option').filter(function () {
            return String(this.value) === String(value);
        }).length > 0;

        if (hasOption) {
            $select.val(value).trigger('change.select2');
        }
    });

    if (saved.period !== undefined && saved.period !== null) {
        payrollReportPendingPeriod = String(saved.period);
    }

    if (typeof saved.coverageFrom === 'string') {
        $('#filterCoverageFrom').val(saved.coverageFrom);
    }

    if (typeof saved.coverageTo === 'string') {
        $('#filterCoverageTo').val(saved.coverageTo);
    }

    payrollReportManualCoverage = saved.manualCoverage === true;
    payrollReportRestoredManualCoverage = payrollReportManualCoverage;

    if (saved.onHold !== undefined) {
        $('#filterOnHold').prop('checked', saved.onHold === true || saved.onHold === 1 || saved.onHold === '1');
    }

    return true;
}

function savePayrollReportFilterState() {
    try {
        window.localStorage.setItem(PAYROLL_REPORT_FILTER_STATE_KEY, JSON.stringify({
            branch: String($('#filterBranch').val() || ''),
            department: String($('#filterDepartment').val() || ''),
            month: String($('#filterMonth').val() || ''),
            year: String($('#filterYear').val() || ''),
            period: String($('#filterPeriod').val() || payrollReportPendingPeriod || ''),
            coverageType: String($('#filterCoverageType').val() || 'cutoff'),
            coverageFrom: String($('#filterCoverageFrom').val() || ''),
            coverageTo: String($('#filterCoverageTo').val() || ''),
            manualCoverage: payrollReportManualCoverage,
            onHold: $('#filterOnHold').is(':checked')
        }));
    } catch (error) {
        // Payroll report remains usable when browser storage is unavailable.
    }
}

function buildPayrollParams() {
    return $.param(getPayrollReportFilters());
}

function computePayrollReportCoverageDates() {
    const month = parseInt($('#filterMonth').val(), 10);
    const year = parseInt($('#filterYear').val(), 10);
    const period = String($('#filterPeriod').val() || '1');
    const coverageType = String($('#filterCoverageType').val() || 'cutoff');

    if (!month || !year) {
        return { fromDate: '', toDate: '' };
    }

    const monthPadded = String(month).padStart(2, '0');
    const daysInMonth = new Date(year, month, 0).getDate();

    if (coverageType === 'weekly') {
        const week = Math.min(Math.max(parseInt(period, 10) || 1, 1), 5);
        const startDay = ((week - 1) * 7) + 1;
        const endDay = Math.min(startDay + 6, daysInMonth);

        if (startDay > daysInMonth) {
            return { fromDate: '', toDate: '' };
        }

        return {
            fromDate: `${year}-${monthPadded}-${String(startDay).padStart(2, '0')}`,
            toDate: `${year}-${monthPadded}-${String(endDay).padStart(2, '0')}`
        };
    }

    if (period === '1') {
        return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-15` };
    }

    if (period === '2') {
        return { fromDate: `${year}-${monthPadded}-16`, toDate: `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}` };
    }

    return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}` };
}

function syncPayrollReportCoverageDates() {
    const coverageType = String($('#filterCoverageType').val() || 'cutoff');
    const dates = computePayrollReportCoverageDates();
    const manualSelection = $('#filterCoverageRun').val() === '';
    $('.payroll-coverage-range').show();

    if (!$('#filterCoverageFrom').val()) {
        $('#filterCoverageFrom').val(dates.fromDate);
    }

    if (!$('#filterCoverageTo').val()) {
        $('#filterCoverageTo').val(dates.toDate);
    }
}

function footerHost() {
    return document.querySelector('.dt-bottom-host[data-table-host="payrollTable"]');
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
    if (!payrollTable) return;

    const host = footerHost();
    if (!host) return;

    const info = payrollTable.page.info();
    const currentLength = payrollTable.page.len();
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
            payrollTable.page.len(Number(this.value)).draw();
        });
    }

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') {
                payrollTable.page('first').draw('page');
                return;
            }

            if (target === 'prev') {
                payrollTable.page('previous').draw('page');
                return;
            }

            if (target === 'next') {
                payrollTable.page('next').draw('page');
                return;
            }

            if (target === 'last') {
                payrollTable.page('last').draw('page');
                return;
            }

            payrollTable.page(Number(target)).draw('page');
        });
    });
}

function syncStickyHeader() {
    const table = document.getElementById('payrollTable');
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

        row.querySelectorAll('th.sticky-col-1, th.sticky-col-2, th.sticky-col-3, th.sticky-col-4').forEach(function (cell) {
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

function initPayrollTable() {
    if ($.fn.dataTable.isDataTable('#payrollTable')) {
        $('#payrollTable').DataTable().destroy();
    }

    $('#payrollTable tbody').empty();
    $('#payrollTable tfoot').empty();

    payrollTable = $('#payrollTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No data available in table'
        },
        columnDefs: [
            { targets: [4, 5, 6], className: 'text-end money-col' }
        ],
        drawCallback: function () {
            applyDynamicColumnClasses();
            queueStickyHeaderSync();
        },
        initComplete: function () {
            queueStickyHeaderSync();
        }
    });
}

function rebuildPayrollTable(columns) {
    if ($.fn.DataTable.isDataTable('#payrollTable')) {
        payrollTable.destroy();
    }

    payrollColumns = Array.isArray(columns) ? columns : [];

    const $thead = $('#payrollTable thead');
    const $tbody = $('#payrollTable tbody');
    const $tfoot = $('#payrollTable tfoot');

    $tbody.empty();
    $tfoot.empty();

    if (!payrollColumns.length) {
        $thead.html(`
            <tr>
                <th class="sticky-col-1 col-no">No.</th>
                <th class="sticky-col-2 col-id">ID</th>
                <th class="sticky-col-3 col-acct">Acct #</th>
                <th class="sticky-col-4 col-name">Name</th>
                <th class="money-col text-end">Salary</th>
                <th class="money-col text-end">Total Deduction</th>
                <th class="money-col text-end">Total</th>
            </tr>
        `);
    } else {
        $thead.html(`
            <tr>
                <th class="sticky-col-1 col-no">No.</th>
                <th class="sticky-col-2 col-id">ID</th>
                <th class="sticky-col-3 col-acct">Acct #</th>
                <th class="sticky-col-4 col-name">Name</th>
                ${payrollColumns.map(function (col) {
                    return `<th class="money-col text-end">${escapeHtml(col.name || '')}</th>`;
                }).join('')}
            </tr>
        `);
    }

    payrollTable = $('#payrollTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No data available in table'
        },
        columnDefs: [
            {
                targets: payrollColumns.length
                    ? [...Array(payrollColumns.length).keys()].map(function (index) { return index + 4; })
                    : [4, 5, 6],
                className: 'text-end money-col'
            }
        ],
        drawCallback: function () {
            applyDynamicColumnClasses();
            queueStickyHeaderSync();
        },
        initComplete: function () {
            queueStickyHeaderSync();
        }
    });

    const searchValue = $('#payrollSearch').val();
    if (searchValue) {
        payrollTable.search(searchValue).draw();
    }
}

function applyDynamicColumnClasses() {
    $('#payrollTable tbody tr').each(function () {
        const $td = $(this).find('td');

        $td.eq(0).addClass('sticky-col-1 col-no');
        $td.eq(1).addClass('sticky-col-2 col-id');
        $td.eq(2).addClass('sticky-col-3 col-acct');
        $td.eq(3).addClass('sticky-col-4 col-name');

        for (let i = 4; i < $td.length; i++) {
            $td.eq(i).addClass('money-col text-end');
        }
    });

    if (payrollTable) {
        payrollTable.columns.adjust();
    }
}

function loadPeriods() {
    payrollAjax({
        method: 'GET',
        url: ROUTES.periods,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            payroll_coverage_type: $('#filterCoverageType').val() || 'cutoff'
        },
        successCallback: function (response) {
            const rows = Array.isArray(response?.data) ? response.data : [];
            renderPeriods(rows);
        },
        errorCallback: function (xhr) {
            renderPeriods([]);
            renderPayrollTable([], [], {});
            renderExpenseSummary([]);
            handlePayrollAjaxError(xhr);
        }
    });
}

function renderPeriods(rows) {
    const $period = $('#filterPeriod');
    const previousValue = $period.val();

    if ($.fn.select2 && $period.hasClass('select2-hidden-accessible')) {
        $period.select2('destroy');
    }

    $period.off('change.payrollPeriod select2:select.payrollPeriod');
    $period.empty();

    if (!Array.isArray(rows) || !rows.length) {
        $period.append('<option value="">No period</option>');
    } else {
        rows.forEach(function (row, index) {
            const requestedPeriod = payrollReportPendingPeriod || previousValue;
            const selected = requestedPeriod
                ? String(requestedPeriod) === String(row.id)
                : index === 0;

            $period.append(
                $('<option>', {
                    value: row.id,
                    text: row.title,
                    selected: selected
                })
            );
        });
    }

    payrollReportPendingPeriod = '';

    if ($.fn.select2) {
        $period.select2({
            width: 'resolve',
            dropdownAutoWidth: false,
            minimumResultsForSearch: Infinity
        });
    }

    syncPayrollReportCoverageDates();
    savePayrollReportFilterState();

    $period.on('change.payrollPeriod select2:select.payrollPeriod', function () {
        loadCoverageRuns();
    });

    loadCoverageRuns();
}

function loadCoverageRuns() {
    const periodId = $('#filterPeriod').val();

    if (!periodId || !ROUTES.coverageRuns) {
        renderPayrollTable([], [], {});
        renderExpenseSummary([]);
        return;
    }

    $('#payrollCoverageRunNote').html('<i class="bi bi-hourglass-split me-1"></i>Finding available released payroll coverage...');

    payrollAjax({
        method: 'GET',
        url: ROUTES.coverageRuns,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            period_id: periodId,
            payroll_coverage_type: $('#filterCoverageType').val() || 'cutoff',
            on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
        },
        successCallback: function (response) {
            const runs = Array.isArray(response?.data) ? response.data : [];
            payrollCoverageRuns = runs;
            renderCoverageRunOptions(runs);

            if (!runs.length) {
                syncPayrollReportCoverageDates();
                savePayrollReportFilterState();
                $('#payrollCoverageRunNote').html('<i class="bi bi-exclamation-circle me-1"></i>No released payroll coverage is available for this period.');
                loadPayroll();
                return;
            }

            if (payrollReportRestoredManualCoverage) {
                $('#filterCoverageRun').val('').trigger('change.select2');
                payrollReportRestoredManualCoverage = false;
                payrollReportManualCoverage = true;
                savePayrollReportFilterState();
                $('#payrollCoverageRunNote').html('<i class="bi bi-info-circle me-1"></i>Using the saved payroll coverage.');
                loadPayroll();
                return;
            }

            $('#filterCoverageRun').val('0').trigger('change.select2');
            applyCoverageRun(runs[0]);
            loadPayroll();
        },
        errorCallback: function (xhr) {
            $('#payrollCoverageRunNote').html('<i class="bi bi-exclamation-circle me-1"></i>Unable to determine the available payroll coverage.');
            handlePayrollAjaxError(xhr);
        }
    });
}

function renderCoverageRunOptions(runs) {
    const $run = $('#filterCoverageRun');

    if ($.fn.select2 && $run.hasClass('select2-hidden-accessible')) {
        $run.select2('destroy');
    }

    $run.empty().append($('<option>', { value: '', text: 'Manual Selection' }));
    runs.forEach(function (run, index) {
        $run.append($('<option>', { value: String(index), text: run.label || `Released payroll ${index + 1}` }));
    });

    if ($.fn.select2) {
        $run.select2({
            width: 'resolve',
            dropdownAutoWidth: false,
            minimumResultsForSearch: Infinity
        });
    }
}

function applyCoverageRun(run) {
    if (!run) {
        return;
    }

    $('#filterCoverageType').val(run.type || 'cutoff').trigger('change.select2');
    $('#filterCoverageFrom').val(run.from || '');
    $('#filterCoverageTo').val(run.to || '');
    payrollReportManualCoverage = false;
    syncPayrollReportCoverageDates();
    savePayrollReportFilterState();
    $('#payrollCoverageRunNote').html(`<i class="bi bi-check-circle me-1 text-success"></i>Available payroll selected: ${escapeHtml(run.label || 'Released payroll')}.`);
}

function openUbReplenishmentSettings() {
    if (!PERMISSIONS.manageUbSettings || !ROUTES.ubSettings) {
        return;
    }

    $.ajax({
        method: 'GET',
        url: ROUTES.ubSettings,
        headers: { Accept: 'application/json' },
        success: function (response) {
            const data = response?.data || {};
            const $form = $('#ubReplenishmentSettingsForm');

            Object.keys(data).forEach(function (key) {
                if (key === 'show_hold_salary_row') {
                    return;
                }
                $form.find(`[name="${key}"]`).val(data[key] ?? '');
            });

            $('#ubShowHoldSalaryRow').prop('checked', !!data.show_hold_salary_row);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('ubReplenishmentSettingsModal')).show();
        },
        error: function (xhr) {
            showPayrollMessage(xhr?.responseJSON?.message || 'Unable to load UB replenishment settings.', 'error');
        }
    });
}

function saveUbReplenishmentSettings() {
    if (!PERMISSIONS.manageUbSettings || !ROUTES.saveUbSettings) {
        return;
    }

    const $button = $('#btnSaveUbReplenishmentSettings');
    const originalHtml = $button.html();
    const data = $('#ubReplenishmentSettingsForm').serializeArray()
        .filter(function (item) { return item.name !== 'show_hold_salary_row'; });
    data.push({ name: 'show_hold_salary_row', value: $('#ubShowHoldSalaryRow').is(':checked') ? 1 : 0 });

    $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');

    $.ajax({
        method: 'POST',
        url: ROUTES.saveUbSettings,
        data: $.param(data),
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': CSRF
        },
        success: function (response) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('ubReplenishmentSettingsModal')).hide();
            showPayrollMessage(response?.message || 'UB replenishment settings saved.', 'success');
        },
        error: function (xhr) {
            const errors = xhr?.responseJSON?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : null;
            showPayrollMessage(firstError || xhr?.responseJSON?.message || 'Unable to save UB replenishment settings.', 'error');
        },
        complete: function () {
            $button.prop('disabled', false).html(originalHtml);
        }
    });
}

function loadPayrollLetterSettings() {
    if (!PERMISSIONS.manageLetterSettings || !ROUTES.letterSettings) return;
    const branchId = $('input[name="letter_settings_scope"]:checked').val() === 'branch' ? $('#payrollLetterBranch').val() : '';
    $.get(ROUTES.letterSettings, {branch_id: branchId}, function (response) {
        const data = response?.data || {}; const $form = $('#payrollLetterSettingsForm');
        Object.keys(data).forEach(function (key) { const $field = $form.find(`[name="${key}"]`); if ($field.length && $field.attr('type') !== 'checkbox' && key !== 'logo_url' && key !== 'logo_path') $field.val(data[key] ?? ''); });
        $('#letterSettingShowLogo').prop('checked', !!data.show_logo); $('#letterSettingShowAddress').prop('checked', !!data.show_address); $('#letterSettingShowEmail').prop('checked', !!data.show_email);
        $('#payrollLetterLogoPreview').html(data.logo_url ? `<img src="${escapeHtml(data.logo_url)}" alt="Current logo" style="max-height:48px;max-width:180px">` : '<span class="text-muted small">No logo configured</span>');
        $('#payrollLetterSettingsErrors').addClass('d-none').empty(); bootstrap.Modal.getOrCreateInstance(document.getElementById('payrollLetterSettingsModal')).show();
    }).fail(function (xhr) { showPayrollLetterSettingsError(xhr); });
}

function showPayrollLetterSettingsError(xhr) {
    const errors = xhr?.responseJSON?.errors || {}; const message = Object.values(errors).flat()[0] || xhr?.responseJSON?.message || 'Unable to load Payroll Letter settings.';
    $('#payrollLetterSettingsErrors').removeClass('d-none').text(message);
}

function savePayrollLetterSettings() {
    if (!PERMISSIONS.manageLetterSettings || !ROUTES.saveLetterSettings) return;
    const $button = $('#btnSavePayrollLetterSettings'); const original = $button.html(); const data = $('#payrollLetterSettingsForm').serializeArray();
    data.push({name: 'settings_scope', value: $('input[name="letter_settings_scope"]:checked').val() || 'global'});
    if ($('input[name="letter_settings_scope"]:checked').val() === 'global') data.push({name: 'branch_id', value: ''});
    ['show_logo', 'show_address', 'show_email'].forEach(function (name) { data.push({name, value: $('#' + (name === 'show_logo' ? 'letterSettingShowLogo' : name === 'show_address' ? 'letterSettingShowAddress' : 'letterSettingShowEmail')).is(':checked') ? 1 : 0}); });
    $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');
    $.ajax({method: 'POST', url: ROUTES.saveLetterSettings, data: $.param(data), headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF}}).done(function (response) { bootstrap.Modal.getOrCreateInstance(document.getElementById('payrollLetterSettingsModal')).hide(); showPayrollMessage(response?.message || 'Payroll Letter settings saved.', 'success'); }).fail(showPayrollLetterSettingsError).always(function () { $button.prop('disabled', false).html(original); });
}

function showPayrollMessage(message, type) {
    if (typeof Swal !== 'undefined') {
        Swal.fire(type === 'success' ? 'Saved' : 'Error', message, type);
        return;
    }

    alert(message);
}

function openPayrollLetterSettings() {
    if (!PERMISSIONS.manageLetterSettings || !ROUTES.letterSettings) {
        return;
    }

    loadPayrollLetterSettings();
}

function loadPayroll() {
    const periodId = $('#filterPeriod').val();

    if (!periodId) {
        renderPayrollTable([], [], {});
        renderExpenseSummary([]);
        return;
    }

    payrollAjax({
        method: 'GET',
        url: ROUTES.list,
        data: getPayrollReportFilters(),
        successCallback: function (response) {
            const ok = response?.success === true || response?.status === true;

            if (!ok) {
                renderPayrollTable([], [], {});
                renderExpenseSummary([]);
                return;
            }

            const payload = response?.data || {};

            renderPayrollTable(
                payload.columns || [],
                payload.rows || [],
                payload.totals || {}
            );

            renderExpenseSummary(
                payload.expenses ||
                payload.expense_summary ||
                payload.expenseSummary ||
                payload.summary ||
                []
            );
        },
        errorCallback: function (xhr) {
            renderPayrollTable([], [], {});
            renderExpenseSummary([]);
            handlePayrollAjaxError(xhr);
        }
    });
}

function renderPayrollTable(columns, rows, totals) {
    const normalizedColumns = Array.isArray(columns) ? columns : [];
    const normalizedRows = Array.isArray(rows) ? rows : [];

    payrollTotals = totals || {};

    const existingColumnKeys = payrollColumns.map(function (item) {
        return item.key || item.name || item;
    });

    const incomingColumnKeys = normalizedColumns.map(function (item) {
        return item.key || item.name || item;
    });

    const needsRebuild = JSON.stringify(existingColumnKeys) !== JSON.stringify(incomingColumnKeys)
        || !$.fn.DataTable.isDataTable('#payrollTable');

    if (needsRebuild) {
        rebuildPayrollTable(normalizedColumns);
    }

    payrollTable.clear();

    if (!normalizedColumns.length) {
        normalizedRows.forEach(function (row, index) {
            payrollTable.row.add([
                `<div class="cell-value">${row.no ?? (index + 1)}</div>`,
                `<div class="cell-value">${escapeHtml(row.employee_code ?? '')}</div>`,
                `<div class="cell-value">${escapeHtml(row.acct_no ?? '')}</div>`,
                `<div class="employee-name">${escapeHtml(row.employee_name ?? '')}</div>`,
                `<div class="money-value">${formatMoney(row.salary ?? row?.cells?.salary ?? 0)}</div>`,
                `<div class="money-value">${formatMoney(row.total_deduction ?? row?.cells?.total_deduction ?? 0)}</div>`,
                `<div class="money-value">${formatMoney(row.total ?? row?.cells?.total ?? 0)}</div>`
            ]);
        });

        payrollTable.row.add([
            '',
            '',
            '',
            '<div class="employee-name">TOTAL</div>',
            `<div class="money-value">${formatMoney(payrollTotals.salary ?? 0)}</div>`,
            `<div class="money-value">${formatMoney(payrollTotals.total_deduction ?? 0)}</div>`,
            `<div class="money-value">${formatMoney(payrollTotals.total ?? 0)}</div>`
        ]);
    } else {
        normalizedRows.forEach(function (row, index) {
            const cells = normalizedColumns.map(function (column) {
                let value = row?.cells?.[column.key];

                if (value === undefined || value === null) {
                    value = row?.[column.key];
                }

                if ((value === undefined || value === null) && column.key === 'total_deduction') {
                    value = row.total_deduction;
                }

                if ((value === undefined || value === null) && column.key === 'total') {
                    value = row.total;
                }

                return `<div class="money-value">${formatMoney(value ?? 0)}</div>`;
            });

            payrollTable.row.add([
                `<div class="cell-value">${row.no ?? (index + 1)}</div>`,
                `<div class="cell-value">${escapeHtml(row.employee_code ?? '')}</div>`,
                `<div class="cell-value">${escapeHtml(row.acct_no ?? '')}</div>`,
                `<div class="employee-name">${escapeHtml(row.employee_name ?? '')}</div>`,
                ...cells
            ]);
        });

        payrollTable.row.add([
            '',
            '',
            '',
            '<div class="employee-name">TOTAL</div>',
            ...normalizedColumns.map(function (column) {
                return `<div class="money-value">${formatMoney(payrollTotals?.[column.key] ?? 0)}</div>`;
            })
        ]);
    }

    payrollTable.draw(false);
    $('#payrollTable tbody tr:last').addClass('total-row');
    queueStickyHeaderSync();
}

function renderExpenseSummary(items) {
    const $box = $('#expenseSummary');
    const rows = Array.isArray(items) ? items : [];

    $box.empty();

    if (!rows.length) {
        $box.hide();
        return;
    }

    rows.forEach(function (item) {
        $box.append(`
            <div class="expense-row">
                <div class="label">${escapeHtml(item.label ?? item.name ?? item.title ?? '')}</div>
                <div class="amount">${formatMoney(item.amount ?? item.total ?? item.value ?? 0)}</div>
            </div>
        `);
    });

    $box.show();
}

function payrollAjax(options) {
    if (typeof ajaxRequest === 'function') {
        ajaxRequest(options);
        return;
    }

    $.ajax({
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

function handlePayrollAjaxError(xhr) {
    if (xhr && xhr.status === 401) {
        alert('Your session has expired. Please log in again.');
        window.location.reload();
        return;
    }

    if (xhr && xhr.status === 403) {
        alert('You are not authorized to access this report.');
        return;
    }

    if (xhr && xhr.status === 422) {
        return;
    }

    alert('An error occurred while loading payroll data.');
}

function toNumber(value) {
    const normalized = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(normalized) ? 0 : normalized;
}

function formatMoney(value) {
    return toNumber(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
