const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

let holidayDT = null;
let hTimer = null;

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

function handleValidationError(xhr, fallbackMessage) {
    if (xhr?.status === 422) {
        let msg = '';
        Object.values(xhr.responseJSON?.errors || {}).forEach(function (arr) {
            msg += (arr?.[0] || '') + '<br>';
        });
        Swal.fire('Validation Error', msg || fallbackMessage, 'error');
        return;
    }

    Swal.fire('Error', xhr?.responseJSON?.message ?? fallbackMessage, 'error');
}

function initDataTable() {
    holidayDT = $('#holidayTable').DataTable({
        deferRender: true,
        processing: false,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        pageLength: 25,
        language: {
            emptyTable: 'No holiday records found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: [10], className: 'text-center', orderable: false, searchable: false },
            { targets: [11, 12, 13, 14, 15, 16, 17], visible: false, searchable: false }
        ]
    });
}

function initSelect2() {
    if (!$.fn.select2) return;

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if (!$('#hYear').hasClass('select2-hidden-accessible')) {
        $('#hYear').select2({
            ...s2Base,
            placeholder: 'All',
            allowClear: true
        });
    }

    if (!$('#h_type').hasClass('select2-hidden-accessible')) {
        $('#h_type').select2({
            ...s2Base,
            placeholder: '-- Select Type --',
            dropdownParent: $('#holidayModal')
        });
    }

    if (!$('#h_branch').hasClass('select2-hidden-accessible')) {
        $('#h_branch').select2({
            ...s2Base,
            placeholder: 'All',
            dropdownParent: $('#holidayModal')
        });
    }

    $('#h_holiday_type, #h_pay_mode, #h_is_paid').each(function () {
        if (!$(this).hasClass('select2-hidden-accessible')) {
            $(this).select2({
                ...s2Base,
                minimumResultsForSearch: Infinity,
                dropdownParent: $('#holidayModal')
            });
        }
    });
}

function holidayAutoLoad() {
    clearTimeout(hTimer);
    hTimer = setTimeout(function () {
        loadHoliday();
    }, 150);
}

function buildActions(id) {
    const buttons = [];

    if (PERMISSIONS.edit) {
        buttons.push(`
            <button
                type="button"
                class="btn btn-sm btn-outline-success btn-edit-holiday"
                data-id="${id}">
                <i class="fas fa-edit"></i>
            </button>
        `);
    }

    if (PERMISSIONS.delete) {
        buttons.push(`
            <button
                type="button"
                class="btn btn-sm btn-outline-danger btn-delete-holiday"
                data-id="${id}">
                <i class="fas fa-trash"></i>
            </button>
        `);
    }

    if (!buttons.length) {
        return '<span class="text-muted small">No Access</span>';
    }

    return `<div class="d-flex justify-content-center gap-1">${buttons.join('')}</div>`;
}

function loadHoliday() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.load,
        data: {
            year: $('#hYear').val()
        },
        successCallback: function (res) {
            const list = res.data || [];

            const rows = list.map((r, idx) => {
                const holidayType = String(r.type) === '0' ? 'National' : 'Local';

                return [
                    idx + 1,
                    holidayType,
                    escapeHtml(r.description ?? ''),
                    escapeHtml(r.branch ?? ''),
                    escapeHtml(r.date ?? ''),
                    escapeHtml(String(r.holiday_type || '').replaceAll('_', ' ') || '-'),
                    escapeHtml(String(r.pay_mode || '').replaceAll('_', ' ') || '-'),
                    escapeHtml(r.pay_percentage ?? '-'),
                    escapeHtml(r.ot_percentage ?? '-'),
                    escapeHtml(r.rest_day_percentage ?? '-'),
                    buildActions(r.id ?? ''),
                    r.id ?? '',
                    r.branchis ?? 0,
                    r.type ?? '',
                    r.raw_date ?? '',
                    r.holiday_type ?? '',
                    r.pay_mode ?? '',
                    r.is_paid ? '1' : '0'
                ];
            });

            holidayDT.clear().rows.add(rows).draw(false);
            holidayDT.columns.adjust().draw(false);
        },
        errorCallback: function () {
            holidayDT.clear().draw(false);
            Swal.fire('Error', 'Unable to load holidays.', 'error');
        }
    });
}

function resetHolidayModal() {
    $('#holidayForm')[0].reset();
    $('#h_id').val('');

    if ($.fn.select2) {
        $('#h_type').val('').trigger('change.select2');
        $('#h_branch').val('0').trigger('change.select2');
        $('#h_holiday_type').val('').trigger('change.select2');
        $('#h_pay_mode').val('').trigger('change.select2');
        $('#h_is_paid').val('1').trigger('change.select2');
    } else {
        $('#h_type').val('');
        $('#h_branch').val('0');
        $('#h_holiday_type').val('');
        $('#h_pay_mode').val('');
        $('#h_is_paid').val('1');
    }

}

function loadBranchesForHolidayModal(callback = null) {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.branchList,
        successCallback: function (res) {
            const select = $('#h_branch');
            select.find('option:not([value="0"])').remove();

            (res.data || []).forEach(function (b) {
                select.append(`<option value="${b.id}">${escapeHtml(b.name)}</option>`);
            });

            if ($.fn.select2) {
                select.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        },
        errorCallback: function () {
            Swal.fire('Error', 'Failed to load branches.', 'error');
        }
    });
}

function openHolidayModal(isEdit = false) {
    if (!PERMISSIONS.create && !isEdit) return;
    if (!PERMISSIONS.edit && isEdit) return;

    resetHolidayModal();

    $('#holidayModalTitle').text(isEdit ? 'Edit Holiday' : 'Add Holiday');
    $('#holidaySaveBtn')
        .html(
            isEdit
                ? '<i class="bi bi-save me-1"></i> Update Holiday'
                : '<i class="bi bi-save me-1"></i> Save Holiday'
        )
        .off('click')
        .on('click', isEdit ? updateHoliday : saveHoliday);

    loadBranchesForHolidayModal(function () {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('holidayModal')).show();
    });
}

function saveHoliday() {
    if (!PERMISSIONS.create) return;

    const payload = {
        _token: CSRF,
        description: $('#h_desc').val(),
        type: $('#h_type').val(),
        branch: $('#h_branch').val(),
        holiday_date: $('#h_date').val()
        , holiday_type: $('#h_holiday_type').val()
        , pay_mode: $('#h_pay_mode').val()
        , pay_percentage: $('#h_pay_percentage').val()
        , ot_percentage: $('#h_ot_percentage').val()
        , rest_day_percentage: $('#h_rest_day_percentage').val()
        , is_paid: $('#h_is_paid').val()
    };

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.add,
        data: payload,
        successCallback: function (res) {
            Swal.fire('Added', res.message ?? 'Holiday added.', 'success');
            bootstrap.Modal.getInstance(document.getElementById('holidayModal'))?.hide();
            loadHoliday();
        },
        errorCallback: function (xhr) {
            handleValidationError(xhr, 'Failed to add holiday.');
        }
    });
}

function editHoliday(id) {
    if (!PERMISSIONS.edit) return;

    const btn = $(`#holidayTable .btn-edit-holiday[data-id="${id}"]`).first();
    const rowData = holidayDT.row(btn.closest('tr')).data();

    if (!id) {
        Swal.fire('Error', 'No holiday selected to update.', 'error');
        return;
    }

    if (!rowData) {
        Swal.fire('Error', 'Holiday row not found.', 'error');
        return;
    }

    const description = rowData[2];
    const branchId = rowData[12];
    const type = rowData[13];
    const rawDate = rowData[14];
    const holidayType = rowData[15];
    const payMode = rowData[16];
    const isPaid = rowData[17];

    resetHolidayModal();

    loadBranchesForHolidayModal(function () {
        $('#h_id').val(id);
        $('#h_desc').val($('<div>').html(description).text());
        $('#h_date').val(rawDate);
        $('#h_pay_percentage').val(rowData[7] === '-' ? '' : rowData[7]);
        $('#h_ot_percentage').val(rowData[8] === '-' ? '' : rowData[8]);
        $('#h_rest_day_percentage').val(rowData[9] === '-' ? '' : rowData[9]);

        if ($.fn.select2) {
            $('#h_type').val(String(type)).trigger('change.select2');
            $('#h_branch').val(String(branchId)).trigger('change.select2');
            $('#h_holiday_type').val(String(holidayType)).trigger('change.select2');
            $('#h_pay_mode').val(String(payMode)).trigger('change.select2');
            $('#h_is_paid').val(String(isPaid)).trigger('change.select2');
        } else {
            $('#h_type').val(String(type));
            $('#h_branch').val(String(branchId));
            $('#h_holiday_type').val(String(holidayType));
            $('#h_pay_mode').val(String(payMode));
            $('#h_is_paid').val(String(isPaid));
        }

        $('#holidayModalTitle').text('Edit Holiday');
        $('#holidaySaveBtn')
            .html('<i class="bi bi-save me-1"></i> Update Holiday')
            .off('click')
            .on('click', updateHoliday);

        bootstrap.Modal.getOrCreateInstance(document.getElementById('holidayModal')).show();
    });
}

function updateHoliday() {
    if (!PERMISSIONS.edit) return;

    const id = parseInt($('#h_id').val(), 10);

    if (isNaN(id)) {
        Swal.fire('Error', 'No holiday selected to update.', 'error');
        return;
    }

    const payload = {
        _token: CSRF,
        id: id,
        description: $('#h_desc').val(),
        type: $('#h_type').val(),
        branch: $('#h_branch').val(),
        holiday_date: $('#h_date').val()
        , holiday_type: $('#h_holiday_type').val()
        , pay_mode: $('#h_pay_mode').val()
        , pay_percentage: $('#h_pay_percentage').val()
        , ot_percentage: $('#h_ot_percentage').val()
        , rest_day_percentage: $('#h_rest_day_percentage').val()
        , is_paid: $('#h_is_paid').val()
    };

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.update,
        data: payload,
        successCallback: function (res) {
            Swal.fire('Updated', res.message ?? 'Holiday updated.', 'success');
            bootstrap.Modal.getInstance(document.getElementById('holidayModal'))?.hide();
            loadHoliday();
        },
        errorCallback: function (xhr) {
            handleValidationError(xhr, 'Failed to update holiday.');
        }
    });
}

function deleteHoliday(id) {
    if (!PERMISSIONS.delete) return;

    if (!id) {
        Swal.fire('Error', 'No holiday selected to delete.', 'error');
        return;
    }

    Swal.fire({
        title: 'Delete Holiday?',
        text: 'This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, delete it!'
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequestCompat({
            method: 'DELETE',
            url: ROUTES.delete,
            data: {
                _token: CSRF,
                id: id
            },
            successCallback: function (res) {
                Swal.fire('Deleted', res.message ?? 'Holiday deleted.', 'success');
                loadHoliday();
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message ?? 'Failed to delete holiday.', 'error');
            }
        });
    });
}

function bindEvents() {
    $('#holidaySearch').on('keyup', function () {
        holidayDT.search(this.value).draw();
    });

    $('#hYear').on('change', function () {
        holidayAutoLoad();
    });

    $('#btnAddHoliday').on('click', function () {
        openHolidayModal(false);
    });

    $('#holidayTable tbody').on('click', '.btn-edit-holiday', function () {
        editHoliday($(this).data('id'));
    });

    $('#holidayTable tbody').on('click', '.btn-delete-holiday', function () {
        deleteHoliday($(this).data('id'));
    });
}

$(document).ready(function () {
    initDataTable();
    initSelect2();
    bindEvents();

    if (PERMISSIONS.view) {
        loadHoliday();
    }
});
