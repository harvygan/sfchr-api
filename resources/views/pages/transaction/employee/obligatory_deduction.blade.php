@extends('layouts.app')

@section('title', 'Obligatory Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #odSearch{
    width:260px;
  }

  #obligatory_deduction .card-header .btn,
  #obligatory_deduction .modal-footer .btn,
  #obligatory_deduction .modal-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #obligTable,
  #additionalTable{
    width:100% !important;
    margin:0 !important;
  }

  #obligTable th, #obligTable td,
  #additionalTable th, #additionalTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #obligatory_deduction .dataTables_wrapper,
  #obligatory_deduction .dataTables_scroll,
  #obligatory_deduction .dataTables_scrollBody{
    width:100% !important;
  }

  #obligatory_deduction .dataTables_scrollBody{
    overflow:visible !important;
  }

  .od-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .od-filters .form-select,
  .od-filters .form-control{
    height:38px;
  }

  .od-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .od-input{
    height:34px;
    min-width:140px;
    text-align:right;
    padding:6px 10px;
  }

  .od-modal-note{
    font-size:.83rem;
    color:#64748b;
  }

  .od-status{
    font-size:.82rem;
    color:#64748b;
  }

  .od-money{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Obligatory Deduction</h5>
        <small class="text-muted">Legacy PS behavior: BS + dynamic deduction columns. Additional entries are editable.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <div class="od-status" id="odStatus">Ready</div>

        <input
          type="text"
          id="odSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >

        @can('update obligatory deduction')
        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnAdditional" type="button">
          <i class="bi bi-plus-circle"></i> Additional
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="od-filters">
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

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select class="form-select" id="filterPeriod">
              <option value="15" selected>15th of the Month</option>
              <option value="30">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Auto-load on filter change
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="obligTable">
          <thead class="table-light text-uppercase small">
            <tr id="obligHeadRow">
              <th width="80" class="text-center">No.</th>
              <th>Name</th>
              <th width="160" class="text-center">BS</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="additionalModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Additional Deduction</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-8 col-md-12"></div>

          <div class="col-lg-4 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="additionalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
              style="width:260px;"
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="additionalTable">
            <thead class="table-light text-uppercase small">
              <tr id="additionalHeadRow">
                <th width="80" class="text-center">No.</th>
                <th>Name</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer">
        @can('update obligatory deduction')
        <button class="btn btn-warning fw-semibold" type="button" id="btnAdditionalSave">
          <i class="bi bi-save"></i> Save
        </button>
        @endcan
        <button class="btn btn-danger fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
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
        index: @json(route('transaction.employee.obligatory_deduction.index')),
        branches: @json(route('transaction.employee.obligatory_deduction.branches')),
        departments: @json(route('transaction.employee.obligatory_deduction.departments')),
        list: @json(route('transaction.employee.obligatory_deduction.list')),
        update: @json(route('transaction.employee.obligatory_deduction.update')),
        additionalList: @json(route('transaction.employee.obligatory_deduction.additional.list')),
        additionalSave: @json(route('transaction.employee.obligatory_deduction.additional.save'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view obligatory deduction') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update obligatory deduction') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/obligatory_deduction.js') }}"></script>
@endpush