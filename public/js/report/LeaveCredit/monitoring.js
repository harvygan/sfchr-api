const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtSummary = null;
let dtSL = null;
let dtVL = null;

$(document).ready(function () {
    initializeDefaults();
    initializeSelect2();
    applyPermissionUI();
    rebuildTables();
    bindEvents();
    bindResizeEvents();

    if (!PERMISSIONS.view) {
        disableViewUI();
        renderSummary([]);
        renderDaily('SL', []);
        renderDaily('VL', []);
        return;
    }

    loadAll();
});

function initializeDefaults() {
    const currentMonth = String(new Date().getMonth() + 1);
    $('#filterMonth').val(currentMonth);
}

function initializeSelect2() {
    if (!$.fn.select2) return;

    const s2 = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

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

    $('#filterMonth').select2({
        ...s2,
        minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
        ...s2,
        minimumResultsForSearch: Infinity
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.download) {
        $('#btnDownload').prop('disabled', true).hide();
    }

    if (!PERMISSIONS.view) {
        $('#btnView').prop('disabled', true);
    }
}

function disableViewUI() {
    $('#btnView').prop('disabled', true).addClass('disabled');
    $('#btnDownload').prop('disabled', true).addClass('disabled');
    $('#lcmSearch').prop('disabled', true);
    $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').prop('disabled', true);

    if ($.fn.select2) {
        $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').trigger('change.select2');
    }
}

function bindEvents() {
    $('#lcmSearch').on('keyup', function () {
        const dt = activeTable();
        if (dt) {
            dt.search(this.value).draw();
        }
    });

    $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function () {
        adjustVisibleTables();
        applyTableSearch();
    });

    $('#btnView').on('click', function () {
        if (!PERMISSIONS.view) return;
        rebuildTables();
        loadAll();
    });

    $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').on('change', function () {
        if (!PERMISSIONS.view) return;
        rebuildTables();
        loadAll();
    });

    $('#btnDownload').on('click', function () {
        if (!PERMISSIONS.download) return;

        const activeId = document.querySelector('#lcTabs .nav-link.active')?.id;
        let tab = 'summary';

        if (activeId === 'tab-sl') {
            tab = 'sl';
        } else if (activeId === 'tab-vl') {
            tab = 'vl';
        }

        const params = new URLSearchParams({
            branch_id: $('#filterBranch').val() || '',
            department_id: $('#filterDepartment').val() || '',
            month: $('#filterMonth').val() || '',
            year: $('#filterYear').val() || '',
            tab: tab
        });

        window.location.href = `${ROUTES.download}?${params.toString()}`;
    });
}

function bindResizeEvents() {
    const onResize = debounce(function () {
        adjustVisibleTables();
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

function applyTableSearch() {
    const dt = activeTable();
    if (dt) {
        dt.search($('#lcmSearch').val() || '').draw();
    }
}

function monthName(month) {
    return ({
        '01': 'January',
        '02': 'February',
        '03': 'March',
        '04': 'April',
        '05': 'May',
        '06': 'June',
        '07': 'July',
        '08': 'August',
        '09': 'September',
        '10': 'October',
        '11': 'November',
        '12': 'December'
    })[String(month).padStart(2, '0')] || '';
}

function daysInMonth(month, year) {
    return new Date(Number(year), Number(month), 0).getDate();
}

function toNum(value) {
    const num = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(num) ? 0 : num;
}

function fmt(value) {
    return toNum(value).toLocaleString(undefined, {
        minimumFractionDigits: 0,
        maximumFractionDigits: 3
    });
}

function valCell(value, extraClass = '') {
    return `<span class="cell-value ${extraClass}">${value ?? ''}</span>`;
}

function nameCell(value) {
    return `<div class="employee-name">${value ?? ''}</div>`;
}

function dtDom() {
    return (
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>"
    );
}

function buildSummaryHead() {
    const month = $('#filterMonth').val();

    return `
        <tr>
            <th class="sticky-left col-no" rowspan="3">No.</th>
            <th class="sticky-left-2 col-name" rowspan="3">Name</th>
            <th colspan="8" class="text-center">
                <div class="lc-title">Monitoring of Leave Credits</div>
                <div class="lc-subtitle">For the Month of ${monthName(month)}</div>
            </th>
            <th class="col-total" rowspan="3">Total</th>
        </tr>
        <tr>
            <th colspan="4" class="text-center">Sick Leave</th>
            <th colspan="4" class="text-center">Vacation Leave</th>
        </tr>
        <tr>
            <th class="mini col-metric">Monthly<br>Credit</th>
            <th class="mini col-metric">Earned<br>Credit</th>
            <th class="mini col-metric">Incurred<br>SL</th>
            <th class="mini col-metric">Accum.<br>SLC</th>

            <th class="mini col-metric">Monthly<br>Credit</th>
            <th class="mini col-metric">Earned<br>Credit</th>
            <th class="mini col-metric">Incurred<br>VL</th>
            <th class="mini col-metric">Accum.<br>VLC</th>
        </tr>
    `;
}

function buildDailyHead(type) {
    const month = $('#filterMonth').val();
    const year = Number($('#filterYear').val());
    const totalDays = daysInMonth(month, year);

    let row1 = `
        <tr>
            <th class="sticky-left col-no" rowspan="2">No.</th>
            <th class="sticky-left-2 col-name" rowspan="2">Name</th>
            <th class="col-total" rowspan="2">Beg.<br>Incurred<br>${type}</th>
            <th colspan="${totalDays + 1}" class="text-center">
                <div class="lc-title">${type === 'SL' ? 'Sick Leave' : 'Vacation Leave'}</div>
                <div class="lc-subtitle">For the Month of ${monthName(month)}</div>
            </th>
            <th class="col-total" rowspan="2">End.<br>Incurred<br>${type}</th>
        </tr>
    `;

    let row2 = '<tr>';
    for (let d = 1; d <= totalDays; d++) {
        row2 += `<th class="mini col-day">${d}</th>`;
    }
    row2 += '<th class="mini col-day">ST</th></tr>';

    return row1 + row2;
}

function refreshTitles() {
    $('#summaryHead').html(buildSummaryHead());
    $('#slHead').html(buildDailyHead('SL'));
    $('#vlHead').html(buildDailyHead('VL'));
}

function initSummaryTable() {
    if ($.fn.dataTable.isDataTable('#tblSummary')) {
        $('#tblSummary').DataTable().destroy();
    }

    $('#tblSummary tbody').empty();

    dtSummary = $('#tblSummary').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: true,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No data available in table'
        },
        drawCallback: function () {
            applySummaryColumnClasses();
            syncStickyHeader('#tblSummary');
        }
    });
}

function initDailyTable(selector, type) {
    if ($.fn.dataTable.isDataTable(selector)) {
        $(selector).DataTable().destroy();
    }

    $(`${selector} tbody`).empty();

    return $(selector).DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: true,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No data available in table'
        },
        drawCallback: function () {
            applyDailyColumnClasses(selector, type);
            syncStickyHeader(selector);
        }
    });
}

function rebuildTables() {
    refreshTitles();
    initSummaryTable();
    dtSL = initDailyTable('#tblSL', 'SL');
    dtVL = initDailyTable('#tblVL', 'VL');
    adjustVisibleTables();
}

function adjustVisibleTables() {
    window.requestAnimationFrame(function () {
        if ($.fn.dataTable) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }

        syncVisibleStickyHeaders();
    });
}

function activeTable() {
    const id = document.querySelector('#lcTabs .nav-link.active')?.id;

    if (id === 'tab-sl') return dtSL;
    if (id === 'tab-vl') return dtVL;
    return dtSummary;
}

function applySummaryColumnClasses() {
    $('#tblSummary tbody tr').each(function () {
        const $td = $(this).find('td');

        $td.eq(0).addClass('sticky-left col-no');
        $td.eq(1).addClass('sticky-left-2 col-name');

        for (let i = 2; i <= 9; i++) {
            $td.eq(i).addClass('col-metric');
        }

        $td.eq(10).addClass('col-total');
    });

    if (dtSummary) {
        dtSummary.columns.adjust();
    }
}

function applyDailyColumnClasses(selector, type) {
    const month = $('#filterMonth').val();
    const year = Number($('#filterYear').val());

    if (!month || !year) return;

    const totalDays = daysInMonth(month, year);
    const stIndex = 3 + totalDays;
    const endIndex = stIndex + 1;
    const dt = type === 'SL' ? dtSL : dtVL;

    $(`${selector} tbody tr`).each(function () {
        const $td = $(this).find('td');

        $td.eq(0).addClass('sticky-left col-no');
        $td.eq(1).addClass('sticky-left-2 col-name');
        $td.eq(2).addClass('col-total');

        for (let i = 3; i < stIndex; i++) {
            $td.eq(i).addClass('col-day');
        }

        $td.eq(stIndex).addClass('col-day');
        $td.eq(endIndex).addClass('col-total');
    });

    if (dt) {
        dt.columns.adjust();
    }
}

function syncStickyHeader(selector) {
    const $table = $(selector);

    if (!$table.length || !$table.is(':visible')) {
        return;
    }

    const $rows = $table.find('thead tr');
    let topOffset = 0;

    $rows.each(function (index) {
        const $row = $(this);
        const rowHeight = $row.outerHeight();

        $row.find('th').each(function () {
            $(this).css('top', `${topOffset}px`);
            $(this).css('z-index', 20 + index);
        });

        $row.find('th.sticky-left, th.sticky-left-2').each(function () {
            $(this).css('z-index', 40 + index);
        });

        topOffset += rowHeight;
    });
}

function syncVisibleStickyHeaders() {
    $('.tab-pane.show.active table').each(function () {
        syncStickyHeader(`#${this.id}`);
    });
}

function ajaxRequestSafe(options) {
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

function currentFilters() {
    return {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
    };
}

function loadAll() {
    loadSummary();
    loadDaily('SL');
    loadDaily('VL');
}

function loadSummary() {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.summary,
        data: currentFilters(),
        successCallback: function (response) {
            renderSummary(response?.data || []);
        },
        errorCallback: function (xhr) {
            console.error('Leave Credit Monitoring summary error:', xhr?.responseJSON || xhr);
            renderSummary([]);
        }
    });
}

function loadDaily(type) {
    ajaxRequestSafe({
        method: 'GET',
        url: type === 'SL' ? ROUTES.sick : ROUTES.vacation,
        data: currentFilters(),
        successCallback: function (response) {
            renderDaily(type, response?.data || []);
        },
        errorCallback: function (xhr) {
            console.error(`Leave Credit Monitoring ${type} error:`, xhr?.responseJSON || xhr);
            renderDaily(type, []);
        }
    });
}

function renderSummary(rows) {
    if (!dtSummary) return;

    dtSummary.clear();

    rows.forEach(function (row, index) {
        dtSummary.row.add([
            valCell(index + 1),
            nameCell(row.employee_name ?? ''),
            valCell(fmt(row.sl_monthly ?? 0)),
            valCell(fmt(row.sl_earned ?? 0)),
            valCell(fmt(row.sl_incurred ?? 0)),
            valCell(fmt(row.sl_accum ?? 0)),
            valCell(fmt(row.vl_monthly ?? 0)),
            valCell(fmt(row.vl_earned ?? 0)),
            valCell(fmt(row.vl_incurred ?? 0)),
            valCell(fmt(row.vl_accum ?? 0)),
            valCell(fmt(row.total_accum ?? 0), 'fw-semibold')
        ]);
    });

    dtSummary.draw(false);
    applyTableSearch();
    syncStickyHeader('#tblSummary');
}

function renderDaily(type, rows) {
    const dt = type === 'SL' ? dtSL : dtVL;
    const selector = type === 'SL' ? '#tblSL' : '#tblVL';
    const totalDays = daysInMonth($('#filterMonth').val(), $('#filterYear').val());

    if (!dt) return;

    dt.clear();

    rows.forEach(function (row, index) {
        const cells = [];

        cells.push(valCell(index + 1));
        cells.push(nameCell(row.employee_name ?? ''));
        cells.push(valCell(fmt(row.beg_incurred ?? 0)));

        for (let day = 1; day <= totalDays; day++) {
            cells.push(valCell(row[`day_${day}`] ?? ''));
        }

        cells.push(valCell(fmt(row.st ?? 0)));
        cells.push(valCell(fmt(row.end_incurred ?? 0)));

        dt.row.add(cells);
    });

    dt.draw(false);
    applyTableSearch();
    syncStickyHeader(selector);
}