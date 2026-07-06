@extends('layouts.app')

@section('title', 'DTR Monitoring')

@push('styles')
<style>
  #dtrMonitoring .monitoring-filters{ background:#f8fafc; border:1px solid rgba(15,23,42,.08); border-radius:12px; padding:14px; margin-bottom:14px; }
  #dtrMonitoring .monitoring-filters .form-control,
  #dtrMonitoring .monitoring-filters .form-select{ height:38px; }
  #dtrMonitoring .monitoring-filters .form-label{ margin:0 0 4px; font-size:.85rem; font-weight:600; color:#475569; }
  #monitoringSearch{ width:260px; }
  #dtrMonitoring .table-shell{ display:flex; flex-direction:column; min-width:0; width:100%; max-width:100%; overflow:hidden; }
  #dtrMonitoring .table-responsive{ display:flex; flex-direction:column; min-width:0; width:100%; max-width:100%; overflow:hidden; border-radius:10px 10px 0 0; }
  #dtrMonitoring .table-scroll{ position:relative; max-height:70vh; overflow:auto; border:1px solid #e9ecef; border-bottom:0; border-radius:10px 10px 0 0; background:#fff; scrollbar-gutter:stable; -webkit-overflow-scrolling:touch; isolation:isolate; }
  #dtrMonitoring .dataTables_wrapper{ width:max-content; min-width:100%; overflow:visible; }
  #dtrMonitoring .dt-scroll{ display:block; width:max-content; min-width:100%; overflow:visible; }
  #monitoringTable{ table-layout:auto; border-collapse:separate; border-spacing:0; width:max-content !important; min-width:100% !important; margin:0 !important; }
  #monitoringTable th,
  #monitoringTable td{ white-space:nowrap; vertical-align:middle; }
  #monitoringTable thead th{ position:sticky; top:0; z-index:30; background:#f8fafc; background-clip:padding-box; font-size:13px; font-weight:700; padding:.75rem .7rem; line-height:1.2; text-transform:uppercase; box-shadow:inset 0 -1px 0 rgba(15,23,42,.08); }
  #monitoringTable tbody td{ background:#fff; font-size:13px; padding:.65rem .7rem; line-height:1.3; }
  #monitoringTable tbody tr:nth-child(even) td{ background:#fcfcfd; }
  #monitoringTable tbody tr:hover td{ background:#f8fafc; }
  #dtrMonitoring .dt-bottom-host{ width:100%; min-width:0; max-width:100%; background:#fff; border:0; border-radius:0 0 10px 10px; overflow:hidden; }
  #dtrMonitoring .dt-bottom-host:empty{ display:none; }
  #dtrMonitoring .dt-bottom{ display:grid; grid-template-columns:max-content 1fr max-content; align-items:center; column-gap:16px; row-gap:8px; width:100%; min-width:0; max-width:100%; box-sizing:border-box; background:#fff; padding:8px 10px; }
  #dtrMonitoring .dt-footer__length,
  #dtrMonitoring .dt-footer__info,
  #dtrMonitoring .dt-footer__paginate{ min-width:0; }
  #dtrMonitoring .dt-footer__length{ justify-self:start; }
  #dtrMonitoring .dt-footer__label{ display:inline-flex; align-items:center; gap:8px; margin:0; color:#374151; font-size:13px; font-weight:500; white-space:nowrap; }
  #dtrMonitoring .dt-footer__select{ width:70px; min-width:70px; height:38px; padding:0 30px 0 12px; border:1px solid rgba(15,23,42,.14); border-radius:8px; background-color:#fff; box-shadow:none !important; font-size:14px; font-weight:500; line-height:38px; }
  #dtrMonitoring .dt-footer__info{ text-align:center; color:#374151; font-size:14px; font-weight:500; white-space:nowrap; }
  #dtrMonitoring .dt-footer__paginate{ justify-self:end; display:flex; align-items:center; gap:4px; white-space:nowrap; }
  #dtrMonitoring .dt-page-btn{ border:1px solid transparent; background:#fff; color:#475569; border-radius:8px; min-width:34px; height:38px; padding:0 10px; display:inline-flex; align-items:center; justify-content:center; font-size:14px; font-weight:500; line-height:1; cursor:pointer; transition:background .15s ease,border-color .15s ease,color .15s ease,box-shadow .15s ease; }
  #dtrMonitoring .dt-page-btn:hover:not(.is-disabled):not(.is-active){ background:#f8fafc; border-color:rgba(15,23,42,.10); color:#111827; }
  #dtrMonitoring .dt-page-btn.is-active{ background:#fff; border-color:rgba(15,23,42,.14); color:#111827; box-shadow:0 1px 2px rgba(15,23,42,.06); }
  #dtrMonitoring .dt-page-btn.is-disabled{ opacity:.45; cursor:not-allowed; }
  @media (max-width: 767.98px){
    #dtrMonitoring .dt-bottom{ grid-template-columns:1fr; justify-items:stretch; }
    #dtrMonitoring .dt-footer__info{ text-align:left; }
    #dtrMonitoring .dt-footer__paginate{ justify-self:start; flex-wrap:wrap; }
  }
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
<div class="page-section" id="dtrMonitoring" role="tabpanel">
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
            <table class="table table-hover align-middle mb-0" id="monitoringTable">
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
        <div class="dt-bottom-host" data-table-host="monitoringTable"></div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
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
