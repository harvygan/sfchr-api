const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let obTable = null;
let employeeTable = null;
let obModalInstance = null;
let employeeModalInstance = null;
let pickerTarget = null;
let employeeRows = [];
let obRows = [];

const TABLE_IDS = ['obTable'];
const stickySyncFrames = {};

$(document).ready(function () {
    initModals();
    initTables();
    initSelect2();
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
        loadObTime();
    });

    $('#obStatus, #obBranch, #obDepartment').on('change', function () {
        renderObRows(applyObFilters(obRows));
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
        $('#employee_id').val('');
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
            $('#employee_id').val(id);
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
    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: {
            from: $('#obFrom').val(),
            to: $('#obTo').val()
        },
        successCallback: function (res) {
            obRows = res.data?.list || [];
            hydrateObFilters(obRows);
            renderObRows(applyObFilters(obRows));
        },
        errorCallback: function (xhr) {
            obRows = [];
            hydrateObFilters([]);
            obTable.clear().draw(false);
            renderFooter('#obTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load official business list.', 'error');
        }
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
                        <button type="button" class="btn btn-sm btn-outline-primary ob-action-btn btn-print-field-work" data-id="${escapeAttr(row.id)}" title="Print Official Business">
                            <i class="bi bi-printer"></i>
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

            $('#ob_id').val(row.id || '');
            $('#employee_id').val(row.employee_id || '');
            $('#employee_name').val(row.employee_name || '');
            $('#ob_filing_date').val(row.filing_date || '');
            $('#ob_purpose').val(row.purpose || '');
            $('#ob_destination_from').val(row.destination_from || '');
            $('#ob_destination').val(row.destination || '');
            $('#ob_date_from').val(row.travel_from || '');
            $('#ob_date_to').val(row.travel_to || '');
            $('#ob_am_in').val((row.am_in || '').slice(0, 5));
            $('#ob_am_out').val((row.am_out || '').slice(0, 5));
            $('#ob_pm_in').val((row.pm_in || '').slice(0, 5));
            $('#ob_pm_out').val((row.pm_out || '').slice(0, 5));
            $('#noted_by_id').val(row.noted_by_id || '');
            $('#noted_by_name').val(row.noted_by || '');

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

                obModalInstance.hide();
                loadObTime();
                resetObForm();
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

function validateHourSchedule() {
    const amIn = String($('#ob_am_in').val() || '');
    const amOut = String($('#ob_am_out').val() || '');
    const pmIn = String($('#ob_pm_in').val() || '');
    const pmOut = String($('#ob_pm_out').val() || '');
    const singleDay = String($('#ob_date_from').val() || '') === String($('#ob_date_to').val() || '');
    const amHasIn = amIn !== '';
    const amHasOut = amOut !== '';
    const pmHasIn = pmIn !== '';
    const pmHasOut = pmOut !== '';
    const amComplete = amHasIn && amHasOut;
    const pmComplete = pmHasIn && pmHasOut;

    if (amHasIn !== amHasOut || pmHasIn !== pmHasOut) {
        Swal.fire('Invalid hour schedule', 'AM IN and AM OUT must be entered together, and PM IN and PM OUT must be entered together.', 'warning');
        return false;
    }

    if (singleDay && !amComplete && !pmComplete) {
        Swal.fire('Half-day OB required', 'For a single-day filing, complete either the AM pair or the PM pair.', 'warning');
        return false;
    }

    if (!singleDay && (!amComplete || !pmComplete)) {
        Swal.fire('Invalid hour schedule', 'Multi-day filings require AM IN, AM OUT, PM IN, and PM OUT.', 'warning');
        return false;
    }

    const pairs = [
        [amIn, amOut, 'AM'],
        [pmIn, pmOut, 'PM']
    ];

    for (const [timeIn, timeOut, label] of pairs) {
        if (!timeIn || !timeOut) {
            continue;
        }

        if (timeOut <= timeIn) {
            Swal.fire('Invalid hour schedule', `${label} OUT must be later than ${label} IN.`, 'warning');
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
    $('#ob_id').val('');
    $('#employee_id').val('');
    $('#employee_name').val('');
    $('#noted_by_id').val('');
    $('#noted_by_name').val('');
    $('#ob_filing_date').val($('#obFrom').val() || getTodayDate());
    $('#ob_destination_from').val('');
    $('#ob_destination').val('');
    $('#ob_date_from').val($('#obFrom').val() || getTodayDate());
    $('#ob_date_to').val($('#obTo').val() || getTodayDate());
    $('#ob_am_in').val('08:00');
    $('#ob_am_out').val('12:00');
    $('#ob_pm_in').val('13:00');
    $('#ob_pm_out').val('17:00');
    $('#obModalTitle').text('Official Business');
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
