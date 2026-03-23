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
    rebuildTables();
    applyPermissionUI();
    bindEvents();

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
    if (!$.fn.select2) {
        return;
    }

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
        $('#btnDownload').hide().prop('disabled', true);
    }
}

function disableViewUI() {
    $('#btnRefresh').prop('disabled', true).addClass('disabled');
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

        const dt = activeTable();
        if (dt) {
            dt.search($('#lcmSearch').val()).draw();
        }
    });

    $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        rebuildTables();
        loadAll();
    });

    $('#btnRefresh').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        rebuildTables();
        loadAll();
    });

    $('#btnDownload').on('click', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        const activeId = document.querySelector('#lcTabs .nav-link.active')?.id;
        let tab = 'summary';

        if (activeId === 'tab-sl') {
            tab = 'sl';
        } else if (activeId === 'tab-vl') {
            tab = 'vl';
        }

        window.location.href = `${ROUTES.download}?${$.param({
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            tab: tab
        })}`;
    });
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

function valCell(value) {
    return `<span class="lc-value-cell">${value ?? ''}</span>`;
}

function nameCell(value) {
    return `<div class="lc-name-cell">${value ?? ''}</div>`;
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
            <th class="lc-no sticky-left" rowspan="3">No.</th>
            <th class="lc-name sticky-left-2" rowspan="3">Name</th>
            <th class="lc-title" colspan="8">MONITORING OF LEAVE CREDITS FOR THE MONTH OF ${monthName(month).toUpperCase()}</th>
            <th class="lc-narrow" rowspan="3">Total<br>Accum<br>Leave<br>Credit</th>
        </tr>
        <tr>
            <th colspan="4">Sick Leave</th>
            <th colspan="4">Vacation Leave</th>
        </tr>
        <tr>
            <th class="lc-narrow">Monthly<br>Leave<br>Credit</th>
            <th class="lc-narrow">Earned<br>Leave<br>Credit</th>
            <th class="lc-narrow">Incurred<br>SL</th>
            <th class="lc-narrow">Accum.<br>SLC</th>

            <th class="lc-narrow">Monthly<br>Leave<br>Credit</th>
            <th class="lc-narrow">Earned<br>Leave<br>Credit</th>
            <th class="lc-narrow">Incurred<br>VL</th>
            <th class="lc-narrow">Accum.<br>VLC</th>
        </tr>
    `;
}

function buildDailyHead(type) {
    const month = $('#filterMonth').val();
    const year = $('#filterYear').val();
    const totalDays = daysInMonth(month, year);

    let html = `
        <tr>
            <th class="lc-no sticky-left" rowspan="2">No.</th>
            <th class="lc-name sticky-left-2" rowspan="2">Name</th>
            <th class="lc-narrow" rowspan="2">Beg.<br>Incurred<br>${type}</th>
            <th class="lc-title" colspan="${totalDays + 1}">
                ${type === 'SL' ? 'SICK LEAVE' : 'VACATION LEAVE'}<br>
                <span class="lc-subtitle">FOR THE MONTH OF ${monthName(month).toUpperCase()}</span>
            </th>
            <th class="lc-narrow" rowspan="2">End<br>Incurred<br>${type}</th>
        </tr>
        <tr>
    `;

    for (let day = 1; day <= totalDays; day++) {
        html += `<th class="lc-day">${day}</th>`;
    }

    html += '<th class="lc-day">ST</th></tr>';

    return html;
}

function refreshTitles() {
    $('#summaryHead').html(buildSummaryHead());
    $('#slHead').html(buildDailyHead('SL'));
    $('#vlHead').html(buildDailyHead('VL'));
}

function initSummaryTable() {
    if ($.fn.DataTable.isDataTable('#tblSummary')) {
        $('#tblSummary').DataTable().destroy();
    }

    $('#tblSummary tbody').empty();

    return $('#tblSummary').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        destroy: true,
        language: {
            emptyTable: 'No data available in table'
        },
        drawCallback: function () {
            applyStickyClasses('#tblSummary');
        }
    });
}

function initDailyTable(selector) {
    if ($.fn.DataTable.isDataTable(selector)) {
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
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        destroy: true,
        language: {
            emptyTable: 'No data available in table'
        },
        drawCallback: function () {
            applyStickyClasses(selector);
        }
    });
}

function rebuildTables() {
    refreshTitles();
    dtSummary = initSummaryTable();
    dtSL = initDailyTable('#tblSL');
    dtVL = initDailyTable('#tblVL');
    adjustVisibleTables();
}

function adjustVisibleTables() {
    $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
}

function activeTable() {
    const id = document.querySelector('#lcTabs .nav-link.active')?.id;

    if (id === 'tab-sl') {
        return dtSL;
    }

    if (id === 'tab-vl') {
        return dtVL;
    }

    return dtSummary;
}

function applyStickyClasses(selector) {
    $(`${selector} tbody tr`).each(function () {
        const $td = $(this).find('td');
        $td.eq(0).addClass('lc-no sticky-left');
        $td.eq(1).addClass('lc-name sticky-left-2');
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
    if (!dtSummary) {
        return;
    }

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
            valCell(fmt(row.total_accum ?? 0))
        ]);
    });

    dtSummary.draw(false);
    dtSummary.columns.adjust();
}

function renderDaily(type, rows) {
    const dt = type === 'SL' ? dtSL : dtVL;
    const totalDays = daysInMonth($('#filterMonth').val(), $('#filterYear').val());

    if (!dt) {
        return;
    }

    dt.clear();

    rows.forEach(function (row, index) {
        const tableRow = [
            valCell(index + 1),
            nameCell(row.employee_name ?? ''),
            valCell(fmt(row.beg_incurred ?? 0))
        ];

        for (let day = 1; day <= totalDays; day++) {
            tableRow.push(valCell(row[`day_${day}`] ?? ''));
        }

        tableRow.push(valCell(fmt(row.st ?? 0)));
        tableRow.push(valCell(fmt(row.end_incurred ?? 0)));

        dt.row.add(tableRow);
    });

    dt.draw(false);
    dt.columns.adjust();
}