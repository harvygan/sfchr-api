(function () {
    'use strict';
    var C = window.overtimePrintSettingsConfig;
    if (!C) return;
    var busy = false;
    var form = $('#overtimePrintSettingsForm');

    function notify(icon, title, text) {
        if (window.Swal) return Swal.fire({ icon: icon, title: title, text: text });
        window.alert(text);
    }
    function load() {
        var branchId = form.find('[name=branch_id]').val();
        if (!branchId) return;
        $.get(C.load, { branch_id: branchId }).done(function (response) {
            Object.entries(response.data || {}).forEach(function (entry) {
                var el = form.find('[name="' + entry[0] + '"]');
                if (el.is(':checkbox')) el.prop('checked', !!entry[1]); else el.val(entry[1]);
            });
        });
    }
    $(function () {
        form.on('submit', function (event) { event.preventDefault(); });
        form.find('[name=branch_id]').on('change', load);
        form.find('[name=request_template_type]').on('change', function () {
            form.find('[name=request_copy_count]').val($(this).val() === 'template_b' ? 2 : 4);
        });
        $('#overtimePrintSettings').on('shown.bs.modal', load);
        $('#overtimePrintSettingsSave').on('click', function () {
            if (busy || !form[0].checkValidity()) return form[0].reportValidity();
            busy = true;
            var button = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');
            $.post(C.save, form.serialize())
                .done(function (response) {
                    notify('success', 'Settings Saved', response.message || 'Overtime print settings saved.');
                    bootstrap.Modal.getInstance(document.getElementById('overtimePrintSettings')).hide();
                })
                .fail(function (xhr) { notify('error', 'Unable to Save', xhr.responseJSON?.message || 'Please check the form and try again.'); })
                .always(function () { busy = false; button.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i> Save'); });
        });
    });
})();
