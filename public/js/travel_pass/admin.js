(function () {
    'use strict';

    var C = window.travelPassAdminConfig;
    if (!C) return;

    var isSubmitting = false;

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
            var table = $('#tpAdminTable').DataTable();
            if (!table) return;
            table.clear();
            (response.data || []).forEach(function (row) {
                table.row.add([
                    escapeHtml(row.travel_date || row.created_at || ''),
                    escapeHtml(row.employee ? row.employee.full_name || '' : ''),
                    escapeHtml(row.branch ? row.branch.name || '' : ''),
                    escapeHtml(row.driver || ''),
                    escapeHtml(row.vehicle_plate || ''),
                    badge(row.status),
                    '<div class="d-flex gap-1 justify-content-center">' +
                        '<a target="_blank" class="btn btn-sm btn-outline-primary" href="' + url(C.print, row.id) + '">' +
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

    function settings() {
        var branchId = $('#tpSettingsForm [name=branch_id]').val();
        if (!branchId) return;
        $.get(C.settings, { branch_id: branchId }, function (response) {
            var data = response.data || {};
            Object.entries(data).forEach(function (_a) {
                var key = _a[0], value = _a[1];
                var element = $('#tpSettingsForm [name=' + key + ']');
                if (element.is(':checkbox')) {
                    element.prop('checked', !!value);
                } else {
                    element.val(value);
                }
            });
        }).fail(function (xhr) {
            notify('error', 'Unable to Load Settings', xhr.responseJSON ? xhr.responseJSON.message : 'Please select a valid branch and try again.');
        });
    }

    function resetForm() {
        $('#tpSettingsForm')[0].reset();
        $('#tpSettingsForm [name=branch_id]').val($('#tpSettingsForm [name=branch_id] option:first').val());
    }

    $(function () {
        $('#tpAdminTable').DataTable({
            language: { emptyTable: 'No travel pass records found.' }
        });

        $('#tpSettings').off('.travelPassSettings');
        $('#tpSettingsForm').off('.travelPassSettings');
        $('#tpSettingsForm [name=branch_id]').off('.travelPassSettings');
        $('#tpSaveBtn').off('.travelPassSettings');

        $('#tpSettings').on('shown.bs.modal.travelPassSettings', function () {
            isSubmitting = false;
            $('#tpSaveBtn').prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i> Save');
            var defaultBranch = $('#tpSettingsForm [name=branch_id] option:first').val();
            if (!defaultBranch) {
                $('#tpSettingsForm [name=branch_id]').val($('#tpSettingsForm [name=branch_id] option:first').next().val());
            }
            settings();
        });

        $('#tpSettings').on('hidden.bs.modal.travelPassSettings', function () {
            isSubmitting = false;
            resetForm();
        });

        $('#tpSettingsForm [name=branch_id]').on('change.travelPassSettings', function () {
            settings();
        });

        $('#tpSettingsForm').on('submit.travelPassSettings', function (event) {
            event.preventDefault();
        });

        $('#tpSaveBtn').on('click.travelPassSettings', function () {
            if (isSubmitting) return;
            var form = document.getElementById('tpSettingsForm');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            isSubmitting = true;
            var btn = $('#tpSaveBtn');
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');
            $.post(C.save, $('#tpSettingsForm').serialize())
                .done(function (response) {
                    notify('success', 'Settings Saved', response.message || 'Travel pass print settings saved.');
                    bootstrap.Modal.getInstance(document.getElementById('tpSettings')).hide();
                })
                .fail(function (xhr) {
                    notify('error', 'Unable to Save Settings', xhr.responseJSON ? xhr.responseJSON.message || 'Please check the form and try again.' : 'Server error. Please try again.');
                })
                .always(function () {
                    isSubmitting = false;
                    btn.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i> Save');
                });
        });

        load();
    });
})();
