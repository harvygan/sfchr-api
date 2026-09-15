@extends('layouts.app')

@section('title', 'Adjustment Benefit')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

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
    max-width:1200px;
  }

  #addBenefitModal .modal-body,
  #editBenefitModal .modal-body{
    min-height:260px;
  }

  @media (max-width: 767.98px){
    #addBenefitModal .modal-dialog,
    #editBenefitModal .modal-dialog{
      width:calc(100% - 1rem);
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="adjustment_benefit" role="tabpanel">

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

      <div id="benefitEmptyState" class="empty-state d-none">
        <i class="bi bi-inbox"></i>
        <div class="fw-semibold mb-1">No adjustment benefits found</div>
        <div class="small">Try changing filters or add a new record.</div>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="addBenefitModal" tabindex="-1" aria-labelledby="addBenefitModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-0" id="addBenefitModalLabel">Add Record</h5>
          <small class="text-muted">Create a new adjustment benefit entry</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4 bg-light">
        <form id="addBenefitForm">
          @csrf

          <div class="bg-white rounded-3 p-3 shadow-sm">
            <div class="row g-3">

              <div class="col-12">
                <label for="abBenefit" class="form-label fw-semibold">Benefit</label>
                <select class="form-select" id="abBenefit" name="benefitid">
                  <option value="">Select benefit</option>
                  @foreach($benefits as $benefit)
                    <option value="{{ $benefit->id }}">
                      {{ $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Benefit '.$benefit->id }}
                    </option>
                  @endforeach
                </select>
              </div>

              <div class="col-12">
                <label class="form-label fw-semibold">Employee</label>

                <input type="hidden" id="abEmployeeId" name="emid">

                <div class="input-group">
                  <input
                    type="text"
                    class="form-control"
                    id="abEmployeeName"
                    placeholder="Select employee..."
                    readonly
                  >

                  <button
                    type="button"
                    class="btn btn-outline-primary"
                    id="btnPickEmployee"
                    title="Search employee"
                  >
                    <i class="bi bi-search"></i> Pick
                  </button>
                </div>
              </div>

              <div class="col-md-3">
                <label for="abAmount" class="form-label fw-semibold">Amount</label>
                <input type="text" class="form-control" id="abAmount" name="amt" placeholder="0.00" autocomplete="off">
              </div>

              <div class="col-md-2">
                <label for="abMonth" class="form-label fw-semibold">Month</label>
                <select class="form-select" id="abMonth" name="mnth">
                  <option value="">Month</option>
                  @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}">
                      {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                    </option>
                  @endfor
                </select>
              </div>

              <div class="col-md-2">
                <label for="abYear" class="form-label fw-semibold">Year</label>
                <select class="form-select" id="abYear" name="yr">
                  <option value="">Year</option>
                  @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                    <option value="{{ $y }}">{{ $y }}</option>
                  @endfor
                </select>
              </div>

              <div class="col-md-2">
                <label for="abScheduleType" class="form-label fw-semibold">Payroll Type</label>
                <select class="form-select" id="abScheduleType" name="schedule_type">
                  <option value="regular">Regular Cut-Off</option>
                  <option value="weekly">Weekly</option>
                </select>
              </div>

              <div class="col-md-3">
                <label for="abPeriod" class="form-label fw-semibold">Period</label>
                <select class="form-select" id="abPeriod" name="period">
                  <option value="">Select period</option>
                  <option value="1">15th of the Month</option>
                  <option value="2">30th of the Month</option>
                  <option value="3">15th &amp; 30th of the Month</option>
                </select>
              </div>

            </div>
          </div>
        </form>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="btnSaveBenefit">
          <i class="bi bi-save me-1"></i> Save
        </button>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="editBenefitModal" tabindex="-1" aria-labelledby="editBenefitModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-0" id="editBenefitModalLabel">Edit Record</h5>
          <small class="text-muted">Update adjustment benefit entry</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4 bg-light">
        <form id="editBenefitForm">
          @csrf
          <input type="hidden" id="ebId" name="id">

          <div class="bg-white rounded-3 p-3 shadow-sm">
            <div class="row g-3">

              <div class="col-12">
                <label for="ebBenefit" class="form-label fw-semibold">Benefit</label>
                <select class="form-select" id="ebBenefit" name="benefitid">
                  <option value="">Select benefit</option>
                  @foreach($benefits as $benefit)
                    <option value="{{ $benefit->id }}">
                      {{ $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Benefit '.$benefit->id }}
                    </option>
                  @endforeach
                </select>
              </div>

              <div class="col-12">
                <label class="form-label fw-semibold">Employee</label>

                <input type="hidden" id="ebEmployeeId" name="emid">

                <div class="input-group">
                  <input
                    type="text"
                    class="form-control"
                    id="ebEmployeeName"
                    placeholder="Select employee..."
                    readonly
                  >

                  <button
                    type="button"
                    class="btn btn-outline-primary"
                    id="btnPickEmployeeEdit"
                    title="Search employee"
                  >
                    <i class="bi bi-search"></i> Pick
                  </button>
                </div>
              </div>

              <div class="col-md-3">
                <label for="ebAmount" class="form-label fw-semibold">Amount</label>
                <input type="text" class="form-control" id="ebAmount" name="amt" placeholder="0.00" autocomplete="off">
              </div>

              <div class="col-md-2">
                <label for="ebMonth" class="form-label fw-semibold">Month</label>
                <select class="form-select" id="ebMonth" name="mnth">
                  <option value="">Month</option>
                  @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}">
                      {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                    </option>
                  @endfor
                </select>
              </div>

              <div class="col-md-2">
                <label for="ebYear" class="form-label fw-semibold">Year</label>
                <select class="form-select" id="ebYear" name="yr">
                  <option value="">Year</option>
                  @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                    <option value="{{ $y }}">{{ $y }}</option>
                  @endfor
                </select>
              </div>

              <div class="col-md-2">
                <label for="ebScheduleType" class="form-label fw-semibold">Payroll Type</label>
                <select class="form-select" id="ebScheduleType" name="schedule_type">
                  <option value="regular">Regular Cut-Off</option>
                  <option value="weekly">Weekly</option>
                </select>
              </div>

              <div class="col-md-3">
                <label for="ebPeriod" class="form-label fw-semibold">Period</label>
                <select class="form-select" id="ebPeriod" name="period">
                  <option value="">Select period</option>
                  <option value="1">15th of the Month</option>
                  <option value="2">30th of the Month</option>
                  <option value="3">15th &amp; 30th of the Month</option>
                </select>
              </div>

            </div>
          </div>
        </form>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="btnUpdateBenefit">
          <i class="bi bi-save me-1"></i> Update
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
<script src="{{ asset('js/transaction/employee/adjustment_benefits.js') }}"></script>
@endpush
