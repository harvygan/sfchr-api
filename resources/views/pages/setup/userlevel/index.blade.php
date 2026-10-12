@extends('layouts.app')

@section('title', 'User Level')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<style>
  /* ===== General Card/Table Styles ===== */
  #userlevel .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #ulSearch{ height:38px; }
  #ulTable{ width:100% !important; margin:0 !important; }
  #ulTable th, #ulTable td{ white-space:nowrap; vertical-align:middle; }

  .action-btn{
    width:34px; height:34px; padding:0;
    display:inline-flex; align-items:center; justify-content:center;
  }

  /* ===== Privileges Modal ===== */
  #privModal .modal-dialog{ max-width:980px; }
  #privModal .modal-content{ border:0; border-radius:14px; overflow:hidden; }
  #privModal .modal-header, #privModal .modal-footer{
    background:#fff;
    border-color: rgba(0,0,0,.08);
  }

  #privModal .modal-body{
    background:#f8fafc;
    height:70vh;
    overflow:auto;
    padding:20px 28px !important;
  }

  #privModal .nav-tabs{
    border-bottom:1px solid var(--theme-border) !important;
  }
  #privModal .nav-tabs .nav-link{
    border:1px solid transparent !important;
    border-radius:8px 8px 0 0;
    background:transparent !important;
    color:var(--theme-muted) !important;
  }
  #privModal .nav-tabs .nav-link:hover,
  #privModal .nav-tabs .nav-link:focus{
    color:var(--theme-primary) !important;
  }
  #privModal .nav-tabs .nav-link.active{
    border-color:var(--theme-border) !important;
    border-bottom-color:var(--theme-surface) !important;
    background:color-mix(in srgb, var(--theme-primary) 10%, var(--theme-surface)) !important;
    color:var(--theme-primary) !important;
  }

  .priv-section{
    background:#fff;
    border:1px solid rgba(0,0,0,.08);
    border-radius:12px;
    padding:12px;
    margin-bottom:12px;
  }
  .priv-title{
    font-weight:700;
    font-size:14px;
    margin-bottom:10px;
    color:#0f172a;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
  }

  .priv-actions{
    display:flex;
    align-items:center;
    gap:10px;
    font-weight:600;
    font-size:12px;
    color:#334155;
  }
  .priv-actions .form-check{
    margin:0;
    display:flex;
    align-items:center;
    gap:6px;
  }
  .priv-actions .form-check-input{
    margin-top:0;
    width:18px; height:18px;
    cursor:pointer;
  }

  .priv-grid{
    display:grid;
    grid-template-columns: repeat(3, minmax(0,1fr));
    gap:10px;
  }
  @media (max-width:992px){ .priv-grid{ grid-template-columns:repeat(2,1fr); } }
  @media (max-width:576px){ .priv-grid{ grid-template-columns:1fr; } }

  .priv-item{
    display:flex;
    align-items:center;
    gap:10px;
    padding:10px 12px;
    border:1px solid rgba(0,0,0,.08);
    border-radius:10px;
    background:#fff;
  }
  .priv-item:hover{
    border-color: rgba(13,110,253,.35);
    box-shadow: 0 6px 16px rgba(2,6,23,.05);
  }
  .priv-item .form-check-input{ width:18px; height:18px; margin-top:0; }
  .priv-item label{ margin:0; font-size:14px; color:#0f172a; user-select:none; }

  .header-perm{
    display:flex;
    align-items:center;
    gap:8px;
  }
  .header-perm .form-check-input{
    width:18px;
    height:18px;
    margin-top:0;
  }
  .header-perm label{
    margin:0;
    font-weight:700;
    font-size:14px;
    color:#0f172a;
    user-select:none;
  }
</style>
@endpush

@section('content')
<div id="userlevel" class="page-section setup-core-pagination-page">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">User Level</h5>
        <small class="text-muted">Manage user levels and privileges</small>
      </div>
      <div class="d-flex align-items-center gap-2">
        <input type="text" id="ulSearch" class="form-control form-control-sm table-search" placeholder="Search..." style="width:260px;">
        @can('create roles')
          <button class="btn btn-primary btn-sm px-3" type="button" onclick="openLevelModal()">
            <i class="bi bi-plus-circle"></i> Add New
          </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="ulTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="80">ID</th>
              <th>Role Name</th>
              <th width="150">Context</th>
              <th width="140" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="ulTable" data-page-window="adjacent"></div>
    </div>
  </div>
</div>

{{-- =========================
   Add/Edit Role Modal
========================== --}}
<div class="modal fade" id="levelModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
    <form id="levelForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="role_id" id="role_id">
      <input type="hidden" name="is_employee_role" value="0">
      <input type="hidden" name="confirm_context_change" id="confirm_context_change" value="0">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-layer-group me-2 text-primary"></i>
            <span id="levelModalTitle">Add Role</span>
          </h5>
          <small class="text-muted">Enter role details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Role Name</label>
            <input type="text" class="form-control" name="code" id="role_name" placeholder="e.g. ADMIN, HR, STAFF" required>
            <div class="invalid-feedback">Role name is required</div>
          </div>
          <div class="col-12">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" name="is_employee_role" value="1" id="is_employee_role">
              <label class="form-check-label fw-semibold" for="is_employee_role">Employee Pages role</label>
            </div>
            <small class="text-muted">Employee Pages roles can be assigned only to accounts explicitly classified for Employee Pages and may receive only Employee or shared permissions.</small>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4" id="levelModalSubmit">
          <i class="fas fa-save me-1"></i> Save Role
        </button>
      </div>
    </form>
  </div>
</div>

{{-- =========================
   Privileges Modal
========================== --}}
<div class="modal fade" id="privModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <form id="privForm" class="modal-content shadow-lg">
      @csrf
      <input type="hidden" name="role_id" id="priv_role_id">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-semibold" id="privTitle">Privileges</h5>
          <small class="text-muted" id="privSub">Select what this role can access</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="alert alert-danger d-none" id="privIntegrityWarning" role="alert"></div>
        <ul class="nav nav-tabs mb-0" id="privTabs">
          <li class="nav-item">
            <button type="button" class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-pages">
              Page Access
            </button>
          </li>
          <li class="nav-item">
            <button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-perms">
              Action Permissions
            </button>
          </li>
        </ul>

        <div class="tab-content">
          <div class="tab-pane fade show active" id="tab-pages">
            <div id="pages-sections"></div>
          </div>

          <div class="tab-pane fade" id="tab-perms">
            <div id="perms-sections"></div>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Close</button>
        <button type="submit" class="btn btn-primary px-4">
          <i class="fas fa-save me-1"></i> Save
        </button>
      </div>
    </form>
  </div>
</div>
@endsection

@section('scripts')
<script>
  window.userLevelConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      load: @json(route('setup.userlevel.load-level')),
      create: @json(route('setup.userlevel.create-level')),
      update: @json(route('setup.userlevel.update-level')),
      delete: @json(route('setup.userlevel.delete-level')),
      savePrivileges: @json(route('setup.userlevel.privileges-save'))
    },
    routeTemplates: {
      privileges: @json(route('setup.userlevel.privileges', ['levid' => ':id']))
    },
    permissions: {
      editRoles: @can('edit roles') true @else false @endcan,
      assignPermissions: @can('assign permissions') true @else false @endcan,
      deleteRoles: @can('delete roles') true @else false @endcan
    }
  };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/userlevel.js') }}"></script>
@endsection
