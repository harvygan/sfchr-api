@extends('layouts.app')

@section('title', 'Service Charge Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/service_charge.css') }}?v={{ filemtime(public_path('assets/css/employee_page/service_charge.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page" id="serviceChargeApprovalPage" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Service Charge Approval</h5>
        <small class="text-muted">Review service charge filings before approving or disapproving.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="scaSearch" class="form-control form-control-sm table-search" placeholder="Search service charge filings..." aria-label="Search service charge filings">
      </div>
    </div>
    <div class="card-body p-3">
      <div class="page-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1" for="scaStatus">Status</label>
            <select id="scaStatus" class="form-select">
              <option value="pending" selected>Pending</option>
              <option value="department_approved">Department Approved</option>
              <option value="approved">Approved</option>
              <option value="disapproved">Disapproved</option>
              <option value="cancelled">Cancelled</option>
              <option value="all">All Status</option>
            </select>
          </div>
        </div>
      </div>
      <div class="sca-table-shell">
        <div class="sca-table-viewport">
          <div class="sca-table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="scaTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th>Employee</th>
                  <th>Department</th>
                  <th>Filing Date</th>
                  <th>Payroll Period</th>
                  <th class="text-end">Amount</th>
                  <th>Status</th>
                  <th class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="scaTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade employee-filing-modal" id="scaModal" tabindex="-1" aria-labelledby="scaModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable sca-approval-dialog">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></div>
          <div>
            <h5 class="modal-title fw-semibold mb-0" id="scaModalLabel">Service Charge Approval Details</h5>
            <small>Review the filing and its payroll details before acting.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="scaDetails"></div>
      <div class="modal-footer approval-decision-footer">
        @can('employee service charge approval disapprove')
        <button type="button" class="btn btn-outline-danger approval-decision-btn approval-decision-disapprove" id="btnScaDisapprove"><i class="fas fa-ban" aria-hidden="true"></i> Disapprove</button>
        @endcan
        @can('employee service charge approval approve')
        <button type="button" class="btn btn-success approval-decision-btn approval-decision-approve" id="btnScaApprove"><i class="fas fa-check" aria-hidden="true"></i> Approve</button>
        @endcan
        <button type="button" class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.pageConfig = {
  routes: {
    list: @json(route('employee_page.approval.service_charge.list')),
    show: @json(route('employee_page.approval.service_charge.show', ['serviceCharge' => '__ID__'])),
    approve: @json(route('employee_page.approval.service_charge.approve', ['serviceCharge' => '__ID__'])),
    disapprove: @json(route('employee_page.approval.service_charge.disapprove', ['serviceCharge' => '__ID__']))
  },
  csrfToken: @json(csrf_token()),
  permissions: {
    approve: @json(auth()->user()?->can('employee service charge approval approve') ?? false),
    disapprove: @json(auth()->user()?->can('employee service charge approval disapprove') ?? false)
  }
};
</script>
<script src="{{ asset('js/employee_page/approval/service_charge/service_charge.js') }}?v={{ filemtime(public_path('js/employee_page/approval/service_charge/service_charge.js')) }}"></script>
@endpush
