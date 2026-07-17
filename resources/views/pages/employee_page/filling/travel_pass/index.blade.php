@extends('layouts.app')
@section('title','Travel Pass')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travel.css') }}">
<style>
#tpModal .modal-body .passenger-section { background: #f8fafc; border-radius: 12px; padding: 16px; margin-top: 12px; border: 1px solid #e9ecef; }
#tpModal .modal-body .passenger-section h6 { font-weight: 700; color: #344054; margin-bottom: 12px; }
#tpModal .modal-body .passenger-table-wrap { overflow-x: auto; }
#tpModal .modal-body .passenger-table-wrap table { min-width: 820px; }
#tpModal .modal-body .passenger-table-wrap table th { white-space: nowrap; }
#tpModal .modal-body .passenger-table-wrap table td { vertical-align: middle; }
.travel-allowance-section { background: #f8fafc; border-radius: 12px; padding: 16px; margin-top: 12px; border: 1px solid #e9ecef; }
.travel-allowance-section h6 { font-weight: 700; color: #344054; margin-bottom: 2px; }
.empty-state { text-align: center; padding: 40px 20px; color: #6c757d; }
.empty-state i { font-size: 48px; color: #dee2e6; margin-bottom: 12px; display: block; }
</style>
@endpush
@section('content')
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-0 fw-semibold">Travel Pass Filing</h5>
            <small class="text-muted">File a travel pass and select the Operations Manager who will approve it.</small>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#tpModal">
            <i class="bi bi-plus-lg me-1"></i> Add Travel Pass
        </button>
    </div>
    <div class="card-body p-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 w-100" id="tpTable">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Driver</th>
                        <th>Vehicle &amp; Plate #</th>
                        <th>Operations Manager</th>
                        <th>Allowance</th>
                        <th>Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="tpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="tpForm">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold">
                        <i class="bi bi-car-front me-2 text-primary"></i>
                        New Travel Pass
                    </h5>
                    <small class="text-muted">Fill in travel and passenger details</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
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
                        <input type="date" class="form-control" name="travel_date" value="{{ now()->format('Y-m-d') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Operations Manager</label>
                        <select class="form-select" id="tpOperationsManager" name="operations_manager_employee_id" required>
                            <option value="">Select manager</option>
                            @foreach($managers as $m)
                            @continue((int) $m->id === (int) $employee->id)
                            <option value="{{ $m->id }}">{{ $m->full_name }}{{ $m->position?->title ? ' - '.$m->position->title : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Driver</label>
                        <select class="form-select" id="tpDriverEmployee" name="driver_employee_id" required>
                            <option value="">Select driver</option>
                            @foreach($employees as $driver)
                            @continue((int) $driver->id === (int) $employee->id)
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
                        <label class="form-label fw-semibold">Time Out</label>
                        <input type="time" class="form-control" name="time_out" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Time In</label>
                        <input type="time" class="form-control" name="time_in" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Purpose</label>
                        <textarea class="form-control" name="purpose" placeholder="State the purpose of travel" rows="3" required></textarea>
                    </div>
                </div>

                <div class="travel-allowance-section">
                    <div class="d-flex align-items-start gap-2 mb-3">
                        <i class="bi bi-cash-coin text-success fs-5"></i>
                        <div>
                            <h6>Travel / Field Work Allowance</h6>
                            <small class="text-muted">Allowance is added to payroll only after this Travel Pass is approved.</small>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Payrollable Allowance?</label>
                            <select class="form-select travel-allowance-input" name="is_payrollable" id="tpIsPayrollable">
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
                        </div>
                        <div class="col-md-4 travel-allowance-field">
                            <label class="form-label fw-semibold">Allowance Type</label>
                            <select class="form-select travel-allowance-input" name="allowance_type" id="tpAllowanceType">
                                <option value="none">None</option>
                                <option value="fixed">Fixed</option>
                                <option value="per_day">Per Day</option>
                                <option value="per_travel_order">Per Travel Pass</option>
                                <option value="custom">Custom</option>
                            </select>
                        </div>
                        <div class="col-md-4 travel-allowance-field">
                            <label class="form-label fw-semibold">Allowance Rate</label>
                            <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_rate" id="tpAllowanceRate" value="0">
                        </div>
                        <div class="col-md-4 travel-allowance-field">
                            <label class="form-label fw-semibold">Allowance Days</label>
                            <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_days" id="tpAllowanceDays">
                        </div>
                        <div class="col-md-4 travel-allowance-field">
                            <label class="form-label fw-semibold">Allowance Amount</label>
                            <input type="number" step="0.01" min="0" class="form-control travel-allowance-input" name="allowance_amount" id="tpAllowanceAmount" value="0" readonly>
                        </div>
                        <div class="col-md-4 travel-allowance-field">
                            <label class="form-label fw-semibold">Allowance Remarks</label>
                            <input type="text" class="form-control" name="allowance_remarks" id="tpAllowanceRemarks" maxlength="1000">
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
                                    <th style="min-width:220px">Employee</th>
                                    <th style="min-width:180px">Name</th>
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
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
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
<script src="{{ asset('js/employee_page/filling/travel_pass/travel_pass.js') }}"></script>
@endpush
