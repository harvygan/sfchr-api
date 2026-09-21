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

    .retention-policy-modal .modal-content {
        border: 0;
        border-radius: 1rem;
        overflow: hidden;
    }

    .retention-policy-modal-dialog {
        width: 100%;
        max-width: min(92vw, 1450px);
    }

    .retention-policy-modal .modal-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid #e5e7eb;
        background: #fff;
    }

    .retention-policy-modal .modal-body {
        padding: 1.25rem 1.5rem;
        background: #f8fafc;
    }

    .retention-policy-modal .modal-footer {
        padding: .85rem 1.5rem;
        background: #fff;
        border-top: 1px solid #e5e7eb;
    }

    .retention-policy-modal-heading {
        display: flex;
        align-items: center;
        gap: .75rem;
    }

    .retention-policy-modal-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #e8f1ff;
        color: #1769e0;
        font-size: 1.2rem;
    }

    .retention-policy-modal-heading h5 {
        margin: 0;
        color: #172033;
        font-weight: 700;
    }

    .retention-policy-modal-heading p {
        margin: .15rem 0 0;
        color: #64748b;
        font-size: .88rem;
    }

    .retention-policy-card {
        height: 100%;
        border: 1px solid #e2e8f0;
        border-radius: .85rem;
        background: #fff;
        overflow: hidden;
    }

    .retention-policy-card-header {
        padding: 1rem 1.1rem;
        border-bottom: 1px solid #e5e7eb;
        background: #fbfdff;
    }

    .retention-policy-card-header h6 {
        margin: 0;
        color: #172033;
        font-weight: 700;
    }

    .retention-policy-card-header small {
        display: block;
        margin-top: .2rem;
        color: #64748b;
    }

    .retention-policy-card-body {
        padding: 1.1rem;
    }

    .retention-policy-card .form-label {
        color: #475569;
        font-size: .85rem;
        font-weight: 600;
    }

    .retention-policy-card .form-control,
    .retention-policy-card .select2-container .select2-selection--single {
        min-height: 40px;
        height: 40px;
        border-color: #dbe3ed;
        border-radius: .55rem;
    }

    .retention-policy-card .select2-container {
        width: 100% !important;
    }

    .retention-policy-card .select2-container .select2-selection__rendered {
        line-height: 38px;
        padding-left: .75rem;
    }

    .retention-policy-card .select2-container .select2-selection__arrow {
        height: 38px;
        right: .25rem;
    }

    .retention-policy-table-wrap {
        overflow-x: auto;
        border: 1px solid #e5e7eb;
        border-radius: .65rem;
    }

    .retention-policy-table-wrap table {
        width: 100%;
        min-width: 0;
        table-layout: fixed;
        margin-bottom: 0;
    }

    .retention-policy-table-wrap th {
        color: #475569;
        font-size: .75rem;
        letter-spacing: .03em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .retention-policy-table-wrap td,
    .retention-policy-table-wrap th {
        padding: .7rem .75rem;
        vertical-align: middle;
    }

    .retention-policy-table-wrap td:nth-child(1),
    .retention-policy-table-wrap td:nth-child(2) {
        white-space: normal;
        overflow-wrap: anywhere;
    }

    .retention-policy-table-wrap td:last-child,
    .retention-policy-table-wrap th:last-child {
        width: 125px;
        white-space: nowrap;
    }

    @media (max-width: 767.98px) {
        .retention-policy-modal-dialog {
            max-width: 96vw;
        }

        .retention-policy-table-wrap table {
            min-width: 610px;
        }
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
        <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Authorization Requests</h5>
                <small class="text-muted">Create formal employee authorization requests before payroll retention can become active.</small>
            </div>
            <div class="retention-request-header-tools d-flex justify-content-end align-items-center gap-2 flex-wrap">
                @can('transaction retention percentage policies manage')
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#retentionMinimumModal">
                    <i class="bi bi-percent me-1"></i> Retention Minimum
                </button>
                @endcan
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

@can('transaction retention percentage policies manage')
<div class="modal fade retention-policy-modal" id="retentionMinimumModal" tabindex="-1" aria-labelledby="retentionMinimumModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable retention-policy-modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <div class="retention-policy-modal-heading">
                    <span class="retention-policy-modal-icon"><i class="bi bi-percent"></i></span>
                    <div>
                        <h5 id="retentionMinimumModalLabel">Retention Minimum</h5>
                        <p>Configure the minimum retention percentage used for payroll deductions.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-5">
                        <section class="retention-policy-card">
                            <div class="retention-policy-card-header">
                                <h6>Default minimum percentage</h6>
                                <small>Used when no Branch + Department override is configured.</small>
                            </div>
                            <div class="retention-policy-card-body">
                                <form id="retentionMinimumFallbackForm">
                                    @csrf
                                    <label class="form-label" for="retentionMinimumFallbackInput">Fallback minimum</label>
                                    <div class="input-group mb-3">
                                        <input class="form-control" type="number" id="retentionMinimumFallbackInput" name="minimum_percentage" min="0.0001" max="100" step="0.0001" value="{{ $retentionMinimumFallback ? number_format((float) $retentionMinimumFallback->minimum_percentage, 4, '.', '') : '' }}" required>
                                        <span class="input-group-text">%</span>
                                    </div>
                                    <button type="submit" class="btn btn-primary" id="retentionMinimumFallbackSave">
                                        <i class="bi bi-save2 me-1"></i> Save Default
                                    </button>
                                </form>
                                <div class="small text-muted mt-3">The configured value is applied to employees without an exact Branch + Department rule.</div>
                            </div>
                        </section>
                    </div>
                    <div class="col-lg-7">
                        <section class="retention-policy-card">
                            <div class="retention-policy-card-header">
                                <h6>Branch + Department overrides</h6>
                                <small>An override takes precedence over the default minimum percentage.</small>
                            </div>
                            <div class="retention-policy-card-body">
                                <form id="retentionMinimumOverrideForm" class="row g-3 align-items-end">
                                    @csrf
                                    <div class="col-md-5">
                                        <label class="form-label" for="retentionMinimumBranch">Branch</label>
                                        <select class="form-select retention-minimum-select2" id="retentionMinimumBranch" name="branch_id" required>
                                            <option value="">Select branch</option>
                                            @foreach($retentionMinimumBranches as $branch)
                                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-7">
                                        <label class="form-label" for="retentionMinimumDepartment">Department</label>
                                        <select class="form-select retention-minimum-select2" id="retentionMinimumDepartment" name="department_id" required>
                                            <option value="">Select department</option>
                                            @foreach($retentionMinimumDepartments as $department)
                                                <option value="{{ $department->id }}" data-branch="{{ $department->combranch }}">{{ $department->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label" for="retentionMinimumOverrideInput">Minimum percentage</label>
                                        <div class="input-group">
                                            <input class="form-control" type="number" id="retentionMinimumOverrideInput" name="minimum_percentage" min="0.0001" max="100" step="0.0001" required>
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>
                                    <div class="col-md-7 d-flex gap-2">
                                        <button type="submit" class="btn btn-outline-primary" id="retentionMinimumOverrideSave">
                                            <i class="bi bi-save2 me-1"></i> Save Override
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary" id="retentionMinimumOverrideNew">Clear</button>
                                    </div>
                                </form>

                                <div class="retention-policy-table-wrap mt-4">
                                    <table class="table table-sm align-middle">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Branch</th>
                                                <th>Department</th>
                                                <th>Minimum</th>
                                                <th>Status</th>
                                                <th class="text-end">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($retentionMinimumOverrides as $override)
                                                <tr>
                                                    <td>{{ $retentionMinimumBranches->firstWhere('id', $override->branch_id)?->name ?? '-' }}</td>
                                                    <td>{{ $retentionMinimumDepartments->firstWhere('id', $override->department_id)?->name ?? '-' }}</td>
                                                    <td>{{ number_format((float) $override->minimum_percentage, 4) }}%</td>
                                                    <td><span class="badge {{ $override->enabled ? 'bg-success' : 'bg-secondary' }}">{{ $override->enabled ? 'Active' : 'Disabled' }}</span></td>
                                                    <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger js-delete-retention-minimum" data-id="{{ $override->id }}"><i class="bi bi-trash3 me-1"></i> Remove</button></td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="5" class="text-muted text-center py-3">No Branch + Department overrides configured.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
            </div>
        </div>
    </div>
</div>
@endcan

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
        ,retentionMinimumFallback: @json(route('setup.retention-percentage-policies.fallback'))
        ,retentionMinimumOverride: @json(route('setup.retention-percentage-policies.override'))
        ,retentionMinimumDeleteOverride: @json(url('setup/retention-percentage-policies/overrides'))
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
