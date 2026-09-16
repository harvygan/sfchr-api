@extends('layouts.app')

@section('title', 'Service Charge Filing')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/service_charge.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page" id="employeeServiceChargePage" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Service Charge Filing</h5>
        <small class="text-muted">File service charge amount. The configured Department Approver is resolved automatically.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="escSearch" class="form-control form-control-sm table-search" placeholder="Search service charge...">
        @can('employee service charge filing create')
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddEsc"><i class="bi bi-plus-lg"></i> Add New</button>
        @endcan
      </div>
    </div>
    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-md-3">
            <label class="form-label fw-semibold mb-1">Status</label>
            <select id="escStatus" class="form-select">
              <option value="all">All Status</option>
              <option value="pending">Pending</option>
              <option value="department_approved">Department Approved</option>
              <option value="approved">Approved</option>
              <option value="disapproved">Disapproved</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>
        </div>
      </div>

      <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100" id="escTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Filing Date</th>
              <th>Payroll Period</th>
              <th>Department Approver</th>
              <th class="text-end">Amount</th>
              <th>Status</th>
              <th>Applied</th>
              <th>Reason</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="modal fade employee-filing-modal" id="escModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="bi bi-receipt"></i></div>
          <div>
            <h5 class="modal-title fw-bold mb-0">Service Charge Filing</h5>
            <small>Employee: {{ $employeeName }}</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="escId">
        <div class="filing-form-section">
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label fw-semibold">Filing Date</label>
            <input type="date" id="escFilingDate" class="form-control" value="{{ now()->format('Y-m-d') }}">
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Amount</label>
            <input type="number" min="0.01" step="0.01" id="escAmount" class="form-control">
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Schedule Type</label>
            <select id="escScheduleType" class="form-select">
              <option value="regular">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Post Period</label>
            <select id="escPeriod" class="form-select"></select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Payroll Month</label>
            <select id="escMonth" class="form-select">
              @foreach([1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'] as $id => $name)
                <option value="{{ $id }}" @selected($id === (int) date('n'))>{{ $name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Payroll Year</label>
            <select id="escYear" class="form-select">
              @for($year = (int) date('Y'); $year >= (int) date('Y') - 10; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Department Approver</label>
            <div class="department-approver-preview" data-department-approver data-department-approver-type="service_charge" data-employee-selector="#escDepartmentApproverEmployee" data-from-selector="#escFilingDate" data-to-selector="#escFilingDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
              <input type="hidden" id="escDepartmentApproverEmployee" value="{{ $employeeId }}">
              <div class="small text-muted" data-approver-mode></div>
              <div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
            </div>
            <small class="text-muted">Automatically selected from Approver Setup for your Branch and Department.</small>
          </div>
          <div class="col-md-12">
            <label class="form-label fw-semibold">Reason</label>
            <textarea id="escReason" class="form-control" rows="3"></textarea>
          </div>
        </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
        <button type="button" class="btn btn-primary" id="btnSaveEsc"><i class="bi bi-send me-1"></i> Submit</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
  routes: {
    list: @json(route('employee_page.filling.service_charge.list')),
    store: @json(route('employee_page.filling.service_charge.store')),
    show: @json(route('employee_page.filling.service_charge.show', ['serviceCharge' => '__ID__'])),
    cancel: @json(route('employee_page.filling.service_charge.cancel', ['serviceCharge' => '__ID__']))
  },
  csrfToken: @json(csrf_token()),
  permissions: {
    create: @json(auth()->user()?->can('employee service charge filing create') ?? false)
  }
};
</script>
<script src="{{ asset('js/employee_page/filling/service_charge/service_charge.js') }}?v={{ filemtime(public_path('js/employee_page/filling/service_charge/service_charge.js')) }}"></script>
@endpush
