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

/*
 * Employee filing submit guard.
 *
 * This is intentionally opt-in.  It does not intercept every AJAX request or
 * every form in the application; employee filing scripts call it immediately
 * before they send a create/update request.
 */
(function (window, $) {
    const states = new WeakMap();

    function resolveElement(target) {
        if (!target) {
            return null;
        }

        if (target.jquery) {
            return target[0] || null;
        }

        if (typeof target === 'string') {
            return document.querySelector(target);
        }

        return target instanceof Element ? target : null;
    }

    function controlsFor(element) {
        if (element.matches('button, input[type="submit"]')) {
            return $(element);
        }

        return $(element).find('button[type="submit"], button:not([type]), input[type="submit"]');
    }

    function setControlContent(control, content) {
        if (control.tagName === 'INPUT') {
            control.value = content;
            return;
        }

        control.innerHTML = content;
    }

    function begin(target) {
        const element = resolveElement(target);

        if (!element) {
            return true;
        }

        if (states.has(element)) {
            return false;
        }

        const records = [];
        controlsFor(element).each(function () {
            records.push({
                control: this,
                disabled: this.disabled,
                content: this.tagName === 'INPUT' ? this.value : this.innerHTML,
                ariaBusy: this.getAttribute('aria-busy')
            });

            this.disabled = true;
            this.setAttribute('aria-busy', 'true');
            setControlContent(
                this,
                this.tagName === 'INPUT'
                    ? 'Submitting...'
                    : '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Submitting...'
            );
        });

        states.set(element, records);
        return true;
    }

    function end(target) {
        const element = resolveElement(target);

        if (!element) {
            return;
        }

        const records = states.get(element);
        if (!records) {
            return;
        }

        records.forEach(function (record) {
            record.control.disabled = record.disabled;
            setControlContent(record.control, record.content);

            if (record.ariaBusy === null) {
                record.control.removeAttribute('aria-busy');
            } else {
                record.control.setAttribute('aria-busy', record.ariaBusy);
            }
        });

        states.delete(element);
    }

    function active(target) {
        const element = resolveElement(target);
        return Boolean(element && states.has(element));
    }

    window.employeeSubmitGuardBegin = begin;
    window.employeeSubmitGuardEnd = end;
    window.employeeSubmitGuardActive = active;
})(window, window.jQuery);
