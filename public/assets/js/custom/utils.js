function ajaxRequest({
    method = 'POST',
    url,
    data = {},
    processData = true,
    contentType = 'application/x-www-form-urlencoded; charset=UTF-8',
    beforeSend = null,
    successCallback,
    errorCallback
}) {
    $.ajax({
        type: method,
        url: url,
        data: data,
        processData: processData,
        contentType: contentType,
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        beforeSend: beforeSend,
        success: successCallback,
        error: function(xhr) {
            let errorMessage = 'An unexpected error occurred. Please try again later.';

            if (xhr.status === 401) {
                errorMessage = 'Unauthorized: Invalid credentials.';
            } else if (xhr.status === 403) {
                errorMessage = 'This account is not configured for this application area. Please contact an administrator.';
            } else if (xhr.status === 419) {
                errorMessage = 'Session expired. Please refresh the page.';
            } else if (xhr.status === 422 && xhr.responseJSON?.errors) {
                const errors = xhr.responseJSON.errors;
                errorMessage = Object.values(errors).flat().join('<br>');
            } else if (xhr.status === 503) {
                errorMessage = 'The application is temporarily unavailable while access configuration is being completed. Please try again later.';
            }

            Swal.fire({
                icon: 'error',
                title: 'Error',
                html: errorMessage,
                confirmButtonText: 'OK'
            });

            if (errorCallback) errorCallback(xhr);
        }
    });
}


function ajaxRequestWithLoad({
    method = 'POST',
    url,
    data = {},
    processData = true,
    contentType = 'application/x-www-form-urlencoded; charset=UTF-8',
    beforeSend,
    successCallback,
    errorCallback
}) {
    $.ajax({
        type: method,
        url: url,
        data: data,
        processData: processData,
        contentType: contentType,
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        beforeSend: beforeSend,
        success: successCallback,
        error: function(xhr) {
            Swal.close();

            let errorMessage = 'An unexpected error occurred. Please try again later.';

            if (xhr.status === 401) {
                errorMessage = 'Unauthorized: Invalid credentials.';
            } else if (xhr.status === 403) {
                errorMessage = 'This account is not configured for this application area. Please contact an administrator.';
            } else if (xhr.status === 419) {
                errorMessage = 'Session expired. Please refresh the page.';
            } else if (xhr.status === 422 && xhr.responseJSON?.errors) {
                errorMessage = Object.values(xhr.responseJSON.errors).flat().join('<br>');
            } else if (xhr.status === 503) {
                errorMessage = 'The application is temporarily unavailable while access configuration is being completed. Please try again later.';
            }

            Swal.fire({
                icon: 'error',
                title: 'Error',
                html: errorMessage,
                confirmButtonText: 'OK'
            });

            if (errorCallback) errorCallback(xhr);
        }
    });
}
