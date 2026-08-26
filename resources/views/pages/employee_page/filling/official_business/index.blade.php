@extends('layouts.app')

@section('title', 'Official Business')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/officialbusiness.css') }}?v={{ filemtime(public_path('assets/css/employee_page/officialbusiness.css')) }}">
@endpush

@section('content')
<div class="page-section" id="employeeOB" role="tabpanel">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Official Business</h5>
        <small class="text-muted">Manage official business requests and reflected DTR hours.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input
          type="text"
          id="obSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search official business..."
        >

        @can('employee filling official business')
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddOB">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">
      <div class="ob-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Filing Date From</label>
            <input type="date" class="form-control" id="dateFrom" value="{{ now()->format('Y-m-01') }}">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="obTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Name</th>
              <th width="130">Filing Date</th>
              <th width="100" class="text-center">AM In</th>
              <th width="100" class="text-center">AM Out</th>
              <th width="100" class="text-center">PM In</th>
              <th width="100" class="text-center">PM Out</th>
              <th>Status</th>
              <th width="140" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<div class="modal fade" id="obModal" tabindex="-1" aria-labelledby="obModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="obForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="ob_id">

      <div class="modal-header">
        <div class="ob-modal-title">
          <div class="ob-modal-title-icon">
            <i class="bi bi-briefcase"></i>
          </div>
          <div>
            <h4 class="modal-title fw-semibold mb-0" id="obModalLabel">Official Business</h4>
            <small>Create or update an official business record.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="ob-layout">

          <div class="ob-stack">
            <div class="ob-card">
              <div class="ob-card-head">
                <div class="ob-card-head-icon">
                  <i class="bi bi-person-badge"></i>
                </div>
                <div>
                  <h6>Basic Information</h6>
                  <small>Employee, approving employee, and filing details</small>
                </div>
              </div>

              <div class="ob-card-body">
                <div class="row g-3">
                  <div class="col-lg-4">
                    <label class="form-label">Filing Date</label>
                    <input type="date" class="form-control" name="filing_date" id="filing_date" value="{{ now()->format('Y-m-d') }}" required>
                  </div>

                  <div class="col-lg-8">
                    <label class="form-label">Employee</label>
                    <input type="text" class="form-control" name="employee_name" id="employee_name" value="{{ $employeeName }}" readonly>
                  </div>

                  <div class="col-12">
                    <label class="form-label">Approved By</label>
                    <div class="input-group ob-picker-group" style="display:none">
                      <input type="hidden" name="noted_by_id" id="noted_by_id" value="{{ $supervisorId ?? '' }}">
                      <input type="text" class="form-control" name="noted_by" id="noted_by" value="{{ $supervisorName ?? '' }}" placeholder="Select employee..." readonly required>
                      <button class="btn btn-outline-primary" type="button" id="btnPickNotedBy">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearNotedBy">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                    <div class="department-approver-preview" data-department-approver data-department-approver-type="official_business" data-employee-selector="#departmentApproverEmployee" data-from-selector="#travel_from" data-to-selector="#travel_to" data-preview-route="{{ route('approval.department-approver-preview') }}">
                      <input type="hidden" id="departmentApproverEmployee" value="{{ auth()->user()?->employee_id }}">
                      <input type="hidden" name="department_approver_employee_id">
                      <div class="small text-muted" data-approver-mode></div><div class="form-control-plaintext" data-approver-display>Resolving Department approver…</div><select class="form-select" data-approver-fallback style="display:none"></select>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="ob-card">
              <div class="ob-card-head">
                <div class="ob-card-head-icon">
                  <i class="bi bi-clock-history"></i>
                </div>
                <div>
                  <h6>Hour Schedule</h6>
                  <small>24-hour time entries for reflected DTR</small>
                </div>
              </div>

              <div class="ob-card-body">
                <div class="ob-inline-note">
                  <span class="ob-pill">24-hour format</span>
                  <span class="ob-note">Entered time will reflect to your DTR</span>
                </div>

                <div class="ob-hour-grid">
                  <div class="ob-time-box">
                    <label class="form-label">AM IN</label>
                    <input type="time" class="form-control" name="am_in" id="am_in" value="08:00" required>
                  </div>
                  <div class="ob-time-box">
                    <label class="form-label">AM OUT</label>
                    <input type="time" class="form-control" name="am_out" id="am_out" value="12:00" required>
                  </div>
                  <div class="ob-time-box">
                    <label class="form-label">PM IN</label>
                    <input type="time" class="form-control" name="pm_in" id="pm_in" value="13:00" required>
                  </div>
                  <div class="ob-time-box">
                    <label class="form-label">PM OUT</label>
                    <input type="time" class="form-control" name="pm_out" id="pm_out" value="17:00" required>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="ob-stack">
            <div class="ob-card">
              <div class="ob-card-head">
                <div class="ob-card-head-icon">
                  <i class="bi bi-file-earmark-text"></i>
                </div>
                <div>
                  <h6>Official Business Details</h6>
                  <small>Purpose, destination and date range</small>
                </div>
              </div>

              <div class="ob-card-body">
                <div class="row g-3">
                  <div class="col-12">
                    <label class="form-label">Purpose</label>
                    <textarea class="form-control" rows="3" name="purpose" id="purpose" placeholder="Enter purpose" required></textarea>
                  </div>

                  <div class="col-md-6">
                    <label class="form-label">Destination From</label>
                    <input type="text" class="form-control" name="destination_from" id="destination_from" placeholder="Starting point" required>
                  </div>

                  <div class="col-md-6">
                    <label class="form-label">Destination To</label>
                    <input type="text" class="form-control" name="destination" id="destination" placeholder="Destination" required>
                  </div>

                  <div class="col-12">
                    <div class="ob-date-grid">
                      <div>
                        <label class="form-label">Date From</label>
                        <input type="date" class="form-control" name="travel_from" id="travel_from" value="{{ now()->format('Y-m-d') }}" required>
                      </div>

                      <div>
                        <label class="form-label">Date To</label>
                        <input type="date" class="form-control" name="travel_to" id="travel_to" value="{{ now()->format('Y-m-d') }}" required>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="ob-card">
              <div class="ob-card-head">
                <div class="ob-card-head-icon">
                  <i class="bi bi-cash-coin"></i>
                </div>
                <div>
                  <h6>Per diem allowance</h6>
                  <small>Added to payroll after Official Business approval</small>
                </div>
              </div>

              <div class="ob-card-body">
                <div class="row g-3">
                  <div class="col-md-4">
                    <label class="form-label">Per diem allowance?</label>
                    <select class="form-select ob-allowance-input" name="is_payrollable" id="obIsPayrollable">
                      <option value="0">No</option>
                      <option value="1">Yes</option>
                    </select>
                  </div>
                  <div class="col-md-4 ob-allowance-field">
                    <label class="form-label">Allowance Type</label>
                    <select class="form-select ob-allowance-input" name="allowance_type" id="obAllowanceType">
                      <option value="none">None</option>
                      <option value="fixed">Fixed</option>
                      <option value="per_day">Per Day</option>
                      <option value="custom">Custom</option>
                    </select>
                  </div>
                  <div class="col-md-4 ob-allowance-field">
                    <label class="form-label">Allowance Rate</label>
                    <input type="number" step="0.01" min="0" class="form-control ob-allowance-input" name="allowance_rate" id="obAllowanceRate" value="0">
                  </div>
                  <div class="col-md-4 ob-allowance-field">
                    <label class="form-label">Allowance Days</label>
                    <input type="number" step="0.01" min="0" class="form-control ob-allowance-input" name="allowance_days" id="obAllowanceDays">
                  </div>
                  <div class="col-md-4 ob-allowance-field">
                    <label class="form-label">Allowance Amount</label>
                    <input type="number" step="0.01" min="0" class="form-control ob-allowance-input" name="allowance_amount" id="obAllowanceAmount" value="0" readonly>
                  </div>
                  <div class="col-md-4 ob-allowance-field">
                    <label class="form-label">Allowance Remarks</label>
                    <input type="text" maxlength="1000" class="form-control ob-allowance-input" name="allowance_remarks" id="obAllowanceRemarks">
                  </div>
                </div>
              </div>
            </div>

          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Cancel
        </button>

        <button type="button" class="btn btn-light border modal-btn" id="btnNewOB">
          <i class="bi bi-arrow-clockwise"></i> Reset
        </button>

        <button type="submit" class="btn btn-primary modal-btn">
          <i class="bi bi-check2-circle"></i> Save Official Business
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0" id="employeeModalLabel">Employee List</h5>
          <small class="text-muted">Choose the approving employee</small>
        </div>

        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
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
          <table class="table table-hover align-middle w-100" id="employeeModalTable">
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
        list: @json(route('employee_page.filling.official_business.list')),
        employees: @json(route('employee_page.filling.official_business.employees')),
        store: @json(route('employee_page.filling.official_business.store')),
        show: @json(route('employee_page.filling.official_business.show', ['id' => '__ID__'])),
        delete: @json(route('employee_page.filling.official_business.delete', ['id' => '__ID__'])),
        print: @json(route('employee_page.filling.official_business.print', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee official business')),
        create: @json(auth()->user()?->can('employee filling official business')),
        edit: @json(auth()->user()?->can('employee filling official business')),
        delete: @json(auth()->user()?->can('employee filling official business')),
        download: false,
        print: @json(auth()->user()?->can('employee official business print'))
    },
    defaults: {
        today: @json(now()->format('Y-m-d')),
        monthStart: @json(now()->format('Y-m-01')),
        employeeId: @json((int) ($employeeId ?? 0)),
        employeeName: @json($employeeName ?? ''),
        supervisorId: @json($supervisorId ?? ''),
        supervisorName: @json($supervisorName ?? ''),
        amIn: '08:00',
        amOut: '12:00',
        pmIn: '13:00',
        pmOut: '17:00'
    }
};
</script>
<script src="{{ asset('js/employee_page/filling/official_business/official_business.js') }}?v={{ filemtime(public_path('js/employee_page/filling/official_business/official_business.js')) }}"></script>
@endpush
