@extends('layouts.app')

@section('title', 'User Level')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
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
    padding:16px;
  }
  
/* Remove nav-tabs bottom border line */
#privModal .nav-tabs{
  border-bottom: none !important;
}

/* Remove border from tab buttons */
#privModal .nav-tabs .nav-link{
  border: none !important;
}

/* Remove active tab bottom border */
#privModal .nav-tabs .nav-link.active{
  border: none !important;
  background: #fff !important;
}

#privModal .modal-body{
  padding: 20px 28px !important;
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

  /* select-all block */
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
</style>
@endpush

@section('content')
<div id="userlevel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">User Level</h5>
        <small class="text-muted">Manage user levels and privileges</small>
      </div>
      <div class="d-flex align-items-center gap-2">
        <input type="text" id="ulSearch" class="form-control form-control-sm" placeholder="Search..." style="width:260px;">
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
              <th width="140" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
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
   ✅ Page Access has 3 visible sections (Setup/Reports/Transactions)
   ✅ Page Access: Select All per section
   ✅ Action Permissions: Select All per PAGE GROUP (like your Deduction/Userlevel style)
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

        {{-- Tabs --}}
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

          {{-- PAGE ACCESS TAB --}}
          <div class="tab-pane fade show active" id="tab-pages">

            <div class="priv-section" data-scope="pages-setup">
              <div class="priv-title">
                <span>Setup</span>
                <div class="priv-actions">
                  <div class="form-check">
                    <input class="form-check-input js-select-all" type="checkbox" id="sa_pages_setup"
                           data-target="#pages-setup">
                    <label class="form-check-label" for="sa_pages_setup">Select All</label>
                  </div>
                </div>
              </div>
              <div class="priv-grid" id="pages-setup"></div>
            </div>

            <div class="priv-section" data-scope="pages-report">
              <div class="priv-title">
                <span>Reports</span>
                <div class="priv-actions">
                  <div class="form-check">
                    <input class="form-check-input js-select-all" type="checkbox" id="sa_pages_report"
                           data-target="#pages-report">
                    <label class="form-check-label" for="sa_pages_report">Select All</label>
                  </div>
                </div>
              </div>
              <div class="priv-grid" id="pages-report"></div>
            </div>

            <div class="priv-section" data-scope="pages-transaction">
              <div class="priv-title">
                <span>Transactions</span>
                <div class="priv-actions">
                  <div class="form-check">
                    <input class="form-check-input js-select-all" type="checkbox" id="sa_pages_transaction"
                           data-target="#pages-transaction">
                    <label class="form-check-label" for="sa_pages_transaction">Select All</label>
                  </div>
                </div>
              </div>
              <div class="priv-grid" id="pages-transaction"></div>
            </div>

          </div>

          {{-- PERMISSION TAB --}}
          <div class="tab-pane fade" id="tab-perms">

            <div class="priv-section" data-scope="perms-setup">
              <div class="priv-title">
                <span>Setup</span>
                {{-- NOTE: section-level select all is optional; you asked per page group, so we keep it simple --}}
              </div>
              <div id="perms-setup"></div>
            </div>

            <div class="priv-section" data-scope="perms-report">
              <div class="priv-title">
                <span>Reports</span>
              </div>
              <div id="perms-report"></div>
            </div>

            <div class="priv-section" data-scope="perms-transaction">
              <div class="priv-title">
                <span>Transactions</span>
              </div>
              <div id="perms-transaction"></div>
            </div>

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

<script>
  let ulTable;

  $(document).ready(function () {

    ulTable = $('#ulTable').DataTable({
      processing:true,
      paging:true,
      searching:true,
      ordering:false,
      lengthChange:true,
      autoWidth:false,
      responsive:false,
      dom:
        "<'dt-top row mb-2'l>" +
        "<'dt-scroll'rt>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
      pageLength:10,
      columnDefs:[
        { targets:[2], orderable:false, searchable:false, className:'text-end' }
      ]
    });

    loadRoles();

    $('#ulSearch').on('keyup', () => ulTable.search($('#ulSearch').val()).draw());
    $('#levelForm').on('submit', e => { e.preventDefault(); saveRole(); });
    $('#privForm').on('submit', e => { e.preventDefault(); savePrivileges(); });

    // ✅ Page Access Select All per section (Setup/Reports/Transactions)
    $(document).on('change', '.js-select-all', function(){
      const target = $(this).data('target'); // e.g. "#pages-setup"
      const checked = $(this).is(':checked');

      $(target).find('input[name="permissions[]"]').prop('checked', checked);
    });

    // ✅ Action Permission: Select All PER PAGE GROUP (NOT whole setup/report)
    $(document).on('change', '.group-select-all', function(){
      const pageKey = $(this).data('page');
      const checked = $(this).is(':checked');

      $(`.permission-checkbox[data-page="${pageKey}"]`).prop('checked', checked);
    });

    // ✅ Auto sync: when user clicks any checkbox
    $(document).on('change', 'input[name="permissions[]"]', function(){

      // sync page access select-all
      syncSelectAll('#pages-setup', '#sa_pages_setup');
      syncSelectAll('#pages-report', '#sa_pages_report');
      syncSelectAll('#pages-transaction', '#sa_pages_transaction');

      // sync group (per page) select-all in permissions tab
      const pageKey = $(this).data('page');
      if(pageKey){
        syncGroupSelectAll(pageKey);
      }
    });

  });

  function syncSelectAll(containerSel, selectAllSel){
    const $c = $(containerSel);
    const $sa = $(selectAllSel);

    const total = $c.find('input[name="permissions[]"]').length;
    if(total === 0){ $sa.prop('checked', false); return; }

    const checked = $c.find('input[name="permissions[]"]:checked').length;
    $sa.prop('checked', total === checked);
  }

  function syncGroupSelectAll(pageKey){
    const total = $(`.permission-checkbox[data-page="${pageKey}"]`).length;
    const checked = $(`.permission-checkbox[data-page="${pageKey}"]:checked`).length;

    const $sa = $(`.group-select-all[data-page="${pageKey}"]`);
    if(total === 0){ $sa.prop('checked', false); return; }

    $sa.prop('checked', total === checked);
  }

  function loadRoles(){
    ajaxRequest({
      method:'GET',
      url:'{{ route("setup.userlevel.load-level") }}',
      data:null,
      successCallback: res => {
        if(res.success) renderRoles(res.data.levels || []);
      }
    });
  }

  function renderRoles(rows) {
    ulTable.clear().draw();

    const data = rows.map(r => ([
      r.id,
      r.name,
      `<div class="d-flex justify-content-end gap-1">
        @can('edit roles')
          <button class="btn btn-sm btn-outline-success action-btn" title="Edit"
            onclick='openLevelModal(${JSON.stringify(r)})'>
            <i class="fa fa-edit"></i>
          </button>
        @endcan

        @can('assign permissions')
          <button class="btn btn-sm btn-outline-primary action-btn" title="Privileges"
            onclick="openPrivileges(${r.id}, '${String(r.name).replace(/'/g,"\\'")}')">
            <i class="fas fa-user-shield"></i>
          </button>
        @endcan

        @can('delete roles')
          <button class="btn btn-sm btn-outline-danger action-btn" title="Delete"
            onclick="deleteRole(${r.id}, '${String(r.name).replace(/'/g,"\\'")}')">
            <i class="fa fa-trash"></i>
          </button>
        @endcan
      </div>`
    ]));

    ulTable.rows.add(data).draw();
  }

  function openLevelModal(row=null){
    $('#levelForm')[0].reset();
    $('#role_id').val('');
    $('#levelModalTitle').text(row ? 'Edit Role' : 'Add Role');

    if(row){
      $('#role_id').val(row.id);
      $('#role_name').val(row.name ?? '');
    }

    $('#levelModal').modal('show');
  }

  function saveRole(){
    const isUpdate = $('#role_id').val() !== '';

    ajaxRequest({
      method: isUpdate ? 'PUT' : 'POST',
      url: isUpdate ? '{{ route("setup.userlevel.update-level") }}' : '{{ route("setup.userlevel.create-level") }}',
      data: $('#levelForm').serialize(),
      successCallback: res => {
        if(!res.success){
          Swal.fire('Error', res.message || 'Failed', 'error');
          return;
        }

        Swal.fire({ icon:'success', title: res.message || 'Saved', timer:1200, showConfirmButton:false });
        $('#levelModal').modal('hide');
        loadRoles();
      },
      errorCallback: xhr => {
        if(xhr.status===409){
          Swal.fire('Duplicate', xhr.responseJSON?.message || 'Duplicate role', 'warning');
          return;
        }
        if(xhr.status===422 && xhr.responseJSON?.errors){
          const k = Object.keys(xhr.responseJSON.errors)[0];
          Swal.fire('Validation', xhr.responseJSON.errors[k][0], 'warning');
          return;
        }
        Swal.fire('Server Error', 'Something went wrong.', 'error');
      }
    });
  }

  function deleteRole(role_id, name) {
    Swal.fire({
      icon: 'warning',
      title: 'Delete role?',
      html: `<b>${name}</b>`,
      showCancelButton: true,
      confirmButtonText: 'Delete',
      cancelButtonText: 'Cancel',
      reverseButtons: true
    }).then(r => {
      if (!r.isConfirmed) return;

      ajaxRequest({
        method: 'POST',
        url: '{{ route("setup.userlevel.delete-level") }}',
        data: { _token: '{{ csrf_token() }}', role_id },
        successCallback: res => {
          if (res.success) {
            Swal.fire({ icon: 'success', title: 'Deleted', timer: 1200, showConfirmButton: false });
            loadRoles();
          } else {
            Swal.fire('Error', res.message || 'Delete failed', 'error');
          }
        },
        errorCallback: xhr => {
          Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed', 'error');
        }
      });
    });
  }

  function openPrivileges(role_id, name) {
    const url = "{{ route('setup.userlevel.privileges', ['levid' => ':id']) }}".replace(':id', role_id);
    
    ajaxRequest({
      method: 'GET',
      url: url,
      successCallback: res => {
        if (!res.success) return;

        const assigned = new Set(res.data.assigned || []);
        const perms = res.data.permissions || [];

        $('#priv_role_id').val(role_id);
        $('#privTitle').text(`Privileges - ${name}`);

        // ✅ clear containers
        $('#pages-setup, #pages-report, #pages-transaction').empty();
        $('#perms-setup, #perms-report, #perms-transaction').empty();

        // reset select-all
        $('#sa_pages_setup, #sa_pages_report, #sa_pages_transaction').prop('checked', false);

        // ===== Page Access (3 sections) =====
        const pageMap = {
          setup:'#pages-setup',
          report:'#pages-report',
          transaction:'#pages-transaction'
        };

        perms.forEach(p => {
        const group = (p.group || '').toLowerCase();
        const sub = (p.sub_group || '').toLowerCase();
        if(sub !== 'page') return;
        if(!pageMap[group]) return;

        const label = p.fname || p.sub_name || p.name || '';
        if(!label) return;

        const checked = assigned.has(p.id) ? 'checked' : '';
        $(pageMap[group]).append(`
          <div class="priv-item">
            <input class="form-check-input" type="checkbox"
              name="permissions[]" value="${p.id}"
              id="p_${p.id}" ${checked}>
            <label for="p_${p.id}">${label}</label>
          </div>
        `);
      });

        // ===== Action Permissions grouped by page, with Select All per page group =====
        const permMap = {}; // { group: { pageName: [perm] } }

        perms.forEach(p => {
          const group = (p.group || '').toLowerCase();
          const sub = (p.sub_group || '').toLowerCase();
          if(sub !== 'permission') return;

          const page = p.sub_name || 'Other';
          if(!permMap[group]) permMap[group] = {};
          if(!permMap[group][page]) permMap[group][page] = [];
          permMap[group][page].push(p);
        });

        const permContainerMap = {
          setup: '#perms-setup',
          report: '#perms-report',
          transaction: '#perms-transaction'
        };

        Object.keys(permMap).forEach(group => {
          const container = permContainerMap[group];
          if(!container) return;

          Object.keys(permMap[group]).forEach(page => {
            const permsForPage = permMap[group][page];

            // de-dupe by name
            const uniquePerms = Array.from(new Map(permsForPage.map(x => [x.name, x])).values());

            const pageKey = group + "_" + String(page).replace(/\s+/g,'_');

            const pageSection = $(`
              <div class="priv-section" style="margin:0 0 12px 0;">
                <div class="priv-title">
                  <span>${page}</span>
                  <div class="priv-actions">
                    <div class="form-check">
                      <input class="form-check-input group-select-all" type="checkbox"
                             id="sa_group_${pageKey}" data-page="${pageKey}">
                      <label class="form-check-label" for="sa_group_${pageKey}">Select All</label>
                    </div>
                  </div>
                </div>
                <div class="priv-grid" data-page="${pageKey}"></div>
              </div>
            `);

            uniquePerms.forEach(p => {
            const checked = assigned.has(p.id) ? 'checked' : '';
            pageSection.find('.priv-grid').append(`
              <div class="priv-item">
                <input class="form-check-input permission-checkbox"
                  type="checkbox"
                  name="permissions[]"
                  value="${p.id}"
                  data-page="${pageKey}"
                  id="p_${p.id}" ${checked}>
                <label for="p_${p.id}">${p.fname || p.name}</label>
              </div>
            `);
          });

            $(container).append(pageSection);

            // sync group select-all after adding
            syncGroupSelectAll(pageKey);
          });
        });

        // ✅ sync page access select-all state after rendering
        syncSelectAll('#pages-setup', '#sa_pages_setup');
        syncSelectAll('#pages-report', '#sa_pages_report');
        syncSelectAll('#pages-transaction', '#sa_pages_transaction');

        $('#privModal').modal('show');
      }
    });
  }

  function savePrivileges(){
    ajaxRequest({
      method:'POST',
      url:'{{ route("setup.userlevel.privileges-save") }}',
      data:$('#privForm').serialize(),
      successCallback: res => {
        if(res.success){
          Swal.fire({ icon:'success', title: res.message || 'Saved', timer:1200, showConfirmButton:false });
          $('#privModal').modal('hide');
        }else{
          Swal.fire('Error', res.message || 'Failed', 'error');
        }
      },
      errorCallback: () => Swal.fire('Error', 'Failed to save privileges', 'error')
    });
  }
</script>
@endsection