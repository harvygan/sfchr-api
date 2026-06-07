<div class="modal fade" id="overtimePrintSettings" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="overtimePrintSettingsForm">
      @csrf
      <div class="modal-header">
        <div><h5 class="mb-1 fw-semibold">Overtime Print Settings</h5><small class="text-muted">Configure request and claim forms per branch</small></div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Branch</label><select class="form-select" name="branch_id" required><option value="">Select branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></div>
          <div class="col-md-6"><label class="form-label">Request Template</label><select class="form-select" name="request_template_type"><option value="template_a">Template A - Compact Gas Group Slip</option><option value="template_b">Template B - Itemized Request</option></select></div>
          <div class="col-md-6"><label class="form-label">Request Copies</label><input type="number" min="1" max="6" class="form-control" name="request_copy_count" value="4"></div>
          <div class="col-md-6"><label class="form-label">Claim Copies</label><input type="number" min="1" max="4" class="form-control" name="claim_copy_count" value="2"></div>
          <div class="col-12"><hr class="my-1"></div>
          <div class="col-md-6"><label class="form-label">Company Name</label><input class="form-control" name="company_name"></div>
          <div class="col-md-6"><label class="form-label">Address</label><input class="form-control" name="company_address"></div>
          <div class="col-md-6"><label class="form-label">Contact</label><input class="form-control" name="company_contact"></div>
          <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="company_email"></div>
          <div class="col-12"><label class="form-label">Footer Notes</label><textarea class="form-control" name="footer_notes" rows="2"></textarea></div>
          <div class="col-md-6 form-check ms-2"><input class="form-check-input" type="checkbox" value="1" name="show_logo" id="otShowLogo"><label class="form-check-label" for="otShowLogo">Show Logo</label></div>
          <div class="col-md-6 form-check ms-2"><input class="form-check-input" type="checkbox" value="1" name="auto_print" id="otAutoPrint"><label class="form-check-label" for="otAutoPrint">Auto Print After Open</label></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="overtimePrintSettingsSave"><i class="bi bi-check-circle me-1"></i> Save</button>
      </div>
    </form>
  </div>
</div>
