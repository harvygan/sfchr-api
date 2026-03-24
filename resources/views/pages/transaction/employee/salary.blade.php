@extends('layouts.app')

@section('title', 'Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #salary_setup .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #salarySearch{
    width:260px;
  }

  #salaryTable{
    width:100% !important;
    margin:0 !important;
  }

  #salaryTable th,
  #salaryTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .salary-select{
    min-width:180px;
    height:34px;
  }

  .salary-check{
    width:18px;
    height:18px;
  }

  .salary-num{
    text-align:right;
    font-variant-numeric: tabular-nums;
  }

  .salary-status{
    font-size:.82rem;
    color:#64748b;
  }

  #salaryTable .select2-container{
    min-width:180px !important;
  }

  #salaryTable .select2-container .select2-selection--single{
    height:34px !important;
    min-height:34px !important;
    border-radius:8px !important;
    display:flex !important;
    align-items:center !important;
    border:1px solid #ced4da !important;
  }

  #salaryTable .select2-container .select2-selection__rendered{
    line-height:32px !important;
    padding-left:10px !important;
    padding-right:28px !important;
  }

  #salaryTable .select2-container .select2-selection__arrow{
    height:32px !important;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="salary_setup" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Salary Setup</h5>
        <small class="text-muted">Manage employee salary grades and computed salary breakdown.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <div class="salary-status" id="salaryAutoSaveStatus">Auto-save ready</div>

        <input
          type="text"
          id="salarySearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value=""> All Branch </option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value=""> All Department </option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="salaryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70" class="text-center">No.</th>
                <th>Name</th>
                <th width="220">Salary</th>
                <th width="120" class="text-center">On Hold</th>
                <th width="140" class="text-center">Probationary</th>
                <th width="140" class="text-end">Month</th>
                <th width="140" class="text-end">Half Month</th>
                <th width="120" class="text-end">Day</th>
                <th width="120" class="text-end">Hour</th>
                <th width="100" class="text-end">Min</th>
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
        index: @json(route('transaction.employee.salary.index')),
        branches: @json(route('transaction.employee.salary.branches')),
        departments: @json(route('transaction.employee.salary.departments')),
        list: @json(route('transaction.employee.salary.list')),
        save: @json(route('transaction.employee.salary.save'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee salary') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('edit employee salary') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/salary.js') }}"></script>
@endpush