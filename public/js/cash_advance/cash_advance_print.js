$(function () {
    const config = window.cashAdvancePrintConfig || window.pageConfig || {};
    const routes = config.routes || {};
    const permissions = config.permissions || {};
    const modalElement = document.getElementById('valePrintSettingsModal');
    const modal = modalElement ? new bootstrap.Modal(modalElement) : null;
    const form = $('#valePrintSettingsForm');
    const csrf = config.csrfToken || '';
    $('#btnValePrintSettings').on('click', function () {
        if (!permissions.managePrintSettings || !routes.printSettings || !modal) return;
        $.get(routes.printSettings).done(res => {
            const s = res.settings || {};
            $('#valeCompanyName').val(s.company_name || ''); $('#valeCompanyAddress').val(s.company_address || '');
            $('#valeCompanyContact').val(s.company_contact || ''); $('#valeCompanyEmail').val(s.company_email || '');
            $('#valeFooterNotes').val(s.footer_notes || ''); $('#valeShowLogo').prop('checked', !!s.show_logo); $('#valeAutoPrint').prop('checked', !!s.auto_print);
            $('#valeVerifiedByLabel').val(s.verified_by_label || 'HR/PAYROLL-TEAM LEAD');
            $('#valeVerifiedBySignatureLabel').val(s.verified_by_signature_label || 'Signature Over Printed Name');
            $('#valeApprovedByLabel').val(s.approved_by_label || 'OPERATIONS MANAGER');
            $('#valeApprovedBySignatureLabel').val(s.approved_by_signature_label || 'Signature Over Printed Name');
            $('#valeNotedByName').val(s.noted_by_name || 'AR. ARMANDO S. TAN / EDINA L. TAN');
            $('#valeNotedByLabel').val(s.noted_by_label || 'PRESIDENT/VICE PRESIDENT');
            $('#valeNotedBySignatureLabel').val(s.noted_by_signature_label || 'Signature Over Printed Name');
            modal.show();
        });
    });
    form.on('submit', function (event) {
        event.preventDefault();
        $.ajax({ type: 'POST', url: routes.savePrintSettings, data: form.serialize(), headers: { 'X-CSRF-TOKEN': csrf } })
            .done(res => { modal.hide(); Swal.fire('Saved', res.message, 'success'); })
            .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Unable to save print settings.', 'error'));
    });
});
