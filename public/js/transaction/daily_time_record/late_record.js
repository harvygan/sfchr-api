const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let lateTable = null;
let latePostedTable = null;
let latePostModal = null;
let latePostedListModal = null;

let latePostState = {
    dtrid: '',
    employeeName: '',
    payload: null
};

let lateListState = {
    dtrid: '',
    employeeName: ''
};

$(document).ready(function () {
    initLateModals();
    initLateTable();
    initLatePostedTable();
    initLateSelect2();
    bindLateEvents();
    applyLatePermissionUI();

    if (PERMISSIONS.view) {
        loadLateRecord();
    }
});

function initLateModals() {
    const postModalEl = document.getElementById('latePostModal');
    const postedListModalEl = document.getElementById('latePostedListModal');

    if (postModalEl) {
        latePostModal = new bootstrap.Modal(postModalEl);
    }

    if (postedListModalEl) {
        latePostedListModal = new bootstrap.Modal(postedListModalEl);
    }
}

function initLateTable() {
    lateTable = $('#lateTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No evaluated late records found.'
        },
        columnDefs: [
            { targets: [3, 4, 5], className: 'late-num' },
            { targets: [6], className: 'text-center', orderable: false, searchable: false }
        ]
    });
}

function initLatePostedTable() {
    latePostedTable = $('#latePostedTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No posted late records found.'
        },
        columnDefs: [
            { targets: [4], className: 'text-center', orderable: false, searchable: false }
        ]
    });
}

function initLateSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#lateBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#lateDepartment').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#lateMonth').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#lateYear').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#lateCutoff').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryPostMonth').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryPostYear').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryPostCutoff').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryDeductionType').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        placeholder: 'Select deduction',
        allowClear: true
    });
}

function bindLateEvents() {
    $('#lateSearch').on('keyup', function () {
        if (lateTable) {
            lateTable.search(this.value).draw();
        }
    });

    $('#lateBranch, #lateDepartment, #lateMonth, #lateYear, #lateCutoff').on('change', function () {
        loadLateRecord();
    });

    $('#lateSalaryPostDays, #lateSalaryPostHours, #lateSalaryPostMinutes, #lateSalaryRateDays, #lateSalaryRateHours, #lateSalaryRateMinutes').on('input', function () {
        computeLateSalaryTotals();
    });

    $('#lateLeaveSlDays, #lateLeaveSlHours, #lateLeaveSlMinutes, #lateLeaveVlDays, #lateLeaveVlHours, #lateLeaveVlMinutes').on('input', function () {
        computeLateLeaveTotals();
    });

    $('#btnLateSalaryPost').on('click', function () {
        submitLateSalaryPost();
    });

    $('#btnLateLeavePost').on('click', function () {
        submitLateLeavePost();
    });

    $(document).on('click', '.btn-open-late-post', function () {
        if (!PERMISSIONS.post) {
            return;
        }

        const dtrid = $(this).data('dtrid') || '';
        const name = $(this).data('name') || '';
        openLatePostModal(dtrid, name);
    });

    $(document).on('click', '.btn-open-late-posted-list', function () {
        const dtrid = $(this).data('dtrid') || '';
        const name = $(this).data('name') || '';
        openLatePostedList(dtrid, name);
    });

    $(document).on('click', '.btn-delete-late-posted', function () {
        if (!PERMISSIONS.delete) {
            return;
        }

        const row = $(this).data('row') || {};
        deleteLatePostedItem(row);
    });
}

function applyLatePermissionUI() {
    if (!PERMISSIONS.view) {
        $('#lateTable tbody').html('');
    }

    if (!PERMISSIONS.post) {
        $('#btnLateSalaryPost, #btnLateLeavePost').prop('disabled', true);
    }
}

function getLateFilters() {
    return {
        branch: $('#lateBranch').val() || '',
        department: $('#lateDepartment').val() || '',
        month: $('#lateMonth').val() || '',
        year: $('#lateYear').val() || '',
        cutoff: $('#lateCutoff').val() || ''
    };
}

function loadLateRecord() {
    if (!PERMISSIONS.view) {
        if (lateTable) {
            lateTable.clear().draw(false);
        }
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: getLateFilters(),
        successCallback: function (res) {
            const list = res?.data?.list || [];
            const rows = list.map(function (r, idx) {
                const hasAcc = Number(r.acc_minutes || 0) > 0;
                const hasPosted = Number(r.posted_minutes || 0) > 0;

                const postDisabled = (!PERMISSIONS.post || !hasAcc) ? 'disabled' : '';
                const viewDisabled = !hasPosted ? 'disabled' : '';

                const actionHtml = `
                    <div class="d-flex justify-content-center gap-1">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-success btn-open-late-post"
                            data-dtrid="${escapeAttr(r.dtrid || '')}"
                            data-name="${escapeAttr(r.name || '')}"
                            title="Post"
                            ${postDisabled}>
                            <i class="bi bi-pencil-square"></i>
                        </button>
                        <button
                            type="button"
                            class="btn btn-outline-primary mini-btn btn-open-late-posted-list"
                            data-dtrid="${escapeAttr(r.dtrid || '')}"
                            data-name="${escapeAttr(r.name || '')}"
                            title="View List"
                            ${viewDisabled}>
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                `;

                return [
                    idx + 1,
                    escapeHtml(r.emp_id ?? ''),
                    escapeHtml(r.name ?? ''),
                    escapeHtml(r.no_late ?? '0'),
                    escapeHtml(r.post_late ?? '0'),
                    escapeHtml(r.acc_late ?? '0'),
                    actionHtml
                ];
            });

            lateTable.clear().rows.add(rows).draw(false);
            lateTable.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            lateTable.clear().draw(false);
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to load late record.'), 'error');
        }
    });
}

function openLatePostModal(dtrid, name) {
    if (!PERMISSIONS.post) {
        return;
    }

    const filters = getLateFilters();

    latePostState = {
        dtrid: dtrid,
        employeeName: name,
        payload: null
    };

    $('#latePostEmployeeName').text(name);
    $('#lateSalaryPostMonth').val(filters.month).trigger('change');
    $('#lateSalaryPostYear').val(filters.year).trigger('change');
    $('#lateSalaryPostCutoff').val(filters.cutoff).trigger('change');
    $('#lateLeavePostDate').val(getTodayDateString());

    resetLatePostModal();
    loadLateDeductions();

    if (latePostModal) {
        latePostModal.show();
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.postForm,
        data: {
            ...filters,
            dtrid: dtrid
        },
        successCallback: function (res) {
            latePostState.payload = res?.data || {};
            fillLatePostModal(latePostState.payload);
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to load post form.'), 'error');
        }
    });
}

function loadLateDeductions() {
    requestAjax({
        method: 'GET',
        url: ROUTES.deductions,
        data: {},
        successCallback: function (res) {
            const items = res?.data || [];
            let html = '<option value=""></option>';

            items.forEach(function (item) {
                html += `<option value="${escapeAttr(item.value || '')}">${escapeHtml(item.text || '')}</option>`;
            });

            $('#lateSalaryDeductionType').html(html);

            const lateDeduction = items.find(function (item) {
                const text = String(item.text || '').trim().toLowerCase();
                return text === 'late' || text.startsWith('late -');
            });

            if (lateDeduction) {
                $('#lateSalaryDeductionType').val(String(lateDeduction.value || '')).trigger('change');
            } else {
                $('#lateSalaryDeductionType').trigger('change');
            }
        },
        errorCallback: function () {
            $('#lateSalaryDeductionType').html('<option value=""></option>').trigger('change');
        }
    });
}

function openLatePostedList(dtrid, name) {
    if (!PERMISSIONS.view) {
        return;
    }

    lateListState = {
        dtrid: dtrid,
        employeeName: name
    };

    $('#latePostedEmployeeName').text(name);

    if (latePostedListModal) {
        latePostedListModal.show();
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.postedList,
        data: {
            dtrid: dtrid,
            year: $('#lateYear').val() || ''
        },
        successCallback: function (res) {
            const list = res?.data?.list || [];
            const rows = list.map(function (r, idx) {
                const deleteDisabled = PERMISSIONS.delete ? '' : 'disabled';
                const rowData = encodeRowData(r);

                return [
                    idx + 1,
                    escapeHtml(r.period ?? ''),
                    escapeHtml(r.no_late ?? '0'),
                    escapeHtml(r.remark ?? ''),
                    `
                        <button
                            type="button"
                            class="btn btn-danger posted-delete-btn btn-delete-late-posted"
                            data-row="${rowData}"
                            title="Delete"
                            ${deleteDisabled}>
                            <i class="bi bi-x-lg"></i>
                        </button>
                    `
                ];
            });

            latePostedTable.clear().rows.add(rows).draw(false);
            latePostedTable.columns.adjust().draw(false);

            $('.btn-delete-late-posted').each(function () {
                const rowString = $(this).attr('data-row') || '{}';
                try {
                    $(this).data('row', JSON.parse(decodeURIComponent(rowString)));
                } catch (e) {
                    $(this).data('row', {});
                }
            });
        },
        errorCallback: function (xhr) {
            latePostedTable.clear().draw(false);
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to load posted list.'), 'error');
        }
    });
}

function deleteLatePostedItem(row) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete posted item?',
        text: 'This posted late entry will be removed.',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        requestAjax({
            method: 'DELETE',
            url: ROUTES.postedDelete,
            data: {
                _token: CSRF,
                id: row.id || '',
                dtrid: lateListState.dtrid || '',
                month: row.recmon || '',
                year: row.recyr || '',
                type: row.rtype || '',
                crtype: row.crtype || '',
                nolate: row.nolate || ''
            },
            successCallback: function (res) {
                if (res?.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        timer: 1000,
                        showConfirmButton: false
                    });

                    openLatePostedList(lateListState.dtrid, lateListState.employeeName);
                    loadLateRecord();
                    return;
                }

                Swal.fire('Warning', res?.message || 'Unable to delete.', 'warning');
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', getErrorMessage(xhr, 'Unable to delete posted item.'), 'error');
            }
        });
    });
}

function fillLatePostModal(payload) {
    const salary = payload.salary || {};
    const leave = payload.leave || {};

    setText('#lateSalaryLateDays', salary?.days?.late ?? 0);
    setText('#lateSalaryLateHours', salary?.hours?.late ?? 0);
    setText('#lateSalaryLateMinutes', salary?.minutes?.late ?? 0);

    $('#lateSalaryPostDays').val(salary?.days?.late ?? 0);
    $('#lateSalaryPostHours').val(salary?.hours?.late ?? 0);
    $('#lateSalaryPostMinutes').val(salary?.minutes?.late ?? 0);

    $('#lateSalaryRateDays').val(salary?.days?.rate ?? 0);
    $('#lateSalaryRateHours').val(salary?.hours?.rate ?? 0);
    $('#lateSalaryRateMinutes').val(salary?.minutes?.rate ?? 0);

    setText('#lateLeaveSlRem', leave?.sl_remaining ?? 0);
    setText('#lateLeaveVlRem', leave?.vl_remaining ?? 0);
    setText('#lateLeaveTotalRem', leave?.total_remaining ?? 0);

    setText('#lateLeaveLateDays', leave?.days?.late ?? 0);
    setText('#lateLeaveLateHours', leave?.hours?.late ?? 0);
    setText('#lateLeaveLateMinutes', leave?.minutes?.late ?? 0);

    $('#lateLeaveSlDays').val(leave?.days?.sl_post ?? 0);
    $('#lateLeaveSlHours').val(leave?.hours?.sl_post ?? 0);
    $('#lateLeaveSlMinutes').val(leave?.minutes?.sl_post ?? 0);

    $('#lateLeaveVlDays').val(leave?.days?.vl_post ?? 0);
    $('#lateLeaveVlHours').val(leave?.hours?.vl_post ?? 0);
    $('#lateLeaveVlMinutes').val(leave?.minutes?.vl_post ?? 0);

    computeLateSalaryTotals();
    computeLateLeaveTotals();
}

function resetLatePostModal() {
    $('#lateSalaryLateDays, #lateSalaryLateHours, #lateSalaryLateMinutes').text('0');
    $('#lateSalaryPostDays, #lateSalaryPostHours, #lateSalaryPostMinutes').val(0);
    $('#lateSalaryRateDays, #lateSalaryRateHours, #lateSalaryRateMinutes').val(0);
    $('#lateSalaryTotalDays, #lateSalaryTotalHours, #lateSalaryTotalMinutes, #lateSalaryGrandTotal').text('0.00');

    $('#lateLeaveSlRem, #lateLeaveVlRem, #lateLeaveTotalRem').text('0');
    $('#lateLeaveLateDays, #lateLeaveLateHours, #lateLeaveLateMinutes').text('0');
    $('#lateLeaveSlDays, #lateLeaveSlHours, #lateLeaveSlMinutes').val(0);
    $('#lateLeaveVlDays, #lateLeaveVlHours, #lateLeaveVlMinutes').val(0);
    $('#lateLeaveSlTotal, #lateLeaveVlTotal').text('0.000');
}

function computeLateSalaryTotals() {
    const day = num($('#lateSalaryPostDays').val());
    const hour = num($('#lateSalaryPostHours').val());
    const minute = num($('#lateSalaryPostMinutes').val());

    const salDay = num($('#lateSalaryRateDays').val());
    const salHour = num($('#lateSalaryRateHours').val());
    const salMinute = num($('#lateSalaryRateMinutes').val());

    const totalDay = day * salDay;
    const totalHour = hour * salHour;
    const totalMinute = minute * salMinute;
    const grandTotal = totalDay + totalHour + totalMinute;

    setText('#lateSalaryTotalDays', totalDay.toFixed(2));
    setText('#lateSalaryTotalHours', totalHour.toFixed(2));
    setText('#lateSalaryTotalMinutes', totalMinute.toFixed(2));
    setText('#lateSalaryGrandTotal', grandTotal.toFixed(2));
}

function computeLateLeaveTotals() {
    const sl = num($('#lateLeaveSlDays').val()) + num($('#lateLeaveSlHours').val()) + num($('#lateLeaveSlMinutes').val());
    const vl = num($('#lateLeaveVlDays').val()) + num($('#lateLeaveVlHours').val()) + num($('#lateLeaveVlMinutes').val());

    setText('#lateLeaveSlTotal', sl.toFixed(3));
    setText('#lateLeaveVlTotal', vl.toFixed(3));
}

function submitLateSalaryPost() {
    if (!PERMISSIONS.post) {
        return;
    }

    requestAjax({
        method: 'POST',
        url: ROUTES.postSalary,
        data: {
            _token: CSRF,
            dtrid: latePostState.dtrid,
            month: $('#lateMonth').val() || '',
            year: $('#lateYear').val() || '',
            cutoff: $('#lateCutoff').val() || '',
            post_month: $('#lateSalaryPostMonth').val() || '',
            post_year: $('#lateSalaryPostYear').val() || '',
            post_cutoff: $('#lateSalaryPostCutoff').val() || '',
            post_days: $('#lateSalaryPostDays').val() || 0,
            post_hours: $('#lateSalaryPostHours').val() || 0,
            post_minutes: $('#lateSalaryPostMinutes').val() || 0,
            salary_day: $('#lateSalaryRateDays').val() || 0,
            salary_hour: $('#lateSalaryRateHours').val() || 0,
            salary_minute: $('#lateSalaryRateMinutes').val() || 0,
            deduction_type: $('#lateSalaryDeductionType').val() || ''
        },
        successCallback: function (res) {
            Swal.fire('Success', res?.message || 'Record was successfully saved.', 'success');
            if (latePostModal) {
                latePostModal.hide();
            }
            loadLateRecord();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to post salary.'), 'error');
        }
    });
}

function submitLateLeavePost() {
    if (!PERMISSIONS.post) {
        return;
    }

    requestAjax({
        method: 'POST',
        url: ROUTES.postLeave,
        data: {
            _token: CSRF,
            dtrid: latePostState.dtrid,
            post_date: $('#lateLeavePostDate').val() || '',
            month: $('#lateMonth').val() || '',
            year: $('#lateYear').val() || '',
            cutoff: $('#lateCutoff').val() || '',
            sl_days: $('#lateLeaveSlDays').val() || 0,
            sl_hours: $('#lateLeaveSlHours').val() || 0,
            sl_minutes: $('#lateLeaveSlMinutes').val() || 0,
            vl_days: $('#lateLeaveVlDays').val() || 0,
            vl_hours: $('#lateLeaveVlHours').val() || 0,
            vl_minutes: $('#lateLeaveVlMinutes').val() || 0
        },
        successCallback: function (res) {
            Swal.fire('Success', res?.message || 'Record was successfully saved.', 'success');
            if (latePostModal) {
                latePostModal.hide();
            }
            loadLateRecord();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to post leave credit.'), 'error');
        }
    });
}

function requestAjax(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url || '',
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

function num(value) {
    const parsed = parseFloat(value);
    return Number.isNaN(parsed) ? 0 : parsed;
}

function setText(selector, value) {
    $(selector).text(value ?? 0);
}

function getTodayDateString() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getErrorMessage(xhr, fallback) {
    return xhr?.responseJSON?.message || fallback;
}

function escapeHtml(value) {
    return $('<div>').text(value ?? '').html();
}

function escapeAttr(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function encodeRowData(row) {
    try {
        return encodeURIComponent(JSON.stringify(row || {}));
    } catch (e) {
        return encodeURIComponent('{}');
    }
}
