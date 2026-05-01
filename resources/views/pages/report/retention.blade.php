@extends('layouts.app')

@section('title', 'Retention Savings Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="page-section" id="retentionReportPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Active Retention / Employee Savings</h5>
                <small class="text-muted">Monitor active retention deductions, savings balances, withdrawals, and recent activity.</small>
            </div>
            <input type="text" class="form-control form-control-sm" id="retentionReportSearch" placeholder="Search employee..." style="max-width:280px;">
        </div>
        <div class="card-body">
            <div class="row g-3 mb-4">
                <div class="col-md-3"><div class="border rounded-3 p-3"><small class="text-muted">Active Employees</small><h4 class="mb-0" id="activeRetentionEmployees">0</h4></div></div>
                <div class="col-md-3"><div class="border rounded-3 p-3"><small class="text-muted">Total Balance</small><h4 class="mb-0" id="totalRetentionBalance">0.00</h4></div></div>
                <div class="col-md-3"><div class="border rounded-3 p-3"><small class="text-muted">Total Saved</small><h4 class="mb-0" id="totalRetentionSaved">0.00</h4></div></div>
                <div class="col-md-3"><div class="border rounded-3 p-3"><small class="text-muted">Total Withdrawn</small><h4 class="mb-0" id="totalRetentionWithdrawn">0.00</h4></div></div>
            </div>

            <div class="row g-3 align-items-end mb-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select class="form-select" id="retentionReportStatus">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="all">All</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="retentionReportTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Employee</th>
                            <th>Deduction / Payroll</th>
                            <th>Total Saved</th>
                            <th>Total Withdrawn</th>
                            <th>Current Balance</th>
                            <th>Status</th>
                            <th>Started</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionReportDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Retention Transaction History</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="retentionReportDetailsBody"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('report.retention.list')),
        transactions: @json(route('report.retention.transactions', ['employeeId' => '__ID__']))
    }
};
</script>
<script src="{{ asset('js/report/retention.js') }}"></script>
@endpush
