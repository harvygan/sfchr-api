(function ($) {
    'use strict';

    const CFG = window.companyLoanSetupConfig || {};
    const ROUTES = CFG.routes || {};
    const CSRF = CFG.csrfToken || '';
    const PURPOSES = Array.isArray(CFG.purposes) ? CFG.purposes : [];

    function post(url, data) {
        return $.ajax({ method: 'POST', url, data, headers: { 'X-CSRF-TOKEN': CSRF } });
    }

    function reportFailure(xhr) {
        const errors = xhr.responseJSON?.errors || {};
        const message = Object.values(errors).map((items) => items?.[0]).filter(Boolean).join('<br>')
            || xhr.responseJSON?.message || 'Unable to save Company Loan setup.';
        Swal.fire('Unable to save', message, 'error');
    }

    function resetPurpose() {
        const form = document.getElementById('companyLoanPurposeForm');
        if (!form) return;
        form.reset();
        $('#companyLoanPurposeId').val('');
        $('#companyLoanPurposeActive').prop('checked', true);
    }

    $(function () {
        $('#companyLoanFilingSettingsForm').on('submit', function (event) {
            event.preventDefault();
            const form = this;
            const status = $('#companyLoanFilingStatus').val();
            const confirmation = status === 'closed'
                ? Swal.fire({ title: 'Close Company Loan filing?', text: 'Employees will not be able to start or submit new requests.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Close filing' })
                : Promise.resolve({ isConfirmed: true });
            confirmation.then(function (result) {
                if (!result.isConfirmed) return;
                post(ROUTES.filing, $(form).serialize())
                    .done((response) => Swal.fire('Saved', response.message || 'Employee filing availability updated.', 'success'))
                    .fail(reportFailure);
            });
        });

        $('#companyLoanApprovalGateSettingsForm').on('submit', function (event) {
            event.preventDefault();
            const form = this;
            const status = $('#companyLoanApprovalGateStatus').val();
            const text = status === 'closed'
                ? 'New non-priority requests will be held until the queue reopens. Priority purposes can still reach the department approver.'
                : 'Held requests will be released to the department approver; they will not be auto-approved.';
            Swal.fire({ title: 'Update approval queue?', text, icon: 'question', showCancelButton: true, confirmButtonText: 'Save queue setting' })
                .then(function (result) {
                    if (!result.isConfirmed) return;
                    post(ROUTES.gate, $(form).serialize())
                        .done((response) => Swal.fire('Saved', response.message || 'Approval queue gate updated.', 'success'))
                        .fail(reportFailure);
                });
        });

        $('#companyLoanPurposeForm').on('submit', function (event) {
            event.preventDefault();
            post(ROUTES.purpose, $(this).serialize())
                .done((response) => Swal.fire({ title: 'Saved', text: response.message || 'Company Loan purpose saved.', icon: 'success' }).then(() => window.location.reload()))
                .fail(reportFailure);
        });

        $('#companyLoanPurposeReset').on('click', resetPurpose);
        $(document).on('click', '.company-loan-purpose-edit', function () {
            const purpose = PURPOSES.find((row) => String(row.id) === String($(this).data('id')));
            if (!purpose) return;
            $('#companyLoanPurposeId').val(purpose.id);
            $('#companyLoanPurposeCode').val(purpose.code);
            $('#companyLoanPurposeName').val(purpose.name);
            $('#companyLoanPurposeActive').prop('checked', !!purpose.is_active);
            $('#companyLoanPurposePriority').prop('checked', !!purpose.is_priority);
            $('#companyLoanPurposeSpecify').prop('checked', !!purpose.requires_specify);
            document.getElementById('companyLoanPurposeCode')?.focus();
        });

        $(document).on('click', '.company-loan-purpose-delete', function () {
            const url = ROUTES.purposeDelete.replace('__ID__', $(this).data('id'));
            Swal.fire({ title: 'Deactivate this purpose?', text: 'Existing requests will keep their saved purpose details.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Deactivate' })
                .then(function (result) {
                    if (!result.isConfirmed) return;
                    $.ajax({ method: 'DELETE', url, headers: { 'X-CSRF-TOKEN': CSRF } })
                        .done((response) => Swal.fire('Deactivated', response.message || 'Purpose deactivated.', 'success').then(() => window.location.reload()))
                        .fail(reportFailure);
                });
        });
    });
})(jQuery);
