<div class="modal fade" id="valePrintSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form class="modal-content" id="valePrintSettingsForm">
      @csrf
      <div class="modal-header"><h5 class="modal-title">Vale Request Form Print Settings</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Company Name</label><input class="form-control" name="company_name" id="valeCompanyName"></div>
        <div class="col-md-6"><label class="form-label">Company Email</label><input class="form-control" type="email" name="company_email" id="valeCompanyEmail"></div>
        <div class="col-md-8"><label class="form-label">Company Address</label><input class="form-control" name="company_address" id="valeCompanyAddress"></div>
        <div class="col-md-4"><label class="form-label">Company Contact</label><input class="form-control" name="company_contact" id="valeCompanyContact"></div>
        <div class="col-md-6 form-check ms-2"><input class="form-check-input" type="checkbox" value="1" name="show_logo" id="valeShowLogo"><label class="form-check-label" for="valeShowLogo">Show Logo</label></div>
        <div class="col-md-5 form-check"><input class="form-check-input" type="checkbox" value="1" name="auto_print" id="valeAutoPrint"><label class="form-check-label" for="valeAutoPrint">Auto Print After Open</label></div>
        <div class="col-12"><label class="form-label">Footer Notes</label><textarea class="form-control" name="footer_notes" id="valeFooterNotes" rows="3"></textarea></div>
      </div></div>
      <div class="modal-footer"><button class="btn btn-primary" type="submit" id="btnSaveValePrintSettings">Save Settings</button><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Close</button></div>
    </form>
  </div>
</div>
