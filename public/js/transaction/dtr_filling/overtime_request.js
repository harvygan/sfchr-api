const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtOtrReq = null;
let dtOtrApproved = null;
let processModalInstance = null;

$(document).ready(function () {
    initTables();
    initModal();
    bindEvents();

    if (PERMISSIONS.view) {
        loadActiveOtrTab();
    }
});

function initTables() {
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    dtOtrReq = $('#otrTableReq').DataTable({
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
        columnDefs: [
            { targets: [7], orderable: false, searchable: false, className: 'text-end' }
        ],
        language: {
            emptyTable: 'No overtime requests ready for processing.'
        }
    });

    dtOtrApproved = $('#otrTableApproved').DataTable({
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
            emptyTable: 'No processed overtime requests found.'
        }
    });
}

function initModal() {
    processModalInstance = new bootstrap.Modal(document.getElementById('processModal'));
}

function bindEvents() {
    $('#otReqSearch').on('keyup', function () {
        getActiveOtrDT().search(this.value).draw();
    });

    $('#otrFrom, #otrTo').on('change', function () {
        loadActiveOtrTab();
    });

    $('#otReqTabs').on('shown.bs.tab', function () {
        const value = $('#otReqSearch').val();
        getActiveOtrDT().search(value).draw();
        loadActiveOtrTab();
    });

    $('#otrTableReq tbody').on('click', '.btn-process-otr', function () {
        if (!PERMISSIONS.process) {
            return;
        }

        openProcessModal($(this).data('id'));
    });

    $('#benefit_id').on('change', function () {
        const rate = $('#benefit_id option:selected').data('rate');
        if (rate !== undefined && rate !== null && rate !== '') {
            $('#rate_per_hour').val(rate);
        }
    });

    $('#processForm').on('submit', function (e) {
        e.preventDefault();
        submitProcessForm();
    });
}

function otrFilters() {
    return {
        from: $('#otrFrom').val(),
        to: $('#otrTo').val()
    };
}

function activeOtrKey() {
    const active = document.querySelector('#otReqTabs .nav-link.active');
    return active && active.id === 'tab-otr-approved' ? 'approved' : 'req';
}

function getActiveOtrDT() {
    return activeOtrKey() === 'approved' ? dtOtrApproved : dtOtrReq;
}

function loadActiveOtrTab() {
    if (activeOtrKey() === 'approved') {
        return loadOtrApproved();
    }

    return loadOtrReq();
}

function loadOtrReq() {
    if (!PERMISSIONS.view) {
        dtOtrReq.clear().draw(false);
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: otrFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.inclusive_hrs ?? ''),
                    escapeHtml(row.purpose ?? ''),
                    escapeHtml(row.target ?? ''),
                    renderReqAction(row)
                ];
            });

            dtOtrReq.clear().rows.add(rows).draw(false);
            dtOtrReq.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            dtOtrReq.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load overtime requests.', 'error');
        }
    });
}

function loadOtrApproved() {
    if (!PERMISSIONS.view) {
        dtOtrApproved.clear().draw(false);
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.approved,
        data: otrFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.inclusive_hrs ?? ''),
                    escapeHtml(row.purpose ?? ''),
                    escapeHtml(row.target ?? '')
                ];
            });

            dtOtrApproved.clear().rows.add(rows).draw(false);
            dtOtrApproved.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            dtOtrApproved.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load approved overtime requests.', 'error');
        }
    });
}

function openProcessModal(id) {
    requestAjax({
        method: 'GET',
        url: routeWithId(ROUTES.modal, id),
        data: null,
        successCallback: function (res) {
            const row = res?.data || {};

            $('#process_id').val(row.id || '');
            $('#process_employee_name').val(row.employee_name || '');
            $('#process_purpose').val(row.purpose || '');
            $('#process_date_from').val(row.date_from || '');
            $('#process_date_to').val(row.date_to || '');
            $('#process_am_in').val((row.am_in || '').slice(0, 5));
            $('#process_am_out').val((row.am_out || '').slice(0, 5));
            $('#process_pm_in').val((row.pm_in || '').slice(0, 5));
            $('#process_pm_out').val((row.pm_out || '').slice(0, 5));

            loadBenefits();
            processModalInstance.show();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load process record.', 'error');
        }
    });
}

function loadBenefits() {
    requestAjax({
        method: 'GET',
        url: ROUTES.benefits,
        data: null,
        successCallback: function (res) {
            const rows = Array.isArray(res?.data) ? res.data : [];
            const $benefit = $('#benefit_id');

            $benefit.empty().append('<option value="">Select benefit...</option>');

            rows.forEach(function (row) {
                $benefit.append(
                    `<option value="${escapeAttr(row.id)}" data-rate="${escapeAttr(row.ratebeni ?? '')}">${escapeHtml(row.name ?? '')}</option>`
                );
            });

            $('#rate_per_hour').val('');
        },
        errorCallback: function () {
            $('#benefit_id').empty().append('<option value="">Select benefit...</option>');
            $('#rate_per_hour').val('');
        }
    });
}

function submitProcessForm() {
    const id = $('#process_id').val();

    if (!id || !PERMISSIONS.process) {
        return;
    }

    requestAjax({
        method: 'POST',
        url: routeWithId(ROUTES.process, id),
        data: {
            _token: CSRF,
            benefit_id: $('#benefit_id').val(),
            rate_per_hour: $('#rate_per_hour').val(),
            date_from: $('#process_date_from').val(),
            date_to: $('#process_date_to').val(),
            am_in: $('#process_am_in').val(),
            am_out: $('#process_am_out').val(),
            pm_in: $('#process_pm_in').val(),
            pm_out: $('#process_pm_out').val()
        },
        successCallback: function (res) {
            if (res.status || res.success) {
                processModalInstance.hide();

                Swal.fire({
                    icon: 'success',
                    title: res.message || 'Processed successfully.',
                    timer: 1400,
                    showConfirmButton: false
                });

                loadOtrReq();
                loadOtrApproved();
                return;
            }

            Swal.fire('Error', res.message || 'Processing failed.', 'error');
        },
        errorCallback: function (xhr) {
            if (xhr.status === 422 && xhr.responseJSON?.errors) {
                const errors = xhr.responseJSON.errors;
                const firstKey = Object.keys(errors)[0];
                Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                return;
            }

            Swal.fire('Error', xhr?.responseJSON?.message || 'Processing failed.', 'error');
        }
    });
}

function renderReqAction(row) {
    if (!row.can_process || !PERMISSIONS.process) {
        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm btn-outline-secondary"
                        disabled>
                    <i class="bi bi-check2-circle"></i>
                </button>
            </div>
        `;
    }

    return `
        <div class="d-flex justify-content-end gap-1">
            <button type="button"
                    class="btn btn-sm btn-outline-success btn-process-otr"
                    data-id="${escapeAttr(row.id)}"
                    title="Process">
                <i class="bi bi-check2-square"></i> Process
            </button>
        </div>
    `;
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