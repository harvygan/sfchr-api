const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtrAdjTable = null;
let employeeModalTable = null;
let dtrAdjModalInstance = null;
let employeeModalInstance = null;
let employeeRows = [];

const TABLE_IDS = ['dtrAdjTable', 'employeeModalTable'];
const stickySyncFrames = {};

$(document).ready(function () {
    initModals();
    initTables();
    initSelect2();
    bindEvents();
    bindResizeEvents();
    applyPermissionUI();

    if (PERMISSIONS.view) {
        loadDtrAdjustment();
    }
});

function initModals() {
    const dtrAdjModalEl = document.getElementById('dtrAdjModal');
    const employeeModalEl = document.getElementById('employeeModal');

    if (dtrAdjModalEl) {
        dtrAdjModalInstance = new bootstrap.Modal(dtrAdjModalEl);
    }

    if (employeeModalEl) {
        employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    }
}

function initTables() {
    dtrAdjTable = $('#dtrAdjTable').DataTable({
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
            emptyTable: 'No DTR adjustment records found.'
        },
        columnDefs: [
            { targets: [7], orderable: false, searchable: false, className: 'text-end' }
        ],
        drawCallback: function () {
            queueTableSync('dtrAdjTable');
        },
        initComplete: function () {
            queueTableSync('dtrAdjTable');
        }
    });

    employeeModalTable = $('#employeeModalTable').DataTable({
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
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ],
        drawCallback: function () {
            queueTableSync('employeeModalTable');
        },
        initComplete: function () {
            queueTableSync('employeeModalTable');
        }
    });

    adjustVisibleTables();
    queueAllTableSync();
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2 = {
        width: '100%',
        dropdownAutoWidth: false,
        dropdownParent: $('#employeeModal')
    };

    $('#employeeFilterBranch').select2({
        ...s2,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#employeeFilterDepartment').select2({
        ...s2,
        placeholder: 'All Department',
        allowClear: true
    });
}

function bindEvents() {
    $('#dtrAdjSearch').on('keyup', function () {
        if (dtrAdjTable) {
            dtrAdjTable.search(this.value).draw();
        }
    });

    $('#employeeModalSearch').on('keyup', function () {
        if (employeeModalTable) {
            employeeModalTable.search(this.value).draw();
        }
    });

    $('#dtrAdjFrom, #dtrAdjTo').on('change', function () {
        loadDtrAdjustment();
    });

    $('#btnOpenDtrAdjModal').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }
        openDtrAdjModal();
    });

    $('#btnPickEmployee').on('click', function () {
        $('#employeeModalSearch').val('');
        $('#employeeFilterBranch').val('').trigger('change');
        $('#employeeFilterDepartment').val('').trigger('change');
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnClearEmployee').on('click', function () {
        $('#dtrAdj_employee_id').val('');
        $('#dtrAdj_name').val('');
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        renderEmployeeRows(employeeRows);
    });

    $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function () {
        $('#dtrAdj_employee_id').val($(this).data('id') || '');
        $('#dtrAdj_name').val($(this).data('name') || '');
        employeeModalInstance.hide();
    });

    $('#dtrAdjForm').on('submit', function (e) {
        e.preventDefault();
        saveDtrAdjustment();
    });

    $('#dtrAdjTable tbody').on('click', '.btn-edit-dtradj', function () {
        if (!PERMISSIONS.edit) {
            return;
        }
        editDtrAdjustment($(this).data('id'));
    });

    $('#dtrAdjTable tbody').on('click', '.btn-delete-dtradj', function () {
        if (!PERMISSIONS.delete) {
            return;
        }
        deleteSingleDtrAdj($(this).data('id'));
    });

    $('#employeeModal').on('shown.bs.modal', function () {
        adjustVisibleTables();
        queueAllTableSync();
        if (employeeModalTable) {
            employeeModalTable.columns.adjust().draw(false);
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
    $('#btnOpenDtrAdjModal').prop('disabled', !PERMISSIONS.create);

    if (!PERMISSIONS.create) {
        $('#btnOpenDtrAdjModal').hide();
    }
}

function getFilters() {
    return {
        from: $('#dtrAdjFrom').val(),
        to: $('#dtrAdjTo').val()
    };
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
    if (tableId === 'dtrAdjTable') return dtrAdjTable;
    if (tableId === 'employeeModalTable') return employeeModalTable;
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

function loadDtrAdjustment() {
    if (!PERMISSIONS.view) {
        dtrAdjTable.clear().draw(false);
        renderFooter('#dtrAdjTable');
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.list,
        data: getFilters(),
        successCallback: function (res) {
            const list = Array.isArray(res?.data) ? res.data : [];
            const rows = list.map(function (row, index) {
                let actionHtml = '<div class="d-flex justify-content-end gap-1">';

                if (PERMISSIONS.edit) {
                    actionHtml += `
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-success dtradj-action-btn btn-edit-dtradj"
                            data-id="${escapeAttr(row.id ?? '')}"
                            title="Edit"
                        >
                            <i class="fas fa-edit"></i>
                        </button>
                    `;
                }

                if (PERMISSIONS.delete) {
                    actionHtml += `
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-danger dtradj-action-btn btn-delete-dtradj"
                            data-id="${escapeAttr(row.id ?? '')}"
                            title="Delete"
                        >
                            <i class="fas fa-trash"></i>
                        </button>
                    `;
                }

                actionHtml += '</div>';

                return [
                    index + 1,
                    escapeHtml(row.name ?? row.employee_name ?? ''),
                    escapeHtml(row.date ?? row.adjustment_date ?? ''),
                    escapeHtml(row.am_in ?? ''),
                    escapeHtml(row.am_out ?? ''),
                    escapeHtml(row.pm_in ?? ''),
                    escapeHtml(row.pm_out ?? ''),
                    actionHtml
                ];
            });

            dtrAdjTable.clear().rows.add(rows).draw(false);
            dtrAdjTable.columns.adjust().draw(false);
            queueTableSync('dtrAdjTable');
        },
        errorCallback: function (xhr) {
            dtrAdjTable.clear().draw(false);
            renderFooter('#dtrAdjTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR adjustment list.', 'error');
        }
    });
}

function loadEmployees() {
    requestAjax({
        method: 'GET',
        url: ROUTES.employees,
        data: null,
        successCallback: function (res) {
            employeeRows = Array.isArray(res?.data) ? res.data : [];
            hydrateEmployeeFilters(employeeRows);
            renderEmployeeRows(employeeRows);
        },
        errorCallback: function () {
            employeeRows = [];
            hydrateEmployeeFilters([]);
            renderEmployeeRows([]);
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
        const branchId = String(row.branch_id ?? row.branchId ?? row.branch_name ?? row.branch ?? '');
        const branchName = row.branch_name ?? row.branch ?? '';

        if (branchId && branchName && !seenBranches.has(branchId)) {
            seenBranches.add(branchId);
            $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
        }

        const departmentId = String(row.department_id ?? row.dept_id ?? row.departmentId ?? row.department_name ?? row.department ?? '');
        const departmentName = row.department_name ?? row.department ?? '';

        if (departmentId && departmentName && !seenDepartments.has(departmentId)) {
            seenDepartments.add(departmentId);
            $('#employeeFilterDepartment').append(new Option(departmentName, departmentId, false, false));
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

function renderEmployeeRows(rows) {
    const branchId = String($('#employeeFilterBranch').val() || '');
    const departmentId = String($('#employeeFilterDepartment').val() || '');

    const filtered = rows.filter(function (row) {
        const rowBranch = String(row.branch_id ?? row.branchId ?? row.branch_name ?? row.branch ?? '');
        const rowDepartment = String(row.department_id ?? row.dept_id ?? row.departmentId ?? row.department_name ?? row.department ?? '');

        if (branchId && rowBranch !== branchId) {
            return false;
        }

        if (departmentId && rowDepartment !== departmentId) {
            return false;
        }

        return true;
    });

    employeeModalTable.clear();

    filtered.forEach(function (row, index) {
        const empId = row.id ?? row.employee_id ?? '';
        const code = row.code ?? row.emp_code ?? row.id_number ?? '';
        const name = row.employee_name ?? row.name ?? '';
        const designation = row.designation ?? row.position ?? '';
        const department = row.department_name ?? row.department ?? '';
        const branch = row.branch_name ?? row.branch ?? '';

        employeeModalTable.row.add([
            index + 1,
            escapeHtml(code),
            escapeHtml(name),
            escapeHtml(designation),
            escapeHtml(department),
            escapeHtml(branch),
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

    employeeModalTable.draw(false);
    employeeModalTable.columns.adjust().draw(false);
    if ($('#employeeModalSearch').val()) {
        employeeModalTable.search($('#employeeModalSearch').val()).draw();
    }
    queueTableSync('employeeModalTable');
}

function saveDtrAdjustment() {
    const payload = {
        _token: CSRF,
        id: $('#dtrAdj_id').val(),
        employee_id: $('#dtrAdj_employee_id').val(),
        name: $('#dtrAdj_name').val(),
        purpose: $('#dtrAdj_purpose').val(),
        date_from: $('#dtrAdj_date_from').val(),
        date_to: $('#dtrAdj_date_to').val(),
        am_in: $('#dtrAdj_am_in').val(),
        am_out: $('#dtrAdj_am_out').val(),
        pm_in: $('#dtrAdj_pm_in').val(),
        pm_out: $('#dtrAdj_pm_out').val()
    };

    if (!payload.employee_id) {
        Swal.fire('Validation Error', 'Please select an employee.', 'warning');
        return;
    }

    if (!payload.purpose) {
        Swal.fire('Validation Error', 'Purpose is required.', 'warning');
        return;
    }

    if (!payload.am_in && !payload.am_out && !payload.pm_in && !payload.pm_out) {
        Swal.fire('Validation Error', 'At least one time entry is required.', 'warning');
        return;
    }

    requestAjax({
        method: 'POST',
        url: ROUTES.store,
        data: payload,
        successCallback: function (res) {
            if (res.status || res.success) {
                Swal.fire('Saved', res.message || 'DTR adjustment has been saved.', 'success');
                dtrAdjModalInstance.hide();
                loadDtrAdjustment();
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

function editDtrAdjustment(id) {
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

            $('#dtrAdj_id').val(row.id ?? '');
            $('#dtrAdj_employee_id').val(row.employee_id ?? '');
            $('#dtrAdj_name').val(row.name ?? row.employee_name ?? '');
            $('#dtrAdj_purpose').val(row.purpose ?? '');
            $('#dtrAdj_date_from').val(row.date_from ?? row.adjustment_date ?? '');
            $('#dtrAdj_date_to').val(row.date_to ?? row.adjustment_date ?? '');
            $('#dtrAdj_am_in').val(String(row.am_in ?? '').slice(0, 5));
            $('#dtrAdj_am_out').val(String(row.am_out ?? '').slice(0, 5));
            $('#dtrAdj_pm_in').val(String(row.pm_in ?? '').slice(0, 5));
            $('#dtrAdj_pm_out').val(String(row.pm_out ?? '').slice(0, 5));

            $('#dtrAdjModalTitle').text('Edit DTR Adjustment');
            dtrAdjModalInstance.show();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load record.', 'error');
        }
    });
}

function deleteSingleDtrAdj(id) {
    if (!id) {
        Swal.fire('Error', 'Invalid record.', 'error');
        return;
    }

    Swal.fire({
        title: 'Delete record?',
        text: 'This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        requestAjax({
            method: 'DELETE',
            url: ROUTES.delete,
            data: {
                ids: [id],
                _token: CSRF
            },
            successCallback: function (res) {
                if (res.status || res.success) {
                    Swal.fire('Deleted', res.message || 'Record deleted successfully.', 'success');
                    loadDtrAdjustment();
                    return;
                }

                Swal.fire('Error', res.message || 'Delete failed.', 'error');
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
}

function resetDtrAdjForm() {
    $('#dtrAdjForm')[0].reset();
    $('#dtrAdj_id').val('');
    $('#dtrAdj_employee_id').val('');
    $('#dtrAdj_name').val('');
    $('#dtrAdj_purpose').val('');
    $('#dtrAdj_date_from').val($('#dtrAdjFrom').val());
    $('#dtrAdj_date_to').val($('#dtrAdjTo').val());
    $('#dtrAdj_am_in').val('08:00');
    $('#dtrAdj_am_out').val('12:00');
    $('#dtrAdj_pm_in').val('13:00');
    $('#dtrAdj_pm_out').val('17:00');
}

function openDtrAdjModal() {
    resetDtrAdjForm();
    $('#dtrAdjModalTitle').text('Add DTR Adjustment');
    dtrAdjModalInstance.show();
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