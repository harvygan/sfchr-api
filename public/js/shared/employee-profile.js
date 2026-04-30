(function () {
    'use strict';

    const form = document.getElementById('employeeProfilePhotoForm');
    const input = document.getElementById('employeeProfilePhotoInput');
    const submitButton = document.getElementById('employeeProfilePhotoSubmit');
    const preview = document.getElementById('employeeProfilePhotoPreview');
    const avatar = document.getElementById('rbAvatarContainer');
    const config = window.employeeProfileConfig || {};

    if (!form || !input || !submitButton || !preview || !avatar || !config.photoUpdateRoute) {
        return;
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        if (!input.files || !input.files[0]) {
            Swal.fire('Photo Required', 'Please choose an image to upload.', 'warning');
            return;
        }

        const formData = new FormData(form);

        submitButton.disabled = true;
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Uploading';

        try {
            const response = await fetch(config.photoUpdateRoute, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: formData,
            });

            const payload = await response.json();

            if (!response.ok || !payload.status) {
                const message = payload.message || 'Unable to update profile photo.';
                throw new Error(message);
            }

            const photoUrl = String(payload.photo_url || '').trim();
            if (photoUrl) {
                const modalAlt = preview.getAttribute('data-employee-name') || 'Employee photo';
                preview.innerHTML = `<img src="${photoUrl}" alt="${escapeHtml(modalAlt)}">`;
                avatar.innerHTML = `<img src="${photoUrl}" alt="${escapeHtml(modalAlt)}">`;
            } else {
                const initials = escapeHtml(config.initials || 'U');
                preview.innerHTML = `<span>${initials}</span>`;
                avatar.textContent = initials;
            }

            form.reset();
            Swal.fire('Updated', payload.message || 'Profile photo updated successfully.', 'success');
        } catch (error) {
            Swal.fire('Upload Failed', error.message || 'Unable to update profile photo.', 'error');
        } finally {
            submitButton.disabled = false;
            submitButton.innerHTML = '<i class="bi bi-upload me-1"></i> Upload Photo';
        }
    });

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }
})();
