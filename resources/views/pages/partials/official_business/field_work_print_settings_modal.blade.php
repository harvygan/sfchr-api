<div class="modal fade" id="fieldWorkPrintSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="fieldWorkPrintSettingsForm">
      @csrf
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-semibold mb-0">Official Business Print Settings</h5>
          <small class="text-muted">Company header and default signatory details for Official Business printouts.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Company Name</label>
            <input type="text" class="form-control" name="company_name" id="fwCompanyName">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Company Email</label>
            <input type="email" class="form-control" name="company_email" id="fwCompanyEmail">
          </div>
          <div class="col-md-8">
            <label class="form-label fw-semibold">Company Address</label>
            <input type="text" class="form-control" name="company_address" id="fwCompanyAddress">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold">Company Contact</label>
            <input type="text" class="form-control" name="company_contact" id="fwCompanyContact">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Default Approved By</label>
            <input type="text" class="form-control" name="default_approved_by" id="fwDefaultApprovedBy">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Operations Manager Name</label>
            <input type="text" class="form-control" name="operations_manager_name" id="fwOperationsManagerName">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Operations Manager Signature Label</label>
            <input type="text" class="form-control" name="operations_manager_signature_label" id="fwOperationsManagerSignatureLabel" required>
          </div>
          <div class="col-md-6 d-flex align-items-end">
            <div class="d-flex flex-wrap gap-4 pb-2">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" value="1" name="show_logo" id="fwShowLogo">
                <label class="form-check-label" for="fwShowLogo">Show Logo</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" value="1" name="auto_print" id="fwAutoPrint">
                <label class="form-check-label" for="fwAutoPrint">Auto Print After Open</label>
              </div>
            </div>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold">Footer Notes</label>
            <textarea class="form-control" name="footer_notes" id="fwFooterNotes" rows="3"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="submit" class="btn btn-primary" id="btnSaveFieldWorkPrintSettings">Save Settings</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </form>
  </div>
</div>
