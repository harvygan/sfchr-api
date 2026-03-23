const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let sobTable = null;
let sobPickTable = null;
let sobModalInstance = null;

$(document).ready(function () {
    initScheduleOfBenefitsPage();
});

function initScheduleOfBenefitsPage() {
    initSobTables();
    initSobSelect2();
    bindSobEvents();
    applySobPermissions();

    const modalElement = document.getElementById('sobModal');
    if (modalElement) {
        sobModalInstance = new bootstrap.Modal(modalElement);
    }

    if (PERMISSIONS.view) {
        loadScheduleBenefits();
    } else {
        renderScheduleBenefits([]);
        renderBenefitOptions([]);
    }
}

function initSobTables() {
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    sobTable = $('#sobTable').DataTable({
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
            emptyTable: 'No scheduled benefits found.'
        },
        columnDefs: [
            { targets: 0, className: 'text-center' },
            { targets: 2, orderable: false, searchable: false },
            { targets: 3, className: 'text-center', orderable: false, searchable: false },
            { targets: 4, className: 'text-center', orderable: false, searchable: false }
        ]
    });

    sobPickTable = $('#sobPickTable').DataTable({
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
            emptyTable: 'No available benefits found.'
        },
        columnDefs: [
            { targets: 0, className: 'text-center' },
            { targets: 3, className: 'text-center', orderable: false, searchable: false }
        ]
    });
}

function initSobSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#monthlyPeriod').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#sob_modal_period').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity,
        dropdownParent: $('#sobModal')
    });
}

function bindSobEvents() {
    $('#sobSearch').on('keyup', function () {
        if (sobTable) {
            sobTable.search(this.value).draw();
        }
    });

    $('#monthlyPeriod').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        loadScheduleBenefits();
    });

    $('#sob_modal_period').on('change', function () {
        if (!PERMISSIONS.create && !PERMISSIONS.update) {
            return;
        }
        loadBenefitOptions();
    });

    $('#btnAddSob').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }
        openSobModal();
    });

    $('#sobTable tbody').on('change', '.rate-select', function () {
        if (!PERMISSIONS.update) {
            return;
        }

        const schedId = $(this).data('id');
        const rate = $(this).val();
        saveBenefitRate(schedId, rate);
    });

    $(document).on('click', '.btn-select-benefit', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        const benefitId = $(this).data('id');
        selectBenefit(benefitId);
    });

    $(document).on('click', '.btn-delete-sob', function () {
        if (!PERMISSIONS.delete) {
            return;
        }

        const id = $(this).data('id');
        deleteScheduleBenefit(id);
    });
}

function applySobPermissions() {
    if (!PERMISSIONS.create) {
        $('#btnAddSob').hide();
    }

    if (!PERMISSIONS.view) {
        $('#sobSearch').prop('disabled', true);
        $('#monthlyPeriod').prop('disabled', true).trigger('change.select2');
    }

    if (!PERMISSIONS.create && !PERMISSIONS.update) {
        $('#sob_modal_period').prop('disabled', true).trigger('change.select2');
    }
}

function getPeriod() {
    return $('#monthlyPeriod').val();
}

function getModalPeriod() {
    return $('#sob_modal_period').val();
}

function periodLabel(period) {
    if (String(period) === '1') return '15th of the Month';
    if (String(period) === '2') return '30th of the Month';
    if (String(period) === '3') return '15th and 30th of the Month';
    return '-';
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function requestSobAjax(options) {
    if (typeof ajaxRequest === 'function') {
        ajaxRequest(options);
        return;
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

function loadScheduleBenefits() {
    requestSobAjax({
        method: 'GET',
        url: ROUTES.load,
        data: {
            period: getPeriod()
        },
        successCallback: function (res) {
            const list = Array.isArray(res?.data) ? res.data : (res?.data?.list || []);
            renderScheduleBenefits(list);
        },
        errorCallback: function (xhr) {
            renderScheduleBenefits([]);
            Swal.fire(
                'Error',
                xhr?.responseJSON?.message || 'Unable to load schedule of benefits.',
                'error'
            );
        }
    });
}

function renderScheduleBenefits(rows) {
    const list = Array.isArray(rows) ? rows : [];
    sobTable.clear();

    list.forEach(function (row, index) {
        const schedId = row.id ?? '';
        const benefitName = row.name ?? '';
        const rateVal = String(row.rate ?? '100');
        const schedType = row.schedtype ?? '';

        const rateSelect = `
            <select class="form-select form-select-sm rate-select" data-id="${schedId}" ${PERMISSIONS.update ? '' : 'disabled'}>
                <option value="50" ${rateVal === '50' ? 'selected' : ''}>50%</option>
                <option value="100" ${rateVal === '100' ? 'selected' : ''}>100%</option>
            </select>
        `;

        const scheduleType = `
            <span class="schedule-pill">${escapeHtml(periodLabel(schedType))}</span>
        `;

        const action = PERMISSIONS.delete
            ? `
                <div class="d-flex justify-content-end">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-danger action-btn btn-delete-sob"
                        data-id="${schedId}"
                        title="Delete">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            `
            : '<span class="text-muted small">No Access</span>';

        sobTable.row.add([
            index + 1,
            escapeHtml(benefitName),
            rateSelect,
            scheduleType,
            action
        ]);
    });

    sobTable.draw(false);
    sobTable.columns.adjust().draw(false);
}

function openSobModal() {
    $('#sob_modal_period').val(getPeriod()).trigger('change');
    if (sobModalInstance) {
        sobModalInstance.show();
    } else {
        $('#sobModal').modal('show');
    }
    loadBenefitOptions();
}

function loadBenefitOptions() {
    requestSobAjax({
        method: 'GET',
        url: ROUTES.options,
        data: {
            period: getModalPeriod()
        },
        successCallback: function (res) {
            const rows = res?.data?.benefits || [];
            renderBenefitOptions(rows);
        },
        errorCallback: function (xhr) {
            renderBenefitOptions([]);
            Swal.fire(
                'Error',
                xhr?.responseJSON?.message || 'Unable to load available benefits.',
                'error'
            );
        }
    });
}

function renderBenefitOptions(rows) {
    const list = Array.isArray(rows) ? rows : [];
    sobPickTable.clear();

    list.forEach(function (row, index) {
        const id = row.id ?? '';
        const code = row.code ?? '';
        const benefitName = row.name ?? '';

        const action = PERMISSIONS.create
            ? `
                <button
                    type="button"
                    class="btn btn-sm btn-primary pick-btn btn-select-benefit"
                    data-id="${id}">
                    <i class="bi bi-check2"></i> Select
                </button>
            `
            : '<span class="text-muted small">No Access</span>';

        sobPickTable.row.add([
            index + 1,
            escapeHtml(code),
            escapeHtml(benefitName),
            action
        ]);
    });

    sobPickTable.draw(false);
    sobPickTable.columns.adjust().draw(false);
}

function selectBenefit(benefitId) {
    requestSobAjax({
        method: 'POST',
        url: ROUTES.add,
        data: {
            _token: CSRF,
            period: getModalPeriod(),
            benefit_id: benefitId
        },
        successCallback: function (res) {
            if (res?.status) {
                Swal.fire({
                    icon: 'success',
                    title: 'Added!',
                    text: res.message || 'Benefit has been added to schedule.',
                    timer: 1200,
                    showConfirmButton: false
                });

                loadBenefitOptions();
                loadScheduleBenefits();
                return;
            }

            Swal.fire('Error', res?.message || 'Failed to add benefit.', 'error');
        },
        errorCallback: function (xhr) {
            Swal.fire(
                'Error',
                xhr?.responseJSON?.message || 'Failed to add benefit.',
                'error'
            );
        }
    });
}

function saveBenefitRate(schedId, rate) {
    requestSobAjax({
        method: 'POST',
        url: ROUTES.saveRate,
        data: {
            _token: CSRF,
            id: schedId,
            rate: rate
        },
        successCallback: function (res) {
            if (!res?.status) {
                Swal.fire('Error', res?.message || 'Failed to save rate.', 'error');
                loadScheduleBenefits();
            }
        },
        errorCallback: function () {
            Swal.fire('Error', 'Failed to save rate.', 'error');
            loadScheduleBenefits();
        }
    });
}

function deleteScheduleBenefit(id) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete this benefit?',
        text: 'This will remove it from the selected schedule.',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        requestSobAjax({
            method: 'DELETE',
            url: String(ROUTES.delete || '').replace('__ID__', id),
            data: {
                _token: CSRF
            },
            successCallback: function (res) {
                if (res?.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        timer: 1000,
                        showConfirmButton: false
                    });
                    loadScheduleBenefits();
                    loadBenefitOptions();
                    return;
                }

                Swal.fire('Error', res?.message || 'Delete failed.', 'error');
            },
            errorCallback: function () {
                Swal.fire('Error', 'Delete failed.', 'error');
            }
        });
    });
}
