$(function () {
    const CFG = window.leavePrintConfig
        || window.pageConfig
        || window.dtrFilingLeaveConfig
        || {};
    const ROUTES = CFG.routes || {};
    const PERMISSIONS = CFG.permissions || {};
    const CSRF = CFG.csrfToken || '';

    const modalEl = document.getElementById('leavePrintSettingsModal');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
    const $form = $('#leavePrintSettingsForm');
    const $saveButton = $('#btnSaveLeavePrintSettings');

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

    function setChecked(selector, value) {
        $(selector).prop('checked', value === true || value === 1 || value === '1');
    }

    function fillForm(settings) {
        $('#leaveCompanyName').val(settings.company_name || '');
        $('#leaveCompanyAddress').val(settings.company_address || '');
        $('#leaveCompanyContact').val(settings.company_contact || '');
        $('#leaveCompanyEmail').val(settings.company_email || '');
        $('#leaveApprovedByLabel').val(settings.approved_by_label || 'OPERATIONS MANAGER');
        $('#leaveApprovedBySignatureLabel').val(settings.approved_by_signature_label || 'Signature Over Printed Name');
        $('#leavePresidentName').val(settings.president_name || '');
        $('#leavePresidentLabel').val(settings.president_label || 'PRESIDENT / VICE PRESIDENT');
        $('#leavePresidentSignatureLabel').val(settings.president_signature_label || 'Signature Over Printed Name');
        $('#leaveFooterNotes').val(settings.footer_notes || '');
        setChecked('#leaveShowLogo', settings.show_logo);
        setChecked('#leaveAutoPrint', settings.auto_print);
    }

    function showValidationError(xhr) {
        const errors = xhr?.responseJSON?.errors || {};
        const firstKey = Object.keys(errors)[0];

        if (!firstKey || !Array.isArray(errors[firstKey])) {
            return false;
        }

        Swal.fire('Validation Error', errors[firstKey][0], 'warning');
        return true;
    }

    function setSaving(isSaving) {
        $saveButton
            .prop('disabled', isSaving)
            .html(isSaving ? 'Saving...' : 'Save Settings');
    }

    $('#btnLeavePrintSettings').on('click', function () {
        if (!PERMISSIONS.managePrintSettings || !ROUTES.printSettings || !modal) {
            return;
        }

        ajaxRequest({
            url: ROUTES.printSettings,
            method: 'GET'
        })
            .done(function (res) {
                fillForm(res?.settings || res?.data || {});
                modal.show();
            })
            .fail(function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load print settings.', 'error');
            });
    });

    $form.on('submit', function (e) {
        e.preventDefault();

        if (!PERMISSIONS.managePrintSettings || !ROUTES.savePrintSettings) {
            return;
        }

        setSaving(true);

        ajaxRequest({
            url: ROUTES.savePrintSettings,
            method: 'POST',
            data: $form.serialize()
        })
            .done(function (res) {
                Swal.fire({
                    icon: 'success',
                    title: res?.message || 'Print settings saved successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });

                modal?.hide();
            })
            .fail(function (xhr) {
                if (xhr.status === 422 && showValidationError(xhr)) {
                    return;
                }

                Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to save print settings.', 'error');
            })
            .always(function () {
                setSaving(false);
            });
    });
});
