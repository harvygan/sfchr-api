@extends('layouts.app')

@section('title', 'Vale Requests')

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
@endpush

@section('content')
<div class="page-section" id="valeManagerApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Employee Vale Requests</h5>
                <small class="text-muted">Review Vale requests assigned to you before HR/Payroll processing.</small>
            </div>

            <input
                type="text"
                id="valeManagerSearch"
                class="form-control form-control-sm table-search"
                placeholder="Search vale requests..."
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
        </div>
    </div>
</div>

<div class="modal fade" id="valeManagerDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold">Vale Request Details</h5>
                    <small class="text-muted">Review the request before taking action.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="valeManagerDetailsBody"></div>
            <div class="modal-footer" id="valeManagerDetailsFooter"></div>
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
<script src="{{ asset('js/employee_page/approval/cash_advance_requests/cash_advance_requests.js') }}"></script>
@endpush
