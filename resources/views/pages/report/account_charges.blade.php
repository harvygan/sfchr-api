@extends('layouts.app')

@section('title', 'Account Charges Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/account_charges.css') }}">
@endpush

@section('content')
<div class="page-section" id="accountChargesReportPage" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold" id="accountChargesReportTitle">Account Charges Report</h5>
                <small class="text-muted" id="accountChargesReportSubtitle">Review schedules, payroll deductions, balances, and audit history.</small>
            </div>
            <input type="text" class="form-control form-control-sm table-search" id="accountChargesSearch" placeholder="Search employee...">
        </div>
        <div class="card-body p-3">
            <div class="account-charges-report-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="accountChargeDateFrom">Date From</label>
                        <input type="date" class="form-control" id="accountChargeDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="accountChargeDateTo">Date To</label>
                        <input type="date" class="form-control" id="accountChargeDateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="accountChargeSource">Source Type</label>
                        <select class="form-select" id="accountChargeSource">
                            <option value="all">All</option>
                            <option value="cash_advance">Cash Advance</option>
                            <option value="loan">Loan</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="accountChargeStatus">Status</label>
                        <select class="form-select" id="accountChargeStatus">
                            <option value="all">All</option>
                            <option value="approved">Approved</option>
                            <option value="active">Active</option>
                            <option value="ongoing">Ongoing</option>
                            <option value="fully_paid">Fully Paid</option>
                            <option value="rejected">Disapproved</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="account-charges-table-card">
                <div class="account-charges-table-responsive">
                    <div class="account-charges-table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="accountChargesTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>Employee</th>
                                    <th>Source</th>
                                    <th>Deduction</th>
                                    <th>Approved</th>
                                    <th>Paid</th>
                                    <th>Balance</th>
                                    <th>Per Payroll</th>
                                    <th>Start</th>
                                    <th>End</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="account-charges-table-footer">
                    <div class="account-charges-table-footer-length" data-account-table-length="accountChargesTable"></div>
                    <div class="account-charges-table-footer-info" data-account-table-info="accountChargesTable"></div>
                    <div class="account-charges-table-footer-pagination" data-account-table-pagination="accountChargesTable"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="accountChargeDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header account-charges-modal-header">
                <div class="account-charges-modal-title">
                    <div class="account-charges-modal-icon"><i class="fas fa-receipt" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="modal-title">Account Charge Details</h4>
                        <small>Review the payable balance, payroll schedule, and deduction history.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body account-charges-details-body" id="accountChargeDetailsBody"></div>
            <div class="modal-footer account-charges-modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('report.account_charges.list')),
        show: @json(route('report.account_charges.show', ['id' => '__ID__'])),
        showLoan: @json(route('report.account_charges.show_loan', ['id' => '__ID__']))
    }
};
</script>
<script src="{{ asset('js/report/account_charges.js') }}"></script>
@endpush
