@extends('layouts.app')

@section('title', 'Company Loans')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
<style>
    #employeeCompanyLoans .company-loan-note { color: #667085; }
    #employeeCompanyLoans .company-loan-purpose { display: inline-block; max-width: 360px; white-space: normal; overflow-wrap: anywhere; }
    #companyLoanRequestModal .modal-content { border: 0; border-radius: 18px; box-shadow: 0 22px 60px rgba(16, 24, 40, .20); }
    #companyLoanRequestModal .modal-header { border-bottom: 1px solid #e7edf4; }
    #companyLoanRequestModal .modal-body { background: #f7f9fc; }
    #companyLoanRequestModal .request-panel { padding: 18px; border: 1px solid #e3eaf2; border-radius: 14px; background: #fff; }
    #companyLoanRequestModal .authorization-panel { padding: 14px 16px; border: 1px solid #d9e5f5; border-radius: 12px; background: #f5f9ff; }
</style>
@endpush

@section('content')
<div class="page-section employee-filing-page employee-filing-list-page" id="employeeCompanyLoans" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div>
                <h5 class="mb-1 fw-semibold">Company Loans</h5>
                <small class="company-loan-note">File a request for department review, then HR review and payroll repayment terms.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                @if($canFileCompanyLoan)
                    <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#companyLoanRequestModal">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> New Request
                    </button>
                @endif
                <input class="form-control form-control-sm table-search" id="companyLoanSearch" type="search" placeholder="Search requests..." aria-label="Search company loan requests">
            </div>
        </div>
        <div class="card-body p-3">
            <div class="employee-filing-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-12">
                        <label class="form-label fw-semibold mb-1" for="companyLoanStatus">Status</label>
                        <select class="form-select" id="companyLoanStatus">
                            <option value="all">All requests</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="employee-filing-table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0" id="employeeCompanyLoanTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>No.</th>
                                    <th>Requested</th>
                                    <th>Preferred Term</th>
                                    <th>Purpose</th>
                                    <th>Filed</th>
                                    <th>Approval Status</th>
                                    <th>Response / Repayment</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="employeeCompanyLoanTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

@if($canFileCompanyLoan)
<div class="modal fade employee-filing-modal" id="companyLoanRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="companyLoanRequestForm">
            @csrf
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width:42px;height:42px"><i class="bi bi-cash-stack"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-1">Company Loan Request</h5>
                        <small class="text-muted">HR will review the amount and set the payroll repayment terms.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-md-4">
                <div class="request-panel mb-3">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="companyLoanAmount">Requested amount</label>
                            <div class="input-group"><span class="input-group-text">PHP</span><input class="form-control" id="companyLoanAmount" name="requested_amount" type="number" min="1" step="0.01" required></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="companyLoanTerm">Preferred repayment term</label>
                            <div class="input-group"><input class="form-control" id="companyLoanTerm" name="requested_term_months" type="number" min="1" max="1200" step="1" required><span class="input-group-text">months</span></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold" for="companyLoanPurpose">Purpose / reason</label>
                            <textarea class="form-control" id="companyLoanPurpose" name="purpose" rows="4" maxlength="4000" required placeholder="Explain why you are requesting a company loan"></textarea>
                        </div>
                    </div>
                </div>
                <div class="authorization-panel">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="companyLoanAuthorization" name="authorization_confirmed" value="1" required>
                        <label class="form-check-label" for="companyLoanAuthorization">I authorize the approved company loan to be repaid through payroll deductions based on the schedule set by HR.</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="companyLoanSubmit"><i class="bi bi-send me-1"></i> Submit to HR</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
window.companyLoanEmployeeConfig = {
    routes: {
        list: @json(route('employee_page.filling.company_loans.list')),
        store: @json(route('employee_page.filling.company_loans.store'))
    },
    csrfToken: @json(csrf_token()),
    canFile: @json($canFileCompanyLoan)
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/company_loans.js') }}?v={{ filemtime(public_path('js/employee_page/filling/company_loans.js')) }}"></script>
@endpush
