@extends('layouts.app')

@section('title', 'Approver Setup')

@section('content')
<style>
  .approver-summary-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; padding: .8rem 1rem; width: 100%; text-align: left; transition: .15s; }
  button.approver-summary-card:hover, button.approver-summary-card.active { border-color: var(--bs-primary); box-shadow: 0 .2rem .7rem rgba(13,110,253,.12); }
  .approver-summary-card .summary-value { display: block; font-size: 1.35rem; font-weight: 700; line-height: 1.1; }
  .approver-summary-card .summary-label { color: var(--bs-secondary-color); font-size: .78rem; }
  .approver-scope-table th, .approver-scope-table td { vertical-align: middle; }
  .approver-scope-table td { white-space: normal; min-width: 8rem; }
  .approver-scope-table td:first-child, .approver-scope-table td:nth-child(2) { min-width: 12rem; }
  .approver-hierarchy-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; padding: .85rem; background: var(--bs-tertiary-bg); }
  .approver-hierarchy-card + .approver-hierarchy-card { margin-top: .65rem; }
  .approver-assignment-name { font-weight: 600; overflow-wrap: anywhere; }
  .approver-empty-state { border: 1px dashed var(--bs-border-color); border-radius: .75rem; padding: 2rem; text-align: center; background: var(--bs-tertiary-bg); }
  .approver-modal-scroll { max-height: 62vh; overflow-y: auto; }
  #approverScopeTableWrap .dt-layout-row, #pendingApproverTableWrap .dt-layout-row { flex-wrap: wrap; gap: .5rem; }
  #approverScopeTableWrap .dt-search input, #pendingApproverTableWrap .dt-search input { max-width: 100%; }
</style>

<div class="page-section">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div>
        <h5 class="mb-1">Approver Setup</h5>
        <small class="text-muted">Configure Department Approvers by Branch + Department. Each scope requires a Primary and may have one or more Backup Approvers.</small>
      </div>
      @can('manage approver setup')<button class="btn btn-primary btn-sm" id="newApproverAssignment"><i class="fas fa-plus me-1"></i>New Assignment</button>@endcan
    </div>
    <div class="card-body">
      <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#approverConfigurationPanel" type="button">Approver Configuration</button></li>
        @can('manage approver setup')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#pendingReassignmentsPanel" type="button">Pending Reassignments <span class="badge bg-warning text-dark ms-1" id="pendingReassignmentCount">0</span></button></li>
        @endcan
      </ul>

      <div class="tab-content">
        <div class="tab-pane fade show active" id="approverConfigurationPanel">
          <div class="row g-2 mb-3">
            <div class="col-6 col-lg-3"><button type="button" class="approver-summary-card" data-summary-filter="configured"><span class="summary-value text-primary" id="configuredScopeCount">0</span><span class="summary-label">Configured Scopes</span></button></div>
            <div class="col-6 col-lg-3"><button type="button" class="approver-summary-card" data-summary-filter="missing_primary"><span class="summary-value text-warning" id="missingPrimaryCount">0</span><span class="summary-label">Missing Primary</span></button></div>
            <div class="col-6 col-lg-3"><button type="button" class="approver-summary-card" data-summary-filter="primary_unavailable"><span class="summary-value text-danger" id="primaryUnavailableCount">0</span><span class="summary-label">Primary Unavailable</span></button></div>
            <div class="col-6 col-lg-3"><button type="button" class="approver-summary-card" data-summary-filter="healthy"><span class="summary-value text-success" id="healthyScopeCount">0</span><span class="summary-label">Healthy Scopes</span></button></div>
          </div>

          <div class="row g-2 align-items-end mb-3">
            <div class="col-md-6 col-xl-4"><label class="form-label small mb-1" for="scopeBranchFilter">Branch</label><select class="form-select form-select-sm" id="scopeBranchFilter"><option value="">All Branches</option></select></div>
            <div class="col-md-6 col-xl-4"><label class="form-label small mb-1" for="scopeDepartmentFilter">Department</label><select class="form-select form-select-sm" id="scopeDepartmentFilter"><option value="">All Departments</option></select></div>
            <div class="col-md-6 col-xl-4"><label class="form-label small mb-1" for="scopeStatusFilter">Status</label><select class="form-select form-select-sm" id="scopeStatusFilter"><option value="">All</option><option value="configured">Configured</option><option value="healthy">Healthy</option><option value="missing_primary">Missing Primary</option><option value="primary_unavailable">Primary Unavailable</option><option value="permission_issue">Permission Issue</option></select></div>
          </div>

          <div id="approverScopeTableWrap">
            <table class="table table-hover approver-scope-table mb-0 w-100" id="approverHealthTable" style="width:100%">
              <thead class="table-light"><tr><th>Branch</th><th>Department</th><th>Primary Approver</th><th>Backup Approvers</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody></tbody>
            </table>
          </div>
          <div class="approver-empty-state d-none" id="approverScopeEmptyState">
            <i class="fas fa-user-shield fa-2x text-muted mb-3"></i><h6>No Department Approvers have been configured yet.</h6>
            <p class="text-muted mb-3">Start by assigning a Primary Approver to a Branch + Department scope.</p>
            @can('manage approver setup')<button type="button" class="btn btn-primary btn-sm" id="configureFirstScope">Configure First Scope</button>@endcan
          </div>
          <div class="text-center text-muted py-4 d-none" id="approverScopeNoResults">No scopes match the selected filters.</div>
        </div>

        @can('manage approver setup')
        <div class="tab-pane fade" id="pendingReassignmentsPanel">
          <div class="alert alert-light border small">Reassign pending Department approvals when the current Approver is unavailable. The system selects the next eligible configured Approver.</div>
          <div id="pendingApproverTableWrap"><table class="table table-hover align-middle mb-0 w-100" id="pendingApproverRequests" style="width:100%">
            <thead class="table-light"><tr><th>Workflow</th><th>Request ID</th><th>Employee</th><th>Branch / Department</th><th>Current Approver</th><th class="text-end">Action</th></tr></thead><tbody></tbody>
          </table></div>
          <div class="text-center text-muted py-4 d-none" id="pendingReassignmentEmpty">No pending Department approvals require reassignment.</div>
        </div>
        @endcan
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="approverAssignmentModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><div><h5 class="modal-title" id="approverAssignmentModalTitle">Configure Approvers</h5><small class="text-muted" id="approverScopeSubtitle"></small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body approver-modal-scroll"><form id="approverAssignmentForm">
    <input type="hidden" name="id"><input type="hidden" name="priority">
    <div class="row g-3" id="approverScopeFields">
      <div class="col-md-6"><label class="form-label">Branch</label><select name="branch_id" class="form-select" required></select></div>
      <div class="col-md-6"><label class="form-label">Department</label><select name="department_id" class="form-select" required></select></div>
    </div>
    <div id="approverHierarchySection" class="mt-3 d-none">
      <div class="d-flex justify-content-between align-items-center mb-2"><h6 class="mb-0">Approver Hierarchy</h6><small class="text-muted">Primary first, then ordered Backups</small></div>
      <div id="approverHierarchyList"></div>
      @can('manage approver setup')<div class="d-flex flex-wrap gap-2 mt-3"><button type="button" class="btn btn-outline-primary btn-sm" id="assignPrimaryButton"><i class="fas fa-plus me-1"></i>Assign Primary</button><button type="button" class="btn btn-outline-secondary btn-sm" id="addBackupButton"><i class="fas fa-plus me-1"></i>Add Backup</button></div>@endcan
    </div>
    <div id="assignmentEditor" class="border rounded p-3 mt-3 d-none">
      <div class="d-flex justify-content-between align-items-center mb-3"><h6 class="mb-0" id="assignmentEditorTitle">New Assignment</h6><button type="button" class="btn-close" id="closeAssignmentEditor"></button></div>
      <div class="row g-3">
        <div class="col-md-4" id="assignmentRoleField"><label class="form-label">Role</label><select id="assignmentRole" class="form-select"><option value="primary">Primary</option><option value="backup">Backup</option></select><small class="text-muted" id="assignmentPriorityHelp"></small></div>
        <div class="col-md-8"><label class="form-label">Approver Employee</label><select name="approver_employee_id" class="form-select" required></select><small class="text-muted">Search by employee name, code, or position. Existing eligibility rules remain authoritative.</small></div>
        <div class="col-md-6"><label class="form-label">Effective From</label><input type="date" name="effective_from" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">Effective To <span class="text-muted fw-normal">(optional)</span></label><input type="date" name="effective_to" class="form-control"></div>
      </div>
      <div class="alert alert-danger d-none mt-3 mb-0" id="approverAssignmentErrors"></div>
      <div class="d-flex justify-content-end gap-2 mt-3"><button type="button" class="btn btn-outline-secondary" id="cancelAssignmentEditor">Cancel</button><button class="btn btn-primary" type="submit" id="assignmentSubmitButton">Save Assignment</button></div>
    </div>
  </form></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
</div></div></div>

@can('manage approver setup')
<div class="modal fade" id="approverReassignmentModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="approverReassignmentForm">
  <div class="modal-header"><h5 class="modal-title">Reassign Pending Approval</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <input type="hidden" name="workflow_type"><input type="hidden" name="request_id"><input type="hidden" name="expected_current_approver_employee_id">
    <dl class="row small mb-3"><dt class="col-4">Workflow</dt><dd class="col-8" id="reassignWorkflow"></dd><dt class="col-4">Request ID</dt><dd class="col-8" id="reassignRequestId"></dd><dt class="col-4">Employee</dt><dd class="col-8" id="reassignEmployee"></dd><dt class="col-4">Scope</dt><dd class="col-8" id="reassignScope"></dd><dt class="col-4">Current Approver</dt><dd class="col-8" id="reassignOwner"></dd></dl>
    <label class="form-label" for="reassignmentReason">Reason</label><textarea class="form-control" id="reassignmentReason" name="reason" rows="3" minlength="10" maxlength="2000" required placeholder="Explain why this pending approval must be reassigned."></textarea>
    <div class="form-text">The next eligible configured Approver is selected by the server. The target cannot be chosen manually.</div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-warning" type="submit">Reassign to Next Eligible Approver</button></div>
</form></div></div>
@endcan
@endsection

@section('scripts')
<script>
window.approverSetupRoutes = {
 data: @json(route('setup.approver-setup.data')),
 store: @json(route('setup.approver-setup.store')),
 update: @json(url('setup/approver-setup/assignments')),
 end: @json(url('setup/approver-setup/assignments')),
 deactivate: @json(url('setup/approver-setup/assignments')),
 reassign: @json(route('setup.approver-setup.reassign'))
};
window.canManageApproverSetup = @can('manage approver setup') true @else false @endcan;
</script>
<script src="{{ asset('js/setup/approver_setup.js') }}"></script>
@endsection
