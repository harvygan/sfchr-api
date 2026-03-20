let attendanceTable;

$(document).ready(function () {
    attendanceTable = $('#attendanceTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        dom:
            "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>"
    });

    loadDeductions();
    loadTardiness();

    $('#attendanceSearch').on('keyup', function () {
        attendanceTable.search(this.value).draw();
    });

    $('#AttendanceForm').on('submit', function (e) {
        e.preventDefault();

        const formArray = $(this).serializeArray();
        const formData = {};

        $.each(formArray, function (_, field) {
            formData[field.name] = field.value;
        });

        const isUpdate = formData.id && formData.id !== '';
        const url = isUpdate
            ? window.attendanceRoutes.update
            : window.attendanceRoutes.create;

        const method = isUpdate ? 'PUT' : 'POST';

        ajaxRequest({
            method: method,
            url: url,
            data: formData,
            successCallback: function (res) {
                if (res.success) {
                    $('#attendanceModal').modal('hide');

                    $('#attendanceModal').one('hidden.bs.modal', function () {
                        Swal.fire({
                            icon: 'success',
                            title: isUpdate ? 'Attendance Updated!' : 'Attendance Saved!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false
                        });

                        loadTardiness();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Failed to save Attendance'
                    });
                }
            },
            errorCallback: function (err) {
                if (err.status === 422 && err.responseJSON?.errors) {
                    let errors = '';

                    $.each(err.responseJSON.errors, function (_, messages) {
                        errors += messages.join(', ') + '\n';
                    });

                    Swal.fire({
                        icon: 'error',
                        title: 'Validation Error',
                        text: errors
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Server Error',
                        text: err?.responseJSON?.error || 'Something went wrong. Please try again later.'
                    });
                }
            }
        });
    });
});

function loadTardiness() {
    ajaxRequest({
        method: 'GET',
        url: window.attendanceRoutes.loadTardiness,
        data: null,
        successCallback: function (response) {
            parseTardiness(response.data.Tardiness);
        }
    });
}

function loadDeductions() {
    ajaxRequest({
        method: 'GET',
        url: window.attendanceRoutes.loadDeduction,
        data: null,
        successCallback: function (response) {
            parseDeduction(response);
        }
    });
}

function openAttendanceModal(attendance = null) {
    $('#AttendanceForm')[0].reset();

    if (attendance) {
        $('#AttendanceTitle').text('Edit Attendance');
        $('#attendanceModalSubmit').html('<i class="fas fa-save me-1"></i> Update');

        $('#AttendanceForm input[name="id"]').val(attendance.id);
        $('#AttendanceForm select[name="deduc"]').val(attendance.deduc);
        $('#AttendanceForm input[name="tardi"]').val(attendance.tardi);
        $('#AttendanceForm select[name="tardin"]').val(attendance.tardin);
        $('#AttendanceForm input[name="tardie"]').val(attendance.tardie);
        $('#AttendanceForm select[name="tardien"]').val(attendance.tardien);
    } else {
        $('#AttendanceTitle').text('Add Attendance');
        $('#attendanceModalSubmit').html('<i class="fas fa-save me-1"></i> Save');
        $('#AttendanceForm input[name="id"]').val('');
    }

    $('#attendanceModal').modal('show');
}

function parseDeduction(res) {
    if (res.data.deduction) {
        const $dropdown = $('#AttendanceForm select[name="deduc"]');
        $dropdown.empty();
        $dropdown.append('<option value="">-- Select Deduction --</option>');

        $.each(res.data.deduction, function (_, deduction) {
            $dropdown.append(`<option value="${deduction.id}">${deduction.code}</option>`);
        });
    }
}

function parseTardiness(res) {
    attendanceTable.clear().draw();

    const timeUnits = {
        1: 'second',
        2: 'minute',
        3: 'hour',
        4: 'absent'
    };

    if (res && res.length > 0) {
        const dataToAdd = res.map(row => {
            const tardiValue = `${row.tardi} ${timeUnits[row.tardin] || ''}`;
            const tardieValue = `${row.tardie} ${timeUnits[row.tardien] || ''}`;
            const deductionCode = row.deduction?.code ?? '<span class="text-danger fw-semibold">Null</span>';

            const actions = `
                <div class="d-flex justify-content-center gap-1">
                    ${window.attendancePermissions.update ? `
                        <button class="btn btn-sm btn-outline-success" title="Edit"
                                onclick='openAttendanceModal(${JSON.stringify(row)})'>
                            <i class="fas fa-edit"></i>
                        </button>
                    ` : ''}

                    ${window.attendancePermissions.delete ? `
                        <button class="btn btn-sm btn-outline-danger" title="Delete"
                                onclick="deleteAttendance(${row.id}, '${String(deductionCode).replace(/'/g, "\\'")}')">
                            <i class="fas fa-trash"></i>
                        </button>
                    ` : ''}
                </div>
            `;

            return [
                `${row.id}`,
                `${deductionCode}`,
                tardiValue,
                tardieValue,
                actions
            ];
        });

        attendanceTable.rows.add(dataToAdd).draw();
    }
}

function deleteAttendance(id, deductionLabel = '') {
    Swal.fire({
        icon: 'warning',
        title: 'Delete Attendance Rule?',
        html: `
            <div class="text-start">
                <div><strong>Deduction:</strong> ${deductionLabel || '-'}</div>
                <div class="mt-2 text-muted">This action cannot be undone.</div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel',
        reverseButtons: true
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequest({
            method: 'POST',
            url: window.attendanceRoutes.delete,
            data: { id: id },
            successCallback: function (res) {
                if (res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: res.message || 'Attendance deleted.',
                        timer: 2000,
                        showConfirmButton: false
                    });

                    loadTardiness();
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Delete failed'
                    });
                }
            },
            errorCallback: function (err) {
                const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
                Swal.fire({
                    icon: 'error',
                    title: 'Server Error',
                    text: msg
                });
                console.error(err);
            }
        });
    });
}

window.openAttendanceModal = openAttendanceModal;
window.deleteAttendance = deleteAttendance;