@extends('layouts.app')

@section('title', 'Permissions List')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-1">Permissions</h4>
        </div>
        <div>
            <button class="btn btn-outline-secondary me-2" id="expandAll">
                <i class="fa fa-plus-square"></i> Expand All
            </button>
            <button class="btn btn-outline-secondary me-2" id="collapseAll">
                <i class="fa fa-minus-square"></i> Collapse All
            </button>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createPermissionModal">
                <i class="fa fa-plus"></i> Create Permission
            </button>
        </div>
    </div>

    <!-- Search Bar -->
    <div class="input-group mb-3">
        <span class="input-group-text"><i class="fa fa-search"></i></span>
        <input type="text" id="permissionSearch" class="form-control" placeholder="Search permissions...">
    </div>

    <!-- Permissions Accordion -->
    <div class="accordion" id="permissionsAccordion">
        @foreach($permissions as $group => $perms)
            <div class="accordion-item mb-2 border rounded-3 shadow-sm">
                <h2 class="accordion-header" id="heading-{{ Str::slug($group) }}">
                    <button class="accordion-button collapsed fw-semibold text-dark" type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#collapse-{{ Str::slug($group) }}"
                            aria-expanded="false"
                            aria-controls="collapse-{{ Str::slug($group) }}">
                        <i class="fa fa-folder-open text-primary me-2"></i> {{ $group ?? 'Ungrouped' }}
                    </button>
                </h2>
                <div id="collapse-{{ Str::slug($group) }}"
                     class="accordion-collapse collapse"
                     aria-labelledby="heading-{{ Str::slug($group) }}"
                     data-bs-parent="#permissionsAccordion">
                    <div class="accordion-body p-0">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-light">
                            <tr>
                                <th>Permission</th>
                                <th>Assigned Roles</th>
                                <th>Created Date</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($perms as $perm)
                                <tr class="permission-row">
                                    <!-- Permission Name -->
                                    <td class="fw-semibold">{{ $perm->name }}</td>

                                    <!-- Roles -->
                                    <td>
                                        @forelse($perm->roles as $role)
                                            <span class="badge rounded-pill
                                                    @if($role->name == 'Administrator') bg-primary
                                                    @elseif($role->name == 'Developer') bg-danger
                                                    @elseif($role->name == 'Analyst') bg-success
                                                    @elseif($role->name == 'Support') bg-info
                                                    @elseif($role->name == 'Trial') bg-warning
                                                    @else bg-secondary @endif">
                                                    {{ $role->name }}
                                                </span>
                                        @empty
                                            <span class="text-muted small">No Roles</span>
                                        @endforelse
                                    </td>

                                    <!-- Created -->
                                    <td>{{ $perm->created_at->format('d M Y, h:i a') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>


    <!-- Create Permission Modal -->
    <div class="modal fade" id="createPermissionModal" tabindex="-1" aria-labelledby="createPermissionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-md modal-dialog-centered">
            <div class="modal-content rounded-4 shadow">
                <div class="modal-header bg-primary text-white rounded-top">
                    <h5 class="modal-title fw-bold" id="createPermissionModalLabel">
                        <i class="fa fa-plus-circle"></i> Create Permission
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <form id="createPermissionForm">
                    @csrf
                    <div class="modal-body">
                        <!-- Permission Name -->
                        <div class="mb-3">
                            <label for="permissionName" class="form-label fw-semibold">Permission Name</label>
                            <input type="text" name="name" id="permissionName" class="form-control" placeholder="Enter permission name" required>
                        </div>

                        <!-- Group (Text input instead of dropdown) -->
                        <div class="mb-3">
                            <label for="permissionGroup" class="form-label fw-semibold">Group</label>
                            <input type="text" name="group" id="permissionGroup" class="form-control" placeholder="Enter group (e.g. Setup, Reports)" required>
                        </div>
                    </div>

                    <div class="modal-footer bg-light rounded-bottom">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                            <i class="fa fa-times"></i> Cancel
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> Save Permission
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Permission Modal -->
    <div class="modal fade" id="editPermissionModal" tabindex="-1" aria-labelledby="editPermissionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-md modal-dialog-centered">
            <div class="modal-content rounded-4 shadow">
                <div class="modal-header bg-warning text-dark rounded-top">
                    <h5 class="modal-title fw-bold" id="editPermissionModalLabel">
                        <i class="fa fa-edit"></i> Edit Permission
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <form id="editPermissionForm">
                    @csrf
                    <input type="hidden" name="id" id="editPermissionId">

                    <div class="modal-body">
                        <!-- Permission Name -->
                        <div class="mb-3">
                            <label for="editPermissionName" class="form-label fw-semibold">Permission Name</label>
                            <input type="text" name="name" id="editPermissionName" class="form-control" required>
                        </div>

                        <!-- Group -->
                        <div class="mb-3">
                            <label for="editPermissionGroup" class="form-label fw-semibold">Group</label>
                            <input type="text" name="group" id="editPermissionGroup" class="form-control" required>
                        </div>
                    </div>

                    <div class="modal-footer bg-light rounded-bottom">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                            <i class="fa fa-times"></i> Cancel
                        </button>
                        <button type="submit" class="btn btn-warning">
                            <i class="fa fa-save"></i> Update Permission
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>




    <script>
        $(function () {
            // 🔍 Search filter
            $('#permissionSearch').on('keyup', function () {
                let value = $(this).val().toLowerCase();
                $('.permission-row').each(function () {
                    $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1);
                });
            });

            // ⬆ Expand All
            $('#expandAll').on('click', function () {
                $('.accordion-collapse').each(function () {
                    let collapse = bootstrap.Collapse.getInstance(this);
                    if (!collapse) {
                        collapse = new bootstrap.Collapse(this, { toggle: false });
                    }
                    collapse.show();
                });
            });

            // ⬇ Collapse All
            $('#collapseAll').on('click', function () {
                $('.accordion-collapse').each(function () {
                    let collapse = bootstrap.Collapse.getInstance(this);
                    if (!collapse) {
                        collapse = new bootstrap.Collapse(this, { toggle: false });
                    }
                    collapse.hide();
                });
            });


            $('#createPermissionForm').on('submit', function (e) {
                e.preventDefault();

                $.ajax({
                    url: "{{ route('admin.permission.store') }}",
                    type: "POST",
                    data: $(this).serialize(),
                    success: function (response) {
                        $('#createPermissionModal').modal('hide');
                        $('#createPermissionForm')[0].reset();

                        // 🔄 Reload only table/accordion instead of full pag
                        location.reload(); // OR use Ajax to append new row
                    },
                    error: function (xhr) {
                        let errors = xhr.responseJSON?.errors;
                        if (errors) {
                            let errorMessages = Object.values(errors).map(err => err[0]).join('<br>');
                            toastr.error(errorMessages);
                        } else {
                            toastr.error("Something went wrong.");
                        }
                    }
                });
            });

        });

    </script>


@endsection


