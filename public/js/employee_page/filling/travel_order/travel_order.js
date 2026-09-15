const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const DEFAULTS = CFG.defaults || {};

let travelTable = null;
let employeeModalTable = null;
let employeeModalInstance = null;
let travelModalInstance = null;
let itineraryModalInstance = null;
let itineraryEntryModalInstance = null;
let pickerTarget = null;

$(function () {
    const $travelForm = $('#travelForm');
    const $travelTable = $('#travelTable');
    const $travelTableBody = $('#travelTable tbody');
    const $employeeTable = $('#employeeModalTable');
    const $employeeTableBody = $('#employeeModalTable tbody');
    const $itineraryEntryForm = $('#itineraryEntryForm');
    const $itineraryTableBody = $('#itineraryTable tbody');

    const employeeModalEl = document.getElementById('employeeModal');
    const travelModalEl = document.getElementById('travelModal');
    const itineraryModalEl = document.getElementById('itineraryModal');
    const itineraryEntryModalEl = document.getElementById('itineraryEntryModal');

    if (employeeModalEl) {
        employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    }

    if (travelModalEl) {
        travelModalInstance = new bootstrap.Modal(travelModalEl);
    }

    if (itineraryModalEl) {
        itineraryModalInstance = new bootstrap.Modal(itineraryModalEl);
    }

    if (itineraryEntryModalEl) {
        itineraryEntryModalInstance = new bootstrap.Modal(itineraryEntryModalEl);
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

    function routeWithId(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function routeWithIds(template, id, itemId) {
        return String(template || '').replace('__ID__', id).replace('__ITEM__', itemId);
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

    function formatDisplayTime(value) {
        if (!value) return '';

        const text = String(value).trim();
        const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);

        if (!match) {
            return text;
        }

        let hour = parseInt(match[1], 10);
        const minute = match[2];
        const suffix = hour >= 12 ? 'pm' : 'am';

        hour = hour % 12;
        if (hour === 0) {
            hour = 12;
        }

        return `${String(hour).padStart(2, '0')}:${minute} ${suffix}`;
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

        const s2 = { width: '100%', dropdownAutoWidth: false };

        $('#empFilterBranch').select2({
            ...s2,
            placeholder: 'All Branch',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });

        $('#empFilterDepartment').select2({
            ...s2,
            placeholder: 'All Department',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });
    }

    function initTables() {
        travelTable = $travelTable.DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
            pageLength: 10,
            language: {
                emptyTable: 'No travel order found.'
            },
            columnDefs: [
                { targets: [3, 4, 5, 6], className: 'text-center' },
                { targets: [10], orderable: false, searchable: false, className: 'text-end' }
            ]
        });

        employeeModalTable = $employeeTable.DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: true,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
            pageLength: 10,
            language: {
                emptyTable: 'No employees found.'
            },
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-center' }
            ]
        });
    }

    function loadTravelOrders() {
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
                travelTable.clear();

                rows.forEach(function (row, index) {
                    travelTable.row.add([
                        index + 1,
                        escapeHtml(row.employee_name ?? ''),
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(formatDisplayTime(row.am_in ?? '')),
                        escapeHtml(formatDisplayTime(row.am_out ?? '')),
                        escapeHtml(formatDisplayTime(row.pm_in ?? '')),
                        escapeHtml(formatDisplayTime(row.pm_out ?? '')),
                        renderAllowance(row),
                        row.allowance_applied_to_payroll ? '<span class="badge bg-success">Applied</span>' : '<span class="badge bg-secondary">No</span>',
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                travelTable.draw(false);
            })
            .fail(function (xhr) {
                travelTable.clear().draw();
                Swal.fire('Error', getErrorMessage(xhr, 'An error occurred while loading travel orders.'), 'error');
            });
    }

    function renderStatus(status) {
        const value = String(status ?? '').toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value.includes('disapproved')) {
            return '<span class="badge bg-danger">' + escapeHtml(status) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(status ?? 'Filling') + '</span>';
    }

    function renderActions(row) {
        const editable = !!row.editable;

        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm btn-outline-success travel-action-btn btn-edit-travel ${editable ? '' : 'disabled'}"
                        data-id="${row.id}"
                        title="Edit"
                        ${editable ? '' : 'disabled'}>
                    <i class="fas fa-edit"></i>
                </button>

                <button type="button"
                        class="btn btn-sm btn-outline-primary travel-action-btn btn-itinerary-travel ${editable ? '' : 'disabled'}"
                        data-id="${row.id}"
                        title="Travel Itinerary"
                        ${editable ? '' : 'disabled'}>
                    <i class="fa-solid fa-plane"></i>
                </button>

                <button type="button"
                        class="btn btn-sm btn-outline-danger travel-action-btn btn-delete-travel ${editable ? '' : 'disabled'}"
                        data-id="${row.id}"
                        title="Delete"
                        ${editable ? '' : 'disabled'}>
                    <i class="fas fa-trash"></i>
                </button>

                <button type="button"
                        class="btn btn-sm btn-outline-success travel-action-btn btn-print-travel"
                        data-id="${row.id}"
                        title="Print">
                   <i class="bi bi-printer-fill"></i>
                </button>
            </div>
        `;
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
            .fail(function () {
                renderEmployees([]);
            });
    }

    function renderEmployees(rows) {
        employeeModalTable.clear();

        (Array.isArray(rows) ? rows : []).forEach(function (row, index) {
            employeeModalTable.row.add([
                index + 1,
                escapeHtml(row.code ?? ''),
                escapeHtml(row.employee_name ?? ''),
                escapeHtml(row.designation ?? ''),
                escapeHtml(row.department_name ?? ''),
                escapeHtml(row.branch_name ?? ''),
                `<button type="button"
                         class="btn btn-sm btn-outline-primary fw-semibold"
                         data-pick="1"
                         data-id="${escapeHtml(row.id)}"
                         data-name="${escapeHtml(row.employee_name ?? '')}">
                    Select
                 </button>`
            ]);
        });

        employeeModalTable.draw(false);
        employeeModalTable.columns.adjust().draw(false);
    }

    function editTravel(id) {
        ajaxRequest({
            url: routeWithId(ROUTES.show, id),
            method: 'GET'
        })
            .done(function (res) {
                const row = res?.data;

                if (!row) {
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                if (!row.editable) {
                    Swal.fire('Warning', 'This travel order can no longer be edited.', 'warning');
                    return;
                }

                $('#travel_id').val(row.id ?? '');
                $('#filing_date').val(row.filing_date ?? '');
                $('#purpose').val(row.purpose ?? '');
                $('#travel_from').val(row.travel_from ?? '');
                $('#travel_to').val(row.travel_to ?? '');
                $('#am_in').val(String(row.am_in ?? '').slice(0, 5));
                $('#am_out').val(String(row.am_out ?? '').slice(0, 5));
                $('#pm_in').val(String(row.pm_in ?? '').slice(0, 5));
                $('#pm_out').val(String(row.pm_out ?? '').slice(0, 5));
                $('#checked_by_id').val(row.checked_by_id ?? '');
                $('#checked_by').val(row.checked_by ?? '');
                $('#approved_by_id').val(row.approved_by_id ?? '');
                $('#approved_by').val(row.approved_by ?? '');
                $('#is_payrollable').val(row.is_payrollable ? '1' : '0');
                $('#allowance_type').val(row.allowance_type ?? 'none');
                $('#allowance_rate').val(row.allowance_rate ?? 0);
                $('#allowance_days').val(row.allowance_days ?? '');
                $('#allowance_amount').val(row.allowance_amount ?? 0);
                $('#allowance_remarks').val(row.allowance_remarks ?? '');
                updateTravelAllowancePreview();

                travelModalInstance.show();
            })
            .fail(function (xhr) {
                Swal.fire('Error', getErrorMessage(xhr, 'Unable to load record.'), 'error');
            });
    }

    function deleteTravel(id) {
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
                url: routeWithId(ROUTES.destroy, id),
                method: 'POST',
                data: {
                    _token: CSRF,
                    _method: 'DELETE'
                }
            })
                .done(function (res) {
                    if (res?.status || res?.success) {
                        Swal.fire({
                            icon: 'success',
                            title: res.message || 'Deleted successfully.',
                            timer: 1200,
                            showConfirmButton: false
                        });

                        loadTravelOrders();
                        return;
                    }

                    Swal.fire('Error', res?.message || 'Delete failed.', 'error');
                })
                .fail(function (xhr) {
                    Swal.fire('Error', getErrorMessage(xhr, 'Delete failed.'), 'error');
                });
        });
    }

    function openItineraryModal(id) {
        $('#itinerary_travel_order_id').val(id);
        loadItineraries(id);
        itineraryModalInstance.show();
    }

    function loadItineraries(id) {
        ajaxRequest({
            url: routeWithId(ROUTES.itineraries, id),
            method: 'GET'
        })
            .done(function (res) {
                let html = '';

                (res.data || []).forEach(function (row) {
                    html += `
                        <tr>
                            <td>${escapeHtml(row.datetravel ?? '')}</td>
                            <td>${escapeHtml(row.placevisit ?? '')}</td>
                            <td>${escapeHtml(formatDisplayTime(row.departime ?? ''))}</td>
                            <td>${escapeHtml(formatDisplayTime(row.arrivaltime ?? ''))}</td>
                            <td>${escapeHtml(row.meanstransport ?? '')}</td>
                            <td>${escapeHtml(row.transportation ?? '')}</td>
                            <td>${escapeHtml(row.allowance ?? '')}</td>
                            <td>${escapeHtml(row.totalamnt ?? '')}</td>
                            <td class="text-center">
                                <button type="button"
                                        class="btn btn-sm btn-outline-danger btn-delete-itinerary"
                                        data-travel-id="${id}"
                                        data-id="${row.id}"
                                        title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    `;
                });

                if (!html) {
                    html = `
                        <tr>
                            <td colspan="9" class="text-center text-muted">No itinerary records found.</td>
                        </tr>
                    `;
                }

                $itineraryTableBody.html(html);
            })
            .fail(function () {
                $itineraryTableBody.html(`
                    <tr>
                        <td colspan="9" class="text-center text-danger">Failed to load itineraries.</td>
                    </tr>
                `);
            });
    }

    function deleteItinerary(travelOrderId, itineraryId) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete itinerary?',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            ajaxRequest({
                url: routeWithIds(ROUTES.itineraryDestroy, travelOrderId, itineraryId),
                method: 'POST',
                data: {
                    _token: CSRF,
                    _method: 'DELETE'
                }
            })
                .done(function (res) {
                    if (res?.status || res?.success) {
                        loadItineraries(travelOrderId);

                        Swal.fire({
                            icon: 'success',
                            title: res.message || 'Travel itinerary deleted successfully.',
                            timer: 1200,
                            showConfirmButton: false
                        });
                        return;
                    }

                    Swal.fire('Error', res?.message || 'Delete failed.', 'error');
                })
                .fail(function (xhr) {
                    Swal.fire('Error', getErrorMessage(xhr, 'Delete failed.'), 'error');
                });
        });
    }

    function resetTravelForm() {
        if ($travelForm.length && $travelForm[0]) {
            $travelForm[0].reset();
        }

        $('#travel_id').val('');
        $('#filing_date').val(DEFAULTS.today || '');
        $('#travel_from').val(DEFAULTS.today || '');
        $('#travel_to').val(DEFAULTS.today || '');
        $('#am_in').val(DEFAULTS.amIn || '08:00');
        $('#am_out').val(DEFAULTS.amOut || '12:00');
        $('#pm_in').val(DEFAULTS.pmIn || '13:00');
        $('#pm_out').val(DEFAULTS.pmOut || '17:00');
        $('#checked_by_id').val('');
        $('#checked_by').val('');
        $('#approved_by_id').val('');
        $('#approved_by').val('');
        $('#purpose').val('');
        $('#employee_name').val(DEFAULTS.employeeName || '');
        $('#is_payrollable').val('0');
        $('#allowance_type').val('none');
        $('#allowance_rate').val('0');
        $('#allowance_days').val('');
        $('#allowance_amount').val('0');
        $('#allowance_remarks').val('');
        updateTravelAllowancePreview();
        pickerTarget = null;
        resetEmployeePickerFilters();
    }

    function resetItineraryEntryForm() {
        if ($itineraryEntryForm.length && $itineraryEntryForm[0]) {
            $itineraryEntryForm[0].reset();
        }

        $('#itinerary_id').val('');
        $('#departime').val('');
        $('#arrivaltime').val('');
    }

    function openTravelModal() {
        resetTravelForm();
        travelModalInstance.show();
    }

    function submitTravelForm() {
        const form = $travelForm[0];
        if (!employeeSubmitGuardBegin(form)) {
            return;
        }

        ajaxRequest({
            url: ROUTES.store,
            method: 'POST',
            data: $travelForm.serialize()
        })
            .done(function (res) {
                if (res?.status || res?.success) {
                    employeeSubmitGuardEnd(form);
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Travel order saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadTravelOrders();
                    travelModalInstance.hide();
                    resetTravelForm();
                    return;
                }

                employeeSubmitGuardEnd(form);
                Swal.fire('Error', res?.message || 'Failed to save travel order.', 'error');
            })
            .fail(function (xhr) {
                employeeSubmitGuardEnd(form);
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', getErrorMessage(xhr, 'Failed to save travel order.'), 'error');
            });
    }

    function submitItineraryForm() {
        const travelOrderId = $('#itinerary_travel_order_id').val();
        const form = $itineraryEntryForm[0];
        if (!employeeSubmitGuardBegin(form)) {
            return;
        }

        ajaxRequest({
            url: routeWithId(ROUTES.itineraryStore, travelOrderId),
            method: 'POST',
            data: $itineraryEntryForm.serialize()
        })
            .done(function (res) {
                if (res?.status || res?.success) {
                    employeeSubmitGuardEnd(form);
                    itineraryEntryModalInstance.hide();
                    resetItineraryEntryForm();
                    loadItineraries(travelOrderId);

                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Travel itinerary saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });
                    return;
                }

                employeeSubmitGuardEnd(form);
                Swal.fire('Error', res?.message || 'Failed to save itinerary.', 'error');
            })
            .fail(function (xhr) {
                employeeSubmitGuardEnd(form);
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', getErrorMessage(xhr, 'Failed to save itinerary.'), 'error');
            });
    }

    function bindEvents() {
        $('#travelSearch').on('keyup', function () {
            travelTable.search(this.value).draw();
        });

        $('#employeeModalSearch').on('keyup', function () {
            employeeModalTable.search(this.value).draw();
        });

        $('#dateFrom, #dateTo').on('change', function () {
            loadTravelOrders();
        });

        $('#btnAddTravel').on('click', function () {
            if (!PERMISSIONS.create) {
                return;
            }

            openTravelModal();
        });

        $('#btnPickCheckedBy').on('click', function () {
            pickerTarget = 'checked_by';
            resetEmployeePickerFilters();
            loadEmployees();
            employeeModalInstance.show();
        });

        $('#btnPickApprovedBy').on('click', function () {
            pickerTarget = 'approved_by';
            resetEmployeePickerFilters();
            loadEmployees();
            employeeModalInstance.show();
        });

        $('#empFilterBranch, #empFilterDepartment').on('change', function () {
            loadEmployees();
        });

        $('#btnClearCheckedBy').on('click', function () {
            $('#checked_by_id').val('');
            $('#checked_by').val('');
        });

        $('#btnClearApprovedBy').on('click', function () {
            $('#approved_by_id').val('');
            $('#approved_by').val('');
        });

        $('#btnNewTravel').on('click', function () {
            resetTravelForm();
            $('#purpose').focus();
        });

        $('.travel-allowance-input').on('change keyup', function () {
            updateTravelAllowancePreview();
        });

        $('#btnAddItineraryRow').on('click', function () {
            resetItineraryEntryForm();
            $('#datetravel').val($('#travel_from').val() || DEFAULTS.today || '');
            itineraryEntryModalInstance.show();
        });

        $employeeTableBody.on('click', 'button[data-pick="1"]', function () {
            const id = $(this).data('id');
            const name = decodeHtml($(this).data('name'));

            if (pickerTarget === 'checked_by') {
                $('#checked_by_id').val(id);
                $('#checked_by').val(name);
            }

            if (pickerTarget === 'approved_by') {
                $('#approved_by_id').val(id);
                $('#approved_by').val(name);
            }

            employeeModalInstance.hide();
        });

        $travelTableBody.on('click', '.btn-edit-travel', function () {
            if (!PERMISSIONS.edit) {
                return;
            }

            editTravel($(this).data('id'));
        });

        $travelTableBody.on('click', '.btn-delete-travel', function () {
            if (!PERMISSIONS.delete) {
                return;
            }

            deleteTravel($(this).data('id'));
        });

        $travelTableBody.on('click', '.btn-itinerary-travel', function () {
            if (!PERMISSIONS.edit) {
                return;
            }

            openItineraryModal($(this).data('id'));
        });

        $travelTableBody.on('click', '.btn-print-travel', function () {
            if (!PERMISSIONS.download) {
                return;
            }

            const id = $(this).data('id');
            if (window.travelOrderPrint && typeof window.travelOrderPrint.open === 'function') {
                window.travelOrderPrint.open(id);
                return;
            }

            window.open(routeWithId(ROUTES.print, id), '_blank', 'noopener');
        });

        $itineraryTableBody.on('click', '.btn-delete-itinerary', function () {
            if (!PERMISSIONS.delete) {
                return;
            }

            deleteItinerary($(this).data('travel-id'), $(this).data('id'));
        });

        $travelForm.on('submit', function (e) {
            e.preventDefault();

            if (!PERMISSIONS.create && !PERMISSIONS.edit) {
                return;
            }

            submitTravelForm();
        });

        $itineraryEntryForm.on('submit', function (e) {
            e.preventDefault();

            if (!PERMISSIONS.edit) {
                return;
            }

            submitItineraryForm();
        });

        $(employeeModalEl).on('shown.bs.modal', function () {
            employeeModalTable.columns.adjust().draw(false);
        });
    }

    initTables();
    initEmployeePickerFilters();
    bindEvents();
    resetTravelForm();

    if (PERMISSIONS.view) {
        loadTravelOrders();
    }
});

function renderAllowance(row) {
    if (!row.is_payrollable) {
        return '<span class="text-muted">None</span>';
    }

    const amount = Number(row.final_allowance_amount ?? row.allowance_amount ?? 0);
    const type = String(row.allowance_type || 'custom').replaceAll('_', ' ');
    const safeType = String(type)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    return `<div><span class="fw-semibold">${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span><br><small class="text-muted text-capitalize">${safeType}</small></div>`;
}

function updateTravelAllowancePreview() {
    const enabled = $('#is_payrollable').val() === '1';
    const type = $('#allowance_type').val() || 'none';
    const rate = Number($('#allowance_rate').val() || 0);
    const days = Number($('#allowance_days').val() || 0);
    let amount = Number($('#allowance_amount').val() || 0);

    $('.travel-allowance-field').toggle(enabled);

    if (!enabled) {
        $('#allowance_type').val('none');
        $('#allowance_rate').val('0');
        $('#allowance_days').val('');
        $('#allowance_amount').val('0');
        return;
    }

    if (type === 'per_day') {
        amount = rate * days;
        $('#allowance_amount').val(amount.toFixed(2)).prop('readonly', true);
        $('#allowance_days').prop('disabled', false);
    } else if (type === 'fixed' || type === 'per_travel_order') {
        $('#allowance_amount').val(rate.toFixed(2)).prop('readonly', true);
        $('#allowance_days').prop('disabled', true);
    } else if (type === 'custom') {
        $('#allowance_amount').prop('readonly', false);
        $('#allowance_days').prop('disabled', false);
    } else {
        $('#allowance_amount').val('0').prop('readonly', true);
        $('#allowance_days').prop('disabled', true);
    }
}
