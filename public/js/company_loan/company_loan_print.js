$(function () {
    const config = window.companyLoanPrintConfig || window.pageConfig || {};
    const routes = config.routes || {};
    const permissions = config.permissions || {};
    const modalElement = document.getElementById('companyLoanPrintSettingsModal');
    const modal = modalElement ? new bootstrap.Modal(modalElement) : null;
    const form = $('#companyLoanPrintSettingsForm');
    const csrf = config.csrfToken || '';
    $('#btnCompanyLoanPrintSettings').on('click', function () {
        if (!permissions.managePrintSettings || !routes.printSettings || !modal) return;
        $.get(routes.printSettings).done(res => {
            const s = res.settings || {};
            $('#companyLoanCompanyName').val(s.company_name || ''); $('#companyLoanCompanyAddress').val(s.company_address || '');
            $('#companyLoanCompanyContact').val(s.company_contact || ''); $('#companyLoanCompanyEmail').val(s.company_email || '');
            $('#companyLoanFooterNotes').val(s.footer_notes || ''); $('#companyLoanShowLogo').prop('checked', !!s.show_logo); $('#companyLoanAutoPrint').prop('checked', !!s.auto_print);
            $('#companyLoanVerifiedByLabel').val(s.verified_by_label || 'HR/PAYROLL TEAM');
            $('#companyLoanVerifiedBySignatureLabel').val(s.verified_by_signature_label || 'Signature Over Printed Name');
            $('#companyLoanApprovedByLabel').val(s.approved_by_label || 'DEPARTMENT APPROVER');
            $('#companyLoanApprovedBySignatureLabel').val(s.approved_by_signature_label || 'Signature Over Printed Name');
            $('#companyLoanNotedByName').val(s.noted_by_name || 'AR. ARMANDO S. TAN / EDINA L. TAN');
            $('#companyLoanNotedByLabel').val(s.noted_by_label || 'PRESIDENT/VICE PRESIDENT');
            $('#companyLoanNotedBySignatureLabel').val(s.noted_by_signature_label || 'Signature Over Printed Name');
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
