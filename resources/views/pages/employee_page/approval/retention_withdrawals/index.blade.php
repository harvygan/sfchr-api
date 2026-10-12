@extends('layouts.app')

@section('title', 'Retention Withdrawal Requests')

@push('styles')
<style>
    #retentionWithdrawalManagerApproval .retention-withdrawal-filters {
        padding: 14px;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        background: #f8fafc;
    }

    #retentionWithdrawalManagerApproval .table-search {
        width: min(280px, 100%);
    }

    #retentionWithdrawalManagerApproval .retention-withdrawal-filters .select2-container {
        width: 100% !important;
    }

    #retentionWithdrawalManagerApproval .retention-withdrawal-filters .select2-container--default .select2-selection--single {
        height: 38px;
        border-color: var(--bs-border-color);
        border-radius: .375rem;
    }

    #retentionWithdrawalManagerApproval .retention-withdrawal-filters .select2-container--default .select2-selection--single .select2-selection__rendered {
        padding-left: 12px;
        line-height: 36px;
    }

    #retentionWithdrawalManagerApproval .retention-withdrawal-filters .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px;
    }

    #retentionWithdrawalManagerApproval #retentionWithdrawalManagerTable thead th {
        white-space: nowrap;
    }

    #retentionWithdrawalManagerApproval #retentionWithdrawalManagerTable td:last-child,
    #retentionWithdrawalManagerApproval #retentionWithdrawalManagerTable th:last-child {
        text-align: right;
    }

    #retentionWithdrawalManagerApproval .dt-bottom {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        margin-top: 0 !important;
        padding: 14px 12px 0;
        border-top: 1px solid rgba(15, 23, 42, .12);
    }

    #retentionWithdrawalManagerApproval .dt-bottom .dataTables_length,
    #retentionWithdrawalManagerApproval .dt-bottom .dataTables_info,
    #retentionWithdrawalManagerApproval .dt-bottom .dataTables_paginate {
        margin: 0;
    }

    @media (max-width: 768px) {
        #retentionWithdrawalManagerApproval .dt-bottom {
            align-items: flex-start;
            flex-direction: column;
        }

        #retentionWithdrawalManagerApproval .table-search {
            width: 100%;
        }
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-details-dialog {
        max-width: 1080px;
    }

    #retentionWithdrawalManagerDetailsModal .modal-content,
    #retentionWithdrawalManagerRejectModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 20px;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }

    #retentionWithdrawalManagerDetailsModal .modal-header,
    #retentionWithdrawalManagerRejectModal .modal-header {
        padding: 22px 26px;
        border-bottom: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-modal-title {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-modal-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        width: 44px;
        height: 44px;
        border-radius: 13px;
        color: #1769ff;
        background: #eaf2ff;
        font-size: 1.2rem;
    }

    #retentionWithdrawalManagerDetailsModal .modal-title {
        margin: 0;
        color: #172033;
        font-size: 1.3rem;
        font-weight: 700;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-modal-subtitle {
        display: block;
        margin-top: 3px;
        color: #64748b;
        font-size: .88rem;
    }

    #retentionWithdrawalManagerDetailsModal .modal-body {
        padding: 22px 26px 26px;
        background: #f3f6fa;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-hero {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 16px;
        padding: 18px 20px;
        border: 1px solid #dbe8f8;
        border-radius: 16px;
        background: linear-gradient(135deg, #edf5ff 0%, #fff 72%);
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-person {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        width: 52px;
        height: 52px;
        border-radius: 14px;
        color: #fff;
        background: #1769ff;
        font-size: 1.15rem;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-eyebrow,
    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-label {
        color: #55708f;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .05em;
        text-transform: uppercase;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-person-name {
        margin-top: 3px;
        overflow: hidden;
        color: #172033;
        font-size: 1.15rem;
        font-weight: 750;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-person-meta,
    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-status small {
        display: block;
        margin-top: 3px;
        color: #64748b;
        font-size: .84rem;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-status {
        flex: 0 0 auto;
        text-align: right;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-status .badge {
        padding: .45em .8em;
        border-radius: 999px;
        font-weight: 700;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-panels {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-card {
        overflow: hidden;
        border: 1px solid #e1e8f0;
        border-radius: 16px;
        background: #fff;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-card--wide {
        grid-column: 1 / -1;
        margin-top: 16px;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-card-header {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 16px 18px;
        border-bottom: 1px solid #edf1f5;
        background: #fbfdff;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-card-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        width: 34px;
        height: 34px;
        border-radius: 9px;
        color: #1769ff;
        background: #eaf2ff;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-card-title {
        margin: 0;
        color: #172033;
        font-size: 1rem;
        font-weight: 700;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-card-subtitle {
        display: block;
        margin-top: 3px;
        color: #64748b;
        font-size: .8rem;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-card-body {
        padding: 20px;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-info-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px 24px;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-info-item--wide {
        grid-column: 1 / -1;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-info-label {
        margin-bottom: 5px;
        color: #64748b;
        font-size: .78rem;
        font-weight: 600;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-info-value {
        min-height: 22px;
        color: #172033;
        font-size: .96rem;
        font-weight: 600;
        line-height: 1.4;
        overflow-wrap: anywhere;
    }

    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-note {
        margin: 0;
        color: #475467;
        font-size: .92rem;
        line-height: 1.6;
        white-space: pre-wrap;
    }

    #retentionWithdrawalManagerDetailsModal .modal-footer,
    #retentionWithdrawalManagerRejectModal .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 16px 26px;
        border-top: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionWithdrawalManagerDetailsModal .modal-footer .btn,
    #retentionWithdrawalManagerRejectModal .modal-footer .btn {
        border-radius: .5rem;
        font-weight: 600;
    }

    @media (max-width: 768px) {
        #retentionWithdrawalManagerDetailsModal .modal-header,
        #retentionWithdrawalManagerDetailsModal .modal-body,
        #retentionWithdrawalManagerDetailsModal .modal-footer {
            padding-right: 16px;
            padding-left: 16px;
        }

        #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-hero {
            align-items: flex-start;
            flex-direction: column;
        }

        #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-status {
            text-align: left;
        }

        #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-panels,
        #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-info-grid {
            grid-template-columns: 1fr;
        }

        #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-info-item--wide,
        #retentionWithdrawalManagerDetailsModal .retention-withdrawal-detail-card--wide {
            grid-column: auto;
        }

        #retentionWithdrawalManagerDetailsModal .modal-footer {
            flex-wrap: wrap;
        }
    }

    /* Keep the withdrawal review modal aligned with the Cash Advance details modal. */
    #retentionWithdrawalManagerDetailsModal .retention-withdrawal-details-dialog {
        max-width: 1040px;
    }

    #retentionWithdrawalManagerDetailsModal .modal-header {
        padding: 22px 26px;
        border-bottom: 1px solid #e7edf4;
        background: #fff;
    }

    #retentionWithdrawalManagerDetailsModal .vale-manager-modal-title {
        display: flex;
        align-items: center;
        gap: 14px;
    }

    #retentionWithdrawalManagerDetailsModal .vale-manager-modal-icon {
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

    #retentionWithdrawalManagerDetailsModal .modal-title {
        color: #172338;
        font-size: 1.3rem;
    }

    #retentionWithdrawalManagerDetailsModal .modal-header small {
        display: block;
        margin-top: 3px;
        color: #667085;
        font-size: .88rem;
    }

    #retentionWithdrawalManagerDetailsModal .modal-body {
        padding: 22px 26px 26px;
        background: #f5f8fc;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-overview {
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

    #retentionWithdrawalManagerDetailsModal .vale-request-person {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-person-icon {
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

    #retentionWithdrawalManagerDetailsModal .vale-request-eyebrow,
    #retentionWithdrawalManagerDetailsModal .vale-detail-label {
        color: #667085;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .05em;
        text-transform: uppercase;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-person-name {
        margin-top: 2px;
        overflow: hidden;
        color: #172338;
        font-size: 1.08rem;
        font-weight: 700;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-person-meta {
        margin-top: 2px;
        color: #667085;
        font-size: .82rem;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-overview-amount {
        text-align: right;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-overview-amount strong {
        display: block;
        margin-top: 2px;
        color: #172338;
        font-size: 1.35rem;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-panels {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(0, .8fr);
        gap: 16px;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-card {
        overflow: hidden;
        border: 1px solid #e1e8f0;
        border-radius: 16px;
        background: #fff;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-card-header {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 16px 18px;
        border-bottom: 1px solid #edf1f5;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-card-header i {
        color: #0d6efd;
        font-size: 1.1rem;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-card-header h6 {
        margin: 0;
        color: #172338;
        font-size: 1rem;
        font-weight: 700;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-card-header p {
        margin: 3px 0 0;
        color: #667085;
        font-size: .8rem;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-card-body {
        padding: 18px;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px 24px;
    }

    #retentionWithdrawalManagerDetailsModal .vale-detail-value {
        margin-top: 5px;
        color: #27364d;
        font-size: .96rem;
        font-weight: 600;
        line-height: 1.4;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-note {
        margin-top: 16px;
        padding: 12px 14px;
        border: 1px solid #e1e8f0;
        border-radius: 12px;
        color: #475467;
        background: #f8fafc;
        font-size: .88rem;
        line-height: 1.45;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-note strong {
        color: #27364d;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-approval-list {
        display: grid;
        gap: 16px;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-approval-item {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 14px;
    }

    #retentionWithdrawalManagerDetailsModal .vale-request-approval-item .vale-detail-value {
        text-align: right;
    }

    #retentionWithdrawalManagerDetailsModal .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 16px 26px;
        border-top: 1px solid #e7edf4;
        background: #fff;
    }

    @media (max-width: 767.98px) {
        #retentionWithdrawalManagerDetailsModal .modal-body,
        #retentionWithdrawalManagerDetailsModal .modal-header,
        #retentionWithdrawalManagerDetailsModal .modal-footer {
            padding-right: 16px;
            padding-left: 16px;
        }

        #retentionWithdrawalManagerDetailsModal .vale-request-overview {
            align-items: flex-start;
            flex-direction: column;
        }

        #retentionWithdrawalManagerDetailsModal .vale-request-overview-amount {
            text-align: left;
        }

        #retentionWithdrawalManagerDetailsModal .vale-request-panels,
        #retentionWithdrawalManagerDetailsModal .vale-request-detail-grid {
            grid-template-columns: 1fr;
        }

        #retentionWithdrawalManagerDetailsModal .vale-request-approval-item {
            flex-direction: column;
            gap: 3px;
        }

        #retentionWithdrawalManagerDetailsModal .vale-request-approval-item .vale-detail-value {
            text-align: left;
        }

        #retentionWithdrawalManagerDetailsModal .modal-footer {
            flex-wrap: wrap;
        }
    }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section" id="retentionWithdrawalManagerApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Withdrawal Requests</h5>
                <small class="text-muted">Review withdrawal requests assigned to you before HR/Payroll processing.</small>
            </div>
            <input
                type="text"
                id="retentionWithdrawalManagerSearch"
                class="form-control form-control-sm table-search"
                placeholder="Search retention withdrawals..."
                autocomplete="off"
            >
        </div>

        <div class="card-body p-3">
            <div class="retention-withdrawal-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="retentionWithdrawalManagerStatus">Status</label>
                        <select class="form-select" id="retentionWithdrawalManagerStatus">
                            <option value="pending">Pending</option>
                            <option value="all">All</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="retentionWithdrawalManagerTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Employee</th>
                            <th>Amount</th>
                            <th>Type</th>
                            <th>Requested At</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="dt-bottom-host" data-table-host="retentionWithdrawalManagerTable" data-page-window="adjacent"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionWithdrawalManagerDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable retention-withdrawal-details-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <div class="vale-manager-modal-title">
                    <div class="vale-manager-modal-icon"><i class="bi bi-wallet2"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Retention Withdrawal Request Details</h5>
                        <small>Review the request information before taking action.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="retentionWithdrawalManagerDetailsBody"></div>
            <div class="modal-footer approval-decision-footer" id="retentionWithdrawalManagerDetailsFooter"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionWithdrawalManagerRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionWithdrawalManagerRejectForm">
            <div class="modal-header">
                <h5 class="modal-title">Disapprove Retention Withdrawal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="retentionWithdrawalManagerRejectId">
                <label class="form-label" for="retentionWithdrawalManagerRejectReason">Disapproval Reason</label>
                <textarea class="form-control" id="retentionWithdrawalManagerRejectReason" rows="4" required></textarea>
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
window.retentionWithdrawalManagerConfig = {
    routes: {
        list: @json(route('employee_page.approval.retention_withdrawals.list')),
        show: @json(route('employee_page.approval.retention_withdrawals.show', ['id' => '__ID__'])),
        approve: @json(route('employee_page.approval.retention_withdrawals.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.approval.retention_withdrawals.reject', ['id' => '__ID__']))
    },
    permissions: {
        approve: @json(auth()->user()?->can('operations manager retention withdrawal approvals approve') ?? false),
        reject: @json(auth()->user()?->can('operations manager retention withdrawal approvals reject') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/approval/retention_withdrawals/retention_withdrawals.js') }}"></script>
@endpush
