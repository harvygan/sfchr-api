(function () {
    'use strict';

    var C = window.travelPassApprovalConfig;
    if (!C) return;

    var isProcessing = {};
    var currentRow = null;

    function url(template, id) {
        return template.replace('__ID__', id);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function badge(status) {
        var value = String(status || 'pending').toLowerCase();
        var color = value === 'approved' ? 'success' : (value === 'rejected' ? 'danger' : 'warning text-dark');
        return '<span class="badge bg-' + color + '">' + escapeHtml(value) + '</span>';
    }

    function moneyDate(value) {
        return escapeHtml(value || '-');
    }

    function money(value) {
        var amount = Number(value || 0);
        return amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function actions(row, modal) {
        if (!row || row.status !== 'pending') {
            return modal
                ? '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>'
                : '<button type="button" class="btn btn-sm btn-outline-primary btn-review" data-id="' + row.id + '"><i class="bi bi-eye"></i> View</button>';
        }

        if (modal) {
            return '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>' +
                '<button type="button" class="btn btn-outline-danger btn-reject" data-id="' + row.id + '"><i class="bi bi-x-circle"></i> Disapprove</button>' +
                '<button type="button" class="btn btn-success btn-approve" data-id="' + row.id + '"><i class="bi bi-check-circle"></i> Approve</button>';
        }

        return '<button type="button" class="btn btn-sm btn-outline-primary btn-review" data-id="' + row.id + '"><i class="bi bi-eye"></i> View</button>';
    }

    function renderDetails(row) {
        var passengers = (row.passengers || []).map(function (p, i) {
            return '<tr><td>' + (i + 1) + '</td><td>' + escapeHtml(p.name || '') + '</td><td>' + escapeHtml(p.position || '') + '</td><td>' + escapeHtml(p.signature || '') + '</td></tr>';
        }).join('');

        if (!passengers) {
            passengers = '<tr><td colspan="4" class="text-muted text-center">No passenger rows.</td></tr>';
        }

        return '<div class="row g-3">' +
            '<div class="col-md-6"><div class="text-muted">Employee</div><div class="fw-semibold">' + escapeHtml(row.employee ? row.employee.full_name || '' : '') + '</div></div>' +
            '<div class="col-md-3"><div class="text-muted">Travel Date</div><div class="fw-semibold">' + moneyDate(row.travel_date || row.created_at) + '</div></div>' +
            '<div class="col-md-3"><div class="text-muted">Status</div><div>' + badge(row.status) + '</div></div>' +
            '<div class="col-md-6"><div class="text-muted">Driver</div><div class="fw-semibold">' + escapeHtml(row.driver || '') + '</div></div>' +
            '<div class="col-md-6"><div class="text-muted">Vehicle & Plate #</div><div class="fw-semibold">' + escapeHtml(row.vehicle_plate || '') + '</div></div>' +
            '<div class="col-md-3"><div class="text-muted">Time Out</div><div class="fw-semibold">' + escapeHtml(row.time_out || '') + '</div></div>' +
            '<div class="col-md-3"><div class="text-muted">Time In</div><div class="fw-semibold">' + escapeHtml(row.time_in || '') + '</div></div>' +
            '<div class="col-12"><div class="text-muted">Purpose</div><div class="border rounded p-2 bg-light">' + escapeHtml(row.purpose || '') + '</div></div>' +
            '<div class="col-12"><div class="fw-semibold mb-2">Travel / Field Work Allowance</div><div class="border rounded p-3 bg-light">' +
                '<div class="row g-2">' +
                    '<div class="col-md-3"><div class="text-muted">Per diem allowance</div><div class="fw-semibold">' + (row.is_payrollable ? 'Yes' : 'No') + '</div></div>' +
                    '<div class="col-md-3"><div class="text-muted">Type</div><div class="fw-semibold">' + escapeHtml(String(row.allowance_type || 'none').replaceAll('_', ' ')) + '</div></div>' +
                    '<div class="col-md-3"><div class="text-muted">Rate</div><div class="fw-semibold">' + money(row.allowance_rate || 0) + '</div></div>' +
                    '<div class="col-md-3"><div class="text-muted">Days</div><div class="fw-semibold">' + escapeHtml(row.allowance_days || '') + '</div></div>' +
                    '<div class="col-md-4"><label class="form-label small text-muted mb-1">Final Allowance Amount</label><input type="number" step="0.01" min="0" class="form-control form-control-sm" id="tpApprovedAllowanceAmount" value="' + escapeHtml(row.approved_allowance_amount ?? row.allowance_amount ?? 0) + '"' + (!row.is_payrollable ? ' disabled' : '') + '></div>' +
                    '<div class="col-md-8"><label class="form-label small text-muted mb-1">Allowance Approval Remarks</label><input type="text" class="form-control form-control-sm" id="tpAllowanceApprovalRemarks" value="' + escapeHtml(row.allowance_approval_remarks || '') + '"' + (!row.is_payrollable ? ' disabled' : '') + '></div>' +
                    '<div class="col-12"><div class="text-muted">Remarks</div><div>' + escapeHtml(row.allowance_remarks || '-') + '</div></div>' +
                '</div>' +
            '</div></div>' +
            '<div class="col-12"><div class="fw-semibold mb-2">Passengers</div><div class="table-responsive"><table class="table table-sm table-bordered mb-0"><thead><tr><th>#</th><th>Name</th><th>Position</th><th>Signature</th></tr></thead><tbody>' + passengers + '</tbody></table></div></div>' +
            '</div>';
    }

    function notify(icon, title, message) {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            Swal.fire({ icon: icon, title: title, text: message, confirmButtonText: 'OK' });
            return;
        }
        window.alert(message);
    }

    function load() {
        $.get(C.list, function (response) {
            var table = $('#tpApprovalTable').DataTable();
            if (!table) return;
            table.clear();
            (response.data || []).forEach(function (x) {
                table.row.add([
                    escapeHtml(x.employee ? x.employee.full_name || '' : ''),
                    escapeHtml(x.travel_date || x.created_at || ''),
                    escapeHtml(x.driver || ''),
                    escapeHtml(x.vehicle_plate || ''),
                    escapeHtml(x.purpose || ''),
                    badge(x.status),
                    '<div class="d-flex gap-1 justify-content-center">' + actions(x, false) + '</div>'
                ]);
            });
            table.draw();
        }).fail(function (xhr) {
            notify('error', 'Unable to Load Travel Passes', xhr.responseJSON ? xhr.responseJSON.message : 'Please refresh and try again.');
        });
    }

    function submitAction(btn, actionUrl, data) {
        var id = btn.data('id');
        if (isProcessing[id]) return;
        isProcessing[id] = true;
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');
        $.post(url(actionUrl, id), data)
            .done(function (response) {
                notify('success', 'Travel Pass Updated', response.message || 'Action completed successfully.');
                $('#tpApprovalReviewModal').modal('hide');
                load();
            })
            .fail(function (xhr) {
                notify('error', 'Unable to Process Travel Pass', xhr.responseJSON ? xhr.responseJSON.message || 'Action failed.' : 'Action failed.');
            })
            .always(function () {
                isProcessing[id] = false;
                btn.prop('disabled', false).html(btn.hasClass('btn-approve') ? '<i class="bi bi-check-circle"></i> Approve' : '<i class="bi bi-x-circle"></i> Disapprove');
            });
    }

    function review(id) {
        $('#tpApprovalReviewBody').html('<div class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading request details...</div>');
        $('#tpApprovalReviewFooter').html('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>');
        $('#tpApprovalReviewModal').modal('show');

        $.get(url(C.show, id))
            .done(function (response) {
                currentRow = response.data || {};
                $('#tpApprovalReviewBody').html(renderDetails(currentRow));
                $('#tpApprovalReviewFooter').html(actions(currentRow, true));
            })
            .fail(function (xhr) {
                $('#tpApprovalReviewBody').html('<div class="alert alert-danger mb-0">' + escapeHtml(xhr.responseJSON ? xhr.responseJSON.message : 'Unable to load request details.') + '</div>');
            });
    }

    $(function () {
        $('#tpApprovalTable').DataTable({
            language: { emptyTable: 'No travel pass requests for approval.' },
            order: [[1, 'desc']]
        });

        $('#tpApprovalTable tbody').on('click', '.btn-review', function () {
            review($(this).data('id'));
        });

        $('#tpApprovalReviewModal').on('click', '.btn-approve', function () {
            var btn = $(this);
            if (typeof Swal === 'undefined') {
                if (window.confirm('Approve this travel pass?')) {
                    submitAction(btn, C.approve, {
                        _token: C.csrf,
                        approved_allowance_amount: $('#tpApprovedAllowanceAmount').val(),
                        allowance_approval_remarks: $('#tpAllowanceApprovalRemarks').val()
                    });
                }
                return;
            }
            Swal.fire({
                icon: 'question',
                title: 'Approve Travel Pass?',
                text: 'This will mark the request as approved.',
                showCancelButton: true,
                confirmButtonText: 'Approve'
            }).then(function (result) {
                if (result.isConfirmed) {
                    submitAction(btn, C.approve, {
                        _token: C.csrf,
                        approved_allowance_amount: $('#tpApprovedAllowanceAmount').val(),
                        allowance_approval_remarks: $('#tpAllowanceApprovalRemarks').val()
                    });
                }
            });
        });

        $('#tpApprovalReviewModal').on('click', '.btn-reject', function () {
            var btn = $(this);
            if (typeof Swal === 'undefined') {
                var reason = window.prompt('Enter rejection reason:');
                if (reason) submitAction(btn, C.reject, { _token: C.csrf, reason: reason });
                return;
            }
            Swal.fire({
                icon: 'warning',
                title: 'Reject Travel Pass?',
                input: 'textarea',
                inputLabel: 'Rejection reason',
                inputValidator: function (value) { return value ? undefined : 'A rejection reason is required.'; },
                showCancelButton: true,
                confirmButtonText: 'Disapprove',
                confirmButtonColor: '#dc3545'
            }).then(function (result) {
                if (result.isConfirmed) submitAction(btn, C.reject, { _token: C.csrf, reason: result.value });
            });
        });

        load();
    });
})();
