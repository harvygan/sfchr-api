const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let approvalTable = null;
let approvalModalInstance = null;
let isNoting = false;
let isDisapproving = false;

(function ($) {
    'use strict';

    function apiUrl(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function sendRequest(options) {
        const requestOptions = $.extend(true, {
            headers: {
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest'
            }
        }, options || {});

        return $.ajax(requestOptions);
    }

    function showAlert(icon, title, text) {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            Swal.fire(title, text, icon);
            return;
        }

        window.alert(text || title);
    }

    function confirmDisapproval() {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            return Swal.fire({
                icon: 'warning',
                title: 'Disapprove this official business request?',
                showCancelButton: true,
                confirmButtonText: 'Disapprove',
                cancelButtonText: 'Cancel'
            });
        }

        return Promise.resolve({
            isConfirmed: window.confirm('Disapprove this official business request?')
        });
    }

    function normalizeRows(response) {
        if (Array.isArray(response)) {
            return response;
        }

        if (Array.isArray(response?.data)) {
            return response.data;
        }

        if (Array.isArray(response?.data?.data)) {
            return response.data.data;
        }

        return [];
    }

    function time12(value) {
        if (!value) {
            return '';
        }

        const parts = String(value).split(':');

        if (parts.length < 2) {
            return value;
        }

        let hour = parseInt(parts[0], 10);
        const minute = parts[1];
        const suffix = hour >= 12 ? 'pm' : 'am';

        hour = hour % 12;
        if (hour === 0) {
            hour = 12;
        }

        return `${String(hour).padStart(2, '0')}:${minute} ${suffix}`;
    }

    function isPendingStatus(status) {
        const value = String(status || '').toLowerCase();
        return value.includes('pending') || value.includes('for approval');
    }

    function renderStatus(status) {
        const raw = status || 'Pending';
        const value = String(raw).toLowerCase();

        if (value === 'approved' || value === 'noted' || value.includes('noted')) {
            return '<span class="badge bg-success">' + escapeHtml(raw) + '</span>';
        }

        if (value.includes('disapproved')) {
            return '<span class="badge bg-danger">' + escapeHtml(raw) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(raw) + '</span>';
    }

    function canAct(row) {
        if (!PERMISSIONS.edit) {
            return false;
        }

        if (typeof row?.can_note !== 'undefined') {
            return !!Number(row.can_note);
        }

        if (typeof row?.can_approve !== 'undefined') {
            return !!Number(row.can_approve);
        }

        return isPendingStatus(row?.status);
    }

    function renderActions(row) {
        if (!PERMISSIONS.view) {
            return '';
        }

        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button" class="btn btn-outline-primary btn-sm oba-action-btn btn-view-ob" data-id="${escapeHtml(row.id)}" title="View official business request" aria-label="View official business request">
                    <i class="fas fa-eye" aria-hidden="true"></i>
                </button>
            </div>
        `;
    }

    function setActionState(row) {
        const actionable = canAct(row);

        $('#btnNoteOB').toggle(actionable);
        $('#btnDisapproveOB').toggle(actionable);
        $('#disapprove_reason').prop('disabled', !PERMISSIONS.edit || !actionable);
        $('.approval-allowance-input').prop('disabled', !PERMISSIONS.edit || !actionable);
    }

    function syncAllowanceFields() {
        const enabled = String($('#approval_is_payrollable').val() || '0') === '1';
        let type = String($('#approval_allowance_type').val() || 'none');

        if (enabled && type === 'none') {
            type = 'per_day';
            $('#approval_allowance_type').val(type);
        }

        $('.approval-allowance-field').toggle(enabled);
        $('#approval_allowance_amount').prop('readonly', type !== 'custom');

        if (!enabled || type === 'none') {
            $('#approval_allowance_rate, #approval_allowance_days, #approval_allowance_amount').val(type === 'none' ? '0' : '');
            return;
        }

        if (type === 'per_day') {
            const from = new Date(`${$('#view_travel_from').text()}T00:00:00`);
            const to = new Date(`${$('#view_travel_to').text()}T00:00:00`);
            const days = !Number.isNaN(from.getTime()) && !Number.isNaN(to.getTime()) && to >= from
                ? Math.floor((to - from) / 86400000) + 1
                : 0;
            if (!$('#approval_allowance_days').val() || Number($('#approval_allowance_days').val()) <= 0) {
                $('#approval_allowance_days').val(days || '');
            }
            $('#approval_allowance_amount').val((Number($('#approval_allowance_rate').val() || 0) * Number($('#approval_allowance_days').val() || 0)).toFixed(2));
        } else if (type === 'fixed') {
            $('#approval_allowance_days').val('1');
            $('#approval_allowance_amount').val(Number($('#approval_allowance_rate').val() || 0).toFixed(2));
        }
    }

    function clearModal() {
        $('#approval_ob_id').val('');
        $('#view_employee_name').text('');
        $('#view_employee_code').text('');
        $('#view_status').text('');
        $('#view_designation').text('');
        $('#view_department').text('');
        $('#view_branch').text('');
        $('#view_filing_date').text('');
        $('#view_travel_from').text('');
        $('#view_travel_to').text('');
        $('#view_noted_by').text('');
        $('#view_daily_schedule').empty();
        $('#view_daily_itineraries').empty();
        $('#view_purpose').text('');
        $('#approval_is_payrollable').val('0');
        $('#approval_allowance_type').val('none');
        $('#approval_allowance_rate').val('0');
        $('#approval_allowance_days').val('');
        $('#approval_allowance_amount').val('0');
        $('#approval_allowance_remarks').val('');
        syncAllowanceFields();
        $('#disapprove_reason').val('');
        $('#btnNoteOB').prop('disabled', false);
        $('#btnDisapproveOB').prop('disabled', false);
        isNoting = false;
        isDisapproving = false;
    }

    function fillModal(row) {
        $('#approval_ob_id').val(row.id || '');
        $('#view_employee_name').text(row.employee_name || '');
        $('#view_employee_code').text(row.employee_code || '');
        $('#view_designation').text(row.designation || '');
        $('#view_department').text(row.department || '');
        $('#view_branch').text(row.branch || '');
        $('#view_filing_date').text(row.filing_date || '');
        $('#view_travel_from').text(row.travel_from || '');
        $('#view_travel_to').text(row.travel_to || '');
        $('#view_noted_by').text(row.noted_by || '');
        const schedules = Array.isArray(row.daily_schedules) ? row.daily_schedules : [];
        $('#view_daily_schedule').html(`<div class="table-responsive"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Date</th><th>AM In</th><th>AM Out</th><th>PM In</th><th>PM Out</th></tr></thead><tbody>${schedules.map(function (day) {
            return `<tr><td>${escapeHtml(day.date || '')}</td><td>${escapeHtml(time12(day.am_in || '') || '—')}</td><td>${escapeHtml(time12(day.am_out || '') || '—')}</td><td>${escapeHtml(time12(day.pm_in || '') || '—')}</td><td>${escapeHtml(time12(day.pm_out || '') || '—')}</td></tr>`;
        }).join('')}</tbody></table></div>`);

        const itineraries = Array.isArray(row.itineraries) ? row.itineraries : [];
        $('#view_daily_itineraries').html(`<div class="table-responsive"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Date</th><th>From</th><th>To</th></tr></thead><tbody>${itineraries.map(function (route) {
            return `<tr><td>${escapeHtml(route.date || '')}</td><td>${escapeHtml(route.origin || '')}</td><td>${escapeHtml(route.destination || '')}</td></tr>`;
        }).join('')}</tbody></table></div>`);
        $('#view_purpose').text(row.purpose || '');
        $('#approval_is_payrollable').val(row.is_payrollable ? '1' : '0');
        $('#approval_allowance_type').val(row.allowance_type || 'none');
        $('#approval_allowance_rate').val(row.allowance_rate ?? '0');
        $('#approval_allowance_days').val(row.allowance_days ?? '');
        $('#approval_allowance_amount').val(row.allowance_amount ?? '0');
        $('#approval_allowance_remarks').val(row.allowance_remarks || '');
        syncAllowanceFields();
        $('#view_status').text(row.status || '');
        $('#disapprove_reason').val(row.reason || '');
        setActionState(row);
    }

    function drawRows(rows) {
        approvalTable.clear();

        rows.forEach(function (row, index) {
            approvalTable.row.add([
                index + 1,
                escapeHtml(row.employee_name || ''),
                escapeHtml(row.filing_date || ''),
                escapeHtml(row.travel_from || ''),
                escapeHtml(row.travel_to || ''),
                escapeHtml(row.purpose || ''),
                renderStatus(row.status),
                renderActions(row)
            ]);
        });

        approvalTable.draw();
    }

    function loadApprovals() {
        if (!PERMISSIONS.view) {
            approvalTable.clear().draw();
            return;
        }

        sendRequest({
            url: ROUTES.list,
            method: 'GET',
            dataType: 'json',
            cache: false,
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val(),
                status: $('#filterStatus').val()
            },
            success: function (response) {
                drawRows(normalizeRows(response));
            },
            error: function (xhr) {
                approvalTable.clear().draw();
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Failed to load approval records.');
            }
        });
    }

    function viewRecord(id) {
        if (!PERMISSIONS.view || !id) {
            return;
        }

        sendRequest({
            url: apiUrl(ROUTES.show, id),
            method: 'GET',
            dataType: 'json',
            cache: false,
            success: function (response) {
                fillModal(response?.data || {});
                approvalModalInstance.show();
            },
            error: function (xhr) {
                showAlert('error', 'Error', xhr.responseJSON?.message || 'Failed to load official business details.');
            }
        });
    }

    function noteRecord() {
        const id = $('#approval_ob_id').val();

        if (!PERMISSIONS.edit || !id || isNoting) {
            return;
        }

        Swal.fire({
            icon: 'question',
            title: 'Approve this official business request?',
            showCancelButton: true,
            confirmButtonText: 'Approve',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            isNoting = true;
            $('#btnNoteOB').prop('disabled', true);

            sendRequest({
                url: apiUrl(ROUTES.note, id),
                method: 'POST',
                dataType: 'json',
                data: {
                    _token: CSRF,
                    is_payrollable: $('#approval_is_payrollable').val(),
                    allowance_type: $('#approval_allowance_type').val(),
                    allowance_rate: $('#approval_allowance_rate').val(),
                    allowance_days: $('#approval_allowance_days').val(),
                    allowance_amount: $('#approval_allowance_amount').val(),
                    allowance_remarks: $('#approval_allowance_remarks').val()
                },
                success: function (response) {
                    if (response?.success || response?.status) {
                        approvalModalInstance.hide();
                        showAlert('success', 'Success', response.message || 'Official business approved successfully.');
                        loadApprovals();
                        return;
                    }

                        showAlert('error', 'Error', response?.message || 'Approval failed.');
                },
                error: function (xhr) {
                    showAlert('error', 'Error', xhr.responseJSON?.message || 'Approval failed.');
                },
                complete: function () {
                    isNoting = false;
                    $('#btnNoteOB').prop('disabled', false);
                }
            });
        });
    }

    function disapproveRecord() {
        const id = $('#approval_ob_id').val();

        if (!PERMISSIONS.edit || !id || isDisapproving) {
            return;
        }

        confirmDisapproval().then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            isDisapproving = true;
            $('#btnDisapproveOB').prop('disabled', true);

            sendRequest({
                url: apiUrl(ROUTES.disapprove, id),
                method: 'POST',
                dataType: 'json',
                data: {
                    _token: CSRF,
                    reason: $('#disapprove_reason').val()
                },
                success: function (response) {
                    if (response?.success || response?.status) {
                        approvalModalInstance.hide();
                        showAlert('success', 'Success', response.message || 'Disapproved successfully.');
                        loadApprovals();
                        return;
                    }

                    showAlert('error', 'Error', response?.message || 'Disapproval failed.');
                },
                error: function (xhr) {
                    showAlert('error', 'Error', xhr.responseJSON?.message || 'Disapproval failed.');
                },
                complete: function () {
                    isDisapproving = false;
                    $('#btnDisapproveOB').prop('disabled', false);
                }
            });
        });
    }

    function initDataTable() {
        approvalTable = $('#approvalTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
            dom: "<'dt-scroll'tr>",
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            language: {
                emptyTable: 'No official business approvals found.',
                info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                infoEmpty: 'Showing 0 to 0 of 0 entries',
                lengthMenu: '_MENU_ entries per page'
            },
            columnDefs: [
                { targets: [0, 2, 3, 4, 7], className: 'text-center' },
                { targets: 7, orderable: false, searchable: false }
            ]
        });
        window.LeaveCreditDataTableFooter?.bind(approvalTable);
    }

    function initSelect2() {
        if ($.fn.select2) {
            $('#filterStatus').select2({
                width: '100%',
                minimumResultsForSearch: Infinity
            });
        }
    }

    function initModal() {
        const modalElement = document.getElementById('approvalModal');

        if (modalElement) {
            approvalModalInstance = new bootstrap.Modal(modalElement);
        }
    }

    function bindEvents() {
        $('#approvalSearch').off('input.officialBusinessApproval').on('input.officialBusinessApproval', function () {
            approvalTable.search(this.value).draw();
        });

        $('#dateFrom, #dateTo').off('change.officialBusinessApproval').on('change.officialBusinessApproval', function () {
            loadApprovals();
        });

        $('#filterStatus').off('change.officialBusinessApproval').on('change.officialBusinessApproval', function () {
            loadApprovals();
        });

        $('#approvalTable tbody').off('click.officialBusinessApproval', '.btn-view-ob').on('click.officialBusinessApproval', '.btn-view-ob', function () {
            viewRecord($(this).data('id'));
        });

        $('#btnNoteOB').off('click.officialBusinessApproval').on('click.officialBusinessApproval', function () {
            noteRecord();
        });

        $('#btnDisapproveOB').off('click.officialBusinessApproval').on('click.officialBusinessApproval', function () {
            disapproveRecord();
        });

        $('.approval-allowance-input').off('input.officialBusinessApproval change.officialBusinessApproval')
            .on('input.officialBusinessApproval change.officialBusinessApproval', syncAllowanceFields);

        $('#approvalModal').off('hidden.bs.modal.officialBusinessApproval').on('hidden.bs.modal.officialBusinessApproval', function () {
            clearModal();
        });
    }

    $(function () {
        initModal();
        initDataTable();
        initSelect2();
        bindEvents();
        clearModal();
        loadApprovals();
    });
})(jQuery);
