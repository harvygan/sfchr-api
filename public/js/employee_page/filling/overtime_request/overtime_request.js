const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const DEFAULTS = CFG.defaults || {};

let otTable = null;
let employeeModalTable = null;
let employeeModalInstance = null;
let otModalInstance = null;
let pickerTarget = null;
let nextSegmentIndex = 0;

$(function () {
    const $otForm = $('#otForm');
    const $otTable = $('#otTable');
    const $otTableBody = $('#otTable tbody');
    const $employeeTable = $('#employeeModalTable');
    const $employeeTableBody = $('#employeeModalTable tbody');

    const employeeModalEl = document.getElementById('employeeModal');
    const otModalEl = document.getElementById('otModal');

    if (employeeModalEl) {
        employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    }

    if (otModalEl) {
        otModalInstance = new bootstrap.Modal(otModalEl);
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

    function padNumber(value) {
        return String(value).padStart(2, '0');
    }

    function formatLocalDateTime(date) {
        if (!(date instanceof Date) || Number.isNaN(date.getTime())) {
            return '';
        }

        return [
            date.getFullYear(),
            padNumber(date.getMonth() + 1),
            padNumber(date.getDate())
        ].join('-') + 'T' + [
            padNumber(date.getHours()),
            padNumber(date.getMinutes())
        ].join(':');
    }

    function addHours(value, hours) {
        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return '';
        }

        date.setHours(date.getHours() + hours);
        return formatLocalDateTime(date);
    }

    function defaultSegmentStart() {
        const today = DEFAULTS.today || new Date().toISOString().slice(0, 10);
        return `${today}T17:00`;
    }

    function defaultSegmentEnd() {
        return addHours(defaultSegmentStart(), 1);
    }

    function addOtSegment(start = '', end = '') {
        const template = document.getElementById('otSegmentTemplate');
        const $container = $('#otSegments');

        if (!template || !$container.length) {
            return;
        }

        const index = nextSegmentIndex++;
        const html = template.innerHTML.replaceAll('__INDEX__', index);
        const $row = $(html);

        $row.find('.ot-segment-start').val(start || defaultSegmentStart());
        $row.find('.ot-segment-end').val(end || addHours(start || defaultSegmentStart(), 1));
        $container.append($row);

        syncInclusiveDatesFromSegments();
    }

    function clearOtSegments() {
        $('#otSegments').empty();
        nextSegmentIndex = 0;
    }

    function segmentValues() {
        return $('#otSegments .ot-segment-row').map(function () {
            return {
                start: $(this).find('.ot-segment-start').val(),
                end: $(this).find('.ot-segment-end').val()
            };
        }).get();
    }

    function syncInclusiveDatesFromSegments() {
        const ranges = segmentValues()
            .filter((range) => range.start && range.end);

        if (!ranges.length) {
            return;
        }

        const starts = ranges.map((range) => range.start.slice(0, 10)).sort();
        const ends = ranges.map((range) => range.end.slice(0, 10)).sort();

        $('#inclusive_from').val(starts[0]);
        $('#inclusive_to').val(ends[ends.length - 1]);
    }

    function ensureOneOtSegment() {
        if (!$('#otSegments .ot-segment-row').length) {
            addOtSegment();
        }
    }

    function nextOtSegmentDefaults() {
        const ranges = segmentValues().filter((range) => range.end);
        const lastEnd = ranges.length ? ranges[ranges.length - 1].end : '';
        const start = lastEnd || defaultSegmentStart();

        return {
            start,
            end: addHours(start, 1) || defaultSegmentEnd()
        };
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
        otTable = $otTable.DataTable({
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
                emptyTable: 'No overtime request found.'
            },
            columnDefs: [
                { targets: [5], orderable: false, searchable: false, className: 'text-end' }
            ]
        });

        if ($employeeTable.length) {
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
    }

    function loadOTRequests() {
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
                otTable.clear();

                rows.forEach(function (row, index) {
                    otTable.row.add([
                        index + 1,
                        escapeHtml(row.filling_date ?? ''),
                        escapeHtml((row.inclusive_from ?? '') + ((row.inclusive_to ?? '') ? ' - ' + row.inclusive_to : '')),
                        escapeHtml(row.purpose ?? ''),
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                otTable.draw(false);
            })
            .fail(function (xhr) {
                otTable.clear().draw();
                Swal.fire('Error', getErrorMessage(xhr, 'An error occurred while loading overtime requests.'), 'error');
            });
    }

    function renderStatus(status) {
        const raw = status ?? 'For approval of immediate superior';
        const value = String(raw).toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value.includes('disapproved') || value.includes('rejected')) {
            return '<span class="badge bg-danger">' + escapeHtml(raw) + '</span>';
        }

        if (value.includes('hrad')) {
            return '<span class="badge bg-info text-dark">' + escapeHtml(raw) + '</span>';
        }

        if (value.includes('approving authority')) {
            return '<span class="badge bg-primary">' + escapeHtml(raw) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(raw) + '</span>';
    }

    function renderActions(row) {
        let html = '<div class="d-flex justify-content-end gap-1">';

        if (PERMISSIONS.download) html += `
            <button type="button"
                    class="btn btn-sm btn-outline-success ot-action-btn btn-print-ot"
                    data-id="${row.id}"
                    title="Print">
                <i class="bi bi-printer-fill"></i>
            </button>
        `;

        if (PERMISSIONS.edit && row.can_edit) {
            html += `
                <button type="button"
                        class="btn btn-sm btn-outline-success ot-action-btn btn-edit-ot"
                        data-id="${row.id}"
                        title="Edit">
                    <i class="fas fa-edit"></i>
                </button>
            `;
        }

        if (PERMISSIONS.delete && row.can_delete) {
            html += `
                <button type="button"
                        class="btn btn-sm btn-outline-danger ot-action-btn btn-delete-ot"
                        data-id="${row.id}"
                        title="Delete">
                    <i class="fas fa-trash"></i>
                </button>
            `;
        }

        html += '</div>';

        return html;
    }

    function loadEmployees() {
        if (!employeeModalTable) {
            return;
        }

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
                Swal.fire('Error', getErrorMessage(xhr, 'Failed to load employee list.'), 'error');
            });
    }

    function renderEmployees(rows) {
        if (!employeeModalTable) {
            return;
        }

        employeeModalTable.clear();

        (Array.isArray(rows) ? rows : []).forEach(function (row, index) {
            const isSelf = String(row.id || '') === String(DEFAULTS.employeeId || '');
            employeeModalTable.row.add([
                index + 1,
                escapeHtml(row.code ?? ''),
                escapeHtml(row.employee_name ?? ''),
                escapeHtml(row.designation ?? ''),
                escapeHtml(row.department_name ?? ''),
                escapeHtml(row.branch_name ?? ''),
                `<button type="button"
                         class="btn btn-sm ${isSelf ? 'btn-outline-secondary' : 'btn-outline-primary'} fw-semibold"
                         data-pick="1"
                         data-id="${escapeHtml(row.id)}"
                         data-name="${escapeHtml(row.employee_name ?? '')}"
                         ${isSelf ? 'disabled title="You cannot select yourself as approver."' : ''}>
                    ${isSelf ? 'Self' : 'Select'}
                 </button>`
            ]);
        });

        employeeModalTable.draw(false);
        employeeModalTable.columns.adjust().draw(false);
    }

    function editOT(id) {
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

                if (row.can_edit === false) {
                    Swal.fire('Warning', 'This overtime request can no longer be edited.', 'warning');
                    return;
                }

                $('#ot_id').val(row.id ?? '');
                $('#filing_date').val(row.filling_date ?? '');
                $('#purpose').val(row.purpose ?? '');
                $('#inclusive_from').val(row.inclusive_from ?? '');
                $('#inclusive_to').val(row.inclusive_to ?? '');
                clearOtSegments();
                const segments = Array.isArray(row.segments) ? row.segments : [];

                if (segments.length) {
                    segments.forEach(function (segment) {
                        addOtSegment(segment.start ?? '', segment.end ?? '');
                    });
                } else {
                    addOtSegment(row.ot_start_at ?? '', row.ot_end_at ?? '');
                }

                $('#target_accomplishment').val(row.target_accomplishment ?? '');

                $('#filed_by_id').val(row.filed_by_id ?? DEFAULTS.employeeId);
                $('#filed_by').val(row.filed_by ?? DEFAULTS.employeeName);

                $('#immediate_superior_id').val(row.immediate_superior_id ?? '');
                $('#immediate_superior').val(row.immediate_superior ?? '');

                $('#hrad_id').val(row.hrad_id ?? '');
                $('#hrad').val(row.hrad ?? '');

                $('#approved_by_id').val(row.approved_by_id ?? '');
                $('#approved_by').val(row.approved_by ?? '');

                otModalInstance?.show();
            })
            .fail(function (xhr) {
                Swal.fire('Error', getErrorMessage(xhr, 'Unable to load record.'), 'error');
            });
    }

    function deleteOT(id) {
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
                url: routeWithId(ROUTES.delete, id),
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

                        loadOTRequests();
                        return;
                    }

                    Swal.fire('Error', res?.message || 'Delete failed.', 'error');
                })
                .fail(function (xhr) {
                    Swal.fire('Error', getErrorMessage(xhr, 'Delete failed.'), 'error');
                });
        });
    }

    function resetOTForm() {
        if ($otForm.length && $otForm[0]) {
            $otForm[0].reset();
        }

        $('#ot_id').val('');
        $('#filing_date').val(DEFAULTS.today || '');
        $('#inclusive_from').val(DEFAULTS.today || '');
        $('#inclusive_to').val(DEFAULTS.today || '');
        clearOtSegments();
        addOtSegment(defaultSegmentStart(), defaultSegmentEnd());
        $('#target_accomplishment').val('');

        $('#filed_by_id').val(DEFAULTS.employeeId || '');
        $('#filed_by').val(DEFAULTS.employeeName || '');

        $('#immediate_superior_id').val(
            String(DEFAULTS.supervisorId || '') === String(DEFAULTS.employeeId || '')
                ? ''
                : (DEFAULTS.supervisorId || '')
        );
        $('#immediate_superior').val(DEFAULTS.supervisorName || '');

        $('#hrad_id').val(
            String(DEFAULTS.hrHeadId || '') === String(DEFAULTS.employeeId || '')
                ? ''
                : (DEFAULTS.hrHeadId || '')
        );
        $('#hrad').val(DEFAULTS.hrHeadName || '');

        $('#approved_by_id').val('');
        $('#approved_by').val('');
        $('#purpose').val('');

        resetEmployeePickerFilters();
        pickerTarget = null;
    }

    function openOTModal() {
        resetOTForm();
        otModalInstance?.show();
    }

    function submitOTForm() {
        const selectedApprover = $('#approved_by_id').val();

        if (!selectedApprover) {
            Swal.fire('Missing Approver', 'Please select the final approver.', 'warning');
            return;
        }

        if (String(selectedApprover) === String(DEFAULTS.employeeId || '')) {
            Swal.fire('Invalid Approver', 'Please select an approver that is different from yourself.', 'warning');
            return;
        }

        ensureOneOtSegment();
        syncInclusiveDatesFromSegments();

        ajaxRequest({
            url: ROUTES.store,
            method: 'POST',
            data: $otForm.serialize()
        })
            .done(function (res) {
                if (res?.status || res?.success) {
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Overtime request saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadOTRequests();
                    otModalInstance?.hide();
                    resetOTForm();
                    return;
                }

                Swal.fire('Error', res?.message || 'Failed to save overtime request.', 'error');
            })
            .fail(function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', getErrorMessage(xhr, 'Failed to save overtime request.'), 'error');
            });
    }

    function bindEvents() {
        $('#otSearch').on('keyup', function () {
            otTable.search(this.value).draw();
        });

        $('#employeeModalSearch').on('keyup', function () {
            if (employeeModalTable) {
                employeeModalTable.search(this.value).draw();
            }
        });

        $('#dateFrom, #dateTo').on('change', function () {
            loadOTRequests();
        });

        $('#btnAddOT').on('click', function () {
            if (!PERMISSIONS.create) {
                return;
            }

            openOTModal();
        });

        $('#btnAddOtSegment').on('click', function () {
            const next = nextOtSegmentDefaults();
            addOtSegment(next.start, next.end);
        });

        $('#otSegments').on('click', '.ot-segment-remove', function () {
            const $rows = $('#otSegments .ot-segment-row');

            if ($rows.length <= 1) {
                Swal.fire('Required', 'At least one OT time range is required.', 'warning');
                return;
            }

            $(this).closest('.ot-segment-row').remove();
            syncInclusiveDatesFromSegments();
        });

        $('#otSegments').on('change', '.ot-segment-start, .ot-segment-end', function () {
            syncInclusiveDatesFromSegments();
        });

        $('#btnPickApprovedBy').on('click', function () {
            pickerTarget = 'approved_by';
            resetEmployeePickerFilters();
            loadEmployees();
            employeeModalInstance?.show();
        });

        $('#empFilterBranch, #empFilterDepartment').on('change', function () {
            loadEmployees();
        });

        $('#btnClearApprovedBy').on('click', function () {
            $('#approved_by_id').val('');
            $('#approved_by').val('');
        });

        $('#btnNewOT').on('click', function () {
            resetOTForm();
            $('#purpose').focus();
        });

        $employeeTableBody.on('click', 'button[data-pick="1"]', function () {
            const id = $(this).data('id');
            const name = decodeHtml($(this).data('name'));

            if (pickerTarget === 'approved_by') {
                $('#approved_by_id').val(id);
                $('#approved_by').val(name);
            }

            employeeModalInstance?.hide();
        });

        $otTableBody.on('click', '.btn-edit-ot', function () {
            if (!PERMISSIONS.edit) {
                return;
            }

            editOT($(this).data('id'));
        });

        $otTableBody.on('click', '.btn-delete-ot', function () {
            if (!PERMISSIONS.delete) {
                return;
            }

            deleteOT($(this).data('id'));
        });

        $otTableBody.on('click', '.btn-print-ot', function () {
            window.openPrintPreview(routeWithId(ROUTES.print, $(this).data('id')), 'Overtime Request Form Preview');
        });

        $otForm.on('submit', function (e) {
            e.preventDefault();

            if (!PERMISSIONS.create && !PERMISSIONS.edit) {
                return;
            }

            submitOTForm();
        });

        if (employeeModalEl) {
            $(employeeModalEl).on('shown.bs.modal', function () {
                employeeModalTable?.columns.adjust().draw(false);
            });
        }

        if (otModalEl) {
            $(otModalEl).on('hidden.bs.modal', function () {
                resetOTForm();
            });
        }
    }

    initTables();

    if ($employeeTable.length) {
        initEmployeePickerFilters();
    }

    bindEvents();

    if ($otForm.length) {
        resetOTForm();
    }

    if (PERMISSIONS.view) {
        loadOTRequests();
    }
});
