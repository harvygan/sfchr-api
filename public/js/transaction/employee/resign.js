const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let resignTable = null;
let employeeTable = null;
let resignModalInstance = null;
let employeeModalInstance = null;
let remarksLoaded = false;

$(document).ready(function () {
    const dtDom = "<'dt-scroll'tr>";
    const modalDtDom = "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    const resignModalEl = document.getElementById('resignModal');
    const employeeModalEl = document.getElementById('employeeListModal');

    resignModalInstance = resignModalEl ? new bootstrap.Modal(resignModalEl) : null;
    employeeModalInstance = employeeModalEl ? new bootstrap.Modal(employeeModalEl) : null;

    resignTable = $('#resignTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        language: {
            emptyTable: 'No resignation records found.'
        },
        columnDefs: [
            { targets: [0, 9], className: 'text-center' },
            { targets: [9], orderable: false, searchable: false }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(resignTable);

    employeeTable = $('#employeeTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: modalDtDom,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [0, 6], className: 'text-center' },
            { targets: [6], orderable: false, searchable: false }
        ]
    });

    initSelect2();
    bindEvents();
    applyPermissionUI();

    if (PERMISSIONS.view) {
        loadRemarksOptions();
        loadResignations();
    }
});

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const baseOptions = {
        width: '100%',
        dropdownAutoWidth: false
    };

    $('#mRemarks').select2({
        ...baseOptions,
        placeholder: '-- Select Remarks --',
        allowClear: true,
        dropdownParent: $('#resignModal')
    });

    $('#mClearance').select2({
        ...baseOptions,
        placeholder: '-- Select Clearance --',
        allowClear: true,
        dropdownParent: $('#resignModal')
    });

    $('#employeeFilterBranch').select2({
        ...baseOptions,
        placeholder: 'All Branch',
        allowClear: true,
        dropdownParent: $('#employeeListModal')
    });

    $('#employeeFilterDepartment').select2({
        ...baseOptions,
        placeholder: 'All Department',
        allowClear: true,
        dropdownParent: $('#employeeListModal')
    });
}

function bindEvents() {
    $('#erSearch').on('keyup', function () {
        if (resignTable) {
            resignTable.search(this.value).draw();
        }
    });

    $('#employeeModalSearch').on('keyup', function () {
        loadEmployees();
    });

    $('#dateFrom, #dateTo').on('change', function () {
        loadResignations();
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        loadEmployees();
    });

    $('#btnAddNew').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        resetResignModal();
        ensureRemarksLoaded(function () {
            resignModalInstance?.show();
        });
    });

    $('#btnFindEmployee').on('click', function () {
        if (!PERMISSIONS.create && !PERMISSIONS.edit) {
            return;
        }

        $('#employeeModalSearch').val('');
        $('#employeeFilterBranch').val('').trigger('change.select2');
        $('#employeeFilterDepartment').val('').trigger('change.select2');

        loadEmployees();
        employeeModalInstance?.show();
    });

    $('#btnModalSave').on('click', function () {
        saveResignation();
    });

    $(document).on('click', '.btnEdit', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const id = $(this).data('id');
        if (!id) {
            return;
        }

        ensureRemarksLoaded(function () {
            fetchResignation(id);
        });
    });

    $(document).on('click', '.btnApproveResign', function () {
        handleResignationAction($(this).data('id'), 'approve');
    });

    $(document).on('click', '.btnDisapproveResign', function () {
        handleResignationAction($(this).data('id'), 'disapprove');
    });

    $(document).on('click', '.btnCancelResign', function () {
        handleResignationAction($(this).data('id'), 'cancel');
    });

    $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function (e) {
        e.preventDefault();

        const id = $(this).attr('data-id') || '';
        const name = decodeHtml($(this).attr('data-name') || '');

        $('#mEmployeeId').val(id);
        $('#mName').val(name);

        employeeModalInstance?.hide();
    });

    $('#employeeListModal').on('shown.bs.modal', function () {
        employeeTable?.columns.adjust().draw(false);
    });

    $('#resignModal').on('hidden.bs.modal', function () {
        clearResignValidationState();
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.create) {
        $('#btnAddNew').remove();
    }
}

function ensureRemarksLoaded(callback) {
    if (remarksLoaded) {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    loadRemarksOptions(callback);
}

function ajaxRequestSafe(options) {
    if (typeof ajaxRequest === 'function') {
        ajaxRequest(options);
        return;
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'Accept': 'application/json'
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

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function decodeHtml(value) {
    return $('<textarea/>').html(value).text();
}

function formatDateValue(value) {
    if (!value) {
        return '';
    }

    return String(value).slice(0, 10);
}

function showSuccess(title, text) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'success',
            title,
            text,
            showConfirmButton: false,
            timer: 1800
        });
        return;
    }

    alert(text);
}

function showError(title, text) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'error',
            title,
            text
        });
        return;
    }

    alert(text);
}

function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function clearResignValidationState() {
    $('#resignModal .is-invalid').removeClass('is-invalid');
}

function getSaveErrorMessage(xhr) {
    let message = 'Unable to save record. Please try again.';

    if (xhr?.responseJSON?.message) {
        message = xhr.responseJSON.message;
    }

    if (xhr?.status === 422) {
        const errors = xhr.responseJSON?.errors || {};
        const first = Object.values(errors)[0];

        if (Array.isArray(first) && first[0]) {
            message = first[0];
        }
    }

    return message;
}

function loadResignationAccountabilities(id) {
    return $.ajax({
        type: 'GET',
        url: `${ROUTES.accountabilityBase}/${id}/accountabilities`,
        data: {},
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'Accept': 'application/json'
        }
    });
}

function renderAccountabilityPopup(data) {
    const groups = data?.groups || [];
    let hasRows = false;
    let html = `
        <div class="text-start">
            <p class="mb-2">
                Please review pending accountabilities for
                <strong>${escapeHtml(data?.employee_name || 'this employee')}</strong>
                before approving the resignation.
            </p>
    `;

    groups.forEach(function (group) {
        const items = group.items || [];

        if (!items.length) {
            return;
        }

        hasRows = true;
        html += `
            <div class="border rounded-3 mb-2 overflow-hidden">
                <div class="bg-light fw-semibold px-2 py-1">${escapeHtml(group.title || 'Pending Item')}</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th>Status</th>
                                <th class="text-end">Amount/Balance</th>
                            </tr>
                        </thead>
                        <tbody>
        `;

        items.forEach(function (item) {
            html += `
                <tr>
                    <td>
                        <div class="fw-semibold">${escapeHtml(item.label || '-')}</div>
                        <small class="text-muted">${escapeHtml(item.detail || '')}</small>
                    </td>
                    <td>${escapeHtml(item.status || '-')}</td>
                    <td class="text-end">${item.amount === null || typeof item.amount === 'undefined' ? '-' : formatMoney(item.amount)}</td>
                </tr>
            `;
        });

        html += `
                        </tbody>
                    </table>
                </div>
            </div>
        `;
    });

    if (!hasRows) {
        html += '<div class="alert alert-success mb-0">No pending issued items, vale, loans, account charges, or retention records found.</div>';
    } else {
        html += '<div class="alert alert-warning mb-0">Approving will still mark the employee as inactive. Make sure these accountabilities are cleared or acknowledged.</div>';
    }

    html += '</div>';

    return html;
}

function resetResignModal() {
    $('#resignModalTitle').text('Add Record');
    $('#mResignId').val('');
    $('#mEmployeeId').val('');
    $('#mName').val('');
    $('#mFilingDate').val(formatDateValue(new Date().toISOString()));
    $('#mReason').val('');
    $('#mEffectiveDate').val('');
    $('#mRemarks').val('').trigger('change');
    $('#mClearance').val('').trigger('change');
    $('#resignStatusInfo').hide();
    $('#mStatusBadge').attr('class', 'badge rounded-pill bg-secondary').text('Pending');
    $('#mActionBy').text('');
    $('#mActionRemarks').text('No action remarks yet.');
    clearResignValidationState();
}

function fillResignModal(row) {
    $('#resignModalTitle').text('Edit Record');
    $('#mResignId').val(row.id ?? '');
    $('#mEmployeeId').val(row.employee_id ?? '');
    $('#mName').val(row.employee_name ?? '');
    $('#mFilingDate').val(formatDateValue(row.filing_date));
    $('#mReason').val(row.reason ?? '');
    $('#mEffectiveDate').val(formatDateValue(row.effective_date));
    $('#mRemarks').val(String(row.remarks_id ?? '')).trigger('change');
    $('#mClearance').val(String(row.clearance_id ?? row.clearance ?? '')).trigger('change');
    $('#resignStatusInfo').show();
    $('#mStatusBadge')
        .attr('class', `badge rounded-pill ${statusBadgeClass(row.status)}`)
        .text(row.status_label || statusLabel(row.status));
    $('#mActionBy').text(actionByText(row));
    $('#mActionRemarks').text(row.action_remarks || 'No action remarks yet.');
    clearResignValidationState();
}

function statusLabel(status) {
    if (status === 'approved') return 'Approved';
    if (status === 'disapproved') return 'Disapproved';
    if (status === 'cancelled') return 'Cancelled';
    return 'Pending';
}

function statusBadgeClass(status) {
    if (status === 'approved') return 'bg-success';
    if (status === 'disapproved') return 'bg-danger';
    if (status === 'cancelled') return 'bg-secondary';
    return 'bg-warning text-dark';
}

function employmentBadge(status) {
    if (status === 'Inactive') {
        return '<span class="badge rounded-pill bg-secondary">Inactive</span>';
    }

    return '<span class="badge rounded-pill bg-success">Active</span>';
}

function actionByText(row) {
    if (row.status === 'approved') {
        return row.approved_by_name ? `Approved by ${row.approved_by_name} ${row.approved_at || ''}` : (row.approved_at || '');
    }

    if (row.status === 'disapproved') {
        return row.disapproved_by_name ? `Disapproved by ${row.disapproved_by_name} ${row.disapproved_at || ''}` : (row.disapproved_at || '');
    }

    if (row.status === 'cancelled') {
        return row.cancelled_by_name ? `Cancelled by ${row.cancelled_by_name} ${row.cancelled_at || ''}` : (row.cancelled_at || '');
    }

    return 'Waiting for approval.';
}

function loadRemarksOptions(callback = null) {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.remarks,
        data: {},
        successCallback: function (response) {
            const list = response?.data || [];
            const $select = $('#mRemarks');

            $select.empty().append('<option value="">-- Select Remarks --</option>');

            list.forEach(function (row) {
                $select.append(`<option value="${row.id}">${escapeHtml(row.title ?? row.name ?? '')}</option>`);
            });

            remarksLoaded = true;
            $select.trigger('change.select2');

            if (typeof callback === 'function') {
                callback();
            }
        },
        errorCallback: function () {
            remarksLoaded = false;
            $('#mRemarks').html('<option value="">-- Select Remarks --</option>').trigger('change.select2');

            if (typeof callback === 'function') {
                callback();
            }
        }
    });
}

function renderResignations(rows) {
    resignTable.clear();

    rows.forEach(function (row, index) {
        const actionButtons = [];

        if (PERMISSIONS.edit) {
            actionButtons.push(`
                <button type="button" class="btn btn-sm btn-outline-primary btnEdit" title="View/Edit" data-id="${row.id ?? ''}">
                    <i class="fas fa-edit"></i>
                </button>
            `);

            if ((row.status || 'pending') === 'pending') {
                actionButtons.push(`
                    <button type="button" class="btn btn-sm btn-outline-success btnApproveResign" title="Approve and mark inactive" data-id="${row.id ?? ''}">
                        <i class="fas fa-check"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger btnDisapproveResign" title="Disapprove" data-id="${row.id ?? ''}">
                        <i class="fas fa-times"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary btnCancelResign" title="Cancel" data-id="${row.id ?? ''}">
                        <i class="fas fa-ban"></i>
                    </button>
                `);
            }
        }

        resignTable.row.add([
            index + 1,
            escapeHtml(row.employee_name ?? row.name ?? ''),
            escapeHtml(row.filing_date ?? ''),
            escapeHtml(row.reason ?? ''),
            escapeHtml(row.effective_date ?? ''),
            escapeHtml(row.remarks ?? ''),
            escapeHtml(row.clearance ?? ''),
            `<span class="badge rounded-pill ${statusBadgeClass(row.status)}">${escapeHtml(row.status_label || statusLabel(row.status))}</span>`,
            employmentBadge(row.employment_status),
            `<div class="d-flex justify-content-center gap-1 flex-wrap">${actionButtons.join('')}</div>`
        ]);
    });

    resignTable.draw(false);
    resignTable.columns.adjust().draw(false);
}

function loadResignations() {
    if (!PERMISSIONS.view) {
        renderResignations([]);
        return;
    }

    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.index,
        data: {
            date_from: $('#dateFrom').val(),
            date_to: $('#dateTo').val()
        },
        successCallback: function (response) {
            renderResignations(response?.data || []);
        },
        errorCallback: function () {
            renderResignations([]);
        }
    });
}

function hydrateEmployeeFilters(branches, departments) {
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDepartment = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    (branches || []).forEach(function (row) {
        $('#employeeFilterBranch').append(new Option(row.name ?? row.branchname ?? '', row.id, false, false));
    });

    (departments || []).forEach(function (row) {
        $('#employeeFilterDepartment').append(new Option(row.name ?? row.department_name ?? '', row.id, false, false));
    });

    if (currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length) {
        $('#employeeFilterBranch').val(currentBranch);
    } else {
        $('#employeeFilterBranch').val('');
    }

    if (currentDepartment && $('#employeeFilterDepartment option[value="' + currentDepartment + '"]').length) {
        $('#employeeFilterDepartment').val(currentDepartment);
    } else {
        $('#employeeFilterDepartment').val('');
    }

    $('#employeeFilterBranch').trigger('change.select2');
    $('#employeeFilterDepartment').trigger('change.select2');
}

function renderEmployees(rows) {
    employeeTable.clear();

    rows.forEach(function (row, index) {
        employeeTable.row.add([
            index + 1,
            escapeHtml(row.code ?? row.employee_code ?? ''),
            escapeHtml(row.name ?? row.employee_name ?? ''),
            escapeHtml(row.designation ?? row.designation_name ?? ''),
            escapeHtml(row.department_name ?? row.department ?? ''),
            escapeHtml(row.branch_name ?? row.branch ?? ''),
            `
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary fw-semibold"
                    data-pick-emp="1"
                    data-id="${row.id ?? ''}"
                    data-name="${escapeHtml(row.name ?? row.employee_name ?? '')}"
                >
                    Select
                </button>
            `
        ]);
    });

    employeeTable.draw(false);
    employeeTable.columns.adjust().draw(false);
}

function loadEmployees() {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.employees,
        data: {
            search: $('#employeeModalSearch').val(),
            branch_id: $('#employeeFilterBranch').val(),
            department_id: $('#employeeFilterDepartment').val()
        },
        successCallback: function (response) {
            const payload = response?.data || {};
            hydrateEmployeeFilters(payload.branches || [], payload.departments || []);
            renderEmployees(payload.employees || []);
        },
        errorCallback: function () {
            renderEmployees([]);
        }
    });
}

function fetchResignation(id) {
    ajaxRequestSafe({
        method: 'GET',
        url: `${ROUTES.showBase}/${id}`,
        data: {},
        successCallback: function (response) {
            fillResignModal(response?.data || {});
            resignModalInstance?.show();
        },
        errorCallback: function () {
            showError('Failed', 'Unable to load record details.');
        }
    });
}

function saveResignation() {
    const resignId = $('#mResignId').val();
    const isUpdate = !!resignId;

    if (isUpdate && !PERMISSIONS.edit) {
        return;
    }

    if (!isUpdate && !PERMISSIONS.create) {
        return;
    }

    const payload = {
        employee_id: $('#mEmployeeId').val(),
        filing_date: $('#mFilingDate').val(),
        reason: $('#mReason').val(),
        effective_date: $('#mEffectiveDate').val(),
        remarks_id: $('#mRemarks').val(),
        clearance: $('#mClearance').val()
    };

    ajaxRequestSafe({
        method: 'POST',
        url: isUpdate ? `${ROUTES.updateBase}/${resignId}` : ROUTES.store,
        data: isUpdate ? { ...payload, _method: 'PUT' } : payload,
        successCallback: function (response) {
            showSuccess(
                isUpdate ? 'Updated!' : 'Saved!',
                response?.message || (isUpdate ? 'Record updated successfully.' : 'Record saved successfully.')
            );

            resignModalInstance?.hide();
            loadResignations();
        },
        errorCallback: function (xhr) {
            showError('Failed', getSaveErrorMessage(xhr));
        }
    });
}

function handleResignationAction(id, action) {
    if (!id || !PERMISSIONS.edit) {
        return;
    }

    const actionLabels = {
        approve: 'Approve Resignation',
        disapprove: 'Disapprove Resignation',
        cancel: 'Cancel Resignation'
    };

    const actionMessages = {
        approve: 'Approving this resignation will mark the employee as Inactive. Continue?',
        disapprove: 'Disapproving keeps the employee active and keeps this record in history.',
        cancel: 'Cancelling keeps the employee active and keeps this record in history.'
    };

    const actionUrls = {
        approve: `${ROUTES.approveBase}/${id}/approve`,
        disapprove: `${ROUTES.disapproveBase}/${id}/disapprove`,
        cancel: `${ROUTES.cancelBase}/${id}/cancel`
    };

    if (action === 'approve') {
        handleApproveResignationWithAccountabilities(id, actionUrls[action]);
        return;
    }

    if (typeof Swal === 'undefined') {
        if (!confirm(actionMessages[action] || 'Continue?')) {
            return;
        }

        submitResignationAction(actionUrls[action], {});
        return;
    }

    Swal.fire({
        icon: action === 'approve' ? 'warning' : 'question',
        title: actionLabels[action] || 'Confirm Action',
        text: actionMessages[action] || 'Continue?',
        input: 'textarea',
        inputLabel: 'Remarks',
        inputPlaceholder: 'Optional remarks...',
        showCancelButton: true,
        confirmButtonText: action === 'approve' ? 'Approve' : 'Continue',
        confirmButtonColor: action === 'approve' ? '#198754' : '#0d6efd'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        submitResignationAction(actionUrls[action], {
            remarks: result.value || ''
        });
    });
}

function handleApproveResignationWithAccountabilities(id, url) {
    if (typeof Swal === 'undefined') {
        if (confirm('Approving this resignation will mark the employee as Inactive. Continue?')) {
            submitResignationAction(url, {});
        }
        return;
    }

    Swal.fire({
        title: 'Checking accountabilities...',
        text: 'Please wait while the system checks issued items, vale, loans, and other pending records.',
        allowOutsideClick: false,
        didOpen: function () {
            Swal.showLoading();
        }
    });

    loadResignationAccountabilities(id)
        .done(function (response) {
            const data = response?.data || {};

            Swal.fire({
                icon: data.has_pending ? 'warning' : 'question',
                title: data.has_pending ? 'Pending Accountabilities Found' : 'Approve Resignation',
                html: renderAccountabilityPopup(data),
                input: 'textarea',
                inputLabel: 'Approval Remarks',
                inputPlaceholder: 'Optional remarks...',
                width: data.has_pending ? '850px' : '560px',
                showCancelButton: true,
                confirmButtonText: 'Approve and Mark Inactive',
                confirmButtonColor: '#198754'
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }

                submitResignationAction(url, {
                    remarks: result.value || ''
                });
            });
        })
        .fail(function (xhr) {
            showError('Failed', xhr.responseJSON?.message || 'Unable to check employee accountabilities.');
        });
}

function submitResignationAction(url, payload) {
    ajaxRequestSafe({
        method: 'POST',
        url,
        data: payload || {},
        successCallback: function (response) {
            showSuccess('Done!', response?.message || 'Action saved successfully.');
            loadResignations();
        },
        errorCallback: function (xhr) {
            showError('Failed', getSaveErrorMessage(xhr));
        }
    });
}
