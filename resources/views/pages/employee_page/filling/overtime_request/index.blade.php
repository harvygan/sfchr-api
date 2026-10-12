@extends('layouts.app')

@section('title', 'Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimerequest.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">

@endpush

@section('content')
<div class="page-section employee-filing-page employee-filing-list-page" id="employeeOT" role="tabpanel">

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

            <div class="employee-filing-table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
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
                <div class="dt-bottom-host" data-table-host="otTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>

</div>

@can('employee filling overtime request')
<div class="modal fade employee-filing-modal" id="otModal" tabindex="-1" aria-labelledby="otModalLabel" aria-hidden="true">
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
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                        <div class="fw-semibold text-secondary">OT time range(s)</div>
                                        <button type="button" class="btn btn-outline-primary btn-sm" id="btnAddOtSegment">
                                            <i class="bi bi-plus-lg"></i> Add
                                        </button>
                                    </div>

                                    <div id="otSegments" class="ot-segments"></div>

                                    <template id="otSegmentTemplate">
                                        <div class="ot-segment-row">
                                            <div>
                                                <label class="form-label">OT Start Date/Time</label>
                                                <input type="datetime-local" class="form-control ot-segment-start" name="ot_segments[__INDEX__][start]" required>
                                            </div>
                                            <div>
                                                <label class="form-label">OT End Date/Time</label>
                                                <input type="datetime-local" class="form-control ot-segment-end" name="ot_segments[__INDEX__][end]" required>
                                            </div>
                                            <button type="button" class="btn btn-outline-danger ot-segment-remove" title="Remove time range">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </template>

                                    <div class="small text-muted mt-3">For overnight work, choose the next calendar date for the ending time.</div>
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
                                    <small>One Department approval, followed by Admin processing</small>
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

                                    <input type="hidden" name="department_approver_employee_id" id="department_approver_employee_id">

                                    <div class="ot-input-block" data-department-approver data-department-approver-type="overtime_request" data-employee-selector="#departmentApproverEmployee" data-from-selector="#inclusive_from" data-to-selector="#inclusive_to" data-preview-route="{{ route('approval.department-approver-preview') }}">
                                        <input type="hidden" id="departmentApproverEmployee" value="{{ $employeeId }}">
                                        <label class="form-label">Department Approver</label>
                                    <div class="small text-muted" data-approver-mode></div><div class="form-control bg-light" data-approver-display>Resolving Department approver…</div>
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
                    <i class="bi bi-send me-1"></i> Submit
                </button>
            </div>
        </form>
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
        employees: @json(route('employee_page.filling.overtime_request.employees')),
        print: @json(route('employee_page.filling.overtime_request.print', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee overtime request')),
        create: @json(auth()->user()?->can('employee filling overtime request')),
        edit: @json(auth()->user()?->can('employee filling overtime request')),
        delete: @json(auth()->user()?->can('employee filling overtime request')),
        download: @json(auth()->user()?->can('employee overtime request print'))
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
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/overtime_request/overtime_request.js') }}?v={{ filemtime(public_path('js/employee_page/filling/overtime_request/overtime_request.js')) }}"></script>
@endpush
