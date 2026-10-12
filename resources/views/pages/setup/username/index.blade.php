@extends('layouts.app')

@section('title', 'Username')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
    <link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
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

    <div id="username" class="page-section setup-core-pagination-page">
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
                            <th width="70">#</th>
                            <th>Username</th>
                            <th>Full Name</th>
                            <th>Position</th>
                            <th>Context</th>
                            <th>Role</th>
                            <th class="text-end">Action</th>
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
                <div class="dt-bottom-host" data-table-host="userTable" data-page-window="adjacent"></div>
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
                            <label class="form-label">Account Context</label>
                            <div><span class="badge bg-secondary" id="u_context_badge">Back Office</span></div>
                            <small class="text-muted">Context is stored on the account and cannot be edited through Username Management.</small>
                        </div>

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
                            <select class="form-select" name="position_id" id="u_position_id" required>
                                <option value="" disabled selected>Select Position</option>
                            </select>
                            <div class="invalid-feedback">Select a Position from Position Setup.</div>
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
@endsection

@section('scripts')
<script>
    window.usernameConfig = {
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json($canViewUsers),
            create: @json($canCreateUsers),
            edit: @json($canEditUsers),
            del: @json($canDeleteUsers),
            assign: @json($canAssignRoles),
        },
        routes: {
            load: @json(route('setup.username.load-user')),
            create: @json(route('setup.username.create-user')),
            update: @json(route('setup.username.update-user')),
            delete: @json(route('setup.username.delete-user')),
        }
    };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/username.js') }}"></script>
@endsection
