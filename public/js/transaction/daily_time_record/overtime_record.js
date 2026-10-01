const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let otTable;
let otPostTable;
let otPostModal;
let otPostState = {
    dtrid: '',
    employeeName: '',
    payload: null
};

$(document).ready(function () {
    initOtModal();
    initOtTables();
    initOtSelect2();
    bindOtEvents();
    applyOtPermissionUI();

    if (PERMISSIONS.view) {
        loadBenefitTypes();
        loadOtRecord();
    }
});

function initOtModal() {
    const modalEl = document.getElementById('otPostModal');
    if (modalEl) {
        otPostModal = new bootstrap.Modal(modalEl);
    }
}

function initOtTables() {
    const tableDom = "<'dt-scroll'tr>";
    const modalDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    otTable = $('#otTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: tableDom,
        pageLength: 10,
        language: {
            emptyTable: 'No overtime records found.'
        },
        columnDefs: [
            { targets: [3], className: 'ot-num' }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(otTable);

    otPostTable = $('#otPostTable').DataTable({
        deferRender: true,
        processing: false,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: modalDom,
        pageLength: 25,
        language: {
            emptyTable: 'No overtime rows found.'
        }
    });
}

function initOtSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#otBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
    $('#otDepartment').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
    $('#otMonth').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#otYear').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#otCutoff').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#otPostMonth').select2({ ...s2Base, dropdownParent: $('#otPostModal'), minimumResultsForSearch: Infinity });
    $('#otPostYear').select2({ ...s2Base, dropdownParent: $('#otPostModal'), minimumResultsForSearch: Infinity });
    $('#otPostCutoff').select2({ ...s2Base, dropdownParent: $('#otPostModal'), minimumResultsForSearch: Infinity });
    $('#otBenefitType').select2({ ...s2Base, dropdownParent: $('#otPostModal'), placeholder: 'Select Benefit Type', allowClear: true });
}

function bindOtEvents() {
    $('#otSearch').on('keyup', function () {
        otTable.search(this.value).draw();
    });

    $('#otBranch, #otDepartment, #otMonth, #otYear, #otCutoff').on('change', function () {
        loadOtRecord();
    });

    $('#btnSubmitOtPost').on('click', function () {
        submitOtPost();
    });

    $(document).on('click', '.btn-open-ot-post', function () {
        if (!PERMISSIONS.post) {
            return;
        }

        const dtrid = $(this).data('dtrid') || '';
        const name = $(this).data('name') || '';
        openOtPostModal(dtrid, name);
    });

    $(document).on('input', '.ot-hours-input', function () {
        const index = Number($(this).data('index'));
        updateOtRow(index, $(this).val());
    });
}

function applyOtPermissionUI() {
    if (!PERMISSIONS.post) {
        $('#btnSubmitOtPost').prop('disabled', true);
    }
}

function getOtFilters() {
    return {
        branch: $('#otBranch').val() || '',
        department: $('#otDepartment').val() || '',
        month: $('#otMonth').val() || '',
        year: $('#otYear').val() || '',
        cutoff: $('#otCutoff').val() || ''
    };
}

function loadBenefitTypes() {
    requestAjax({
        method: 'GET',
        url: ROUTES.benefits,
        data: null,
        successCallback: function (res) {
            const items = res.data || [];
            let html = '<option value="">Select Benefit Type</option>';

            items.forEach(function (item) {
                html += `<option value="${escapeHtml(item.value)}">${escapeHtml(item.text)}</option>`;
            });

            $('#otBenefitType').html(html).trigger('change');
        },
        errorCallback: function () {
            $('#otBenefitType').html('<option value="">Select Benefit Type</option>').trigger('change');
        }
    });
}

function loadOtRecord() {
    if (!PERMISSIONS.view) {
        otTable.clear().draw(false);
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];

            const rows = list.map(function (r, idx) {
                const totalMinutes = Number(r.total_ot_minutes || 0);
                const canOpen = PERMISSIONS.post && totalMinutes > 0;

                const otHtml = canOpen
                    ? `<button type="button" class="btn btn-link p-0 border-0 bg-transparent text-decoration-none btn-open-ot-post" data-dtrid="${escapeAttr(r.dtrid ?? '')}" data-name="${escapeAttr(r.name ?? '')}"><span class="click-pill">${escapeHtml(r.no_ot ?? '0')}</span></button>`
                    : `<span class="click-pill disabled">${escapeHtml(r.no_ot ?? '0')}</span>`;

                return [
                    idx + 1,
                    escapeHtml(r.employee_id ?? ''),
                    escapeHtml(r.name ?? ''),
                    otHtml
                ];
            });

            otTable.clear().rows.add(rows).draw(false);
            otTable.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            otTable.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load overtime record.', 'error');
        }
    });
}

function openOtPostModal(dtrid, name) {
    if (!PERMISSIONS.post) {
        return;
    }

    const filters = getOtFilters();

    otPostState = {
        dtrid: dtrid,
        employeeName: name,
        payload: null
    };

    $('#otPostEmployeeName').text(name);
    $('#otPostMonth').val(filters.month).trigger('change');
    $('#otPostYear').val(filters.year).trigger('change');
    $('#otPostCutoff').val(filters.cutoff).trigger('change');

    clearOtPostModal();

    if (otPostModal) {
        otPostModal.show();
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.postForm,
        data: Object.assign({ dtrid: dtrid }, filters),
        successCallback: function (res) {
            otPostState.payload = res.data || {};
            fillOtPostModal(otPostState.payload);
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load OT post form.', 'error');
        }
    });
}

function fillOtPostModal(data) {
    const rows = data.rows || [];

    const tableRows = rows.map(function (r, idx) {
        return [
            r.no ?? (idx + 1),
            escapeHtml(r.date ?? ''),
            `<input type="number" min="0" step="0.01" class="form-control form-control-sm ot-hours-input" data-index="${idx}" value="${escapeAttr(r.hours ?? 0)}">`,
            escapeHtml(r.rate_percent_text ?? '130.00'),
            escapeHtml(r.rate_per_hour_text ?? '0.00'),
            escapeHtml(r.total_text ?? '0.00')
        ];
    });

    otPostTable.clear().rows.add(tableRows).draw(false);
    $('#otPostGrandTotal').text(data.grand_total_text ?? '0.00');
    $('#otPostSummaryAmount').text(data.grand_total_text ?? '0.00');
}

function clearOtPostModal() {
    otPostTable.clear().draw(false);
    $('#otPostGrandTotal').text('0.00');
    $('#otPostSummaryAmount').text('0.00');
    $('#otBenefitType').val('').trigger('change');
}

function updateOtRow(index, hoursValue) {
    if (!otPostState.payload || !Array.isArray(otPostState.payload.rows) || !otPostState.payload.rows[index]) {
        return;
    }

    const row = otPostState.payload.rows[index];
    const hours = parseFloat(hoursValue || 0) || 0;
    const ratePerHour = parseFloat(row.rate_per_hour || 0) || 0;
    const ratePercent = parseFloat(row.rate_percent || 0) || 0;

    row.hours = hours;
    row.total = hours * ratePerHour * (ratePercent / 100);
    row.total_text = formatMoney(row.total);

    otPostState.payload.rows[index] = row;
    otPostState.payload.grand_total = otPostState.payload.rows.reduce(function (sum, item) {
        return sum + (parseFloat(item.total || 0) || 0);
    }, 0);
    otPostState.payload.grand_total_text = formatMoney(otPostState.payload.grand_total);

    fillOtPostModal(otPostState.payload);
  }

function submitOtPost() {
    if (!PERMISSIONS.post) {
        return;
    }

    const filters = getOtFilters();

    requestAjax({
        method: 'POST',
        url: ROUTES.postSave,
        data: {
            _token: CSRF,
            dtrid: otPostState.dtrid,
            month: filters.month,
            year: filters.year,
            cutoff: filters.cutoff,
            post_month: $('#otPostMonth').val(),
            post_year: $('#otPostYear').val(),
            post_cutoff: $('#otPostCutoff').val(),
            benefit_id: $('#otBenefitType').val(),
            rows: JSON.stringify(otPostState.payload?.rows || [])
        },
        successCallback: function (res) {
            if (res.status) {
                Swal.fire({
                    icon: 'success',
                    title: 'Posted!',
                    text: res.message || 'Overtime posted successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });
                otPostModal.hide();
                loadOtRecord();
            } else {
                Swal.fire('Error', res.message || 'Overtime post failed.', 'error');
            }
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Overtime post failed.', 'error');
        }
    });
}

function requestAjax(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url,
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

function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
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
