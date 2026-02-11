<div class="tab-pane fade" id="attendance" role="tabpanel">
    <div class="d-flex justify-content-between mb-3">
        <h5 class="fw-semibold">Attendance</h5>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" onclick="openAttendanceModal()">
            <i class="fas fa-plus"></i> Add Attendance
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle" id="attendancTable">
            <thead class="table-light">
            <tr>
                <th>#</th>
                <th>Deduction</th>
                <th>Tardiness</th>
                <th>Equivalent</th>
                <th>Action</th>
            </tr>
            </thead>
            <tbody>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="attendanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="AttendanceForm" class="modal-content shadow rounded-3 border-0">
            <input type="hidden" name="id" value="">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-clock me-2"></i> <span id="AttendanceTittle"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Deduction</label>
                    <select class="form-select" name="deduc" required>
                    </select>
                </div>

                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Maximum no.</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="tardi"  required>
                            <select class="form-select" name="tardin">
                                <option value="1">second</option>
                                <option value="2">minute</option>
                                <option value="3">hour</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Equivalent no.</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="tardie"  required>
                            <select class="form-select" name="tardien">
                                <option value="1">second</option>
                                <option value="2">minute</option>
                                <option value="3">hour</option>
                                <option value="4">absent</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i> Cancel
                </button>
                <button type="submit" class="btn btn-success" id="attendanceModalSubmit">
                    <i class="fas fa-save me-1"></i> Save
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const attendancTable = $('#attendancTable').DataTable();

    loadDeductions();
    loadTardiness();

    $(document).ready(function() {
        $('#AttendanceForm').submit(function(e) {
            e.preventDefault(); // prevent normal form submit

            // Convert form to JSON object
            const formArray = $(this).serializeArray();
            const formData = {};
            $.each(formArray, function(_, field) {
                formData[field.name] = field.value;
            });

            // Determine if it's create or update
            const isUpdate = formData.id && formData.id !== '';
            const url = isUpdate
                ? '{{ route("setup.attendance.update-attendance-tardiness") }}'
                : '{{ route("setup.attendance.create-attendance-tardiness") }}';
            const method = isUpdate ? 'PUT' : 'POST';

            ajaxRequest({
                method: method,
                url: url,
                data: formData,
                successCallback: function(res) {
                    if(res.success){
                        Swal.fire({
                            icon: 'success',
                            title: isUpdate ? 'Attendance Updated!' : 'Attendance Saved!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false,
                            position: 'top-end',
                            toast: true
                        });

                        $('#attendanceModal').modal('hide');
                        loadTardiness();
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Oops...',
                            text: res.message || 'Failed to save Attendance'
                        });
                    }
                },
                errorCallback: function(err) {
                    if(err.status === 422 && err.responseJSON && err.responseJSON.errors){
                        let errors = '';
                        $.each(err.responseJSON.errors, function(key, messages){
                            errors += messages.join(', ') + '\n';
                        });
                        Swal.fire({
                            icon: 'error',
                            title: 'Validation Error',
                            text: errors
                        });
                    } else if(err.status === 409 && err.responseJSON && err.responseJSON.message){
                        Swal.fire({
                            icon: 'error',
                            title: 'Duplicate Branch Code',
                            text: err.responseJSON.message
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Server Error',
                            text: 'Something went wrong. Please try again later.'
                        });
                    }
                    console.error('Error saving branch:', err);
                }
            });
        });

    });

    function loadTardiness(){
        ajaxRequest({
            method: 'GET',
            url: '{{ route('setup.attendance.load-tardiness' )}}',
            data: null,
            successCallback: function(response) {
                parseTardiness(response.data.Tardiness)
            }
        });
    }

    function openAttendanceModal(attendance = null) {
        $('#AttendanceForm')[0].reset(); // reset form
        if(attendance) {
            $('#AttendanceTittle').text('Edit Attendance');
            $('#attendanceModalSubmit').text('Update Attendance');
            $('#AttendanceForm input[name="id"]').val(attendance.id);
            $('#AttendanceForm select[name="deduc"]').val(attendance.deduc);
            $('#AttendanceForm input[name="tardi"]').val(attendance.tardi);
            $('#AttendanceForm select[name="tardin"]').val(attendance.tardin);
            $('#AttendanceForm input[name="tardie"]').val(attendance.tardie);
            $('#AttendanceForm select[name="tardien"]').val(attendance.tardien);

        } else {
            $('#AttendanceTittle').text('Add Attendance');
            $('#attendanceModalSubmit').text('Save Attendance');
            $('#AttendanceForm input[name="id"]').val('');
        }

        $('#attendanceModal').modal('show');
    }

    function loadDeductions() {
        ajaxRequest({
            method: 'GET',
            url: '{{ route('setup.compensation.load-deduction' )}}',
            data: null,
            successCallback: function(response) {
                parseDeduction(response)
            }
        });
    }

    function parseDeduction(res) {
        if (res.data.deduction) {
            const $dropdown = $('#AttendanceForm select[name="deduc"]');
            $dropdown.empty(); // clear existing options
            $dropdown.append('<option value="">-- Select Deduction --</option>');

            $.each(res.data.deduction, function(index, deduction) {
                $dropdown.append('<option value="' + deduction.id + '">' + deduction.code + '</option>');
            });
        } else {
            console.error('No users found in response');
        }
    }

    function parseTardiness(res) {
        attendancTable.clear().draw();

        const timeUnits = {
            1: 'second',
            2: 'minute',
            3: 'hour',
            4: 'absent'
        };

        if (res.length > 0) {
            const dataToAdd = res.map(row => {
                const tardiValue = `${row.tardi} ${timeUnits[row.tardin] || ''}`;
                const tardieValue = `${row.tardie} ${timeUnits[row.tardien] || ''}`;

                return [
                    `${row.id}`,
                    `${row.deduction.code}`,
                    tardiValue,
                    tardieValue,
                    `<button class="btn btn-sm btn-outline-success me-1"
                         onclick='openAttendanceModal(${JSON.stringify(row)})'>
                    <i class="fas fa-edit"></i>
                </button>`,
                ];
            });

            attendancTable.rows.add(dataToAdd).draw();
        } else {
            attendancTable.draw();
        }
    }


</script>
