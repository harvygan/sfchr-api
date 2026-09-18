const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let leaveDT = null;
let autoSaveTimer = null;
let isSaving = false;
let monthlyLeaveModal = null;

const TABLE_IDS = ['leaveTable'];
const stickySyncFrames = {};

function ajaxRequestCompat(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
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
            }
        }
    });
}

function setAutoSaveStatus(message, type = 'idle') {
    const $status = $('#autoSaveStatus');
    $status.text(message);

    if (type === 'saving') {
        $status.css('color', '#2563eb');
    } else if (type === 'saved') {
        $status.css('color', '#16a34a');
    } else if (type === 'error') {
        $status.css('color', '#dc2626');
    } else {
        $status.css('color', '#64748b');
    }
}

function money(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    const finalValue = Number.isNaN(number) ? 0 : number;

    if (finalValue === 0) {
        return '0';
    }

    return finalValue.toLocaleString(undefined, {
        minimumFractionDigits: 3,
        maximumFractionDigits: 3
    });
}

function currency(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    const finalValue = Number.isNaN(number) ? 0 : number;

    return finalValue.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function toNumber(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(number) ? 0 : number;
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function dtDom() {
    return "<'dt-scroll'tr>";
}

function initDataTable() {
    leaveDT = $('#leaveTable').DataTable({
        processing: false,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        dom: dtDom(),
        columnDefs: [
            { targets: [2, 3, 4, 5, 6, 7], className: 'text-end' },
            { targets: [8, 9], className: 'text-center' }
        ],
        language: {
            emptyTable: 'No leave-credit balance records found.'
        },
        drawCallback: function () {
            queueTableSync('leaveTable');
        },
        initComplete: function () {
            queueTableSync('leaveTable');
        }
    });
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#filterDepartment').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#filterYear').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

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
                $branch.trigger('change.select2');
            }

            loadDepartments($branch.val(), function () {
                loadLeaveCredits();
            });
        },
        errorCallback: function () {
            $('#filterBranch').html('<option value="">All Branch</option>');
            loadLeaveCredits();
        }
    });
}

function loadDepartments(branchId, callback = null) {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.departments,
        data: {
            branch_id: branchId || ''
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
                $department.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        },
        errorCallback: function () {
            $('#filterDepartment').html('<option value="">All Department</option>');

            if (typeof callback === 'function') {
                callback();
            }
        }
    });
}

function loadLeaveCredits() {
    const year = parseInt($('#filterYear').val(), 10) || new Date().getFullYear();

    setAutoSaveStatus('Loading…', 'saving');

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            year: $('#filterYear').val(),
            as_of_date: $('#filterAsOf').val()
        },
        successCallback: function (res) {
            const rows = res.data || [];
            renderLeave(rows);
            updateLegacyActions(rows);
            setAutoSaveStatus('Auto-save ready', 'idle');
        },
        errorCallback: function () {
            renderLeave([]);
            updateLegacyActions([]);
            setAutoSaveStatus('Failed to load', 'error');
        }
    });
}

function makeInput(employeeId, field, value, source = 'legacy') {
    const numberValue = toNumber(value);
    const readonly = PERMISSIONS.edit ? '' : 'readonly';

    return `
      <input
        type="number"
        step="0.001"
        min="0"
        class="form-control form-control-sm lc-input lc-field"
        data-emp-id="${employeeId}"
        data-field="${field}"
        data-source="${source}"
        data-editable="true"
        value="${numberValue}"
        ${readonly}
      >
    `;
}

function makeEffectivity(employeeId, value, source = 'legacy') {
    const months = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December'
    ];

    const currentValue = String(value || '').toLowerCase();
    const disabled = PERMISSIONS.edit ? '' : 'disabled';

    return `
      <select
        class="form-select form-select-sm lc-select lc-field"
        data-emp-id="${employeeId}"
        data-field="effectivity"
        data-source="${source}"
        data-editable="true"
        ${disabled}
      >
        <option value="" ${currentValue === '' ? 'selected' : ''}>Legacy default (January)</option>
        ${months.map(function (month) {
            const selected = currentValue === month.toLowerCase() ? 'selected' : '';
            return `<option value="${month}" ${selected}>${month}</option>`;
        }).join('')}
      </select>
    `;
}

function pairHtml(vl, sl, align = 'text-end') {
    return `<div class="${align} lc-pair"><span>VL ${money(vl)}</span><span>SL ${money(sl)}</span></div>`;
}

function bucketHtml(vl, sl, sil, isSilAware, align = 'text-end') {
    const silPart = isSilAware ? `<span>SIL ${money(sil)}</span>` : '';
    return `<div class="${align} lc-pair"><span>VL ${money(vl)}</span><span>SL ${money(sl)}</span>${silPart}</div>`;
}

function renderPolicyCell(row) {
    const source = row.source || 'unconfigured';
    const sourceLabel = row.source_label || (source === 'policy' ? 'Policy Snapshot' : source === 'legacy' ? 'Legacy Monthly' : 'Not configured');
    const strategy = row.accrual_method_label || (row.accrual_method === 'annual_upfront' ? 'Annual Upfront' : row.accrual_method === 'monthly' ? 'Monthly' : 'â€”');
    const policyName = row.policy_name || sourceLabel;
    const editor = row.editable !== false && PERMISSIONS.edit ? `
        <details class="lc-legacy-editor mt-2">
          <summary>Edit legacy inputs</summary>
          <div class="row g-2 mt-1">
            <div class="col-6"><label>Opening VL</label>${makeInput(row.employee_id, 'rem_vl', row.rem_vl)}</div>
            <div class="col-6"><label>Opening SL</label>${makeInput(row.employee_id, 'rem_sl', row.rem_sl)}</div>
            <div class="col-6"><label>Monthly VL</label>${makeInput(row.employee_id, 'monthly_vl', row.monthly_vl)}</div>
            <div class="col-6"><label>Monthly SL</label>${makeInput(row.employee_id, 'monthly_sl', row.monthly_sl)}</div>
          </div>
        </details>` : '';

    return `<div class="lc-policy-cell">
        <div class="cell-title">${escapeHtml(policyName)}</div>
        <div class="cell-secondary">${escapeHtml(sourceLabel)}${strategy !== 'â€”' ? ` Â· ${escapeHtml(strategy)}` : ''}</div>
        ${row.integrity_error ? '<div class="small text-danger">Configuration error</div>' : (!row.configured ? '<div class="small text-warning">Not configured</div>' : '')}
        ${editor}
    </div>`;
}

function renderEffectivity(row) {
    if (row.editable !== false && PERMISSIONS.edit) {
        return `<div class="lc-effectivity-cell"><div class="cell-secondary mb-1">Legacy Monthly</div>${makeEffectivity(row.employee_id, row.effectivity || '')}</div>`;
    }

    const effectivity = row.effectivity || (row.effectivity_month ? new Date(2000, Number(row.effectivity_month) - 1, 1).toLocaleString(undefined, { month: 'long' }) : 'January');
    return `<div class="lc-effectivity-cell"><div class="cell-title">${escapeHtml(effectivity || 'â€”')}</div><div class="cell-secondary">${escapeHtml(row.effectivity_label || '')}</div></div>`;
}

function updateLegacyActions(rows) {
    const hasEditableRows = PERMISSIONS.edit && rows.some(row => row.editable !== false);
    $('#legacyMonthlyActions').toggle(hasEditableRows);
}

function renderLeave(rows) {
    leaveDT.clear();

    rows.forEach(function (row, index) {
        const employeeId = row.employee_id ?? '';
        const employeeName = row.employee_name ?? '';
        leaveDT.row.add([
            `<div class="lc-employee-cell"><div class="cell-title">${escapeHtml(employeeName)}</div>${row.warnings?.length ? `<div class="small text-warning">${escapeHtml(row.warnings[0])}</div>` : ''}</div>`,
            renderPolicyCell(row),
            bucketHtml(row.earned_vl, row.earned_sl, row.earned_sil, row.is_sil_aware),
            bucketHtml(row.consumed_vl, row.consumed_sl, row.consumed_sil, row.is_sil_aware),
            bucketHtml(row.adjustment_vl, row.adjustment_sl, row.adjustment_sil, row.is_sil_aware),
            bucketHtml(row.remaining_vl, row.remaining_sl, row.remaining_sil, row.is_sil_aware),
            bucketHtml(row.available_vl, row.available_sl, row.available_sil, row.is_sil_aware),
            `<div class="text-end lc-peso lc-readonly">PHP ${currency(row.remaining_value ?? row.peso_equivalent)}</div>`,
            renderEffectivity(row),
            `<div class="text-center lc-as-of"><span class="cell-title">${escapeHtml(row.as_of_date || 'â€”')}</span></div>`
        ]);
    });

    leaveDT.draw(false);
    leaveDT.columns.adjust().draw(false);

    if ($('#leaveSearch').val()) {
        leaveDT.search($('#leaveSearch').val()).draw();
    }

    queueTableSync('leaveTable');
}

function scheduleAutoSave() {
    if (!PERMISSIONS.edit) {
        return;
    }

    clearTimeout(autoSaveTimer);
    setAutoSaveStatus('Changes detected…', 'idle');

    autoSaveTimer = setTimeout(function () {
        saveLeaveCredits();
    }, 700);
}

function saveLeaveCredits() {
    if (!PERMISSIONS.edit || isSaving) {
        return;
    }

    const payload = [];

    $('#leaveTable tbody tr').each(function () {
        const $row = $(this);
        const $fields = $row.find('.lc-field[data-editable="true"]');
        const employeeId = $fields.first().data('emp-id');

        if (!employeeId || !$fields.length) {
            return;
        }

        payload.push({
            employee_id: employeeId,
            rem_vl: toNumber($row.find('.lc-field[data-field="rem_vl"]').val()),
            rem_sl: toNumber($row.find('.lc-field[data-field="rem_sl"]').val()),
            monthly_vl: toNumber($row.find('.lc-field[data-field="monthly_vl"]').val()),
            monthly_sl: toNumber($row.find('.lc-field[data-field="monthly_sl"]').val()),
            effectivity: $row.find('.lc-field[data-field="effectivity"]').val() || ''
        });
    });

    if (!payload.length) {
        return;
    }

    isSaving = true;
    setAutoSaveStatus('Saving…', 'saving');

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.save,
        data: {
            year: $('#filterYear').val(),
            items: payload,
            _token: CSRF
        },
        successCallback: function (res) {
            isSaving = false;
            setAutoSaveStatus(res.message || 'Saved', 'saved');
            loadLeaveCredits();
        },
        errorCallback: function (xhr) {
            isSaving = false;
            setAutoSaveStatus('Save failed', 'error');

            if (xhr?.responseJSON?.message) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: xhr.responseJSON.message
                });
            }
        }
    });
}

function bindEvents() {
    $('#leaveSearch').on('keyup', function () {
        if (leaveDT) {
            leaveDT.search(this.value).draw();
        }
    });

    $('#filterBranch').on('change', function () {
        loadDepartments($(this).val(), function () {
            loadLeaveCredits();
        });
    });

    $('#filterDepartment, #filterAsOf').on('change', function () {
        loadLeaveCredits();
    });

    $('#filterYear').on('change', function () {
        const year = parseInt($(this).val(), 10) || new Date().getFullYear();
        const today = new Date();
        const currentYear = today.getFullYear();
        const asOf = year === currentYear
            ? `${currentYear}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`
            : `${year}-12-31`;
        $('#filterAsOf').val(asOf);
        loadLeaveCredits();
    });

    $('#btnMonthlyVL').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        $('#mlTargetField').val('monthly_vl');
        $('#mlSingleLabel').text('Vacation Leave');
        $('#monthlyLeaveModalLabel').text('Apply Monthly VL');
        $('#monthlyLeaveModalSubtext').text('Apply Vacation Leave value to all rows');
        $('#mlSingleInput').val('');

        if (monthlyLeaveModal) {
            monthlyLeaveModal.show();
        }
    });

    $('#btnMonthlySL').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        $('#mlTargetField').val('monthly_sl');
        $('#mlSingleLabel').text('Sick Leave');
        $('#monthlyLeaveModalLabel').text('Apply Monthly SL');
        $('#monthlyLeaveModalSubtext').text('Apply Sick Leave value to all rows');
        $('#mlSingleInput').val('');

        if (monthlyLeaveModal) {
            monthlyLeaveModal.show();
        }
    });

    $('#btnMlOk').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const value = toNumber($('#mlSingleInput').val());
        const targetField = $('#mlTargetField').val();

        $(`.lc-field[data-field="${targetField}"]`).each(function () {
            $(this).val(value).trigger('change');
        });

        if (monthlyLeaveModal) {
            monthlyLeaveModal.hide();
        }
    });

    $(document).on('change input', '.lc-field', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        scheduleAutoSave();
    });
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
    if (tableId === 'leaveTable') return leaveDT;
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

$(document).ready(function () {
    initDataTable();
    initSelect2();
    adjustVisibleTables();
    queueAllTableSync();

    const monthlyLeaveModalEl = document.getElementById('monthlyLeaveModal');
    monthlyLeaveModal = monthlyLeaveModalEl ? new bootstrap.Modal(monthlyLeaveModalEl) : null;

    bindEvents();

    if (PERMISSIONS.view) {
        loadBranches();
    }
});
