@extends('layouts.app')
@section('title', 'Government Loans')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
@endpush
@section('content')
<div class="page-section employee-filing-page" id="governmentLoanEmployeePage">
  <div class="card border-0 shadow-sm">
      <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Government Loans</h5>
        <small class="text-muted">File and monitor official government-agency loan requests.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" class="form-control form-control-sm table-search" id="governmentLoanSearch" placeholder="Search government loans...">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#governmentLoanFilingModal"><i class="bi bi-plus-lg"></i> Add New</button>
      </div>
    </div>
    <div class="card-body">
      <div class="employee-filing-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1" for="governmentLoanStatus">Status</label>
            <select class="form-select" id="governmentLoanStatus">
              <option value="all">All Status</option>
              <option value="pending">Pending</option>
              <option value="approved">Approved</option>
              <option value="rejected">Rejected</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="governmentLoanEmployeeTable">
          <thead class="table-light text-uppercase small">
            <tr><th width="70">No.</th><th>Agency</th><th>Loan Type</th><th>Reference</th><th>Requested</th><th>Status</th><th>Agency Status</th><th class="text-end">Action</th></tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<div class="modal fade employee-filing-modal" id="governmentLoanFilingModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><form class="modal-content" id="governmentLoanFilingForm" enctype="multipart/form-data">
  <div class="modal-header"><div class="filing-modal-title"><div class="filing-modal-title-icon"><i class="bi bi-bank"></i></div><div><h5 class="modal-title">Government Loan Application</h5><small>Complete the official loan request details.</small></div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="alert alert-danger d-none" id="governmentLoanFilingError"></div><div class="filing-form-section"><div class="filing-section-title">Application Details</div><div class="row g-3">
    <div class="col-md-6"><label class="form-label">Agency</label><select class="form-select" name="government_loan_agency_id" id="governmentLoanAgency" required><option value="">Select agency</option>@foreach($agencies as $agency)<option value="{{ $agency->id }}">{{ $agency->name }}</option>@endforeach</select></div>
    <div class="col-md-6"><label class="form-label">Loan Type</label><select class="form-select" name="government_loan_type_id" id="governmentLoanType" required><option value="">Select loan type</option></select></div>
    <div class="col-md-6"><label class="form-label">Application/Reference Number</label><input class="form-control" name="application_reference" maxlength="100"></div>
    <div class="col-md-6"><label class="form-label">Application Date</label><input class="form-control" id="governmentLoanApplicationDate" type="date" name="application_date" required></div>
    <div class="col-md-6"><label class="form-label">Requested Amount</label><input class="form-control" type="number" min="0.01" step="0.01" name="requested_principal" required></div>
    <div class="col-md-6"><label class="form-label">Application Attachment</label><input class="form-control" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png"></div>
    <div class="col-12"><label class="form-label">Remarks</label><textarea class="form-control" name="employee_remarks" rows="3"></textarea></div>
    <div class="col-12"><div class="department-approver-preview" data-department-approver data-department-approver-type="government_loan" data-employee-selector="#governmentLoanEmployee" data-from-selector="#governmentLoanApplicationDate" data-to-selector="#governmentLoanApplicationDate" data-preview-route="{{ route('approval.department-approver-preview') }}"><input type="hidden" id="governmentLoanEmployee" value="{{ auth()->user()?->employee_id }}"><input type="hidden" name="department_approver_employee_id"><div class="small text-muted" data-approver-mode></div><div class="form-control bg-light" data-approver-display>Department approver will be resolved when filed.</div></div></div>
  </div></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Cancel</button><button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i> Submit</button></div>
</form></div></div>
<div class="modal fade employee-filing-modal" id="governmentLoanEmployeeDetailModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><div class="filing-modal-title"><div class="filing-modal-title-icon"><i class="bi bi-file-earmark-text"></i></div><div><h5 class="modal-title">Government Loan Details</h5><small>Official terms, outstanding balance, and complete amortization schedule.</small></div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body" id="governmentLoanEmployeeDetailBody"><div class="text-center py-5 text-muted">Loading…</div></div>
</div></div></div>
<script>window.governmentLoanEmployeeConfig={csrf:@json(csrf_token()),routes:{list:@json(route('employee_page.filling.government_loans.list')),store:@json(route('employee_page.filling.government_loans.store')),show:@json(route('employee_page.filling.government_loans.show',['id'=>'__ID__'])),attachment:@json(route('employee_page.filling.government_loans.attachment',['loanId'=>'__LOAN__','attachmentId'=>'__ATTACHMENT__']))},types:@json($agencies->mapWithKeys(fn($a)=>[$a->id=>$a->loanTypes->map(fn($t)=>['id'=>$t->id,'name'=>$t->name])]))};</script>
<script src="{{ asset('js/employee_page/filling/government_loan.js') }}?v={{ filemtime(public_path('js/employee_page/filling/government_loan.js')) }}"></script>
@endsection
