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
        display: flex;
        min-height: clamp(420px, calc(100vh - 350px), 860px);
        flex-direction: column;
        overflow: hidden;
        border-radius: 16px;
    }

    #employeeRetentionApprovalsPage .approval-page-card > .card-header {
        flex: 0 0 auto;
        padding: 16px 20px;
    }

    #employeeRetentionApprovalsPage .approval-page-card > .card-body {
        display: flex;
        min-width: 0;
        min-height: 0;
        flex: 1 1 auto;
        flex-direction: column;
        overflow: hidden;
        padding: 16px 20px 20px;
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
        flex: 0 0 auto;
        margin-bottom: 14px;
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

    #employeeRetentionApprovalsPage .approval-type-tabs {
        flex: 0 0 auto;
        margin-bottom: 14px;
        border-bottom-color: #dee2e6;
    }

    #employeeRetentionApprovalsPage .approval-type-tabs .approval-type-tab {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        color: #0d6efd;
        font-weight: 500;
    }

    #employeeRetentionApprovalsPage .approval-type-tabs .approval-type-tab.active {
        color: #212529;
        border-color: var(--theme-border) var(--theme-border) var(--theme-surface) !important;
        border-bottom-color: var(--theme-surface) !important;
        border-radius: .5rem .5rem 0 0 !important;
    }

    #employeeRetentionApprovalsPage .approval-table-card {
        display: flex;
        width: 100%;
        min-width: 0;
        min-height: 220px;
        flex: 1 1 auto;
        flex-direction: column;
        overflow: hidden;
        border: 1px solid #e6ebf1;
        border-radius: 12px;
        background: #fff;
    }

    #employeeRetentionApprovalsPage .approval-table-viewport {
        display: flex;
        min-width: 0;
        min-height: 0;
        flex: 1 1 auto;
        flex-direction: column;
        overflow: hidden;
    }

    #employeeRetentionApprovalsPage .approval-table-scroll {
        position: relative;
        height: 0;
        min-width: 0;
        min-height: 0;
        flex: 1 1 0;
        overflow: auto;
        background: #fff;
        scrollbar-gutter: stable;
        -webkit-overflow-scrolling: touch;
    }

    #employeeRetentionApprovalsPage .approval-table-scroll .dt-container,
    #employeeRetentionApprovalsPage .approval-table-scroll .dt-scroll {
        display: block;
        width: max-content;
        min-width: 100%;
        overflow: visible;
    }

    #employeeRetentionApprovalsPage .approval-table-scroll .dt-container {
        display: flex;
        flex-direction: column;
    }

    #employeeRetentionApprovalsPage #retentionApprovalsTable {
        width: 100%;
        min-width: 1120px;
        margin: 0 !important;
        border-collapse: separate;
        border-spacing: 0;
        table-layout: auto;
    }

    #employeeRetentionApprovalsPage #retentionApprovalsTable thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        padding: 12px 14px;
        color: #172033;
        background: #f7f9fb;
        border-bottom: 1px solid #dfe5ec;
        font-size: .76rem;
        font-weight: 700;
        line-height: 1.25;
        white-space: nowrap;
    }

    #employeeRetentionApprovalsPage #retentionApprovalsTable tbody td {
        padding: 12px 14px;
        border-color: #edf1f5;
        white-space: nowrap;
    }

    #employeeRetentionApprovalsPage #retentionApprovalsTable tbody tr:nth-child(even) td {
        background: #fcfcfd;
    }

    #employeeRetentionApprovalsPage #retentionApprovalsTable .dataTables_empty,
    #employeeRetentionApprovalsPage #retentionApprovalsTable .dt-empty {
        padding: 32px 16px !important;
        text-align: center;
    }

    #employeeRetentionApprovalsPage .dt-bottom-host {
        flex: 0 0 auto;
        overflow: hidden;
        background: #fff;
    }

    #employeeRetentionApprovalsPage .dt-bottom-host:empty {
        display: none;
    }

    #employeeRetentionApprovalsPage .dt-bottom {
        display: grid;
        width: 100%;
        grid-template-columns: max-content 1fr max-content;
        align-items: center;
        column-gap: 16px;
        row-gap: 8px;
        box-sizing: border-box;
        margin: 0;
        padding: 8px 10px;
    }

    #employeeRetentionApprovalsPage .dt-footer__label {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin: 0;
        color: #374151;
        font-size: 13px;
        font-weight: 500;
        white-space: nowrap;
    }

    #employeeRetentionApprovalsPage .dt-footer__select {
        width: 70px;
        min-width: 70px;
        height: 38px;
        padding: 0 30px 0 12px;
        border: 1px solid rgba(15, 23, 42, .14);
        border-radius: 8px;
        background-color: #fff;
        box-shadow: none !important;
        font-size: 14px;
        font-weight: 500;
    }

    #employeeRetentionApprovalsPage .dt-footer__info {
        min-width: 0;
        color: #374151;
        font-size: 14px;
        font-weight: 500;
        text-align: center;
        white-space: nowrap;
    }

    #employeeRetentionApprovalsPage .dt-footer__paginate {
        display: flex;
        align-items: center;
        justify-self: end;
        gap: 4px;
        white-space: nowrap;
    }

    #employeeRetentionApprovalsPage .dt-page-btn {
        display: inline-flex;
        min-width: 34px;
        height: 38px;
        align-items: center;
        justify-content: center;
        padding: 0 10px;
        border: 1px solid transparent;
        border-radius: 8px;
        background: #fff;
        color: #475569;
        font-size: 14px;
        font-weight: 500;
        line-height: 1;
        cursor: pointer;
    }

    #employeeRetentionApprovalsPage .dt-page-btn:hover:not(.is-disabled):not(.is-active),
    #employeeRetentionApprovalsPage .dt-page-btn.is-active {
        border-color: rgba(15, 23, 42, .14);
        background: #f8fafc;
        color: #111827;
    }

    #employeeRetentionApprovalsPage .dt-page-btn.is-disabled {
        cursor: not-allowed;
        opacity: .45;
    }

    @media (max-width: 767.98px) {
        #employeeRetentionApprovalsPage .approval-page-card {
            min-height: clamp(520px, calc(100vh - 300px), 860px);
        }

        #employeeRetentionApprovalsPage .approval-page-card > .card-header {
            align-items: flex-start !important;
            flex-direction: column;
            padding: 14px !important;
        }

        #employeeRetentionApprovalsPage .approval-page-card > .card-body {
            padding: 12px !important;
        }

        #employeeRetentionApprovalsPage .approval-page-actions {
            width: 100%;
            justify-content: flex-start;
        }

        #employeeRetentionApprovalsPage .approval-page-search {
            width: auto;
            flex: 1 1 auto;
        }

        #employeeRetentionApprovalsPage .dt-bottom {
            grid-template-columns: 1fr;
            justify-items: center;
        }

        #employeeRetentionApprovalsPage .dt-footer__paginate {
            justify-self: center;
        }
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
    #retentionApprovalDetailsModal .general-charge-details .retention-details-hero { margin-bottom: 14px; padding: 16px 18px; }
    #retentionApprovalDetailsModal .general-charge-details-identity { min-width: 0; }
    #retentionApprovalDetailsModal .general-charge-details-summary { display: flex; flex: 0 0 auto; flex-direction: column; align-items: flex-end; gap: 5px; text-align: right; }
    #retentionApprovalDetailsModal .general-charge-details-summary strong { color: #1769ff; font-size: 1.55rem; line-height: 1.15; }
    #retentionApprovalDetailsModal .general-charge-details-layout { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(300px, .8fr); gap: 14px; align-items: start; margin-bottom: 14px; }
    #retentionApprovalDetailsModal .general-charge-details-main,
    #retentionApprovalDetailsModal .general-charge-details-side { display: flex; min-width: 0; flex-direction: column; gap: 14px; }
    #retentionApprovalDetailsModal .general-charge-details-layout .retention-details-card { height: auto; margin-bottom: 0; }
    #retentionApprovalDetailsModal .general-charge-details .retention-details-content-grid { gap: 14px; margin-bottom: 14px; }
    #retentionApprovalDetailsModal .general-charge-details .retention-details-content-grid .retention-details-card { height: auto; }
    #retentionApprovalDetailsModal .general-charge-details .retention-details-card { margin-bottom: 14px; }
    #retentionApprovalDetailsModal .general-charge-details .retention-details-card-header { padding: 12px 16px; }
    #retentionApprovalDetailsModal .general-charge-details .retention-details-card-body { padding: 14px 16px; }
    #retentionApprovalDetailsModal .general-charge-details .retention-details-info-grid { gap: 13px 18px; }
    #retentionApprovalDetailsModal .general-charge-schedule-wrap { max-height: 270px; overflow: auto; border: 1px solid #e2e8f0; border-radius: 8px; }
    #retentionApprovalDetailsModal .general-charge-schedule-table { min-width: 560px; margin: 0; }
    #retentionApprovalDetailsModal .general-charge-schedule-table th { position: sticky; top: 0; z-index: 1; color: #475569; background: #f1f5f9; font-size: .76rem; white-space: nowrap; }
    #retentionApprovalDetailsModal .general-charge-schedule-table td,
    #retentionApprovalDetailsModal .general-charge-schedule-table th { padding: 9px 11px; border-color: #e2e8f0; }
    #retentionApprovalDetailsModal .general-charge-details .retention-approval-statement-card { margin: 0; }
    #retentionApprovalDetailsModal .general-charge-remarks { margin-top: 12px; }
    #retentionApprovalDetailsModal .general-charge-remarks .form-label { margin-bottom: 5px; color: #475569; font-size: .84rem; font-weight: 600; }
    @media (max-width: 900px) {
        #retentionApprovalDetailsModal .general-charge-details-layout { grid-template-columns: 1fr; }
        #retentionApprovalDetailsModal .retention-details-content-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 575.98px) {
        #retentionApprovalDetailsModal .retention-details-hero { align-items: flex-start; flex-direction: column; }
        #retentionApprovalDetailsModal .retention-details-hero-status { align-items: flex-start; text-align: left; }
        #retentionApprovalDetailsModal .general-charge-details-summary { align-items: flex-start; text-align: left; }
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

            <ul class="nav nav-tabs approval-type-tabs" role="tablist" aria-label="Authorization request type">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link approval-type-tab active" id="retentionApprovalRetentionTab" role="tab" aria-selected="true" aria-controls="retentionApprovalTabPanel" tabindex="0" data-approval-type="retention">
                        <span>Retention</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link approval-type-tab" id="retentionApprovalAccountChargeTab" role="tab" aria-selected="false" aria-controls="retentionApprovalTabPanel" tabindex="-1" data-approval-type="account_charge">
                        <span>Account Charges</span>
                    </button>
                </li>
            </ul>

            <div class="approval-table-card" id="retentionApprovalTabPanel" role="tabpanel" aria-labelledby="retentionApprovalRetentionTab" tabindex="0">
                <div class="approval-table-viewport">
                    <div class="approval-table-scroll" role="region" aria-label="Authorization requests" tabindex="0">
                    <table class="table table-hover align-middle w-100" id="retentionApprovalsTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th>Reference No.</th>
                                <th>Type / Category</th>
                                <th class="text-end">Amount</th>
                                <th class="text-center">Installments</th>
                                <th>Frequency</th>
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
                <div class="dt-bottom-host" data-table-host="retentionApprovalsTable" data-page-window="adjacent"></div>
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
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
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
        ,generalAttachment: @json(route('employee_page.general_charge_authorizations.attachment', ['id' => '__ID__']))
        ,generalPrint: @json(route('employee_page.general_charge_authorizations.print', ['id' => '__ID__']))
        ,generalAuthorize: @json(route('employee_page.general_charge_authorizations.authorize', ['id' => '__ID__']))
        ,generalDecline: @json(route('employee_page.general_charge_authorizations.decline', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/retention/retention_approvals.js') }}?v={{ filemtime(public_path('js/employee_page/retention/retention_approvals.js')) }}"></script>
@endpush
