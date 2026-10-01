@extends('layouts.app')

@section('title', 'Adjustment Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">

<style>
  #adSearch{
    width:280px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #adjustment_deduction .table-scroll{
    height:55vh;
  }

  #deductionTable th,
  #deductionTable td,
  #employeeTable th,
  #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #deductionTable th,
  #deductionTable td{
    font-size:.9rem;
  }

  .num{
    text-align:right;
    font-variant-numeric: tabular-nums;
  }

  .action-btn{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }

  .period-badge{
    display:inline-flex;
    align-items:center;
    padding:6px 10px;
    border-radius:999px;
    font-size:.78rem;
    font-weight:600;
    background:#eff6ff;
    color:#1d4ed8;
    border:1px solid #bfdbfe;
  }

  #addDeductionModal #adAmount,
  #editDeductionModal #edAmount{
    text-align:right;
  }

  #addDeductionModal .modal-dialog,
  #editDeductionModal .modal-dialog{
    width:calc(100% - 2rem);
    max-width:1000px;
  }

  #addDeductionModal .modal-content,
  #editDeductionModal .modal-content{
    max-height:calc(100dvh - 1.5rem);
    overflow:hidden;
    border:0;
    border-radius:1rem;
    box-shadow:0 1rem 3rem rgba(15,23,42,.2);
  }

  #addDeductionModal .modal-header,
  #editDeductionModal .modal-header,
  #addDeductionModal .modal-footer,
  #editDeductionModal .modal-footer{
    flex:0 0 auto;
    background:#fff;
  }

  #addDeductionModal .modal-header,
  #editDeductionModal .modal-header{
    gap:.85rem;
    padding:1rem 1.25rem;
    border-bottom:1px solid #e7edf4;
  }

  .adjustment-deduction-modal-icon{
    width:42px;
    height:42px;
    flex:0 0 auto;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:12px;
    color:#0d6efd;
    background:#edf4ff;
    font-size:1.05rem;
  }

  #addDeductionModal .modal-body,
  #editDeductionModal .modal-body{
    min-height:0;
    overflow-y:auto;
    overscroll-behavior:contain;
    padding:1rem 1.25rem !important;
    background:#f4f7fb;
  }

  .adjustment-deduction-panel{
    height:100%;
    overflow:hidden;
    border:1px solid #e4eaf1;
    border-radius:.8rem;
    background:#fff;
  }

  .adjustment-deduction-panel-heading{
    display:flex;
    align-items:flex-start;
    gap:.6rem;
    padding:.75rem .9rem;
    border-bottom:1px solid #e7edf4;
    background:#f8fafc;
  }

  .adjustment-deduction-panel-heading i{
    margin-top:.15rem;
    color:#0d6efd;
  }

  .adjustment-deduction-panel-heading h6{
    margin:0;
    color:#26364b;
    font-size:.92rem;
    font-weight:650;
  }

  .adjustment-deduction-panel-heading p{
    margin:.15rem 0 0;
    color:#718096;
    font-size:.78rem;
  }

  .adjustment-deduction-panel-body{ padding:.85rem .9rem; }

  #addDeductionModal .form-label,
  #editDeductionModal .form-label{
    margin-bottom:.35rem;
    color:#344256;
    font-size:.86rem;
    font-weight:600;
  }

  #addDeductionModal .form-control,
  #editDeductionModal .form-control,
  #addDeductionModal .form-select,
  #editDeductionModal .form-select{
    min-height:38px;
    border-color:#dce3eb;
    border-radius:.5rem;
    font-size:.9rem;
  }

  #addDeductionModal .select2-container,
  #editDeductionModal .select2-container{ width:100% !important; }

  #addDeductionModal .select2-container--default .select2-selection--single,
  #editDeductionModal .select2-container--default .select2-selection--single{
    height:38px;
    border-color:#dce3eb;
    border-radius:.5rem;
  }

  #addDeductionModal .select2-container--default .select2-selection--single .select2-selection__rendered,
  #editDeductionModal .select2-container--default .select2-selection--single .select2-selection__rendered{ line-height:36px; }

  #addDeductionModal .select2-container--default .select2-selection--single .select2-selection__arrow,
  #editDeductionModal .select2-container--default .select2-selection--single .select2-selection__arrow{ height:36px; }

  #addDeductionModal .modal-footer,
  #editDeductionModal .modal-footer{
    gap:.5rem;
    padding:.75rem 1.25rem;
    border-top:1px solid #e7edf4;
  }

  #addDeductionModal .modal-footer .btn,
  #editDeductionModal .modal-footer .btn{ min-height:38px; }

  @media (max-width: 767.98px){
    #addDeductionModal .modal-dialog,
    #editDeductionModal .modal-dialog{
      width:calc(100% - 1rem);
      margin:.5rem auto;
    }

    #addDeductionModal .modal-content,
    #editDeductionModal .modal-content{
      max-height:calc(100dvh - 1rem);
    }

    #addDeductionModal .modal-header,
    #editDeductionModal .modal-header,
    #addDeductionModal .modal-body,
    #editDeductionModal .modal-body{
      padding-right:1rem !important;
      padding-left:1rem !important;
    }

    #addDeductionModal .modal-footer,
    #editDeductionModal .modal-footer{
      padding-right:1rem;
      padding-left:1rem;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section transaction-employee-pagination-page" id="adjustment_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Adjustment Deduction</h5>
        <small class="text-muted">Manage and review employee deduction adjustments by payroll period.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        @can('create adjustment deduction')
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddNew">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan

        <input type="text"
               id="adSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              <option value="">All Month</option>
              @foreach(range(1,12) as $m)
                <option value="{{ $m }}">
                  {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="filterYear">
              <option value="">All Year</option>
              @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                <option value="{{ $y }}">{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Type</label>
            <select class="form-select" id="filterPayrollType">
              <option value="regular">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select class="form-select" id="filterPeriod">
              <option value="">All Period</option>
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-12">
            <div class="text-muted small">
              Records auto-load when you change the filters. Existing adjustment records remain under their original regular period.
            </div>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="deductionTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px;">No.</th>
                <th>Employee Name</th>
                <th class="text-end" style="width:140px;">Amount</th>
                <th style="width:220px;">Deduction Type</th>
                <th style="width:140px;">Month</th>
                <th style="width:110px;">Year</th>
                <th style="width:170px;">Period</th>
                <th style="width:120px;" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
      <div class="dt-bottom-host" data-table-host="deductionTable" data-page-window="adjacent"></div>

    </div>
  </div>
</div>

<div class="modal fade" id="addDeductionModal" tabindex="-1" aria-labelledby="addDeductionModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <span class="adjustment-deduction-modal-icon" aria-hidden="true"><i class="fas fa-file-invoice-dollar"></i></span>
        <div class="flex-grow-1">
          <h5 class="modal-title fw-semibold mb-0" id="addDeductionModalLabel">Add Record</h5>
          <small class="text-muted">Create a deduction adjustment for an employee and payroll period</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <form id="addDeductionForm">
          @csrf
          <input type="hidden" id="adEmployeeId" name="emid">

          <div class="row g-3">
            <div class="col-lg-5">
              <section class="adjustment-deduction-panel">
                <div class="adjustment-deduction-panel-heading">
                  <i class="fas fa-file-invoice-dollar" aria-hidden="true"></i>
                  <div>
                    <h6>Deduction assignment</h6>
                    <p>Select the deduction and employee.</p>
                  </div>
                </div>
                <div class="adjustment-deduction-panel-body">
                  <div class="mb-3">
                    <label for="adDeduction" class="form-label">Deduction</label>
                    <select class="form-select" id="adDeduction" name="deducid">
                      <option value="">Select deduction</option>
                      @foreach($deductions as $deduction)
                        <option value="{{ $deduction->id }}">{{ $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Deduction '.$deduction->id }}</option>
                      @endforeach
                    </select>
                  </div>

                  <div>
                    <label for="adEmployeeName" class="form-label">Employee</label>
                    <div class="input-group">
                      <input type="text" class="form-control" id="adEmployeeName" placeholder="Select employee..." readonly>
                      <button type="button" class="btn btn-outline-primary" id="btnPickAddEmployee" title="Search employee" aria-label="Search employee">
                        <i class="fas fa-search" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">Pick</span>
                      </button>
                    </div>
                  </div>
                </div>
              </section>
            </div>

            <div class="col-lg-7">
              <section class="adjustment-deduction-panel">
                <div class="adjustment-deduction-panel-heading">
                  <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                  <div>
                    <h6>Payroll allocation</h6>
                    <p>Set the amount and the payroll period it belongs to.</p>
                  </div>
                </div>
                <div class="adjustment-deduction-panel-body">
                  <div class="row g-3">
                    <div class="col-sm-6">
                      <label for="adAmount" class="form-label">Amount</label>
                      <input type="text" class="form-control" id="adAmount" name="amt" placeholder="0.00" autocomplete="off">
                    </div>
                    <div class="col-sm-6">
                      <label for="adMonth" class="form-label">Month</label>
                      <select class="form-select" id="adMonth" name="mnth">
                        <option value="">Month</option>
                        @for($m = 1; $m <= 12; $m++)
                          <option value="{{ $m }}">{{ DateTime::createFromFormat('!m', $m)->format('F') }}</option>
                        @endfor
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <label for="adYear" class="form-label">Year</label>
                      <select class="form-select" id="adYear" name="yr">
                        <option value="">Year</option>
                        @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                          <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <label for="adScheduleType" class="form-label">Payroll Type</label>
                      <select class="form-select" id="adScheduleType" name="schedule_type">
                        <option value="regular">Regular Cut-Off</option>
                        <option value="weekly">Weekly</option>
                      </select>
                    </div>
                    <div class="col-12">
                      <label for="adPeriod" class="form-label">Period</label>
                      <select class="form-select" id="adPeriod" name="period">
                        <option value="">Select period</option>
                        <option value="1">15th of the Month</option>
                        <option value="2">30th of the Month</option>
                        <option value="3">15th &amp; 30th of the Month</option>
                      </select>
                    </div>
                  </div>
                </div>
              </section>
            </div>
          </div>
        </form>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          <i class="fas fa-times me-1" aria-hidden="true"></i> Cancel
        </button>
        <button type="button" class="btn btn-primary px-4" id="btnSaveDeduction">
          <i class="fas fa-save me-1" aria-hidden="true"></i> Save
        </button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="editDeductionModal" tabindex="-1" aria-labelledby="editDeductionModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <span class="adjustment-deduction-modal-icon" aria-hidden="true"><i class="fas fa-file-invoice-dollar"></i></span>
        <div class="flex-grow-1">
          <h5 class="modal-title fw-semibold mb-0" id="editDeductionModalLabel">Edit Record</h5>
          <small class="text-muted">Update the deduction adjustment and payroll period</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <form id="editDeductionForm">
          @csrf
          <input type="hidden" id="edId" name="id">
          <input type="hidden" id="edEmployeeId" name="emid">

          <div class="row g-3">
            <div class="col-lg-5">
              <section class="adjustment-deduction-panel">
                <div class="adjustment-deduction-panel-heading">
                  <i class="fas fa-file-invoice-dollar" aria-hidden="true"></i>
                  <div>
                    <h6>Deduction assignment</h6>
                    <p>Select the deduction and employee.</p>
                  </div>
                </div>
                <div class="adjustment-deduction-panel-body">
                  <div class="mb-3">
                    <label for="edDeduction" class="form-label">Deduction</label>
                    <select class="form-select" id="edDeduction" name="deducid">
                      <option value="">Select deduction</option>
                      @foreach($deductions as $deduction)
                        <option value="{{ $deduction->id }}">{{ $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Deduction '.$deduction->id }}</option>
                      @endforeach
                    </select>
                  </div>

                  <div>
                    <label for="edEmployeeName" class="form-label">Employee</label>
                    <div class="input-group">
                      <input type="text" class="form-control" id="edEmployeeName" placeholder="Select employee..." readonly>
                      <button type="button" class="btn btn-outline-primary" id="btnPickEditEmployee" title="Search employee" aria-label="Search employee">
                        <i class="fas fa-search" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">Pick</span>
                      </button>
                    </div>
                  </div>
                </div>
              </section>
            </div>

            <div class="col-lg-7">
              <section class="adjustment-deduction-panel">
                <div class="adjustment-deduction-panel-heading">
                  <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                  <div>
                    <h6>Payroll allocation</h6>
                    <p>Set the amount and the payroll period it belongs to.</p>
                  </div>
                </div>
                <div class="adjustment-deduction-panel-body">
                  <div class="row g-3">
                    <div class="col-sm-6">
                      <label for="edAmount" class="form-label">Amount</label>
                      <input type="text" class="form-control" id="edAmount" name="amt" placeholder="0.00" autocomplete="off">
                    </div>
                    <div class="col-sm-6">
                      <label for="edMonth" class="form-label">Month</label>
                      <select class="form-select" id="edMonth" name="mnth">
                        <option value="">Month</option>
                        @for($m = 1; $m <= 12; $m++)
                          <option value="{{ $m }}">{{ DateTime::createFromFormat('!m', $m)->format('F') }}</option>
                        @endfor
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <label for="edYear" class="form-label">Year</label>
                      <select class="form-select" id="edYear" name="yr">
                        <option value="">Year</option>
                        @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                          <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <label for="edScheduleType" class="form-label">Payroll Type</label>
                      <select class="form-select" id="edScheduleType" name="schedule_type">
                        <option value="regular">Regular Cut-Off</option>
                        <option value="weekly">Weekly</option>
                      </select>
                    </div>
                    <div class="col-12">
                      <label for="edPeriod" class="form-label">Period</label>
                      <select class="form-select" id="edPeriod" name="period">
                        <option value="">Select period</option>
                        <option value="1">15th of the Month</option>
                        <option value="2">30th of the Month</option>
                        <option value="3">15th &amp; 30th of the Month</option>
                      </select>
                    </div>
                  </div>
                </div>
              </section>
            </div>
          </div>
        </form>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          <i class="fas fa-times me-1" aria-hidden="true"></i> Cancel
        </button>
        <button type="button" class="btn btn-primary px-4" id="btnUpdateDeduction">
          <i class="fas fa-save me-1" aria-hidden="true"></i> Update
        </button>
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
          <small class="text-muted">Select an employee</small>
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
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.employee.adjustment_deductions.index')),
        list: @json(route('transaction.employee.adjustment_deductions.list')),
        employeeList: @json(route('transaction.employee.adjustment_deductions.employee-list')),
        showBase: @json(url('transaction/employee/adjustment_deductions')),
        store: @json(route('transaction.employee.adjustment_deductions.store')),
        updateBase: @json(url('transaction/employee/adjustment_deductions/update')),
        destroyBase: @json(url('transaction/employee/adjustment_deductions/delete'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view adjustment deduction') ?? false),
        create: @json(auth()->user()?->can('create adjustment deduction') ?? false),
        edit: @json(auth()->user()?->can('update adjustment deduction') ?? false),
        delete: @json(auth()->user()?->can('delete adjustment deduction') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/employee/adjustment_deduction.js') }}"></script>
@endpush
