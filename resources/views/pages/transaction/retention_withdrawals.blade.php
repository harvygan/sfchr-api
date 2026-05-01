@extends('layouts.app')

@section('title', 'Retention Withdrawals')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="page-section" id="retentionWithdrawalsPage">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention / Employee Savings</h5>
                <small class="text-muted">Manage retention settings and employee withdrawal requests.</small>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#retentionSettingModal">
                <i class="bi bi-gear"></i> Retention Setting
            </button>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-4">
                <div class="col-md-3"><div class="border rounded-3 p-3"><small class="text-muted">Pending Requests</small><h4 id="retentionPendingCount" class="mb-0">0</h4></div></div>
                <div class="col-md-3"><div class="border rounded-3 p-3"><small class="text-muted">Approved Requests</small><h4 id="retentionApprovedCount" class="mb-0">0</h4></div></div>
                <div class="col-md-3"><div class="border rounded-3 p-3"><small class="text-muted">Released Claims</small><h4 id="retentionReleasedCount" class="mb-0">0</h4></div></div>
                <div class="col-md-3"><div class="border rounded-3 p-3"><small class="text-muted">Total Withdrawn</small><h4 id="retentionWithdrawnTotal" class="mb-0">0.00</h4></div></div>
            </div>

            <div class="row g-3 align-items-end mb-3">
                <div class="col-md-2">
                    <label class="form-label fw-semibold mb-1">Date From</label>
                    <input type="date" class="form-control" id="retentionDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold mb-1">Date To</label>
                    <input type="date" class="form-control" id="retentionDateTo" value="{{ now()->format('Y-m-d') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select class="form-select" id="retentionStatus">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                        <option value="released">Released</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold mb-1">Employee</label>
                    <input type="text" class="form-control" id="retentionEmployeeSearch" placeholder="Search employee...">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="retentionWithdrawalsTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Employee</th>
                            <th>Requested Amount</th>
                            <th>Current Balance</th>
                            <th>Request Date</th>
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

<div class="modal fade" id="retentionDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Retention Withdrawal Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="retentionDetailsBody"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionRejectForm">
            @csrf
            <input type="hidden" id="rejectRequestId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Reject Retention Withdrawal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold">Rejection Reason</label>
                <textarea class="form-control" name="rejection_reason" rows="4" required></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger">Reject Request</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="retentionSettingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionSettingForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Employee Retention Setting</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Employee</label>
                    <select class="form-select" id="retentionEmployeeSelect" name="employee_id" required></select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Deduction Amount Per Payroll</label>
                    <input type="number" class="form-control" name="deduction_amount" id="retentionDeductionAmount" min="0" step="0.01" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Status</label>
                    <select class="form-select" name="status" id="retentionSettingStatus" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Save Setting</button>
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
        list: @json(route('transaction.retention_withdrawals.list')),
        show: @json(route('transaction.retention_withdrawals.show', ['id' => '__ID__'])),
        approve: @json(route('transaction.retention_withdrawals.approve', ['id' => '__ID__'])),
        reject: @json(route('transaction.retention_withdrawals.reject', ['id' => '__ID__'])),
        release: @json(route('transaction.retention_withdrawals.release', ['id' => '__ID__'])),
        employees: @json(route('transaction.retention_withdrawals.employees')),
        saveSetting: @json(route('transaction.retention_withdrawals.settings.store'))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/transaction/retention_withdrawals.js') }}"></script>
@endpush
