@extends('layouts.app')

@section('title', 'Branch Management')

@section('content')

<div class="tab-pane fade show active" id="branch" role="tabpanel">
    <div class="d-flex justify-content-between mb-3">
        <h5 class="fw-semibold">Branch</h5>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" onclick="openBranchModal()">
            <i class="fas fa-plus"></i> Add Branch
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle" id="branchTable">
            <thead class="table-light">
            <tr>
                <th>#</th>
                <th>Code</th>
                <th>Branch Name</th>
                <th>Branch Manager</th>
                <th>Address</th>
                <th>Tel No.</th>
                <th>Action</th>
            </tr>
            </thead>
            <tbody>
            </tbody>
        </table>
    </div>
</div>

<script>
 const branchTable =  $('#branchTable').DataTable();

    load_Branch();
    $(document).ready(function() {
        $('#branchForm').submit(function(e) {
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
                ? '{{ route("setup.organization.update-branch") }}'
                : '{{ route("setup.organization.create-branch") }}';
            const method = isUpdate ? 'PUT' : 'POST';

            ajaxRequest({
                method: method,
                url: url,
                data: formData,
                successCallback: function(res) {


                    if(res.success){
                        Swal.fire({
                            icon: 'success',
                            title: isUpdate ? 'Branch Updated!' : 'Branch Saved!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false,
                            position: 'top-end',
                            toast: true
                        });

                        $('#branchModal').modal('hide');
                        load_Branch();
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Oops...',
                            text: res.message || 'Failed to save branch'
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

    function openBranchModal(branch = null) {
        $('#branchForm')[0].reset(); // reset form
        if(branch) {
            $('#branchModalTitle').text('Update Branch');
            $('#branchModalSubmit').text('Update Branch');
            $('#branchForm input[name="id"]').val(branch.id);
            $('#branchForm input[name="code"]').val(branch.code);
            $('#branchForm input[name="name"]').val(branch.name);
            $('#branchForm select[name="headid"]').val(branch.headid);
            $('#branchForm input[name="address"]').val(branch.address);
            $('#branchForm input[name="telno"]').val(branch.telno);
        } else {
            $('#branchModalTitle').text('Add Branch');
            $('#branchModalSubmit').text('Save Branch');
            $('#branchForm input[name="id"]').val('');
        }

        $('#branchModal').modal('show');
    }

        const loadBranchUrl = @json(route('setup.load-branch'));

        function load_Branch() {
            ajaxRequest({
                method: 'GET',
                url: loadBranchUrl,
                data: null,
                successCallback: function(response) {
                    parseBranch(response.data.branches);
                    parseManager(response);
                }
            });
        }


    function parseBranch(res){
        branchTable.clear().draw();

        if (res.length > 0) {
            const dataToAdd = res.map(row => {
                return [
                    `${row.id}`,
                    `${row.code}`,
                    `${row.name}`,
                    `${row.head ? row.head.fullname : ''}`,
                    `${row.address}`,
                    `${row.telno}`,
                    `<button class="btn btn-sm btn-outline-success me-1"
                         onclick='openBranchModal(${JSON.stringify(row)})'>
                    <i class="fas fa-edit"></i>
                </button>`,
                ];
            });

            branchTable.rows.add(dataToAdd).draw();
        } else {
            branchTable.draw();
        }
    }

    function parseManager(res){
        if (res.status && res.data && res.data.users) {
            const $dropdown = $('#branchForm select[name="headid"]');
            $dropdown.empty(); // clear existing options
            $dropdown.append('<option value="">-- Select Manager --</option>');

            $.each(res.data.users, function(index, user) {
                $dropdown.append('<option value="' + user.id + '">' + user.fullname + '</option>');
            });
        } else {
            console.error('No users found in response');
        }
    }
</script>

@endsection
