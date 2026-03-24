@extends('layouts.app')

@section('title', 'Overtime Claim Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/overtimeclaimrequest.css') }}">
@endpush

@section('content')
<div class="page-section" id="otclaim" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Claim Request</h5>
                <small class="text-muted">Track overtime claims by filing date range.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <input
                    type="text"
                    id="otClaimSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search name..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <ul class="nav nav-tabs" id="otClaimTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link active"
                        id="tab-ot-pending"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-ot-pending"
                        type="button"
                        role="tab"
                    >
                        Overtime Claim Request
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-ot-approved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-ot-approved"
                        type="button"
                        role="tab"
                    >
                        List of Approved
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-ot-disapproved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-ot-disapproved"
                        type="button"
                        role="tab"
                    >
                        List of Dis-Approved
                    </button>
                </li>
            </ul>

            @php $today = date('Y-m-d'); @endphp
            <div class="otclaim-filters">
                <div class="otclaim-filters-row">
                    <div class="filter-item">
                        <label class="form-label mb-1" for="otFrom">Filing Date (From)</label>
                        <input type="date" id="otFrom" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="otTo">Filing Date (To)</label>
                        <input type="date" id="otTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item w-220">
                        <label class="form-label mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="small text-muted otclaim-filter-note">
                            Auto-loads when you change dates.
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-content pt-2">
                <div class="tab-pane fade show active" id="pane-ot-pending" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otTable" id="otPendingTable">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th width="70">No.</th>
                                            <th style="min-width:260px;">Name</th>
                                            <th width="140">Filing Date</th>
                                            <th width="180">Inclusive Date</th>
                                            <th width="140">Inclusive Hrs</th>
                                            <th style="min-width:260px;">Accomplishment</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-ot-approved" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otTable" id="otApprovedTable">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th width="70">No.</th>
                                            <th style="min-width:260px;">Name</th>
                                            <th width="140">Filing Date</th>
                                            <th width="180">Inclusive Date</th>
                                            <th style="min-width:260px;">Accomplishment</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-ot-disapproved" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otTable" id="otDisapprovedTable">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th width="70">No.</th>
                                            <th style="min-width:260px;">Name</th>
                                            <th width="140">Filing Date</th>
                                            <th width="180">Inclusive Date</th>
                                            <th style="min-width:260px;">Purpose</th>
                                            <th width="180">Target</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.dtr_filling.overtime_claim.index')),
        load: @json(route('transaction.dtr_filling.overtime_claim.load')),
        approved: @json(route('transaction.dtr_filling.overtime_claim.approved')),
        disapproved: @json(route('transaction.dtr_filling.overtime_claim.disapproved'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transaction overtime claim') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/dtr_filling/overtime_claim.js') }}"></script>
@endpush