const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const OB_FILTER_STATE = window.HrmisFilterState?.create(CFG.permissions?.filterState || {});
const scheduleObFilterReload = window.HrmisFilterState?.createReloadScheduler
    ? window.HrmisFilterState.createReloadScheduler(() => loadObTime())
    : () => loadObTime();

let obTable = null;
let employeeTable = null;
let obModalInstance = null;
let employeeModalInstance = null;
let pickerTarget = null;
let employeeRows = [];
let obRows = [];
let scheduleCache = {};
let itineraryCache = {};
let currentObCanApprove = false;
let loadedObFormSnapshot = null;
let currentApprovalAllowance = {};
let isApprovingOb = false;
let isDisapprovingOb = false;

const TABLE_IDS = ['obTable'];
const stickySyncFrames = {};

$(document).ready(function () {
    initModals();
    initTables();
    initSelect2();
    restoreObFilterState();
    bindEvents();
    bindResizeEvents();
    applyPermissionUI();

    if (PERMISSIONS.view) {
        loadObTime();
    }
});

function initModals() {
    const obModalEl = document.getElementById('obModal');
    const employeeModalEl = document.getElementById('employeeModal');

    if (obModalEl) {
        obModalInstance = new bootstrap.Modal(obModalEl);
    }

    if (employeeModalEl) {
        employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    }
}

function initTables() {
    obTable = $('#obTable').DataTable({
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
        pageLength: 10,
        language: {
            emptyTable: 'No official business records found.'
        },
        columnDefs: [
            { targets: [3, 4, 5, 6], className: 'text-center' },
            { targets: [8], orderable: false, searchable: false, className: 'text-end' }
        ],
        drawCallback: function () {
            queueTableSync('obTable');
        },
        initComplete: function () {
            queueTableSync('obTable');
        }
    });
    window.LeaveCreditDataTableFooter?.bind(obTable);

    employeeTable = $('#employeeTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ]
    });

    adjustVisibleTables();
    queueAllTableSync();
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const pageS2 = {
        width: '100%',
        dropdownAutoWidth: false,
        dropdownParent: $('#obtime')
    };

    $('#obStatus').select2({
        ...pageS2,
        placeholder: 'All Status',
        allowClear: true
    });

    $('#obBranch').select2({
        ...pageS2,
        placeholder: 'All Branches',
        allowClear: true
    });

    $('#obDepartment').select2({
        ...pageS2,
        placeholder: 'All Departments',
        allowClear: true
    });

    const modalS2 = {
        width: '100%',
        dropdownAutoWidth: false,
        dropdownParent: $('#employeeModal')
    };

    $('#employeeFilterBranch').select2({
        ...modalS2,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#employeeFilterDepartment').select2({
        ...modalS2,
        placeholder: 'All Department',
        allowClear: true
    });
}

function bindEvents() {
    $('#obSearch').on('keyup', function () {
        if (obTable) {
            obTable.search(this.value).draw();
        }
    });

    $('#employeeModalSearch').on('keyup', function () {
        if (employeeTable) {
            employeeTable.search(this.value).draw();
        }
    });

    $('#obFrom, #obTo').on('change', function () {
        saveObFilterState();
        loadObTime();
    });

    $('#obStatus, #obBranch, #obDepartment').on('change.obFilters select2:clear.obFilters', function () {
        saveObFilterState();
        scheduleObFilterReload();
    });

    $('#obResetFilters').on('click', function () {
        OB_FILTER_STATE?.clear();
        $('#obFrom').val(new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10));
        $('#obTo').val(new Date().toISOString().slice(0, 10));
        $('#obStatus, #obBranch').val('').trigger('change.select2');
        $('#obDepartment').val('').trigger('change.select2');
        saveObFilterState();
        scheduleObFilterReload();
    });

    $('#ob_date_from, #ob_date_to').on('change', function () {
        renderDailySchedule();
        renderDailyItineraries();
    });

    $('#obDailyItineraries').on('click', '.ob-add-route', function () {
        const date = String($(this).data('date') || '');
        itineraryCache = { ...itineraryCache, ...currentItineraryValues() };
        itineraryCache[date] = itineraryCache[date] || [];
        if (itineraryCache[date].length === 1
            && !String(itineraryCache[date][0].origin || '').trim()
            && !String(itineraryCache[date][0].destination || '').trim()) {
            itineraryCache[date] = [];
        }
        itineraryCache[date].push({ origin: '', destination: '' });
        renderDailyItineraries(itineraryCache);
    });

    $('#obDailyItineraries').on('click', '.ob-remove-route', function () {
        const $row = $(this).closest('.ob-itinerary-row');
        const date = String($row.data('date') || '');
        const routeIndex = $row.index();
        itineraryCache = { ...itineraryCache, ...currentItineraryValues() };
        if (Array.isArray(itineraryCache[date])) itineraryCache[date].splice(routeIndex, 1);
        renderDailyItineraries(itineraryCache);
    });


    $('#btnOpenObModal').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }
        openObModal();
    });

    $('#btnPickEmployee').on('click', function () {
        pickerTarget = 'employee';
        openEmployeePicker();
    });

    $('#btnPickNotedBy').on('click', function () {
        pickerTarget = 'noted_by';
        openEmployeePicker();
    });

    $('#btnClearEmployee').on('click', function () {
        $('#employee_id').val('').trigger('change');
        $('#employee_name').val('');
    });

    $('#btnClearNotedBy').on('click', function () {
        $('#noted_by_id').val('');
        $('#noted_by_name').val('');
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        renderEmployees(employeeRows);
    });

    $('#employeeTable tbody').on('click', 'button[data-pick="1"]', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');

        if (pickerTarget === 'employee') {
            $('#employee_id').val(id).trigger('change');
            $('#employee_name').val(name);
        }

        if (pickerTarget === 'noted_by') {
            $('#noted_by_id').val(id);
            $('#noted_by_name').val(name);
        }

        employeeModalInstance.hide();
    });

    $('#obForm').on('submit', function (e) {
        e.preventDefault();
        saveObTime();
    });

    $('#btnApproveOb').on('click', approveObRecord);
    $('#btnDisapproveOb').on('click', disapproveObRecord);

    $('#obTable tbody').on('click', '.btn-edit-ob', function () {
        if (!PERMISSIONS.edit) {
            return;
        }
        editOb($(this).data('id'));
    });

    $('#obTable tbody').on('click', '.btn-delete-ob', function () {
        if (!PERMISSIONS.delete) {
            return;
        }
        deleteOb($(this).data('id'));
    });

    $('#obTable tbody').on('click', '.btn-print-field-work', function () {
        if (!PERMISSIONS.print) {
            return;
        }

        window.openPrintPreview(routeWithId(ROUTES.fieldWorkPrint, $(this).data('id')), 'Official Business Preview');
    });

    $('#employeeModal').on('shown.bs.modal', function () {
        adjustVisibleTables();

        if (employeeTable) {
            employeeTable.columns.adjust().draw(false);
        }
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

function dtDom() {
    return "<'dt-scroll'tr>";
}

function applyPermissionUI() {
    if (!PERMISSIONS.create) {
        $('#btnOpenObModal').hide();
    }
}

function openEmployeePicker() {
    $('#employeeModalSearch').val('');
    $('#employeeFilterBranch').val('').trigger('change');
    $('#employeeFilterDepartment').val('').trigger('change');
    loadEmployees();
    employeeModalInstance.show();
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
    TABLE_IDS.forEach(function (id) {
        queueTableSync(id);
    });
}

function getTableApiById(tableId) {
    if (tableId === 'obTable') return obTable;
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
    if (dt && window.LeaveCreditDataTableFooter) {
        window.LeaveCreditDataTableFooter.bind(dt);
        return;
    }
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

function loadObTime() {
    saveObFilterState();
    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: {
            from: $('#obFrom').val(),
            to: $('#obTo').val(),
            status: $('#obStatus').val() || '',
            branch: $('#obBranch').val() || '',
            department: $('#obDepartment').val() || ''
        },
        successCallback: function (res) {
            obRows = res.data?.list || [];
            renderObRows(obRows);
        },
        errorCallback: function (xhr) {
            obRows = [];
            obTable.clear().draw(false);
            renderFooter('#obTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load official business list.', 'error');
        }
    });
}

function restoreObFilterState() {
    const saved = OB_FILTER_STATE?.load() || {};
    if (saved.from) $('#obFrom').val(saved.from);
    if (saved.to) $('#obTo').val(saved.to);
    window.HrmisFilterState?.restoreSelectValue('#obStatus', saved.status);
    window.HrmisFilterState?.restoreSelectValue('#obBranch', saved.branch);
    window.HrmisFilterState?.restoreSelectValue('#obDepartment', saved.department);
    $('#obStatus, #obBranch, #obDepartment').trigger('change.select2');
    if (saved && Object.keys(saved).length) saveObFilterState();
}

function saveObFilterState() {
    OB_FILTER_STATE?.save({
        from: $('#obFrom').val() || '',
        to: $('#obTo').val() || '',
        status: $('#obStatus').val() || '',
        branch: $('#obBranch').val() || '',
        department: $('#obDepartment').val() || ''
    });
}

function hydrateObFilters(rows) {
    hydrateObSelect('#obBranch', 'All Branches', rows.map(row => row.branch));
    hydrateObSelect('#obDepartment', 'All Departments', rows.map(row => row.department));
}

function hydrateObSelect(selector, placeholder, values) {
    const $select = $(selector);
    const current = String($select.val() || '');
    const uniqueValues = [...new Set(values.map(value => String(value || '').trim()).filter(Boolean))]
        .sort((left, right) => left.localeCompare(right));

    $select.empty().append(new Option(placeholder, ''));
    uniqueValues.forEach(function (value) {
        $select.append(new Option(value, value));
    });

    if (current && uniqueValues.includes(current)) {
        $select.val(current);
    } else {
        $select.val('');
    }

    if ($select.hasClass('select2-hidden-accessible')) {
        $select.trigger('change.select2');
    }
}

function applyObFilters(rows) {
    const status = String($('#obStatus').val() || '');
    const branch = String($('#obBranch').val() || '');
    const department = String($('#obDepartment').val() || '');

    return rows.filter(function (row) {
        return (!status || String(row.status || '') === status)
            && (!branch || String(row.branch || '') === branch)
            && (!department || String(row.department || '') === department);
    });
}

function renderObRows(list) {
    const rows = list.map(function (row, index) {
                let actionHtml = '<div class="d-flex justify-content-end gap-1">';

                if (PERMISSIONS.edit && row.can_edit) {
                    actionHtml += `
                        <button type="button" class="btn btn-sm btn-outline-success ob-action-btn btn-edit-ob" data-id="${escapeAttr(row.id)}" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                    `;
                } else if (PERMISSIONS.edit) {
                    actionHtml += `
                        <span class="btn btn-sm btn-light border ob-action-btn text-muted" title="Locked until approval" aria-label="Locked until approval">
                            <i class="fas fa-lock"></i>
                        </span>
                    `;
                }

                if (PERMISSIONS.delete) {
                    actionHtml += `
                        <button type="button" class="btn btn-sm btn-outline-danger ob-action-btn btn-delete-ob" data-id="${escapeAttr(row.id)}" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                    `;
                }

                if (PERMISSIONS.print) {
                    actionHtml += `
                        <button type="button" class="btn btn-sm btn-success ob-action-btn btn-print-field-work" data-id="${escapeAttr(row.id)}" title="Print Official Business" aria-label="Print Official Business">
                            <i class="bi bi-printer" aria-hidden="true"></i>
                        </button>
                    `;
                }

                actionHtml += '</div>';

                return [
                    index + 1,
                    escapeHtml(row.employee_name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(time12(row.am_in ?? '')),
                    escapeHtml(time12(row.am_out ?? '')),
                    escapeHtml(time12(row.pm_in ?? '')),
                    escapeHtml(time12(row.pm_out ?? '')),
                    renderStatus(row.status),
                    actionHtml
                ];
    });

    obTable.clear().rows.add(rows).draw(false);
    obTable.columns.adjust().draw(false);
    if ($('#obSearch').val()) {
        obTable.search($('#obSearch').val()).draw();
    }
    queueTableSync('obTable');
}

function dateRange(from, to) {
    if (!from || !to || from > to) return [];

    const dates = [];
    const cursor = new Date(`${from}T00:00:00Z`);
    const end = new Date(`${to}T00:00:00Z`);

    while (cursor <= end) {
        dates.push(cursor.toISOString().slice(0, 10));
        cursor.setUTCDate(cursor.getUTCDate() + 1);
    }

    return dates;
}

function dateLabel(date) {
    const parsed = new Date(`${date}T12:00:00`);
    return Number.isNaN(parsed.getTime()) ? date : parsed.toLocaleDateString(undefined, {
        weekday: 'long', month: 'short', day: 'numeric', year: 'numeric'
    });
}

function currentScheduleValues() {
    const values = {};
    $('#obDailySchedule .ob-day-schedule').each(function () {
        const date = String($(this).data('date') || '');
        values[date] = {};
        $(this).find('[data-schedule-field]').each(function () {
            values[date][String($(this).data('schedule-field'))] = $(this).val() || '';
        });
    });
    return values;
}

function currentItineraryValues() {
    const values = {};
    $('#obDailyItineraries .ob-itinerary-row').each(function () {
        const $row = $(this);
        const date = String($row.data('date') || '');
        values[date] = values[date] || [];
        values[date].push({
            origin: $row.find('[data-itinerary-field="origin"]').val() || '',
            destination: $row.find('[data-itinerary-field="destination"]').val() || ''
        });
    });
    return values;
}

function normalizeScheduleValues(rows) {
    const values = {};
    (Array.isArray(rows) ? rows : []).forEach(function (row) {
        if (row?.date) {
            values[String(row.date).slice(0, 10)] = {
                am_in: String(row.am_in || '').slice(0, 5),
                am_out: String(row.am_out || '').slice(0, 5),
                pm_in: String(row.pm_in || '').slice(0, 5),
                pm_out: String(row.pm_out || '').slice(0, 5)
            };
        }
    });
    return values;
}

function normalizeItineraryValues(rows) {
    const values = {};
    if (rows && !Array.isArray(rows) && typeof rows === 'object') {
        Object.keys(rows).forEach(function (date) {
            values[date] = Array.isArray(rows[date]) ? rows[date].map(function (row) {
                return { origin: row.origin || '', destination: row.destination || '' };
            }) : [];
        });
        return values;
    }

    (Array.isArray(rows) ? rows : []).forEach(function (row) {
        const date = String(row?.date || '').slice(0, 10);
        if (!date) return;
        values[date] = values[date] || [];
        values[date].push({ origin: row.origin || '', destination: row.destination || '' });
    });
    return values;
}

function renderDailySchedule(scheduleRows = null) {
    const dates = dateRange($('#ob_date_from').val(), $('#ob_date_to').val());
    const currentValues = scheduleRows === null ? currentScheduleValues() : normalizeScheduleValues(scheduleRows);
    const values = scheduleRows === null
        ? { ...scheduleCache, ...currentValues }
        : currentValues;
    scheduleCache = { ...values };
    const defaults = { am_in: '08:00', am_out: '12:00', pm_in: '13:00', pm_out: '17:00' };

    $('#obDailySchedule').html(dates.map(function (date, index) {
        const day = { ...defaults, ...(values[date] || {}) };
        const fields = [
            ['am_in', 'AM IN'], ['am_out', 'AM OUT'],
            ['pm_in', 'PM IN'], ['pm_out', 'PM OUT']
        ];

        return `<section class="ob-day-plan ob-day-schedule" data-date="${escapeAttr(date)}">
            <div class="ob-day-plan-head"><span class="ob-day-index">Day ${index + 1}</span><strong>${escapeHtml(dateLabel(date))}</strong></div>
            <input type="hidden" name="daily_schedules[${index}][date]" value="${escapeAttr(date)}">
            <div class="ob-hour-grid">${fields.map(function ([field, label]) {
                return `<div class="ob-time-box"><label class="form-label">${label}</label><input type="time" class="form-control" name="daily_schedules[${index}][${field}]" data-schedule-field="${field}" value="${escapeAttr(day[field] || '')}"></div>`;
            }).join('')}</div>
        </section>`;
    }).join('') || '<div class="small text-muted">Choose a valid date range to enter the daily hours.</div>');
}

function renderDailyItineraries(itineraryRows = null) {
    const dates = dateRange($('#ob_date_from').val(), $('#ob_date_to').val());
    const currentValues = itineraryRows === null ? currentItineraryValues() : normalizeItineraryValues(itineraryRows);
    const values = itineraryRows === null
        ? { ...itineraryCache, ...currentValues }
        : currentValues;
    itineraryCache = { ...values };
    let itineraryIndex = 0;

    $('#obDailyItineraries').html(dates.map(function (date, dayIndex) {
        const routes = values[date]?.length ? values[date] : [{ origin: '', destination: '' }];
        const routeMarkup = routes.map(function (route) {
            const index = itineraryIndex++;
            return `<div class="ob-itinerary-row" data-date="${escapeAttr(date)}">
                <input type="hidden" name="itineraries[${index}][date]" value="${escapeAttr(date)}">
                <div class="ob-route-input"><label class="form-label">From</label><input type="text" class="form-control" name="itineraries[${index}][origin]" data-itinerary-field="origin" value="${escapeAttr(route.origin || '')}" placeholder="Starting point" maxlength="500" required></div>
                <div class="ob-route-input"><label class="form-label">To</label><input type="text" class="form-control" name="itineraries[${index}][destination]" data-itinerary-field="destination" value="${escapeAttr(route.destination || '')}" placeholder="Destination" maxlength="500" required></div>
                <button type="button" class="btn btn-outline-danger ob-remove-route" aria-label="Remove route" title="Remove route"><i class="bi bi-trash"></i></button>
            </div>`;
        }).join('');

        return `<section class="ob-day-plan ob-day-itinerary" data-date="${escapeAttr(date)}">
            <div class="ob-day-plan-head"><span class="ob-day-index">Day ${dayIndex + 1}</span><strong>${escapeHtml(dateLabel(date))}</strong><button type="button" class="btn btn-sm btn-outline-primary ob-add-route" data-date="${escapeAttr(date)}"><i class="bi bi-plus-lg"></i> Add route</button></div>
            <div class="ob-route-list">${routeMarkup}</div>
        </section>`;
    }).join('') || '<div class="small text-muted">Choose a valid date range to add destinations.</div>');
}

function editOb(id) {
    requestAjax({
        method: 'GET',
        url: routeWithId(ROUTES.show, id),
        data: null,
        successCallback: function (res) {
            const row = res.data || {};

            if (!row.can_edit) {
                Swal.fire('Locked', 'This official business record cannot be edited while approval is pending.', 'info');
                return;
            }

            scheduleCache = {};
            itineraryCache = {};
            $('#ob_id').val(row.id || '');
            $('#employee_id').val(row.employee_id || '');
            $('#employee_name').val(row.employee_name || '');
            $('#ob_filing_date').val(row.filing_date || '');
            $('#ob_purpose').val(row.purpose || '');
            $('#ob_date_from').val(row.travel_from || row.filing_date || getTodayDate());
            $('#ob_date_to').val(row.travel_to || row.travel_from || row.filing_date || getTodayDate());
            renderDailySchedule(row.daily_schedules || []);
            renderDailyItineraries(row.itineraries || []);
            $('#noted_by_id').val(row.noted_by_id || '');
            $('#noted_by_name').val(row.noted_by || '');
            renderAllowanceSummary(row);
            currentObCanApprove = !!row.can_approve && !!PERMISSIONS.approveOb;
            currentApprovalAllowance = {
                is_payrollable: row.is_payrollable ? 1 : 0,
                allowance_type: row.allowance_type || 'none',
                allowance_rate: row.allowance_rate ?? 0,
                allowance_days: row.allowance_days ?? '',
                allowance_amount: row.allowance_amount ?? 0,
                allowance_remarks: row.allowance_remarks || ''
            };
            $('#btnApproveOb, #btnDisapproveOb').toggleClass('d-none', !currentObCanApprove);
            $('#obSaveButtonLabel').text('Save Changes');

            // The approver preview is bound to change events. These values are
            // populated programmatically, so refresh it after the employee and
            // date range have all been restored for this record.
            $('#employee_id').trigger('change');
            loadedObFormSnapshot = editableObSnapshot();

            $('#obModalTitle').text('Edit Official Business');
            obModalInstance.show();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load record.', 'error');
        }
    });
}

function saveObTime() {
    if (!validateHourSchedule()) {
        return;
    }

    requestAjax({
        method: 'POST',
        url: ROUTES.store,
        data: $('#obForm').serialize(),
        successCallback: function (res) {
            if (res.status || res.success) {
                Swal.fire({
                    icon: 'success',
                    title: res.message || 'Official business saved successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });

                const editedId = $('#ob_id').val();
                loadObTime();
                if (editedId) {
                    editOb(editedId);
                } else {
                    obModalInstance.hide();
                    resetObForm();
                }
                return;
            }

            Swal.fire('Error', res.message || 'Save failed.', 'error');
        },
        errorCallback: function (xhr) {
            if (xhr.status === 422 && xhr.responseJSON?.errors) {
                const errors = xhr.responseJSON.errors;
                const firstKey = Object.keys(errors)[0];
                Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                return;
            }

            Swal.fire('Error', xhr.responseJSON?.message || 'Save failed.', 'error');
        }
    });
}

function editableObSnapshot() {
    return $('#ob_id, #employee_id, #ob_filing_date, #ob_purpose, #ob_date_from, #ob_date_to, #obDailySchedule input, #obDailyItineraries input').serialize();
}

function hasUnsavedObChanges() {
    return loadedObFormSnapshot !== null && editableObSnapshot() !== loadedObFormSnapshot;
}

function approveObRecord() {
    const id = $('#ob_id').val();
    if (!PERMISSIONS.approveOb || !currentObCanApprove || !id || isApprovingOb) return;
    if (hasUnsavedObChanges()) {
        Swal.fire('Save your edits first', 'Save the updated official business details before approving this request.', 'info');
        return;
    }

    Swal.fire({
        icon: 'question',
        title: 'Approve this official business request?',
        showCancelButton: true,
        confirmButtonText: 'Approve',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) return;

        isApprovingOb = true;
        $('#btnApproveOb').prop('disabled', true);
        const allowance = { ...currentApprovalAllowance };
        if (Number(allowance.is_payrollable) && allowance.allowance_type === 'per_day') {
            allowance.allowance_days = dateRange($('#ob_date_from').val(), $('#ob_date_to').val()).length;
            allowance.allowance_amount = Number(allowance.allowance_rate || 0) * allowance.allowance_days;
        }

        requestAjax({
            method: 'POST',
            url: routeWithId(ROUTES.approveOb, id),
            data: { _token: CSRF, ...allowance },
            successCallback: function (response) {
                if (response?.success || response?.status) {
                    obModalInstance.hide();
                    Swal.fire({ icon: 'success', title: response.message || 'Official business approved successfully.', timer: 1400, showConfirmButton: false });
                    loadObTime();
                    resetObForm();
                    return;
                }
                Swal.fire('Error', response?.message || 'Approval failed.', 'error');
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Approval failed.', 'error');
            },
            complete: function () {
                isApprovingOb = false;
                $('#btnApproveOb').prop('disabled', false);
            }
        });
    });
}

function disapproveObRecord() {
    const id = $('#ob_id').val();
    if (!PERMISSIONS.approveOb || !currentObCanApprove || !id || isDisapprovingOb) return;
    if (hasUnsavedObChanges()) {
        Swal.fire('Save your edits first', 'Save the updated official business details before disapproving this request.', 'info');
        return;
    }

    Swal.fire({
        icon: 'warning',
        title: 'Disapprove this official business request?',
        input: 'textarea',
        inputLabel: 'Reason (optional)',
        inputPlaceholder: 'Enter the reason for disapproval',
        showCancelButton: true,
        confirmButtonText: 'Disapprove',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) return;

        isDisapprovingOb = true;
        $('#btnDisapproveOb').prop('disabled', true);
        requestAjax({
            method: 'POST',
            url: routeWithId(ROUTES.disapproveOb, id),
            data: { _token: CSRF, reason: result.value || '' },
            successCallback: function (response) {
                if (response?.success || response?.status) {
                    obModalInstance.hide();
                    Swal.fire({ icon: 'success', title: response.message || 'Official business disapproved successfully.', timer: 1400, showConfirmButton: false });
                    loadObTime();
                    resetObForm();
                    return;
                }
                Swal.fire('Error', response?.message || 'Disapproval failed.', 'error');
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Disapproval failed.', 'error');
            },
            complete: function () {
                isDisapprovingOb = false;
                $('#btnDisapproveOb').prop('disabled', false);
            }
        });
    });
}

function validateHourSchedule() {
    const dates = dateRange($('#ob_date_from').val(), $('#ob_date_to').val());
    if (!dates.length) {
        Swal.fire('Invalid date range', 'Choose a valid start and end date for the official business filing.', 'warning');
        return false;
    }

    for (const date of dates) {
        const $day = $(`#obDailySchedule .ob-day-schedule[data-date="${date}"]`);
        const schedule = {};
        $day.find('[data-schedule-field]').each(function () {
            schedule[String($(this).data('schedule-field'))] = String($(this).val() || '');
        });

        const amHasIn = !!schedule.am_in;
        const amHasOut = !!schedule.am_out;
        const pmHasIn = !!schedule.pm_in;
        const pmHasOut = !!schedule.pm_out;
        const amComplete = amHasIn && amHasOut;
        const pmComplete = pmHasIn && pmHasOut;

        if (amHasIn !== amHasOut || pmHasIn !== pmHasOut) {
            Swal.fire('Invalid hour schedule', `Enter both IN and OUT times for each AM or PM pair on ${dateLabel(date)}.`, 'warning');
            return false;
        }

        if (!amComplete && !pmComplete) {
            Swal.fire('Hour schedule required', `Complete at least one AM or PM time pair for ${dateLabel(date)}.`, 'warning');
            return false;
        }

        for (const [timeIn, timeOut, label] of [
            [schedule.am_in, schedule.am_out, 'AM'],
            [schedule.pm_in, schedule.pm_out, 'PM']
        ]) {
            if (timeIn && timeOut && timeOut <= timeIn) {
                Swal.fire('Invalid hour schedule', `${label} OUT must be later than ${label} IN on ${dateLabel(date)}.`, 'warning');
                return false;
            }
        }

        const routes = $(`#obDailyItineraries .ob-day-itinerary[data-date="${date}"] .ob-itinerary-row`);
        if (!routes.length) {
            Swal.fire('Destination required', `Add at least one route for ${dateLabel(date)}.`, 'warning');
            return false;
        }

        let incompleteRoute = false;
        routes.each(function () {
            const origin = String($(this).find('[data-itinerary-field="origin"]').val() || '').trim();
            const destination = String($(this).find('[data-itinerary-field="destination"]').val() || '').trim();
            if (!origin || !destination) incompleteRoute = true;
        });
        if (incompleteRoute) {
            Swal.fire('Incomplete destination', `Enter both a starting point and destination for every route on ${dateLabel(date)}.`, 'warning');
            return false;
        }
    }

    return true;
}

function deleteOb(id) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete this record?',
        text: 'This action cannot be undone.',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        requestAjax({
            method: 'DELETE',
            url: ROUTES.delete,
            data: {
                _token: CSRF,
                ids: [id]
            },
            successCallback: function (res) {
                if (res.status || res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Deleted successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadObTime();
                    return;
                }

                Swal.fire('Error', res.message || 'Delete failed.', 'error');
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
}

function loadEmployees() {
    requestAjax({
        method: 'GET',
        url: ROUTES.employees,
        data: null,
        successCallback: function (res) {
            employeeRows = res.data || [];
            hydrateEmployeeFilters(employeeRows);
            renderEmployees(employeeRows);
        },
        errorCallback: function () {
            employeeRows = [];
            hydrateEmployeeFilters([]);
            renderEmployees([]);
        }
    });
}

function hydrateEmployeeFilters(rows) {
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDepartment = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    const seenBranches = new Set();
    const seenDepartments = new Set();

    rows.forEach(function (row) {
        const branch = row.branch_name ?? row.branch ?? '';
        const department = row.department_name ?? row.department ?? '';

        if (branch && !seenBranches.has(branch)) {
            seenBranches.add(branch);
            $('#employeeFilterBranch').append(new Option(branch, branch, false, false));
        }

        if (department && !seenDepartments.has(department)) {
            seenDepartments.add(department);
            $('#employeeFilterDepartment').append(new Option(department, department, false, false));
        }
    });

    $('#employeeFilterBranch').val(
        currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length ? currentBranch : ''
    );

    $('#employeeFilterDepartment').val(
        currentDepartment && $('#employeeFilterDepartment option[value="' + currentDepartment + '"]').length ? currentDepartment : ''
    );

    if ($.fn.select2) {
        $('#employeeFilterBranch').trigger('change.select2');
        $('#employeeFilterDepartment').trigger('change.select2');
    }
}

function renderEmployees(rows) {
    const branch = String($('#employeeFilterBranch').val() || '');
    const department = String($('#employeeFilterDepartment').val() || '');

    const filtered = rows.filter(function (row) {
        const rowBranch = String(row.branch_name ?? row.branch ?? '');
        const rowDepartment = String(row.department_name ?? row.department ?? '');

        if (branch && rowBranch !== branch) return false;
        if (department && rowDepartment !== department) return false;

        return true;
    });

    employeeTable.clear();

    filtered.forEach(function (row, index) {
        const empId = row.id ?? row.employee_id ?? '';
        const code = row.code ?? row.emp_code ?? row.id_number ?? '';
        const name = row.employee_name ?? row.name ?? '';
        const designation = row.designation ?? row.position ?? '';
        const dept = row.department_name ?? row.department ?? '';
        const branchName = row.branch_name ?? row.branch ?? '';

        employeeTable.row.add([
            index + 1,
            escapeHtml(code),
            escapeHtml(name),
            escapeHtml(designation),
            escapeHtml(dept),
            escapeHtml(branchName),
            `
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary fw-semibold"
                    data-pick="1"
                    data-id="${escapeAttr(empId)}"
                    data-name="${escapeAttr(name)}"
                >
                    Select
                </button>
            `
        ]);
    });

    employeeTable.draw(false);
    employeeTable.columns.adjust().draw(false);

    if ($('#employeeModalSearch').val()) {
        employeeTable.search($('#employeeModalSearch').val()).draw();
    }
}

function renderStatus(status) {
    const raw = status ?? 'For approval of immediate superior';
    const value = String(raw).toLowerCase();

    if (value === 'approved') {
        return '<span class="badge bg-success">Approved</span>';
    }

    if (value.includes('disapproved')) {
        return '<span class="badge bg-danger">' + escapeHtml(raw) + '</span>';
    }

    return '<span class="badge bg-warning text-dark">' + escapeHtml(raw) + '</span>';
}

function resetObForm() {
    $('#obForm')[0].reset();
    scheduleCache = {};
    itineraryCache = {};
    currentObCanApprove = false;
    loadedObFormSnapshot = null;
    currentApprovalAllowance = {};
    clearAllowanceSummary();
    isApprovingOb = false;
    isDisapprovingOb = false;
    $('#btnApproveOb, #btnDisapproveOb').addClass('d-none').prop('disabled', false);
    $('#obSaveButtonLabel').text('Save Official Business');
    $('#ob_id').val('');
    $('#employee_id').val('');
    $('#employee_name').val('');
    $('#noted_by_id').val('');
    $('#noted_by_name').val('');
    $('#ob_filing_date').val($('#obFrom').val() || getTodayDate());
    $('#ob_date_from').val(getTodayDate());
    $('#ob_date_to').val(getTodayDate());
    renderDailySchedule([]);
    renderDailyItineraries([]);
    $('#employee_id').trigger('change');
    $('#obModalTitle').text('Official Business');
}

function renderAllowanceSummary(row) {
    const $summary = $('#obAllowanceSummary');
    const enabled = row?.is_payrollable === true || Number(row?.is_payrollable) === 1;

    if (!enabled) {
        clearAllowanceSummary();
        return;
    }

    const type = String(row.allowance_type || 'none');
    const amount = row.approved_allowance_amount ?? row.allowance_amount;
    const rate = Number(row.allowance_rate || 0);
    const days = row.allowance_days;
    const typeLabels = {
        fixed: 'Fixed amount',
        per_day: 'Per day',
        custom: 'Custom amount',
        none: '—'
    };

    $('#obAllowanceApprovedAmount').text(formatAllowanceMoney(amount));
    $('#obAllowanceType').text(typeLabels[type] || type.replaceAll('_', ' '));
    $('#obAllowanceRate').text(rate > 0 ? `${formatAllowanceMoney(rate)}${type === 'per_day' ? ' / day' : ''}` : '—');
    $('#obAllowanceDays').text(days !== null && days !== undefined && days !== '' ? String(days) : '—');
    $('#obAllowanceApprover').text(row.allowance_approved_by || 'Department Approver');

    const remarks = row.allowance_approval_remarks || row.allowance_remarks || '';
    $('#obAllowanceRemarks').text(remarks);
    $('#obAllowanceRemarksWrap').toggleClass('d-none', !remarks);
    $summary.removeClass('d-none');
}

function clearAllowanceSummary() {
    $('#obAllowanceSummary').addClass('d-none');
    $('#obAllowanceApprovedAmount, #obAllowanceType, #obAllowanceRate, #obAllowanceDays, #obAllowanceApprover, #obAllowanceRemarks').text('');
    $('#obAllowanceRemarksWrap').addClass('d-none');
}

function formatAllowanceMoney(value) {
    if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) {
        return '—';
    }

    return `₱${Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

function openObModal() {
    resetObForm();
    obModalInstance.show();
}

function time12(value) {
    if (!value) return '';

    const parts = String(value).split(':');
    if (parts.length < 2) return value;

    let hour = parseInt(parts[0], 10);
    const minute = parts[1];
    const ampm = hour >= 12 ? 'pm' : 'am';

    hour = hour % 12;
    if (hour === 0) hour = 12;

    return `${String(hour).padStart(2, '0')}:${minute} ${ampm}`;
}

function routeWithId(template, id) {
    return String(template || '').replace('__ID__', id);
}

function requestAjax(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest({
            ...options,
            successCallback: function (response) {
                options.successCallback?.(response);
                options.complete?.();
            },
            errorCallback: function (xhr) {
                options.errorCallback?.(xhr);
                options.complete?.();
            }
        });
    }

    $.ajax({
        url: options.url,
        type: options.method || 'GET',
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
        },
        complete: function () {
            options.complete?.();
        }
    });
}

function getTodayDate() {
    const date = new Date();
    const month = `${date.getMonth() + 1}`.padStart(2, '0');
    const day = `${date.getDate()}`.padStart(2, '0');
    return `${date.getFullYear()}-${month}-${day}`;
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function escapeAttr(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
