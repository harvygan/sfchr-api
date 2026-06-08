const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const CAN_FILE_CASH_ADVANCE = Boolean(CFG.canFileCashAdvance);
const CAN_PRINT = Boolean(CFG.canPrint);
let cashAdvanceTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function badge(status) {
    const labels = {
        pending: 'Pending',
        approved: 'Approved',
        ongoing: 'Ongoing Deduction',
        fully_paid: 'Fully Paid',
        rejected: 'Rejected',
        cancelled: 'Cancelled'
    };
    const colors = {
        pending: 'warning',
        approved: 'info',
        ongoing: 'primary',
        fully_paid: 'success',
        rejected: 'danger',
        cancelled: 'secondary'
    };
    return `<span class="badge bg-${colors[status] || 'secondary'}">${labels[status] || escapeHtml(status)}</span>`;
}

function request(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        processData: options.processData !== false,
        contentType: options.contentType === false ? false : 'application/x-www-form-urlencoded; charset=UTF-8',
        headers: { 'X-CSRF-TOKEN': CSRF },
        success: options.successCallback,
        error: options.errorCallback
    });
}

function validationError(xhr, fallback) {
    if (xhr?.status === 422) {
        const errors = xhr.responseJSON?.errors || {};
        const message = Object.values(errors).map(item => item?.[0]).filter(Boolean).join('<br>');
        Swal.fire('Validation Error', message || fallback, 'error');
        return;
    }

    Swal.fire('Error', xhr?.responseJSON?.message || fallback, 'error');
}

function initTable() {
    cashAdvanceTable = $('#cashAdvanceTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No cash advance requests found.' }
    });

    $('#cashAdvanceSearch').on('keyup', function () {
        cashAdvanceTable.search(this.value).draw();
    });
}

function loadRows() {
    request({
        method: 'GET',
        url: ROUTES.list,
        data: { status: $('#cashAdvanceStatus').val() },
        successCallback: function (response) {
            cashAdvanceTable.clear();
            (response.data || []).forEach(function (row, index) {
                cashAdvanceTable.row.add([
                    index + 1,
                    money(row.requested_amount),
                    money(row.approved_amount),
                    money(row.paid_amount),
                    money(row.remaining_balance),
                    escapeHtml(row.requested_at || ''),
                    row.authorized_for_deduction ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>',
                    badge(row.status),
                    `<div class="text-end d-flex gap-1 justify-content-end"><button type="button" class="btn btn-sm btn-outline-primary btn-view" data-id="${row.id}">View</button>${CAN_PRINT ? `<a target="_blank" class="btn btn-sm btn-outline-secondary" href="${ROUTES.print.replace('__ID__', row.id)}">Print</a>` : ''}</div>`
                ]);
            });
            cashAdvanceTable.draw();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load cash advance requests.');
        }
    });
}

function detailTable(title, rows, columns) {
    if (!rows || rows.length === 0) {
        return `<h6 class="fw-semibold mt-3">${title}</h6><p class="text-muted">No records found.</p>`;
    }

    return `
        <h6 class="fw-semibold mt-3">${title}</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
                <thead><tr>${columns.map(col => `<th>${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${rows.map(row => `<tr>${columns.map(col => `<td>${escapeHtml(row[col.key] ?? '')}</td>`).join('')}</tr>`).join('')}
                </tbody>
            </table>
        </div>
    `;
}

function showDetails(id) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            const row = response.data || {};
            $('#cashAdvanceDetailsBody').html(`
                <div class="row g-3">
                    <div class="col-md-4"><small class="text-muted">Requested</small><div class="fw-semibold">${money(row.requested_amount)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Approved</small><div class="fw-semibold">${money(row.approved_amount)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Balance</small><div class="fw-semibold">${money(row.remaining_balance)}</div></div>
                    <div class="col-md-12"><small class="text-muted">Purpose</small><div>${escapeHtml(row.purpose)}</div></div>
                    <div class="col-md-12"><small class="text-muted">Preferred Terms</small><div>${escapeHtml(row.preferred_terms || '')}</div></div>
                    <div class="col-md-4"><small class="text-muted">Status</small><div>${badge(row.status)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Authorized At</small><div>${escapeHtml(row.authorized_at || '')}</div></div>
                </div>
                ${detailTable('Amortization Schedule', row.schedule, [
                    { key: 'period', label: 'Period' },
                    { key: 'scheduled_amount', label: 'Scheduled' },
                    { key: 'deducted_amount', label: 'Deducted' },
                    { key: 'remaining_after', label: 'Remaining After' },
                    { key: 'status', label: 'Status' }
                ])}
                ${detailTable('Payroll Deductions', row.deductions, [
                    { key: 'period', label: 'Period' },
                    { key: 'amount', label: 'Amount' },
                    { key: 'status', label: 'Status' },
                    { key: 'posted_at', label: 'Posted At' }
                ])}
            `);
            $('#cashAdvanceDetailsModal').modal('show');
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load cash advance details.');
        }
    });
}

$(function () {
    initTable();
    loadRows();

    $('#cashAdvanceStatus').on('change', loadRows);

    if (!CAN_FILE_CASH_ADVANCE) {
        $('#btnOpenCashAdvanceModal').prop('disabled', true);
    }

    if ($.fn.select2) {
        $('#cashAdvanceOperationsManager').select2({
            width: '100%',
            dropdownParent: $('#cashAdvanceModal'),
            placeholder: 'Search Department Head Checker',
            ajax: { url: ROUTES.employees, dataType: 'json', delay: 250, data: params => ({ q: params.term || '' }), processResults: data => data }
        });
    }

    $('#cashAdvanceForm').on('submit', function (event) {
        event.preventDefault();

        if (!CAN_FILE_CASH_ADVANCE) {
            Swal.fire('Not Allowed', 'Only regular employees can file a cash advance request.', 'warning');
            return;
        }

        if (!$('#authorizeDeduction').is(':checked')) {
            Swal.fire('Authorization Required', 'Please authorize salary deduction before submitting.', 'warning');
            return;
        }

        request({
            method: 'POST',
            url: ROUTES.store,
            data: new FormData(this),
            processData: false,
            contentType: false,
            successCallback: function (response) {
                $('#cashAdvanceModal').modal('hide');
                $('#cashAdvanceForm')[0].reset();
                Swal.fire('Saved', response.message || 'Cash advance request submitted.', 'success');
                loadRows();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Failed to submit cash advance request.');
            }
        });
    });

    $(document).on('click', '.btn-view', function () {
        showDetails($(this).data('id'));
    });
});
