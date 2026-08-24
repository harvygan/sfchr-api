const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const DEFAULTS = CFG.defaults || {};

let obTable = null;
let employeeModalTable = null;
let employeeModalInstance = null;
let obModalInstance = null;
let pickerTarget = null;

$(function () {
    const $obForm = $('#obForm');
    const $obTable = $('#obTable');
    const $employeeModalTable = $('#employeeModalTable');
    const $obTableBody = $('#obTable tbody');
    const $employeeTableBody = $('#employeeModalTable tbody');

    const obModalEl = document.getElementById('obModal');
    const employeeModalEl = document.getElementById('employeeModal');

    if (obModalEl) {
        obModalInstance = new bootstrap.Modal(obModalEl);
    }

    if (employeeModalEl) {
        employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    }

    function ajaxRequest(options) {
        return $.ajax({
            url: options.url || '',
            type: options.method || options.type || 'GET',
            data: options.data || {},
            headers: {
                'X-CSRF-TOKEN': CSRF,
                ...(options.headers || {})
            }
        });
    }

    function apiUrl(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function decodeHtml(str) {
        return $('<div>').html(str ?? '').text();
    }

    function getErrorMessage(xhr, fallback) {
        return xhr?.responseJSON?.message || fallback;
    }

    function showError(message, title = 'Error') {
        Swal.fire(title, message, 'error');
    }

    function showValidationErrors(xhr) {
        const errors = xhr?.responseJSON?.errors || {};
        const firstKey = Object.keys(errors)[0];

        if (firstKey && Array.isArray(errors[firstKey]) && errors[firstKey][0]) {
            Swal.fire('Validation Error', errors[firstKey][0], 'warning');
            return true;
        }

        return false;
    }

    function time12(value) {
        if (!value) {
            return '';
        }

        const parts = String(value).split(':');

        if (parts.length < 2) {
            return value;
        }

        let h = parseInt(parts[0], 10);
        const m = parts[1];
        const ampm = h >= 12 ? 'pm' : 'am';

        h = h % 12;
        if (h === 0) {
            h = 12;
        }

        return `${String(h).padStart(2, '0')}:${m} ${ampm}`;
    }

    function resetEmployeePickerFilters() {
        $('#employeeModalSearch').val('');
        $('#empFilterBranch').val('');
        $('#empFilterDepartment').val('');

        if ($.fn.select2) {
            $('#empFilterBranch').trigger('change.select2');
            $('#empFilterDepartment').trigger('change.select2');
        }
    }

    function initEmployeePickerFilters() {
        if (!$.fn.select2) {
            return;
        }

        const baseConfig = {
            width: '100%',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        };

        $('#empFilterBranch').select2({
            ...baseConfig,
            placeholder: 'All Branch'
        });

        $('#empFilterDepartment').select2({
            ...baseConfig,
            placeholder: 'All Department'
        });
    }

    function initTables() {
        const dtDom = "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

        obTable = $obTable.DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: dtDom,
            pageLength: 10,
            language: {
                emptyTable: 'No official business record found.'
            },
            columnDefs: [
                { targets: [3, 4, 5, 6], className: 'text-center' },
                { targets: [8], orderable: false, searchable: false, className: 'text-end' }
            ]
        });

        employeeModalTable = $employeeModalTable.DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: true,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: dtDom,
            pageLength: 10,
            language: {
                emptyTable: 'No employees found.'
            },
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-center' }
            ]
        });
    }

    function renderStatus(status) {
        const raw = status ?? 'For approval of immediate superior';
        const value = String(raw).trim().toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value === 'pending') {
            return '<span class="badge bg-warning text-dark">Pending</span>';
        }

        if (value === 'disapproved' || value === 'rejected' || value.includes('disapproved')) {
            return '<span class="badge bg-danger">Disapproved</span>';
        }

        return `<div class="status-text text-muted">${escapeHtml(raw)}</div>`;
    }

    function renderActions(row) {
        let buttons = '';

        if (PERMISSIONS.edit && row.can_edit) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-success ob-action-btn btn-edit-ob"
                        data-id="${row.id}"
                        title="Edit">
                    <i class="fas fa-edit"></i>
                </button>
            `;
        }

        if (PERMISSIONS.delete && row.can_delete) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-danger ob-action-btn btn-delete-ob"
                        data-id="${row.id}"
                        title="Delete">
                    <i class="fas fa-trash"></i>
                </button>
            `;
        }

        if (PERMISSIONS.print) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-primary ob-action-btn btn-print-ob"
                        data-id="${row.id}"
                        title="Print Official Business">
                    <i class="bi bi-printer"></i>
                </button>
            `;
        }

        if (String(row.status || '').toLowerCase().includes('disapproved')) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-danger ob-action-btn btn-view-ob-reason"
                        data-id="${row.id}"
                        title="View disapproval reason">
                    <i class="bi bi-chat-left-text"></i>
                </button>
            `;
        }

        if (!buttons) {
            buttons = '<span class="text-muted small">No action</span>';
        }

        return `<div class="d-flex justify-content-end gap-1">${buttons}</div>`;
    }

    function renderEmployees(rows) {
        employeeModalTable.clear();

        (Array.isArray(rows) ? rows : []).forEach(function (r, i) {
            const empId = r.id ?? r.employee_id ?? '';
            const code = r.code ?? r.emp_code ?? r.id_number ?? '';
            const name = r.employee_name ?? r.name ?? '';
            const desig = r.designation ?? r.position ?? '';
            const dept = r.department_name ?? r.department ?? '';
            const br = r.branch_name ?? r.branch ?? '';
            const isSelf = String(empId) === String(DEFAULTS.employeeId || '');

            employeeModalTable.row.add([
                i + 1,
                escapeHtml(code),
                escapeHtml(name),
                escapeHtml(desig),
                escapeHtml(dept),
                escapeHtml(br),
                `
                    <button type="button"
                            class="btn btn-sm ${isSelf ? 'btn-outline-secondary' : 'btn-outline-primary'} fw-semibold"
                            data-pick="1"
                            data-id="${escapeHtml(empId)}"
                            data-name="${escapeHtml(name)}"
                            ${isSelf ? 'disabled title="You cannot select yourself as Approved By."' : ''}>
                        ${isSelf ? 'Self' : 'Select'}
                    </button>
                `
            ]);
        });

        employeeModalTable.draw(false);
        employeeModalTable.columns.adjust().draw(false);
    }

    function loadOfficialBusiness() {
        ajaxRequest({
            url: ROUTES.list,
            method: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            }
        })
            .done(function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];

                obTable.clear();

                rows.forEach(function (row, index) {
                    obTable.row.add([
                        index + 1,
                        escapeHtml(row.employee_name ?? ''),
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(time12(row.am_in ?? '')),
                        escapeHtml(time12(row.am_out ?? '')),
                        escapeHtml(time12(row.pm_in ?? '')),
                        escapeHtml(time12(row.pm_out ?? '')),
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                obTable.draw(false);
            })
            .fail(function (xhr) {
                obTable.clear().draw();
                showError(getErrorMessage(xhr, 'An error occurred while loading official business.'));
            });
    }

    function loadEmployees() {
        ajaxRequest({
            url: ROUTES.employees,
            method: 'GET',
            data: {
                branch_id: $('#empFilterBranch').val(),
                department_id: $('#empFilterDepartment').val()
            }
        })
            .done(function (res) {
                renderEmployees(res?.data || []);
            })
            .fail(function (xhr) {
                renderEmployees([]);
                showError(getErrorMessage(xhr, 'Failed to load employee list.'));
            });
    }

    function resetOBForm() {
        if ($obForm.length && $obForm[0]) {
            $obForm[0].reset();
        }

        $('#ob_id').val('');
        $('#filing_date').val(DEFAULTS.today || '');
        $('#travel_from').val(DEFAULTS.today || '');
        $('#travel_to').val(DEFAULTS.today || '');
        $('#am_in').val(DEFAULTS.amIn || '08:00');
        $('#am_out').val(DEFAULTS.amOut || '12:00');
        $('#pm_in').val(DEFAULTS.pmIn || '13:00');
        $('#pm_out').val(DEFAULTS.pmOut || '17:00');
        $('#noted_by_id').val(DEFAULTS.supervisorId || '');
        $('#noted_by').val(DEFAULTS.supervisorName || '');
        $('#employee_name').val(DEFAULTS.employeeName || '');
        $('#purpose').val('');
        $('#destination_from').val('');
        $('#destination').val('');
        $('#obIsPayrollable').val('0');
        $('#obAllowanceType').val('none');
        $('#obAllowanceRate').val('0');
        $('#obAllowanceDays').val('');
        $('#obAllowanceAmount').val('0');
        $('#obAllowanceRemarks').val('');
        syncAllowanceFields();
        pickerTarget = null;

        resetEmployeePickerFilters();
    }

    function openOBModal() {
        resetOBForm();
        $('#obModalLabel').text('Official Business');
        obModalInstance.show();
    }

    function daysBetweenInclusive(from, to) {
        if (!from || !to) return 0;
        const start = new Date(`${from}T00:00:00`);
        const end = new Date(`${to}T00:00:00`);
        if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) return 0;
        return Math.floor((end - start) / 86400000) + 1;
    }

    function syncAllowanceFields() {
        const enabled = String($('#obIsPayrollable').val() || '0') === '1';
        let type = String($('#obAllowanceType').val() || 'none');
        // Choosing Yes should immediately expose the normal per-day workflow.
        // The user enters the rate (and dates determine the days); the amount is
        // calculated automatically below.
        if (enabled && type === 'none') {
            type = 'per_day';
            $('#obAllowanceType').val(type);
        }
        $('.ob-allowance-field').toggle(enabled);
        $('#obAllowanceAmount').prop('readonly', type !== 'custom');
        if (!enabled || type === 'none') {
            $('#obAllowanceRate, #obAllowanceDays, #obAllowanceAmount').val(type === 'none' ? '0' : '');
            return;
        }
        if (type === 'per_day') {
            const days = daysBetweenInclusive($('#travel_from').val(), $('#travel_to').val());
            if (!$('#obAllowanceDays').val() || Number($('#obAllowanceDays').val()) <= 0) $('#obAllowanceDays').val(days || '');
            $('#obAllowanceAmount').val((Number($('#obAllowanceRate').val() || 0) * Number($('#obAllowanceDays').val() || 0)).toFixed(2));
        } else if (type === 'fixed') {
            $('#obAllowanceDays').val('1');
            $('#obAllowanceAmount').val(Number($('#obAllowanceRate').val() || 0).toFixed(2));
        }
    }

    function editOB(id) {
        ajaxRequest({
            url: apiUrl(ROUTES.show, id),
            method: 'GET'
        })
            .done(function (res) {
                const row = res?.data;

                if (!row) {
                    showError('Record not found.');
                    return;
                }

                if (row.can_edit === false) {
                    Swal.fire('Warning', 'This official business record can no longer be edited.', 'warning');
                    return;
                }

                $('#ob_id').val(row.id ?? '');
                $('#filing_date').val(row.filing_date ?? '');
                $('#purpose').val(row.purpose ?? '');
                $('#destination_from').val(row.destination_from ?? '');
                $('#destination').val(row.destination ?? '');
                $('#travel_from').val(row.travel_from ?? '');
                $('#travel_to').val(row.travel_to ?? '');
                $('#am_in').val(String(row.am_in ?? '').slice(0, 5));
                $('#am_out').val(String(row.am_out ?? '').slice(0, 5));
                $('#pm_in').val(String(row.pm_in ?? '').slice(0, 5));
                $('#pm_out').val(String(row.pm_out ?? '').slice(0, 5));
                $('#noted_by_id').val(row.noted_by_id ?? '');
                $('#noted_by').val(row.noted_by ?? '');
                $('#employee_name').val(row.employee_name ?? DEFAULTS.employeeName ?? '');
                $('#obIsPayrollable').val(row.is_payrollable ? '1' : '0');
                $('#obAllowanceType').val(row.allowance_type ?? 'none');
                $('#obAllowanceRate').val(row.allowance_rate ?? '0');
                $('#obAllowanceDays').val(row.allowance_days ?? '');
                $('#obAllowanceAmount').val(row.allowance_amount ?? '0');
                $('#obAllowanceRemarks').val(row.allowance_remarks ?? '');
                syncAllowanceFields();

                $('#obModalLabel').text('Edit Official Business');
                obModalInstance.show();
            })
            .fail(function (xhr) {
                showError(getErrorMessage(xhr, 'Unable to load record.'));
            });
    }

    function viewDisapprovalReason(id) {
        ajaxRequest({
            url: apiUrl(ROUTES.show, id),
            method: 'GET'
        })
            .done(function (res) {
                const reason = String(res?.data?.reason || '').trim();

                if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Disapproved',
                        text: reason || 'No disapproval reason was provided.'
                    });
                    return;
                }

                window.alert(reason || 'No disapproval reason was provided.');
            })
            .fail(function (xhr) {
                showError(getErrorMessage(xhr, 'Unable to load the disapproval reason.'));
            });
    }

    function submitOBForm() {
        if (String($('#noted_by_id').val() || '') === String(DEFAULTS.employeeId || '')) {
            Swal.fire('Invalid Approved By', 'Please select a different employee as Approved By.', 'warning');
            return;
        }

        ajaxRequest({
            url: ROUTES.store,
            method: 'POST',
            data: $obForm.serialize()
        })
            .done(function (res) {
                if (!(res?.status || res?.success)) {
                    showError(res?.message || 'Failed to save official business.');
                    return;
                }

                Swal.fire({
                    icon: 'success',
                    title: res.message || 'Official business saved successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });

                loadOfficialBusiness();
                obModalInstance.hide();
                resetOBForm();
            })
            .fail(function (xhr) {
                if (xhr.status === 422 && showValidationErrors(xhr)) {
                    return;
                }

                showError(getErrorMessage(xhr, 'Failed to save official business.'));
            });
    }

    function deleteOB(id) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete record?',
            text: 'This action cannot be undone.',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            ajaxRequest({
                url: apiUrl(ROUTES.delete, id),
                method: 'POST',
                data: {
                    _token: CSRF,
                    _method: 'DELETE'
                }
            })
                .done(function (res) {
                    if (!(res?.status || res?.success)) {
                        showError(res?.message || 'Delete failed.');
                        return;
                    }

                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Deleted successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadOfficialBusiness();
                })
                .fail(function (xhr) {
                    showError(getErrorMessage(xhr, 'Delete failed.'));
                });
        });
    }

    function bindEvents() {
        $('#obSearch').on('keyup', function () {
            obTable.search($(this).val()).draw();
        });

        $('#employeeModalSearch').on('keyup', function () {
            employeeModalTable.search($(this).val()).draw();
        });

        $('#dateFrom, #dateTo').on('change', function () {
            loadOfficialBusiness();
        });

        $('#btnAddOB').on('click', function () {
            if (!PERMISSIONS.create) {
                return;
            }

            openOBModal();
        });

        $('#btnPickNotedBy').on('click', function () {
            pickerTarget = 'noted_by';
            resetEmployeePickerFilters();
            loadEmployees();
            employeeModalInstance.show();
        });

        $('#empFilterBranch, #empFilterDepartment').on('change', function () {
            loadEmployees();
        });

        $('#btnClearNotedBy').on('click', function () {
            $('#noted_by_id').val('');
            $('#noted_by').val('');
        });

        $('#btnNewOB').on('click', function () {
            resetOBForm();
            $('#purpose').focus();
        });

        $employeeTableBody.on('click', 'button[data-pick="1"]', function () {
            const id = $(this).data('id');
            const name = decodeHtml($(this).data('name'));

            if (pickerTarget === 'noted_by') {
                $('#noted_by_id').val(id);
                $('#noted_by').val(name);
            }

            employeeModalInstance.hide();
        });

        $obTableBody.on('click', '.btn-edit-ob', function () {
            if (!PERMISSIONS.edit) {
                return;
            }

            editOB($(this).data('id'));
        });

        $obTableBody.on('click', '.btn-delete-ob', function () {
            if (!PERMISSIONS.delete) {
                return;
            }

            deleteOB($(this).data('id'));
        });

        $obTableBody.on('click', '.btn-print-ob', function () {
            if (!PERMISSIONS.print) {
                return;
            }

            window.openPrintPreview(apiUrl(ROUTES.print, $(this).data('id')), 'Official Business Preview');
        });

        $obTableBody.on('click', '.btn-view-ob-reason', function () {
            viewDisapprovalReason($(this).data('id'));
        });

        $obForm.on('submit', function (e) {
            e.preventDefault();

            if (!PERMISSIONS.create && !PERMISSIONS.edit) {
                return;
            }

            submitOBForm();
        });

        $('.ob-allowance-input').on('change keyup', syncAllowanceFields);
        $('#travel_from, #travel_to').on('change', syncAllowanceFields);

        $(employeeModalEl).on('shown.bs.modal', function () {
            employeeModalTable.columns.adjust().draw(false);
        });

        $(obModalEl).on('hidden.bs.modal', function () {
            resetOBForm();
        });
    }

    initTables();
    initEmployeePickerFilters();
    bindEvents();
    resetOBForm();

    if (PERMISSIONS.view) {
        loadOfficialBusiness();
    }
});
