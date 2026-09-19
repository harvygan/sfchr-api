@extends('layouts.app')

@section('title', 'Retention Withdrawal Requests')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/transaction/retention_withdrawals.css') }}?v={{ filemtime(public_path('css/transaction/retention_withdrawals.css')) }}">
@endpush

@section('content')
<div class="page-section retention-withdrawal-page" id="retentionWithdrawalsPage">
    <div class="card border-0 shadow-sm retention-withdrawal-page-card">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Withdrawal Requests</h5>
                <small class="text-muted">Verify, process, release, and print employee retention withdrawal requests.</small>
            </div>
            <div class="retention-withdrawal-header-tools">
                <input type="text" class="form-control form-control-sm" id="retentionEmployeeSearch" placeholder="Search employee..." aria-label="Search employee">
                @can('retention withdrawal print settings manage')
                <button class="btn btn-outline-primary btn-sm" id="btnRetentionWithdrawalPrintSettings"><i class="bi bi-printer"></i> Print Settings</button>
                @endcan
                <a href="{{ route('transaction.retention_requests.index') }}" class="btn btn-primary btn-sm">
                    <i class="bi bi-file-earmark-text"></i> Retention Requests
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="retention-withdrawal-summary">
                <div class="retention-withdrawal-stat"><small>Pending Requests</small><strong id="retentionPendingCount">0</strong></div>
                <div class="retention-withdrawal-stat"><small>Approved Requests</small><strong id="retentionApprovedCount">0</strong></div>
                <div class="retention-withdrawal-stat"><small>Released Claims</small><strong id="retentionReleasedCount">0</strong></div>
                <div class="retention-withdrawal-stat"><small>Total Withdrawn</small><strong id="retentionWithdrawnTotal">0.00</strong></div>
            </div>

            <div class="retention-withdrawal-filter-panel" aria-label="Retention withdrawal filters">
                <div class="retention-withdrawal-filter-field">
                    <label class="form-label fw-semibold mb-1">Date From</label>
                    <input type="date" class="form-control" id="retentionDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                </div>
                <div class="retention-withdrawal-filter-field">
                    <label class="form-label fw-semibold mb-1">Date To</label>
                    <input type="date" class="form-control" id="retentionDateTo" value="{{ now()->format('Y-m-d') }}">
                </div>
                <div class="retention-withdrawal-filter-field">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select class="form-select retention-withdrawal-filter-select2" id="retentionStatus">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Disapproved</option>
                        <option value="released">Released</option>
                    </select>
                </div>
            </div>

            <div class="retention-withdrawal-table-shell">
                <table class="table table-hover align-middle mb-0 w-100" id="retentionWithdrawalsTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Employee</th>
                            <th class="text-end">Requested Amount</th>
                            <th class="text-end">Current Balance</th>
                            <th>Request Date</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
                <div class="dt-bottom-host" data-table-host="retentionWithdrawalsTable"></div>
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
            <div class="modal-footer" id="retentionDetailsFooter">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionRejectForm">
            @csrf
            <input type="hidden" id="rejectRequestId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Disapprove Retention Withdrawal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold">Disapproval Reason</label>
                <textarea class="form-control" name="rejection_reason" rows="4" required></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger">Disapprove Request</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

@can('retention withdrawal print settings manage')
    @include('pages.partials.retention_withdrawal.print_settings_modal')
@endcan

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
        print: @json(route('transaction.retention_withdrawals.print', ['id' => '__ID__'])),
        printSettings: @json(route('transaction.retention_withdrawals.print_settings')),
        savePrintSettings: @json(route('transaction.retention_withdrawals.print_settings.save'))
    },
    permissions: {
        print: @json(auth()->user()?->can('retention withdrawal print') ?? false),
        managePrintSettings: @json(auth()->user()?->can('retention withdrawal print settings manage') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}"></script>
<script src="{{ asset('js/transaction/retention_withdrawals.js') }}"></script>
<script src="{{ asset('js/transaction/retention_withdrawal_print.js') }}"></script>
@endpush
