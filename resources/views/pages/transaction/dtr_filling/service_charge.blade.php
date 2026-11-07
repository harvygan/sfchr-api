@extends('layouts.app')

@section('title', 'Service Charge Filing')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/service_charge.css') }}?v={{ filemtime(public_path('assets/css/employee_page/service_charge.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page transaction-dtr-pagination-page" id="serviceChargePage" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Service Charge Filing</h5>
        <small class="text-muted">File service charge per employee. This is an earning and does not use DTR or OT hours.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="scSearch" class="form-control form-control-sm table-search" placeholder="Search service charge..." aria-label="Search service charge filings">
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="sc-filter-row">
          <div class="sc-filter-item">
            <label class="form-label fw-semibold mb-1" for="filterMonth">Month</label>
            <select id="filterMonth" class="form-select">
              @foreach([1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'] as $id => $name)
                <option value="{{ $id }}" @selected($id === (int) date('n'))>{{ $name }}</option>
              @endforeach
            </select>
          </div>
          <div class="sc-filter-item">
            <label class="form-label fw-semibold mb-1" for="filterYear">Year</label>
            <select id="filterYear" class="form-select">
              @for($year = (int) date('Y'); $year >= (int) date('Y') - 10; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>
          <div class="sc-filter-item">
            <label class="form-label fw-semibold mb-1" for="filterScheduleType">Schedule Type</label>
            <select id="filterScheduleType" class="form-select">
              <option value="regular" selected>Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>
          <div class="sc-filter-item">
            <label class="form-label fw-semibold mb-1" for="filterPeriod">Post Period</label>
            <select id="filterPeriod" class="form-select"></select>
          </div>
          <div class="sc-filter-item">
            <label class="form-label fw-semibold mb-1" for="filterStatus">Status</label>
            <select id="filterStatus" class="form-select">
              <option value="">All Status</option>
              <option value="pending">Pending</option>
              <option value="department_approved">Department Approved</option>
              <option value="approved">Approved</option>
              <option value="disapproved">Disapproved</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>
          <div class="sc-filter-item">
            <label class="form-label fw-semibold mb-1" for="filterBranch">Branch</label>
            <select id="filterBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="sc-filter-item sc-filter-item-reset">
            <label class="form-label fw-semibold mb-1" for="filterDepartment">Department</label>
            <select id="filterDepartment" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="sc-filter-item sc-filter-item-reset">
            <button type="button" class="btn btn-outline-secondary w-100" id="scResetFilters">Reset Filters</button>
          </div>
        </div>
      </div>

      <div class="sc-table-shell" id="serviceChargeTableShell">
        <div class="sc-table-viewport">
          <div class="sc-table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="serviceChargeTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th>Employee ID</th>
                  <th>Employee Name</th>
                  <th>Department</th>
                  <th>Filing Date</th>
                  <th>Payroll Period</th>
                  <th class="text-end">Amount</th>
                  <th>Status</th>
                  <th>Applied</th>
                  <th>Filed By</th>
                  <th>Approved By</th>
                  <th class="text-center">Actions</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="serviceChargeTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade employee-filing-modal" id="serviceChargeModal" tabindex="-1" aria-labelledby="serviceChargeModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable sc-admin-form-dialog">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></div>
          <div>
            <h5 class="modal-title fw-semibold mb-0" id="serviceChargeModalLabel">Service Charge Filing</h5>
            <small>Review filing details and payroll period before processing.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="scId">
        <section class="filing-form-section sc-admin-form-section">
          <div class="filing-form-section-title">Filing Details</div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="scEmployee">Employee</label>
              <select id="scEmployee" class="form-select"></select>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="scFilingDate">Filing Date</label>
              <input type="date" id="scFilingDate" class="form-control" value="{{ now()->format('Y-m-d') }}">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="scAmount">Amount</label>
              <div class="input-group">
                <span class="input-group-text">PHP</span>
                <input type="number" min="0.01" step="0.01" id="scAmount" class="form-control" inputmode="decimal" placeholder="0.00">
              </div>
            </div>
            <div class="col-12">
              <label class="form-label" for="scReason">Reason</label>
              <textarea id="scReason" class="form-control" rows="3" placeholder="Enter the reason for this service charge filing."></textarea>
            </div>
          </div>
        </section>

        <section class="filing-form-section sc-admin-form-section mb-0">
          <div class="filing-form-section-title">Payroll Posting</div>
          <div class="row g-3">
            <div class="col-lg-3 col-sm-6">
              <label class="form-label" for="scMonth">Payroll Month</label>
              <select id="scMonth" class="form-select">
                @foreach([1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'] as $id => $name)
                  <option value="{{ $id }}" @selected($id === (int) date('n'))>{{ $name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-lg-3 col-sm-6">
              <label class="form-label" for="scYear">Payroll Year</label>
              <select id="scYear" class="form-select">
                @for($year = (int) date('Y'); $year >= (int) date('Y') - 10; $year--)
                  <option value="{{ $year }}">{{ $year }}</option>
                @endfor
              </select>
            </div>
            <div class="col-lg-3 col-sm-6">
              <label class="form-label" for="scScheduleType">Schedule Type</label>
              <select id="scScheduleType" class="form-select">
                <option value="regular" selected>Regular Cut-Off</option>
                <option value="weekly">Weekly</option>
              </select>
            </div>
            <div class="col-lg-3 col-sm-6">
              <label class="form-label" for="scPeriod">Post Period</label>
              <select id="scPeriod" class="form-select"></select>
            </div>
          </div>
        </section>
      </div>
      <div class="modal-footer approval-decision-footer">
        @can('transaction service charge filing disapprove')
        <button type="button" class="btn btn-outline-danger approval-decision-btn approval-decision-disapprove d-none" id="btnDisapproveServiceChargeFromEdit"><i class="fas fa-ban" aria-hidden="true"></i> Disapprove</button>
        @endcan
        @can('transaction service charge filing approve')
        <button type="button" class="btn btn-success approval-decision-btn approval-decision-approve d-none" id="btnApproveServiceChargeFromEdit"><i class="fas fa-check" aria-hidden="true"></i> Approve</button>
        @endcan
        <button type="button" class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade employee-filing-modal" id="serviceChargeViewModal" tabindex="-1" aria-labelledby="serviceChargeViewModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable sc-admin-view-dialog">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="fas fa-file-alt" aria-hidden="true"></i></div>
          <div>
            <h5 class="modal-title fw-semibold mb-0" id="serviceChargeViewModalLabel">Service Charge Details</h5>
            <small>Review the employee filing and its payroll status.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="serviceChargeDetails"></div>
      <div class="modal-footer approval-decision-footer">
        @can('transaction service charge filing disapprove')
        <button type="button" class="btn btn-outline-danger approval-decision-btn approval-decision-disapprove" id="btnDisapproveServiceCharge"><i class="fas fa-ban" aria-hidden="true"></i> Disapprove</button>
        @endcan
        @can('transaction service charge filing approve')
        <button type="button" class="btn btn-success approval-decision-btn approval-decision-approve" id="btnApproveServiceCharge"><i class="fas fa-check" aria-hidden="true"></i> Approve</button>
        @endcan
        <button type="button" class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
  routes: {
    list: @json(route('transaction.dtr_filling.service_charge.list')),
    employees: @json(route('transaction.dtr_filling.service_charge.employees')),
    store: @json(route('transaction.dtr_filling.service_charge.store')),
    show: @json(route('transaction.dtr_filling.service_charge.show', ['serviceCharge' => '__ID__'])),
    update: @json(route('transaction.dtr_filling.service_charge.update', ['serviceCharge' => '__ID__'])),
    updatePayrollPeriod: @json(route('transaction.dtr_filling.service_charge.payroll-period.update', ['serviceCharge' => '__ID__'])),
    approve: @json(route('transaction.dtr_filling.service_charge.approve', ['serviceCharge' => '__ID__'])),
    disapprove: @json(route('transaction.dtr_filling.service_charge.disapprove', ['serviceCharge' => '__ID__'])),
    cancel: @json(route('transaction.dtr_filling.service_charge.cancel', ['serviceCharge' => '__ID__']))
  },
  csrfToken: @json(csrf_token()),
  permissions: {
    create: @json(auth()->user()?->can('transaction service charge filing create') ?? false),
    approve: @json(auth()->user()?->can('transaction service charge filing approve') ?? false),
    disapprove: @json(auth()->user()?->can('transaction service charge filing disapprove') ?? false),
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'dtr.service_charge' }
  }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/transaction/dtr_filling/service_charge.js') }}?v={{ filemtime(public_path('js/transaction/dtr_filling/service_charge.js')) }}"></script>
@endpush
