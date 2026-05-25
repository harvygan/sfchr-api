@extends('layouts.app')

@section('title', 'Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimerequest.css') }}">

@endpush

@section('content')
<div class="page-section" id="employeeOT" role="tabpanel">

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Request</h5>
                <small class="text-muted">Manage employee overtime requests.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input
                    type="text"
                    id="otSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search overtime request..."
                >

                @can('employee filling overtime request')
                <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddOT">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
                @endcan
            </div>
        </div>

        <div class="card-body p-3">
            <div class="ot-filters">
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
                <table class="table table-hover align-middle mb-0 w-100" id="otTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">No.</th>
                            <th width="130">Filing Date</th>
                            <th width="180">Inclusive Date</th>
                            <th>Purpose</th>
                            <th width="230">Status</th>
                            <th width="170" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

</div>

@can('employee filling overtime request')
<div class="modal fade" id="otModal" tabindex="-1" aria-labelledby="otModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="otForm" class="modal-content">
            @csrf
            <input type="hidden" name="id" id="ot_id">

            <div class="modal-header">
                <div class="ot-modal-title">
                    <div class="ot-modal-title-icon">
                        <i class="bi bi-clock"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="otModalLabel">Overtime Request</h4>
                        <small>Create or update an overtime request.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="ot-layout">

                    <div class="ot-stack">
                        <div class="ot-card">
                            <div class="ot-card-head">
                                <div class="ot-card-head-icon">
                                    <i class="bi bi-clock-history"></i>
                                </div>
                                <div>
                                    <h6>Inclusive Hours</h6>
                                    <small>Covered overtime schedule</small>
                                </div>
                            </div>

                            <div class="ot-card-body">
                                <div class="ot-inline-note">
                                    <span class="ot-pill">24-hour format</span>
                                    <span class="ot-note">File intended overtime directly; no separate OT out/in log is required.</span>
                                </div>

                                <div class="ot-time-box">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">OT Start Date/Time</label>
                                            <input type="datetime-local" class="form-control" name="ot_start_at" id="ot_start_at" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">OT End Date/Time</label>
                                            <input type="datetime-local" class="form-control" name="ot_end_at" id="ot_end_at" required>
                                        </div>
                                        <div class="col-12">
                                            <div class="small text-muted">For overnight work, choose the next calendar date for the ending time.</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="ot-time-box">
                                    <div class="small text-muted mb-2">Legacy AM/PM reference times (optional)</div>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">AM In</label>
                                            <input type="time" class="form-control" name="am_in" id="am_in" value="08:00">
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">AM Out</label>
                                            <input type="time" class="form-control" name="am_out" id="am_out" value="12:00">
                                        </div>
                                    </div>
                                </div>

                                <div class="ot-time-box">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">PM In</label>
                                            <input type="time" class="form-control" name="pm_in" id="pm_in" value="13:00">
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">PM Out</label>
                                            <input type="time" class="form-control" name="pm_out" id="pm_out" value="17:00">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="ot-card">
                            <div class="ot-card-head">
                                <div class="ot-card-head-icon">
                                    <i class="bi bi-person-check"></i>
                                </div>
                                <div>
                                    <h6>Approval Routing</h6>
                                    <small>Assign employees involved in the routing</small>
                                </div>
                            </div>

                            <div class="ot-card-body">
                                <div class="ot-routing-grid">
                                    <div class="ot-input-block">
                                        <label class="form-label">Filed By</label>
                                        <div class="input-group">
                                            <input type="hidden" name="filed_by_id" id="filed_by_id" value="{{ $employeeId }}">
                                            <input type="text" class="form-control" id="filed_by" value="{{ $employeeName }}" readonly>
                                        </div>
                                    </div>

                                    <div class="ot-input-block">
                                        <label class="form-label">Immediate Superior</label>
                                        <div class="input-group ot-picker-group">
                                            <input type="hidden" name="immediate_superior_id" id="immediate_superior_id">
                                            <input type="text" class="form-control" id="immediate_superior" placeholder="Select employee..." readonly>
                                            <button class="btn btn-outline-primary" type="button" id="btnPickImmediateSuperior">
                                                <i class="bi bi-search"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" type="button" id="btnClearImmediateSuperior">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="ot-input-block">
                                        <label class="form-label">HRAD</label>
                                        <div class="input-group ot-picker-group">
                                            <input type="hidden" name="hrad_id" id="hrad_id">
                                            <input type="text" class="form-control" id="hrad" placeholder="Select employee..." readonly>
                                            <button class="btn btn-outline-primary" type="button" id="btnPickHrad">
                                                <i class="bi bi-search"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" type="button" id="btnClearHrad">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="ot-input-block">
                                        <label class="form-label">Approved By</label>
                                        <div class="input-group ot-picker-group">
                                            <input type="hidden" name="approved_by_id" id="approved_by_id">
                                            <input type="text" class="form-control" id="approved_by" placeholder="Select employee..." readonly>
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

                    <div class="ot-stack">
                        <div class="ot-card">
                            <div class="ot-card-head">
                                <div class="ot-card-head-icon">
                                    <i class="bi bi-person-badge"></i>
                                </div>
                                <div>
                                    <h6>Basic Information</h6>
                                    <small>Employee and filing details</small>
                                </div>
                            </div>

                            <div class="ot-card-body">
                                <div class="row g-3">
                                    <div class="col-lg-4">
                                        <label class="form-label">Filing Date</label>
                                        <input type="date" class="form-control" name="filing_date" id="filing_date" value="{{ now()->format('Y-m-d') }}" required>
                                    </div>

                                    <div class="col-lg-8">
                                        <label class="form-label">Employee Name</label>
                                        <input type="text" class="form-control" id="employee_name" value="{{ $employeeName }}" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="ot-card">
                            <div class="ot-card-head">
                                <div class="ot-card-head-icon">
                                    <i class="bi bi-file-earmark-text"></i>
                                </div>
                                <div>
                                    <h6>Overtime Details</h6>
                                    <small>Purpose and inclusive date range</small>
                                </div>
                            </div>

                            <div class="ot-card-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label">Purpose</label>
                                        <textarea class="form-control" rows="3" name="purpose" id="purpose" placeholder="Enter purpose" required></textarea>
                                    </div>

                                    <div class="col-12">
                                        <div class="ot-date-grid">
                                            <div>
                                                <label class="form-label">Date From</label>
                                                <input type="date" class="form-control" name="inclusive_from" id="inclusive_from" value="{{ now()->format('Y-m-d') }}" required>
                                            </div>

                                            <div>
                                                <label class="form-label">Date To</label>
                                                <input type="date" class="form-control" name="inclusive_to" id="inclusive_to" value="{{ now()->format('Y-m-d') }}" required>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label">Target Accomplishment</label>
                                        <textarea class="form-control" rows="3" name="target_accomplishment" id="target_accomplishment" placeholder="Enter target accomplishment"></textarea>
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

                <button type="button" class="btn btn-light border modal-btn" id="btnNewOT">
                    <i class="bi bi-arrow-clockwise"></i> Reset
                </button>

                <button type="submit" class="btn btn-primary modal-btn">
                    <i class="bi bi-check2-circle"></i> Save Overtime Request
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
                    <small class="text-muted">Choose employee for routing</small>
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
@endcan
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        list: @json(route('employee_page.filling.overtime_request.list')),
        store: @json(route('employee_page.filling.overtime_request.store')),
        show: @json(route('employee_page.filling.overtime_request.show', ['id' => '__ID__'])),
        delete: @json(route('employee_page.filling.overtime_request.delete', ['id' => '__ID__'])),
        employees: @json(route('employee_page.filling.overtime_request.employees'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee overtime request')),
        create: @json(auth()->user()?->can('employee filling overtime request')),
        edit: @json(auth()->user()?->can('employee filling overtime request')),
        delete: @json(auth()->user()?->can('employee filling overtime request')),
        download: false
    },
    defaults: {
        today: @json(now()->format('Y-m-d')),
        monthStart: @json(now()->startOfMonth()->format('Y-m-d')),
        employeeId: @json($employeeId),
        employeeName: @json($employeeName),
        supervisorId: @json($supervisorId),
        supervisorName: @json($supervisorName),
        hrHeadId: @json($hrHeadId),
        hrHeadName: @json($hrHeadName),
        amIn: '08:00',
        amOut: '12:00',
        pmIn: '13:00',
        pmOut: '17:00'
    }
};
</script>
<script src="{{ asset('js/employee_page/filling/overtime_request/overtime_request.js') }}"></script>
@endpush
