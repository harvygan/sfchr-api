const EMP_ISSUED_CFG = window.employeeIssuedItemsConfig || {};
const EMP_ISSUED_ROUTES = EMP_ISSUED_CFG.routes || {};

let employeeIssuedItemsDT = null;
let employeeIssuedTimer = null;

function employeeIssuedAjax(options) {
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

function employeeIssuedEscape(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function employeeIssuedCondition(value) {
    if (!value) return '-';
    return value.charAt(0).toUpperCase() + value.slice(1);
}

function employeeIssuedStatusBadge(status) {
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

function employeeIssuedQtyPill(value, variant) {
    return `<span class="employee-issued-qty${variant ? ` is-${variant}` : ''}">${employeeIssuedEscape(value || 0)}</span>`;
}

function employeeIssuedUpdateSummary(list) {
    const totals = list.reduce((carry, row) => {
        carry.issued += Number(row.quantity || 0);
        carry.returned += Number(row.returned_quantity || 0);
        carry.lost += Number(row.lost_quantity || 0);
        carry.active += Number(row.active_quantity || 0);
        return carry;
    }, { issued: 0, returned: 0, lost: 0, active: 0 });

    $('#employeeIssuedSummaryIssued').text(totals.issued);
    $('#employeeIssuedSummaryReturned').text(totals.returned);
    $('#employeeIssuedSummaryLost').text(totals.lost);
    $('#employeeIssuedSummaryActive').text(totals.active);
}

function employeeIssuedFilters() {
    return {
        status: $('#employeeIssuedStatusFilter').val(),
        company_item_id: $('#employeeIssuedItemFilter').val(),
        date_from: $('#employeeIssuedDateFrom').val(),
        date_to: $('#employeeIssuedDateTo').val()
    };
}

function initEmployeeIssuedItemsTable() {
    employeeIssuedItemsDT = $('#employeeIssuedItemsTable').DataTable({
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        language: {
            emptyTable: 'No issued item records found.'
        },
        columnDefs: [
            { targets: [2, 3, 4, 5, 6, 11], className: 'text-center' }
        ]
    });

    window.LeaveCreditDataTableFooter?.bind(employeeIssuedItemsDT);
}

function initEmployeeIssuedSelect2() {
    if (!$.fn.select2) return;

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#employeeIssuedStatusFilter').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity,
        placeholder: 'All Status',
        allowClear: true
    });

    $('#employeeIssuedItemFilter').select2({
        ...s2Base,
        placeholder: 'All Item',
        allowClear: true
    });
}

function loadEmployeeIssuedItemsOptions() {
    employeeIssuedAjax({
        method: 'GET',
        url: EMP_ISSUED_ROUTES.items,
        successCallback: function (res) {
            const list = res.data?.list || [];
            const options = ['<option value="">All Item</option>']
                .concat(list.map(row => `<option value="${row.id}">${employeeIssuedEscape(row.item_name)}</option>`))
                .join('');

            $('#employeeIssuedItemFilter').html(options).trigger('change.select2');
        }
    });
}

function scheduleEmployeeIssuedLoad() {
    clearTimeout(employeeIssuedTimer);
    employeeIssuedTimer = setTimeout(loadEmployeeIssuedItems, 150);
}

function loadEmployeeIssuedItems() {
    employeeIssuedAjax({
        method: 'GET',
        url: EMP_ISSUED_ROUTES.list,
        data: employeeIssuedFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            employeeIssuedUpdateSummary(list);

            const rows = list.map((row, index) => ([
                index + 1,
                `<div class="fw-semibold">${employeeIssuedEscape(row.item_name || '')}</div><div class="text-muted small">${employeeIssuedEscape(row.item_category || '')}</div>`,
                employeeIssuedQtyPill(row.quantity),
                employeeIssuedQtyPill(row.returned_quantity, 'returned'),
                employeeIssuedQtyPill(row.lost_quantity, 'lost'),
                employeeIssuedQtyPill(row.damaged_quantity, 'damaged'),
                employeeIssuedQtyPill(row.active_quantity, 'active'),
                employeeIssuedEscape(row.date_issued || ''),
                employeeIssuedEscape(row.issued_by_name || ''),
                employeeIssuedEscape(employeeIssuedCondition(row.item_condition)),
                employeeIssuedEscape(row.remarks || '-'),
                employeeIssuedStatusBadge(row.status),
                employeeIssuedEscape(row.date_returned || '-'),
                employeeIssuedEscape(row.returned_by_name || '-')
            ]));

            employeeIssuedItemsDT.clear().rows.add(rows).draw(false);
        },
        errorCallback: function (xhr) {
            employeeIssuedUpdateSummary([]);
            employeeIssuedItemsDT.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load issued items.', 'error');
        }
    });
}

function bindEmployeeIssuedEvents() {
    $('#employeeIssuedItemsSearch').on('keyup', function () {
        employeeIssuedItemsDT.search(this.value).draw();
    });

    $('#employeeIssuedStatusFilter, #employeeIssuedItemFilter, #employeeIssuedDateFrom, #employeeIssuedDateTo').on('change', function () {
        scheduleEmployeeIssuedLoad();
    });
}

$(document).ready(function () {
    initEmployeeIssuedItemsTable();
    initEmployeeIssuedSelect2();
    bindEmployeeIssuedEvents();
    loadEmployeeIssuedItemsOptions();
    loadEmployeeIssuedItems();
});
