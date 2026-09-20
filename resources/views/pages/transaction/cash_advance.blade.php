@extends('layouts.app')

@section('title', 'Cash Advance Management')

@push('styles')
<style>
    #adminCashAdvanceSearch{
        width:280px;
        min-width:280px;
    }

    #additionalRequestSearch{
        width:240px;
        min-width:200px;
    }

    .cash-advance-page-toolbar{
        display:flex;
        align-items:center;
        justify-content:flex-end;
        gap:.5rem;
        flex-wrap:wrap;
    }

    .cash-advance-page-toolbar .form-control{
        height:38px;
    }

    #cashAdvancePageTitle:focus{
        outline:none;
        box-shadow:none;
    }

    .admin-cash-advance-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:14px;
        margin-bottom:14px;
    }

    .admin-cash-advance-filters .form-select,
    .admin-cash-advance-filters .form-control{
        height:38px;
    }

    .admin-cash-advance-filters .select2-container .select2-selection--single{
        height:38px !important;
        border:1px solid #dee2e6 !important;
        border-radius:8px !important;
        display:flex !important;
        align-items:center !important;
        background:#fff !important;
    }

    .admin-cash-advance-filters .select2-container--default .select2-selection--single .select2-selection__rendered{
        line-height:36px !important;
        padding-left:12px !important;
        padding-right:32px !important;
    }

    .admin-cash-advance-filters .select2-container--default .select2-selection--single .select2-selection__arrow{
        height:36px !important;
        right:8px !important;
    }

    @media (max-width: 575.98px){
        #adminCashAdvanceSearch{
            width:100%;
            min-width:0;
        }
        #additionalRequestSearch{
            width:100%;
            min-width:0;
        }
        .cash-advance-page-toolbar{
            width:100%;
            justify-content:flex-start;
        }
    }

    #cashAdvanceSetupModal .modal-dialog{
        max-width:1280px;
    }

    #cashAdvanceSetupModal .modal-content{
        border-radius:18px;
        overflow:hidden;
    }

    #cashAdvanceSetupModal .modal-header{
        padding:22px 26px;
    }

    #cashAdvanceSetupModal .modal-body{
        background:#f8fafc;
        padding:20px 26px;
    }

    #cashAdvanceSetupModal .setup-modal-title,
    #cashAdvanceSetupModal .setup-card-heading{
        align-items:center;
        display:flex;
        gap:12px;
    }

    #cashAdvanceSetupModal .setup-modal-icon,
    #cashAdvanceSetupModal .setup-card-icon{
        align-items:center;
        background:#eaf2ff;
        border-radius:12px;
        color:#1769ff;
        display:inline-flex;
        flex:0 0 auto;
        height:44px;
        justify-content:center;
        width:44px;
    }

    #cashAdvanceSetupModal .setup-card-icon{
        border-radius:10px;
        height:36px;
        width:36px;
    }

    #cashAdvanceSetupModal .setup-card{
        background:#fff;
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        height:100%;
        overflow:hidden;
    }

    #cashAdvanceSetupModal .setup-card-header{
        background:#fbfdff;
        border-bottom:1px solid rgba(15,23,42,.08);
        padding:16px 18px;
    }

    #cashAdvanceSetupModal .setup-card-body{
        padding:18px;
    }

    #cashAdvanceSetupModal .setup-help{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:10px;
        color:#64748b;
        font-size:.9rem;
        line-height:1.5;
        padding:12px;
    }

    #cashAdvanceSetupModal .setup-option{
        align-items:center;
        background:#f8fafc;
        border:1px solid #e2e8f0;
        border-radius:10px;
        display:flex;
        gap:8px;
        min-height:44px;
        padding:10px 12px;
    }

    #cashAdvanceSetupModal .setup-purpose-table-wrap{
        max-height:340px;
        overflow:auto;
    }

    #cashAdvanceSetupModal .setup-purpose-table-wrap thead th{
        background:#f8fafc;
        position:sticky;
        top:0;
        white-space:nowrap;
        z-index:1;
    }

    #cashAdvanceSetupModal .modal-footer{
        background:#fff;
        padding:14px 26px;
    }
</style>
@endpush

@section('content')
<div class="page-section" id="cashAdvanceAdminPage">
    <div class="card border-0 shadow-sm mb-3" id="cashAdvancePageShell">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2" id="cashAdvancePageHeader">
            <div>
                <h5 class="mb-0 fw-semibold" id="cashAdvancePageTitle" tabindex="-1">Cash Advance Management</h5>
                <small class="text-muted" id="cashAdvancePageSubtitle">Review employee requests and configure amortization before approval.</small>
            </div>
            <div class="cash-advance-page-toolbar" id="cashAdvanceMainToolbar">
                <button type="button" class="btn btn-outline-secondary btn-sm position-relative" id="cashAdvanceViewToggle" aria-controls="cashAdvanceManagementView additionalDeductionRequestsView" aria-expanded="false" aria-pressed="false" aria-label="Show additional deduction requests" data-live-notification-category="cash_advance_additional">
                    <i class="fas fa-list me-1" aria-hidden="true"></i><span id="cashAdvanceViewToggleLabel">Additional Deduction Requests</span>
                    <span class="badge bg-warning text-dark ms-1" id="cashAdvancePendingBadge">0</span>
                    @if($additionalDeductionHasUnread ?? false)
                        <span class="rb-tile-dot" data-notification-dot-category="cash_advance_additional" aria-label="New additional deduction requests"></span>
                    @endif
                </button>
                <span id="cashAdvanceMainOnlyControls" class="cash-advance-page-toolbar gap-2">
                    @can('transaction cash advance setup manage')<button type="button" class="btn btn-outline-primary btn-sm" id="btnCashAdvanceSetup"><i class="fas fa-sliders-h me-1" aria-hidden="true"></i>Cash Advance Setup</button>@endcan
                    @can('cash advance print settings manage')<button type="button" class="btn btn-outline-primary btn-sm" id="btnValePrintSettings">Print Settings</button>@endcan
                    <input type="text" class="form-control form-control-sm table-search" id="adminCashAdvanceSearch" placeholder="Search cash advances..." aria-label="Search cash advances">
                </span>
                <span id="cashAdvanceAdditionalOnlyControls" class="cash-advance-page-toolbar gap-2 d-none">
                    <input type="text" class="form-control form-control-sm table-search" id="additionalRequestSearch" placeholder="Search requests..." aria-label="Search additional deduction requests">
                </span>
            </div>
        </div>

        <div class="card-body" id="cashAdvanceManagementView">
            <div class="admin-cash-advance-filters" id="cashAdvanceMainFilters">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select class="form-select" id="adminCashAdvanceStatus">
                        <option value="">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="ongoing">Ongoing</option>
                        <option value="fully_paid">Fully Paid</option>
                        <option value="rejected">Disapproved</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Requested From</label>
                    <input type="date" class="form-control" id="adminCashAdvanceDateFrom">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">To</label>
                    <input type="date" class="form-control" id="adminCashAdvanceDateTo">
                </div>
            </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="adminCashAdvanceTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>No.</th>
                            <th>Employee</th>
                            <th>Requested</th>
                            <th>Approved</th>
                            <th>Balance</th>
                            <th>Authorized</th>
                            <th>Requested At</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <div class="card-body p-3 d-none" id="additionalDeductionRequestsView" aria-hidden="true">
            <div class="admin-cash-advance-filters" id="additionalDeductionFilters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="additionalRequestStatus">Status</label>
                        <select class="form-select" id="additionalRequestStatus">
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="additionalDeductionRequestTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>No.</th>
                            <th>Request</th>
                            <th>Employee</th>
                            <th>Cash Advance</th>
                            <th>Charge</th>
                            <th>Approved CA</th>
                            <th>Balance</th>
                            <th>Base</th>
                            <th>Current Additional</th>
                            <th>Requested</th>
                            <th>Effective Cut-off</th>
                            <th>Status</th>
                            <th>Request Date</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="cashAdvanceSetupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <div class="setup-modal-title">
                    <div class="setup-modal-icon">
                        <i class="fas fa-sliders-h" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Cash Advance Setup</h4>
                        <small class="text-muted">Control filing availability and configure cash advance purposes.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-5">
                        <section class="setup-card">
                            <div class="setup-card-header">
                                <div class="setup-card-heading">
                                    <div class="setup-card-icon">
                                        <i class="fas fa-door-open" aria-hidden="true"></i>
                                    </div>
                                    <div>
                                        <h6 class="fw-semibold mb-0">Cash Advance Filing</h6>
                                        <small class="text-muted">Control whether employees can submit new requests.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="setup-card-body">
                                <form id="cashAdvanceFilingSettingsForm">
                                    @csrf
                                    <label class="form-label fw-semibold" for="cashAdvanceFilingStatus">Filing status</label>
                                    <select class="form-select" name="filing_status" id="cashAdvanceFilingStatus" required>
                                        <option value="open" @selected($cashAdvanceFilingStatus === 'open')>Open</option>
                                        <option value="closed" @selected($cashAdvanceFilingStatus === 'closed')>Closed</option>
                                    </select>
                                    <div class="setup-help mt-3">
                                        Closed filing holds non-priority submissions out of approver queues. Reopening releases held requests and recalculates their payroll-dependent schedule at HR approval.
                                    </div>
                                    <div class="text-end mt-3">
                                        <button class="btn btn-primary" type="submit">
                                            <i class="fas fa-save me-1" aria-hidden="true"></i>Save Filing Setting
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </section>
                    </div>

                    <div class="col-lg-7">
                        <section class="setup-card">
                            <div class="setup-card-header">
                                <div class="setup-card-heading">
                                    <div class="setup-card-icon">
                                        <i class="fas fa-list-alt" aria-hidden="true"></i>
                                    </div>
                                    <div>
                                        <h6 class="fw-semibold mb-0">Cash Advance Purposes</h6>
                                        <small class="text-muted">Maintain the choices available when employees file.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="setup-card-body">
                                <form id="cashAdvancePurposeForm">
                                    @csrf
                                    <input type="hidden" name="id" id="cashAdvancePurposeId">
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label fw-semibold" for="cashAdvancePurposeCode">Code</label>
                                            <input class="form-control" name="code" id="cashAdvancePurposeCode" pattern="[a-z0-9_-]+" required>
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label fw-semibold" for="cashAdvancePurposeName">Label / Name</label>
                                            <input class="form-control" name="name" id="cashAdvancePurposeName" required>
                                        </div>
                                        <div class="col-12">
                                            <div class="row g-2">
                                                <div class="col-md-4"><label class="setup-option"><input class="form-check-input mt-0" type="checkbox" name="is_active" value="1" id="cashAdvancePurposeActive" checked><span>Active</span></label></div>
                                                <div class="col-md-4"><label class="setup-option"><input class="form-check-input mt-0" type="checkbox" name="is_priority" value="1" id="cashAdvancePurposePriority"><span>Priority</span></label></div>
                                                <div class="col-md-4"><label class="setup-option"><input class="form-check-input mt-0" type="checkbox" name="requires_specify" value="1" id="cashAdvancePurposeSpecify"><span>Requires Specify</span></label></div>
                                            </div>
                                        </div>
                                        <div class="col-12 d-flex gap-2 justify-content-end">
                                            <button class="btn btn-primary" type="submit"><i class="fas fa-save me-1" aria-hidden="true"></i>Save Purpose</button>
                                            <button class="btn btn-outline-secondary" type="button" id="cashAdvancePurposeReset">New</button>
                                        </div>
                                    </div>
                                </form>

                                <div class="setup-purpose-table-wrap table-responsive mt-4">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="text-uppercase small">
                                            <tr>
                                                <th>Purpose</th>
                                                <th>Code</th>
                                                <th>Active</th>
                                                <th>Priority</th>
                                                <th>Specify</th>
                                                <th class="text-end">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($cashAdvancePurposes ?? [] as $purpose)
                                                <tr>
                                                    <td class="fw-semibold">{{ $purpose->name }}</td>
                                                    <td>{{ $purpose->code }}</td>
                                                    <td>{{ $purpose->is_active ? 'Yes' : 'No' }}</td>
                                                    <td>{{ $purpose->is_priority ? 'Yes' : 'No' }}</td>
                                                    <td>{{ $purpose->requires_specify ? 'Yes' : 'No' }}</td>
                                                    <td class="text-end">
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-outline-primary btn-edit-cash-advance-purpose"
                                                            data-purpose-id="{{ $purpose->id ?? '' }}"
                                                            data-purpose-code="{{ $purpose->code }}"
                                                            data-purpose-name="{{ $purpose->name }}"
                                                            data-purpose-active="{{ $purpose->is_active ? '1' : '0' }}"
                                                            data-purpose-priority="{{ $purpose->is_priority ? '1' : '0' }}"
                                                            data-purpose-specify="{{ $purpose->requires_specify ? '1' : '0' }}"
                                                        >
                                                            <i class="fas fa-pen me-1" aria-hidden="true"></i>Edit
                                                        </button>
                                                        @if($purpose->id)
                                                            <button type="button" class="btn btn-sm btn-outline-danger btn-delete-cash-advance-purpose" data-purpose-id="{{ $purpose->id }}">
                                                                <i class="fas fa-trash me-1" aria-hidden="true"></i>Delete
                                                            </button>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="6" class="text-center text-muted py-4">No cash advance purposes configured.</td></tr>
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
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="approveCashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="approveCashAdvanceForm">
            @csrf
            <input type="hidden" id="approveCashAdvanceId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Approve Cash Advance</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info" id="approveCashAdvanceInfo"></div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Approved Amount</label>
                        <input type="number" min="1" step="0.01" class="form-control" id="approvedAmount" name="approved_amount" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Coverage Type</label>
                        <select class="form-select" id="cashAdvanceCoverageType" name="coverage_type" required>
                            <option value="cutoff">Regular Cut-Off</option>
                            <option value="weekly">Weekly</option>
                        </select>
                    </div>
                    <div class="col-md-8" id="regularPeriodSelection">
                        <label class="form-label fw-semibold">Regular Cut-Off Periods</label>
                        <div class="d-flex gap-3 flex-wrap">
                            <label class="form-check"><input class="form-check-input" type="checkbox" name="regular_periods[]" value="1"> 15th Cut-Off</label>
                            <label class="form-check"><input class="form-check-input" type="checkbox" name="regular_periods[]" value="2"> 30th Cut-Off</label>
                        </div>
                    </div>
                    <div class="col-md-8 d-none" id="weeklyPeriodSelection">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label fw-semibold mb-1">Weekly Periods</label>
                            <label class="form-check small"><input class="form-check-input" type="checkbox" id="cashAdvanceSelectAllWeeks"> Select All</label>
                        </div>
                        <div class="d-flex gap-3 flex-wrap">
                            @foreach([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                                <label class="form-check"><input class="form-check-input cash-advance-week" type="checkbox" name="weekly_periods[]" value="{{ $week }}"> {{ $label }}</label>
                            @endforeach
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Payable Term</label>
                        <select class="form-select" id="cashAdvancePayableTerm" name="payable_term_months" required>
                            @for($months = 4; $months <= 24; $months++)
                                <option value="{{ $months }}">{{ $months }} months</option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Start of Deduction</label>
                        <input class="form-control" id="cashAdvanceStartCutoff" value="Calculated from current payroll state" readonly>
                    </div>
                    <input type="hidden" name="end_year" id="cashAdvanceEndYearValue">
                    <input type="hidden" name="end_month" id="cashAdvanceEndMonthValue">
                    <input type="hidden" name="end_pay_period" id="cashAdvanceEndPayPeriodValue">
                    <div class="col-md-4"><label class="form-label fw-semibold">End Month</label><input class="form-control" id="cashAdvanceEndMonth" readonly></div>
                    <div class="col-md-4"><label class="form-label fw-semibold" id="cashAdvanceEndPeriodLabel">End Cut-Off / Week</label><input class="form-control" id="cashAdvanceEndCutoff" readonly></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Installments</label><input class="form-control" id="cashAdvanceInstallmentCount" readonly></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Regular Amortization</label><input class="form-control" id="cashAdvanceRegularAmortization" readonly></div>
                    <div class="col-md-4"><label class="form-label fw-semibold">Final Amortization</label><input class="form-control" id="cashAdvanceFinalAmortization" readonly></div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Deduction Type</label>
                        <select class="form-select" id="cashAdvanceDeductionId" name="deduction_id"></select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Remarks</label>
                        <textarea class="form-control" id="approvalRemarks" name="remarks" rows="3"></textarea>
                    </div>
                </div>
                <div class="alert alert-light border small mt-3" id="amortizationPreview">Select coverage, eligible payroll periods, and Payable Term. The server will calculate the next valid deduction and complete amortization schedule.</div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Approve</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="rejectCashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="rejectCashAdvanceForm">
            @csrf
            <input type="hidden" id="rejectCashAdvanceId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Disapprove Cash Advance</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold">Disapproval Reason</label>
                <textarea class="form-control" id="rejectedReason" name="rejected_reason" rows="4" required></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger">Disapprove</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="adminCashAdvanceDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Cash Advance Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="adminCashAdvanceDetailsBody"></div>
        </div>
    </div>
</div>
<div class="modal fade" id="reviewAdditionalDeductionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><form class="modal-content" id="reviewAdditionalDeductionForm"><div class="modal-header"><h5 class="modal-title">Review Additional Deduction Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" id="reviewAdditionalId"><div class="alert alert-light border" id="reviewAdditionalInfo"></div><div class="row g-3"><div class="col-md-4"><label class="form-label">Approved Amount</label><input type="number" min="0.01" step="0.01" class="form-control" id="reviewAdditionalAmount" name="approved_amount" required></div><div class="col-md-4"><label class="form-label">Approved Effective Cut-off</label><select class="form-select" id="reviewAdditionalCutoff" name="approved_effective_cutoff" required><option value="">Select an available Cut-off</option></select></div><div class="col-12"><label class="form-label">Reviewer Remarks</label><textarea class="form-control" id="reviewAdditionalRemarks" name="reviewer_remarks" rows="3"></textarea></div></div></div><div class="modal-footer"><button type="submit" class="btn btn-success">Approve</button><button type="button" class="btn btn-outline-danger" id="btnRejectAdditional">Disapprove</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div></form></div></div>
<div class="modal fade" id="rejectAdditionalDeductionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="rejectAdditionalDeductionForm"><div class="modal-header"><h5 class="modal-title">Disapprove Additional Deduction</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" id="rejectAdditionalId"><label class="form-label">Disapproval Reason</label><textarea class="form-control" name="rejection_reason" required rows="4"></textarea></div><div class="modal-footer"><button type="submit" class="btn btn-danger">Disapprove</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div></form></div></div>
@include('pages.partials.cash_advance.print_settings_modal')
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('transaction.cash_advance.list')),
        show: @json(route('transaction.cash_advance.show', ['id' => '__ID__'])),
        approve: @json(route('transaction.cash_advance.approve', ['id' => '__ID__'])),
        preview: @json(route('transaction.cash_advance.preview', ['id' => '__ID__'])),
        reject: @json(route('transaction.cash_advance.reject', ['id' => '__ID__'])),
        deductions: @json(route('transaction.cash_advance.deductions')),
        print: @json(route('transaction.cash_advance.print', ['id' => '__ID__'])),
        printSettings: @json(route('transaction.cash_advance.print_settings')),
        savePrintSettings: @json(route('transaction.cash_advance.print_settings.save'))
        ,setupFilingStatus: @json(route('transaction.cash_advance.setup.filing_status.save'))
        ,setupPurpose: @json(route('transaction.cash_advance.setup.purposes.save'))
        ,setupPurposeDelete: @json(route('transaction.cash_advance.setup.purposes.delete', ['id' => '__ID__']))
        ,additionalRequests: @json(route('transaction.cash_advance.additional_deduction_requests'))
        ,additionalRead: @json(route('backoffice.notifications.cash-advance-additional.read'))
        ,additionalApprove: @json(route('transaction.cash_advance.additional_deduction_approve', ['id' => '__ID__']))
        ,additionalCutoffs: @json(route('transaction.cash_advance.additional_deduction_cutoffs', ['id' => '__ID__']))
        ,additionalReject: @json(route('transaction.cash_advance.additional_deduction_reject', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        approve: @json(auth()->user()?->can('transaction cash advance approve')),
        reject: @json(auth()->user()?->can('transaction cash advance reject')),
        print: @json(auth()->user()?->can('cash advance print')),
        managePrintSettings: @json(auth()->user()?->can('cash advance print settings manage'))
        ,additionalApprove: @json(auth()->user()?->can('transaction cash advance additional deduction approve'))
        ,additionalReject: @json(auth()->user()?->can('transaction cash advance additional deduction reject'))
    },
    cashAdvanceSetup: {
        open: @json($openCashAdvanceSetup ?? false),
        filingStatus: @json($cashAdvanceFilingStatus)
    }
};
</script>
<script src="{{ asset('js/transaction/cash_advance.js') }}?v={{ filemtime(public_path('js/transaction/cash_advance.js')) }}"></script>
<script>window.cashAdvancePrintConfig=window.pageConfig;</script>
<script src="{{ asset('js/cash_advance/cash_advance_print.js') }}"></script>
@endpush
