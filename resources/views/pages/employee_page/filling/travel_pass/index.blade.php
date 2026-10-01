@extends('layouts.app')
@section('title','Travel Pass')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travel.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
<style>
#tpModal .modal-body .passenger-section { background: #f8fafc; border-radius: 12px; padding: 16px; margin-top: 12px; border: 1px solid #e9ecef; }
#tpModal .modal-body .passenger-section h6 { font-weight: 700; color: #344054; margin-bottom: 12px; }
#tpModal .modal-body .passenger-table-wrap { overflow-x: auto; }
#tpModal .modal-body .passenger-table-wrap table { min-width: 650px; }
#tpModal .modal-body .passenger-table-wrap table th { white-space: nowrap; }
#tpModal .modal-body .passenger-table-wrap table td { vertical-align: middle; }
.empty-state { text-align: center; padding: 40px 20px; color: #6c757d; }
.empty-state i { font-size: 48px; color: #dee2e6; margin-bottom: 12px; display: block; }
</style>
@endpush
@section('content')
<div class="page-section employee-filing-page employee-filing-list-page" id="employeeTravel" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Travel Pass Filing</h5>
                <small class="text-muted">File a travel pass. The configured Branch and Department Approver is resolved automatically.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input
                    type="text"
                    id="tpSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search travel pass..."
                >

                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#tpModal">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
            </div>
        </div>

        <div class="card-body p-3">
            <div class="employee-filing-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpDateFrom">Travel Date From</label>
                        <input type="date" class="form-control" id="tpDateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpDateTo">To</label>
                        <input type="date" class="form-control" id="tpDateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>
            <div class="employee-filing-table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="tpTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th width="70">No.</th>
                                    <th width="130">Date</th>
                                    <th>Driver</th>
                                    <th width="190">Vehicle &amp; Plate #</th>
                                    <th>Department Approver</th>
                                    <th width="120">Status</th>
                                    <th width="140" class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="tpTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="tpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="tpForm">
            @csrf
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-car-front"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold">New Travel Pass</h5>
                        <small>Fill in travel and passenger details.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="filing-form-section">
                    <div class="filing-section-title">Travel Details</div>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Employee</label>
                        <input class="form-control" readonly value="{{ $employee->full_name }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Company / Branch</label>
                        <input class="form-control" readonly value="{{ $employee->branchDetail?->name }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Position</label>
                        <input class="form-control" readonly value="{{ $employee->position?->title }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Travel Date</label>
                        <input type="date" class="form-control" name="travel_date" id="tpTravelDate" value="{{ now()->format('Y-m-d') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Department Approver</label>
                        <input type="hidden" id="tpEmployee" value="{{ $employee->id }}">
                        <div class="department-approver-preview" data-department-approver data-department-approver-type="travel_pass" data-employee-selector="#tpEmployee" data-from-selector="#tpTravelDate" data-to-selector="#tpTravelDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                            <div class="small text-muted" data-approver-mode></div>
                            <div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
                        </div>
                        <input type="hidden" name="department_approver_employee_id" id="tpDepartmentApproverId">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Driver</label>
                        <select class="form-select" id="tpDriverEmployee" name="driver_employee_id" required>
                            <option value="">Select driver</option>
                            @foreach($employees as $driver)
                            <option value="{{ $driver->id }}">{{ $driver->full_name }}{{ $driver->position?->title ? ' - '.$driver->position->title : '' }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" id="tpDriverName" name="driver">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Vehicle &amp; Plate #</label>
                        <input class="form-control" name="vehicle_plate" placeholder="e.g. Toyota - ABC 123" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Time In</label>
                        <input type="time" class="form-control" name="time_in" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Time Out</label>
                        <input type="time" class="form-control" name="time_out" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Purpose</label>
                        <textarea class="form-control" name="purpose" placeholder="State the purpose of travel" rows="3" required></textarea>
                    </div>
                </div>
                </div>

                <div class="passenger-section">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0"><i class="bi bi-people me-1"></i> Passengers</h6>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="addPassenger">
                            <i class="bi bi-plus-lg me-1"></i> Add Passenger
                        </button>
                    </div>
                    <div class="passenger-table-wrap">
                        <table class="table table-bordered mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width:220px">Passenger</th>
                                    <th style="min-width:140px">Position</th>
                                    <th style="min-width:140px">Signature</th>
                                    <th style="width:60px" class="text-center"></th>
                                </tr>
                            </thead>
                            <tbody id="passengers"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Cancel</button>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi bi-send me-1"></i> Submit
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
@push('scripts')
<script>
window.travelPassConfig = {
    list: @json(route('employee_page.filling.travel_pass.list')),
    store: @json(route('employee_page.filling.travel_pass.store')),
    print: @json(route('employee_page.filling.travel_pass.print', ['id' => '__ID__'])),
    employeeId: @json((int) $employee->id),
    employees: @json($passengerOptions),
    csrf: @json(csrf_token())
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/travel_pass/travel_pass.js') }}?v={{ filemtime(public_path('js/employee_page/filling/travel_pass/travel_pass.js')) }}"></script>
@endpush
