@extends('layouts.app')
@section('title', 'Government Loans')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/transaction/government_loans.css') }}?v={{ filemtime(public_path('css/transaction/government_loans.css')) }}">
@endpush

@section('content')
<div class="page-section government-loan-page" id="governmentLoanAdminPage">
  <div class="card border-0 shadow-sm government-loan-page-card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center gap-3">
      <div>
        <h5 class="mb-0 fw-semibold">Government Loans</h5>
        <small class="text-muted">Manage government loan processing, official terms, and activation schedules.</small>
      </div>
      <input type="text" id="governmentLoanAdminSearch" class="form-control form-control-sm table-search" placeholder="Search government loans..." aria-label="Search government loans">
    </div>

    <div class="card-body p-3">
      <div class="government-loan-filter-panel">
        <div class="government-loan-filter-field">
          <label class="form-label" for="governmentLoanAdminStatus">Status</label>
          <select class="form-select" id="governmentLoanAdminStatus">
            <option value="all">All</option>
            <option value="pending_admin">Pending Admin</option>
            <option value="active">Active</option>
            <option value="completed">Completed</option>
            <option value="rejected">Disapproved</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
        <div class="government-loan-filter-field">
          <label class="form-label" for="governmentLoanAdminAgencyStatus">Agency Status</label>
          <select class="form-select" id="governmentLoanAdminAgencyStatus">
            <option value="">All</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="declined">Declined</option>
          </select>
        </div>
        <div class="government-loan-filter-help">Tip: Select a loan status and agency status to narrow the applications.</div>
      </div>

      <div class="alert alert-danger d-none" id="governmentLoanAdminError" role="alert"></div>

      <div class="government-loan-table-shell">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="governmentLoanAdminTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th class="government-loan-index">#</th>
                <th>Employee</th>
                <th>Agency</th>
                <th>Loan Type</th>
                <th class="text-end">Requested</th>
                <th>Status</th>
                <th>Agency Status</th>
                <th class="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td colspan="8" class="text-center text-muted py-4">Loading government loans...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
<div class="modal fade" id="governmentLoanTermsModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form class="modal-content" id="governmentLoanTermsForm"><input type="hidden" id="governmentLoanAdminId" name="government_loan_id"><div class="modal-header"><h5 class="modal-title">Official Government Loan Terms</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="alert alert-danger d-none" id="governmentLoanTermsError"></div><div class="row g-3">
  <div class="col-md-3"><label class="form-label">Agency Status</label><select class="form-select" name="agency_status" required><option value="pending">Pending</option><option value="approved">Approved</option><option value="declined">Declined</option></select></div>
  <div class="col-md-3"><label class="form-label">Agency Approval Date</label><input class="form-control" type="date" name="agency_approved_at"></div>
  <div class="col-md-3"><label class="form-label">Certification Reference</label><input class="form-control" name="certification_reference" required></div>
  <div class="col-md-3"><label class="form-label">Official Loan Reference</label><input class="form-control" name="official_loan_reference"></div>
  <div class="col-md-3"><label class="form-label">Approved Principal</label><input class="form-control" type="number" min="0.01" step="0.01" name="approved_principal" required></div>
  <div class="col-md-3"><label class="form-label">Official Total Payable</label><input class="form-control" type="number" min="0.01" step="0.01" name="official_total_payable" required></div>
  <div class="col-md-3"><label class="form-label">Calculator Mode</label><select class="form-select" name="calculator_mode"><option value="monthly_amount">Monthly Amortization</option><option value="term">Term</option></select></div>
  <div class="col-md-3"><label class="form-label">Monthly Amortization</label><input class="form-control" type="number" min="0.01" step="0.01" name="official_monthly_amortization"><div class="form-text" data-monthly-mode-help>Enter the agency monthly amount.</div></div>
  <div class="col-md-3"><label class="form-label">Term (Months)</label><input class="form-control" type="number" min="1" max="1200" name="term_months"><div class="form-text" data-term-mode-help>Derived from the authoritative schedule.</div></div>
  <div class="col-md-3"><label class="form-label">Frequency</label><select class="form-select" name="frequency"><option value="semi_monthly">Semi-monthly</option><option value="monthly_first_cutoff">Monthly — 15th</option><option value="monthly_month_end">Monthly — 30th</option></select></div>
  <div class="col-md-2"><label class="form-label">Start Year</label><select class="form-select" name="start_year" required><option value="">Select year</option>@for($year = now('Asia/Manila')->year; $year <= now('Asia/Manila')->year + 10; $year++)<option value="{{ $year }}">{{ $year }}</option>@endfor</select></div>
  <div class="col-md-2"><label class="form-label">Start Month</label><select class="form-select" name="start_month" required><option value="">Select month</option>@for($month = 1; $month <= 12; $month++)<option value="{{ $month }}">{{ \DateTimeImmutable::createFromFormat('!m', (string) $month)->format('F') }}</option>@endfor</select></div>
  <div class="col-md-2"><label class="form-label">Start Cutoff</label><select class="form-select" name="start_cutoff" required disabled><option value="">Select year, month, and frequency</option></select><div class="form-text" id="governmentLoanStartAvailability">Available cutoffs are checked against released employee payroll.</div></div>
  <div class="col-md-2"><label class="form-label">Interest %</label><input class="form-control" type="number" min="0" step="0.0001" name="interest_rate_percent"></div><div class="col-md-2"><label class="form-label">Interest</label><input class="form-control" type="number" min="0" step="0.01" name="interest_amount" readonly></div><div class="col-md-2"><label class="form-label">Fees</label><input class="form-control" type="number" min="0" step="0.01" name="fees" value="0"></div>
  <input type="hidden" name="penalties" value="0"><input type="hidden" name="prior_balance" value="0"><div class="col-12"><div class="border rounded p-3 bg-light"><span class="text-muted">Estimated Total:</span> <strong id="governmentLoanEstimatedTotal">—</strong> <button class="btn btn-link btn-sm" type="button" id="governmentLoanUseEstimateButton" disabled>Use Estimate as Official Total</button><div class="small text-muted">Advisory only. The agency Official Total remains authoritative.</div></div></div><div class="col-12"><label class="form-label">Certification Remarks</label><textarea class="form-control" name="certification_remarks"></textarea></div><div class="col-12"><div class="alert alert-info mb-0" id="governmentLoanPreview">Enter valid schedule fields to calculate an authoritative preview automatically.</div></div>
</div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" id="governmentLoanSaveButton">Save Processing</button><button type="button" class="btn btn-outline-primary" id="governmentLoanPreviewButton">View Full Schedule</button><button class="btn btn-primary" id="governmentLoanActivateButton" type="submit">Activate</button></div></form></div></div>
<div class="modal fade" id="governmentLoanAdminDetailModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div><h5 class="modal-title">Government Loan Details</h5><small class="text-muted">Filing, approval, official terms, attachments, and schedule.</small></div><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="governmentLoanAdminDetailBody"></div></div></div></div>
<div class="modal fade" id="governmentLoanScheduleModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div><h5 class="modal-title">Government Loan Schedule Preview</h5><small class="text-muted">Server-calculated advisory schedule; activation recalculates and validates it.</small></div><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="governmentLoanScheduleBody"></div></div></div></div>
<script>window.governmentLoanAdminConfig={csrf:@json(csrf_token()),routes:{list:@json(route('transaction.government_loans.list')),show:@json(route('transaction.government_loans.show',['id'=>'__ID__'])),update:@json(route('transaction.government_loans.update',['id'=>'__ID__'])),preview:@json(route('transaction.government_loans.preview')),estimate:@json(route('transaction.government_loans.estimate')),availableStartCutoffs:@json(route('transaction.government_loans.available_start_cutoffs',['id'=>'__ID__'])),activate:@json(route('transaction.government_loans.activate',['id'=>'__ID__'])),reject:@json(route('transaction.government_loans.reject',['id'=>'__ID__'])),attachment:@json(route('transaction.government_loans.attachment',['loanId'=>'__LOAN__','attachmentId'=>'__ATTACHMENT__']))}};</script>
<script src="{{ asset('js/transaction/government_loans.js') }}"></script>
@endsection
