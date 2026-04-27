const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';

let issuedItemsDT = null;
let issuedItemsTimer = null;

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
        autoWidth: false,
        responsive: false,
        scrollX: true,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 25,
        language: {
            emptyTable: 'No issued item transactions found.'
        }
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

    $('#issued_status').select2({
        ...s2Base,
        dropdownParent: $('#issuedItemModal'),
        minimumResultsForSearch: Infinity
    });
}

function statusBadge(status) {
    if (status === 'returned') {
        return '<span class="badge bg-success-subtle text-success border border-success-subtle">Returned</span>';
    }

    if (status === 'lost') {
        return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Lost</span>';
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
                `<div>${escapeHtml(row.item_name || '')}</div><div class="text-muted small">${escapeHtml(row.item_category || '')}</div>`,
                `<div class="text-center">${escapeHtml(row.quantity || 0)}</div>`,
                escapeHtml(row.date_issued || ''),
                escapeHtml(row.issued_by_name || ''),
                escapeHtml(conditionText(row.item_condition)),
                escapeHtml(row.remarks || '-'),
                `<div class="text-center">${statusBadge(row.status)}</div>`,
                escapeHtml(row.date_returned || '-'),
                buildActionButtons(row)
            ]);

            issuedItemsDT.clear().rows.add(rows).draw(false);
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

    if (row.status === 'issued') {
        buttons.push(`
            <button type="button" class="btn btn-sm btn-outline-primary btn-return-issued-item" data-id="${row.id}" title="Return">
                <i class="fas fa-undo"></i>
            </button>
        `);

        buttons.push(`
            <button type="button" class="btn btn-sm btn-outline-warning btn-lost-issued-item" data-id="${row.id}" title="Mark Lost">
                <i class="fas fa-triangle-exclamation"></i>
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
    $('#issued_date_returned').val('');

    if ($.fn.select2) {
        $('#issued_employee_id').val('').trigger('change.select2');
        $('#issued_company_item_id').val('').trigger('change.select2');
        $('#issued_item_condition').val('').trigger('change.select2');
        $('#issued_status').val('issued').trigger('change.select2');
    }

    toggleReturnedDate();
}

function toggleReturnedDate() {
    const status = $('#issued_status').val();
    const showReturnedDate = status === 'returned';
    $('#issuedReturnedDateWrap').toggle(showReturnedDate);

    if (!showReturnedDate) {
        $('#issued_date_returned').val('');
    } else if (!$('#issued_date_returned').val()) {
        $('#issued_date_returned').val(new Date().toISOString().slice(0, 10));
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
            $('#issued_status').val(String(row.status || 'issued')).trigger('change.select2');
            $('#issued_date_returned').val(row.date_returned || '');
            $('#issued_remarks').val(row.remarks || '');
            toggleReturnedDate();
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
        remarks: $('#issued_remarks').val(),
        status: $('#issued_status').val(),
        date_returned: $('#issued_date_returned').val()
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

function returnIssuedItem(id) {
    Swal.fire({
        title: 'Mark item as returned?',
        text: 'This will update the transaction status to returned.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, return item'
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.returnItem,
            data: {
                _token: CSRF,
                id: id
            },
            successCallback: function (res) {
                Swal.fire('Success', res.message || 'Item returned.', 'success');
                loadIssuedItems();
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to return item.', 'error');
            }
        });
    });
}

function markIssuedItemLost(id) {
    Swal.fire({
        title: 'Mark item as lost/damaged?',
        text: 'This will update the status and close the active issuance.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, mark lost'
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.markLost,
            data: {
                _token: CSRF,
                id: id
            },
            successCallback: function (res) {
                Swal.fire('Success', res.message || 'Item marked as lost.', 'success');
                loadIssuedItems();
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to update item status.', 'error');
            }
        });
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

    $('#issued_status').on('change', function () {
        toggleReturnedDate();
    });

    $('#issuedItemsTable tbody').on('click', '.btn-edit-issued-item', function () {
        editIssuedItem($(this).data('id'));
    });

    $('#issuedItemsTable tbody').on('click', '.btn-return-issued-item', function () {
        returnIssuedItem($(this).data('id'));
    });

    $('#issuedItemsTable tbody').on('click', '.btn-lost-issued-item', function () {
        markIssuedItemLost($(this).data('id'));
    });

    $('#issuedItemsTable tbody').on('click', '.btn-delete-issued-item', function () {
        deleteIssuedItem($(this).data('id'));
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
