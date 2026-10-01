@extends('layouts.app')
@section('title', 'Government Loans')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/government-loans.css') }}?v={{ filemtime(public_path('assets/css/employee_page/government-loans.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page employee-filing-list-page government-loan-page" id="governmentLoanEmployeePage">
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
          <div class="col-12">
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
      <div class="employee-filing-table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="governmentLoanEmployeeTable">
              <thead class="table-light text-uppercase small">
                <tr><th width="70">No.</th><th>Agency</th><th>Loan Type</th><th>Loan Amount</th><th>Status</th><th>Agency Status</th><th class="text-end">Action</th></tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="governmentLoanEmployeeTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade employee-filing-modal government-loan-modal" id="governmentLoanFilingModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable government-loan-filing-dialog">
    <form class="modal-content" id="governmentLoanFilingForm" enctype="multipart/form-data">
      <div class="modal-header government-loan-modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="bi bi-bank2"></i></div>
          <div>
            <h5 class="modal-title">Government Loan Application</h5>
            <small>Complete the official loan request details.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body government-loan-modal-body">
        <div class="alert alert-danger d-none" id="governmentLoanFilingError" role="alert"></div>

        <section class="government-loan-form-section filing-form-section">
          <div class="government-loan-card-heading">
            <div class="government-loan-card-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></div>
            <div>
              <h6>Application details</h6>
              <div class="government-loan-section-description">Identify the government program and request amount.</div>
            </div>
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="governmentLoanAgency">Agency</label>
              <select class="form-select" name="government_loan_agency_id" id="governmentLoanAgency" required>
                <option value="">Select agency</option>
                @foreach($agencies as $agency)
                  <option value="{{ $agency->id }}">{{ $agency->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="governmentLoanType">Loan type</label>
              <select class="form-select" name="government_loan_type_id" id="governmentLoanType" required>
                <option value="">Select loan type</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="governmentLoanApplicationDate">Application date</label>
              <input class="form-control" id="governmentLoanApplicationDate" type="date" name="application_date" value="{{ $applicationDate }}" required>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="governmentLoanRequestedPrincipal">Loan Amount</label>
              <div class="input-group government-loan-amount-input">
                <span class="input-group-text">&#8369;</span>
                <input class="form-control" id="governmentLoanRequestedPrincipal" type="number" min="0.01" step="0.01" name="requested_principal" placeholder="0.00" required>
              </div>
            </div>
          </div>
        </section>

        <section class="government-loan-form-section filing-form-section">
          <div class="government-loan-card-heading">
            <div class="government-loan-card-icon"><i class="bi bi-paperclip" aria-hidden="true"></i></div>
            <div>
              <h6>Supporting document</h6>
              <div class="government-loan-section-description">Required: Attach the official amortization file or amortization schedule issued by the government agency.</div>
            </div>
          </div>
          <label class="form-label" for="governmentLoanAttachment">Application attachment <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden">required</span></label>
          <input class="form-control" id="governmentLoanAttachment" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png" required>
          <div class="form-text"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Accepted formats: PDF, JPG, JPEG, or PNG.</div>
        </section>

        {{--
          Legacy department approval routing UI intentionally disabled.
          Retained here for future restoration:
          <section class="government-loan-form-section filing-form-section mb-0">
            <div class="government-loan-card-heading">
              <div class="government-loan-card-icon"><i class="bi bi-person-check" aria-hidden="true"></i></div>
              <div>
                <h6>Approval routing</h6>
                <div class="government-loan-section-description">The request will be sent to the department approver assigned to your employee record.</div>
              </div>
            </div>
            <div class="department-approver-preview government-loan-approver" data-department-approver data-department-approver-type="government_loan" data-employee-selector="#governmentLoanEmployee" data-from-selector="#governmentLoanApplicationDate" data-to-selector="#governmentLoanApplicationDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
              <input type="hidden" id="governmentLoanEmployee" value="{{ auth()->user()?->employee_id }}">
              <input type="hidden" name="department_approver_employee_id">
              <div class="government-loan-approver-label" data-approver-mode></div>
              <div class="government-loan-approver-display" data-approver-display>Department approver will be resolved when filed.</div>
            </div>
          </section>
        --}}
      </div>

      <div class="modal-footer government-loan-modal-footer">
        <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i> Submit</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade employee-filing-modal government-loan-modal" id="governmentLoanEmployeeDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable government-loan-details-dialog">
    <div class="modal-content">
      <div class="modal-header government-loan-modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="bi bi-file-earmark-text"></i></div>
          <div>
            <h5 class="modal-title">Government Loan Details</h5>
            <small>Review the request, official terms, attachments, and repayment schedule.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body government-loan-modal-body" id="governmentLoanEmployeeDetailBody">
        <div class="text-center py-5 text-muted">Loading...</div>
      </div>
    </div>
  </div>
</div>

<script>
  window.governmentLoanEmployeeConfig = {
    csrf: @json(csrf_token()),
    applicationDate: @json($applicationDate),
    routes: {
      list: @json(route('employee_page.filling.government_loans.list')),
      store: @json(route('employee_page.filling.government_loans.store')),
      show: @json(route('employee_page.filling.government_loans.show', ['id' => '__ID__'])),
      attachment: @json(route('employee_page.filling.government_loans.attachment', ['loanId' => '__LOAN__', 'attachmentId' => '__ATTACHMENT__']))
    },
    types: @json($agencies->mapWithKeys(fn ($a) => [$a->id => $a->loanTypes->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values()])->all())
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/government_loan.js') }}?v={{ filemtime(public_path('js/employee_page/filling/government_loan.js')) }}"></script>
@endsection
