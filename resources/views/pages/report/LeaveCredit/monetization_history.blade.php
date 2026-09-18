@extends('layouts.app')

@section('title', 'Leave Credit Monetization History')

@section('content')
<div class="page-section" id="leave_credit_monetization_history">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Monetization History</h5>
        <small class="text-muted">Immutable cutoff evaluations, payroll linkage, and reversal history.</small>
      </div>
      <button class="btn btn-success btn-sm" id="lcmhRefresh" type="button"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
    </div>
    <div class="card-body">
      <div class="row g-2 mb-3 align-items-end">
        <div class="col-md-3"><label class="form-label">Employee ID</label><input class="form-control" id="lcmhEmployee" type="number" min="1"></div>
        <div class="col-md-2"><label class="form-label">Credit year</label><input class="form-control" id="lcmhYear" type="number" min="2000" max="2100"></div>
        <div class="col-md-2"><label class="form-label">Bucket</label><select class="form-select" id="lcmhBucket"><option value="">All</option><option value="vl">VL</option><option value="sl">SL</option><option value="sil">SIL</option></select></div>
        <div class="col-md-2"><label class="form-label">Status</label><select class="form-select" id="lcmhStatus"><option value="">All</option><option value="active">Active</option><option value="reversal">Reversal</option><option value="void">Void</option></select></div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="lcmhTable">
          <thead class="table-light"><tr><th>Employee</th><th>Cutoff</th><th>Bucket</th><th>Available</th><th>Units</th><th>Daily salary</th><th>Value</th><th>Classification</th><th>Payroll</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>window.pageConfig = { canReverse: @json(auth()->user()?->can('adjust leave credits') ?? false), csrfToken: @json(csrf_token()), routes: { list: @json(route('report.LeaveCredit.monetization-history.list')), reverse: @json(route('report.LeaveCredit.monetization-history.reverse', ['event' => '__EVENT__'])) } };</script>
<script src="{{ asset('js/report/LeaveCredit/monetization_history.js') }}"></script>
@endpush
