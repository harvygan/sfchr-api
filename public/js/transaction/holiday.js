const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

const dtDom = "<'dt-scroll'tr>";

let holidayDT = null;
let hTimer = null;
let classificationDefinitions = [];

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
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
        pageLength: 25,
        language: {
            emptyTable: 'No holiday records found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: [12], className: 'text-center', orderable: false, searchable: false },
            { targets: [13, 14, 15, 16, 17, 18, 19, 20, 21, 22], visible: false, searchable: false }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(holidayDT);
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

    $('#h_holiday_type, #h_pay_mode').each(function () {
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
                    escapeHtml(String(r.no_work_pay_mode || 'no_pay').replaceAll('_', ' ') || '-'),
                    escapeHtml(r.no_work_pay_percentage ?? '-'),
                    escapeHtml(r.ot_percentage ?? '-'),
                    escapeHtml(r.rest_day_percentage ?? '-'),
                    buildActions(r.id ?? ''),
                    r.id ?? '',
                    r.branchis ?? 0,
                    r.type ?? '',
                    r.raw_date ?? '',
                    r.holiday_type ?? '',
                    r.pay_mode ?? '',
                    r.is_paid ? '1' : '0',
                    r.no_work_pay_mode ?? (r.is_paid ? 'regular_rate' : 'no_pay'),
                    r.no_work_pay_percentage ?? '',
                    r.rest_day_percentage ?? ''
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
        $('#h_is_paid').val('1');
    } else {
        $('#h_type').val('');
        $('#h_branch').val('0');
        $('#h_holiday_type').val('');
        $('#h_pay_mode').val('');
        $('#h_is_paid').val('1');
    }

    syncRestDayFieldLabel();
}

let copyHolidayRows = [];

function renderCopyHolidayRows() {
    const list = $('#copyHolidayList');
    list.empty();

    if (!copyHolidayRows.length) {
        list.html('<div class="text-center text-muted py-4">No holidays found for the selected source year.</div>');
        $('#copySelectAll').prop('checked', false).prop('disabled', true);
        return;
    }

    $('#copySelectAll').prop('checked', true).prop('disabled', false);
    copyHolidayRows.forEach(function (holiday) {
        const id = escapeHtml(holiday.id);
        list.append(`
            <label class="list-group-item d-flex align-items-center gap-2">
                <input class="form-check-input copy-holiday-check" type="checkbox" value="${id}" checked>
                <span class="flex-grow-1">
                    <strong>${escapeHtml(holiday.date || '')}</strong>
                    <span class="ms-2">${escapeHtml(holiday.description || '')}</span>
                    <small class="d-block text-muted">${escapeHtml(holiday.branch || 'All')} · ${escapeHtml(holiday.holiday_type || 'Not specified')}</small>
                </span>
            </label>
        `);
    });
}

function loadCopySource() {
    const sourceYear = $('#copySourceYear').val();
    $('#copyHolidayList').html('<div class="text-center text-muted py-4">Loading holidays...</div>');
    $('#copySelectAll').prop('disabled', true);

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.load,
        data: { year: sourceYear },
        successCallback: function (res) {
            copyHolidayRows = res.data || [];
            renderCopyHolidayRows();
        },
        errorCallback: function () {
            copyHolidayRows = [];
            $('#copyHolidayList').html('<div class="text-center text-danger py-4">Unable to load holidays for this year.</div>');
        }
    });
}

function openCopyHolidayModal() {
    if (!PERMISSIONS.create) return;

    const targetYear = $('#hYear').val();
    if (!targetYear) {
        Swal.fire('Select a target year', 'Choose a specific target year before copying holidays.', 'info');
        return;
    }

    const currentYear = new Date().getFullYear();
    const sourceOptions = [];
    for (let year = currentYear - 15; year <= currentYear + 2; year += 1) {
        sourceOptions.push(`<option value="${year}">${year}</option>`);
    }
    $('#copySourceYear').html(sourceOptions.join(''));
    $('#copyTargetYear').text(targetYear);
    const defaultSource = String(Number(targetYear) - 1);
    $('#copySourceYear').val(sourceOptions.some((option) => option.includes(`value="${defaultSource}"`)) ? defaultSource : String(currentYear));
    $('#copySelectAll').prop('checked', true);
    bootstrap.Modal.getOrCreateInstance(document.getElementById('copyHolidayModal')).show();
    loadCopySource();
}

function copySelectedHolidays() {
    if (!PERMISSIONS.create) return;

    const sourceYear = $('#copySourceYear').val();
    const targetYear = $('#hYear').val();
    const holidayIds = $('.copy-holiday-check:checked').map(function () { return $(this).val(); }).get();

    if (!holidayIds.length) {
        Swal.fire('Select a holiday', 'Select at least one holiday to copy.', 'info');
        return;
    }

    Swal.fire({
        title: `Copy ${holidayIds.length} holiday${holidayIds.length === 1 ? '' : 's'}?`,
        text: `The selected holidays will be created for ${targetYear}. Existing matching dates will be skipped.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Copy Holidays'
    }).then(function (result) {
        if (!result.isConfirmed) return;

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.copy,
            data: {
                _token: CSRF,
                source_year: sourceYear,
                target_year: targetYear,
                holiday_ids: holidayIds
            },
            successCallback: function (res) {
                Swal.fire('Copied', res.message || 'Holidays copied.', 'success');
                bootstrap.Modal.getInstance(document.getElementById('copyHolidayModal'))?.hide();
                loadHoliday();
            },
            errorCallback: function (xhr) {
                handleValidationError(xhr, 'Failed to copy holidays.');
            }
        });
    });
}

function classificationLabel(code) {
    const match = classificationDefinitions.find((item) => item.code === code);
    return match?.name || String(code || '').replaceAll('_', ' ');
}

function syncClassificationOptions(selected = null) {
    const select = $('#h_holiday_type');
    const current = selected ?? select.val() ?? '';
    select.find('option:not([value=""])').remove();

    classificationDefinitions
        .filter((item) => item.is_active || item.code === current)
        .forEach((item) => {
            select.append(`<option value="${escapeHtml(item.code)}">${escapeHtml(item.name)}</option>`);
        });

    select.val(current).trigger('change.select2');
}

function loadClassificationDefinitions(callback = null) {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.classificationList,
        successCallback: function (res) {
            classificationDefinitions = res.data || [];
            syncClassificationOptions();
            renderClassificationTable();
            if (typeof callback === 'function') callback();
        },
        errorCallback: function (xhr) {
            handleValidationError(xhr, 'Unable to load pay classifications.');
        }
    });
}

function syncPaidHolidayDefault() {
    const selected = classificationDefinitions.find((item) => item.code === $('#h_holiday_type').val());
    if (!selected) return;

    $('#h_is_paid').val(selected.default_no_work_pay_mode === 'no_pay' ? '0' : '1');
}

function syncRestDayFieldLabel() {
    const isRegular = $('#h_holiday_type').val() === 'regular';
    if (isRegular && !$('#h_rest_day_percentage').val()) {
        $('#h_rest_day_percentage').val('130');
    }
    const isSpecial = $('#h_holiday_type').val() === 'special_non_working';
    if (isSpecial && !$('#h_rest_day_percentage').val()) {
        $('#h_rest_day_percentage').val('150');
    }
    $('#h_rest_day_label').text('Rest-Day Work Rate %');
    $('#h_rest_day_help').text(isRegular
        ? 'Regular holiday: 200% × this factor (normally 130%) = 260% for the first 8 hours.'
        : 'For special non-working holidays, use 150% for rest-day work during the first 8 hours; OT also applies the OT factor.');
}

function resetClassificationForm() {
    $('#classificationForm')[0].reset();
    $('#pc_id').val('');
    $('#pc_active').prop('checked', true);
    $('#pc_sort_order').val('0');
    $('#classificationFormTitle').text('Add Classification');
    syncClassificationNoWorkPercentage();
}

function showClassificationForm(item = null) {
    if (item) {
        fillClassificationForm(item);
    } else {
        resetClassificationForm();
    }

    $('#classificationFormPanel').removeClass('d-none');
    $('#pc_code').trigger('focus');
}

function hideClassificationForm() {
    $('#classificationFormPanel').addClass('d-none');
}

function syncClassificationNoWorkPercentage() {
    const enabled = $('#pc_no_work_mode').val() === 'percentage';
    $('#pc_no_work_percentage')
        .prop('disabled', !enabled)
        .prop('required', enabled);
    if (!enabled) $('#pc_no_work_percentage').val('');
}

function renderClassificationTable() {
    const body = $('#classificationTable tbody');
    body.empty();

    if (!classificationDefinitions.length) {
        body.append('<tr><td colspan="5" class="text-center text-muted">No pay classifications configured.</td></tr>');
        return;
    }

    classificationDefinitions.forEach((item) => {
        const noWorkRule = item.default_no_work_pay_mode === 'percentage'
            ? `Configured percentage: ${item.default_no_work_pay_percentage ?? 0}%`
            : String(item.default_no_work_pay_mode || 'no_pay').replaceAll('_', ' ');
        const action = PERMISSIONS.edit || PERMISSIONS.delete
            ? `<div class="d-flex justify-content-center gap-1">
                ${PERMISSIONS.edit ? `<button type="button" class="btn btn-sm btn-outline-success pc-edit" data-id="${item.id}"><i class="fas fa-edit"></i></button>` : ''}
                ${PERMISSIONS.delete ? `<button type="button" class="btn btn-sm btn-outline-danger pc-delete" data-id="${item.id}"><i class="fas fa-trash"></i></button>` : ''}
               </div>`
            : '<span class="text-muted small">No Access</span>';

        body.append(`<tr>
            <td><strong>${escapeHtml(item.name)}</strong><br><small class="text-muted">${escapeHtml(item.code)}</small></td>
            <td class="small">${escapeHtml(item.description || '-')}</td>
            <td class="small">${escapeHtml(noWorkRule)}</td>
            <td>${item.is_active ? '<span class="badge bg-success-subtle text-success">Active</span>' : '<span class="badge bg-secondary-subtle text-secondary">Inactive</span>'}</td>
            <td class="text-center">${action}</td>
        </tr>`);
    });
}

function fillClassificationForm(item) {
    $('#pc_id').val(item.id);
    $('#pc_code').val(item.code);
    $('#pc_name').val(item.name);
    $('#pc_description').val(item.description || '');
    $('#pc_no_work_mode').val(item.default_no_work_pay_mode || 'no_pay');
    $('#pc_no_work_percentage').val(item.default_no_work_pay_percentage ?? '');
    $('#pc_sort_order').val(item.sort_order ?? 0);
    $('#pc_active').prop('checked', !!item.is_active);
    $('#classificationFormTitle').text('Edit Classification');
    syncClassificationNoWorkPercentage();
    $('#classificationFormPanel').removeClass('d-none');
}

function classificationPayload() {
    return {
        _token: CSRF,
        id: $('#pc_id').val(),
        code: $('#pc_code').val(),
        name: $('#pc_name').val(),
        description: $('#pc_description').val(),
        default_no_work_pay_mode: $('#pc_no_work_mode').val(),
        default_no_work_pay_percentage: $('#pc_no_work_percentage').val(),
        sort_order: $('#pc_sort_order').val(),
        is_active: $('#pc_active').is(':checked') ? 1 : 0
    };
}

function saveClassification() {
    if (!PERMISSIONS.edit && !PERMISSIONS.create) return;

    const id = $('#pc_id').val();
    const isEdit = Boolean(id);
    if (isEdit && !PERMISSIONS.edit) return;
    if (!isEdit && !PERMISSIONS.create) return;

    ajaxRequestCompat({
        method: 'POST',
        url: isEdit ? ROUTES.classificationUpdate : ROUTES.classificationAdd,
        data: classificationPayload(),
        successCallback: function (res) {
            Swal.fire(isEdit ? 'Updated' : 'Added', res.message || 'Pay classification saved.', 'success');
            resetClassificationForm();
            hideClassificationForm();
            loadClassificationDefinitions();
        },
        errorCallback: function (xhr) {
            handleValidationError(xhr, 'Failed to save pay classification.');
        }
    });
}

function deleteClassification(id) {
    if (!PERMISSIONS.delete) return;

    Swal.fire({
        title: 'Delete classification?',
        text: 'Used classifications cannot be deleted; deactivate them instead.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        confirmButtonText: 'Yes, delete it'
    }).then((result) => {
        if (!result.isConfirmed) return;
        ajaxRequestCompat({
            method: 'DELETE',
            url: ROUTES.classificationDelete,
            data: { _token: CSRF, id: id },
            successCallback: function (res) {
                Swal.fire('Deleted', res.message || 'Pay classification deleted.', 'success');
                loadClassificationDefinitions();
            },
            errorCallback: function (xhr) {
                handleValidationError(xhr, 'Failed to delete pay classification.');
            }
        });
    });
}

function openClassificationSettings() {
    resetClassificationForm();
    hideClassificationForm();
    loadClassificationDefinitions(function () {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('classificationModal')).show();
    });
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
    const branchId = rowData[14];
    const type = rowData[15];
    const rawDate = rowData[16];
    const holidayType = rowData[17];
    const payMode = rowData[18];
    resetHolidayModal();

    loadBranchesForHolidayModal(function () {
        $('#h_id').val(id);
        $('#h_desc').val($('<div>').html(description).text());
        $('#h_date').val(rawDate);
        $('#h_pay_percentage').val(rowData[7] === '-' ? '' : rowData[7]);
        $('#h_ot_percentage').val(rowData[10] === '-' ? '' : rowData[10]);
        $('#h_rest_day_percentage').val(rowData[22] || '');

        if ($.fn.select2) {
            $('#h_type').val(String(type)).trigger('change.select2');
            $('#h_branch').val(String(branchId)).trigger('change.select2');
            $('#h_holiday_type').val(String(holidayType)).trigger('change.select2');
            $('#h_pay_mode').val(String(payMode)).trigger('change.select2');
        } else {
            $('#h_type').val(String(type));
            $('#h_branch').val(String(branchId));
            $('#h_holiday_type').val(String(holidayType));
            $('#h_pay_mode').val(String(payMode));
        }

        $('#h_is_paid').val(rowData[19] ?? '1');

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

    $('#btnPayClassificationSettings').on('click', function () {
        openClassificationSettings();
    });

    $('#h_holiday_type').on('change', function () {
        syncPaidHolidayDefault();
        syncRestDayFieldLabel();
    });

    $('#btnAddClassification').on('click', function () {
        showClassificationForm();
    });

    $('#pc_no_work_mode').on('change', syncClassificationNoWorkPercentage);
    $('#pc_reset').on('click', resetClassificationForm);
    $('#pc_cancel').on('click', function () {
        hideClassificationForm();
        resetClassificationForm();
    });
    $('#pc_save').on('click', saveClassification);

    $('#classificationTable tbody').on('click', '.pc-edit', function () {
        const item = classificationDefinitions.find((definition) => String(definition.id) === String($(this).data('id')));
        if (item) showClassificationForm(item);
    });

    $('#classificationTable tbody').on('click', '.pc-delete', function () {
        deleteClassification($(this).data('id'));
    });

    $('#btnAddHoliday').on('click', function () {
        openHolidayModal(false);
    });

    $('#btnCopyHolidays').on('click', openCopyHolidayModal);
    $('#copySourceYear').on('change', loadCopySource);
    $('#copySelectAll').on('change', function () {
        $('.copy-holiday-check').prop('checked', this.checked);
    });
    $('#copyHolidayList').on('change', '.copy-holiday-check', function () {
        const total = $('.copy-holiday-check').length;
        $('#copySelectAll').prop('checked', total > 0 && $('.copy-holiday-check:checked').length === total);
    });
    $('#copyHolidayBtn').on('click', copySelectedHolidays);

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
        loadClassificationDefinitions();
        loadHoliday();
    }
});
