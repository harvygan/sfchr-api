@extends('layouts.app')

@section('title', 'Service Charge Filing')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/service_charge.css') }}?v={{ filemtime(public_path('assets/css/employee_page/service_charge.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page employee-filing-list-page" id="employeeServiceChargePage" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Service Charge Filing</h5>
        <small class="text-muted">File service charge amount. The configured Department Approver is resolved automatically.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="escSearch" class="form-control form-control-sm table-search" placeholder="Search service charge..." aria-label="Search service charge filings">
        @can('employee service charge filing create')
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddEsc"><i class="fas fa-plus" aria-hidden="true"></i> Add New</button>
        @endcan
      </div>
    </div>
    <div class="card-body p-3">
      <div class="page-filters">
        <div class="row g-3 align-items-end">
          <div class="col-12">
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

      <div class="employee-filing-table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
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
        <div class="dt-bottom-host" data-table-host="escTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade employee-filing-modal" id="escModal" tabindex="-1" aria-labelledby="escModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="fas fa-receipt" aria-hidden="true"></i></div>
          <div>
            <h5 class="modal-title fw-bold mb-0" id="escModalLabel">Service Charge Filing</h5>
            <small>Enter the amount and reason for this filing.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="escId">
        <div class="esc-employee-summary">
          <div class="esc-employee-summary-icon"><i class="fas fa-user" aria-hidden="true"></i></div>
          <div>
            <div class="esc-employee-summary-label">Employee</div>
            <div class="esc-employee-summary-name">{{ $employeeName }}</div>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold" for="escFilingDate">Filing Date</label>
            <input type="date" id="escFilingDate" class="form-control" value="{{ now()->format('Y-m-d') }}">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold" for="escAmount">Amount</label>
            <input type="number" min="0.01" step="0.01" id="escAmount" class="form-control" inputmode="decimal" placeholder="0.00">
          </div>
          <div class="col-12">
            <div class="form-label fw-semibold mb-1">Department Approver</div>
            <div class="department-approver-preview" data-department-approver data-department-approver-type="service_charge" data-employee-selector="#escDepartmentApproverEmployee" data-from-selector="#escFilingDate" data-to-selector="#escFilingDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
              <input type="hidden" id="escDepartmentApproverEmployee" value="{{ $employeeId }}">
              <div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
            </div>
            <small class="form-text">Assigned from the employee's branch and department approver setup.</small>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold" for="escReason">Reason</label>
            <textarea id="escReason" class="form-control" rows="3" placeholder="Explain the reason for this service charge filing."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i> Close</button>
        <button type="button" class="btn btn-primary" id="btnSaveEsc"><i class="fas fa-paper-plane me-1" aria-hidden="true"></i> Submit</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade employee-filing-modal" id="escViewModal" tabindex="-1" aria-labelledby="escViewModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="fas fa-receipt" aria-hidden="true"></i></div>
          <div>
            <h5 class="modal-title fw-bold mb-0" id="escViewModalLabel">Service Charge Details</h5>
            <small>Employee: {{ $employeeName }}</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="escViewDetails"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i> Close</button>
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
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/service_charge/service_charge.js') }}?v={{ filemtime(public_path('js/employee_page/filling/service_charge/service_charge.js')) }}"></script>
@endpush
