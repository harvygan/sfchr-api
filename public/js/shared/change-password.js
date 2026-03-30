const CHANGE_PASSWORD_CFG = window.changePasswordConfig || {};
const CHANGE_PASSWORD_ROUTE = CHANGE_PASSWORD_CFG.route || '';
const CHANGE_PASSWORD_CSRF = CHANGE_PASSWORD_CFG.csrfToken || '';

let changePasswordModalInstance = null;

document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('changePasswordModal');

    if (!modalEl) {
        return;
    }

    changePasswordModalInstance = new bootstrap.Modal(modalEl);

    modalEl.addEventListener('hidden.bs.modal', function () {
        resetChangePasswordForm();
    });

    $(document).on('submit', '#changePasswordForm', function (e) {
        e.preventDefault();
        submitChangePassword();
    });
});

function resetChangePasswordForm() {
    const form = document.getElementById('changePasswordForm');

    if (form) {
        form.reset();
    }

    $('#changePasswordSubmitBtn')
        .prop('disabled', false)
        .html('<i class="bi bi-check-circle me-1"></i> Update Password');
}

function submitChangePassword() {
    const currentPassword = $('#current_password').val();
    const newPassword = $('#new_password').val();
    const confirmPassword = $('#new_password_confirmation').val();
    const $submitBtn = $('#changePasswordSubmitBtn');

    if (!currentPassword || !newPassword || !confirmPassword) {
        Swal.fire('Validation', 'All password fields are required.', 'warning');
        return;
    }

    if (newPassword.length < 8) {
        Swal.fire('Validation', 'New password must be at least 8 characters.', 'warning');
        return;
    }

    if (newPassword !== confirmPassword) {
        Swal.fire('Validation', 'New password and confirmation do not match.', 'warning');
        return;
    }

    $submitBtn
        .prop('disabled', true)
        .html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');

    $.ajax({
        url: CHANGE_PASSWORD_ROUTE,
        type: 'POST',
        data: {
            _token: CHANGE_PASSWORD_CSRF,
            current_password: currentPassword,
            new_password: newPassword,
            new_password_confirmation: confirmPassword
        },
        success: function (response) {
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: response.message || 'Password changed successfully.',
                timer: 1500,
                showConfirmButton: false
            });

            const modalElement = document.getElementById('changePasswordModal');
            const modalInstance = bootstrap.Modal.getInstance(modalElement);

            if (modalInstance) {
                modalInstance.hide();
            }
        },
        error: function (xhr) {
            let message = 'Something went wrong.';

            if (xhr.status === 422) {
                message = xhr.responseJSON?.message || 'Validation failed.';

                if (xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];

                    if (firstKey && errors[firstKey]?.length) {
                        message = errors[firstKey][0];
                    }
                }
            } else if (xhr.status === 401) {
                message = xhr.responseJSON?.message || 'You are not logged in.';
            } else if (xhr.status === 419) {
                message = 'Session expired. Please refresh the page.';
            } else if (xhr.responseJSON?.message) {
                message = xhr.responseJSON.message;
            }

            Swal.fire('Error', message, 'error');

            $submitBtn
                .prop('disabled', false)
                .html('<i class="bi bi-check-circle me-1"></i> Update Password');
        }
    });
}
