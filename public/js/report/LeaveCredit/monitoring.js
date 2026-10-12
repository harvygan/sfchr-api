const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtSummary = null;
let dtSL = null;
let dtVL = null;
let dtSIL = null;

const TABLE_IDS = ['tblSummary', 'tblSL', 'tblVL', 'tblSIL'];
const stickySyncFrames = {};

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
        renderDaily('SIL', []);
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
        $('#btnLeaveReportDownload').prop('disabled', true).hide();
    }

    if (!PERMISSIONS.view) {
        $('#btnView').prop('disabled', true);
    }
}

function disableViewUI() {
    $('#btnView').prop('disabled', true).addClass('disabled');
    $('#btnLeaveReportDownload').prop('disabled', true).addClass('disabled');
    $('#lcmSearch').prop('disabled', true);
    $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').prop('disabled', true);

    if ($.fn.select2) {
        $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').trigger('change.select2');
    }
}

function leaveSettingsScope() {
    return $('input[name="settings_scope"]:checked').val() || 'global';
}

function loadLeaveSettings() {
    const branchId = leaveSettingsScope() === 'branch' ? $('#leaveSettingsBranch').val() : '';
    $.get(ROUTES.settings, {branch_id: branchId}, function (response) {
        const data = response.data || {};
        $('#leaveSettingCompanyName').val(data.company_name || '');
        $('#leaveSettingTitle').val(data.report_title || '');
        $('#leaveSettingSubtitle').val(data.subtitle || '');
        $('#leaveSettingFooter').val(data.footer_notes || '');
        $('#leaveSettingAddress').val(data.address || '');
        $('#leaveSettingEmail').val(data.email || '');
        $('#leaveSettingContact').val(data.contact_number || '');
        $('#leaveSettingShowLogo').prop('checked', !!data.show_logo);
        $('#leaveSettingShowAddress').prop('checked', !!data.show_address);
        $('#leaveSettingShowEmail').prop('checked', !!data.show_email);
        $('#leaveSettingShowContact').prop('checked', !!data.show_contact_number);
        $('#leaveSettingLogoPreview').html(data.logo_url ? `<img src="${escapeHtml(data.logo_url)}" alt="Current logo" style="max-height:48px;max-width:180px">` : '<span class="text-muted small">No logo configured</span>');
        $('#leaveSettingsErrors').addClass('d-none').empty();
        $('#leaveReportSettingsModal').modal('show');
    }).fail(function (xhr) { showLeaveSettingsError(xhr); });
}

function showLeaveSettingsError(xhr) {
    const errors = xhr.responseJSON?.errors || {};
    const text = Object.values(errors).flat().join(' ') || xhr.responseJSON?.message || 'Unable to load or save Leave Report Settings.';
    $('#leaveSettingsErrors').removeClass('d-none').text(text);
}

function bindEvents() {
    $('#btnLeaveReportSettings').on('click', function () { if (PERMISSIONS.manageSettings) loadLeaveSettings(); });
    $('input[name="settings_scope"]').on('change', function () {
        const branch = leaveSettingsScope() === 'branch';
        $('#leaveSettingsBranchWrap').toggleClass('d-none', !branch);
        $('#leaveSettingsBranch').prop('required', branch);
        if (branch && !$('#leaveSettingsBranch').val()) $('#leaveSettingsBranch').focus();
        if ($('#leaveReportSettingsModal').hasClass('show')) loadLeaveSettings();
    });
    $('#leaveSettingsBranch').on('change', function () { if ($('#leaveReportSettingsModal').hasClass('show')) loadLeaveSettings(); });
    $('#leaveReportSettingsForm').on('submit', function (event) {
        event.preventDefault();
        const form = this;
        const data = new FormData(form);
        data.delete('settings_scope');
        data.set('show_logo', $('#leaveSettingShowLogo').is(':checked') ? '1' : '0');
        data.set('show_address', $('#leaveSettingShowAddress').is(':checked') ? '1' : '0');
        data.set('show_email', $('#leaveSettingShowEmail').is(':checked') ? '1' : '0');
        data.set('show_contact_number', $('#leaveSettingShowContact').is(':checked') ? '1' : '0');
        if (leaveSettingsScope() === 'global') data.delete('branch_id');
        $('#btnSaveLeaveReportSettings').prop('disabled', true);
        $.ajax({url: ROUTES.saveSettings, method: 'POST', data, processData: false, contentType: false, headers: {'X-CSRF-TOKEN': CSRF}}).done(function () {
            $('#leaveReportSettingsModal').modal('hide');
            if (window.Swal) Swal.fire('Saved', 'Leave Report Settings saved successfully.', 'success');
        }).fail(showLeaveSettingsError).always(function () { $('#btnSaveLeaveReportSettings').prop('disabled', false); });
    });
    $('#lcmSearch').on('keyup', function () {
        const dt = activeTable();
        if (dt) {
            dt.search(this.value).draw();
        }
    });

    $('#lcTabs [data-bs-toggle="tab"]').on('shown.bs.tab', function () {
        adjustVisibleTables();
        applyTableSearch();
        queueAllTableSync();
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

    function exportLeaveReport(route) {
        const month = String($('#filterMonth').val()).padStart(2, '0');
        const year = $('#filterYear').val();
        const params = new URLSearchParams({
            branch_id: $('#filterBranch').val() || '',
            department_id: $('#filterDepartment').val() || '',
            date_from: `${year}-${month}-01`,
            date_to: `${year}-${month}-${daysInMonth(month, year)}`,
            employee: $('#lcmSearch').val() || ''
        });
        window.location.href = `${route}?${params.toString()}`;
    }
    $('#btnLeaveReportExcel').on('click', () => { if (PERMISSIONS.download) exportLeaveReport(ROUTES.reportExcel); });
    $('#btnLeaveReportPdf').on('click', () => { if (PERMISSIONS.download) exportLeaveReport(ROUTES.reportPdf); });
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

function applyTableSearch() {
    const dt = activeTable();
    if (dt) {
        dt.search($('#lcmSearch').val() || '').draw();
    }
}

function monthName(month) {
    return ({
        '01': 'January',
        '1': 'January',
        '02': 'February',
        '2': 'February',
        '03': 'March',
        '3': 'March',
        '04': 'April',
        '4': 'April',
        '05': 'May',
        '5': 'May',
        '06': 'June',
        '6': 'June',
        '07': 'July',
        '7': 'July',
        '08': 'August',
        '8': 'August',
        '09': 'September',
        '9': 'September',
        '10': 'October',
        '11': 'November',
        '12': 'December'
    })[String(month)] || '';
}

function daysInMonth(month, year) {
    return new Date(Number(year), Number(month), 0).getDate();
}

function toNum(value) {
    const num = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(num) ? 0 : num;
}

function fmt(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    if (value === '') {
        return '';
    }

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
    return "<'dt-scroll'tr>";
}

function buildSummaryHead() {
    const month = $('#filterMonth').val();

    return `
        <tr>
            <th class="sticky-left col-no" rowspan="3">No.</th>
            <th class="sticky-left-2 col-name" rowspan="3">Name</th>
            <th colspan="12" class="text-center">
                <div class="lc-title">Monitoring of Leave Credits</div>
                <div class="lc-subtitle">For the Month of ${monthName(month)}</div>
            </th>
            <th class="col-total" rowspan="3">Total<br>Remaining</th>
            <th class="col-total" rowspan="3">Remaining<br>Leave Value</th>
        </tr>
        <tr>
            <th colspan="4" class="text-center">Sick Leave</th>
            <th colspan="4" class="text-center">Vacation Leave</th>
            <th colspan="4" class="text-center">Service Incentive Leave</th>
        </tr>
        <tr>
            <th class="mini col-metric">Monthly<br>Credit</th>
            <th class="mini col-metric">Earned<br>Credit</th>
            <th class="mini col-metric">Incurred<br>SL</th>
            <th class="mini col-metric">Remaining<br>SL</th>
            <th class="mini col-metric">Monthly<br>Credit</th>
            <th class="mini col-metric">Earned<br>Credit</th>
            <th class="mini col-metric">Incurred<br>VL</th>
            <th class="mini col-metric">Remaining<br>VL</th>
            <th class="mini col-metric">Monthly<br>Credit</th>
            <th class="mini col-metric">Earned<br>Credit</th>
            <th class="mini col-metric">Incurred<br>SIL</th>
            <th class="mini col-metric">Remaining<br>SIL</th>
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
                <div class="lc-title">${type === 'SL' ? 'Sick Leave' : (type === 'VL' ? 'Vacation Leave' : 'Service Incentive Leave')}</div>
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
    $('#silHead').html(buildDailyHead('SIL'));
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
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No data available in table'
        },
        drawCallback: function () {
            applySummaryColumnClasses();
            queueTableSync('tblSummary');
        },
        initComplete: function () {
            queueTableSync('tblSummary');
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
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No data available in table'
        },
        drawCallback: function () {
            applyDailyColumnClasses(selector, type);
            queueTableSync(selector.replace('#', ''));
        },
        initComplete: function () {
            queueTableSync(selector.replace('#', ''));
        }
    });
}

function rebuildTables() {
    refreshTitles();
    initSummaryTable();
    dtSL = initDailyTable('#tblSL', 'SL');
    dtVL = initDailyTable('#tblVL', 'VL');
    dtSIL = initDailyTable('#tblSIL', 'SIL');
    adjustVisibleTables();
    queueAllTableSync();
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

function activeTable() {
    const id = document.querySelector('#lcTabs .nav-link.active')?.id;

    if (id === 'tab-sl') return dtSL;
    if (id === 'tab-vl') return dtVL;
    if (id === 'tab-sil') return dtSIL;
    return dtSummary;
}

function applySummaryColumnClasses() {
    $('#tblSummary tbody tr').each(function () {
        const $td = $(this).find('td');

        $td.eq(0).addClass('sticky-left col-no');
        $td.eq(1).addClass('sticky-left-2 col-name');

        for (let i = 2; i <= 13; i++) {
            $td.eq(i).addClass('col-metric');
        }

        $td.eq(14).addClass('col-total');
        $td.eq(15).addClass('col-total');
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
    const dt = type === 'SL' ? dtSL : (type === 'VL' ? dtVL : dtSIL);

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

        row.querySelectorAll('th.sticky-left, th.sticky-left-2').forEach(function (cell) {
            cell.style.zIndex = String(baseZ + 20);
        });

        topOffset += rowHeight;
    });
}

function syncVisibleStickyHeaders() {
    $('.tab-pane.show.active table').each(function () {
        queueTableSync(this.id);
    });
}

function getTableApiById(tableId) {
    if (tableId === 'tblSummary') return dtSummary;
    if (tableId === 'tblSL') return dtSL;
    if (tableId === 'tblVL') return dtVL;
    if (tableId === 'tblSIL') return dtSIL;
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
    if (!$table.length) return;

    const tableId = $table.attr('id');
    const dt = getTableApiById(tableId);
    const host = footerHost(tableId);

    if (!dt || !host) return;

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

function ajaxRequestSafe(options) {
    // The shared legacy helper emits its own SweetAlert and does not declare a
    // response type. Monitoring needs the exact JSON contract so Summary
    // cannot be cleared by a helper-level response/parser mismatch while the
    // daily tabs continue rendering.
    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        dataType: 'json',
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
    }).done(options.successCallback).fail(options.errorCallback);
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
    loadDaily('SIL');
}

function loadSummary() {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.summary,
        data: currentFilters(),
        successCallback: function (response) {
            clearLoadError();
            const rows = Array.isArray(response?.data)
                ? response.data
                : (Array.isArray(response) ? response : []);
            renderSummary(rows);
        },
        errorCallback: function (xhr) {
            console.error('Leave Credit Monitoring summary error:', xhr?.responseJSON || xhr);
            showLoadError(xhr, 'summary');
            renderSummary([]);
        }
    });
}

function loadDaily(type) {
    ajaxRequestSafe({
        method: 'GET',
        url: type === 'SL' ? ROUTES.sick : (type === 'VL' ? ROUTES.vacation : ROUTES.sil),
        data: currentFilters(),
        successCallback: function (response) {
            clearLoadError();
            const rows = Array.isArray(response?.data)
                ? response.data
                : (Array.isArray(response) ? response : []);
            renderDaily(type, rows);
        },
        errorCallback: function (xhr) {
            console.error(`Leave Credit Monitoring ${type} error:`, xhr?.responseJSON || xhr);
            showLoadError(xhr, type);
            renderDaily(type, []);
        }
    });
}

function clearLoadError() {
    $('#lcmLoadError').addClass('d-none').empty();
}

function showLoadError(xhr, section) {
    const message = xhr?.responseJSON?.message || `Unable to load Leave Credit Monitoring ${section} data.`;
    $('#lcmLoadError').removeClass('d-none').text(message);
}

function renderSummary(rows) {
    if (!dtSummary) return;

    dtSummary.clear();

    rows.forEach(function (row, index) {
        dtSummary.row.add([
            valCell(index + 1),
            `${nameCell(row.employee_name ?? '')}<small class="d-block text-muted">${escapeHtml(row.status ?? 'Not Initialized')}${row.source_display ? ' · ' + escapeHtml(row.source_display) : ''}</small>`,
            valCell(fmt(row.sl_monthly)),
            valCell(fmt(row.sl_earned)),
            valCell(fmt(row.sl_incurred)),
            valCell(fmt(row.sl_accum)),
            valCell(fmt(row.vl_monthly)),
            valCell(fmt(row.vl_earned)),
            valCell(fmt(row.vl_incurred)),
            valCell(fmt(row.vl_accum)),
            valCell(row.is_sil_aware ? fmt(row.sil_monthly) : '—'),
            valCell(row.is_sil_aware ? fmt(row.sil_earned) : '—'),
            valCell(row.is_sil_aware ? fmt(row.sil_incurred) : '—'),
            valCell(row.is_sil_aware ? fmt(row.sil_accum) : '—'),
            valCell(fmt(row.total_accum), 'fw-semibold'),
            valCell(row.remaining_leave_value === null || row.remaining_leave_value === undefined
                ? '—'
                : `PHP ${toNum(row.remaining_leave_value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`, 'fw-semibold')
        ]);
    });

    dtSummary.draw(false);
    applyTableSearch();
    queueTableSync('tblSummary');
}

function renderDaily(type, rows) {
    const dt = type === 'SL' ? dtSL : (type === 'VL' ? dtVL : dtSIL);
    const selector = type === 'SL' ? '#tblSL' : (type === 'VL' ? '#tblVL' : '#tblSIL');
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
    queueTableSync(selector.replace('#', ''));
}
