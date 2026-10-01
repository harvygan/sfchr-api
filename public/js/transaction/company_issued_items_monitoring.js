const MONITORING_CFG = window.pageConfig || {};
const MONITORING_ROUTES = MONITORING_CFG.routes || {};

let activeIssuedDT = null;
let employeeIssuedDT = null;
let historyIssuedDT = null;
let monitoringTimer = null;

function monitoringAjax(options) {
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

function monitoringEscape(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function monitoringCondition(value) {
    if (!value) return '-';
    return value.charAt(0).toUpperCase() + value.slice(1);
}

function monitoringStatusBadge(status) {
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

function monitoringFilters() {
    return {
        employee_id: $('#issuedMonitoringEmployeeFilter').val(),
        company_item_id: $('#issuedMonitoringItemFilter').val(),
        date_from: $('#issuedMonitoringDateFrom').val(),
        date_to: $('#issuedMonitoringDateTo').val()
    };
}

function initMonitoringTables() {
    const baseConfig = {
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        pageLength: 25
    };

    activeIssuedDT = $('#issuedMonitoringActiveTable').DataTable({
        ...baseConfig,
        language: { emptyTable: 'No active issued items found.' }
    });

    employeeIssuedDT = $('#issuedMonitoringEmployeeTable').DataTable({
        ...baseConfig,
        language: { emptyTable: 'No employee monitoring records found.' }
    });

    historyIssuedDT = $('#issuedMonitoringHistoryTable').DataTable({
        ...baseConfig,
        language: { emptyTable: 'No issued item history found.' }
    });

    [activeIssuedDT, employeeIssuedDT, historyIssuedDT].forEach(table => {
        window.LeaveCreditDataTableFooter?.bind(table);
    });
}

function initMonitoringSelect2() {
    if (!$.fn.select2) return;

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#issuedMonitoringEmployeeFilter').select2({
        ...s2Base,
        placeholder: 'All Employee',
        allowClear: true
    });

    $('#issuedMonitoringItemFilter').select2({
        ...s2Base,
        placeholder: 'All Item',
        allowClear: true
    });
}

function loadMonitoringEmployees() {
    monitoringAjax({
        method: 'GET',
        url: MONITORING_ROUTES.employees,
        data: { q: '' },
        successCallback: function (res) {
            const list = res.data?.list || [];
            const options = ['<option value="">All Employee</option>']
                .concat(list.map(row => `<option value="${row.id}">${monitoringEscape(row.name)}${row.ecode ? ' (' + monitoringEscape(row.ecode) + ')' : ''}</option>`))
                .join('');

            $('#issuedMonitoringEmployeeFilter').html(options).trigger('change.select2');
        }
    });
}

function loadMonitoringItems() {
    monitoringAjax({
        method: 'GET',
        url: MONITORING_ROUTES.items,
        successCallback: function (res) {
            const list = res.data?.list || [];
            const options = ['<option value="">All Item</option>']
                .concat(list.map(row => `<option value="${row.id}">${monitoringEscape(row.item_name)}</option>`))
                .join('');

            $('#issuedMonitoringItemFilter').html(options).trigger('change.select2');
        }
    });
}

function scheduleMonitoringLoad() {
    clearTimeout(monitoringTimer);
    monitoringTimer = setTimeout(loadMonitoringPage, 150);
}

function loadMonitoringPage() {
    monitoringAjax({
        method: 'GET',
        url: MONITORING_ROUTES.monitoringLoad,
        data: monitoringFilters(),
        successCallback: function (res) {
            const summary = res.data?.summary || {};
            const activeList = res.data?.active_list || [];
            const employeeSummary = res.data?.employee_summary || [];
            const history = res.data?.history || [];

            $('#issuedMonitoringActive').text(summary.active_issued ?? 0);
            $('#issuedMonitoringHolders').text(summary.active_holders ?? 0);
            $('#issuedMonitoringReturned').text(summary.returned_items ?? 0);
            $('#issuedMonitoringLost').text(summary.lost_items ?? 0);
            $('#issuedMonitoringHistory').text(summary.history_records ?? 0);

            const activeRows = activeList.map((row, index) => ([
                index + 1,
                monitoringEscape(row.employee_name || ''),
                `<div>${monitoringEscape(row.item_name || '')}</div><div class="text-muted small">${monitoringEscape(row.item_category || '')}</div>`,
                `<div class="text-center">${monitoringEscape(row.quantity || 0)}</div>`,
                `<div class="text-center fw-semibold">${monitoringEscape(row.active_quantity || 0)}</div>`,
                monitoringEscape(row.date_issued || ''),
                monitoringEscape(row.issued_by_name || ''),
                monitoringEscape(monitoringCondition(row.item_condition)),
                monitoringEscape(row.remarks || '-')
            ]));

            const employeeRows = employeeSummary.map((row, index) => ([
                index + 1,
                `${monitoringEscape(row.employee_name || '')}<div class="text-muted small">${monitoringEscape(row.employee_code || '')}</div>`,
                `<div class="text-center">${monitoringEscape(row.active_items || 0)}</div>`,
                `<div class="text-center">${monitoringEscape(row.returned_items || 0)}</div>`,
                `<div class="text-center">${monitoringEscape(row.lost_items || 0)}</div>`,
                `<div class="text-center">${monitoringEscape(row.damaged_items || 0)}</div>`,
                `<div class="text-center">${monitoringEscape(row.total_transactions || 0)}</div>`,
                monitoringEscape(row.latest_issue_date || '-')
            ]));

            const historyRows = history.map((row, index) => ([
                index + 1,
                monitoringEscape(row.employee_name || ''),
                `<div>${monitoringEscape(row.item_name || '')}</div><div class="text-muted small">${monitoringEscape(row.item_category || '')}</div>`,
                `<div class="text-center">${monitoringEscape(row.quantity || 0)}</div>`,
                `<div class="text-center">${monitoringEscape(row.returned_quantity || 0)}</div>`,
                `<div class="text-center">${monitoringEscape(row.lost_quantity || 0)}</div>`,
                `<div class="text-center">${monitoringEscape(row.damaged_quantity || 0)}</div>`,
                `<div class="text-center fw-semibold">${monitoringEscape(row.active_quantity || 0)}</div>`,
                monitoringEscape(row.date_issued || ''),
                monitoringEscape(row.issued_by_name || ''),
                monitoringEscape(monitoringCondition(row.item_condition)),
                monitoringEscape(row.remarks || '-'),
                `<div class="text-center">${monitoringStatusBadge(row.status)}</div>`,
                monitoringEscape(row.date_returned || '-'),
                monitoringEscape(row.returned_by_name || '-')
            ]));

            activeIssuedDT.clear().rows.add(activeRows).draw(false);
            employeeIssuedDT.clear().rows.add(employeeRows).draw(false);
            historyIssuedDT.clear().rows.add(historyRows).draw(false);
        },
        errorCallback: function (xhr) {
            activeIssuedDT.clear().draw(false);
            employeeIssuedDT.clear().draw(false);
            historyIssuedDT.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load issued items monitoring.', 'error');
        }
    });
}

function activeMonitoringTable() {
    const target = $('.issued-monitoring-tabs .nav-link.active').data('bsTarget');

    if (target === '#employee-summary-pane') {
        return employeeIssuedDT;
    }

    if (target === '#history-log-pane') {
        return historyIssuedDT;
    }

    return activeIssuedDT;
}

function bindMonitoringEvents() {
    $('#issuedMonitoringSearch').on('keyup', function () {
        activeMonitoringTable().search(this.value).draw();
    });

    $('#issuedMonitoringEmployeeFilter, #issuedMonitoringItemFilter, #issuedMonitoringDateFrom, #issuedMonitoringDateTo').on('change', function () {
        scheduleMonitoringLoad();
    });

    $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function () {
        const value = $('#issuedMonitoringSearch').val();
        activeIssuedDT.search('').draw();
        employeeIssuedDT.search('').draw();
        historyIssuedDT.search('').draw();

        const table = activeMonitoringTable();
        if (value) {
            table.search(value).draw();
        }
        table.columns.adjust().draw(false);
    });
}

$(document).ready(function () {
    initMonitoringTables();
    initMonitoringSelect2();
    bindMonitoringEvents();
    loadMonitoringEmployees();
    loadMonitoringItems();
    loadMonitoringPage();
});
