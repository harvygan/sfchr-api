@extends('layouts.app')

@section('title', 'Username')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
    <style>
        #username .card-header .btn {
            height: 38px; padding: 0 14px; white-space: nowrap;
            display: inline-flex; align-items: center; gap: 6px;
        }
        #userSearch { height: 38px; }
        #userTable { width: 100% !important; margin:0 !important; }
        #userTable th, #userTable td { white-space: nowrap; vertical-align: middle; }
        .action-btn {
            width: 34px; height: 34px; padding: 0;
            display: inline-flex; align-items: center; justify-content: center;
        }
    </style>
@endpush

@section('content')
<!-- hhkhkhj -->
@php
    // ✅ UI permission flags (Spatie)
    $canViewUsers   = auth()->user()?->can('view users') ?? false;
    $canCreateUsers = auth()->user()?->can('create users') ?? false;
    $canEditUsers   = auth()->user()?->can('edit users') ?? false;
    $canDeleteUsers = auth()->user()?->can('delete users') ?? false;
    $canAssignRoles = auth()->user()?->can('assign roles') ?? false;
@endphp

    <div id="username" class="page-section">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">Username</h5>
                    <small class="text-muted">Manage user accounts and access levels</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <input type="text" id="userSearch" class="form-control form-control-sm table-search"
                           placeholder="Search..." style="width:260px;">

                    {{-- ✅ Hide Add button if no permission --}}
                    @if($canCreateUsers)
                        <button class="btn btn-primary btn-sm px-3" type="button" id="btnAddUser">
                            <i class="bi bi-plus-circle"></i> Add New
                        </button>
                    @endif
                </div>
            </div>

            <div class="card-body p-3">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100" id="userTable">
                        <thead class="table-light text-uppercase small">
                        <tr>
                            <th>User Name</th>
                            <th>Name</th>
                            <th>Position</th>
                            <th>User Role</th>
                            <th width="120" class="text-end">Action</th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>

                    {{-- Optional: if user lacks view permission, show message --}}
                    @if(!$canViewUsers)
                        <div class="alert alert-warning mt-3 mb-0">
                            You do not have permission to view users.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- USER MODAL --}}
    <div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
            <form id="userForm" class="modal-content border-0 shadow-lg rounded-3">
                @csrf
                <input type="hidden" name="id" id="u_id">

                <div class="modal-header border-0 pb-0">
                    <div>
                        <h5 class="modal-title fw-semibold">
                            <i class="fas fa-user-cog me-2 text-primary"></i>
                            <span id="userModalTitle">Add User</span>
                        </h5>
                        <small class="text-muted">Enter user account details below</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body pt-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">User Role</label>
                            <select class="form-select" name="role_name" id="u_role" required
                                    {{ $canAssignRoles ? '' : 'disabled' }}>
                                <option value="" disabled selected>Select user role</option>
                            </select>
                            @if(!$canAssignRoles)
                                <small class="text-muted">You don’t have permission to change roles.</small>
                            @endif
                            <div class="invalid-feedback">User role is required</div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Full Name</label>
                            <input type="text" class="form-control" name="fullname" id="u_fullname" placeholder="Enter full name" required>
                            <div class="invalid-feedback">Full name is required</div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Position</label>
                            <input type="text" class="form-control" name="position" id="u_position" placeholder="Optional">
                        </div>

                        <div class="col-12">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" name="username" id="u_username" placeholder="Enter username" required>
                            <div class="invalid-feedback">Username is required</div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Password</label>
                            <input type="password" class="form-control" name="password" id="u_pass" placeholder="Enter password">
                        </div>

                        <div class="col-12">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" class="form-control" name="password_confirmation" id="u_pass2" placeholder="Re-enter password">
                        </div>

                        <small class="text-muted" id="pwNote">
                            * Leave password blank when editing to keep current password.
                        </small>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>

                    {{-- ✅ Hide save if no create/edit permission --}}
                    @if($canCreateUsers || $canEditUsers)
                        <button type="submit" class="btn btn-primary px-4" id="userModalSubmit">
                            <i class="fas fa-save me-1"></i> Save User
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <script>
        // ✅ Permission flags available to JS
        // hhkhkhj
        const PERM = {
            view:   @json($canViewUsers),
            create: @json($canCreateUsers),
            edit:   @json($canEditUsers),
            del:    @json($canDeleteUsers),
            assign: @json($canAssignRoles),
        };

        let userTable;
        let USER_CACHE = [];
        let USER_ROLES = [];

        $(document).ready(function () {
            userTable = $('#userTable').DataTable({
                processing: true,
                paging: true,
                searching: true,
                ordering: false,
                lengthChange: true,
                autoWidth: false,
                responsive: false,
                   dom:
  "<'dt-top row mb-2'l>" +
  "<'dt-scroll'rt>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
                pageLength: 10,
                columnDefs: [{ targets: [4], orderable:false, searchable:false, className:'text-end' }]
            });

            if (PERM.view) loadUsers();

            $('#userSearch').on('keyup', function(){ userTable.search(this.value).draw(); });

            // ✅ Add button (only exists if allowed)
            $('#btnAddUser').on('click', function(){
                openUserModal(null);
            });

            // ✅ Event delegation for action buttons (no inline onclick)
            $('#userTable tbody').on('click', '.btn-edit', function(){
                const id = $(this).data('id');
                const row = USER_CACHE.find(u => String(u.id) === String(id));
                if (!row) return;
                openUserModal(row);
            });

            $('#userTable tbody').on('click', '.btn-delete', function(){
                const id = $(this).data('id');
                const row = USER_CACHE.find(u => String(u.id) === String(id));
                if (!row) return;
                deleteUser(row.id, row.username ?? '');
            });

            $('#userForm').on('submit', function(e){
                e.preventDefault();
                saveUser();
            });
        });

        function escapeHtml(str){
            return String(str ?? '')
                .replaceAll('&','&amp;')
                .replaceAll('<','&lt;')
                .replaceAll('>','&gt;')
                .replaceAll('"','&quot;')
                .replaceAll("'","&#039;");
        }

        function loadUsers() {
            ajaxRequest({
                method:'GET',
                url:'{{ route("setup.username.load-user") }}',
                data:null,
                successCallback:function(res){
                    if(!res.success) return;
                    USER_CACHE = res.data?.users || [];
                    USER_ROLES = res.data?.levels || [];
                    fillRoles(USER_ROLES);
                    renderUsers(USER_CACHE);
                }
            });
        }

        function fillRoles(roles) {
            const $sel = $('#u_role');
            $sel.empty().append(`<option value="" disabled selected>Select user role</option>`);
            roles.forEach(r => $sel.append(`<option value="${escapeHtml(r.name)}">${escapeHtml(r.name)}</option>`));
        }

        function renderUsers(rows) {
            userTable.clear().draw();

            const data = rows.map(r => {
                const username = escapeHtml(r.username);
                const fullname = escapeHtml(r.fullname);
                const position = escapeHtml(r.position);
                const roleName = escapeHtml(r.role_name);

                let actions = `<div class="d-flex justify-content-end gap-1">`;

                if (PERM.edit) {
                    actions += `
                        <button class="btn btn-sm btn-outline-success action-btn btn-edit" title="Edit" data-id="${r.id}">
                            <i class="fa fa-edit"></i>
                        </button>`;
                }

                if (PERM.del) {
                    actions += `
                        <button class="btn btn-sm btn-outline-danger action-btn btn-delete" title="Delete" data-id="${r.id}">
                            <i class="fa fa-trash"></i>
                        </button>`;
                }

                actions += `</div>`;

                return [username, fullname, position, roleName, actions];
            });

            userTable.rows.add(data).draw();
        }

        function openUserModal(row=null) {
            $('#userForm')[0].reset();
            $('#u_id').val('');
            fillRoles(USER_ROLES);

            const isEdit = !!row;

            if(isEdit){
                $('#userModalTitle').text('Edit Record');
                $('#u_id').val(row.id);
                $('#u_role').val(row.role_name ?? '');
                $('#u_fullname').val(row.fullname ?? '');
                $('#u_position').val(row.position ?? '');
                $('#u_username').val(row.username ?? '');
                $('#pwNote').show();

                // ✅ Password optional on edit
                $('#u_pass').prop('required', false);
                $('#u_pass2').prop('required', false);

                // ✅ If cannot assign roles, keep whatever is assigned but don't allow changes
                if (!PERM.assign) {
                    $('#u_role').prop('disabled', true);
                } else {
                    $('#u_role').prop('disabled', false);
                }
            } else {
                $('#userModalTitle').text('Add Record');
                $('#pwNote').hide();

                // ✅ Password required on create
                $('#u_pass').prop('required', true);
                $('#u_pass2').prop('required', true);

                // ✅ Creating a user requires assign roles too (practically)
                if (!PERM.assign) {
                    Swal.fire('Not allowed', 'You do not have permission to assign roles.', 'warning');
                    return;
                }
                $('#u_role').prop('disabled', false);
            }

            $('#userModal').modal('show');
        }

        function saveUser() {
            const isUpdate = $('#u_id').val() !== '';

            // ✅ Client-side permission guard (server still enforces)
            if (isUpdate && !PERM.edit) {
                Swal.fire('Not allowed', 'You do not have permission to edit users.', 'warning');
                return;
            }
            if (!isUpdate && !PERM.create) {
                Swal.fire('Not allowed', 'You do not have permission to create users.', 'warning');
                return;
            }

            ajaxRequest({
                method: isUpdate ? 'PUT' : 'POST',
                url: isUpdate
                    ? '{{ route("setup.username.update-user") }}'
                    : '{{ route("setup.username.create-user") }}',
                data: $('#userForm').serialize(),
                successCallback:function(res){
                    if(!res.success){
                        Swal.fire('Error', res.message || 'Failed', 'error');
                        return;
                    }
                    Swal.fire({ icon:'success', title: res.message || 'Saved', timer:1200, showConfirmButton:false });
                    $('#userModal').modal('hide');
                    loadUsers();
                },
                errorCallback:function(xhr){
                    if(xhr.status === 403){
                        Swal.fire('Forbidden', 'You are not allowed to do that.', 'error');
                        return;
                    }
                    if(xhr.status === 409){
                        Swal.fire('Conflict', xhr.responseJSON?.message || 'Conflict', 'warning');
                        return;
                    }
                    if(xhr.status === 422 && xhr.responseJSON?.errors){
                        const errs = xhr.responseJSON.errors;
                        Swal.fire('Validation', errs[Object.keys(errs)[0]][0], 'warning');
                        return;
                    }
                    Swal.fire('Server Error', 'Something went wrong.', 'error');
                }
            });
        }

        function deleteUser(id, username) {
            if (!PERM.del) {
                Swal.fire('Not allowed', 'You do not have permission to delete users.', 'warning');
                return;
            }

            Swal.fire({
                icon:'warning',
                title:'Delete user?',
                html:`<b>${escapeHtml(username)}</b>`,
                showCancelButton:true,
                confirmButtonText:'Delete',
                cancelButtonText:'Cancel',
                reverseButtons:true
            }).then(r=>{
                if(!r.isConfirmed) return;

                ajaxRequest({
                    method:'POST',
                    url:'{{ route("setup.username.delete-user") }}',
                    data:{ _token:'{{ csrf_token() }}', id:id },
                    successCallback:function(res){
                        if(res.success){
                            Swal.fire({ icon:'success', title:'Deleted', timer:1200, showConfirmButton:false });
                            loadUsers();
                        }else{
                            Swal.fire('Error', res.message || 'Delete failed', 'error');
                        }
                    },
                    errorCallback:function(xhr){
                        if(xhr.status === 403){
                            Swal.fire('Forbidden', 'You are not allowed to delete users.', 'error');
                            return;
                        }
                        Swal.fire('Error','Delete failed','error');
                    }
                });
            });
        }
    </script>
@endsection