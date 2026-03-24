@extends('layouts.app')

@section('title', 'Loan')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #loanSearch{
    width:280px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #loanTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #loanTable th, #loanTable td,
  #employeeTable th, #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .loan-filter-wrap{
    max-width:100%;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .table-action{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }

  .sched-modal .modal-dialog{
    max-width:980px;
    width:calc(100% - 1rem);
    margin:.5rem auto;
  }

  .sched-modal .modal-content{
    border:0;
    border-radius:18px;
    overflow:hidden;
    box-shadow:0 24px 80px rgba(15,23,42,.18);
  }

  .sched-modal .modal-header{
    border-bottom:1px solid rgba(15,23,42,.08);
    padding:16px 22px;
  }

  .sched-modal .modal-title{
    font-weight:700;
    display:flex;
    align-items:center;
    gap:10px;
  }

  .sched-toolbar{
    padding:18px 20px 12px;
    background:#fff;
  }

  .sched-grid{
    display:grid;
    grid-template-columns:1.2fr .75fr .75fr .9fr;
    gap:12px 14px;
  }

  .sched-field label{
    display:block;
    font-size:.84rem;
    font-weight:600;
    color:#475569;
    margin-bottom:6px;
  }

  .sched-field .form-control,
  .sched-field .form-select{
    height:40px;
  }

  .sched-inline-summary{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:14px;
    margin-top:14px;
  }

  .sched-inline-card{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:14px;
    padding:12px 14px;
  }

  .sched-inline-card .label{
    font-size:.84rem;
    color:#64748b;
    margin-bottom:2px;
  }

  .sched-inline-card .value{
    font-size:1.2rem;
    font-weight:700;
    line-height:1.2;
  }

  .sched-inline-card.primary .value{
    color:#2563eb;
  }

  .sched-inline-card.success .value{
    color:#16a34a;
  }

  .sched-table-wrap{
    padding:0 20px 18px;
    background:#fff;
  }

  .sched-table-card{
    border:1px solid rgba(15,23,42,.08);
    border-radius:16px;
    overflow:hidden;
    background:#fff;
  }

  .sched-table-scroll{
    max-height:420px;
    overflow:auto;
  }

  .sched-table-card table{
    margin-bottom:0;
  }

  .sched-table-card thead th{
    position:sticky;
    top:0;
    z-index:2;
    background:#f8fafc;
  }

  .sched-table-card th,
  .sched-table-card td{
    vertical-align:middle;
    white-space:nowrap;
  }

  .sched-table-card thead th:last-child,
  .sched-table-card tbody td:last-child{
    text-align:center;
  }

  .sched-modal .modal-footer{
    border-top:1px solid rgba(15,23,42,.08);
    padding:14px 20px;
    background:#fff;
  }

  .rem-neg{
    color:#dc2626;
    font-weight:700;
  }

  @media (max-width: 992px){
    .loan-filter-wrap{
      max-width:100%;
    }
  }

  @media (max-width: 991.98px){
    .sched-grid{
      grid-template-columns:1fr 1fr;
    }

    .sched-table-scroll{
      max-height:360px;
    }
  }

  @media (max-width: 767.98px){
    .sched-modal .modal-dialog{
      width:calc(100% - .5rem);
      margin:.25rem auto;
    }

    .sched-modal .modal-header,
    .sched-toolbar,
    .sched-table-wrap,
    .sched-modal .modal-footer{
      padding-left:12px;
      padding-right:12px;
    }

    .sched-table-card{
      border-radius:12px;
    }

    .sched-table-scroll{
      max-height:300px;
    }
  }

  @media (max-width: 575.98px){
    .sched-grid,
    .sched-inline-summary{
      grid-template-columns:1fr;
    }

    #loanSearch,
    #employeeModalSearch{
      width:100%;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="loanpage" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan</h5>
        <small class="text-muted">Loans auto-load when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input
          type="text"
          id="loanSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >

        @can('transother loan add')
        <button class="btn btn-primary btn-sm px-3 fw-semibold" type="button" id="btnAddLoan">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-6 col-md-12 loan-filter-wrap">
            <label class="form-label fw-semibold mb-1">Type of Deduction</label>
            <select id="loanDeduction" class="form-select"></select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Date</label>
            <input type="date" id="loanDateFrom" class="form-control">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <input type="date" id="loanDateTo" class="form-control">
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="loanTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px;">No.</th>
                <th style="min-width:220px;">Name</th>
                <th style="width:140px;">Account #</th>
                <th class="num" style="width:120px;">Amount</th>
                <th class="num" style="width:120px;">No. of Month</th>
                <th style="width:120px;">Start Month</th>
                <th style="width:120px;">End Month</th>
                <th class="num" style="width:120px;">Rem. Months</th>
                <th style="width:140px;" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="loanModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="loanForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="m_id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-cash-coin me-2 text-primary"></i>
            <span id="loanModalTitle">Add Loan</span>
          </h5>
          <small class="text-muted">Fill in the loan information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Deduction</label>
            <select class="form-select" id="m_deduction" name="deduction_id" required></select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Employee Name</label>
            <div class="input-group">
              <input type="hidden" id="m_emp_id" name="emp_id">
              <input
                type="text"
                class="form-control"
                id="m_emp_name"
                placeholder="Select an employee..."
                readonly
              >
              <button
                type="button"
                class="btn btn-outline-primary"
                id="btnPickEmployee"
              >
                <i class="bi bi-search"></i> Pick
              </button>
            </div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Status</label>
            <select class="form-select" id="m_status" name="status" required>
              <option value=""></option>
              <option value="1">New</option>
              <option value="2">Renew</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Account Number</label>
            <input type="text" class="form-control" id="m_account_no" name="account_no" placeholder="Optional">
          </div>

          <div class="col-md-6">
            <label class="form-label">Loan Amount</label>
            <input type="number" step="0.01" min="0" class="form-control" id="m_amount" name="amount" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">No. of Month</label>
            <input type="number" min="1" class="form-control" id="m_no_months" name="no_months" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Rem. Month</label>
            <input type="number" class="form-control" id="m_rem_months" disabled>
          </div>

          <div class="col-md-6">
            <label class="form-label">Date</label>
            <input type="date" class="form-control" id="m_loan_date" name="loan_date" required>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="loanSaveBtn">
          <i class="bi bi-save me-1"></i> Save Loan
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee to assign loan</small>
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
                <th width="200">Designation</th>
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

<div class="modal fade" id="editLoanModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="editLoanForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="e_id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-pencil-square me-2 text-warning"></i>
            Edit Loan
          </h5>
          <small class="text-muted">Update the loan information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Deduction</label>
            <select class="form-select" id="e_deduction" name="deduction_id" required></select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Name</label>
            <input type="text" class="form-control" id="e_emp_name" name="emp_name" disabled>
            <input type="hidden" id="e_emp_id" name="emp_id">
          </div>

          <div class="col-md-6">
            <label class="form-label">Status</label>
            <select class="form-select" id="e_status" name="status" required>
              <option value=""></option>
              <option value="1">New</option>
              <option value="2">Renew</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Account Number</label>
            <input type="text" class="form-control" id="e_account_no" name="account_no" placeholder="Optional">
          </div>

          <div class="col-md-6">
            <label class="form-label">Loan Amount</label>
            <input type="number" step="0.01" min="0" class="form-control" id="e_amount" name="amount" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">No. of Month</label>
            <input type="number" min="1" class="form-control" id="e_no_months" name="no_months" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Rem. Month</label>
            <input type="number" class="form-control" id="e_rem_months" disabled>
          </div>

          <div class="col-md-6">
            <label class="form-label">Date</label>
            <input type="date" class="form-control" id="e_loan_date" name="loan_date" required>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-warning px-4" id="editLoanSaveBtn">
          <i class="bi bi-save me-1"></i> Update Loan
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade sched-modal" id="deductionScheduleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">

      <div class="modal-header">
        <h5 class="modal-title">
          <i class="bi bi-calendar-week text-primary"></i>
          Deduction Schedule
        </h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="sched-toolbar">
        <input type="hidden" id="txtloanid">

        <div class="sched-grid">
          <div class="sched-field">
            <label>Employee</label>
            <input type="text" id="txtschedname" class="form-control" readonly>
          </div>

          <div class="sched-field">
            <label>Loan Amount</label>
            <input type="text" id="txtschedloan" class="form-control text-end" readonly>
          </div>

          <div class="sched-field">
            <label>Deduction Period</label>
            <select id="selloanperiod" class="form-select">
              <option value="3">Every Pay Day</option>
              <option value="1">15th of Month</option>
              <option value="2">30th of Month</option>
            </select>
          </div>

          <div class="sched-field">
            <label>Monthly Amortization</label>
            <input type="number" class="form-control text-end" id="txtdeductotal">
          </div>

          <div class="sched-field">
            <label>No. of Months</label>
            <input type="number" class="form-control" id="txtcalculatedmonths" readonly>
          </div>

          <div class="sched-field">
            <label>Start Month</label>
            <input type="month" class="form-control" id="txtschedsdate">
          </div>

          <div class="sched-field">
            <label>End Month</label>
            <input type="month" class="form-control" id="txtschededate" readonly>
          </div>
        </div>

        <div class="sched-inline-summary">
          <div class="sched-inline-card primary">
            <div class="label">15th Deduction</div>
            <div class="value" id="lbl15thmonth">0.00</div>
          </div>

          <div class="sched-inline-card success">
            <div class="label">30th Deduction</div>
            <div class="value" id="lbl30thmonth">0.00</div>
          </div>
        </div>
      </div>

      <div class="sched-table-wrap">
        <div class="sched-table-card">
          <div class="sched-table-scroll">
            <table class="table table-hover table-bordered mb-0" id="reclistamor">
              <thead class="table-light">
                <tr>
                  <th style="width:70px">No.</th>
                  <th>Month</th>
                  <th class="text-center">15th</th>
                  <th class="text-center">30th</th>
                  <th style="width:140px" class="text-center">
                    @can('transother loan upd')
                    <button class="btn btn-warning btn-sm" type="button" id="btnDeleteAllSchedule">
                      <i class="bi bi-trash"></i> Delete All
                    </button>
                    @else
                    Delete All
                    @endcan
                  </th>
                </tr>
              </thead>

              <tbody>
                <tr>
                  <td colspan="5" class="text-center text-muted">
                    No schedule generated
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Close
        </button>

        @can('transother loan upd')
        <button class="btn btn-primary" type="button" id="btnSaveSchedule">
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
        index: @json(route('transaction.loan.index')),
        load: @json(route('transaction.loan.load')),
        get: @json(route('transaction.loan.get')),
        deductions: @json(route('transaction.loan.deductions')),
        employees: @json(route('transaction.loan.employees')),
        store: @json(route('transaction.loan.store')),
        update: @json(route('transaction.loan.update')),
        delete: @json(route('transaction.loan.delete')),
        scheduleLoad: @json(route('transaction.loan.schedule.load')),
        scheduleSave: @json(route('transaction.loan.schedule.save')),
        scheduleDelete: @json(route('transaction.loan.schedule.delete')),
        scheduleDeleteRow: @json(route('transaction.loan.schedule.delete-row'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transother loan') ?? false),
        create: @json(auth()->user()?->can('transother loan add') ?? false),
        edit: @json(auth()->user()?->can('transother loan upd') ?? false),
        delete: @json(auth()->user()?->can('transother loan del') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/loan.js') }}"></script>
@endpush