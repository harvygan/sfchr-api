const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';

let issuedItemsDT = null;
let issuedItemsTimer = null;
const ISSUED_TABLE_ID = 'issuedItemsTable';

function ajaxRequestCompat(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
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

function initIssuedItemsTable() {
    issuedItemsDT = $('#issuedItemsTable').DataTable({
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        pageLength: 10,
        language: {
            emptyTable: 'No issued item transactions found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: [14], className: 'text-center', orderable: false, searchable: false }
        ],
        drawCallback: function () {
            renderFooter('#issuedItemsTable');
        },
        initComplete: function () {
            renderFooter('#issuedItemsTable');
        }
    });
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
    if (!$table.length || !issuedItemsDT) return;

    const tableId = $table.attr('id');
    const host = footerHost(tableId);

    if (!host) return;

    const info = issuedItemsDT.page.info();
    const currentLength = issuedItemsDT.page.len();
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
            issuedItemsDT.page.len(Number(this.value)).draw();
        });
    }

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') {
                issuedItemsDT.page('first').draw('page');
                return;
            }

            if (target === 'prev') {
                issuedItemsDT.page('previous').draw('page');
                return;
            }

            if (target === 'next') {
                issuedItemsDT.page('next').draw('page');
                return;
            }

            if (target === 'last') {
                issuedItemsDT.page('last').draw('page');
                return;
            }

            issuedItemsDT.page(Number(target)).draw('page');
        });
    });
}

function initSelect2() {
    if (!$.fn.select2) return;

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#issuedStatusFilter').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity,
        placeholder: 'All Status',
        allowClear: true
    });

    $('#issuedEmployeeFilter').select2({
        ...s2Base,
        placeholder: 'All Employee',
        allowClear: true
    });

    $('#issuedItemFilter').select2({
        ...s2Base,
        placeholder: 'All Item',
        allowClear: true
    });

    $('#issued_employee_id').select2({
        ...s2Base,
        dropdownParent: $('#issuedItemModal'),
        placeholder: 'Select employee'
    });

    $('#issued_company_item_id').select2({
        ...s2Base,
        dropdownParent: $('#issuedItemModal'),
        placeholder: 'Select item'
    });

    $('#issued_item_condition').select2({
        ...s2Base,
        dropdownParent: $('#issuedItemModal'),
        placeholder: 'Select condition',
        allowClear: true
    });
}

function statusBadge(status) {
    if (status === 'partial') {
        return '<span class="badge bg-warning-subtle text-warning border border-warning-subtle">Partial</span>';
    }

    if (status === 'returned') {
        return '<span class="badge bg-success-subtle text-success border border-success-subtle">Returned</span>';
    }

    if (status === 'lost') {
        return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Lost</span>';
    }

    if (status === 'damaged') {
        return '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Damaged</span>';
    }

    if (status === 'mixed') {
        return '<span class="badge bg-dark-subtle text-dark border border-dark-subtle">Mixed</span>';
    }

    return '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">Issued</span>';
}

function conditionText(value) {
    if (!value) return '-';
    return value.charAt(0).toUpperCase() + value.slice(1);
}

function filters() {
    return {
        status: $('#issuedStatusFilter').val(),
        employee_id: $('#issuedEmployeeFilter').val(),
        company_item_id: $('#issuedItemFilter').val(),
        date_from: $('#issuedDateFrom').val(),
        date_to: $('#issuedDateTo').val()
    };
}

function autoLoadIssuedItems() {
    clearTimeout(issuedItemsTimer);
    issuedItemsTimer = setTimeout(function () {
        loadIssuedItems();
    }, 150);
}

function loadEmployeesForDropdowns() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.employees,
        data: { q: '' },
        successCallback: function (res) {
            const list = res.data?.list || [];
            const filterOptions = ['<option value="">All Employee</option>']
                .concat(list.map(row => `<option value="${row.id}">${escapeHtml(row.name)}${row.ecode ? ' (' + escapeHtml(row.ecode) + ')' : ''}</option>`))
                .join('');

            $('#issuedEmployeeFilter').html(filterOptions).trigger('change.select2');

            const modalOptions = ['<option value=""></option>']
                .concat(list.map(row => `<option value="${row.id}">${escapeHtml(row.name)}${row.ecode ? ' (' + escapeHtml(row.ecode) + ')' : ''}</option>`))
                .join('');

            $('#issued_employee_id').html(modalOptions).trigger('change.select2');
        }
    });
}

function loadItemsForDropdowns() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.items,
        data: null,
        successCallback: function (res) {
            const list = res.data?.list || [];
            const filterOptions = ['<option value="">All Item</option>']
                .concat(list.map(row => `<option value="${row.id}">${escapeHtml(row.item_name)}</option>`))
                .join('');

            $('#issuedItemFilter').html(filterOptions).trigger('change.select2');

            const modalOptions = ['<option value=""></option>']
                .concat(list.map(row => `<option value="${row.id}" data-default-value="${row.default_value ?? ''}">${escapeHtml(row.item_name)}</option>`))
                .join('');

            $('#issued_company_item_id').html(modalOptions).trigger('change.select2');
        }
    });
}

function loadIssuedItems() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.load,
        data: filters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const summary = res.data?.summary || {};

            $('#issuedSummaryActive').text(summary.active_issued ?? 0);
            $('#issuedSummaryReturned').text(summary.returned ?? 0);
            $('#issuedSummaryLost').text(summary.lost ?? 0);
            $('#issuedSummaryTotal').text(summary.total_records ?? 0);

            const rows = list.map((row, index) => [
                index + 1,
                escapeHtml(row.employee_name || ''),
                `${escapeHtml(row.item_name || '')}${row.item_category ? `<div class="text-muted small">${escapeHtml(row.item_category)}</div>` : ''}`,
                `<div class="text-center">${escapeHtml(row.quantity || 0)}</div>`,
                `<div class="text-center">${escapeHtml(row.returned_quantity || 0)}</div>`,
                `<div class="text-center">${escapeHtml(row.lost_quantity || 0)}</div>`,
                `<div class="text-center">${escapeHtml(row.damaged_quantity || 0)}</div>`,
                `<div class="text-center fw-semibold">${escapeHtml(row.active_quantity || 0)}</div>`,
                escapeHtml(row.date_issued || ''),
                escapeHtml(row.issued_by_name || ''),
                escapeHtml(conditionText(row.item_condition)),
                escapeHtml(row.remarks || '-'),
                `<div class="text-center">${statusBadge(row.status)}</div>`,
                escapeHtml(row.date_returned || '-'),
                buildActionButtons(row)
            ]);

            issuedItemsDT.clear().rows.add(rows).draw(false);
            issuedItemsDT.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            issuedItemsDT.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load issued item transactions.', 'error');
        }
    });
}

function buildActionButtons(row) {
    const buttons = [];

    buttons.push(`
        <button type="button" class="btn btn-sm btn-outline-success btn-edit-issued-item" data-id="${row.id}" title="Edit">
            <i class="fas fa-edit"></i>
        </button>
    `);

    if ((Number(row.active_quantity) || 0) > 0 || (Number(row.returned_quantity) || 0) > 0 || (Number(row.lost_quantity) || 0) > 0 || (Number(row.damaged_quantity) || 0) > 0) {
        buttons.push(`
            <button type="button" class="btn btn-sm btn-outline-primary btn-accountability-issued-item" data-id="${row.id}" title="Update Accountability">
                <i class="fas fa-clipboard-check"></i>
            </button>
        `);
    }

    buttons.push(`
        <button type="button" class="btn btn-sm btn-outline-danger btn-delete-issued-item" data-id="${row.id}" title="Delete">
            <i class="fas fa-trash"></i>
        </button>
    `);

    return `<div class="d-flex justify-content-center gap-1">${buttons.join('')}</div>`;
}

function resetIssuedItemModal() {
    $('#issuedItemForm')[0].reset();
    $('#issued_id').val('');
    $('#issuedItemModalTitle').text('Issue Company Item');
    $('#issuedItemSaveBtn').html('<i class="bi bi-save me-1"></i> Save Transaction');
    $('#issued_date_issued').val(new Date().toISOString().slice(0, 10));

    if ($.fn.select2) {
        $('#issued_employee_id').val('').trigger('change.select2');
        $('#issued_company_item_id').val('').trigger('change.select2');
        $('#issued_item_condition').val('').trigger('change.select2');
    }
}

function openIssuedItemModal() {
    resetIssuedItemModal();
    $('#issuedItemModal').modal('show');
}

function editIssuedItem(id) {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.get,
        data: { id: id },
        successCallback: function (res) {
            const row = res.data?.record;
            if (!row) {
                Swal.fire('Error', 'Record not found.', 'error');
                return;
            }

            resetIssuedItemModal();
            $('#issuedItemModalTitle').text('Edit Issued Item Transaction');
            $('#issuedItemSaveBtn').html('<i class="bi bi-save me-1"></i> Update Transaction');
            $('#issued_id').val(row.id);
            $('#issued_employee_id').val(String(row.employee_id || '')).trigger('change.select2');
            $('#issued_company_item_id').val(String(row.company_item_id || '')).trigger('change.select2');
            $('#issued_quantity').val(row.quantity || 1);
            $('#issued_date_issued').val(row.date_issued || '');
            $('#issued_item_condition').val(String(row.item_condition || '')).trigger('change.select2');
            $('#issued_remarks').val(row.remarks || '');
            $('#issuedItemModal').modal('show');
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load transaction details.', 'error');
        }
    });
}

function saveIssuedItem() {
    const payload = {
        _token: CSRF,
        id: $('#issued_id').val(),
        employee_id: $('#issued_employee_id').val(),
        company_item_id: $('#issued_company_item_id').val(),
        quantity: $('#issued_quantity').val(),
        date_issued: $('#issued_date_issued').val(),
        item_condition: $('#issued_item_condition').val(),
        remarks: $('#issued_remarks').val()
    };

    const isUpdate = payload.id && payload.id !== '';

    ajaxRequestCompat({
        method: 'POST',
        url: isUpdate ? ROUTES.update : ROUTES.store,
        data: payload,
        successCallback: function (res) {
            if (!res.status) {
                Swal.fire('Error', res.message || 'Unable to save transaction.', 'error');
                return;
            }

            $('#issuedItemModal').modal('hide');
            Swal.fire('Success', res.message || 'Transaction saved successfully.', 'success');
            loadIssuedItems();
        },
        errorCallback: function (xhr) {
            if (xhr?.status === 422) {
                const errors = Object.values(xhr.responseJSON?.errors || {}).flat().join('<br>');
                Swal.fire('Validation Error', errors || xhr.responseJSON?.message || 'Validation failed.', 'error');
                return;
            }

            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to save transaction.', 'error');
        }
    });
}

function accountabilityStatusLabel(quantity, returnedQty, lostQty, damagedQty) {
    const activeQty = Math.max(0, quantity - returnedQty - lostQty - damagedQty);

    if (activeQty > 0 && returnedQty === 0 && lostQty === 0 && damagedQty === 0) {
        return 'Issued';
    }

    if (activeQty > 0) {
        return 'Partial';
    }

    if (returnedQty > 0 && lostQty === 0 && damagedQty === 0) {
        return 'Returned';
    }

    if (lostQty > 0 && returnedQty === 0 && damagedQty === 0) {
        return 'Lost';
    }

    if (damagedQty > 0 && returnedQty === 0 && lostQty === 0) {
        return 'Damaged';
    }

    return 'Mixed';
}

function recalcAccountabilityBalance() {
    const issuedQty = Number($('#accountability_quantity').val() || 0);
    const returnedQty = Number($('#accountability_returned_quantity').val() || 0);
    const lostQty = Number($('#accountability_lost_quantity').val() || 0);
    const damagedQty = Number($('#accountability_damaged_quantity').val() || 0);
    const activeQty = Math.max(0, issuedQty - returnedQty - lostQty - damagedQty);

    $('#accountability_active_quantity').val(activeQty);
    $('#accountability_status').val(accountabilityStatusLabel(issuedQty, returnedQty, lostQty, damagedQty));
}

function openAccountabilityModal(id) {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.get,
        data: { id: id },
        successCallback: function (res) {
            const row = res.data?.record;
            if (!row) {
                Swal.fire('Error', 'Record not found.', 'error');
                return;
            }

            $('#accountability_id').val(row.id);
            $('#accountability_employee').val(row.employee_name || '');
            $('#accountability_item').val(row.item_name || '');
            $('#accountability_quantity').val(row.quantity || 0);
            $('#accountability_returned_quantity').val(row.returned_quantity || 0);
            $('#accountability_lost_quantity').val(row.lost_quantity || 0);
            $('#accountability_damaged_quantity').val(row.damaged_quantity || 0);
            $('#accountability_date_updated').val(new Date().toISOString().slice(0, 10));
            $('#accountability_remarks').val('');
            recalcAccountabilityBalance();
            $('#issuedAccountabilityModal').modal('show');
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load item accountability details.', 'error');
        }
    });
}

function saveAccountability() {
    const payload = {
        _token: CSRF,
        id: $('#accountability_id').val(),
        returned_quantity: $('#accountability_returned_quantity').val(),
        lost_quantity: $('#accountability_lost_quantity').val(),
        damaged_quantity: $('#accountability_damaged_quantity').val(),
        date_updated: $('#accountability_date_updated').val(),
        remarks: $('#accountability_remarks').val()
    };

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.accountability,
        data: payload,
        successCallback: function (res) {
            $('#issuedAccountabilityModal').modal('hide');
            Swal.fire('Success', res.message || 'Accountability updated successfully.', 'success');
            loadIssuedItems();
        },
        errorCallback: function (xhr) {
            if (xhr?.status === 422) {
                const errors = Object.values(xhr.responseJSON?.errors || {}).flat().join('<br>');
                Swal.fire('Validation Error', errors || xhr.responseJSON?.message || 'Validation failed.', 'error');
                return;
            }

            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to update item accountability.', 'error');
        }
    });
}

function deleteIssuedItem(id) {
    Swal.fire({
        title: 'Delete transaction?',
        text: 'This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete'
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.delete,
            data: {
                _token: CSRF,
                id: id
            },
            successCallback: function (res) {
                Swal.fire('Success', res.message || 'Transaction deleted.', 'success');
                loadIssuedItems();
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to delete transaction.', 'error');
            }
        });
    });
}

function bindEvents() {
    $('#issuedItemsSearch').on('keyup', function () {
        issuedItemsDT.search(this.value).draw();
    });

    $('#issuedStatusFilter, #issuedEmployeeFilter, #issuedItemFilter, #issuedDateFrom, #issuedDateTo').on('change', function () {
        autoLoadIssuedItems();
    });

    $('#btnAddIssuedItem').on('click', function () {
        openIssuedItemModal();
    });

    $('#issuedItemForm').on('submit', function (e) {
        e.preventDefault();
        saveIssuedItem();
    });

    $('#issuedAccountabilityForm').on('submit', function (e) {
        e.preventDefault();
        saveAccountability();
    });

    $('#issuedItemsTable tbody').on('click', '.btn-edit-issued-item', function () {
        editIssuedItem($(this).data('id'));
    });

    $('#issuedItemsTable tbody').on('click', '.btn-accountability-issued-item', function () {
        openAccountabilityModal($(this).data('id'));
    });

    $('#issuedItemsTable tbody').on('click', '.btn-delete-issued-item', function () {
        deleteIssuedItem($(this).data('id'));
    });

    $('#accountability_returned_quantity, #accountability_lost_quantity, #accountability_damaged_quantity').on('input', function () {
        recalcAccountabilityBalance();
    });
}

$(document).ready(function () {
    initIssuedItemsTable();
    initSelect2();
    bindEvents();
    loadEmployeesForDropdowns();
    loadItemsForDropdowns();
    loadIssuedItems();
});
