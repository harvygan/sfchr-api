@extends('layouts.app')

@section('title', 'Travel Order')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travel.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-page" id="employeeTravel" role="tabpanel">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Travel Order</h5>
        <small class="text-muted">Manage employee travel orders and work schedule entries.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input
          type="text"
          id="travelSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search travel order..."
        >

        <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddTravel">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="travel-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Filing Date From</label>
            <input type="date" class="form-control" id="dateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="travelTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Name</th>
              <th width="130">Filing Date</th>
              <th width="100" class="text-center">AM In</th>
              <th width="100" class="text-center">AM Out</th>
              <th width="100" class="text-center">PM In</th>
              <th width="100" class="text-center">PM Out</th>
              <th width="150">Allowance</th>
              <th width="100">Applied</th>
              <th>Status</th>
              <th width="190" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<div class="modal fade employee-filing-modal" id="travelModal" tabindex="-1" aria-labelledby="travelModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <form id="travelForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="travel_id">

      <div class="modal-header">
        <div class="travel-modal-title">
          <div class="travel-modal-title-icon">
            <i class="bi bi-airplane"></i>
          </div>
          <div>
            <h4 class="modal-title fw-semibold mb-0" id="travelModalLabel">Travel Order</h4>
            <small>Create or update a travel order record.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="travel-layout">
          <div class="travel-stack">
            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-clock-history"></i>
                </div>
                <div>
                  <h6>Time Schedule</h6>
                  <small>Daily time entries reflected to DTR</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="travel-inline-note">
                  <span class="travel-pill">24-hour format</span>
                  <span class="travel-note">Entered time will reflect to your DTR</span>
                </div>

                <div class="travel-time-box">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">AM In</label>
                      <input type="time" class="form-control" name="am_in" id="am_in" value="08:00" required>
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">AM Out</label>
                      <input type="time" class="form-control" name="am_out" id="am_out" value="12:00" required>
                    </div>
                  </div>
                </div>

                <div class="travel-time-box">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">PM In</label>
                      <input type="time" class="form-control" name="pm_in" id="pm_in" value="13:00" required>
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">PM Out</label>
                      <input type="time" class="form-control" name="pm_out" id="pm_out" value="17:00" required>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-person-check"></i>
                </div>
                <div>
                  <h6>Approval Routing</h6>
                  <small>Assign checkers and approvers</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="travel-approver-grid">
                  <div class="travel-input-block">
                    <label class="form-label">Checked By Department Approver</label>
                    <div class="input-group travel-picker-group" style="display:none">
                      <input type="hidden" name="checked_by_id" id="checked_by_id">
                      <input type="text" class="form-control" name="checked_by" id="checked_by" placeholder="Select employee..." readonly>
                      <button class="btn btn-outline-primary" type="button" id="btnPickCheckedBy">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearCheckedBy">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                    <div class="department-approver-preview" data-department-approver data-department-approver-type="travel_order" data-employee-selector="#departmentApproverEmployee" data-from-selector="#travel_from" data-to-selector="#travel_to" data-preview-route="{{ route('approval.department-approver-preview') }}">
                      <input type="hidden" id="departmentApproverEmployee" value="{{ auth()->user()?->employee_id }}"><input type="hidden" name="department_approver_employee_id"><div class="small text-muted" data-approver-mode></div><div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
                    </div>
                  </div>

                  <div class="travel-input-block">
                    <label class="form-label">Approved By Manager / GM</label>
                    <div class="input-group travel-picker-group">
                      <input type="hidden" name="approved_by_id" id="approved_by_id">
                      <input type="text" class="form-control" name="approved_by" id="approved_by" placeholder="Select employee..." readonly>
                      <button class="btn btn-outline-primary" type="button" id="btnPickApprovedBy">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearApprovedBy">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="travel-stack">
            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-person-badge"></i>
                </div>
                <div>
                  <h6>Basic Information</h6>
                  <small>Employee and filing details</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="row g-3">
                  <div class="col-lg-4">
                    <label class="form-label">Date</label>
                    <input type="date" class="form-control" name="filing_date" id="filing_date" value="{{ now()->format('Y-m-d') }}" required>
                  </div>

                  <div class="col-lg-8">
                    <label class="form-label">Name</label>
                    <input type="text" class="form-control" name="employee_name" id="employee_name" value="{{ $employeeName }}" readonly>
                  </div>
                </div>
              </div>
            </div>

            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-file-earmark-text"></i>
                </div>
                <div>
                  <h6>Travel Details</h6>
                  <small>Purpose and travel date range</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="row g-3">
                  <div class="col-12">
                    <label class="form-label">Purpose</label>
                    <textarea class="form-control" rows="3" name="purpose" id="purpose" placeholder="Enter purpose of travel" required></textarea>
                  </div>

                  <div class="col-12">
                    <div class="travel-date-grid">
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

            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-cash-coin"></i>
                </div>
                <div>
                  <h6>Travel / Field Work Allowance</h6>
                  <small>Allowance is added to payroll only after approval</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label">Per diem allowance?</label>
                    <select class="form-select travel-allowance-input" name="is_payrollable" id="is_payrollable">
                      <option value="0">No</option>
                      <option value="1">Yes</option>
                    </select>
                  </div>

                  <div class="col-md-6 travel-allowance-field">
                    <label class="form-label">Allowance Type</label>
                    <select class="form-select travel-allowance-input" name="allowance_type" id="allowance_type">
                      <option value="none">None</option>
                      <option value="fixed">Fixed</option>
                      <option value="per_day">Per Day</option>
                      <option value="per_travel_order">Per Travel Order</option>
                      <option value="custom">Custom</option>
                    </select>
                  </div>

                  <div class="col-md-6 travel-allowance-field">
                    <label class="form-label">Allowance Rate</label>
                    <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_rate" id="allowance_rate" value="0">
                  </div>

                  <div class="col-md-6 travel-allowance-field">
                    <label class="form-label">Allowance Days</label>
                    <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_days" id="allowance_days">
                  </div>

                  <div class="col-md-6 travel-allowance-field">
                    <label class="form-label">Allowance Amount</label>
                    <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_amount" id="allowance_amount" value="0">
                  </div>

                  <div class="col-md-6 travel-allowance-field">
                    <label class="form-label">Allowance Remarks</label>
                    <input type="text" maxlength="1000" class="form-control travel-allowance-input" name="allowance_remarks" id="allowance_remarks">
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

        <button type="button" class="btn btn-light border modal-btn" id="btnNewTravel">
          <i class="bi bi-arrow-clockwise"></i> Reset
        </button>

        <button type="submit" class="btn btn-primary modal-btn" id="btnSaveTravel">
          <i class="bi bi-send me-1"></i> Submit
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade employee-filing-modal" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header">
        <div class="filing-modal-title">
          <div class="filing-modal-title-icon"><i class="bi bi-people"></i></div>
          <div>
            <h5 class="modal-title fw-bold mb-0">Employee List</h5>
            <small class="text-muted">Choose employee for checked by / approved by</small>
          </div>
        </div>

        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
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
            <input type="text" id="employeeModalSearch" class="form-control form-control-sm table-search" placeholder="Search employee...">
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

<div class="modal fade employee-filing-modal" id="itineraryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div class="travel-modal-title">
          <div class="travel-modal-title-icon">
            <i class="bi bi-map"></i>
          </div>
          <div>
            <h4 class="modal-title fw-semibold mb-0">Travel Itinerary</h4>
            <small>Manage destination, schedule, transportation, and allowance details.</small>
          </div>
        </div>

        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" id="itinerary_travel_order_id">

        <div class="travel-card">
          <div class="travel-card-head">
            <div class="travel-card-head-icon">
              <i class="bi bi-list-ul"></i>
            </div>
            <div class="flex-grow-1">
              <h6>Travel Itinerary Entries</h6>
              <small>Add the places visited, time movement, transportation, and total amount.</small>
            </div>

            <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" id="btnAddItineraryRow">
             <i class="bi bi-plus-lg fs-6 me-1"></i> Add
            </button>
          </div>

          <div class="travel-card-body">
            <div class="travel-itinerary-table-wrap">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="itineraryTable">
                  <thead class="table-light text-uppercase small">
                    <tr>
                      <th>Travel Date</th>
                      <th>Place Visited</th>
                      <th>Departure</th>
                      <th>Arrival</th>
                      <th>Means of Transportation</th>
                      <th>Transportation</th>
                      <th>Daily Allowance</th>
                      <th>Total Amount</th>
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

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade employee-filing-modal" id="itineraryEntryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <form id="itineraryEntryForm" class="modal-content">
      @csrf
      <input type="hidden" id="itinerary_id" name="itinerary_id">

      <div class="modal-header">
        <div class="travel-modal-title">
          <div class="travel-modal-title-icon">
            <i class="bi bi-geo-alt"></i>
          </div>
          <div>
            <h4 class="modal-title fw-semibold mb-0">Travel Itinerary Entry</h4>
            <small>Add or update a single itinerary detail.</small>
          </div>
        </div>

        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="travel-entry-grid">
          <div>
            <label class="form-label">Travel Date</label>
            <input type="date" class="form-control" name="datetravel" id="datetravel" required>
          </div>

          <div>
            <label class="form-label">Place Visited</label>
            <input type="text" class="form-control" name="placevisit" id="placevisit" required>
          </div>

          <div>
            <label class="form-label">Departure</label>
            <input type="time" class="form-control" name="departime" id="departime">
          </div>

          <div>
            <label class="form-label">Arrival</label>
            <input type="time" class="form-control" name="arrivaltime" id="arrivaltime">
          </div>

          <div>
            <label class="form-label">Means of Transportation</label>
            <input type="text" class="form-control" name="meanstransport" id="meanstransport">
          </div>

          <div>
            <label class="form-label">Transportation</label>
            <input type="number" step="0.01" min="0" class="form-control" name="transportation" id="transportation">
          </div>

          <div>
            <label class="form-label">Daily Allowance</label>
            <input type="number" step="0.01" min="0" class="form-control" name="allowance" id="allowance">
          </div>

          <div>
            <label class="form-label">Total Amount</label>
            <input type="number" step="0.01" min="0" class="form-control" name="totalamnt" id="totalamnt">
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Cancel
        </button>

        <button type="submit" class="btn btn-primary modal-btn">
          <i class="bi bi-send me-1"></i> Submit
        </button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('employee_page.filling.travel_order.list')),
        store: @json(route('employee_page.filling.travel_order.store')),
        show: @json(route('employee_page.filling.travel_order.show', ['id' => '__ID__'])),
        destroy: @json(route('employee_page.filling.travel_order.destroy', ['id' => '__ID__'])),
        employees: @json(route('employee_page.filling.travel_order.employees')),
        itineraries: @json(route('employee_page.filling.travel_order.itineraries', ['id' => '__ID__'])),
        itineraryStore: @json(route('employee_page.filling.travel_order.itineraries.store', ['id' => '__ID__'])),
        itineraryDestroy: @json(route('employee_page.filling.travel_order.itineraries.destroy', ['id' => '__ID__', 'itineraryId' => '__ITEM__'])),
        print: @json(route('employee_page.filling.travel_order.print', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('employee filling travel order')),
        create: @json(auth()->user()?->can('employee filling travel order')),
        edit: @json(auth()->user()?->can('employee filling travel order')),
        delete: @json(auth()->user()?->can('employee filling travel order')),
        download: @json(auth()->user()?->can('employee filling travel order'))
    },
    defaults: {
        today: @json(now()->format('Y-m-d')),
        monthStart: @json(now()->startOfMonth()->format('Y-m-d')),
        employeeName: @json($employeeName ?? ''),
        amIn: '08:00',
        amOut: '12:00',
        pmIn: '13:00',
        pmOut: '17:00'
    }
};
</script>
<script src="{{ asset('js/employee_page/filling/travel_order/travel_order.js') }}?v={{ filemtime(public_path('js/employee_page/filling/travel_order/travel_order.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/travel_order/travel_order_print.js') }}"></script>
@endpush
