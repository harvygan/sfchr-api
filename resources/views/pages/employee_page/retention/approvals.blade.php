@extends('layouts.app')

@section('title', 'Retention Authorization Approvals')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    .approval-panel {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 14px;
    }

    .approval-section {
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 16px;
        background: #fff;
    }

    .approval-statement {
        border: 1px solid #bfdbfe;
        background: #eff6ff;
        border-radius: 14px;
        padding: 16px;
        color: #1e3a8a;
    }
</style>
@endpush

@section('content')
<div class="page-section" id="employeeRetentionApprovalsPage">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Authorization Approvals</h5>
                <small class="text-muted">Review and approve Authorization to Deduct requests assigned to you.</small>
            </div>
            <a href="{{ route('employee_page.retention.index') }}" class="btn btn-outline-secondary btn-sm">
                Retention / Savings
            </a>
        </div>
        <div class="card-body">
            <div class="row g-3 align-items-end mb-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select class="form-select" id="retentionApprovalStatus">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold mb-1">Search</label>
                    <input type="text" class="form-control" id="retentionApprovalSearch" placeholder="Search request...">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="retentionApprovalsTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Reference No.</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Created Date</th>
                            <th>Requested By</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionApprovalDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold">Authorization to Deduct Review</h5>
                    <small class="text-muted">Please review all deduction details before taking action.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="retentionApprovalDetailsBody"></div>
            <div class="modal-footer" id="retentionApprovalDetailsFooter"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionApproveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="retentionApproveForm">
            @csrf
            <input type="hidden" id="approveRequestId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Approve Authorization to Deduct</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="approval-statement mb-3" id="approvalStatementText"></div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Purpose / Confirmation Notes</label>
                    <textarea class="form-control" name="purpose" id="approvalPurpose" rows="4" required></textarea>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" value="1" id="approvalConfirmed" name="approval_confirmed" required>
                    <label class="form-check-label fw-semibold" for="approvalConfirmed">
                        I have reviewed the request details and agree to the Authorization to Deduct statement.
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success" id="btnSubmitApproval">Approve Request</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="retentionRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionRejectForm">
            @csrf
            <input type="hidden" id="rejectRequestId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Disapprove Authorization Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold">Disapproval Reason</label>
                <textarea class="form-control" name="rejection_reason" rows="4" required maxlength="2000"></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger" id="btnSubmitRejection">Disapprove Request</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('employee_page.retention_approvals.list')),
        show: @json(route('employee_page.retention_approvals.show', ['id' => '__ID__'])),
        approve: @json(route('employee_page.retention_approvals.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.retention_approvals.reject', ['id' => '__ID__']))
    },
    permissions: {
        approve: @json(auth()->user()?->can('employee retention approvals approve') ?? false),
        reject: @json(auth()->user()?->can('employee retention approvals reject') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/retention/retention_approvals.js') }}"></script>
@endpush
