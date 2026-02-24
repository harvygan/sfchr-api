
@extends('layouts.app')

@section('title', 'Roles')

@section('content')

    <!-- Small CSS tweak -->
    <style>
        .hover-shadow:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
        }
        .transition {
            transition: all 0.2s ease-in-out;
        }
        .modal-content {
            transition: all 0.3s ease-in-out;
        }
        .modal.fade .modal-dialog {
            transform: scale(0.95);
            transition: transform 0.2s ease-out;
        }
        .modal.show .modal-dialog {
            transform: scale(1);
        }
    </style>


    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-1">Role</h4>
        </div>
    </div>

    <div class="row g-4">
        @foreach($roles as $role)
            <div class="col-md-4 col-lg-3">
                <div class="card h-100 border-0 shadow-sm rounded-4 hover-shadow transition">
                    <div class="card-body d-flex flex-column">

                        <!-- Role Title -->
                        <h6 class="fw-semibold text-dark mb-1">{{ ucfirst($role->name) }}</h6>

                        <!-- User count -->
                        <p class="small text-muted mb-3">
                            <i class="fa fa-users me-1 text-secondary"></i>
                            {{ $role->users()->count() }} users
                        </p>

                        <!-- Permissions -->
                        @if($role->permissions->isNotEmpty())
                            <ul class="list-unstyled small mb-3">
                                @foreach($role->permissions->take(4) as $perm)
                                    <li class="d-flex align-items-center text-secondary mb-1">
                                        <i class="fa fa-check-circle text-success me-2"></i>
                                        {{ ucfirst($perm->name) }}
                                    </li>
                                @endforeach
                                @if($role->permissions->count() > 4)
                                    <li class="fst-italic text-muted">
                                        and {{ $role->permissions->count() - 4 }} more…
                                    </li>
                                @endif
                            </ul>
                        @else
                            <p class="text-muted small mb-3 fst-italic">No permissions assigned</p>
                        @endif

                        <!-- Action buttons -->
                        <div class="mt-auto d-flex gap-2">
                            <button class="btn btn-light btn-sm w-50 border rounded-3" onclick="viewRole({{ $role->id }})">
                                <i class="fa fa-eye me-1"></i> View
                            </button>
                            <button class="btn btn-outline-primary btn-sm w-50 rounded-3" onclick="editRole({{ $role->id }})">
                                <i class="fa fa-pencil me-1"></i> Edit
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        <!-- Add New Role -->
        <div class="col-md-4 col-lg-3">
            <div class="card h-100 border-0 shadow-sm rounded-4 d-flex align-items-center justify-content-center text-center p-4 hover-shadow transition">
                <button class="btn btn-outline-primary rounded-3" data-bs-toggle="modal" data-bs-target="#createRoleModal">
                    <i class="fa-solid fa-plus fa-2x mb-2"></i>
                    <div class="fw-semibold">Add New Role</div>
                </button>
            </div>
        </div>
    </div>


    <!-- Create Role Modal -->
    <div class="modal fade" id="createRoleModal" tabindex="-1" aria-labelledby="createRoleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <form id="create-role-form" class="w-100">
                @csrf
                <div class="modal-content shadow-lg border-0 rounded-4">

                    <!-- Header -->
                    <div class="modal-header bg-light border-0 rounded-top-4">
                        <h5 class="modal-title fw-bold text-dark" id="createRoleModalLabel">
                            <i class="fa-solid fa-user-shield me-2 text-primary"></i> Create New Role
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <!-- Body -->
                    <div class="modal-body p-4" style="max-height: 70vh; overflow-y: auto;">

                        <!-- Role Name -->
                        <div class="mb-4">
                            <label for="role-name" class="form-label fw-semibold">Role Name</label>
                            <input type="text" class="form-control form-control-lg rounded-3" id="role-name" name="name" placeholder="Enter role name" required>
                        </div>

                        <!-- Permissions -->
                        <h6 class="fw-bold text-dark mb-3">Assign Permissions</h6>
                        <div class="row g-4">
                            @foreach($permissionGroups as $group => $permissions)
                                <div class="col-md-6">
                                    <div class="p-3 border rounded-3 bg-light h-100">
                                        <h6 class="fw-semibold text-primary mb-3">
                                            {{ $group ?? 'Ungrouped' }}
                                        </h6>
                                        <div class="row g-2">
                                            @foreach($permissions as $permission)
                                                <div class="col-md-6">
                                                    <div class="form-check">
                                                        <input
                                                            class="form-check-input rounded"
                                                            type="checkbox"
                                                            name="permissions[]"
                                                            value="{{ $permission }}"
                                                            id="perm-{{ Str::slug($permission) }}"
                                                        >
                                                        <label class="form-check-label small" for="perm-{{ Str::slug($permission) }}">
                                                            {{ ucwords(str_replace('_', ' ', $permission)) }}
                                                        </label>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 p-3">
                        <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">
                            Cancel
                        </button>
                        <button type="submit" class="btn btn-primary rounded-3 px-4">
                            <i class="fa-solid fa-plus me-1"></i> Create Role
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Role Modal -->
    <div class="modal fade" id="editRoleModal" tabindex="-1" aria-labelledby="editRoleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <form id="edit-role-form" class="w-100">
                @csrf
                @method('PUT')
                <input type="hidden" id="edit-role-id" name="id">

                <div class="modal-content shadow-lg border-0 rounded-4">


                    <div class="modal-header bg-light border-0 rounded-top-4">
                        <h5 class="modal-title fw-bold text-dark" id="editRoleModalLabel">
                            <i class="fa-solid fa-user-shield me-2 text-primary"></i> Edit Role
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body p-4" style="max-height: 70vh; overflow-y: auto;">

                        <div class="mb-4">
                            <label for="edit-role-name" class="form-label fw-semibold">Role Name</label>
                            <input type="text" class="form-control form-control-lg rounded-3" id="edit-role-name" name="name" required>
                        </div>

                        <h6 class="fw-bold text-dark mb-3">Assign Permissions</h6>
                        <div class="row g-4" id="edit-permissions-container">
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 p-3">
                        <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">
                            Cancel
                        </button>
                        <button type="submit" class="btn btn-primary rounded-3 px-4">
                            <i class="fa-solid fa-save me-1"></i> Save Changes
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- View Role Modal -->
    <div class="modal fade" id="viewRoleModal" tabindex="-1" aria-labelledby="viewRoleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content shadow-lg border-0 rounded-4">

                <!-- Header -->
                <div class="modal-header bg-light border-0 rounded-top-4">
                    <h5 class="modal-title fw-bold text-dark" id="viewRoleModalLabel">
                        <i class="fa-solid fa-eye me-2 text-primary"></i> View Role
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <!-- Body -->
                <div class="modal-body p-4">
                    <h6 class="fw-semibold text-dark mb-2">Role Name:</h6>
                    <p id="view-role-name" class="fw-bold text-primary"></p>

                    <h6 class="fw-semibold text-dark mb-2">Users Assigned:</h6>
                    <p id="view-role-users" class="text-muted"></p>

                    <h6 class="fw-semibold text-dark mb-2">Permissions:</h6>
                    <div id="view-role-permissions" class="row g-2">
                        <!-- Filled by AJAX -->
                    </div>
                </div>

                <!-- Footer -->
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>



    <script>
        $(document).ready(function () {
            // CREATE ROLE
            $("#create-role-form").on("submit", function (e) {
                e.preventDefault();

                ajaxRequestWithLoad({
                    url: "{{ route('admin.roles.store') }}",
                    data: $(this).serialize(),
                    beforeSend: () => {
                        Swal.fire({
                            title: 'Saving...',
                            text: 'Please wait while we create the role.',
                            allowOutsideClick: false,
                            didOpen: () => {
                                Swal.showLoading();
                            }
                        });
                    },
                    successCallback: function (response) {
                        if (response.status === "success") {
                            $("#createRoleModal").modal("hide");
                            $("#create-role-form")[0].reset();

                            Swal.fire({
                                icon: 'success',
                                title: 'Role Created',
                                text: response.message,
                                timer: 100,
                                showConfirmButton: false
                            }).then(() => location.reload());
                        }
                    }
                });
            });

            // EDIT ROLE FORM SUBMIT
            $("#edit-role-form").on("submit", function (e) {
                e.preventDefault();

                const id = $("#edit-role-id").val();

                ajaxRequestWithLoad({
                    url: "{{ url('admin/roles') }}/" + id,
                    data: $(this).serialize(),
                    successCallback: function (response) {
                        if (response.status === "success") {
                            $("#editRoleModal").modal("hide");

                            Swal.fire({
                                icon: 'success',
                                title: 'Role Updated',
                                text: response.message,
                                timer: 100,
                                showConfirmButton: false
                            }).then(() => location.reload());
                        }
                    },
                    errorCallback: function (xhr) {
                    }
                });
            });
        });


        function editRole(id) {
            $.get("{{ url('admin/roles') }}/" + id + "/edit", function (response) {
                $("#edit-role-id").val(response.role.id);
                $("#edit-role-name").val(response.role.name);

                let container = $("#edit-permissions-container").empty();

                $.each(response.permissions, function (group, perms) {
                    let block = `
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3 bg-light h-100">
                            <h6 class="fw-semibold text-primary mb-3">${group ?? 'Ungrouped'}</h6>
                            <div class="row g-2">`;

                    $.each(perms, function (i, perm) {
                        let checked = response.assigned.includes(perm.name) ? 'checked' : '';
                        block += `
                        <div class="col-md-6">
                            <div class="form-check">
                                <input class="form-check-input rounded" type="checkbox"
                                    name="permissions[]" value="${perm.name}"
                                    id="edit-perm-${perm.id}" ${checked}>
                                <label class="form-check-label small" for="edit-perm-${perm.id}">
                                    ${perm.name.replaceAll('_', ' ')}
                                </label>
                            </div>
                        </div>`;
                    });

                    block += `</div></div></div>`;
                    container.append(block);
                });

                $("#editRoleModal").modal("show");
            });
        }

        // VIEW ROLE
        function viewRole(id) {
            $.get("{{ url('admin/roles') }}/" + id, function (response) {
                $("#view-role-name").text(response.role.name);
                $("#view-role-users").text(response.role.users_count + " users");

                let container = $("#view-role-permissions").empty();

                if (response.permissions.length > 0) {
                    $.each(response.permissions, function (i, perm) {
                        container.append(`
                        <div class="col-md-6">
                            <div class="d-flex align-items-center small text-secondary">
                                <i class="fa fa-check-circle text-success me-2"></i>
                                ${perm}
                            </div>
                        </div>`);
                    });
                } else {
                    container.append(`<p class="text-muted fst-italic">No permissions assigned</p>`);
                }

                $("#viewRoleModal").modal("show");
            });
        }
    </script>

@endsection
