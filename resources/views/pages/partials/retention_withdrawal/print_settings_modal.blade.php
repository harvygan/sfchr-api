<div class="modal fade" id="retentionWithdrawalPrintSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form class="modal-content" id="retentionWithdrawalPrintSettingsForm">
      @csrf
      <div class="modal-header"><h5 class="modal-title">Retention Withdrawal Print Settings</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Company Name</label><input class="form-control" name="company_name" id="retentionWithdrawalCompanyName"></div>
        <div class="col-md-6"><label class="form-label">Company Email</label><input class="form-control" type="email" name="company_email" id="retentionWithdrawalCompanyEmail"></div>
        <div class="col-md-8"><label class="form-label">Company Address</label><input class="form-control" name="company_address" id="retentionWithdrawalCompanyAddress"></div>
        <div class="col-md-4"><label class="form-label">Company Contact</label><input class="form-control" name="company_contact" id="retentionWithdrawalCompanyContact"></div>
        <div class="col-md-6 form-check ms-2"><input class="form-check-input" type="checkbox" value="1" name="show_logo" id="retentionWithdrawalShowLogo"><label class="form-check-label" for="retentionWithdrawalShowLogo">Show Logo</label></div>
        <div class="col-md-5 form-check"><input class="form-check-input" type="checkbox" value="1" name="auto_print" id="retentionWithdrawalAutoPrint"><label class="form-check-label" for="retentionWithdrawalAutoPrint">Auto Print After Open</label></div>
        <div class="col-12"><label class="form-label">Footer Notes</label><textarea class="form-control" name="footer_notes" id="retentionWithdrawalFooterNotes" rows="3"></textarea></div>
      </div></div>
      <div class="modal-footer"><button class="btn btn-primary" type="submit">Save Settings</button><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Close</button></div>
    </form>
  </div>
</div>
