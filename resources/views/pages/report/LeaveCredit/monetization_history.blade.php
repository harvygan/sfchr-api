@extends('layouts.app')

@section('title', 'Leave Credit Monetization History')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/transaction/leave_credit_monetization_history.css') }}?v={{ filemtime(public_path('css/transaction/leave_credit_monetization_history.css')) }}">
@endpush

@section('content')
<div class="page-section leave-credit-monetization-page" id="leave_credit_monetization_history">
  <div class="card border-0 shadow-sm leave-credit-monetization-page-card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-3">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Monetization History</h5>
        <small class="text-muted">Immutable cutoff evaluations, payroll linkage, and reversal history.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="lcmhSearch" class="form-control form-control-sm table-search" placeholder="Search monetization..." aria-label="Search monetization history">
      </div>
    </div>

    <div class="card-body p-3">
      <div class="leave-credit-monetization-filters">
        <div>
          <label class="form-label" for="lcmhEmployee">Employee ID</label>
          <input class="form-control" id="lcmhEmployee" type="number" min="1">
        </div>
        <div>
          <label class="form-label" for="lcmhYear">Credit year</label>
          <input class="form-control" id="lcmhYear" type="number" min="2000" max="2100">
        </div>
        <div>
          <label class="form-label" for="lcmhBucket">Bucket</label>
          <select class="form-select" id="lcmhBucket">
            <option value="">All</option>
            <option value="vl">VL</option>
            <option value="sl">SL</option>
            <option value="sil">SIL</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="lcmhStatus">Status</label>
          <select class="form-select" id="lcmhStatus">
            <option value="">All</option>
            <option value="active">Active</option>
            <option value="reversal">Reversal</option>
            <option value="void">Void</option>
          </select>
        </div>
      </div>

      <div class="leave-credit-monetization-table-shell">
        <div class="leave-credit-monetization-table-responsive">
          <div class="leave-credit-monetization-table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="lcmhTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th>Employee</th>
                  <th>Cutoff</th>
                  <th>Bucket</th>
                  <th class="text-end">Available</th>
                  <th class="text-end">Units</th>
                  <th class="text-end">Daily salary</th>
                  <th class="text-end">Value</th>
                  <th>Classification</th>
                  <th>Payroll</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="lcmhTable"></div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>window.pageConfig = { canReverse: @json(auth()->user()?->can('adjust leave credits') ?? false), csrfToken: @json(csrf_token()), routes: { list: @json(route('report.LeaveCredit.monetization-history.list')), reverse: @json(route('report.LeaveCredit.monetization-history.reverse', ['event' => '__EVENT__'])) } };</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/LeaveCredit/monetization_history.js') }}?v={{ filemtime(public_path('js/report/LeaveCredit/monetization_history.js')) }}"></script>
@endpush
