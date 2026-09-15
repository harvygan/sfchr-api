const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const DEFAULTS = CFG.defaults || {};

let ocTable = null;
let ocModalInstance = null;

$(function () {
    const $ocForm = $('#ocForm');
    const $ocTable = $('#ocTable');
    const $ocTableBody = $('#ocTable tbody');
    const ocModalEl = document.getElementById('ocModal');

    if (ocModalEl) {
        ocModalInstance = new bootstrap.Modal(ocModalEl);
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

    function getErrorMessage(xhr, fallback) {
        return xhr?.responseJSON?.message || fallback;
    }

    function showError(message) {
        $('#ocErrorBox').removeClass('d-none').html(escapeHtml(message));
    }

    function clearError() {
        $('#ocErrorBox').addClass('d-none').html('');
    }

    function showValidationErrors(xhr) {
        const errors = xhr?.responseJSON?.errors || {};
        const firstKey = Object.keys(errors)[0];

        if (firstKey && Array.isArray(errors[firstKey]) && errors[firstKey][0]) {
            showError(errors[firstKey][0]);
            return true;
        }

        return false;
    }

    function resetForm() {
        clearError();
        $('#claim_id').val('');
        $('#filing_date').val(DEFAULTS.today || '');
        $('#employee_name').val('');
        $('#accomplishment').val('');
        $('#inclusive_date').val('');
        $('#inclusive_hours').val('');
        $('#filed_by').val('');
        $('#immediate_superior').val('');
        $('#hrad').val('');
        $('#approved_by').val('');
        $('#claim_department_approver_label').text('Department Approver');
        $('#claim_legacy_hrad_item, #claim_legacy_approved_by_item').show();
        $('#btnSubmitClaim').prop('disabled', false);
        $('#accomplishment').prop('readonly', false);
        $('#filing_date').prop('readonly', false);
    }

    function initTable() {
        ocTable = $ocTable.DataTable({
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
                emptyTable: 'No overtime claim found.'
            },
            columnDefs: [
                { targets: [7], orderable: false, searchable: false, className: 'text-end' }
            ]
        });
    }

    function renderStatus(status) {
        const raw = String(status ?? '').toLowerCase();

        if (raw === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (raw === 'for approval') {
            return '<span class="badge bg-warning text-dark">For Approval</span>';
        }

        if (raw === 'for claim') {
            return '<span class="badge bg-primary">For Claim</span>';
        }

        if (raw === 'deleted') {
            return '<span class="badge bg-danger">Deleted</span>';
        }

        return '<span class="badge bg-secondary">' + escapeHtml(status ?? 'Unknown') + '</span>';
    }

    function renderActions(row) {
        let buttons = '<div class="d-flex justify-content-end gap-1">';

        if (PERMISSIONS.download) {
            buttons += `<a class="btn btn-sm btn-outline-primary oc-action-btn" target="_blank" href="${apiUrl(ROUTES.print, row.id)}" title="Print"><i class="bi bi-printer"></i></a>`;
        }

        if (PERMISSIONS.edit && row.is_claim_editable) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-success oc-action-btn btn-claim-oc"
                        data-id="${row.id}"
                        title="Claim">
                    <i class="bi bi-send"></i>
                </button>
            `;
        } else {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-secondary oc-action-btn"
                        disabled
                        title="Not editable">
                    <i class="bi bi-check2-circle"></i>
                </button>
            `;
        }

        if (PERMISSIONS.delete && row.can_delete) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-danger oc-action-btn btn-delete-oc"
                        data-id="${row.id}"
                        title="Delete">
                    <i class="fas fa-trash"></i>
                </button>
            `;
        }

        buttons += '</div>';

        return buttons;
    }

    function loadOTClaims() {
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
                ocTable.clear();

                rows.forEach(function (row, index) {
                    ocTable.row.add([
                        index + 1,
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(row.inclusive_date ?? ''),
                        escapeHtml(row.inclusive_hours ?? ''),
                        escapeHtml(row.target ?? ''),
                        escapeHtml(row.accomplishment ?? ''),
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                ocTable.draw(false);
            })
            .fail(function (xhr) {
                ocTable.clear().draw();
                Swal.fire('Error', getErrorMessage(xhr, 'An error occurred while loading overtime claims.'), 'error');
            });
    }

    function openClaimModal(id) {
        clearError();

        ajaxRequest({
            url: apiUrl(ROUTES.modal, id),
            method: 'GET'
        })
            .done(function (res) {
                const row = res?.data;

                if (!row) {
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                $('#claim_id').val(row.id ?? '');
                $('#filing_date').val(row.filing_date ?? '');
                $('#employee_name').val(row.employee_name ?? '');
                $('#accomplishment').val(row.accomplishment ?? '');
                $('#inclusive_date').val(row.inclusive_date ?? '');
                $('#inclusive_hours').val(row.inclusive_hours ?? '');
                $('#filed_by').val(row.filed_by ?? '');
                $('#immediate_superior').val(row.immediate_superior ?? '');
                $('#hrad').val(row.hrad ?? '');
                $('#approved_by').val(row.approved_by ?? '');
                const isDepartmentWorkflow = Boolean(row.is_department_approver_workflow);
                $('#claim_department_approver_label').text(isDepartmentWorkflow ? 'Department Approver' : 'Immediate Superior');
                $('#claim_legacy_hrad_item, #claim_legacy_approved_by_item').toggle(!isDepartmentWorkflow);

                if (!row.is_claim_editable) {
                    $('#btnSubmitClaim').prop('disabled', true);
                    $('#accomplishment').prop('readonly', true);
                    $('#filing_date').prop('readonly', true);
                    showError('This overtime claim can no longer be edited.');
                } else {
                    $('#btnSubmitClaim').prop('disabled', false);
                    $('#accomplishment').prop('readonly', false);
                    $('#filing_date').prop('readonly', false);
                }

                ocModalInstance.show();
            })
            .fail(function (xhr) {
                Swal.fire('Error', getErrorMessage(xhr, 'Unable to load record.'), 'error');
            });
    }

    function submitClaim() {
        const id = $('#claim_id').val();
        clearError();
        const form = $ocForm[0];
        if (!employeeSubmitGuardBegin(form)) {
            return;
        }

        ajaxRequest({
            url: apiUrl(ROUTES.claim, id),
            method: 'POST',
            data: {
                _token: CSRF,
                filing_date: $('#filing_date').val(),
                accomplishment: $('#accomplishment').val()
            }
        })
            .done(function (res) {
                if (res?.status || res?.success) {
                    employeeSubmitGuardEnd(form);
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Overtime claim submitted successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    ocModalInstance.hide();
                    loadOTClaims();
                } else {
                    employeeSubmitGuardEnd(form);
                    showError(res?.message || 'Failed to submit overtime claim.');
                }
            })
            .fail(function (xhr) {
                employeeSubmitGuardEnd(form);
                if (xhr.status === 422 && showValidationErrors(xhr)) {
                    return;
                }

                showError(getErrorMessage(xhr, 'Failed to submit overtime claim.'));
            });
    }

    function deleteOC(id) {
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
                url: apiUrl(ROUTES.destroy, id),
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

                        loadOTClaims();
                    } else {
                        Swal.fire('Error', res?.message || 'Delete failed.', 'error');
                    }
                })
                .fail(function (xhr) {
                    Swal.fire('Error', getErrorMessage(xhr, 'Delete failed.'), 'error');
                });
        });
    }

    function bindEvents() {
        $('#ocSearch').on('keyup', function () {
            ocTable.search(this.value).draw();
        });

        $('#dateFrom, #dateTo').on('change', function () {
            loadOTClaims();
        });

        $ocTableBody.on('click', '.btn-claim-oc', function () {
            if (!PERMISSIONS.edit) {
                return;
            }

            openClaimModal($(this).data('id'));
        });

        $ocTableBody.on('click', '.btn-delete-oc', function () {
            if (!PERMISSIONS.delete) {
                return;
            }

            deleteOC($(this).data('id'));
        });

        $ocForm.on('submit', function (e) {
            e.preventDefault();

            if (!PERMISSIONS.create && !PERMISSIONS.edit) {
                return;
            }

            submitClaim();
        });

        $(ocModalEl).on('hidden.bs.modal', function () {
            resetForm();
        });
    }

    initTable();
    bindEvents();
    resetForm();

    if (PERMISSIONS.view) {
        loadOTClaims();
    }
});
