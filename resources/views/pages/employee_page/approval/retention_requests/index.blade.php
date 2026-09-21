@extends('layouts.app')

@section('title', 'Employee Retention Requests')

@push('styles')
<style>
    #retentionManagerApproval {
        --retention-blue: #1769ff;
        --retention-ink: #172338;
        --retention-muted: #667085;
        --retention-border: #e2e8f0;
        padding: 22px 18px 30px;
    }

    #retentionManagerApproval .retention-manager-shell {
        overflow: hidden;
        border: 1px solid #e5ebf2;
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 10px 32px rgba(15, 23, 42, .06);
    }

    #retentionManagerApproval .retention-manager-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        padding: 24px 26px 20px;
        border-bottom: 1px solid #e8edf3;
        background: linear-gradient(135deg, #fff 0%, #f8fbff 100%);
    }

    #retentionManagerApproval .retention-manager-title {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }

    #retentionManagerApproval .retention-manager-icon,
    #retentionManagerDetailsModal .retention-modal-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        width: 46px;
        height: 46px;
        border-radius: 13px;
        color: var(--retention-blue);
        background: #eaf2ff;
        font-size: 1.25rem;
    }

    #retentionManagerApproval .retention-manager-eyebrow,
    #retentionManagerDetailsModal .retention-detail-eyebrow {
        display: block;
        margin-bottom: 3px;
        color: var(--retention-blue);
        font-size: .68rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    #retentionManagerApproval h1 {
        margin: 0;
        color: var(--retention-ink);
        font-size: 1.35rem;
        font-weight: 750;
    }

    #retentionManagerApproval .retention-manager-subtitle {
        margin: 4px 0 0;
        color: var(--retention-muted);
        font-size: .86rem;
    }

    #retentionManagerApproval .retention-manager-stop-button {
        flex: 0 0 auto;
        border-radius: 10px;
        padding: 9px 13px;
        font-weight: 650;
    }

    #retentionManagerApproval .retention-manager-stop-button .badge {
        margin-left: 6px;
        border-radius: 999px;
    }

    #retentionManagerApproval .retention-manager-controls {
        display: flex;
        align-items: end;
        justify-content: space-between;
        gap: 16px;
        padding: 18px 26px;
        background: #fff;
    }

    #retentionManagerApproval .retention-manager-filter {
        width: min(280px, 100%);
    }

    #retentionManagerApproval .retention-manager-filter label {
        display: block;
        margin-bottom: 6px;
        color: #475569;
        font-size: .75rem;
        font-weight: 700;
    }

    #retentionManagerApproval .retention-manager-filter .form-select {
        min-height: 42px;
        border-color: #dbe3ed;
        border-radius: 10px;
    }

    #retentionManagerApproval .retention-manager-filter .select2-container {
        width: 100% !important;
    }

    #retentionManagerApproval .retention-manager-filter .select2-container--default .select2-selection--single {
        height: 42px;
        border-color: #dbe3ed;
        border-radius: 10px;
    }

    #retentionManagerApproval .retention-manager-filter .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 40px;
        padding-left: 12px;
    }

    #retentionManagerApproval .retention-manager-filter .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 40px;
        right: 6px;
    }

    #retentionManagerApproval .retention-manager-control-note {
        color: var(--retention-muted);
        font-size: .8rem;
    }

    #retentionManagerApproval .retention-manager-table-wrap {
        margin: 0 18px 18px;
        padding: 4px 14px 12px;
        border: 1px solid #e5ebf2;
        border-radius: 15px;
        background: #fbfdff;
    }

    #retentionManagerApproval .dataTables_wrapper {
        color: var(--retention-muted);
        font-size: .82rem;
    }

    #retentionManagerApproval .dataTables_wrapper .dataTables_length,
    #retentionManagerApproval .dataTables_wrapper .dataTables_filter {
        margin: 12px 0;
    }

    #retentionManagerApproval .dataTables_wrapper .dataTables_filter input,
    #retentionManagerApproval .dataTables_wrapper .dataTables_length select {
        min-height: 36px;
        border: 1px solid #dbe3ed;
        border-radius: 9px;
        background: #fff;
    }

    #retentionManagerApproval .dataTables_wrapper .dataTables_filter input {
        margin-left: 7px;
        padding: 6px 10px;
    }

    #retentionManagerApproval .table {
        margin-bottom: 0;
    }

    #retentionManagerApproval .table thead th {
        padding: 13px 12px;
        border-bottom: 1px solid #dce5ef;
        color: #52647b;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    #retentionManagerApproval .table tbody td {
        padding: 15px 12px;
        border-color: #edf1f5;
        color: #344054;
        vertical-align: middle;
    }

    #retentionManagerApproval .table tbody tr:hover {
        background: #f7faff;
    }

    #retentionManagerApproval .table tbody td:last-child,
    #retentionManagerApproval .table thead th:last-child {
        text-align: right;
    }

    #retentionManagerApproval .table .btn {
        border-radius: 8px;
        font-weight: 650;
    }

    #retentionManagerApproval .badge,
    #retentionManagerDetailsModal .badge {
        border-radius: 999px;
        padding: 6px 10px;
        font-weight: 700;
    }

    #retentionManagerDetailsModal .retention-manager-details-dialog {
        width: 100%;
        max-width: min(94vw, 1040px);
    }

    #retentionManagerDetailsModal .modal-content,
    #retentionManagerRejectModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 20px;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }

    #retentionManagerDetailsModal .modal-header,
    #retentionManagerRejectModal .modal-header {
        padding: 22px 26px;
        border-bottom: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionManagerDetailsModal .retention-modal-title {
        display: flex;
        align-items: center;
        gap: 14px;
    }

    #retentionManagerDetailsModal .modal-title,
    #retentionManagerRejectModal .modal-title {
        color: var(--retention-ink);
        font-size: 1.25rem;
        font-weight: 750;
    }

    #retentionManagerDetailsModal .modal-header small {
        display: block;
        margin-top: 3px;
        color: var(--retention-muted);
        font-size: .85rem;
    }

    #retentionManagerDetailsModal .modal-body {
        padding: 22px 26px 26px;
        background: #f4f7fb;
    }

    #retentionManagerDetailsModal .retention-detail-overview {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 16px;
        padding: 18px 20px;
        border: 1px solid #cfe0f5;
        border-radius: 16px;
        background: linear-gradient(110deg, #eaf3ff 0%, #f8fbff 100%);
    }

    #retentionManagerDetailsModal .retention-detail-person {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    #retentionManagerDetailsModal .retention-detail-person-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        flex: 0 0 auto;
        border-radius: 12px;
        color: var(--retention-blue);
        background: #fff;
        font-size: 1.1rem;
    }

    #retentionManagerDetailsModal .retention-detail-person-name {
        overflow: hidden;
        color: var(--retention-ink);
        font-size: 1.1rem;
        font-weight: 750;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #retentionManagerDetailsModal .retention-detail-person-meta,
    #retentionManagerDetailsModal .retention-detail-reference {
        margin-top: 3px;
        color: var(--retention-muted);
        font-size: .82rem;
    }

    #retentionManagerDetailsModal .retention-detail-amount {
        text-align: right;
    }

    #retentionManagerDetailsModal .retention-detail-amount span,
    #retentionManagerDetailsModal .retention-detail-label {
        color: var(--retention-muted);
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .05em;
        text-transform: uppercase;
    }

    #retentionManagerDetailsModal .retention-detail-amount strong {
        display: block;
        margin-top: 3px;
        color: var(--retention-blue);
        font-size: 1.45rem;
    }

    #retentionManagerDetailsModal .retention-detail-panels {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(0, .8fr);
        gap: 16px;
    }

    #retentionManagerDetailsModal .retention-detail-card {
        overflow: hidden;
        border: 1px solid var(--retention-border);
        border-radius: 16px;
        background: #fff;
    }

    #retentionManagerDetailsModal .retention-detail-card--wide {
        grid-column: 1 / -1;
    }

    #retentionManagerDetailsModal .retention-detail-card-header {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 16px 18px;
        border-bottom: 1px solid #edf1f5;
        background: #fbfdff;
    }

    #retentionManagerDetailsModal .retention-detail-card-header i {
        color: var(--retention-blue);
        font-size: 1.1rem;
    }

    #retentionManagerDetailsModal .retention-detail-card-header h6 {
        margin: 0;
        color: var(--retention-ink);
        font-size: 1rem;
        font-weight: 750;
    }

    #retentionManagerDetailsModal .retention-detail-card-header p {
        margin: 2px 0 0;
        color: var(--retention-muted);
        font-size: .78rem;
    }

    #retentionManagerDetailsModal .retention-detail-card-body {
        padding: 18px;
    }

    #retentionManagerDetailsModal .retention-detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 17px 22px;
    }

    #retentionManagerDetailsModal .retention-detail-item span {
        display: block;
        margin-bottom: 4px;
        color: var(--retention-muted);
        font-size: .76rem;
    }

    #retentionManagerDetailsModal .retention-detail-item strong {
        display: block;
        color: #344054;
        font-size: .93rem;
        font-weight: 700;
    }

    #retentionManagerDetailsModal .retention-detail-purpose {
        margin: 0;
        color: #475467;
        font-size: .92rem;
        line-height: 1.6;
        white-space: pre-wrap;
    }

    #retentionManagerDetailsModal .modal-footer,
    #retentionManagerRejectModal .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 16px 26px;
        border-top: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionManagerDetailsModal .modal-footer .btn,
    #retentionManagerRejectModal .modal-footer .btn {
        border-radius: 9px;
        font-weight: 650;
    }

    @media (max-width: 768px) {
        #retentionManagerApproval {
            padding: 14px 8px 22px;
        }

        #retentionManagerApproval .retention-manager-header,
        #retentionManagerApproval .retention-manager-controls,
        #retentionManagerDetailsModal .retention-detail-overview {
            align-items: flex-start;
            flex-direction: column;
        }

        #retentionManagerApproval .retention-manager-stop-button,
        #retentionManagerApproval .retention-manager-filter {
            width: 100%;
        }

        #retentionManagerApproval .retention-manager-table-wrap {
            margin: 0 8px 8px;
            padding: 4px 8px 10px;
        }

        #retentionManagerDetailsModal .modal-body,
        #retentionManagerDetailsModal .modal-header,
        #retentionManagerDetailsModal .modal-footer {
            padding-right: 16px;
            padding-left: 16px;
        }

        #retentionManagerDetailsModal .retention-detail-panels,
        #retentionManagerDetailsModal .retention-detail-grid {
            grid-template-columns: 1fr;
        }

        #retentionManagerDetailsModal .retention-detail-card--wide {
            grid-column: auto;
        }

        #retentionManagerDetailsModal .retention-detail-amount {
            text-align: left;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="retentionManagerApproval">
    <div class="retention-manager-shell">
        <div class="retention-manager-header">
            <div class="retention-manager-title">
                <span class="retention-manager-icon"><i class="bi bi-person-check"></i></span>
                <div>
                    <span class="retention-manager-eyebrow">Approval queue</span>
                    <h1 id="retentionManagerTitle">Retention Authorization Requests</h1>
                    <p class="retention-manager-subtitle">Review employee-filed retention savings requests assigned to you.</p>
                </div>
            </div>
            <button type="button" class="btn btn-outline-warning retention-manager-stop-button" id="retentionManagerStopToggle">
                <i class="bi bi-pause-circle me-1"></i> Stop Retention Requests
                <span class="badge bg-warning text-dark" id="retentionManagerStopCount">0</span>
            </button>
        </div>

        <div class="retention-manager-controls">
            <div class="retention-manager-filter">
                <label for="retentionManagerStatus">Request status</label>
                    <select class="form-select" id="retentionManagerStatus">
                        <option value="pending">Pending</option>
                        <option value="all">All</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                    </select>
            </div>
            <div class="retention-manager-control-note"><i class="bi bi-info-circle me-1"></i> Select a request to review its schedule and approval decision.</div>
        </div>

        <div class="retention-manager-table-wrap">
            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="retentionManagerTable">
                    <thead><tr><th>Reference</th><th>Employee</th><th>Amount</th><th>Type</th><th>Duration</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="d-none" id="retentionManagerStopView">
                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100" id="retentionManagerStopTable">
                        <thead><tr><th>Reference</th><th>Employee</th><th>Retention</th><th>Amount</th><th>Reason</th><th>Requested</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionManagerDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable retention-manager-details-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <div class="retention-modal-title">
                    <span class="retention-modal-icon"><i class="bi bi-file-earmark-text"></i></span>
                    <div>
                        <h5 class="modal-title mb-0">Retention Request Details</h5>
                        <small>Review the employee, deduction plan, and approval decision.</small>
                    </div>
                </div>
                <button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="retentionManagerDetailsBody"></div>
            <div class="modal-footer" id="retentionManagerDetailsFooter"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionManagerRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionManagerRejectForm">
            <div class="modal-header"><h5 class="modal-title mb-0">Disapprove Retention Request</h5><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <input type="hidden" id="retentionManagerRejectId">
                <label class="form-label" for="retentionManagerRejectReason">Disapproval Reason</label>
                <textarea class="form-control" id="retentionManagerRejectReason" rows="4" required></textarea>
            </div>
            <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Close</button><button class="btn btn-danger" type="submit">Disapprove</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.retentionManagerApprovalConfig = {
    routes: {
        list: @json(route('employee_page.approval.retention_requests.list')),
        show: @json(route('employee_page.approval.retention_requests.show', ['id' => '__ID__'])),
        approve: @json(route('employee_page.approval.retention_requests.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.approval.retention_requests.reject', ['id' => '__ID__']))
        ,stopList: @json(route('employee_page.approval.retention_requests.stop_requests.list'))
        ,stopApprove: @json(route('employee_page.approval.retention_requests.stop_requests.approve',['id'=>'__ID__']))
        ,stopReject: @json(route('employee_page.approval.retention_requests.stop_requests.reject',['id'=>'__ID__']))
    },
    permissions: {
        approve: @json(auth()->user()?->can('operations manager retention approvals approve') ?? false),
        reject: @json(auth()->user()?->can('operations manager retention approvals reject') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/approval/retention_requests/retention_requests.js') }}"></script>
@endpush
