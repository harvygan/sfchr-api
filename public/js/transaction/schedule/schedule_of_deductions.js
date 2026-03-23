const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

const DT_DOM =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

let sodTable = null;
let sodPickTable = null;

$(document).ready(function () {
    initTables();
    initControls();
    applyPermissionUI();
    initSelect2Filters();

    if (PERMISSIONS.view) {
        loadScheduleDeductions();
    } else {
        sodTable.clear().draw();
    }
});

function initTables() {
    sodTable = $('#sodTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: DT_DOM,
        pageLength: 10,
        language: {
            emptyTable: 'No scheduled deductions found for the selected period.'
        },
        columnDefs: [
            { targets: [2, 3, 4, 5], orderable: false, searchable: false }
        ]
    });

    sodPickTable = $('#sodPickTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: DT_DOM,
        pageLength: 10,
        language: {
            emptyTable: 'No available deductions for the selected schedule type.'
        },
        columnDefs: [
            { targets: [3], orderable: false, searchable: false, className: 'text-end' }
        ]
    });
}

function initControls() {
    $('#sodSearch').on('keyup', function () {
        sodTable.search(this.value).draw();
    });

    $('#monthlyPeriod').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        loadScheduleDeductions();
    });

    $('#sod_modal_period').on('change', function () {
        if (!PERMISSIONS.add) {
            return;
        }
        loadDeductionOptions();
    });

    $('#btnSodAdd').on('click', function () {
        openSodModal();
    });

    $('#sodTable tbody').on('change', '.eme-select, .emr-select', function () {
        if (!PERMISSIONS.update) {
            return;
        }

        const schedId = $(this).data('id');
        saveDeductionRate(schedId);
    });

    $('#sodModal').on('shown.bs.modal', function () {
        sodPickTable.columns.adjust().draw(false);
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.add) {
        $('#btnSodAdd').addClass('d-none');
    }

    if (!PERMISSIONS.view) {
        $('#monthlyPeriod').prop('disabled', true);
        $('#sodSearch').prop('disabled', true);
    }
}

function initSelect2Filters() {
    if (!$.fn.select2) {
        return;
    }

    const baseConfig = {
        width: 'resolve',
        dropdownAutoWidth: false,
        minimumResultsForSearch: Infinity
    };

    $('#monthlyPeriod').select2(baseConfig);

    $('#sod_modal_period').select2({
        ...baseConfig,
        dropdownParent: $('#sodModal')
    });
}

function getPeriod() {
    return $('#monthlyPeriod').val();
}

function getModalPeriod() {
    return $('#sod_modal_period').val();
}

function periodLabel(period) {
    switch (String(period)) {
        case '1':
            return '15th of the Month';
        case '2':
            return '30th of the Month';
        case '3':
            return '15th and 30th of the Month';
        default:
            return '-';
    }
}

function loadScheduleDeductions() {
    if (!PERMISSIONS.view) {
        return;
    }

    request({
        method: 'GET',
        url: ROUTES.load,
        data: { period: getPeriod() },
        success: function (res) {
            const list = Array.isArray(res?.data?.list) ? res.data.list : [];

            const rows = list.map(function (row, index) {
                const schedId = row.id ?? '';
                const name = row.name ?? '';
                const schedType = row.schedtype ?? getPeriod();
                const emeVal = String(row.eme ?? '0');
                const emrVal = String(row.emr ?? '0');

                const emeSelect = buildRateSelect('eme-select', schedId, emeVal, !PERMISSIONS.update);
                const emrSelect = buildRateSelect('emr-select', schedId, emrVal, !PERMISSIONS.update);

                const scheduleBadge = `
                    <span class="badge rounded-pill text-bg-light border text-dark fw-semibold px-3 py-2">
                        ${escapeHtml(periodLabel(schedType))}
                    </span>
                `;

                return [
                    index + 1,
                    escapeHtml(name),
                    `<div class="text-center">${emeSelect}</div>`,
                    `<div class="text-center">${emrSelect}</div>`,
                    `<div class="text-center">${scheduleBadge}</div>`,
                    buildActionButtons(schedId)
                ];
            });

            sodTable.clear().rows.add(rows).draw(false);
            initContributionSelect2();
        },
        error: function () {
            sodTable.clear().draw();
            showError('Unable to load schedule of deductions.');
        }
    });
}

function buildRateSelect(typeClass, schedId, selectedValue, disabled) {
    const disabledAttr = disabled ? 'disabled' : '';

    return `
        <select class="form-select form-select-sm contri-select ${typeClass}" data-id="${schedId}" ${disabledAttr}>
            <option value="0" ${selectedValue === '0' ? 'selected' : ''}>0%</option>
            <option value="50" ${selectedValue === '50' ? 'selected' : ''}>50%</option>
            <option value="100" ${selectedValue === '100' ? 'selected' : ''}>100%</option>
        </select>
    `;
}

function buildActionButtons(schedId) {
    if (!PERMISSIONS.delete) {
        return `<div class="text-end text-muted small">No Access</div>`;
    }

    return `
        <div class="d-flex justify-content-end">
            <button type="button"
                    class="btn btn-sm btn-outline-danger action-btn"
                    title="Delete"
                    onclick="deleteScheduleDeduction('${schedId}')">
                <i class="fas fa-trash"></i>
            </button>
        </div>
    `;
}

function initContributionSelect2() {
    if (!$.fn.select2) {
        return;
    }

    $('#sodTable .contri-select').each(function () {
        const $select = $(this);

        if ($select.hasClass('select2-hidden-accessible')) {
            $select.select2('destroy');
        }

        $select.select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    });
}

function openSodModal() {
    if (!PERMISSIONS.add) {
        return;
    }

    $('#sod_modal_period').val(getPeriod()).trigger('change');

    const modalEl = document.getElementById('sodModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    loadDeductionOptions();
}

function loadDeductionOptions() {
    if (!PERMISSIONS.add) {
        return;
    }

    request({
        method: 'GET',
        url: ROUTES.options,
        data: { period: getModalPeriod() },
        success: function (res) {
            const opts = Array.isArray(res?.data?.list)
                ? res.data.list
                : (Array.isArray(res?.data?.deductions) ? res.data.deductions : []);

            const rows = opts.map(function (item, index) {
                const id = item.id ?? '';
                const code = item.code ?? '';
                const name = item.name ?? '';

                const button = `
                    <button type="button"
                            class="btn btn-success btn-sm pick-btn"
                            onclick="selectDeduction('${id}')">
                        <i class="bi bi-check2"></i> Select
                    </button>
                `;

                return [
                    index + 1,
                    escapeHtml(code),
                    escapeHtml(name),
                    `<div class="text-end">${button}</div>`
                ];
            });

            sodPickTable.clear().rows.add(rows).draw(false);
            sodPickTable.columns.adjust().draw(false);
        },
        error: function () {
            sodPickTable.clear().draw();
            showError('Unable to load available deductions.');
        }
    });
}

function selectDeduction(deductionId) {
    if (!PERMISSIONS.add) {
        return;
    }

    request({
        method: 'POST',
        url: ROUTES.add,
        data: {
            _token: CSRF,
            period: getModalPeriod(),
            deduction_id: deductionId
        },
        success: function (res) {
            if (res?.status) {
                Swal.fire({
                    icon: 'success',
                    title: 'Added!',
                    text: res.message || 'Deduction has been added to schedule.',
                    timer: 1200,
                    showConfirmButton: false
                });

                loadDeductionOptions();
                loadScheduleDeductions();
                return;
            }

            showError(res?.message || 'Failed to add deduction.');
        },
        error: function (xhr) {
            showError(xhr?.responseJSON?.message || 'Failed to add deduction.');
        }
    });
}

function saveDeductionRate(schedId) {
    if (!PERMISSIONS.update) {
        return;
    }

    const $eme = $(`.eme-select[data-id="${schedId}"]`);
    const $emr = $(`.emr-select[data-id="${schedId}"]`);

    request({
        method: 'POST',
        url: ROUTES.saveRate,
        data: {
            _token: CSRF,
            id: schedId,
            period: getPeriod(),
            eme: $eme.val(),
            emr: $emr.val()
        },
        success: function (res) {
            if (!res?.status) {
                showError(res?.message || 'Failed to save rate.');
                loadScheduleDeductions();
            }
        },
        error: function () {
            showError('Failed to save rate.');
            loadScheduleDeductions();
        }
    });
}

function deleteScheduleDeduction(id) {
    if (!PERMISSIONS.delete) {
        return;
    }

    Swal.fire({
        icon: 'warning',
        title: 'Delete this deduction?',
        text: 'This will remove it from the selected schedule.',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        request({
            method: 'DELETE',
            url: String(ROUTES.delete).replace(':id', id),
            data: { _token: CSRF },
            success: function (res) {
                if (res?.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        timer: 1000,
                        showConfirmButton: false
                    });

                    loadScheduleDeductions();
                    loadDeductionOptions();
                    return;
                }

                showError(res?.message || 'Delete failed.');
            },
            error: function () {
                showError('Delete failed.');
            }
        });
    });
}

function request(options) {
    if (typeof window.ajaxRequest === 'function') {
        return window.ajaxRequest({
            method: options.method,
            url: options.url,
            data: options.data || {},
            successCallback: options.success,
            errorCallback: options.error
        });
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
        success: options.success,
        error: options.error
    });
}

function showError(message) {
    Swal.fire('Error', message, 'error');
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
