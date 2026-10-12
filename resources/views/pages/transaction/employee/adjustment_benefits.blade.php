@extends('layouts.app')

@section('title', 'Adjustment Benefit')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">

<style>
  #benefitSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #benefitTable th,
  #benefitTable td,
  #employeeTable th,
  #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .table-action{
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

  .empty-state{
    text-align:center;
    padding:40px 20px;
    color:#64748b;
  }

  .empty-state i{
    font-size:2rem;
    color:#cbd5e1;
    margin-bottom:10px;
    display:block;
  }

  #abAmount,
  #ebAmount{
    text-align:right;
  }

  #addBenefitModal .modal-dialog,
  #editBenefitModal .modal-dialog{
    width:calc(100% - 2rem);
    max-width:1000px;
  }

  #addBenefitModal .modal-content,
  #editBenefitModal .modal-content{
    max-height:calc(100dvh - 1.5rem);
    overflow:hidden;
    border:0;
    border-radius:1rem;
    box-shadow:0 1rem 3rem rgba(15,23,42,.2);
  }

  #addBenefitModal .modal-header,
  #editBenefitModal .modal-header,
  #addBenefitModal .modal-footer,
  #editBenefitModal .modal-footer{
    flex:0 0 auto;
    background:#fff;
  }

  #addBenefitModal .modal-header,
  #editBenefitModal .modal-header{
    gap:.85rem;
    padding:1rem 1.25rem;
    border-bottom:1px solid #e7edf4;
  }

  .adjustment-benefit-modal-icon{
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

  #addBenefitModal .modal-body,
  #editBenefitModal .modal-body{
    min-height:0;
    overflow-y:auto;
    overscroll-behavior:contain;
    padding:1rem 1.25rem !important;
    background:#f4f7fb;
  }

  .adjustment-benefit-panel{
    height:100%;
    overflow:hidden;
    border:1px solid #e4eaf1;
    border-radius:.8rem;
    background:#fff;
  }

  .adjustment-benefit-panel-heading{
    display:flex;
    align-items:flex-start;
    gap:.6rem;
    padding:.75rem .9rem;
    border-bottom:1px solid #e7edf4;
    background:#f8fafc;
  }

  .adjustment-benefit-panel-heading i{
    margin-top:.15rem;
    color:#0d6efd;
  }

  .adjustment-benefit-panel-heading h6{
    margin:0;
    color:#26364b;
    font-size:.92rem;
    font-weight:650;
  }

  .adjustment-benefit-panel-heading p{
    margin:.15rem 0 0;
    color:#718096;
    font-size:.78rem;
  }

  .adjustment-benefit-panel-body{ padding:.85rem .9rem; }

  #addBenefitModal .form-label,
  #editBenefitModal .form-label{
    margin-bottom:.35rem;
    color:#344256;
    font-size:.86rem;
    font-weight:600;
  }

  #addBenefitModal .form-control,
  #editBenefitModal .form-control,
  #addBenefitModal .form-select,
  #editBenefitModal .form-select{
    min-height:38px;
    border-color:#dce3eb;
    border-radius:.5rem;
    font-size:.9rem;
  }

  #addBenefitModal .select2-container,
  #editBenefitModal .select2-container{ width:100% !important; }

  #addBenefitModal .select2-container--default .select2-selection--single,
  #editBenefitModal .select2-container--default .select2-selection--single{
    height:38px;
    border-color:#dce3eb;
    border-radius:.5rem;
  }

  #addBenefitModal .select2-container--default .select2-selection--single .select2-selection__rendered,
  #editBenefitModal .select2-container--default .select2-selection--single .select2-selection__rendered{ line-height:36px; }

  #addBenefitModal .select2-container--default .select2-selection--single .select2-selection__arrow,
  #editBenefitModal .select2-container--default .select2-selection--single .select2-selection__arrow{ height:36px; }

  #addBenefitModal .modal-footer,
  #editBenefitModal .modal-footer{
    gap:.5rem;
    padding:.75rem 1.25rem;
    border-top:1px solid #e7edf4;
  }

  #addBenefitModal .modal-footer .btn,
  #editBenefitModal .modal-footer .btn{ min-height:38px; }

  @media (max-width: 767.98px){
    #addBenefitModal .modal-dialog,
    #editBenefitModal .modal-dialog{
      width:calc(100% - 1rem);
      margin:.5rem auto;
    }

    #addBenefitModal .modal-content,
    #editBenefitModal .modal-content{
      max-height:calc(100dvh - 1rem);
    }

    #addBenefitModal .modal-header,
    #editBenefitModal .modal-header,
    #addBenefitModal .modal-body,
    #editBenefitModal .modal-body{
      padding-right:1rem !important;
      padding-left:1rem !important;
    }

    #addBenefitModal .modal-footer,
    #editBenefitModal .modal-footer{
      padding-right:1rem;
      padding-left:1rem;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section transaction-employee-pagination-page" id="adjustment_benefit" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Adjustment Benefit</h5>
        <small class="text-muted">Manage employee benefit adjustments by payroll period.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="benefitSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >

        @can('create adjustment benefit')
        <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" id="btnAddNew">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              <option value="">All</option>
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
              <option value="">All</option>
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
              <option value="">All</option>
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-12">
            <div class="text-muted small">
              Records refresh automatically when filters change. Existing adjustment records remain under their original regular period.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="benefitTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Employee Name</th>
                <th class="text-end">Amount</th>
                <th>Benefit Type</th>
                <th>Month</th>
                <th>Year</th>
                <th>Period</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
      <div class="dt-bottom-host" data-table-host="benefitTable" data-page-window="adjacent"></div>

      <div id="benefitEmptyState" class="empty-state d-none">
        <i class="bi bi-inbox"></i>
        <div class="fw-semibold mb-1">No adjustment benefits found</div>
        <div class="small">Try changing filters or add a new record.</div>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="addBenefitModal" tabindex="-1" aria-labelledby="addBenefitModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <span class="adjustment-benefit-modal-icon" aria-hidden="true"><i class="fas fa-gift"></i></span>
        <div class="flex-grow-1">
          <h5 class="modal-title fw-semibold mb-0" id="addBenefitModalLabel">Add Record</h5>
          <small class="text-muted">Create a new adjustment benefit entry</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <form id="addBenefitForm">
          @csrf

          <div class="row g-3">
            <div class="col-lg-5">
              <section class="adjustment-benefit-panel">
                <div class="adjustment-benefit-panel-heading">
                  <i class="fas fa-gift" aria-hidden="true"></i>
                  <div>
                    <h6>Benefit assignment</h6>
                    <p>Select the benefit and employee.</p>
                  </div>
                </div>
                <div class="adjustment-benefit-panel-body">
                  <div class="mb-3">
                    <label for="abBenefit" class="form-label">Benefit</label>
                    <select class="form-select" id="abBenefit" name="benefitid">
                      <option value="">Select benefit</option>
                      @foreach($benefits as $benefit)
                        <option value="{{ $benefit->id }}">{{ $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Benefit '.$benefit->id }}</option>
                      @endforeach
                    </select>
                  </div>

                  <div>
                    <label for="abEmployeeName" class="form-label">Employee</label>
                    <input type="hidden" id="abEmployeeId" name="emid">
                    <div class="input-group">
                      <input type="text" class="form-control" id="abEmployeeName" placeholder="Select employee..." readonly>
                      <button type="button" class="btn btn-outline-primary" id="btnPickEmployee" title="Search employee" aria-label="Search employee">
                        <i class="fas fa-search" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">Pick</span>
                      </button>
                    </div>
                  </div>
                </div>
              </section>
            </div>

            <div class="col-lg-7">
              <section class="adjustment-benefit-panel">
                <div class="adjustment-benefit-panel-heading">
                  <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                  <div>
                    <h6>Payroll allocation</h6>
                    <p>Set the amount and the payroll period it belongs to.</p>
                  </div>
                </div>
                <div class="adjustment-benefit-panel-body">
                  <div class="row g-3">
                    <div class="col-sm-6">
                      <label for="abAmount" class="form-label">Amount</label>
                      <input type="text" class="form-control" id="abAmount" name="amt" placeholder="0.00" autocomplete="off">
                    </div>
                    <div class="col-sm-6">
                      <label for="abMonth" class="form-label">Month</label>
                      <select class="form-select" id="abMonth" name="mnth">
                        <option value="">Month</option>
                        @for($m = 1; $m <= 12; $m++)
                          <option value="{{ $m }}">{{ DateTime::createFromFormat('!m', $m)->format('F') }}</option>
                        @endfor
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <label for="abYear" class="form-label">Year</label>
                      <select class="form-select" id="abYear" name="yr">
                        <option value="">Year</option>
                        @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                          <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <label for="abScheduleType" class="form-label">Payroll Type</label>
                      <select class="form-select" id="abScheduleType" name="schedule_type">
                        <option value="regular">Regular Cut-Off</option>
                        <option value="weekly">Weekly</option>
                      </select>
                    </div>
                    <div class="col-12">
                      <label for="abPeriod" class="form-label">Period</label>
                      <select class="form-select" id="abPeriod" name="period">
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
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i> Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="btnSaveBenefit">
          <i class="fas fa-save me-1" aria-hidden="true"></i> Save
        </button>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="editBenefitModal" tabindex="-1" aria-labelledby="editBenefitModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <span class="adjustment-benefit-modal-icon" aria-hidden="true"><i class="fas fa-gift"></i></span>
        <div class="flex-grow-1">
          <h5 class="modal-title fw-semibold mb-0" id="editBenefitModalLabel">Edit Record</h5>
          <small class="text-muted">Update adjustment benefit entry</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <form id="editBenefitForm">
          @csrf
          <input type="hidden" id="ebId" name="id">

          <div class="row g-3">
            <div class="col-lg-5">
              <section class="adjustment-benefit-panel">
                <div class="adjustment-benefit-panel-heading">
                  <i class="fas fa-gift" aria-hidden="true"></i>
                  <div>
                    <h6>Benefit assignment</h6>
                    <p>Select the benefit and employee.</p>
                  </div>
                </div>
                <div class="adjustment-benefit-panel-body">
                  <div class="mb-3">
                    <label for="ebBenefit" class="form-label">Benefit</label>
                    <select class="form-select" id="ebBenefit" name="benefitid">
                      <option value="">Select benefit</option>
                      @foreach($benefits as $benefit)
                        <option value="{{ $benefit->id }}">{{ $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Benefit '.$benefit->id }}</option>
                      @endforeach
                    </select>
                  </div>

                  <div>
                    <label for="ebEmployeeName" class="form-label">Employee</label>
                    <input type="hidden" id="ebEmployeeId" name="emid">
                    <div class="input-group">
                      <input type="text" class="form-control" id="ebEmployeeName" placeholder="Select employee..." readonly>
                      <button type="button" class="btn btn-outline-primary" id="btnPickEmployeeEdit" title="Search employee" aria-label="Search employee">
                        <i class="fas fa-search" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">Pick</span>
                      </button>
                    </div>
                  </div>
                </div>
              </section>
            </div>

            <div class="col-lg-7">
              <section class="adjustment-benefit-panel">
                <div class="adjustment-benefit-panel-heading">
                  <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                  <div>
                    <h6>Payroll allocation</h6>
                    <p>Set the amount and the payroll period it belongs to.</p>
                  </div>
                </div>
                <div class="adjustment-benefit-panel-body">
                  <div class="row g-3">
                    <div class="col-sm-6">
                      <label for="ebAmount" class="form-label">Amount</label>
                      <input type="text" class="form-control" id="ebAmount" name="amt" placeholder="0.00" autocomplete="off">
                    </div>
                    <div class="col-sm-6">
                      <label for="ebMonth" class="form-label">Month</label>
                      <select class="form-select" id="ebMonth" name="mnth">
                        <option value="">Month</option>
                        @for($m = 1; $m <= 12; $m++)
                          <option value="{{ $m }}">{{ DateTime::createFromFormat('!m', $m)->format('F') }}</option>
                        @endfor
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <label for="ebYear" class="form-label">Year</label>
                      <select class="form-select" id="ebYear" name="yr">
                        <option value="">Year</option>
                        @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                          <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <label for="ebScheduleType" class="form-label">Payroll Type</label>
                      <select class="form-select" id="ebScheduleType" name="schedule_type">
                        <option value="regular">Regular Cut-Off</option>
                        <option value="weekly">Weekly</option>
                      </select>
                    </div>
                    <div class="col-12">
                      <label for="ebPeriod" class="form-label">Period</label>
                      <select class="form-select" id="ebPeriod" name="period">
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
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i> Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="btnUpdateBenefit">
          <i class="fas fa-save me-1" aria-hidden="true"></i> Update
        </button>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <h5 class="modal-title fw-bold">Employee List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">

        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-4">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All</option>
            </select>
          </div>

          <div class="col-lg-4">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All</option>
            </select>
          </div>

          <div class="col-lg-4 d-flex justify-content-lg-end">
            <input
              type="text"
              id="employeeModalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
              style="width:280px;"
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="180">Designation</th>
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
        index: @json(route('transaction.employee.adjustment_benefits.index')),
        list: @json(route('transaction.employee.adjustment_benefits.list')),
        employeeList: @json(route('transaction.employee.adjustment_benefits.employee-list')),
        showBase: @json(url('transaction/employee/adjustment_benefits')),
        store: @json(route('transaction.employee.adjustment_benefits.store')),
        updateBase: @json(url('transaction/employee/adjustment_benefits/update')),
        destroyBase: @json(url('transaction/employee/adjustment_benefits/delete'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view adjustment benefit') ?? false),
        create: @json(auth()->user()?->can('create adjustment benefit') ?? false),
        edit: @json(auth()->user()?->can('update adjustment benefit') ?? false),
        delete: @json(auth()->user()?->can('delete adjustment benefit') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/employee/adjustment_benefits.js') }}"></script>
@endpush
