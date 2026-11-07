<div class="modal fade" id="tpSettings" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="tpSettingsForm">
      @csrf
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="fw-semibold mb-1">Travel Pass Print Settings</h5>
          <small class="text-muted">Configure print template per branch</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border d-flex gap-2 align-items-start py-2 mb-3">
          <i class="bi bi-building-gear text-primary mt-1"></i>
          <small class="text-muted">Settings are saved per branch. The Approved By name always comes from the Operations Manager selected during filing.</small>
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" name="branch_id" required>
              <option value="">Select branch</option>
              @foreach($branches as $b)
              <option value="{{ $b->id }}">{{ $b->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Template</label>
            <select class="form-select" name="template_type">
              <option value="template_a">Template A - 2 Signatories</option>
              <option value="template_b">Template B - 3 Signatories</option>
            </select>
          </div>
          <div class="col-12"><hr class="my-1"></div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Company Name</label>
            <input class="form-control" name="company_name">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Address</label>
            <input class="form-control" name="company_address">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Contact</label>
            <input class="form-control" name="company_contact">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Email</label>
            <input class="form-control" name="company_email" type="email">
          </div>
          <div class="col-12"><hr class="my-1"></div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Verified By</label>
            <input class="form-control" name="verified_by_name">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Verified By Position</label>
            <input class="form-control" name="verified_by_position">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Approved By Position</label>
            <input class="form-control" name="approved_by_position">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Noted By</label>
            <input class="form-control" name="noted_by_name">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Noted By Position</label>
            <input class="form-control" name="noted_by_position">
          </div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="show_logo" value="1" id="tpShowLogo">
              <label class="form-check-label" for="tpShowLogo">Show Logo</label>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="tpSaveBtn">
          <i class="bi bi-check-circle me-1"></i> Save
        </button>
      </div>
    </form>
  </div>
</div>
