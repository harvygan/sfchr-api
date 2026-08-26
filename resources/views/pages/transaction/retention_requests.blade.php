@extends('layouts.app')

@section('title', 'Retention Requests')

@push('styles')
<style>
    #retentionRequestSearch {
        width: 280px;
        min-width: 280px;
    }

    .retention-request-filters,
    .retention-request-panel {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 14px;
    }

    .retention-section {
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 16px;
        background: #fff;
    }

    .retention-section-title {
        font-size: .78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #475569;
        margin-bottom: 12px;
    }

    .retention-readonly {
        min-height: 38px;
        border-radius: 9px;
        background: #f8fafc;
        border: 1px solid #e5e7eb;
        padding: 8px 10px;
        color: #0f172a;
    }

    .retention-summary-card {
        background: linear-gradient(135deg, #0f766e, #134e4a);
        color: #fff;
        border-radius: 16px;
        padding: 18px;
        min-height: 100%;
    }

    .retention-summary-card small {
        color: rgba(255, 255, 255, .76);
    }

    .retention-summary-line {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        border-bottom: 1px solid rgba(255, 255, 255, .18);
        padding: 8px 0;
        font-size: .9rem;
    }

    .retention-summary-line:last-child {
        border-bottom: 0;
    }

    @media (max-width: 575.98px) {
        #retentionRequestSearch {
            width: 100%;
            min-width: 0;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="retentionRequestsPage">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Authorization Requests</h5>
                <small class="text-muted">Create formal employee authorization requests before payroll retention can become active.</small>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('transaction.retention_withdrawals.index') }}" class="btn btn-outline-secondary btn-sm">
                    Withdrawal Requests
                </a>
                <button type="button" class="btn btn-outline-warning btn-sm" id="retentionStopToggle">Stop Retention Requests <span class="badge bg-warning text-dark" id="retentionStopCount">0</span></button>
                @can('transaction retention requests create')
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#retentionRequestModal">
                    <i class="bi bi-plus-circle"></i> New Retention Request
                </button>
                @endcan
                <input type="text" class="form-control form-control-sm table-search" id="retentionRequestSearch" placeholder="Search retention requests...">
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-4">
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Pending</small><h4 id="retentionPendingCount" class="mb-0">0</h4></div></div>
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Approved</small><h4 id="retentionApprovedCount" class="mb-0">0</h4></div></div>
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Rejected</small><h4 id="retentionRejectedCount" class="mb-0">0</h4></div></div>
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Cancelled</small><h4 id="retentionCancelledCount" class="mb-0">0</h4></div></div>
                <div class="col-md"><div class="border rounded-3 p-3"><small class="text-muted">Completed</small><h4 id="retentionCompletedCount" class="mb-0">0</h4></div></div>
            </div>

            <div class="retention-request-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Status</label>
                        <select class="form-select" id="retentionRequestStatus">
                            <option value="all">All</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Date From</label>
                        <input type="date" class="form-control" id="retentionRequestDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1">Date To</label>
                        <input type="date" class="form-control" id="retentionRequestDateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="retentionRequestsTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Ref. No.</th>
                            <th>Employee</th>
                            <th>Deduction Amount</th>
                            <th>Status</th>
                            <th>Created Date</th>
                            <th>Approval Date</th>
                            <th>Created By</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="d-none" id="retentionStopView"><div class="table-responsive"><table class="table table-hover align-middle w-100" id="retentionStopTable"><thead class="table-light"><tr><th>Reference</th><th>Employee</th><th>Retention</th><th>Authorized</th><th>Deduction</th><th>Reason</th><th>Requested</th><th>Actions</th></tr></thead><tbody></tbody></table></div></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" id="retentionRequestForm">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold">Create Retention Authorization Request</h5>
                    <small class="text-muted">This creates a pending request. Payroll deductions start only after employee approval.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-8">
                        <div class="retention-section mb-3">
                            <div class="retention-section-title">1. Employee Information</div>
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Employee</label>
                                    <select class="form-select" id="retentionEmployeeSelect" name="employee_id" required></select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Employee Code</label>
                                    <div class="retention-readonly" id="employeeCodePreview">-</div>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label fw-semibold">Employee Name</label>
                                    <div class="retention-readonly" id="employeeNamePreview">-</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Department</label>
                                    <div class="retention-readonly" id="departmentPreview">-</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Position</label>
                                    <div class="retention-readonly" id="positionPreview">-</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Date Hired</label>
                                    <div class="retention-readonly" id="dateHiredPreview">-</div>
                                </div>
                            </div>
                        </div>

                        <div class="retention-section mb-3">
                            <div class="retention-section-title">2. Retention Details</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Deduction Amount</label>
                                    <input type="number" class="form-control" id="deductionAmount" name="deduction_amount" min="0.01" step="0.01" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="retentionType">Retention Type <span class="text-danger">*</span></label>
                                    <select class="form-select" id="retentionType" name="retention_type" required>
                                        <option value="">Select Retention Type</option>
                                        <option value="mandatory">Mandatory</option>
                                        <option value="discretionary">Discretionary</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Total Amount</label>
                                    <input type="number" class="form-control" id="totalAmount" name="total_amount" min="0.01" step="0.01" placeholder="Optional">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Department Approver</label>
                                    <input type="hidden" name="department_approver_employee_id" id="departmentApproverEmployeeId">
                                    <div class="department-approver-preview" data-department-approver data-department-approver-type="retention" data-employee-selector="#retentionEmployeeSelect" data-from-selector="#deductionStartDate" data-to-selector="#deductionStartDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                                        <div class="small text-muted" data-approver-mode></div><div class="form-control-plaintext" data-approver-display>Choose an employee to resolve the Department approver.</div><select class="form-select" data-approver-fallback style="display:none"></select>
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Purpose</label>
                                    <textarea class="form-control" id="purpose" name="purpose" rows="3" required placeholder="State the business reason and employee authorization context."></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="retention-section mb-3">
                            <div class="retention-section-title">3. Payment Schedule</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="deductionStartDate">Start Deduction Date</label>
                                    <input type="date" class="form-control" id="deductionStartDate" name="deduction_start_date" value="{{ now()->toDateString() }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="deductionFrequency">Deduction Frequency</label>
                                    <select class="form-select" id="deductionFrequency" name="deduction_frequency" required>
                                        <option value="semi_monthly">Every Payroll — 15th and Month-End</option>
                                        <option value="monthly_month_end">Monthly — Month-End Payroll Only</option>
                                    </select>
                                    <div class="form-text">Every Payroll deducts during both cutoffs. Monthly deducts only during the month-end payroll.</div>
                                </div>
                            </div>
                        </div>

                    </div>

                    <div class="col-lg-4">
                        <div class="retention-summary-card position-sticky" style="top: 12px;">
                            <small>Confirmation Preview</small>
                            <h5 class="mt-1 mb-3">Authorization Request Summary</h5>
                            <div id="retentionRequestPreview"></div>
                            <div class="alert alert-light mt-3 mb-0 small">
                                Saving this form creates a pending request only. The employee must approve before payroll can deduct retention.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" id="saveRetentionRequestBtn">Create Pending Request</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="retentionRequestDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Retention Request Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="retentionRequestDetailsBody"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('transaction.retention_requests.list')),
        show: @json(route('transaction.retention_requests.show', ['id' => '__ID__'])),
        store: @json(route('transaction.retention_requests.store')),
        cancel: @json(route('transaction.retention_requests.cancel', ['id' => '__ID__'])),
        employees: @json(route('transaction.retention_requests.employees'))
        ,stopList: @json(route('transaction.retention_requests.stop_requests.list'))
        ,stopApprove: @json(route('transaction.retention_requests.stop_requests.approve',['id'=>'__ID__']))
        ,stopReject: @json(route('transaction.retention_requests.stop_requests.reject',['id'=>'__ID__']))
    },
    permissions: {
        create: @json(auth()->user()?->can('transaction retention requests create') ?? false),
        cancel: @json(auth()->user()?->can('transaction retention requests cancel') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/transaction/retention_requests.js') }}"></script>
@endpush
