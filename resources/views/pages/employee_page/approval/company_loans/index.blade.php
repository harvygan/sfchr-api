@extends('layouts.app')

@section('title', 'Company Loan Requests')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/company-loan-department-approval.css') }}?v={{ filemtime(public_path('assets/css/employee_page/company-loan-department-approval.css')) }}">
@endpush

@section('content')
<div class="page-section" id="departmentCompanyLoans" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div>
                <h5 class="mb-1 fw-semibold">Company Loan Requests</h5>
                <small class="text-muted">Review requests assigned to your department and record your decision.</small>
            </div>
            <input class="form-control table-search" id="departmentCompanyLoanSearch" type="search" placeholder="Search requests..." aria-label="Search assigned Company Loan requests">
        </div>
        <div class="card-body department-company-loan-body">
            <div class="department-company-loan-filters">
                <div class="department-company-loan-filter">
                    <label class="form-label" for="departmentCompanyLoanStatus">Status</label>
                    <select class="form-select" id="departmentCompanyLoanStatus" aria-label="Filter Company Loan requests by status">
                        <option value="pending">Pending my review</option>
                        <option value="all">All assigned requests</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                    </select>
                </div>
            </div>
            <div class="department-company-loan-table-shell">
                <div class="department-company-loan-table-viewport">
                    <div class="department-company-loan-table-scroll table-responsive" role="region" aria-label="Company Loan requests" tabindex="0">
                        <table class="table table-hover align-middle mb-0 w-100" id="departmentCompanyLoanTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>No.</th>
                                    <th>Employee</th>
                                    <th>Department</th>
                                    <th class="text-end">Requested</th>
                                    <th>Preferred Term</th>
                                    <th>Purpose</th>
                                    <th>Filed</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="departmentCompanyLoanTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="departmentCompanyLoanDetailModal" tabindex="-1" aria-labelledby="departmentCompanyLoanDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content company-loan-review-modal">
            <div class="modal-header company-loan-review-modal__header">
                <div class="company-loan-review-modal__heading">
                    <span class="company-loan-review-modal__icon"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i></span>
                    <span>
                        <h5 class="modal-title" id="departmentCompanyLoanDetailTitle">Company Loan Review</h5>
                        <small>Review the request before approving or disapproving it.</small>
                    </span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body company-loan-review-modal__body" id="departmentCompanyLoanDetailBody"></div>
            <div class="modal-footer company-loan-review-modal__footer" id="departmentCompanyLoanDetailFooter"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.companyLoanDepartmentApprovalConfig = {
    routes: {
        list: @json(route('employee_page.approval.company_loans.list')),
        approve: @json(route('employee_page.approval.company_loans.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.approval.company_loans.reject', ['id' => '__ID__'])),
        letter: @json(route('employee_page.approval.company_loans.letter', ['id' => '__ID__'])),
        histories: @json(route('employee_page.approval.company_loans.histories', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    canApprove: @json(auth()->user()?->can('employee company loan approvals approve') ?? false),
    canReject: @json(auth()->user()?->can('employee company loan approvals reject') ?? false)
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/approval/company_loans/company_loans.js') }}?v={{ filemtime(public_path('js/employee_page/approval/company_loans/company_loans.js')) }}"></script>
@endpush
