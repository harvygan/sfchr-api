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
<link rel="stylesheet" href="{{ asset('css/transaction/retention_requests.css') }}?v={{ filemtime(public_path('css/transaction/retention_requests.css')) }}">
@endpush

@section('content')
<div class="page-section retention-request-page" id="retentionRequestsPage">
    <div class="card border-0 shadow-sm retention-request-page-card">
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
            <div class="retention-request-summary">
                <div class="retention-request-stat"><small>Pending</small><strong id="retentionPendingCount">0</strong></div>
                <div class="retention-request-stat"><small>Approved</small><strong id="retentionApprovedCount">0</strong></div>
                <div class="retention-request-stat"><small>Disapproved</small><strong id="retentionRejectedCount">0</strong></div>
                <div class="retention-request-stat"><small>Cancelled</small><strong id="retentionCancelledCount">0</strong></div>
                <div class="retention-request-stat"><small>Completed</small><strong id="retentionCompletedCount">0</strong></div>
            </div>

            <div class="retention-request-filters mb-3">
                <div class="retention-request-filter-grid">
                    <div class="retention-request-filter-field">
                        <label class="form-label fw-semibold mb-1">Status</label>
                        <select class="form-select retention-request-filter-select2" id="retentionRequestStatus">
                            <option value="all">All</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                    <div class="retention-request-filter-field">
                        <label class="form-label fw-semibold mb-1">Date From</label>
                        <input type="date" class="form-control" id="retentionRequestDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                    </div>
                    <div class="retention-request-filter-field">
                        <label class="form-label fw-semibold mb-1">Date To</label>
                        <input type="date" class="form-control" id="retentionRequestDateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="retention-request-table-shell" id="retentionRequestsTableShell">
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
                <div class="dt-bottom-host" data-table-host="retentionRequestsTable"></div>
            </div>
            <div class="d-none" id="retentionStopView">
                <div class="retention-request-table-shell">
                    <table class="table table-hover align-middle mb-0 w-100" id="retentionStopTable">
                        <thead class="table-light text-uppercase small"><tr><th>Reference</th><th>Employee</th><th>Retention</th><th>Authorized</th><th>Deduction</th><th>Reason</th><th>Requested</th><th>Actions</th></tr></thead>
                        <tbody></tbody>
                    </table>
                    <div class="dt-bottom-host" data-table-host="retentionStopTable"></div>
                </div>
            </div>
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
                                <div class="col-md-6"><label class="form-label fw-semibold">Deduction Method</label><select class="form-select" id="deductionMethod" name="deduction_method" required><option value="fixed_amount">Amount per Cut-off</option><option value="percentage">Percentage of Gross Income per Cut-off</option></select></div>
                                <div class="col-md-6" id="adminRetentionFixedGroup"><label class="form-label fw-semibold" id="adminRetentionFixedLabel">Amount per Cut-off</label><input type="number" class="form-control" id="deductionAmount" name="deduction_amount" min="0.01" step="0.01"></div>
                                <div class="col-md-6 d-none" id="adminRetentionPercentageGroup"><label class="form-label fw-semibold" id="adminRetentionPercentageLabel">Percentage of Gross Income per Cut-off</label><div class="input-group"><input type="number" class="form-control" id="deductionPercentage" name="deduction_percentage" min="0.0001" max="100" step="0.0001"><span class="input-group-text">%</span></div></div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="retentionType">Retention Type <span class="text-danger">*</span></label>
                                    <select class="form-select" id="retentionType" name="retention_type" required>
                                        <option value="">Select Retention Type</option>
                                        <option value="mandatory">Mandatory</option>
                                        <option value="discretionary">Discretionary</option>
                                    </select>
                                </div>
                                <div class="col-md-6" id="adminRetentionApproverGroup">
                                    <label class="form-label fw-semibold">Department Approver</label>
                                    <input type="hidden" name="department_approver_employee_id" id="departmentApproverEmployeeId">
                                    <input type="hidden" id="retentionAdminApproverDate" value="{{ now()->toDateString() }}"><div class="department-approver-preview" data-department-approver data-department-approver-type="retention" data-employee-selector="#retentionEmployeeSelect" data-from-selector="#retentionAdminApproverDate" data-to-selector="#retentionAdminApproverDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                                        <div class="small text-muted" data-approver-mode></div><div class="form-control-plaintext" data-approver-display>Choose an employee to resolve the Department approver.</div>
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
                                <div class="col-md-6"><label class="form-label fw-semibold">Start Period</label><input class="form-control" id="adminRetentionStartCutoff" value="Calculated from employee payroll state" readonly></div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="retentionCoverageType">Retention Coverage</label>
                                    <select class="form-select" id="retentionCoverageType" name="payroll_coverage_type" required>
                                        <option value="cutoff">Regular Cut-off</option>
                                        <option value="weekly">Weekly</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="deductionFrequency">Deduction Frequency</label>
                                    <div id="retentionAtomicFrequencyOptions" class="d-flex gap-3 flex-wrap mb-2">
                                        <label class="form-check"><input class="form-check-input retention-regular-frequency" type="checkbox" name="regular_periods[]" value="1"> 15th Cut-off</label>
                                        <label class="form-check"><input class="form-check-input retention-regular-frequency" type="checkbox" name="regular_periods[]" value="2"> 30th Cut-off</label>
                                    </div>
                                    <input type="hidden" id="deductionFrequency" name="deduction_frequency" value="semi_monthly">
                                    <input type="hidden" id="weeklyDeductionFrequency" name="deduction_frequency" value="weekly" disabled>
                                </div>
                                <div class="col-md-6 d-none" id="weeklyDeductionWeeksPanel">
                                    <label class="form-label fw-semibold d-block">Deduction Weeks</label>
                                    <div class="d-flex flex-wrap gap-3 align-items-center">
                                        @foreach ([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                                            <label class="form-check mb-0">
                                                <input class="form-check-input weekly-period-checkbox" type="checkbox" name="weekly_periods[]" value="{{ $week }}" id="adminWeeklyPeriod{{ $week }}">
                                                <span class="form-check-label">{{ $label }}</span>
                                            </label>
                                        @endforeach
                                        <label class="form-check mb-0">
                                            <input class="form-check-input" type="checkbox" id="adminSelectAllWeeklyPeriods">
                                            <span class="form-check-label">Select All Weeks</span>
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-6"><label class="form-label fw-semibold">End Month</label><input type="month" class="form-control" id="adminRetentionEndMonth" required><input type="hidden" name="end_month" id="adminRetentionEndMonthValue"><input type="hidden" name="end_year" id="adminRetentionEndYearValue"></div>
                                <div class="col-md-6"><label class="form-label fw-semibold" id="adminRetentionEndPeriodLabel">End Cut-off</label><select class="form-select" name="end_pay_period" id="adminRetentionEndCutoff" required><option value="1">15th of the Month</option><option value="2">30th of the Month</option></select></div>
                                <div class="col-12"><button type="button" class="btn btn-outline-primary btn-sm" id="btnAdminRetentionCalculate">Calculate Schedule</button><div class="alert alert-light border mt-2 mb-0 d-none" id="adminRetentionSchedulePreview"></div><div class="alert alert-info mt-2 mb-0 d-none" id="mandatoryRetentionNotice">This Mandatory Retention will activate immediately and does not require approval.</div></div>
                            </div>
                        </div>

                    </div>

                    <div class="col-lg-4">
                        <div class="retention-summary-card position-sticky" style="top: 12px;">
                            <small>Confirmation Preview</small>
                            <h5 class="mt-1 mb-3">Authorization Request Summary</h5>
                            <div id="retentionRequestPreview"></div>
                            <div class="alert alert-light mt-3 mb-0 small" id="retentionWorkflowNotice">
                                Saving this form creates a pending request only. The employee must approve before payroll can deduct retention.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" id="saveRetentionRequestBtn">Create Retention</button>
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
        preview: @json(route('transaction.retention_requests.preview')),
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
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}"></script>
<script src="{{ asset('js/transaction/retention_requests.js') }}?v={{ filemtime(public_path('js/transaction/retention_requests.js')) }}"></script>
@endpush
