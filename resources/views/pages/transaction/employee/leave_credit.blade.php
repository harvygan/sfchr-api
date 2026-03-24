@extends('layouts.app')

@section('title', 'Leave Credit')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #leaveSearch { width: 260px; }

  #leave_credit .dataTables_wrapper,
  #leave_credit .dataTables_scroll,
  #leave_credit .dataTables_scrollBody{
    width:100% !important;
  }

  #leave_credit .dataTables_scrollBody{
    overflow:visible !important;
  }

  #leaveTable{
    width:100% !important;
    margin:0 !important;
  }

  #leaveTable th,
  #leaveTable td{
    vertical-align:middle;
  }

  #leaveTable thead th{
    white-space:nowrap;
    font-weight:800;
  }

  #leaveTable tbody td{
    white-space:nowrap;
  }

  .lc-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .lc-filters .form-select,
  .lc-filters .form-control{
    height:38px;
  }

  .lc-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .lc-input{
    height:34px;
    padding:6px 10px;
    text-align:right;
    min-width:120px;
  }

  .lc-select{
    height:34px;
    min-width:140px;
  }

  .lc-apply-btn{
    min-width:38px;
    height:30px;
    padding:0 10px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:8px;
    font-size:.82rem;
    font-weight:700;
    border:none;
    color:#fff;
    box-shadow:none;
  }

  .lc-apply-btn i{
    font-size:.9rem;
  }

  .lc-apply-btn-vl{
    background:#0d6efd;
  }

  .lc-apply-btn-vl:hover{
    background:#0b5ed7;
  }

  .lc-apply-btn-sl{
    background:#198754;
  }

  .lc-apply-btn-sl:hover{
    background:#157347;
  }

  .th-flex{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:8px;
  }

  .lc-status{
    font-size:.82rem;
    color:#64748b;
  }

  .lc-readonly{
    font-weight:700;
    text-align:right;
    display:block;
  }

  #monthlyLeaveModal .modal-content{
    border-radius:14px;
  }

  #monthlyLeaveModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e5e7eb;
  }

  #monthlyLeaveModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e5e7eb;
  }

  #monthlyLeaveModalLabel small{
    display:block;
    font-size:.78rem;
    font-weight:500;
    color:#64748b;
    margin-top:2px;
  }

  #mlSingleInput{
    text-align:right;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit</h5>
        <small class="text-muted">Filter by branch, department, year, and mode. Changes save automatically.</small>
      </div>

      <div class="d-flex align-items-center gap-3 flex-wrap justify-content-end">
        <div class="lc-status" id="autoSaveStatus">Auto-save ready</div>

        <input
          type="text"
          id="leaveSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="lc-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="filterYear">
              @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>
                  {{ $y }}
                </option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Mode</label>
            <select class="form-select" id="filterMode">
              <option value="annually" selected>Annually</option>
              <option value="monthly">Monthly</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="leaveTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="80" class="text-center">No.</th>
              <th>Name</th>
              <th width="140" class="text-center" id="thRemVL">{{ date('Y') - 1 }}<br>Rem. VL</th>
              <th width="140" class="text-center" id="thRemSL">{{ date('Y') - 1 }}<br>Rem. SL</th>

              <th width="170" class="text-center">
                <div class="th-flex">
                  <span>Monthly<br>VL</span>
                  <button class="lc-apply-btn lc-apply-btn-vl" type="button" id="btnMonthlyVL" title="Apply Vacation Leave to all rows">
                    <i class="bi bi-plus-lg"></i>
                  </button>
                </div>
              </th>

              <th width="170" class="text-center">
                <div class="th-flex">
                  <span>Monthly<br>SL</span>
                  <button class="lc-apply-btn lc-apply-btn-sl" type="button" id="btnMonthlySL" title="Apply Sick Leave to all rows">
                    <i class="bi bi-plus-lg"></i>
                  </button>
                </div>
              </th>

              <th width="140" class="text-center">Annually</th>
              <th width="140" class="text-center">Total</th>
              <th width="170" class="text-center">Effectivity</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="monthlyLeaveModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-semibold mb-0" id="monthlyLeaveModalLabel">Monthly Leave</h5>
          <small id="monthlyLeaveModalSubtext">Apply value to all rows</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" id="mlTargetField" value="monthly_vl">

        <div class="row g-3">
          <div class="col-12">
            <label class="form-label fw-semibold" id="mlSingleLabel">Vacation Leave</label>
            <input type="number" step="0.001" min="0" class="form-control" id="mlSingleInput" value="">
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-primary fw-semibold" type="button" id="btnMlOk">
          <i class="bi bi-check2-square"></i> Apply
        </button>
        <button class="btn btn-outline-secondary fw-semibold" type="button" data-bs-dismiss="modal">
          Close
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
        index: @json(route('transaction.employee.leave_credit.index')),
        branches: @json(route('transaction.employee.leave_credit.branches')),
        departments: @json(route('transaction.employee.leave_credit.departments')),
        list: @json(route('transaction.employee.leave_credit.list')),
        save: @json(route('transaction.employee.leave_credit.save'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view leave credit') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update leave credit') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/leave_credit.js') }}"></script>
@endpush