(function () {
    'use strict';

    var C = window.travelPassApprovalConfig;
    if (!C) return;

    var isProcessing = {};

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
                var actions = '';
                if (x.status === 'pending') {
                    actions =
                        '<div class="d-flex gap-1 justify-content-center">' +
                            '<button class="btn btn-sm btn-success btn-approve" data-id="' + x.id + '"><i class="bi bi-check-circle"></i> Approve</button>' +
                            '<button class="btn btn-sm btn-danger btn-reject" data-id="' + x.id + '"><i class="bi bi-x-circle"></i> Reject</button>' +
                        '</div>';
                }
                table.row.add([
                    escapeHtml(x.employee ? x.employee.full_name || '' : ''),
                    escapeHtml(x.travel_date || x.created_at || ''),
                    escapeHtml(x.driver || ''),
                    escapeHtml(x.vehicle_plate || ''),
                    escapeHtml(x.purpose || ''),
                    badge(x.status),
                    actions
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
                load();
            })
            .fail(function (xhr) {
                notify('error', 'Unable to Process Travel Pass', xhr.responseJSON ? xhr.responseJSON.message || 'Action failed.' : 'Action failed.');
            })
            .always(function () {
                isProcessing[id] = false;
                btn.prop('disabled', false).html(btn.hasClass('btn-approve') ? '<i class="bi bi-check-circle"></i> Approve' : '<i class="bi bi-x-circle"></i> Reject');
            });
    }

    $(function () {
        $('#tpApprovalTable').DataTable({
            language: { emptyTable: 'No travel pass requests for approval.' },
            order: [[1, 'desc']]
        });

        $('#tpApprovalTable tbody').on('click', '.btn-approve', function () {
            var btn = $(this);
            if (typeof Swal === 'undefined') {
                if (window.confirm('Approve this travel pass?')) submitAction(btn, C.approve, { _token: C.csrf });
                return;
            }
            Swal.fire({
                icon: 'question',
                title: 'Approve Travel Pass?',
                text: 'This will mark the request as approved.',
                showCancelButton: true,
                confirmButtonText: 'Approve'
            }).then(function (result) {
                if (result.isConfirmed) submitAction(btn, C.approve, { _token: C.csrf });
            });
        });

        $('#tpApprovalTable tbody').on('click', '.btn-reject', function () {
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
                confirmButtonText: 'Reject',
                confirmButtonColor: '#dc3545'
            }).then(function (result) {
                if (result.isConfirmed) submitAction(btn, C.reject, { _token: C.csrf, reason: result.value });
            });
        });

        load();
    });
})();
