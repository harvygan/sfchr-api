@extends('layouts.app')

@section('title', 'Attendance')

@section('content')

<!-- =========================
     DEPARTMENT SECTION
========================== -->
<div id="dept"> <!-- Always visible -->

    <div class="card border-0 shadow-sm">
        <!-- Header -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Departments</h5>
                <small class="text-muted">Manage company departments and heads</small>
            </div>

            <div class="d-flex align-items-center">
                <!-- Custom Search Input -->
                <input type="text" id="departmentSearch" class="form-control form-control-sm me-2" 
                       placeholder="Search departments..." style="width: 250px;">

                <button class="btn btn-primary btn-sm px-3" onclick="openDepartmentModal()">
                    <i class="fas fa-plus me-1"></i> New Department
                </button>
            </div>
        </div>

        <!-- Table -->
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="departmentTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>#</th>
                            <th>Code</th>
                            <th>Department</th>
                            <th>Head</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Data populated dynamically --}}
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- =========================
     DEPARTMENT MODAL
========================== -->
<div class="modal fade" id="departmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="departmentForm" class="modal-content border-0 shadow-lg rounded-3">
            <input type="hidden" name="id">

            <!-- Header -->
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-semibold">
                        <i class="fas fa-building me-2 text-primary"></i>
                        <span id="departmentModalTitle">Add Department</span>
                    </h5>
                    <small class="text-muted">Fill in the department details below</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <!-- Body -->
            <div class="modal-body pt-4">
                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label">Department Code</label>
                        <input type="text" class="form-control" name="code" placeholder="e.g. DEP-001" required>
                        <div class="invalid-feedback">Department code is required</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Department Name</label>
                        <input type="text" class="form-control" name="name" placeholder="Human Resources" required>
                        <div class="invalid-feedback">Department name is required</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Department Head</label>
                        <select class="form-select" name="headid">
                            <option value="" selected disabled>Select department head</option>
                        </select>
                    </div>

                </div>
            </div>

            <!-- Footer -->
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary px-4" id="departmentModalSubmit">
                    <i class="fas fa-save me-1"></i> Save Department
                </button>
            </div>

        </form>
    </div>
</div>

<script>
const departmentTable =  $('#departmentTable').DataTable();
    load_Department()

    $(document).ready(function() {
        $('#departmentForm').submit(function(e) {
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
                ? '{{ route("setup.department.update-department") }}' // make sure this route exists
                : '{{ route("setup.department.create-department") }}';
            const method = isUpdate ? 'PUT' : 'POST';

            ajaxRequest({
                method: method,
                url: url,
                data: formData,
                successCallback: function(res) {
                    if(res.success){
                        Swal.fire({
                            icon: 'success',
                            title: isUpdate ? 'Department Updated!' : 'Department Saved!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false,
                            position: 'top-end',
                            toast: true
                        });

                    $('#departmentModal').modal('hide');

                    $('#departmentModal').on('hidden.bs.modal', function () {

                        Swal.fire({
                            icon: 'success',
                            title: isUpdate ? 'Department Updated!' : 'Department Saved!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false
                        });

                        load_Department();

                        // remove event so it doesn't duplicate
                        $(this).off('hidden.bs.modal');
                    });
                        
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Oops...',
                            text: res.message || 'Failed to save Department'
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
                            title: 'Duplicate Department Code',
                            text: err.responseJSON.message
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Server Error',
                            text: 'Something went wrong. Please try again later.'
                        });
                    }
                    console.error('Error saving Department:', err);
                }
            });
        });

    });

    function load_Department(){
        ajaxRequest({
            method: 'GET',
            url: '{{ route('setup.department.load-department' )}}',
            data: null,
            successCallback: function(response) {
                parseDepartment(response.data.department);
                parseHead(response);
            }
        });
    }

    function parseDepartment(res){
        departmentTable.clear().draw();

        if (res.length > 0) {
            const dataToAdd = res.map(row => {
                return [
                    `${row.id}`,
                    `${row.code}`,
                    `${row.name}`,
                    `${row.head ? row.head.fullname : ''}`,
                    `<button class="btn btn-sm btn-outline-success me-1"
                        onclick='openDepartmentModal(${JSON.stringify(row)})'>
                         <i class="fas fa-edit"></i>
                      </button>`,
                ];
            });

            departmentTable.rows.add(dataToAdd).draw();
        } else {
            departmentTable.draw();
        }
    }

    function parseHead(res){
        if (res.status && res.data && res.data.users) {
            const $dropdown = $('#departmentForm select[name="headid"]');
            $dropdown.empty(); // clear existing options
            $dropdown.append('<option value="">-- Select Manager --</option>');

            $.each(res.data.users, function(index, user) {
                $dropdown.append('<option value="' + user.id + '">' + user.fullname + '</option>');
            });
        } else {
            console.error('No users found in response');
        }
    }

    function openDepartmentModal(dept = null) {
        $('#departmentForm')[0].reset(); // reset form

        if(dept){
            $('#departmentModalTitle').text('Update Department');
            $('#departmentModalSubmit').text('Update Department');

            $('#departmentForm input[name="id"]').val(dept.id);
            $('#departmentForm input[name="code"]').val(dept.code);
            $('#departmentForm input[name="name"]').val(dept.name);
            $('#departmentForm select[name="headid"]').val(dept.headid || '');
        } else {
            $('#departmentModalTitle').text('Add Department');
            $('#departmentModalSubmit').text('Save Department');
            $('#departmentForm input[name="id"]').val('');
        }

        $('#departmentModal').modal('show');
    }
</script>

@endsection
