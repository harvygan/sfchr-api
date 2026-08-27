(function () {
    'use strict';

    var C = window.travelPassConfig;
    if (!C) return;

    var rows = 0;
    var isSubmitting = false;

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

    function employeeOptions(selectedId) {
        var html = '<option value="">External / manual passenger</option>';
        (C.employees || []).forEach(function (employee) {
            if (String(employee.id) === String(C.employeeId || '')) return;
            html += '<option value="' + escapeHtml(employee.id) + '"' +
                (String(employee.id) === String(selectedId || '') ? ' selected' : '') +
                '>' + escapeHtml(employee.name) + '</option>';
        });
        return html;
    }

    function selectedEmployee(id) {
        return (C.employees || []).find(function (employee) {
            return String(employee.id) === String(id || '');
        });
    }

    function syncPassenger(row) {
        var employee = selectedEmployee(row.find('.tp-passenger-employee').val());
        var name = row.find('.tp-passenger-name');
        var position = row.find('.tp-passenger-position');

        if (employee) {
            name.val(employee.name || '').prop('readonly', true);
            position.val(employee.position || '').prop('readonly', true);
            return;
        }

        name.prop('readonly', false);
        position.prop('readonly', false);
    }

    function add(defaultEmployeeId) {
        rows++;
        var row = $(
            '<tr>' +
                '<td><select class="form-select form-select-sm tp-passenger-employee" name="passengers[' + rows + '][employee_id]">' + employeeOptions(defaultEmployeeId) + '</select></td>' +
                '<td><input class="form-control form-control-sm tp-passenger-name" name="passengers[' + rows + '][name]" placeholder="Passenger name"></td>' +
                '<td><input class="form-control form-control-sm tp-passenger-position" name="passengers[' + rows + '][position]" placeholder="Position"></td>' +
                '<td><input class="form-control form-control-sm" name="passengers[' + rows + '][signature]" placeholder="Signature name"></td>' +
                '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-passenger" title="Remove"><i class="bi bi-trash"></i></button></td>' +
            '</tr>'
        );
        $('#passengers').append(row);
        syncPassenger(row);

        if ($.fn.select2) {
            row.find('.tp-passenger-employee').select2({
                width: '100%',
                dropdownParent: $('#tpModal'),
                placeholder: 'Select employee'
            });
        }
    }

    function badge(status) {
        var value = String(status || 'pending').toLowerCase();
        var color = value === 'approved' ? 'success' : (value === 'rejected' ? 'danger' : 'warning text-dark');
        return '<span class="badge bg-' + color + '">' + escapeHtml(value) + '</span>';
    }

    function formatDate(value) {
        var raw = String(value || '');
        var match = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);

        if (match) {
            return match[2] + '/' + match[3] + '/' + match[1];
        }

        return raw;
    }

    function money(value) {
        var amount = Number(value || 0);
        return amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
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
                    '</div>'
                ]);
            });
            table.draw();
        }).fail(function (xhr) {
            notify('error', 'Unable to Load Travel Passes', xhr.responseJSON ? xhr.responseJSON.message : 'Please refresh and try again.');
        });
    }

    function syncDriverName() {
        var employee = selectedEmployee($('#tpDriverEmployee').val());
        $('#tpDriverName').val(employee ? (employee.name || '') : '');
    }

    function resetModal() {
        $('#tpForm')[0].reset();
        $('#tpDriverEmployee').trigger('change');
        rows = 0;
        $('#passengers').empty();
        for (var i = 0; i < 5; i++) add(i === 0 ? C.employeeId : null);
        isSubmitting = false;
        $('#tpForm .btn-primary').prop('disabled', false).html('Submit');
        $('#tpForm .is-invalid').removeClass('is-invalid');
        $('#tpForm .invalid-feedback').remove();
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
            dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
            pageLength: 10,
            language: { emptyTable: 'No travel pass records found. Click "Add New" to file one.' },
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-end' }
            ]
        });

        $('#tpSearch').on('input.travelPassTable', function () {
            travelPassTable.search(this.value).draw();
        });

        if ($.fn.select2) {
            $('#tpDriverEmployee').select2({
                width: '100%',
                dropdownParent: $('#tpModal'),
                placeholder: 'Select driver'
            });
        }

        $('#tpDriverEmployee').on('change', syncDriverName);

        for (var i = 0; i < 5; i++) add(i === 0 ? C.employeeId : null);

        $('#addPassenger').on('click', function () {
            add();
        });

        $('#passengers').on('change', '.tp-passenger-employee', function () {
            syncPassenger($(this).closest('tr'));
        });

        $('#passengers').on('click', '.remove-passenger', function () {
            if ($('#passengers tr').length > 1) {
                $(this).closest('tr').remove();
            }
        });

        $('#tpModal').on('hidden.bs.modal', function () {
            resetModal();
        });

        $('#tpModal').on('shown.bs.modal', function () {
            isSubmitting = false;
        });

        $('#tpForm').on('submit', function (event) {
            event.preventDefault();
            if (isSubmitting) return;
            syncDriverName();
            isSubmitting = true;
            var btn = $(this).find('.btn-primary');
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Submitting...');
            $.post(C.store, $(this).serialize())
                .done(function (response) {
                    var modal = bootstrap.Modal.getInstance(document.getElementById('tpModal'));
                    if (modal) modal.hide();
                    load();
                    notify('success', 'Travel Pass Filed', response.message || 'Travel pass filed successfully.');
                })
                .fail(function (xhr) {
                    var msg = 'Unable to file travel pass.';
                    if (xhr.responseJSON) {
                        msg = xhr.responseJSON.message || msg;
                    }
                    notify('error', 'Unable to File Travel Pass', msg);
                })
                .always(function () {
                    isSubmitting = false;
                    btn.prop('disabled', false).html('Submit');
                });
        });

        load();
    });
})();
