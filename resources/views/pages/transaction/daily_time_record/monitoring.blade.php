@extends('layouts.app')

@section('title', 'DTR Monitoring')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
<style>
  #dtrMonitoring .monitoring-filters{ background:#f8fafc; border:1px solid rgba(15,23,42,.08); border-radius:12px; padding:14px; margin-bottom:14px; }
  #dtrMonitoring .monitoring-filters .form-control,
  #dtrMonitoring .monitoring-filters .form-select{ height:38px; }
  #dtrMonitoring .monitoring-filters .form-label{ margin:0 0 4px; font-size:.85rem; font-weight:600; color:#475569; }
  #monitoringSearch{ width:260px; }
  .monitoring-status{ display:inline-flex; align-items:center; justify-content:center; min-width:86px; border-radius:999px; padding:4px 10px; font-size:.78rem; font-weight:700; }
  .monitoring-status.pending{ background:#fff7ed; color:#c2410c; }
  .monitoring-status.approved{ background:#ecfdf5; color:#047857; }
  .monitoring-status.disapproved{ background:#fef2f2; color:#b91c1c; }
  .monitoring-action{ width:32px; height:30px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:7px; }
  .monitoring-tabs{ border-bottom:2px solid #e9ecef; margin-bottom:14px; }
  .monitoring-tabs .nav-link{ border:0; color:#64748b; font-weight:600; padding:8px 18px; border-radius:0; margin-bottom:-2px; border-bottom:2px solid transparent; }
  .monitoring-tabs .nav-link:hover{ border-bottom-color:#cbd5e1; }
  .monitoring-tabs .nav-link.active{ color:#0d6efd; border-bottom-color:#0d6efd; background:transparent; }
</style>
@endpush

@section('content')
<div class="page-section transaction-dtr-pagination-page" id="dtrMonitoring" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Monitoring</h5>
        <small class="text-muted">Review missing clock-in/out records and approved overtime coverage.</small>
      </div>
      <input type="text" id="monitoringSearch" class="form-control form-control-sm table-search" placeholder="Search...">
    </div>

    <div class="card-body p-3">
      <ul class="nav monitoring-tabs" id="monitoringTab" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active" data-status="pending" type="button" role="tab">Pending</button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" data-status="approved" type="button" role="tab">Approved</button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" data-status="all" type="button" role="tab">All</button>
        </li>
      </ul>

      <div class="monitoring-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label">Branch</label>
            <select class="form-select" id="monitoringBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Department</label>
            <select class="form-select" id="monitoringDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6 d-flex align-items-end">
            <button type="button" class="btn btn-primary w-100" id="btnLoadMonitoring">
              <i class="bi bi-arrow-clockwise me-1"></i> Load
            </button>
          </div>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 dtr-data-table" id="monitoringTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Date</th>
                  <th>DTR ID</th>
                  <th>Employee</th>
                  <th>Issue</th>
                  <th>AM In</th>
                  <th>AM Out</th>
                  <th>PM In</th>
                  <th>PM Out</th>
                  <th>Last Raw</th>
                  <th>Approved OT</th>
                  <th>Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="monitoringTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.dtrMonitoringConfig = {
  csrfToken: @json(csrf_token()),
  routes: {
    load: @json(route('transaction.daily_time_record.monitoring.load')),
    decide: @json(route('transaction.daily_time_record.monitoring.decide'))
  },
  permissions: {
    view: @json(auth()->user()?->can('transdtr monitoring view') ?? false),
    decide: @json(auth()->user()?->can('transdtr monitoring decide') ?? false)
  }
};
</script>
<script src="{{ asset('js/transaction/daily_time_record/monitoring.js') }}?v={{ filemtime(public_path('js/transaction/daily_time_record/monitoring.js')) }}"></script>
@endpush
