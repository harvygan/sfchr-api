@extends('layouts.app')

@section('title', 'Travel Order')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/travelorder.css') }}">
@endpush

@section('content')
<div class="page-section" id="travelorder" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Travel Order</h5>
        <small class="text-muted"> Travel order transaction.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end to-toolbar">
        <button class="btn btn-primary" type="button" id="btnOpenToModal">
          <i class="bi bi-plus-lg"></i> Add New
        </button>

        <input
          type="text"
          id="toSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search Employee Name"
        >
      </div>
    </div>

    <div class="card-body p-3">
      @php $today = date('Y-m-d'); @endphp

      <div class="to-filters">
        <div class="to-row">
          <div class="filter-item">
            <label class="form-label mb-1">From</label>
            <input type="date" id="toFrom" class="form-control" value="{{ $today }}">
          </div>

          <div class="filter-item">
            <label class="form-label mb-1">To</label>
            <input type="date" id="toTo" class="form-control" value="{{ $today }}">
          </div>

          <div class="filter-item filter-note-wrap">
            <label class="form-label mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="small text-muted filter-note-text">
              Auto-loads on date change.
            </div>
          </div>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 travelTable" id="toTable">
              <thead>
                <tr>
                  <th class="col-no">No.</th>
                  <th class="col-name">Name</th>
                  <th class="col-filing-date">Filing Date</th>
                  <th class="col-date">Date From</th>
                  <th class="col-date">Date To</th>
                  <th>Allowance</th>
                  <th>Applied</th>
                  <th class="col-status">Status</th>
                  <th class="col-action text-end">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="toTable"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="toModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="toForm" class="modal-content travel-modal-content">
      @csrf
      <input type="hidden" name="id" id="to_id">
      <input type="hidden" name="employee_id" id="to_employee_id">
      <input type="hidden" id="picker_target">

      <div class="modal-header travel-modal-header">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-route me-2 text-primary"></i>
            <span id="toModalTitle">Add Travel Order</span>
          </h5>
          <small class="text-muted">Fill in the travel order details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body travel-modal-body">
        <div class="travel-panel">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Date</label>
              <input type="date" class="form-control" name="filing_date" id="to_filing_date" required>
            </div>

            <div class="col-md-8">
              <label class="form-label">Employee</label>
              <div class="input-group">
                <input type="text" class="form-control" id="to_name" placeholder="Select employee..." readonly required>
                <button class="btn btn-outline-secondary" type="button" id="btnPickEmployeeTO">
                  <i class="fas fa-search"></i>
                </button>
                <button class="btn btn-outline-danger" type="button" id="btnClearEmployeeTO">
                  <i class="bi bi-x-lg"></i>
                </button>
              </div>
            </div>

            <div class="col-md-12">
              <label class="form-label">Purpose</label>
              <textarea class="form-control" name="purpose" id="to_purpose" placeholder="Purpose..." required></textarea>
            </div>

            <div class="col-md-6">
              <label class="form-label">From Date</label>
              <input type="date" class="form-control" name="date_from" id="to_date_from" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">To Date</label>
              <input type="date" class="form-control" name="date_to" id="to_date_to" required>
            </div>

            <div class="col-12">
              <hr class="my-2">
              <label class="form-label fw-semibold">Hour (24-Hour Format)</label>
            </div>

            <div class="col-md-3">
              <label class="form-label">AM IN</label>
              <input type="time" class="form-control" name="am_in" id="to_am_in" required>
            </div>

            <div class="col-md-3">
              <label class="form-label">AM OUT</label>
              <input type="time" class="form-control" name="am_out" id="to_am_out" required>
            </div>

            <div class="col-md-3">
              <label class="form-label">PM IN</label>
              <input type="time" class="form-control" name="pm_in" id="to_pm_in" required>
            </div>

            <div class="col-md-3">
              <label class="form-label">PM OUT</label>
              <input type="time" class="form-control" name="pm_out" id="to_pm_out" required>
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold">Department Approver</label>
              <input type="hidden" name="checked_by_id" id="to_checked_by_id">
              <input type="hidden" name="department_approver_employee_id" id="to_department_approver_employee_id">
              <div class="department-approver-preview" data-department-approver data-department-approver-type="travel_order" data-employee-selector="#to_employee_id" data-from-selector="#to_date_from" data-to-selector="#to_date_to" data-preview-route="{{ route('approval.department-approver-preview') }}">
                <div class="small text-muted" data-approver-mode></div>
                <div class="form-control-plaintext" data-approver-display>Select an employee and date range to resolve the Department approver.</div>
                <select class="form-select" data-approver-fallback style="display:none"></select>
              </div>
            </div>

            <div class="col-md-6">
              <label class="form-label">Approved By Manager / GM</label>
              <div class="input-group">
                <input type="hidden" name="approved_by_id" id="to_approved_by_id">
                <input type="text" class="form-control" id="to_approved_by" placeholder="Select employee..." readonly>
                <button class="btn btn-outline-secondary" type="button" id="btnPickApprovedByTO">
                  <i class="fas fa-search"></i>
                </button>
                <button class="btn btn-outline-danger" type="button" id="btnClearApprovedByTO">
                  <i class="bi bi-x-lg"></i>
                </button>
              </div>
            </div>

            <div class="col-12">
              <hr class="my-2">
              <label class="form-label fw-semibold">Travel / Field Work Allowance</label>
              <div class="small text-muted mb-2">
                Travel Order / Field Work allowance will be added to payroll only after the Travel Order is approved.
              </div>
            </div>

            <div class="col-md-4">
              <label class="form-label">Per diem allowance?</label>
              <select class="form-select travel-allowance-input" name="is_payrollable" id="to_is_payrollable">
                <option value="0">No</option>
                <option value="1">Yes</option>
              </select>
            </div>

            <div class="col-md-4 travel-allowance-field">
              <label class="form-label">Allowance Type</label>
              <select class="form-select travel-allowance-input" name="allowance_type" id="to_allowance_type">
                <option value="none">None</option>
                <option value="fixed">Fixed</option>
                <option value="per_day">Per Day</option>
                <option value="per_travel_order">Per Travel Order</option>
                <option value="custom">Custom</option>
              </select>
            </div>

            <div class="col-md-4 travel-allowance-field">
              <label class="form-label">Allowance Rate</label>
              <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_rate" id="to_allowance_rate" value="0">
            </div>

            <div class="col-md-4 travel-allowance-field">
              <label class="form-label">Allowance Days</label>
              <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_days" id="to_allowance_days">
            </div>

            <div class="col-md-4 travel-allowance-field">
              <label class="form-label">Allowance Amount</label>
              <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_amount" id="to_allowance_amount" value="0">
            </div>

            <div class="col-md-4 travel-allowance-field">
              <label class="form-label">Allowance Remarks</label>
              <input type="text" maxlength="1000" class="form-control travel-allowance-input" name="allowance_remarks" id="to_allowance_remarks">
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer travel-modal-footer">
        <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
          Cancel
        </button>
        <button type="submit" class="btn btn-primary modal-btn" id="toModalSubmit">
          <i class="fas fa-save me-1"></i> Save
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="employeePickerModalTO" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select employee</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="employeeFilterBranchTO">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="employeeFilterDepartmentTO">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="employeePickerSearchTO"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeePickerTableTO">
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
        index: @json(route('transaction.dtr_filling.travel_order.index')),
        load: @json(route('transaction.dtr_filling.travel_order.load')),
        employees: @json(route('transaction.dtr_filling.travel_order.employees')),
        show: @json(route('transaction.dtr_filling.travel_order.show', ['id' => '__ID__'])),
        store: @json(route('transaction.dtr_filling.travel_order.store')),
        delete: @json(route('transaction.dtr_filling.travel_order.delete'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transaction travel order') ?? false),
        download: false,
        create: @json(auth()->user()?->can('store transaction travel order') ?? false),
        edit: @json(auth()->user()?->can('store transaction travel order') ?? false),
        delete: @json(auth()->user()?->can('deleteBatch transaction travel order') ?? false)
    }
};
</script>
<script src="{{ asset('js/transaction/dtr_filling/travel_order.js') }}"></script>
@endpush
