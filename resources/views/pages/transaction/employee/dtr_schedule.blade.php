@extends('layouts.app')

@section('title', 'DTR Schedule')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #dtrSearch{
    width:260px;
  }

  #dtr_schedule .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #dtr_schedule .dataTables_wrapper,
  #dtr_schedule .dataTables_scroll,
  #dtr_schedule .dataTables_scrollBody{
    width:100% !important;
  }

  #dtr_schedule .dataTables_scrollBody{
    overflow:visible !important;
  }

  #dtrTable{
    width:100% !important;
    margin:0 !important;
  }

  #dtrTable th,
  #dtrTable td{
    vertical-align:middle;
  }

  #dtrTable thead th{
    white-space:nowrap;
  }

  #dtrTable tbody td{
    white-space:nowrap;
  }

  #dtrTable tbody td:nth-child(4),
  #dtrTable tbody td:nth-child(5),
  #dtrTable tbody td:nth-child(6),
  #dtrTable tbody td:nth-child(7){
    white-space:normal;
  }

  .dtr-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .dtr-filters .form-select,
  .dtr-filters .form-control{
    height:38px;
  }

  .dtr-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .btn-dtr{
    height:34px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    border-radius:10px;
    font-weight:600;
    background:#16a34a !important;
    border:1px solid #16a34a !important;
    color:#fff !important;
    white-space:nowrap;
  }

  .btn-dtr:hover{
    background:#15803d !important;
    border-color:#15803d !important;
    color:#fff !important;
  }

  #schedModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #schedModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9eef5;
  }

  #schedModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9eef5;
  }

  #schedModal .sched-table th,
  #schedModal .sched-table td{
    vertical-align:middle;
    white-space:nowrap;
  }

  #schedModal .sched-table thead th{
    background:#f8fafc;
    text-align:center;
    font-weight:700;
  }

  #schedModal .sched-input{
    height:38px;
    text-align:center;
    border-radius:8px;
    min-width:120px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="dtr_schedule" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Schedule</h5>
        <small class="text-muted">Manage employee DTR schedule records.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="dtrSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="dtr-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-6 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Change branch or department to auto-load employee schedule records.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="dtrTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="110">DTR ID</th>
              <th width="110">Code</th>
              <th>Name</th>
              <th>Designation</th>
              <th>Department</th>
              <th>Branch</th>
              <th width="150" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="schedModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content border-0 shadow">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Regular DTR Schedule</h5>
          <small class="text-muted" id="schedModalSubtitle">Weekly employee schedule</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-4">
        <input type="hidden" id="schedEmployeeId">
        <input type="hidden" id="schedDtrId">

        <div class="table-responsive">
          <table class="table table-bordered sched-table mb-0">
            <thead>
              <tr>
                <th rowspan="2" style="width:180px;">Day</th>
                <th colspan="2">AM</th>
                <th colspan="2">PM</th>
              </tr>
              <tr>
                <th style="width:160px;">IN</th>
                <th style="width:160px;">OUT</th>
                <th style="width:160px;">IN</th>
                <th style="width:160px;">OUT</th>
              </tr>
            </thead>
            <tbody id="schedBody"></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Close
        </button>

        @can('update dtr schedule')
        <button type="button" class="btn btn-primary" id="btnSaveSchedule">
          <i class="bi bi-save"></i> Save Schedule
        </button>
        @endcan
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.employee.dtr-schedule.index')),
        list: @json(route('transaction.employee.dtr-schedule.list')),
        getSchedule: @json(route('transaction.employee.dtr-schedule.get-schedule')),
        updateSchedule: @json(route('transaction.employee.dtr-schedule.update-schedule')),
        saveSchedule: @json(route('transaction.employee.dtr-schedule.save-schedule')),
        loadBranch: @json(route('setup.branch.load-branch')),
        loadDepartment: @json(route('setup.department.load-department'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view dtr schedule') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update dtr schedule') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/dtr_schedule.js') }}"></script>
@endpush