let PositionTable;

$(document).ready(function () {
    PositionTable = $('#PositionTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        columnDefs: [
            { targets: 0, orderable: false, searchable: false, className: 'text-center' },
            { targets: 2, orderable: false, searchable: false, className: 'text-end' }
        ],
        drawCallback: function () {
            const api = this.api();
            const start = api.page.info().start;

            api.column(0, { page: 'current' }).nodes().each(function (cell, i) {
                cell.innerHTML = start + i + 1;
            });
        }
    });

    load_Position();

    $('#positionSearch').on('keyup', function () {
        PositionTable.search(this.value).draw();
    });

    $('#positionForm').on('submit', function (e) {
        e.preventDefault();

        const formArray = $(this).serializeArray();
        const formData = {};

        $.each(formArray, function (_, field) {
            formData[field.name] = field.value;
        });

        const isUpdate = formData.id && formData.id !== '';
        const url = isUpdate
            ? window.positionRoutes.update
            : window.positionRoutes.create;
        const method = isUpdate ? 'PUT' : 'POST';

        ajaxRequest({
            method: method,
            url: url,
            data: formData,
            successCallback: function (res) {
                if (res.success) {
                    $('#positionModal').modal('hide');

                    $('#positionModal').one('hidden.bs.modal', function () {
                        Swal.fire({
                            icon: 'success',
                            title: isUpdate ? 'Position Updated!' : 'Position Saved!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false
                        });

                        load_Position();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Failed to save Position'
                    });
                }
            },
            errorCallback: function (err) {
                if (err.status === 422 && err.responseJSON && err.responseJSON.errors) {
                    let errors = '';

                    $.each(err.responseJSON.errors, function (_, messages) {
                        errors += messages.join(', ') + '\n';
                    });

                    Swal.fire({
                        icon: 'error',
                        title: 'Validation Error',
                        text: errors
                    });
                } else if (err.status === 409 && err.responseJSON && err.responseJSON.message) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Duplicate Position',
                        text: err.responseJSON.message
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Server Error',
                        text: 'Something went wrong. Please try again later.'
                    });
                }

                console.error('Error saving Position:', err);
            }
        });
    });
});

function load_Position() {
    ajaxRequest({
        method: 'GET',
        url: window.positionRoutes.load,
        data: null,
        successCallback: function (response) {
            parsePosition(response.data.position);
        }
    });
}

function parsePosition(res) {
    PositionTable.clear().draw();

    if (res && res.length > 0) {
        const dataToAdd = res.map(row => {
            const actions = `
                ${window.positionPermissions.update ? `
                    <button class="btn btn-sm btn-outline-success me-1"
                            onclick='openPositionModal(${JSON.stringify(row)})' title="Edit">
                        <i class="fas fa-edit"></i>
                    </button>
                ` : ''}

                ${window.positionPermissions.delete ? `
                    <button class="btn btn-sm btn-outline-danger"
                            onclick="deletePosition(${row.id}, '${String(row.title ?? '').replace(/'/g, "\\'")}')"
                            title="Delete">
                        <i class="fas fa-trash"></i>
                    </button>
                ` : ''}
            `;

            return [
                '',
                `${row.title ?? ''}`,
                actions
            ];
        });

        PositionTable.rows.add(dataToAdd).draw();
    } else {
        PositionTable.draw();
    }
}

function openPositionModal(position = null) {
    $('#positionForm')[0].reset();

    if (position) {
        $('#positionModalTitle').text('Update Position');
        $('#positionModalSubmit').html('<i class="fas fa-save me-1"></i> Update Position');

        $('#positionForm input[name="id"]').val(position.id);
        $('#positionForm input[name="title"]').val(position.title);
    } else {
        $('#positionModalTitle').text('Add Position');
        $('#positionModalSubmit').html('<i class="fas fa-save me-1"></i> Save Position');

        $('#positionForm input[name="id"]').val('');
    }

    $('#positionModal').modal('show');
}

function deletePosition(id, title) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete Position?',
        html: `<b>${title}</b>`,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel',
        showCancelButton: true,
        reverseButtons: true
    }).then(result => {
        if (!result.isConfirmed) return;

        ajaxRequest({
            method: 'POST',
            url: window.positionRoutes.delete,
            data: { id: id },
            successCallback: function (res) {
                if (res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: res.message,
                        timer: 2000,
                        showConfirmButton: false
                    });

                    load_Position();
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Delete failed'
                    });
                }
            },
            errorCallback: function (err) {
                Swal.fire({
                    icon: 'error',
                    title: 'Server Error',
                    text: err?.responseJSON?.error || 'Something went wrong.'
                });
                console.error(err);
            }
        });
    });
}

window.openPositionModal = openPositionModal;
window.deletePosition = deletePosition;