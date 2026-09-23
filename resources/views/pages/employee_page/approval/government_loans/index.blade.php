@extends('layouts.app')

@section('title', 'Government Loan Requests')

@push('styles')
<style>
    #governmentLoanApprovalPage .government-loan-approval-filters {
        padding: 14px;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        background: #f8fafc;
    }

    #governmentLoanApprovalPage .table-search {
        width: min(280px, 100%);
    }

    #governmentLoanApprovalPage .government-loan-approval-filters .select2-container {
        width: 100% !important;
    }

    #governmentLoanApprovalPage .government-loan-approval-filters .select2-container--default .select2-selection--single {
        height: 38px;
        border-color: var(--bs-border-color);
        border-radius: .375rem;
    }

    #governmentLoanApprovalPage .government-loan-approval-filters .select2-container--default .select2-selection--single .select2-selection__rendered {
        padding-left: 12px;
        line-height: 36px;
    }

    #governmentLoanApprovalPage .government-loan-approval-filters .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px;
    }

    #governmentLoanApprovalPage #governmentLoanApprovalTable thead th {
        white-space: nowrap;
    }

    #governmentLoanApprovalPage #governmentLoanApprovalTable td:last-child,
    #governmentLoanApprovalPage #governmentLoanApprovalTable th:last-child {
        text-align: right;
    }

    #governmentLoanApprovalPage .dt-bottom {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        margin-top: 0 !important;
        padding: 14px 12px 0;
        border-top: 1px solid rgba(15, 23, 42, .12);
    }

    #governmentLoanApprovalPage .dt-bottom .dataTables_length,
    #governmentLoanApprovalPage .dt-bottom .dataTables_info,
    #governmentLoanApprovalPage .dt-bottom .dataTables_paginate {
        margin: 0;
    }

    @media (max-width: 768px) {
        #governmentLoanApprovalPage .dt-bottom {
            align-items: flex-start;
            flex-direction: column;
        }

        #governmentLoanApprovalPage .table-search {
            width: 100%;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="governmentLoanApprovalPage" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Government Loan Requests</h5>
                <small class="text-muted">Department approval only; official agency terms are recorded by Admin.</small>
            </div>
            <input
                type="text"
                id="governmentLoanApprovalSearch"
                class="form-control form-control-sm table-search"
                placeholder="Search government loan requests..."
                autocomplete="off"
            >
        </div>

        <div class="card-body p-3">
            <div class="government-loan-approval-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="governmentLoanApprovalStatus">Status</label>
                        <select class="form-select" id="governmentLoanApprovalStatus">
                            <option value="pending">Pending</option>
                            <option value="all">All</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="alert alert-danger d-none" id="governmentLoanApprovalError" role="alert"></div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="governmentLoanApprovalTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Employee</th>
                            <th>Agency</th>
                            <th>Loan Type</th>
                            <th>Loan Amount</th>
                            <th>Filed</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="governmentLoanApprovalDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Government Loan Filing Details</h5>
                    <small class="text-muted">Review the employee filing before choosing Approve or Disapprove.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="governmentLoanApprovalDetailBody"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.governmentLoanApprovalConfig = {
    csrf: @json(csrf_token()),
    routes: {
        list: @json(route('employee_page.approval.government_loans.list')),
        show: @json(route('employee_page.approval.government_loans.show', ['id' => '__ID__'])),
        approve: @json(route('employee_page.approval.government_loans.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.approval.government_loans.reject', ['id' => '__ID__'])),
        attachment: @json(route('employee_page.approval.government_loans.attachment', ['loanId' => '__LOAN__', 'attachmentId' => '__ATTACHMENT__']))
    }
};
</script>
<script src="{{ asset('js/employee_page/approval/government_loans.js') }}"></script>
@endpush
