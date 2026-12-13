(function () {
    'use strict';
    var C = window.travelPassConfig;
    if (!C) return;
    function notify(icon, title, message) {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            Swal.fire({ icon: icon, title: title, text: message, confirmButtonText: 'OK' });
            return;
        }
        window.alert(message);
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
        var label = value === 'rejected' ? 'Disapproved' : value;
        return '<span class="badge bg-' + color + '">' + escapeHtml(label) + '</span>';
    }

    function formatDate(value) {
        var raw = String(value || '');
        var match = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);

        if (match) {
            return match[2] + '/' + match[3] + '/' + match[1];
        }

        return raw;
    }

    function load() {
        $.get(C.list, function (response) {
            var table = $('#tpTable').DataTable();
            if (!table) return;
            table.clear();
            (response.data || []).forEach(function (x, index) {
                table.row.add([
                    index + 1,
                    escapeHtml(formatDate(x.travel_date || x.created_at || '')),
                    escapeHtml(x.driver || ''),
                    escapeHtml(x.vehicle_plate || ''),
                    escapeHtml(x.department_approver ? x.department_approver.full_name || '' : (x.operations_manager ? x.operations_manager.full_name || '' : '')),
                    badge(x.status),
                    '<div class="d-flex gap-1 justify-content-end">' +
                        '<a target="_blank" class="btn btn-sm btn-outline-primary" href="' + C.print.replace('__ID__', x.id) + '">' +
                            '<i class="bi bi-printer"></i> Print' +
                        '</a>' +
                        '<a class="btn btn-sm btn-outline-secondary" href="' + C.download.replace('__ID__', x.id) + '">' +
                            '<i class="bi bi-download"></i> Download PDF' +
                        '</a>' +
                    '</div>'
                ]);
            });
            table.draw();
        }).fail(function (xhr) {
            notify('error', 'Unable to Load Travel Passes', xhr.responseJSON ? xhr.responseJSON.message : 'Please refresh and try again.');
        });
    }

    $(function () {
        var travelPassTable = $('#tpTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: "<'dt-scroll'tr>",
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: 'No travel passes filed for you in this date range.' },
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-end' }
            ]
        });

        window.LeaveCreditDataTableFooter?.bind(travelPassTable);

        $.fn.dataTable.ext.search.push(function (settings, data) {
            if (settings.nTable.id !== 'tpTable') return true;
            const from = $('#tpDateFrom').val();
            const to = $('#tpDateTo').val();
            const match = String(data[1] || '').match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
            if (!match) return true;
            const value = `${match[3]}-${match[1]}-${match[2]}`;
            return (!from || value >= from) && (!to || value <= to);
        });

        $('#tpSearch').on('input.travelPassTable', function () {
            travelPassTable.search(this.value).draw();
        });

        $('#tpDateFrom, #tpDateTo').on('change', function () {
            travelPassTable.draw();
        });

        load();
    });
})();