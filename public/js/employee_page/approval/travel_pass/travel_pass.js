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
        var label = value === 'rejected'
            ? 'Disapproved'
            : value.charAt(0).toUpperCase() + value.slice(1);
        return '<span class="badge rounded-pill bg-' + color + '">' + escapeHtml(label) + '</span>';
    }

    function normalizedDate(value) {
        var raw = String(value || '').trim();
        if (!raw) return null;

        // Laravel serializes a date cast as UTC midnight; format it in the app timezone.
        var normalized = raw.replace(/\.(\d{3})\d+(?=Z|[+-]\d{2}:?\d{2}$)/, '.$1');
        var date = new Date(normalized);
        return Number.isNaN(date.getTime()) ? null : date;
    }

    function dateParts(value) {
        var raw = String(value || '').trim();
        var dateOnly = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (dateOnly) return { year: dateOnly[1], month: dateOnly[2], day: dateOnly[3] };

        var date = normalizedDate(raw);
        if (!date) return null;

        var parts = new Intl.DateTimeFormat('en-US', {
            timeZone: C.timezone || 'Asia/Manila',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit'
        }).formatToParts(date).reduce(function (result, part) {
            if (part.type !== 'literal') result[part.type] = part.value;
            return result;
        }, {});

        return { year: parts.year, month: parts.month, day: parts.day };
    }

    function formatDate(value) {
        var parts = dateParts(value);
        return parts ? parts.month + '/' + parts.day + '/' + parts.year : String(value || '—');
    }

    function dateSortKey(value) {
        var parts = dateParts(value);
        return parts ? parts.year + '-' + parts.month + '-' + parts.day : String(value || '');
    }

    function dateCell(value) {
        var display = formatDate(value);
        return { display: display, filter: display, sort: dateSortKey(value), type: dateSortKey(value) };
    }

    function formatTime(value) {
        var raw = String(value || '').trim();
        var match = raw.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);
        if (!match) return raw || '—';

        var hour = Number(match[1]);
        var suffix = hour >= 12 ? 'PM' : 'AM';
        hour = hour % 12 || 12;
        return String(hour).padStart(2, '0') + ':' + match[2] + ' ' + suffix;
    }

    function infoItem(label, value) {
        return '<div class="tp-info-item"><span class="tp-info-label">' + escapeHtml(label) + '</span><div class="tp-info-value">' + escapeHtml(value || '—') + '</div></div>';
    }

    function closeAction() {
        return '<button type="button" class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Close</button>';
    }

    function actions(row, inModal) {
        if (!inModal) {
            return '<button type="button" class="btn btn-sm btn-outline-primary tp-review-btn btn-review" data-id="' + escapeHtml(row.id) + '" title="View travel pass details" aria-label="View travel pass details"><i class="fas fa-eye" aria-hidden="true"></i></button>';
        }

        var isPending = String(row && row.status || '').toLowerCase() === 'pending';
        var buttons = '';
        if (isPending && C.canReject) {
            buttons += '<button type="button" class="btn btn-outline-danger approval-decision-btn approval-decision-disapprove btn-reject" data-id="' + escapeHtml(row.id) + '"><i class="fas fa-ban" aria-hidden="true"></i> Disapprove</button>';
        }
        if (isPending && C.canApprove) {
            buttons += '<button type="button" class="btn btn-success approval-decision-btn approval-decision-approve btn-approve" data-id="' + escapeHtml(row.id) + '"><i class="fas fa-check" aria-hidden="true"></i> Approve</button>';
        }
        return buttons + closeAction();
    }

    function renderPassengers(passengers) {
        var rows = (passengers || []).map(function (passenger, index) {
            return '<tr>' +
                '<td>' + (index + 1) + '</td>' +
                '<td>' + escapeHtml(passenger.name || '—') + '</td>' +
                '<td>' + escapeHtml(passenger.position || '—') + '</td>' +
                '<td>' + escapeHtml(passenger.signature || '—') + '</td>' +
                '</tr>';
        }).join('');

        if (!rows) {
            return '<div class="tp-passengers-empty">No passengers were included in this request.</div>';
        }

        return '<div class="tp-passengers-table-wrap"><table class="table table-sm align-middle tp-passengers-table"><thead><tr><th>#</th><th>Passenger</th><th>Position</th><th>Signature</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
    }

    function renderDetails(row) {
        var employeeName = row.employee ? row.employee.full_name || '' : '';
        var travelDate = formatDate(row.travel_date || row.created_at);
        var rejectionNote = row.rejection_reason
            ? '<div class="tp-rejection-note"><strong>Disapproval reason</strong><br>' + escapeHtml(row.rejection_reason) + '</div>'
            : '';

        return '<div class="tp-review-content">' +
            '<section class="tp-request-summary" aria-label="Travel pass request summary">' +
                '<div class="tp-request-icon"><i class="fas fa-user" aria-hidden="true"></i></div>' +
                '<div class="tp-request-identity">' +
                    '<span class="tp-request-eyebrow">Travel Pass Request</span>' +
                    '<h3>' + escapeHtml(employeeName || 'Employee') + '</h3>' +
                    '<p class="tp-request-meta">Travel date · ' + escapeHtml(travelDate) + '</p>' +
                '</div>' +
                '<div class="tp-request-status"><span class="tp-request-status-label">Status</span>' + badge(row.status) + '</div>' +
            '</section>' +
            '<div class="tp-review-grid">' +
                '<section class="tp-review-card">' +
                    '<div class="tp-review-card-head"><span class="tp-review-card-icon"><i class="fas fa-route" aria-hidden="true"></i></span><div><h6>Travel Details</h6><small>Vehicle and travel schedule</small></div></div>' +
                    '<div class="tp-review-card-body"><div class="tp-info-grid">' +
                        infoItem('Travel Date', travelDate) +
                        infoItem('Driver', row.driver) +
                        infoItem('Vehicle & Plate', row.vehicle_plate) +
                        infoItem('Time Out', formatTime(row.time_out)) +
                        infoItem('Time In', formatTime(row.time_in)) +
                    '</div></div>' +
                '</section>' +
                '<section class="tp-review-card">' +
                    '<div class="tp-review-card-head"><span class="tp-review-card-icon"><i class="fas fa-file-alt" aria-hidden="true"></i></span><div><h6>Purpose</h6><small>Reason for the trip</small></div></div>' +
                    '<div class="tp-review-card-body"><div class="tp-purpose-value">' + escapeHtml(row.purpose || 'No purpose provided.') + '</div>' + rejectionNote + '</div>' +
                '</section>' +
            '</div>' +
            '<section class="tp-review-card">' +
                '<div class="tp-review-card-head"><span class="tp-review-card-icon"><i class="fas fa-users" aria-hidden="true"></i></span><div><h6>Passengers</h6><small>People included in this travel request</small></div></div>' +
                '<div class="tp-review-card-body">' + renderPassengers(row.passengers) + '</div>' +
            '</section>' +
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
        $.get(C.list, {
            from: $('#tpTravelDateFrom').val(),
            to: $('#tpTravelDateTo').val(),
            status: $('#tpApprovalStatus').val()
        }, function (response) {
            var table = $('#tpApprovalTable').DataTable();
            if (!table) return;
            table.clear();
            (response.data || []).forEach(function (row) {
                var travelDate = row.travel_date || row.created_at || '';
                table.row.add([
                    escapeHtml(row.employee ? row.employee.full_name || '' : ''),
                    dateCell(travelDate),
                    escapeHtml(row.driver || '—'),
                    escapeHtml(row.vehicle_plate || '—'),
                    escapeHtml(row.purpose || '—'),
                    badge(row.status),
                    actions(row, false)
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
        btn.prop('disabled', true).attr('aria-busy', 'true').html('<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span class="visually-hidden">Processing</span>');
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
                btn.prop('disabled', false).attr('aria-busy', 'false').html(btn.hasClass('btn-approve')
                    ? '<i class="fas fa-check" aria-hidden="true"></i> Approve'
                    : '<i class="fas fa-ban" aria-hidden="true"></i> Disapprove');
            });
    }

    function review(id) {
        $('#tpApprovalReviewBody').html('<div class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading travel pass details...</div>');
        $('#tpApprovalReviewFooter').html(closeAction());
        $('#tpApprovalReviewModal').modal('show');

        $.get(url(C.show, id))
            .done(function (response) {
                var row = response.data || {};
                $('#tpApprovalReviewBody').html(renderDetails(row));
                $('#tpApprovalReviewFooter').html(actions(row, true));
            })
            .fail(function (xhr) {
                var message = xhr.responseJSON ? xhr.responseJSON.message : 'Unable to load request details.';
                $('#tpApprovalReviewBody').html('<div class="alert alert-danger mb-0">' + escapeHtml(message) + '</div>');
            });
    }

    $(function () {
        if ($.fn.select2 && !$('#tpApprovalStatus').hasClass('select2-hidden-accessible')) {
            $('#tpApprovalStatus').select2({
                width: '100%',
                minimumResultsForSearch: Infinity
            });
        }

        var table = $('#tpApprovalTable').DataTable({
            pageLength: 10,
            dom: "<'dt-scroll't>",
            responsive: false,
            autoWidth: false,
            ordering: false,
            language: { emptyTable: 'No travel pass requests assigned to you.' },
            columns: [
                { data: 0 },
                {
                    data: 1,
                    render: function (value, type) {
                        if (value && typeof value === 'object') return value[type] || value.display || '';
                        return value;
                    }
                },
                { data: 2 },
                { data: 3 },
                { data: 4 },
                { data: 5, orderable: false },
                { data: 6, orderable: false, searchable: false }
            ]
        });
        window.LeaveCreditDataTableFooter?.bind(table);

        $('#tpApprovalSearch').on('input', function () {
            table.search(this.value).draw();
        });

        $('#tpTravelDateFrom, #tpTravelDateTo, #tpApprovalStatus').on('change', load);

        $('#tpApprovalTable tbody').on('click', '.btn-review', function () {
            review($(this).data('id'));
        });

        $('#tpApprovalReviewModal').on('click', '.btn-approve', function () {
            var btn = $(this);
            if (typeof Swal === 'undefined') {
                if (window.confirm('Approve this travel pass?')) {
                    submitAction(btn, C.approve, { _token: C.csrf });
                }
                return;
            }
            Swal.fire({
                icon: 'question',
                title: 'Approve Travel Pass?',
                text: 'This will mark the request as approved.',
                showCancelButton: true,
                confirmButtonText: 'Approve',
                confirmButtonColor: '#198754'
            }).then(function (result) {
                if (result.isConfirmed) submitAction(btn, C.approve, { _token: C.csrf });
            });
        });

        $('#tpApprovalReviewModal').on('click', '.btn-reject', function () {
            var btn = $(this);
            if (typeof Swal === 'undefined') {
                var reason = window.prompt('Enter disapproval reason:');
                if (reason) submitAction(btn, C.reject, { _token: C.csrf, reason: reason });
                return;
            }
            Swal.fire({
                icon: 'warning',
                title: 'Disapprove Travel Pass?',
                input: 'textarea',
                inputLabel: 'Disapproval Reason',
                inputValidator: function (value) { return value ? undefined : 'A disapproval reason is required.'; },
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
