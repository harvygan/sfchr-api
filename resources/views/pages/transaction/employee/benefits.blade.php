@extends('layouts.app')

@section('title', 'Employee Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #benefitsSearch{
    width:260px;
  }

  #employeeBenefits .table-scroll{
    max-height:62vh;
  }

  #benefitsTable{
    width:100% !important;
    margin:0 !important;
  }

  #benefitsTable th,
  #benefitsTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #benefitsTable thead th{
    position:sticky;
    top:0;
    z-index:20;
    background:#f8fafc !important;
    font-weight:700;
    box-shadow:inset 0 -1px 0 #dbe3ee;
  }

  #benefitsTable th.sticky-col-1,
  #benefitsTable td.sticky-col-1{
    position:sticky;
    left:0;
    z-index:25;
    background:#fff;
    min-width:90px;
    max-width:90px;
    box-shadow:1px 0 0 #e5e7eb;
  }

  #benefitsTable th.sticky-col-2,
  #benefitsTable td.sticky-col-2{
    position:sticky;
    left:90px;
    z-index:25;
    background:#fff;
    min-width:280px;
    max-width:280px;
    box-shadow:1px 0 0 #e5e7eb;
  }

  #benefitsTable thead th.sticky-col-1,
  #benefitsTable thead th.sticky-col-2{
    z-index:30;
    background:#f8fafc !important;
  }

  .name-cell{
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
    font-weight:600;
    color:#0f172a;
  }

  .benefit-input{
    min-width:120px;
    height:34px;
    text-align:right;
    border-radius:10px;
    border:1px solid #d7dee8;
    padding:6px 10px;
    background:#fff;
  }

  .benefit-input:focus{
    border-color:#3b82f6;
    box-shadow:0 0 0 .2rem rgba(59,130,246,.12);
  }

  .benefit-input.is-saving{
    background:#fff7ed;
    border-color:#fdba74;
  }

  .benefit-input.is-saved{
    background:#ecfdf5;
    border-color:#86efac;
  }

  .benefit-input.is-error{
    background:#fef2f2;
    border-color:#fca5a5;
  }

  .head-benefit{
    display:flex;
    flex-direction:column;
    gap:2px;
    min-width:130px;
  }

  .head-benefit .title{
    font-weight:700;
    line-height:1.15;
  }

  .head-benefit .meta{
    font-size:.72rem;
    color:#64748b;
    font-weight:600;
  }

  .text-total{
    font-weight:800;
    color:#0f172a;
  }

  .mini-note{
    font-size:.80rem;
    color:#64748b;
  }

  .table-empty{
    padding:30px 16px;
    text-align:center;
    color:#64748b;
    font-weight:600;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employeeBenefits" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Benefits</h5>
        <small class="text-muted">Manage employee benefit amounts per scheduled payroll period.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <input
          type="text"
          id="benefitsSearch"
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
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Schedule Type</label>
            <select class="form-select" id="filterPeriod">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th and 30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <div class="mini-note">
              Changes are saved automatically after you stop typing.
            </div>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div class="mini-note">
          Sticky columns: <b>ID</b> and <b>Name</b>
        </div>
        <div class="mini-note" id="benefitsSummary">Ready.</div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0" id="benefitsTable">
            <thead>
              <tr id="headerRow">
                <th class="sticky-col-1 text-center">ID</th>
                <th class="sticky-col-2">Name</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td colspan="2" class="table-empty">Loading...</td>
              </tr>
            </tbody>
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
        index: @json(route('transaction.employee.benefits.index')),
        branches: @json(route('transaction.employee.benefits.branches')),
        departments: @json(route('transaction.employee.benefits.departments')),
        list: @json(route('transaction.employee.benefits.list')),
        saveCell: @json(route('transaction.employee.benefits.save-cell'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee benefits') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update employee benefits') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/benefits.js') }}"></script>
@endpush