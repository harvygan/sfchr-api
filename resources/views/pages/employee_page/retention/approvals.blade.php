@extends('layouts.app')

@section('title', 'Authorization to Deduct')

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

    #employeeRetentionApprovalsPage .retention-approval-actions {
        display: flex;
        justify-content: flex-end;
        gap: 5px;
        white-space: nowrap;
    }

    #employeeRetentionApprovalsPage .approval-page-card {
        overflow: hidden;
        border-radius: 16px;
    }

    #employeeRetentionApprovalsPage .approval-page-header {
        padding: 20px;
        border-bottom: 1px solid #e5e7eb;
    }

    #employeeRetentionApprovalsPage .approval-page-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        flex-wrap: wrap;
    }

    #employeeRetentionApprovalsPage .approval-page-search {
        width: 250px;
        height: 42px;
    }

    #employeeRetentionApprovalsPage .approval-filter-panel {
        margin-bottom: 18px;
        padding: 16px;
        background: #f6f8fb;
        border: 1px solid #e6ebf1;
        border-radius: 14px;
    }

    #employeeRetentionApprovalsPage .approval-filter-field {
        width: min(100%, 280px);
    }

    #employeeRetentionApprovalsPage .approval-filter-field label {
        display: block;
        margin-bottom: 6px;
        color: #334155;
        font-size: .86rem;
        font-weight: 600;
    }

    #employeeRetentionApprovalsPage .approval-filter-field .form-select,
    #employeeRetentionApprovalsPage .approval-filter-field .select2-container .select2-selection--single {
        height: 42px;
        border-color: #dfe5ec;
        border-radius: 8px;
        background: #fff;
    }

    #employeeRetentionApprovalsPage .approval-filter-field .select2-container .select2-selection--single .select2-selection__rendered {
        line-height: 40px;
        padding-left: 12px;
        color: #334155;
    }

    #employeeRetentionApprovalsPage .approval-filter-field .select2-container .select2-selection--single .select2-selection__arrow {
        height: 40px;
        right: 7px;
    }

    #employeeRetentionApprovalsPage .approval-table-card {
        overflow: hidden;
        border: 1px solid #e6ebf1;
        border-radius: 14px;
        background: #fff;
    }

    #employeeRetentionApprovalsPage #retentionApprovalsTable {
        min-width: 900px;
        margin-bottom: 0 !important;
    }

    #employeeRetentionApprovalsPage #retentionApprovalsTable thead th {
        padding: 13px 12px;
        color: #172033;
        background: #f7f9fb;
        border-bottom: 1px solid #dfe5ec;
        font-size: .76rem;
        font-weight: 700;
        white-space: nowrap;
    }

    #employeeRetentionApprovalsPage #retentionApprovalsTable tbody td {
        padding: 13px 12px;
        white-space: nowrap;
    }

    #employeeRetentionApprovalsPage .retention-approval-action-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        padding: 0;
        border-radius: 7px;
    }

    #employeeRetentionApprovalsPage .badge {
        padding: .42em .7em;
        border-radius: 999px;
        font-weight: 600;
    }

    #retentionApprovalDetailsModal .approval-confirmation {
        display: flex;
        gap: 10px;
        align-items: flex-start;
        margin-top: 0;
        padding: 0;
        color: #334155;
        border: 0;
        background: transparent;
        line-height: 1.5;
    }

    #retentionApprovalDetailsModal .approval-confirmation .form-check-input {
        flex: 0 0 auto;
        margin-top: .25rem;
    }

    #retentionApprovalDetailsModal .modal-dialog { max-width: 1320px; }
    #retentionApprovalDetailsModal .modal-content { overflow: hidden; border: 0; border-radius: 18px; }
    #retentionApprovalDetailsModal .modal-header { padding: 22px 26px; background: #fff; }
    #retentionApprovalDetailsModal .modal-body { padding: 18px 22px 24px; background: #f3f6fa; }
    #retentionApprovalDetailsModal .modal-footer { padding: 14px 26px; background: #fff; }
    #retentionApprovalDetailsModal .retention-details-modal-title,
    #retentionApprovalDetailsModal .retention-details-card-heading { display: flex; align-items: center; gap: 12px; }
    #retentionApprovalDetailsModal .retention-details-modal-icon,
    #retentionApprovalDetailsModal .retention-details-card-icon {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        color: #1769ff;
        background: #eaf2ff;
        border-radius: 12px;
    }
    #retentionApprovalDetailsModal .retention-details-card-icon { width: 34px; height: 34px; border-radius: 9px; }
    #retentionApprovalDetailsModal .retention-details-modal-title h4 { margin: 0; color: #172033; font-size: 1.35rem; font-weight: 700; }
    #retentionApprovalDetailsModal .retention-details-modal-title small,
    #retentionApprovalDetailsModal .retention-details-card-subtitle { display: block; margin-top: 2px; color: #64748b; font-size: .82rem; }
    #retentionApprovalDetailsModal .retention-details-hero { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 14px; padding: 18px 20px; background: linear-gradient(135deg, #edf5ff 0%, #fff 72%); border: 1px solid #dbe8f8; border-radius: 16px; }
    #retentionApprovalDetailsModal .retention-details-hero-main { display: flex; align-items: center; gap: 14px; min-width: 0; }
    #retentionApprovalDetailsModal .retention-details-avatar { display: inline-flex; flex: 0 0 auto; align-items: center; justify-content: center; width: 52px; height: 52px; color: #fff; background: #1769ff; border-radius: 14px; font-size: 1.15rem; }
    #retentionApprovalDetailsModal .retention-details-eyebrow { margin-bottom: 3px; color: #55708f; font-size: .74rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    #retentionApprovalDetailsModal .retention-details-person-name { margin: 0 0 1px; color: #172033; font-size: 1.08rem; font-weight: 750; line-height: 1.25; }
    #retentionApprovalDetailsModal .retention-details-reference { margin: 0; color: #172033; font-size: 1.25rem; font-weight: 700; }
    #retentionApprovalDetailsModal .retention-details-meta,
    #retentionApprovalDetailsModal .retention-details-hero-status small { color: #64748b; font-size: .86rem; }
    #retentionApprovalDetailsModal .retention-details-hero-status { display: flex; flex: 0 0 auto; flex-direction: column; align-items: flex-end; gap: 5px; text-align: right; }
    #retentionApprovalDetailsModal .retention-details-info-label { margin-bottom: 5px; color: #64748b; font-size: .78rem; font-weight: 600; }
    #retentionApprovalDetailsModal .retention-details-content-grid { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(300px, .8fr); gap: 18px; align-items: start; margin-bottom: 18px; }
    #retentionApprovalDetailsModal .retention-details-content-grid .retention-details-card { height: 100%; margin-bottom: 0; }
    #retentionApprovalDetailsModal .retention-details-card { overflow: hidden; margin-bottom: 18px; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; }
    #retentionApprovalDetailsModal .retention-details-card-header { display: flex; align-items: center; gap: 11px; padding: 16px 20px; background: #fbfdff; border-bottom: 1px solid #e2e8f0; }
    #retentionApprovalDetailsModal .retention-details-card-title { margin: 0; color: #172033; font-size: 1rem; font-weight: 700; }
    #retentionApprovalDetailsModal .retention-details-card-body { padding: 20px; }
    #retentionApprovalDetailsModal .retention-details-info-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px 24px; }
    #retentionApprovalDetailsModal .retention-details-info-item--wide { grid-column: 1 / -1; }
    #retentionApprovalDetailsModal .retention-details-info-value { min-height: 22px; color: #172033; font-size: .94rem; font-weight: 600; }
    #retentionApprovalDetailsModal .retention-approval-statement-card { margin-top: 0; padding: 14px; color: #334155; border: 1px solid #dbeafe; border-radius: 10px; background: #f8fbff; line-height: 1.55; }
    #retentionApprovalDetailsModal .retention-details-history-wrap { max-height: 230px; overflow: auto; }
    #retentionApprovalDetailsModal .retention-details-history-table { min-width: 640px; margin-bottom: 0; }
    #retentionApprovalDetailsModal .retention-details-history-table th { color: #475569; background: #f8fafc; font-size: .72rem; letter-spacing: .04em; text-transform: uppercase; white-space: nowrap; }
    #retentionApprovalDetailsModal .retention-details-history-table td,
    #retentionApprovalDetailsModal .retention-details-history-table th { padding: 10px 11px; vertical-align: middle; border-color: #e2e8f0; }
    @media (max-width: 900px) {
        #retentionApprovalDetailsModal .retention-details-content-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 575.98px) {
        #retentionApprovalDetailsModal .retention-details-hero { align-items: flex-start; flex-direction: column; }
        #retentionApprovalDetailsModal .retention-details-hero-status { align-items: flex-start; text-align: left; }
        #retentionApprovalDetailsModal .retention-details-info-grid { grid-template-columns: 1fr; }
        #retentionApprovalDetailsModal .retention-details-info-item--wide { grid-column: auto; }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="employeeRetentionApprovalsPage">
    <div class="card border-0 shadow-sm mb-3 approval-page-card">
        <div class="card-header bg-white approval-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h5 class="mb-0 fw-semibold">Authorization to Deduct</h5>
                <small class="text-muted">Review and respond to your Authorization to Deduct requests.</small>
            </div>
            <div class="approval-page-actions">
                <input type="search" class="form-control approval-page-search" id="retentionApprovalSearch" placeholder="Search requests..." aria-label="Search requests">
                <a href="{{ route('employee_page.retention.index') }}" class="btn btn-outline-primary btn-sm">Retention / Savings</a>
            </div>
        </div>
        <div class="card-body">
            <div class="approval-filter-panel">
                <div class="approval-filter-field">
                    <label for="retentionApprovalStatus">Status</label>
                    <select class="form-select" id="retentionApprovalStatus">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
            </div>

            <div class="approval-table-card">
                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100" id="retentionApprovalsTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th>Source / Type</th>
                                <th>Reference No.</th>
                                <th>Amount</th>
                                <th>Acknowledgment Status</th>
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
</div>

<div class="modal fade" id="retentionApprovalDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="retention-details-modal-title">
                    <div class="retention-details-modal-icon"><i class="fas fa-file-alt" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="modal-title">Authorization to Deduct Review</h4>
                        <small>Please review all deduction details before taking action.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="retentionApprovalDetailsBody"></div>
            <div class="modal-footer" id="retentionApprovalDetailsFooter"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionRejectForm">
            @csrf
            <input type="hidden" id="rejectRequestId">
            <input type="hidden" id="rejectRequestSource" value="retention">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Disapprove Authorization</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold">Reason for disapproving</label>
                <textarea class="form-control" name="rejection_reason" rows="4" required maxlength="2000"></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger" id="btnSubmitRejection">Disapprove</button>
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
        print: @json(route('employee_page.retention_approvals.print', ['id' => '__ID__'])),
        approve: @json(route('employee_page.retention_approvals.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.retention_approvals.reject', ['id' => '__ID__']))
        ,generalList: @json(route('employee_page.general_charge_authorizations.list'))
        ,generalShow: @json(route('employee_page.general_charge_authorizations.show', ['id' => '__ID__']))
        ,generalPrint: @json(route('employee_page.general_charge_authorizations.print', ['id' => '__ID__']))
        ,generalAuthorize: @json(route('employee_page.general_charge_authorizations.authorize', ['id' => '__ID__']))
        ,generalDecline: @json(route('employee_page.general_charge_authorizations.decline', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/retention/retention_approvals.js') }}"></script>
@endpush
