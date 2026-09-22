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
</style>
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
        </div>
    </div>
</div>

<div class="modal fade" id="retentionWithdrawalManagerDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Retention Withdrawal Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="retentionWithdrawalManagerDetailsBody"></div>
            <div class="modal-footer" id="retentionWithdrawalManagerDetailsFooter"></div>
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
