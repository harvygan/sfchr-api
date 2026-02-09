function ajaxRequest({ method = 'POST', url, data = {}, successCallback, errorCallback }) {
    $.ajax({
        type: method,
        url: url,
        data: data,
        success: successCallback,
        error: function(xhr) {
            let errorMessage = 'An unexpected error occurred. Please try again later.';
            if (xhr.status === 401) {
                errorMessage = 'Unauthorized: Invalid credentials.';
            } else if (xhr.status === 422) {
                const errors = xhr.responseJSON.errors;
                const errorMessages = Object.values(errors).flat();
                errorMessage = errorMessages.join('<br>');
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
        beforeSend: beforeSend,
        success: successCallback,
        error: function(xhr) {
            Swal.close(); // Close loading spinner if open

            let errorMessage = 'An unexpected error occurred. Please try again later.';
            if (xhr.status === 401) {
                errorMessage = 'Unauthorized: Invalid credentials.';
            } else if (xhr.status === 422 && xhr.responseJSON?.errors) {
                const errors = xhr.responseJSON.errors;
                const errorMessages = Object.values(errors).flat().join('<br>');
                errorMessage = errorMessages;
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

