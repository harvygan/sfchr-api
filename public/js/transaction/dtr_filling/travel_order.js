const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let toDT = null;
let employeePickerDT = null;
let toModalInstance = null;
let employeePickerModalInstance = null;

const TABLE_IDS = ['toTable', 'employeePickerTableTO'];
const stickySyncFrames = {};

$(document).ready(function () {
    initTravelOrderModals();
    initTravelOrderTables();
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
            { targets: [6], orderable: false, searchable: false, className: 'text-end' }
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

    employeePickerDT = $('#employeePickerTableTO').DataTable({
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
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ],
        language: {
            emptyTable: 'No employees found.'
        },
        drawCallback: function () {
            queueTableSync('employeePickerTableTO');
        },
        initComplete: function () {
            queueTableSync('employeePickerTableTO');
        }
    });

    adjustVisibleTables();
    queueAllTableSync();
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

    $('#employeePickerModalTO').on('shown.bs.modal', function () {
        adjustVisibleTables();
        queueAllTableSync();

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
    $('table:visible').each(function () {
        queueTableSync(this.id);
    });
}

function getTableApiById(tableId) {
    if (tableId === 'toTable') return toDT;
    if (tableId === 'employeePickerTableTO') return employeePickerDT;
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
        approved_by_id: $('#to_approved_by_id').val()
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
            const rows = Array.isArray(res?.data) ? res.data : [];
            employeePickerDT.clear();

            rows.forEach(function (row, index) {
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

            queueTableSync('employeePickerTableTO');
        },
        errorCallback: function () {
            employeePickerDT.clear().draw(false);
            renderFooter('#employeePickerTableTO');
        }
    });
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
    $('#toModalTitle').text('Add Travel Order');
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