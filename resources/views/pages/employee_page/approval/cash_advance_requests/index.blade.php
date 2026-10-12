@extends('layouts.app')

@section('title', 'Cash Advance Requests')

@push('styles')
<style>
    #valeManagerApproval .vale-manager-filters {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 14px;
    }

    #valeManagerApproval .table-search {
        width: min(280px, 100%);
    }

    #valeManagerApproval #valeManagerTable thead th {
        white-space: nowrap;
    }

    #valeManagerApproval #valeManagerTable td:last-child,
    #valeManagerApproval #valeManagerTable th:last-child {
        text-align: right;
    }

    #valeManagerDetailsModal .vale-manager-details-dialog {
        max-width: 1040px;
    }

    #valeManagerDetailsModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 20px;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }

    #valeManagerDetailsModal .modal-header {
        padding: 22px 26px;
        border-bottom: 1px solid #e7edf4;
        background: #fff;
    }

    #valeManagerDetailsModal .vale-manager-modal-title {
        display: flex;
        align-items: center;
        gap: 14px;
    }

    #valeManagerDetailsModal .vale-manager-modal-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        flex: 0 0 auto;
        border-radius: 13px;
        color: #0d6efd;
        background: #eef4ff;
        font-size: 1.2rem;
    }

    #valeManagerDetailsModal .modal-title {
        color: #172338;
        font-size: 1.3rem;
    }

    #valeManagerDetailsModal .modal-header small {
        display: block;
        margin-top: 3px;
        color: #667085;
        font-size: .88rem;
    }

    #valeManagerDetailsModal .modal-body {
        padding: 22px 26px 26px;
        background: #f5f8fc;
    }

    #valeManagerDetailsModal .vale-request-overview {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 16px;
        padding: 18px 20px;
        border: 1px solid #dce7f5;
        border-radius: 16px;
        background: #eef5ff;
    }

    #valeManagerDetailsModal .vale-request-person {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    #valeManagerDetailsModal .vale-request-person-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 42px;
        height: 42px;
        flex: 0 0 auto;
        border-radius: 12px;
        color: #0d6efd;
        background: #fff;
        font-size: 1.05rem;
    }

    #valeManagerDetailsModal .vale-request-eyebrow,
    #valeManagerDetailsModal .vale-detail-label {
        color: #667085;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .05em;
        text-transform: uppercase;
    }

    #valeManagerDetailsModal .vale-request-person-name {
        margin-top: 2px;
        overflow: hidden;
        color: #172338;
        font-size: 1.08rem;
        font-weight: 700;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #valeManagerDetailsModal .vale-request-person-meta {
        margin-top: 2px;
        color: #667085;
        font-size: .82rem;
    }

    #valeManagerDetailsModal .vale-request-overview-amount {
        text-align: right;
    }

    #valeManagerDetailsModal .vale-request-overview-amount strong {
        display: block;
        margin-top: 2px;
        color: #172338;
        font-size: 1.35rem;
    }

    #valeManagerDetailsModal .vale-request-panels {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(0, .8fr);
        gap: 16px;
    }

    #valeManagerDetailsModal .vale-request-card {
        overflow: hidden;
        border: 1px solid #e1e8f0;
        border-radius: 16px;
        background: #fff;
    }

    #valeManagerDetailsModal .vale-request-card-header {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 16px 18px;
        border-bottom: 1px solid #edf1f5;
    }

    #valeManagerDetailsModal .vale-request-card-header i {
        color: #0d6efd;
        font-size: 1.1rem;
    }

    #valeManagerDetailsModal .vale-request-card-header h6 {
        margin: 0;
        color: #172338;
        font-size: 1rem;
        font-weight: 700;
    }

    #valeManagerDetailsModal .vale-request-card-header p {
        margin: 3px 0 0;
        color: #667085;
        font-size: .8rem;
    }

    #valeManagerDetailsModal .vale-request-card-body {
        padding: 18px;
    }

    #valeManagerDetailsModal .vale-request-detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px 24px;
    }

    #valeManagerDetailsModal .vale-detail-value {
        margin-top: 5px;
        color: #27364d;
        font-size: .96rem;
        font-weight: 600;
        line-height: 1.4;
    }

    #valeManagerDetailsModal .vale-detail-value--amount {
        color: #0d6efd;
        font-size: 1.1rem;
    }

    #valeManagerDetailsModal .vale-request-note {
        margin-top: 16px;
        padding: 12px 14px;
        border: 1px solid #e1e8f0;
        border-radius: 12px;
        color: #475467;
        background: #f8fafc;
        font-size: .88rem;
        line-height: 1.45;
    }

    #valeManagerDetailsModal .vale-request-note strong {
        color: #27364d;
    }

    #valeManagerDetailsModal .vale-request-approval-list {
        display: grid;
        gap: 16px;
    }

    #valeManagerDetailsModal .vale-request-approval-item {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 14px;
    }

    #valeManagerDetailsModal .vale-request-approval-item .vale-detail-value {
        text-align: right;
    }

    #valeManagerDetailsModal .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 16px 26px;
        border-top: 1px solid #e7edf4;
        background: #fff;
    }

    @media (max-width: 767.98px) {
        #valeManagerDetailsModal .modal-body,
        #valeManagerDetailsModal .modal-header,
        #valeManagerDetailsModal .modal-footer { padding-left: 16px; padding-right: 16px; }
        #valeManagerDetailsModal .vale-request-overview { align-items: flex-start; flex-direction: column; }
        #valeManagerDetailsModal .vale-request-overview-amount { text-align: left; }
        #valeManagerDetailsModal .vale-request-panels,
        #valeManagerDetailsModal .vale-request-detail-grid { grid-template-columns: 1fr; }
        #valeManagerDetailsModal .vale-request-approval-item { flex-direction: column; gap: 3px; }
        #valeManagerDetailsModal .vale-request-approval-item .vale-detail-value { text-align: left; }
        #valeManagerDetailsModal .modal-footer { flex-wrap: wrap; }
    }

    #valeManagerApproval .dt-bottom {
        align-items: center;
        border-top: 1px solid rgba(15, 23, 42, .12);
        display: flex;
        gap: 1rem;
        justify-content: space-between;
        margin-top: 0 !important;
        padding: 14px 12px 0;
    }

    #valeManagerApproval .dt-bottom .dataTables_length,
    #valeManagerApproval .dt-bottom .dataTables_info,
    #valeManagerApproval .dt-bottom .dataTables_paginate {
        margin: 0;
    }

    @media (max-width: 768px) {
        #valeManagerApproval .dt-bottom {
            align-items: flex-start;
            flex-direction: column;
        }

        #valeManagerApproval .table-search {
            width: 100%;
        }
    }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section" id="valeManagerApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Employee Cash Advance Requests</h5>
                <small class="text-muted">Review Cash Advance requests assigned to you before HR/Payroll processing.</small>
            </div>

            <input
                type="text"
                id="valeManagerSearch"
                class="form-control form-control-sm table-search"
                placeholder="Search cash advance requests..."
                autocomplete="off"
            >
        </div>

        <div class="card-body p-3">
            <div class="vale-manager-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="valeManagerStatus">Status</label>
                        <select class="form-select" id="valeManagerStatus">
                            <option value="pending">Pending</option>
                            <option value="all">All</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="valeManagerTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="220">Employee</th>
                            <th width="160">Requested Amount</th>
                            <th>Purpose</th>
                            <th width="180">Requested At</th>
                            <th width="140">Status</th>
                            <th width="130" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="dt-bottom-host" data-table-host="valeManagerTable" data-page-window="adjacent"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="valeManagerDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable vale-manager-details-dialog">
        <div class="modal-content border-0">
            <div class="modal-header">
                <div class="vale-manager-modal-title">
                    <div class="vale-manager-modal-icon"><i class="bi bi-cash-stack"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Cash Advance Request Details</h5>
                        <small>Review the request information before taking action.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="valeManagerDetailsBody"></div>
            <div class="modal-footer approval-decision-footer" id="valeManagerDetailsFooter"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="valeManagerRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="valeManagerRejectForm">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Disapprove Vale Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="valeManagerRejectId">
                <label class="form-label fw-semibold" for="valeManagerRejectReason">Disapproval Reason</label>
                <textarea class="form-control" id="valeManagerRejectReason" rows="4" required></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-danger">Disapprove</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
    window.valeManagerConfig = {
        routes: {
            list: @json(route('employee_page.approval.cash_advance_requests.list')),
            show: @json(route('employee_page.approval.cash_advance_requests.show', ['id' => '__ID__'])),
            approve: @json(route('employee_page.approval.cash_advance_requests.approve', ['id' => '__ID__'])),
            reject: @json(route('employee_page.approval.cash_advance_requests.reject', ['id' => '__ID__']))
        },
        permissions: {
            approve: @json(auth()->user()?->can('operations manager cash advance approvals approve') ?? false),
            reject: @json(auth()->user()?->can('operations manager cash advance approvals reject') ?? false)
        },
        csrfToken: @json(csrf_token())
    };
</script>
<script src="{{ asset('js/employee_page/approval/cash_advance_requests/cash_advance_requests.js') }}?v={{ filemtime(public_path('js/employee_page/approval/cash_advance_requests/cash_advance_requests.js')) }}"></script>
@endpush
