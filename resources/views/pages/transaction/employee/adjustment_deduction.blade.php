@extends('layouts.app')

@section('title', 'Adjustment Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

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

  #addDeductionModal .modal-header,
  #editDeductionModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9ecef;
  }

  #addDeductionModal .modal-footer,
  #editDeductionModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9ecef;
  }

  #addDeductionModal .form-select,
  #addDeductionModal .form-control,
  #editDeductionModal .form-select,
  #editDeductionModal .form-control{
    height:40px;
    border-radius:8px;
    border:1px solid #ced4da;
    box-shadow:none !important;
  }

  #addDeductionModal .form-select:focus,
  #addDeductionModal .form-control:focus,
  #editDeductionModal .form-select:focus,
  #editDeductionModal .form-control:focus{
    border-color:#86b7fe;
  }

  #addDeductionModal .col-form-label,
  #editDeductionModal .col-form-label{
    color:#374151;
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

  #addDeductionModal .modal-body,
  #editDeductionModal .modal-body{
    min-height:280px;
  }

  @media (max-width: 767.98px){
    #addDeductionModal .modal-dialog,
    #editDeductionModal .modal-dialog{
      width:calc(100% - 1rem);
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="adjustment_deduction" role="tabpanel">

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

    </div>
  </div>
</div>

<div class="modal fade" id="addDeductionModal" tabindex="-1" aria-labelledby="addDeductionModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow" style="border-radius:14px; overflow:hidden;">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold" id="addDeductionModalLabel">Add Record</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4">
        <form id="addDeductionForm">
          @csrf
          <input type="hidden" id="adEmployeeId" name="emid">

          <div class="row g-3">
            <div class="col-12">
              <div class="row align-items-center">
                <label for="adDeduction" class="col-md-2 col-form-label fw-semibold">Deduction</label>
                <div class="col-md-10">
                  <select class="form-select" id="adDeduction" name="deducid">
                    <option value="">Select deduction</option>
                    @foreach($deductions as $deduction)
                      <option value="{{ $deduction->id }}">
                        {{ $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Deduction '.$deduction->id }}
                      </option>
                    @endforeach
                  </select>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label class="col-md-2 col-form-label fw-semibold">Name</label>
                <div class="col-md-10">
                  <div class="input-group">
                    <input type="text"
                           class="form-control"
                           id="adEmployeeName"
                           placeholder="Select employee..."
                           readonly>
                    <button type="button"
                            class="btn btn-outline-primary"
                            id="btnPickAddEmployee">
                      <i class="bi bi-search"></i> Pick
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label for="adAmount" class="col-md-2 col-form-label fw-semibold">Amount</label>
                <div class="col-md-4">
                  <input type="text" class="form-control" id="adAmount" name="amt" placeholder="0.00" autocomplete="off">
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label class="col-md-2 col-form-label fw-semibold">Post Period</label>
                <div class="col-md-10">
                  <div class="row g-2">
                    <div class="col-md-3">
                      <select class="form-select" id="adMonth" name="mnth">
                        <option value="">Month</option>
                        @for($m = 1; $m <= 12; $m++)
                          <option value="{{ $m }}">
                            {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                          </option>
                        @endfor
                      </select>
                    </div>

                    <div class="col-md-2">
                      <select class="form-select" id="adYear" name="yr">
                        <option value="">Year</option>
                        @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                          <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                      </select>
                    </div>

                    <div class="col-md-3">
                      <select class="form-select" id="adScheduleType" name="schedule_type">
                        <option value="regular">Regular Cut-Off</option>
                        <option value="weekly">Weekly</option>
                      </select>
                    </div>

                    <div class="col-md-4">
                      <select class="form-select" id="adPeriod" name="period">
                        <option value="">Select period</option>
                        <option value="1">15th of the Month</option>
                        <option value="2">30th of the Month</option>
                        <option value="3">15th &amp; 30th of the Month</option>
                      </select>
                    </div>
                  </div>
                </div>
              </div>
            </div>

          </div>
        </form>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-primary px-4" id="btnSaveDeduction">
          <i class="bi bi-save me-1"></i> Save
        </button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="editDeductionModal" tabindex="-1" aria-labelledby="editDeductionModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow" style="border-radius:14px; overflow:hidden;">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold" id="editDeductionModalLabel">Edit Record</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4">
        <form id="editDeductionForm">
          @csrf
          <input type="hidden" id="edId" name="id">
          <input type="hidden" id="edEmployeeId" name="emid">

          <div class="row g-3">
            <div class="col-12">
              <div class="row align-items-center">
                <label for="edDeduction" class="col-md-2 col-form-label fw-semibold">Deduction</label>
                <div class="col-md-10">
                  <select class="form-select" id="edDeduction" name="deducid">
                    <option value="">Select deduction</option>
                    @foreach($deductions as $deduction)
                      <option value="{{ $deduction->id }}">
                        {{ $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Deduction '.$deduction->id }}
                      </option>
                    @endforeach
                  </select>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label class="col-md-2 col-form-label fw-semibold">Name</label>
                <div class="col-md-10">
                  <div class="input-group">
                    <input type="text"
                           class="form-control"
                           id="edEmployeeName"
                           placeholder="Select employee..."
                           readonly>
                    <button type="button"
                            class="btn btn-outline-primary"
                            id="btnPickEditEmployee">
                      <i class="bi bi-search"></i> Pick
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label for="edAmount" class="col-md-2 col-form-label fw-semibold">Amount</label>
                <div class="col-md-4">
                  <input type="text" class="form-control" id="edAmount" name="amt" placeholder="0.00" autocomplete="off">
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label class="col-md-2 col-form-label fw-semibold">Post Period</label>
                <div class="col-md-10">
                  <div class="row g-2">
                    <div class="col-md-3">
                      <select class="form-select" id="edMonth" name="mnth">
                        <option value="">Month</option>
                        @for($m = 1; $m <= 12; $m++)
                          <option value="{{ $m }}">
                            {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                          </option>
                        @endfor
                      </select>
                    </div>

                    <div class="col-md-2">
                      <select class="form-select" id="edYear" name="yr">
                        <option value="">Year</option>
                        @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                          <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                      </select>
                    </div>

                    <div class="col-md-3">
                      <select class="form-select" id="edScheduleType" name="schedule_type">
                        <option value="regular">Regular Cut-Off</option>
                        <option value="weekly">Weekly</option>
                      </select>
                    </div>

                    <div class="col-md-4">
                      <select class="form-select" id="edPeriod" name="period">
                        <option value="">Select period</option>
                        <option value="1">15th of the Month</option>
                        <option value="2">30th of the Month</option>
                        <option value="3">15th &amp; 30th of the Month</option>
                      </select>
                    </div>
                  </div>
                </div>
              </div>
            </div>

          </div>
        </form>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-primary px-4" id="btnUpdateDeduction">
          <i class="bi bi-save me-1"></i> Update
        </button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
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
<script src="{{ asset('js/transaction/employee/adjustment_deduction.js') }}"></script>
@endpush
