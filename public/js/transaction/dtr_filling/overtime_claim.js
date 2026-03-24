const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtOtPending = null;
let dtOtApproved = null;
let dtOtDisapproved = null;

$(document).ready(function () {
    initTables();
    bindEvents();

    if (PERMISSIONS.view) {
        loadActiveOtTab();
    }
});

function initTables() {
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    dtOtPending = $('#otPendingTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        pageLength: 10,
        language: {
            emptyTable: 'No overtime claim request found.'
        }
    });

    dtOtApproved = $('#otApprovedTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        pageLength: 10,
        language: {
            emptyTable: 'No approved overtime claims found.'
        }
    });

    dtOtDisapproved = $('#otDisapprovedTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        pageLength: 10,
        language: {
            emptyTable: 'No disapproved overtime claims yet.'
        }
    });
}

function bindEvents() {
    $('#otClaimSearch').on('keyup', function () {
        getActiveOtDT().search(this.value).draw();
    });

    $('#otFrom, #otTo').on('change', function () {
        loadActiveOtTab();
    });

    $('#otClaimTabs').on('shown.bs.tab', function () {
        const value = $('#otClaimSearch').val();
        getActiveOtDT().search(value).draw();
        loadActiveOtTab();
    });
}

function getOtFilters() {
    return {
        from: $('#otFrom').val(),
        to: $('#otTo').val()
    };
}

function getActiveOtKey() {
    const active = document.querySelector('#otClaimTabs .nav-link.active');

    if (!active) {
        return 'pending';
    }

    if (active.id === 'tab-ot-approved') {
        return 'approved';
    }

    if (active.id === 'tab-ot-disapproved') {
        return 'disapproved';
    }

    return 'pending';
}

function getActiveOtDT() {
    const key = getActiveOtKey();

    if (key === 'approved') {
        return dtOtApproved;
    }

    if (key === 'disapproved') {
        return dtOtDisapproved;
    }

    return dtOtPending;
}

function loadActiveOtTab() {
    const key = getActiveOtKey();

    if (key === 'approved') {
        return loadOtApproved();
    }

    if (key === 'disapproved') {
        return loadOtDisapproved();
    }

    return loadOtPending();
}

function loadOtPending() {
    if (!PERMISSIONS.view) {
        dtOtPending.clear().draw(false);
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? row.emp_name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.inclusive_hrs ?? ''),
                    escapeHtml(row.accomplishment ?? '')
                ];
            });

            dtOtPending.clear().rows.add(rows).draw(false);
            dtOtPending.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            dtOtPending.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load overtime claim list.', 'error');
        }
    });
}

function loadOtApproved() {
    if (!PERMISSIONS.view) {
        dtOtApproved.clear().draw(false);
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.approved,
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? row.emp_name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.accomplishment ?? '')
                ];
            });

            dtOtApproved.clear().rows.add(rows).draw(false);
            dtOtApproved.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            dtOtApproved.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load approved overtime claims.', 'error');
        }
    });
}

function loadOtDisapproved() {
    if (!PERMISSIONS.view) {
        dtOtDisapproved.clear().draw(false);
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.disapproved,
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? row.emp_name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.purpose ?? ''),
                    escapeHtml(row.target ?? '')
                ];
            });

            dtOtDisapproved.clear().rows.add(rows).draw(false);
            dtOtDisapproved.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            dtOtDisapproved.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load dis-approved overtime claims.', 'error');
        }
    });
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