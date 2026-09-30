@extends('layouts.app')

@section('title', 'Loan Individual')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/loan/loan-reports.css') }}?v={{ filemtime(public_path('assets/css/report/loan/loan-reports.css')) }}">

<style>
  #liSearch{
    width:280px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #loanHistoryTable{
    width:max-content !important;
    min-width:100% !important;
    margin:0 !important;
  }

  #employeeTable,
  #paymentHistoryTable{
    width:100% !important;
    margin:0 !important;
  }

  #loanHistoryTable th, #loanHistoryTable td,
  #employeeTable th, #employeeTable td,
  #paymentHistoryTable th, #paymentHistoryTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .li-emp-wrap{
    max-width:680px;
  }

  #employeeName{
    height:38px;
  }

  .li-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #loanHistoryTable .btn-payment-history{
    padding:4px 10px;
    font-size:.875rem;
    line-height:1.2;
    white-space:nowrap;
  }

  .payment-head{
    font-size:1.05rem;
    line-height:1.5;
  }

  .payment-head .employee{
    font-weight:600;
    color:#1f2937;
  }

  .payment-head .loan{
    color:#374151;
  }

  #paymentHistoryTable thead th{
    text-align:center;
  }

  #paymentHistoryTable tbody td{
    text-align:right;
  }

  #paymentHistoryTable tbody td:first-child{
    text-align:center;
    font-weight:600;
  }

  @media (max-width: 992px){
    .li-emp-wrap{
      max-width:100%;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section loan-report-page" id="loan_individual" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Individual</h5>
        <small class="text-muted">Search employee then view loan payment history</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="liSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters loan-individual-filters">
        <div class="loan-report-filter li-emp-wrap">
            <label class="form-label fw-semibold mb-1" for="employeeName">Employee Name</label>
            <div class="input-group">
              <input type="hidden" id="employeeId">
              <input type="text"
                     class="form-control"
                     id="employeeName"
                     placeholder="Select an employee..."
                     readonly>

              <button type="button"
                      class="btn btn-outline-primary li-pick-btn"
                      id="btnOpenEmployeeModal"
                      title="Search Employee">
                <i class="bi bi-search"></i> Pick
              </button>
            </div>
        </div>
        <div class="loan-filter-note text-muted small">
          Tip: Pick employee to auto-load loan history.
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 loan-report-table" id="loanHistoryTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Date</th>
                  <th>Loan</th>
                  <th># of Month</th>
                  <th>Start</th>
                  <th>Pay End</th>
                  <th class="text-end">Loan Amount</th>
                  <th class="text-end">Amount Paid</th>
                  <th class="text-end">Balance</th>
                  <th class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="loanHistoryTable"></div>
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
          <small class="text-muted">Select an employee to load loan history</small>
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
            <input type="text"
                   id="employeeModalSearch"
                   class="form-control form-control-sm table-search"
                   placeholder="Search employee...">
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

<div class="modal fade" id="paymentHistoryModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <h5 class="modal-title fw-bold">Payment Record</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="payment-head mb-3">
          <div class="employee" id="paymentEmployeeName">-</div>
          <div class="loan" id="paymentLoanName">-</div>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered align-middle w-100" id="paymentHistoryTable">
            <thead class="table-light">
              <tr>
                <th width="90">Year</th>
                <th width="90">Jan</th>
                <th width="90">Feb</th>
                <th width="90">Mar</th>
                <th width="90">Apr</th>
                <th width="90">May</th>
                <th width="90">Jun</th>
                <th width="90">Jul</th>
                <th width="90">Aug</th>
                <th width="90">Sep</th>
                <th width="90">Oct</th>
                <th width="90">Nov</th>
                <th width="90">Dec</th>
                <th width="110">Total</th>
              </tr>
            </thead>
            <tbody id="paymentHistoryBody">
              <tr>
                <td colspan="14" class="text-center text-muted">No payment history found.</td>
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
            index: @json(route('report.loan.individual.index')),
            employeeList: @json(route('report.employee.list')),
            history: @json(route('report.loan.individual.history')),
            paymentHistory: @json(route('report.loan.individual.paymentHistory')),
            download: @json(route('report.loan.individual.download'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report loan individual')),
            download: @json(auth()->user()?->can('report download loan individual'))
        }
    };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/loan/individual.js') }}"></script>
@endpush
