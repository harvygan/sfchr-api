const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtOtrReq = null;
let dtOtrApproved = null;
let processModalInstance = null;
let selectedBenefitRate = '';
let holidayRateState = {
    holidays: [],
    ratePercent: null,
    canUse: false
};

const TABLE_IDS = ['otrTableReq', 'otrTableApproved'];
const stickySyncFrames = {};

$(document).ready(function () {
    initTables();
    initModal();
    bindEvents();
    bindResizeEvents();

    if (PERMISSIONS.view) {
        loadActiveOtrTab();
    }
});

function initTables() {
    dtOtrReq = $('#otrTableReq').DataTable({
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
        columnDefs: [
            { targets: [8], orderable: false, searchable: false, className: 'text-end' }
        ],
        language: {
            emptyTable: 'No overtime requests ready for processing.'
        },
        drawCallback: function () {
            queueTableSync('otrTableReq');
        },
        initComplete: function () {
            queueTableSync('otrTableReq');
        }
    });

    dtOtrApproved = $('#otrTableApproved').DataTable({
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
            emptyTable: 'No processed overtime requests found.'
        },
        drawCallback: function () {
            queueTableSync('otrTableApproved');
        },
        initComplete: function () {
            queueTableSync('otrTableApproved');
        }
    });
    [dtOtrReq, dtOtrApproved].forEach(function (table) {
        window.LeaveCreditDataTableFooter?.bind(table);
    });

    adjustVisibleTables();
    queueAllTableSync();
}

function initModal() {
    processModalInstance = new bootstrap.Modal(document.getElementById('processModal'));

    if ($.fn.select2) {
        $('#benefit_id').select2({
            width: '100%',
            placeholder: 'Select benefit...',
            allowClear: true,
            dropdownParent: $('#processModal')
        });
    }
}

function bindEvents() {
    $('#otReqSearch').on('keyup', function () {
        const dt = getActiveOtrDT();
        if (dt) {
            dt.search(this.value).draw();
        }
    });

    $('#otrFrom, #otrTo').on('change', function () {
        loadActiveOtrTab();
    });

    $('#otReqTabs [data-bs-toggle="tab"]').on('shown.bs.tab', function () {
        adjustVisibleTables();
        applyTableSearch();
        loadActiveOtrTab();
    });

    $('#otrTableReq tbody').on('click', '.btn-process-otr', function () {
        if (!PERMISSIONS.process) {
            return;
        }

        openProcessModal($(this).data('id'));
    });

    $('#benefit_id').on('change', function () {
        const rate = $('#benefit_id option:selected').data('rate');
        selectedBenefitRate = rate !== undefined && rate !== null ? String(rate) : '';
        if (rate !== undefined && rate !== null && rate !== '') {
            $('#rate_per_hour').val(rate);
        }

        applyDisplayedRate();
        refreshHolidayRateNotice();
    });

    $('#process_date_from, #process_date_to').on('change', function () {
        refreshHolidayRateNotice();
    });

    $('#use_holiday_rate').on('change', function () {
        if (this.checked && !holidayRateState.canUse) {
            this.checked = false;
            Swal.fire('Holiday rate unavailable', 'A single holiday rate was not found for the selected date range.', 'info');
            return;
        }

        applyDisplayedRate();
    });

    $('#processForm').on('submit', function (e) {
        e.preventDefault();
        submitProcessForm();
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

function adjustVisibleTables() {
    window.requestAnimationFrame(function () {
        if ($.fn.dataTable) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }

        syncVisibleStickyHeaders();
        renderAllFooters();
    });
}

function applyTableSearch() {
    const dt = getActiveOtrDT();
    if (dt) {
        dt.search($('#otReqSearch').val() || '').draw();
    }
}

function otrFilters() {
    return {
        from: $('#otrFrom').val(),
        to: $('#otrTo').val()
    };
}

function activeOtrKey() {
    const active = document.querySelector('#otReqTabs .nav-link.active');
    return active && active.id === 'tab-otr-approved' ? 'approved' : 'req';
}

function getActiveOtrDT() {
    return activeOtrKey() === 'approved' ? dtOtrApproved : dtOtrReq;
}

function getTableApiById(tableId) {
    if (tableId === 'otrTableReq') return dtOtrReq;
    if (tableId === 'otrTableApproved') return dtOtrApproved;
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
    $('.tab-pane.show.active table').each(function () {
        queueTableSync(this.id);
    });
}

function loadActiveOtrTab() {
    if (activeOtrKey() === 'approved') {
        return loadOtrApproved();
    }

    return loadOtrReq();
}

function loadOtrReq() {
    if (!PERMISSIONS.view) {
        dtOtrReq.clear().draw(false);
        renderFooter('#otrTableReq');
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: otrFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.inclusive_hrs ?? ''),
                    escapeHtml(row.purpose ?? ''),
                    escapeHtml(row.target ?? ''),
                    escapeHtml(row.approver ?? ''),
                    renderReqAction(row)
                ];
            });

            dtOtrReq.clear().rows.add(rows).draw(false);
            dtOtrReq.columns.adjust().draw(false);
            applyTableSearch();
            queueTableSync('otrTableReq');
        },
        errorCallback: function (xhr) {
            dtOtrReq.clear().draw(false);
            renderFooter('#otrTableReq');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load overtime requests.', 'error');
        }
    });
}

function loadOtrApproved() {
    if (!PERMISSIONS.view) {
        dtOtrApproved.clear().draw(false);
        renderFooter('#otrTableApproved');
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.approved,
        data: otrFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.inclusive_hrs ?? ''),
                    escapeHtml(row.purpose ?? ''),
                    escapeHtml(row.target ?? ''),
                    escapeHtml(row.approver ?? ''),
                    renderPrintAction(row)
                ];
            });

            dtOtrApproved.clear().rows.add(rows).draw(false);
            dtOtrApproved.columns.adjust().draw(false);
            applyTableSearch();
            queueTableSync('otrTableApproved');
        },
        errorCallback: function (xhr) {
            dtOtrApproved.clear().draw(false);
            renderFooter('#otrTableApproved');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load approved overtime requests.', 'error');
        }
    });
}

function openProcessModal(id) {
    requestAjax({
        method: 'GET',
        url: routeWithId(ROUTES.modal, id),
        data: null,
        successCallback: function (res) {
            const row = res?.data || {};

            $('#process_id').val(row.id || '');
            $('#process_employee_name').val(row.employee_name || '');
            $('#process_purpose').val(row.purpose || '');
            $('#process_date_from').val(row.date_from || '');
            $('#process_date_to').val(row.date_to || '');
            renderProcessSegments(row);
            renderPayableSegments(row);
            $('#process_manual_adjustment_reason').val(row.manual_adjustment_reason || '');

            resetHolidayRateState();

            loadBenefits(row.benefit_suggestion || null);
            processModalInstance.show();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load process record.', 'error');
        }
    });
}

function loadBenefits(suggestion = null) {
    requestAjax({
        method: 'GET',
        url: ROUTES.benefits,
        data: null,
        successCallback: function (res) {
            const rows = Array.isArray(res?.data) ? res.data : [];
            const $benefit = $('#benefit_id');

            $benefit.empty().append('<option value="">Select benefit...</option>');

            rows.forEach(function (row) {
                $benefit.append(
                    `<option value="${escapeAttr(row.id)}" data-rate="${escapeAttr(row.ratebeni ?? '')}">${escapeHtml(row.name ?? '')}</option>`
                );
            });

            const suggestedBenefitId = suggestion?.benefit_id ? String(suggestion.benefit_id) : '';
            const hasSuggestedOption = suggestedBenefitId !== ''
                && $benefit.find(`option[value="${suggestedBenefitId}"]`).length > 0;

            $benefit.val(hasSuggestedOption ? suggestedBenefitId : '');
            const rate = $benefit.find('option:selected').data('rate');
            selectedBenefitRate = rate !== undefined && rate !== null ? String(rate) : '';
            $('#rate_per_hour').val(selectedBenefitRate);
            applyDisplayedRate();
            if ($.fn.select2) {
                $benefit.trigger('change.select2');
            }

            renderBenefitSuggestion(suggestion, hasSuggestedOption);

            refreshHolidayRateNotice();
        },
        errorCallback: function () {
            const $benefit = $('#benefit_id');
            $benefit.empty().append('<option value="">Select benefit...</option>');
            $('#rate_per_hour').val('');
            selectedBenefitRate = '';
            applyDisplayedRate();
            if ($.fn.select2) {
                $benefit.val('').trigger('change.select2');
            }

            renderBenefitSuggestion(null, false);

            refreshHolidayRateNotice();
        }
    });
}

function renderBenefitSuggestion(suggestion, wasSelected) {
    const $notice = $('#benefitSuggestion');

    if (!suggestion?.message) {
        $notice.addClass('d-none').removeClass('text-success text-warning').text('');
        return;
    }

    $notice
        .removeClass('d-none text-success text-warning')
        .addClass(wasSelected ? 'text-success' : 'text-warning')
        .text(suggestion.message);
}

function resetHolidayRateState() {
    holidayRateState = {
        holidays: [],
        ratePercent: null,
        canUse: false
    };

    $('#use_holiday_rate').prop('checked', false);
    $('#holidayRatePanel').addClass('d-none');
    $('#holidayRateTitle').text('Holiday detected');
    $('#holidayRateDescription').text('');
}

function applyDisplayedRate() {
    if ($('#use_holiday_rate').is(':checked') && holidayRateState.canUse) {
        $('#rate_per_hour').val(Number(holidayRateState.ratePercent).toFixed(2));
        return;
    }

    if (selectedBenefitRate !== '') {
        $('#rate_per_hour').val(selectedBenefitRate);
    }
}

function holidayTypeLabel(value) {
    return String(value || '')
        .replaceAll('_', ' ')
        .replace(/\b\w/g, function (letter) { return letter.toUpperCase(); });
}

function refreshHolidayRateNotice() {
    const requestId = $('#process_id').val();
    const dateFrom = $('#process_date_from').val();
    const dateTo = $('#process_date_to').val();

    if (!requestId || !dateFrom || !dateTo || !ROUTES.holidays) {
        resetHolidayRateState();
        applyDisplayedRate();
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.holidays,
        data: {
            request_id: requestId,
            date_from: dateFrom,
            date_to: dateTo
        },
        successCallback: function (res) {
            const data = res?.data || {};
            const holidays = Array.isArray(data.holidays) ? data.holidays : [];

            holidayRateState = {
                holidays: holidays,
                ratePercent: data.holiday_rate_percent,
                canUse: Boolean(data.can_use_holiday_rate)
            };

            if (!holidays.length) {
                resetHolidayRateState();
                applyDisplayedRate();
                return;
            }

            const names = holidays.map(function (holiday) {
                return `${holiday.name || 'Holiday'} (${holiday.date})`;
            }).join(', ');

            $('#holidayRateTitle').text(`Holiday detected: ${names}`);
            $('#holidayRateDescription').text(
                holidayRateState.canUse
                    ? `Use the configured holiday OT rate of ${Number(holidayRateState.ratePercent).toFixed(2)}% instead of the selected benefit rate.`
                    : 'More than one holiday rate was found in this range. Process the dates separately or keep the selected benefit rate.'
            );
            $('#holidayRatePanel').removeClass('d-none');

            if (!holidayRateState.canUse && $('#use_holiday_rate').is(':checked')) {
                $('#use_holiday_rate').prop('checked', false);
            }

            applyDisplayedRate();
        },
        errorCallback: function () {
            resetHolidayRateState();
            applyDisplayedRate();
        }
    });
}

function submitProcessForm() {
    const id = $('#process_id').val();

    if (!id || !PERMISSIONS.process) {
        return;
    }

    const payload = {
        _token: CSRF,
        benefit_id: $('#benefit_id').val(),
        rate_per_hour: $('#rate_per_hour').val(),
        date_from: $('#process_date_from').val(),
        date_to: $('#process_date_to').val(),
        use_holiday_rate: $('#use_holiday_rate').is(':checked') ? 1 : 0,
        manual_adjustment_reason: $('#process_manual_adjustment_reason').val()
    };

    Object.assign(payload, payableSegmentPayload());

    requestAjax({
        method: 'POST',
        url: routeWithId(ROUTES.process, id),
        data: payload,
        successCallback: function (res) {
            if (res.status || res.success) {
                processModalInstance.hide();

                Swal.fire({
                    icon: 'success',
                    title: res.message || 'Processed successfully.',
                    timer: 1400,
                    showConfirmButton: false
                });

                loadOtrReq();
                loadOtrApproved();
                return;
            }

            Swal.fire('Error', res.message || 'Processing failed.', 'error');
        },
        errorCallback: function (xhr) {
            if (xhr.status === 422 && xhr.responseJSON?.errors) {
                const errors = xhr.responseJSON.errors;
                const firstKey = Object.keys(errors)[0];
                Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                return;
            }

            Swal.fire('Error', xhr?.responseJSON?.message || 'Processing failed.', 'error');
        }
    });
}

function renderReqAction(row) {
    const print = PERMISSIONS.print && ROUTES.print ? `<a target="_blank" class="btn btn-sm btn-outline-primary" href="${routeWithId(ROUTES.print, row.id)}" title="Print"><i class="bi bi-printer"></i></a>` : '';
    if (!row.can_process || !PERMISSIONS.process) {
        return `
            <div class="d-flex justify-content-end gap-1">
                ${print}
                <button type="button"
                        class="btn btn-sm btn-outline-secondary"
                        disabled>
                    <i class="bi bi-check2-circle"></i>
                </button>
            </div>
        `;
    }

    return `
        <div class="d-flex justify-content-end gap-1">
            ${print}
            <button type="button"
                    class="btn btn-sm btn-outline-success btn-process-otr"
                    data-id="${escapeAttr(row.id)}"
                    title="Process">
                <i class="bi bi-check2-square"></i> Process
            </button>
        </div>
    `;
}

function renderPrintAction(row) {
    if (!PERMISSIONS.print || !ROUTES.print) return '';
    return `<div class="d-flex justify-content-end"><a target="_blank" class="btn btn-sm btn-outline-primary" href="${routeWithId(ROUTES.print, row.id)}" title="Print"><i class="bi bi-printer"></i></a></div>`;
}

function formatDisplayTime(value) {
    if (!value) {
        return '';
    }

    const text = String(value).trim();
    const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);

    if (!match) {
        return text;
    }

    let hour = parseInt(match[1], 10);
    const minute = match[2];
    const suffix = hour >= 12 ? 'PM' : 'AM';

    hour = hour % 12;
    if (hour === 0) {
        hour = 12;
    }

    return `${String(hour).padStart(2, '0')}:${minute} ${suffix}`;
}

function formatDateTime(value) {
    if (!value) {
        return '';
    }

    const text = String(value).trim().replace('T', ' ');
    const match = text.match(/^(\d{4}-\d{2}-\d{2})\s+(\d{1,2}):(\d{2})/);

    if (!match) {
        return text;
    }

    return `${match[1]} ${formatDisplayTime(`${match[2]}:${match[3]}`)}`;
}

function renderProcessSegments(row) {
    const segments = Array.isArray(row?.segments) && row.segments.length
        ? row.segments
        : [{ start: row?.ot_start_at || '', end: row?.ot_end_at || '' }];

    const html = segments
        .filter((segment) => segment.start || segment.end)
        .map((segment, index) => `
            <div class="process-segment-row">
                <span class="process-segment-no">${index + 1}</span>
                <span>${escapeHtml(formatDateTime(segment.start))}</span>
                <span class="text-muted">to</span>
                <span>${escapeHtml(formatDateTime(segment.end))}</span>
            </div>
        `)
        .join('');

    $('#process_ot_segments').html(html || '<span class="text-muted">No filed OT time range.</span>');
}

function payableSegments(row) {
    if (Array.isArray(row?.segments) && row.segments.length) {
        return row.segments;
    }

    if (row?.approved_payable_start_at && row?.approved_payable_end_at) {
        return [{ start: row.approved_payable_start_at, end: row.approved_payable_end_at }];
    }

    return [{ start: row?.ot_start_at || '', end: row?.ot_end_at || '' }];
}

function renderPayableSegments(row) {
    const template = document.getElementById('processPayableSegmentTemplate');
    const $container = $('#process_payable_segments');

    if (!template || !$container.length) {
        return;
    }

    $container.empty();

    payableSegments(row)
        .filter((segment) => segment.start || segment.end)
        .forEach(function (segment, index) {
            const html = template.innerHTML
                .replaceAll('__NO__', index + 1)
                .replaceAll('__INDEX__', index);
            const $row = $(html);

            $row.find('.process-payable-start').val(segment.start || '');
            $row.find('.process-payable-end').val(segment.end || '');
            $container.append($row);
        });
}

function payableSegmentPayload() {
    const payload = {};

    $('#process_payable_segments .process-payable-row').each(function (index) {
        payload[`approved_payable_segments[${index}][start]`] = $(this).find('.process-payable-start').val();
        payload[`approved_payable_segments[${index}][end]`] = $(this).find('.process-payable-end').val();
    });

    return payload;
}

function routeWithId(template, id) {
    return String(template || '').replace('__ID__', id);
}

function requestAjax(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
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

function escapeAttr(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
