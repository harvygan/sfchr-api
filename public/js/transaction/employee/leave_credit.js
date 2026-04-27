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
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: [2, 3, 4, 5, 6, 7, 8], className: 'text-end' },
            { targets: [9], className: 'text-center' }
        ],
        language: {
            emptyTable: 'No leave credit records found.'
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

    $('#filterMode').select2({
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

    $('#thRemVL').html(`${year - 1}<br>Rem. VL`);
    $('#thRemSL').html(`${year - 1}<br>Rem. SL`);
    setAutoSaveStatus('Loading…', 'saving');

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            year: $('#filterYear').val(),
            mode: $('#filterMode').val()
        },
        successCallback: function (res) {
            renderLeave(res.data || []);
            setAutoSaveStatus('Auto-save ready', 'idle');
        },
        errorCallback: function () {
            renderLeave([]);
            setAutoSaveStatus('Failed to load', 'error');
        }
    });
}

function makeInput(employeeId, field, value) {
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
        value="${numberValue}"
        ${readonly}
      >
    `;
}

function makeEffectivity(employeeId, value) {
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
        ${disabled}
      >
        <option value="" ${currentValue === '' ? 'selected' : ''}>Select month</option>
        ${months.map(function (month) {
            const selected = currentValue === month.toLowerCase() ? 'selected' : '';
            return `<option value="${month}" ${selected}>${month}</option>`;
        }).join('')}
      </select>
    `;
}

function renderLeave(rows) {
    leaveDT.clear();

    rows.forEach(function (row, index) {
        const employeeId = row.employee_id ?? '';
        const employeeName = row.employee_name ?? '';
        const remVl = row.rem_vl ?? 0;
        const remSl = row.rem_sl ?? 0;
        const monthlyVl = row.monthly_vl ?? 0;
        const monthlySl = row.monthly_sl ?? 0;
        const annually = row.annually ?? 0;
        const total = row.total ?? 0;
        const salaryDay = row.salary_day ?? 0;
        const pesoEquivalent = row.peso_equivalent ?? 0;
        const effectivity = row.effectivity ?? '';

        leaveDT.row.add([
            index + 1,
            escapeHtml(employeeName),
            makeInput(employeeId, 'rem_vl', remVl),
            makeInput(employeeId, 'rem_sl', remSl),
            makeInput(employeeId, 'monthly_vl', monthlyVl),
            makeInput(employeeId, 'monthly_sl', monthlySl),
            `<div class="text-end lc-annually lc-readonly">${money(annually)}</div>`,
            `<div class="text-end lc-total lc-readonly">${money(total)}</div>`,
            `<div class="text-end lc-peso lc-readonly" data-salary-day="${salaryDay}">PHP ${currency(pesoEquivalent)}</div>`,
            makeEffectivity(employeeId, effectivity)
        ]);
    });

    leaveDT.draw(false);
    leaveDT.columns.adjust().draw(false);

    $('#leaveTable tbody tr').each(function () {
        updateComputedFields($(this));
    });

    if ($('#leaveSearch').val()) {
        leaveDT.search($('#leaveSearch').val()).draw();
    }

    queueTableSync('leaveTable');
}

function getMonthsCovered(effectivity) {
    const map = {
        'january': 1,
        'february': 2,
        'march': 3,
        'april': 4,
        'may': 5,
        'june': 6,
        'july': 7,
        'august': 8,
        'september': 9,
        'october': 10,
        'november': 11,
        'december': 12
    };

    const monthNumber = map[String(effectivity || '').toLowerCase()] || 0;

    if (!monthNumber) {
        return 0;
    }

    return Math.max(13 - monthNumber, 0);
}

function updateComputedFields($row) {
    const remVl = toNumber($row.find('.lc-field[data-field="rem_vl"]').val());
    const remSl = toNumber($row.find('.lc-field[data-field="rem_sl"]').val());
    const monthlyVl = toNumber($row.find('.lc-field[data-field="monthly_vl"]').val());
    const monthlySl = toNumber($row.find('.lc-field[data-field="monthly_sl"]').val());
    const effectivity = $row.find('.lc-field[data-field="effectivity"]').val() || '';
    const mode = $('#filterMode').val();
    const salaryDay = toNumber($row.find('.lc-peso').data('salary-day'));

    let annually = 0;

    if (mode === 'monthly') {
        annually = monthlyVl + monthlySl;
    } else {
        annually = (monthlyVl + monthlySl) * getMonthsCovered(effectivity);
    }

    const total = remVl + remSl + annually;
    const pesoEquivalent = total * salaryDay;

    $row.find('.lc-annually').text(money(annually));
    $row.find('.lc-total').text(money(total));
    $row.find('.lc-peso').text(`PHP ${currency(pesoEquivalent)}`);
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
        const employeeId = $row.find('.lc-field').first().data('emp-id');

        if (!employeeId) {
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

    $('#filterDepartment, #filterYear, #filterMode').on('change', function () {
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

        updateComputedFields($(this).closest('tr'));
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
