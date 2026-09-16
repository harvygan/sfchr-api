@extends('layouts.app')

@section('title', 'Service Charge Filing')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/service_charge.css') }}">
@endpush

@section('content')
<div class="page-section" id="serviceChargePage" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Service Charge Filing</h5>
        <small class="text-muted">File service charge per employee. This is an earning and does not use DTR or OT hours.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="scSearch" class="form-control form-control-sm table-search" placeholder="Search service charge...">
        @can('transaction service charge filing create')
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddServiceCharge">
          <i class="bi bi-plus-lg"></i> Add Service Charge
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select id="filterMonth" class="form-select">
              @foreach([1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'] as $id => $name)
                <option value="{{ $id }}" @selected($id === (int) date('n'))>{{ $name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="filterYear" class="form-select">
              @for($year = (int) date('Y'); $year >= (int) date('Y') - 10; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Schedule Type</label>
            <select id="filterScheduleType" class="form-select">
              <option value="regular" selected>Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select id="filterPeriod" class="form-select"></select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Status</label>
            <select id="filterStatus" class="form-select">
              <option value="all">All Status</option>
              <option value="pending">Pending</option>
              <option value="department_approved">Department Approved</option>
              <option value="approved">Approved</option>
              <option value="disapproved">Disapproved</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="filterDepartment" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Date From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>
        </div>
      </div>

      <div class="table-responsive">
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
  </div>
</div>

<div class="modal fade" id="serviceChargeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Service Charge Filing</h5>
          <small class="text-muted">Direct amount only. No DTR, time, or OT computation.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="scId">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Employee</label>
            <select id="scEmployee" class="form-select"></select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Filing Date</label>
            <input type="date" id="scFilingDate" class="form-control" value="{{ now()->format('Y-m-d') }}">
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Amount</label>
            <input type="number" min="0.01" step="0.01" id="scAmount" class="form-control">
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Payroll Month</label>
            <select id="scMonth" class="form-select">
              @foreach([1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'] as $id => $name)
                <option value="{{ $id }}" @selected($id === (int) date('n'))>{{ $name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Payroll Year</label>
            <select id="scYear" class="form-select">
              @for($year = (int) date('Y'); $year >= (int) date('Y') - 10; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Schedule Type</label>
            <select id="scScheduleType" class="form-select">
              <option value="regular" selected>Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Post Period</label>
            <select id="scPeriod" class="form-select"></select>
          </div>
          <div class="col-md-12">
            <label class="form-label fw-semibold">Reason</label>
            <textarea id="scReason" class="form-control" rows="3"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-primary" id="btnSaveServiceCharge"><i class="bi bi-save"></i> Save</button>
        <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="serviceChargeViewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <h5 class="modal-title fw-bold mb-0">Service Charge Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="serviceChargeDetails"></div>
      <div class="modal-footer">
        @can('transaction service charge filing approve')
        <button type="button" class="btn btn-success" id="btnApproveServiceCharge">Approve</button>
        @endcan
        @can('transaction service charge filing disapprove')
        <button type="button" class="btn btn-danger" id="btnDisapproveServiceCharge">Disapprove</button>
        @endcan
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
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
    approve: @json(route('transaction.dtr_filling.service_charge.approve', ['serviceCharge' => '__ID__'])),
    disapprove: @json(route('transaction.dtr_filling.service_charge.disapprove', ['serviceCharge' => '__ID__'])),
    cancel: @json(route('transaction.dtr_filling.service_charge.cancel', ['serviceCharge' => '__ID__']))
  },
  csrfToken: @json(csrf_token()),
  permissions: {
    create: @json(auth()->user()?->can('transaction service charge filing create') ?? false),
    approve: @json(auth()->user()?->can('transaction service charge filing approve') ?? false),
    disapprove: @json(auth()->user()?->can('transaction service charge filing disapprove') ?? false)
  }
};
</script>
<script src="{{ asset('js/transaction/dtr_filling/service_charge.js') }}?v={{ filemtime(public_path('js/transaction/dtr_filling/service_charge.js')) }}"></script>
@endpush
