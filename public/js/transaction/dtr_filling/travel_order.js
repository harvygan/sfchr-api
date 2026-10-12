const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let toDT = null;
let employeePickerDT = null;
let toModalInstance = null;
let employeePickerModalInstance = null;
let employeeRows = [];

const TABLE_IDS = ['toTable'];
const stickySyncFrames = {};

$(document).ready(function () {
    initTravelOrderModals();
    initTravelOrderTables();
    initTravelOrderSelect2();
    bindTravelOrderEvents();
    bindResizeEvents();
    applyTravelOrderPermissionUI();

    if (PERMISSIONS.view) {
        loadTO();
    }
});

function initTravelOrderModals() {
    toModalInstance = new bootstrap.Modal(document.getElementById('toModal'));
    employeePickerModalInstance = new bootstrap.Modal(document.getElementById('employeePickerModalTO'));
}

function initTravelOrderTables() {
    toDT = $('#toTable').DataTable({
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
            emptyTable: 'No travel orders found.'
        },
        drawCallback: function () {
            queueTableSync('toTable');
        },
        initComplete: function () {
            queueTableSync('toTable');
        }
    });
    window.LeaveCreditDataTableFooter?.bind(toDT);

    employeePickerDT = $('#employeePickerTableTO').DataTable({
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
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ],
        language: {
            emptyTable: 'No employees found.'
        }
    });

    adjustVisibleTables();
    queueAllTableSync();
}

function initTravelOrderSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2 = {
        width: '100%',
        dropdownAutoWidth: false,
        dropdownParent: $('#employeePickerModalTO')
    };

    $('#employeeFilterBranchTO').select2({
        ...s2,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#employeeFilterDepartmentTO').select2({
        ...s2,
        placeholder: 'All Department',
        allowClear: true
    });
}

function bindTravelOrderEvents() {
    $('#toSearch').on('keyup', function () {
        if (toDT) {
            toDT.search(this.value).draw();
        }
    });

    $('#employeePickerSearchTO').on('keyup', function () {
        if (employeePickerDT) {
            employeePickerDT.search(this.value).draw();
        }
    });

    $('#toFrom, #toTo').on('change', function () {
        loadTO();
    });

    $('#btnOpenToModal').on('click', function () {
        openToModal();
    });

    $('#toForm').on('submit', function (e) {
        e.preventDefault();
        saveTO();
    });

    $('.travel-allowance-input').on('change keyup', function () {
        updateTravelAllowancePreview();
    });

    $('#toTable tbody').on('click', '.btn-edit-to', function () {
        if (!PERMISSIONS.edit) {
            return;
        }
        editTO($(this).data('id'));
    });

    $('#toTable tbody').on('click', '.btn-delete-to', function () {
        if (!PERMISSIONS.delete) {
            return;
        }
        deleteTO($(this).data('id'));
    });

    $('#employeePickerTableTO tbody').on('click', 'button[data-pick="1"]', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');
        const target = $('#picker_target').val();

        if (target === 'employee') {
            $('#to_employee_id').val(id);
            $('#to_name').val(name);
        } else if (target === 'checked_by') {
            $('#to_checked_by_id').val(id);
            $('#to_checked_by').val(name);
        } else if (target === 'approved_by') {
            $('#to_approved_by_id').val(id);
            $('#to_approved_by').val(name);
        }

        employeePickerModalInstance.hide();
    });

    $('#btnPickEmployeeTO').on('click', function () {
        openEmployeePickerTO('employee');
    });

    $('#btnPickCheckedByTO').on('click', function () {
        openEmployeePickerTO('checked_by');
    });

    $('#btnPickApprovedByTO').on('click', function () {
        openEmployeePickerTO('approved_by');
    });

    $('#btnClearEmployeeTO').on('click', function () {
        clearEmployeeTO();
    });

    $('#btnClearCheckedByTO').on('click', function () {
        clearCheckedByTO();
    });

    $('#btnClearApprovedByTO').on('click', function () {
        clearApprovedByTO();
    });

    $('#employeeFilterBranchTO, #employeeFilterDepartmentTO').on('change', function () {
        renderEmployeesTO(employeeRows);
    });

    $('#employeePickerModalTO').on('shown.bs.modal', function () {
        adjustVisibleTables();

        if (employeePickerDT) {
            employeePickerDT.columns.adjust().draw(false);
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
    if (tableId === 'toTable') return toDT;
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

function applyTravelOrderPermissionUI() {
    if (!PERMISSIONS.create) {
        $('#btnOpenToModal').hide();
    }
}

function loadTO() {
    if (!PERMISSIONS.view) {
        toDT.clear().draw(false);
        renderFooter('#toTable');
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: {
            from: $('#toFrom').val(),
            to: $('#toTo').val()
        },
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (r, idx) {
                let actionHtml = '<div class="d-flex justify-content-end gap-1">';

                if (PERMISSIONS.edit) {
                    actionHtml += `
                        <button type="button" class="btn btn-sm btn-outline-warning btn-edit-to" data-id="${escapeAttr(r.id)}" title="Edit">
                            <i class="bi bi-pencil-square"></i>
                        </button>
                    `;
                }

                if (PERMISSIONS.delete) {
                    actionHtml += `
                        <button type="button" class="btn btn-sm btn-outline-danger btn-delete-to" data-id="${escapeAttr(r.id)}" title="Delete">
                            <i class="bi bi-trash"></i>
                        </button>
                    `;
                }

                actionHtml += '</div>';

                return [
                    idx + 1,
                    escapeHtml(r.employee_name ?? ''),
                    escapeHtml(r.filing_date ?? ''),
                    escapeHtml(r.date_from ?? ''),
                    escapeHtml(r.date_to ?? ''),
                    renderAllowance(r),
                    r.allowance_applied_to_payroll ? '<span class="badge bg-success">Applied</span>' : '<span class="badge bg-secondary">No</span>',
                    renderStatus(r.status),
                    actionHtml
                ];
            });

            toDT.clear().rows.add(rows).draw(false);
            toDT.columns.adjust().draw(false);

            if ($('#toSearch').val()) {
                toDT.search($('#toSearch').val()).draw();
            }

            queueTableSync('toTable');
        },
        errorCallback: function (xhr) {
            toDT.clear().draw(false);
            renderFooter('#toTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load travel orders.', 'error');
        }
    });
}

function renderStatus(status) {
    const value = String(status ?? '').toLowerCase();

    if (value === 'approved') {
        return '<span class="badge bg-success">Approved</span>';
    }

    if (value.includes('disapproved')) {
        return '<span class="badge bg-danger">' + escapeHtml(status) + '</span>';
    }

    return '<span class="badge bg-warning text-dark">' + escapeHtml(status) + '</span>';
}

function saveTO() {
    const payload = {
        _token: CSRF,
        id: $('#to_id').val(),
        employee_id: $('#to_employee_id').val(),
        filing_date: $('#to_filing_date').val(),
        purpose: $('#to_purpose').val(),
        date_from: $('#to_date_from').val(),
        date_to: $('#to_date_to').val(),
        am_in: $('#to_am_in').val(),
        am_out: $('#to_am_out').val(),
        pm_in: $('#to_pm_in').val(),
        pm_out: $('#to_pm_out').val(),
        checked_by_id: $('#to_checked_by_id').val(),
        department_approver_employee_id: $('#to_department_approver_employee_id').val(),
        approved_by_id: $('#to_approved_by_id').val(),
        is_payrollable: $('#to_is_payrollable').val(),
        allowance_type: $('#to_allowance_type').val(),
        allowance_rate: $('#to_allowance_rate').val(),
        allowance_days: $('#to_allowance_days').val(),
        allowance_amount: $('#to_allowance_amount').val(),
        allowance_remarks: $('#to_allowance_remarks').val()
    };

    requestAjax({
        method: 'POST',
        url: ROUTES.store,
        data: payload,
        successCallback: function (res) {
            Swal.fire('Saved', res.message || 'Travel order has been saved.', 'success');
            toModalInstance.hide();
            loadTO();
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

function editTO(id) {
    requestAjax({
        method: 'GET',
        url: routeWithId(ROUTES.show, id),
        data: null,
        successCallback: function (res) {
            const row = res?.data;
            if (!row) {
                Swal.fire('Error', 'Record not found.', 'error');
                return;
            }

            $('#to_id').val(row.id ?? '');
            $('#to_employee_id').val(row.employee_id ?? '');
            $('#to_name').val(row.employee_name ?? '');
            $('#to_filing_date').val(row.filing_date ?? '');
            $('#to_purpose').val(row.purpose ?? '');
            $('#to_date_from').val(row.date_from ?? '');
            $('#to_date_to').val(row.date_to ?? '');
            $('#to_am_in').val((row.am_in ?? '').slice(0, 5));
            $('#to_am_out').val((row.am_out ?? '').slice(0, 5));
            $('#to_pm_in').val((row.pm_in ?? '').slice(0, 5));
            $('#to_pm_out').val((row.pm_out ?? '').slice(0, 5));
            $('#to_checked_by_id').val(row.checked_by_id ?? '');
            $('#to_checked_by').val(row.checked_by ?? '');
            $('#to_approved_by_id').val(row.approved_by_id ?? '');
            $('#to_approved_by').val(row.approved_by ?? '');
            $('#to_is_payrollable').val(row.is_payrollable ? '1' : '0');
            $('#to_allowance_type').val(row.allowance_type ?? 'none');
            $('#to_allowance_rate').val(row.allowance_rate ?? 0);
            $('#to_allowance_days').val(row.allowance_days ?? '');
            $('#to_allowance_amount').val(row.allowance_amount ?? 0);
            $('#to_allowance_remarks').val(row.allowance_remarks ?? '');
            updateTravelAllowancePreview();
            $('#toModalTitle').text('Edit Travel Order');

            toModalInstance.show();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load record.', 'error');
        }
    });
}

function deleteTO(id) {
    Swal.fire({
        title: 'Delete record?',
        text: 'This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        cancelButtonText: 'Cancel'
    }).then(function (res) {
        if (!res.isConfirmed) {
            return;
        }

        requestAjax({
            method: 'DELETE',
            url: ROUTES.delete,
            data: {
                ids: [id],
                _token: CSRF
            },
            successCallback: function (response) {
                Swal.fire('Deleted', response.message || 'Record deleted successfully.', 'success');
                loadTO();
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
}

function loadEmployeesTO() {
    requestAjax({
        method: 'GET',
        url: ROUTES.employees,
        data: null,
        successCallback: function (res) {
            employeeRows = Array.isArray(res?.data) ? res.data : [];
            hydrateEmployeePickerFiltersTO(employeeRows);
            renderEmployeesTO(employeeRows);
        },
        errorCallback: function () {
            employeeRows = [];
            hydrateEmployeePickerFiltersTO([]);
            renderEmployeesTO([]);
        }
    });
}

function hydrateEmployeePickerFiltersTO(rows) {
    const currentBranch = $('#employeeFilterBranchTO').val();
    const currentDepartment = $('#employeeFilterDepartmentTO').val();

    $('#employeeFilterBranchTO').find('option:not(:first)').remove();
    $('#employeeFilterDepartmentTO').find('option:not(:first)').remove();

    const seenBranches = new Set();
    const seenDepartments = new Set();

    rows.forEach(function (row) {
        const branch = row.branch_name ?? row.branch ?? '';
        const department = row.department_name ?? row.department ?? '';

        if (branch && !seenBranches.has(branch)) {
            seenBranches.add(branch);
            $('#employeeFilterBranchTO').append(new Option(branch, branch, false, false));
        }

        if (department && !seenDepartments.has(department)) {
            seenDepartments.add(department);
            $('#employeeFilterDepartmentTO').append(new Option(department, department, false, false));
        }
    });

    $('#employeeFilterBranchTO').val(
        currentBranch && $('#employeeFilterBranchTO option[value="' + currentBranch + '"]').length ? currentBranch : ''
    );

    $('#employeeFilterDepartmentTO').val(
        currentDepartment && $('#employeeFilterDepartmentTO option[value="' + currentDepartment + '"]').length ? currentDepartment : ''
    );

    if ($.fn.select2) {
        $('#employeeFilterBranchTO').trigger('change.select2');
        $('#employeeFilterDepartmentTO').trigger('change.select2');
    }
}

function renderEmployeesTO(rows) {
    const branch = String($('#employeeFilterBranchTO').val() || '');
    const department = String($('#employeeFilterDepartmentTO').val() || '');

    const filtered = rows.filter(function (row) {
        const rowBranch = String(row.branch_name ?? row.branch ?? '');
        const rowDepartment = String(row.department_name ?? row.department ?? '');

        if (branch && rowBranch !== branch) return false;
        if (department && rowDepartment !== department) return false;

        return true;
    });

    employeePickerDT.clear();

    filtered.forEach(function (row, index) {
        employeePickerDT.row.add([
            index + 1,
            escapeHtml(row.code ?? ''),
            escapeHtml(row.employee_name ?? ''),
            escapeHtml(row.designation ?? ''),
            escapeHtml(row.department_name ?? ''),
            escapeHtml(row.branch_name ?? ''),
            `<button type="button"
                    class="btn btn-outline-primary btn-sm fw-semibold"
                    data-pick="1"
                    data-id="${escapeAttr(row.id)}"
                    data-name="${escapeAttr(row.employee_name ?? '')}">
                Select
            </button>`
        ]);
    });

    employeePickerDT.draw(false);
    employeePickerDT.columns.adjust().draw(false);

    if ($('#employeePickerSearchTO').val()) {
        employeePickerDT.search($('#employeePickerSearchTO').val()).draw();
    }
}

function openToModal() {
    if (!PERMISSIONS.create) {
        return;
    }

    resetTOForm();
    toModalInstance.show();
}

function openEmployeePickerTO(target) {
    $('#picker_target').val(target);
    $('#employeePickerSearchTO').val('');
    $('#employeeFilterBranchTO').val('').trigger('change.select2');
    $('#employeeFilterDepartmentTO').val('').trigger('change.select2');
    loadEmployeesTO();
    employeePickerModalInstance.show();
}

function clearEmployeeTO() {
    $('#to_employee_id').val('');
    $('#to_name').val('');
}

function clearCheckedByTO() {
    $('#to_checked_by_id').val('');
    $('#to_checked_by').val('');
}

function clearApprovedByTO() {
    $('#to_approved_by_id').val('');
    $('#to_approved_by').val('');
}

function resetTOForm() {
    $('#toForm')[0].reset();
    $('#to_id').val('');
    $('#to_employee_id').val('');
    $('#to_name').val('');
    $('#to_checked_by_id').val('');
    $('#to_checked_by').val('');
    $('#to_approved_by_id').val('');
    $('#to_approved_by').val('');
    $('#to_filing_date').val($('#toFrom').val());
    $('#to_date_from').val($('#toFrom').val());
    $('#to_date_to').val($('#toTo').val());
    $('#to_am_in').val('08:00');
    $('#to_am_out').val('12:00');
    $('#to_pm_in').val('13:00');
    $('#to_pm_out').val('17:00');
    $('#to_is_payrollable').val('0');
    $('#to_allowance_type').val('none');
    $('#to_allowance_rate').val('0');
    $('#to_allowance_days').val('');
    $('#to_allowance_amount').val('0');
    $('#to_allowance_remarks').val('');
    updateTravelAllowancePreview();
    $('#toModalTitle').text('Add Travel Order');
}

function renderAllowance(row) {
    if (!row.is_payrollable) {
        return '<span class="text-muted">None</span>';
    }

    const amount = Number(row.final_allowance_amount ?? row.allowance_amount ?? 0);
    const type = String(row.allowance_type || 'custom').replaceAll('_', ' ');

    return `<div><span class="fw-semibold">${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span><br><small class="text-muted text-capitalize">${escapeHtml(type)}</small></div>`;
}

function updateTravelAllowancePreview() {
    const enabled = $('#to_is_payrollable').val() === '1';
    const type = $('#to_allowance_type').val() || 'none';
    const rate = Number($('#to_allowance_rate').val() || 0);
    const days = Number($('#to_allowance_days').val() || 0);
    let amount = Number($('#to_allowance_amount').val() || 0);

    $('.travel-allowance-field').toggle(enabled);

    if (!enabled) {
        $('#to_allowance_type').val('none');
        $('#to_allowance_rate').val('0');
        $('#to_allowance_days').val('');
        $('#to_allowance_amount').val('0');
        return;
    }

    if (type === 'per_day') {
        amount = rate * days;
        $('#to_allowance_amount').val(amount.toFixed(2)).prop('readonly', true);
        $('#to_allowance_days').prop('disabled', false);
    } else if (type === 'fixed' || type === 'per_travel_order') {
        $('#to_allowance_amount').val(rate.toFixed(2)).prop('readonly', true);
        $('#to_allowance_days').prop('disabled', true);
    } else if (type === 'custom') {
        $('#to_allowance_amount').prop('readonly', false);
        $('#to_allowance_days').prop('disabled', false);
    } else {
        $('#to_allowance_amount').val('0').prop('readonly', true);
        $('#to_allowance_days').prop('disabled', true);
    }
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
