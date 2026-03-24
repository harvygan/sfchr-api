@extends('layouts.app')

@section('title', 'Transactions')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #member_obligatory_deduction .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #deductionsSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #member_obligatory_deduction .dataTables_wrapper,
  #member_obligatory_deduction .dataTables_scroll,
  #member_obligatory_deduction .dataTables_scrollBody{
    width:100% !important;
  }

  #member_obligatory_deduction .dataTables_scrollBody{
    overflow:visible !important;
  }

  #deductionsTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #deductionsTable th,
  #deductionsTable td,
  #employeeTable th,
  #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #deductionsTable thead th,
  #employeeTable thead th{
    white-space:nowrap;
  }

  #deductionsTable tbody td:nth-child(2),
  #employeeTable tbody td:nth-child(3){
    white-space:normal;
  }

  .mod-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .mod-filters .form-select,
  .mod-filters .form-control{
    height:38px;
  }

  .mod-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="member_obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Member Obligatory Deduction</h5>
        <small class="text-muted">Select deduction then assign members.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        @can('transother oblideduc upd')
        <button
          type="button"
          class="btn btn-primary"
          id="btnAddMemberObli"
        >
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan

        <input
          type="text"
          id="deductionsSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search member..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="mod-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Deduction</label>
            <select class="form-select" id="deductionsSelect">
              <option value="">Deductions</option>
            </select>
          </div>

          <div class="col-lg-8 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Select deduction first, then click Add New to assign employee.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="deductionsTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Name</th>
              <th width="130" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee to add into the selected deduction</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="employeeFilterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="employeeFilterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="employeeModalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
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
        index: @json(route('transaction.member_obligatory_deduction.index')),
        deductions: @json(route('transaction.member_obligatory_deduction.deductions')),
        load: @json(route('transaction.member_obligatory_deduction.load')),
        employees: @json(route('transaction.member_obligatory_deduction.employees')),
        save: @json(route('transaction.member_obligatory_deduction.save')),
        delete: @json(route('transaction.member_obligatory_deduction.delete'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transother oblideduc') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('transother oblideduc upd') ?? false),
        delete: @json(auth()->user()?->can('transother oblideduc del') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/obligatory_deduction.js') }}"></script>
@endpush