<div class="modal fade" id="leavePrintSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="leavePrintSettingsForm">
      @csrf
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-semibold mb-0">Leave Request Form Print Settings</h5>
          <small class="text-muted">Company header and signatory defaults for Leave Request Form printouts.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Company Name</label>
            <input type="text" class="form-control" name="company_name" id="leaveCompanyName">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Company Email</label>
            <input type="email" class="form-control" name="company_email" id="leaveCompanyEmail">
          </div>
          <div class="col-md-8">
            <label class="form-label fw-semibold">Company Address</label>
            <input type="text" class="form-control" name="company_address" id="leaveCompanyAddress">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold">Company Contact</label>
            <input type="text" class="form-control" name="company_contact" id="leaveCompanyContact">
          </div>
          <div class="col-12">
            <hr class="my-1">
            <h6 class="mb-0">Signatory Labels</h6>
            <small class="text-muted">Each signatory uses a role label and a signature caption. Names from the leave workflow are filled automatically.</small>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Approved By Role Label</label>
            <input type="text" class="form-control" name="approved_by_label" id="leaveApprovedByLabel">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Approved By Signature Caption</label>
            <input type="text" class="form-control" name="approved_by_signature_label" id="leaveApprovedBySignatureLabel">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">President / Vice President Name</label>
            <input type="text" class="form-control" name="president_name" id="leavePresidentName">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">President / Vice President Role Label</label>
            <input type="text" class="form-control" name="president_label" id="leavePresidentLabel">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">President / Vice President Signature Caption</label>
            <input type="text" class="form-control" name="president_signature_label" id="leavePresidentSignatureLabel">
          </div>
          <div class="col-md-6 d-flex align-items-end">
            <div class="d-flex flex-wrap gap-4 pb-2">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" value="1" name="show_logo" id="leaveShowLogo">
                <label class="form-check-label" for="leaveShowLogo">Show Logo</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" value="1" name="auto_print" id="leaveAutoPrint">
                <label class="form-check-label" for="leaveAutoPrint">Auto Print After Open</label>
              </div>
            </div>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold">Footer Notes</label>
            <textarea class="form-control" name="footer_notes" id="leaveFooterNotes" rows="3"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="submit" class="btn btn-primary" id="btnSaveLeavePrintSettings">Save Settings</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </form>
  </div>
</div>
