function ajaxRequest({ method = 'POST', url, data = {}, successCallback, errorCallback }) {
    $.ajax({
        type: method,
        url: url,
        data: data,
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        success: successCallback,
        error: function(xhr) {
            let errorMessage = 'An unexpected error occurred. Please try again later.';

            if (xhr.status === 401) {
                errorMessage = 'Unauthorized: Invalid credentials.';
            } else if (xhr.status === 419) {
                errorMessage = 'Session expired. Please refresh the page.';
            } else if (xhr.status === 422 && xhr.responseJSON?.errors) {
                const errors = xhr.responseJSON.errors;
                errorMessage = Object.values(errors).flat().join('<br>');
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


function ajaxRequestWithLoad({ method = 'POST', url, data = {}, beforeSend, successCallback, errorCallback }) {
    $.ajax({
        type: method,
        url: url,
        data: data,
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
            } else if (xhr.status === 419) {
                errorMessage = 'Session expired. Please refresh the page.';
            } else if (xhr.status === 422 && xhr.responseJSON?.errors) {
                errorMessage = Object.values(xhr.responseJSON.errors).flat().join('<br>');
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
