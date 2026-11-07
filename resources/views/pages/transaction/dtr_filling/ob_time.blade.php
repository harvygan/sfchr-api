@extends('layouts.app')

@section('title', 'Official Business')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/obtime.css') }}?v={{ filemtime(public_path('assets/css/transaction/dtr_filling/obtime.css')) }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
@endpush

@section('content')
<div class="page-section transaction-dtr-pagination-page" id="obtime" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Official Business</h5>
                <small class="text-muted">Manage official business time records.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end ob-toolbar">
                @can('employee official business print settings manage')
                <button class="btn btn-outline-primary" type="button" id="btnFieldWorkPrintSettings">
                    <i class="bi bi-printer"></i> Print Settings
                </button>
                @endcan

                <input
                    type="text"
                    id="obSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search official business..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="ob-filters">
                <div class="ob-filters-row">
                    <div class="filter-item">
                        <label class="form-label mb-1" for="obFrom">From</label>
                        <input type="date" id="obFrom" class="form-control" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="obTo">To</label>
                        <input type="date" id="obTo" class="form-control" value="{{ now()->format('Y-m-d') }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="obStatus">Status</label>
                        <select id="obStatus" class="form-select">
                            <option value="">All Status</option>
                            <option value="Approved">Approved</option>
                            <option value="For approval of immediate superior">For approval of immediate superior</option>
                            <option value="For approval of head superior">For approval of head superior</option>
                            <option value="Disapproved of immediate superior">Disapproved of immediate superior</option>
                            <option value="Disapproved of head superior">Disapproved of head superior</option>
                        </select>
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="obBranch">Branch</label>
                        <select id="obBranch" class="form-select">
                            <option value="">All Branches</option>
                            @foreach(($branches ?? []) as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="obDepartment">Department</label>
                        <select id="obDepartment" class="form-select">
                            <option value="">All Departments</option>
                            @foreach(($departments ?? []) as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-item d-flex align-items-end">
                        <button type="button" class="btn btn-outline-secondary w-100" id="obResetFilters">Reset Filters</button>
                    </div>

                </div>
            </div>

            <div class="table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 obDataTable dtr-data-table" id="obTable">
                            <thead>
                                <tr>
                                    <th class="col-no">No.</th>
                                    <th class="col-name">Name</th>
                                    <th class="col-filing-date">Filing Date</th>
                                    <th class="col-time text-center">AM In</th>
                                    <th class="col-time text-center">AM Out</th>
                                    <th class="col-time text-center">PM In</th>
                                    <th class="col-time text-center">PM Out</th>
                                    <th class="col-status">Status</th>
                                    <th class="col-action text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="obTable" data-page-window="adjacent"></div>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="obModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="obForm" class="modal-content">
            @csrf
            <input type="hidden" name="id" id="ob_id">
            <input type="hidden" name="employee_id" id="employee_id">
            <input type="hidden" name="noted_by_id" id="noted_by_id">
            <input type="hidden" name="department_approver_employee_id" id="department_approver_employee_id">

            <div class="modal-header">
                <div class="ob-modal-title">
                    <div class="ob-modal-title-icon">
                        <i class="bi bi-briefcase"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="obModalTitle">Official Business</h4>
                        <small class="text-muted">Fill in the official business details below.</small>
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
                                    <div class="col-md-4">
                                        <label class="form-label" for="ob_filing_date">Filing Date</label>
                                        <input type="date" class="form-control" name="filing_date" id="ob_filing_date" required>
                                    </div>

                                    <div class="col-md-8">
                                        <label class="form-label" for="employee_name">Employee</label>
                                        <input type="text" class="form-control" id="employee_name" placeholder="Select employee..." readonly required>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label fw-semibold">Department Approver</label>
                                        <div class="department-approver-preview" data-department-approver data-department-approver-type="official_business" data-employee-selector="#employee_id" data-from-selector="#ob_date_from" data-to-selector="#ob_date_to" data-preview-route="{{ route('approval.department-approver-preview') }}">
                                            <div class="small text-muted" data-approver-mode></div>
                                            <div class="form-control-plaintext" data-approver-display>Select an employee and date range to resolve the Department approver.</div>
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
                                    <small>Set 24-hour times separately for each day</small>
                                </div>
                            </div>

                            <div class="ob-card-body">
                                <div class="ob-inline-note">
                                    <span class="ob-pill">24-hour format</span>
                                    <span class="ob-note">Complete at least one AM or PM pair for every date.</span>
                                </div>
                                <div class="small text-muted mb-3">Each day can have its own hours. Clear the PM pair on days when only AM hours apply.</div>
                                <div id="obDailySchedule" class="ob-daily-list" aria-live="polite"></div>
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
                                    <small>Purpose, destination, and date range</small>
                                </div>
                            </div>

                            <div class="ob-card-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label" for="ob_purpose">Purpose</label>
                                        <textarea class="form-control" name="purpose" id="ob_purpose" rows="3" required></textarea>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label" for="ob_date_from">Date From</label>
                                        <input type="date" class="form-control" name="travel_from" id="ob_date_from" required>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label" for="ob_date_to">Date To</label>
                                        <input type="date" class="form-control" name="travel_to" id="ob_date_to" required>
                                    </div>

                                    <div class="col-12">
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <div>
                                                <label class="form-label mb-1">Daily destinations</label>
                                                <div class="small text-muted">Add one or more route legs for each day.</div>
                                            </div>
                                        </div>
                                        <div id="obDailyItineraries" class="ob-daily-list" aria-live="polite"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="ob-card d-none" id="obAllowanceSummary" aria-live="polite">
                            <div class="ob-card-head">
                                <div class="ob-card-head-icon">
                                    <i class="bi bi-cash-coin"></i>
                                </div>
                                <div>
                                    <h6>Per Diem Allowance</h6>
                                    <small>Approved by the Department Approver</small>
                                </div>
                            </div>
                            <div class="ob-card-body">
                                <div class="ob-allowance-summary">
                                    <div class="ob-allowance-total">
                                        <span class="ob-allowance-label">Approved amount</span>
                                        <strong id="obAllowanceApprovedAmount">—</strong>
                                    </div>
                                    <div class="ob-allowance-facts">
                                        <div><span class="ob-allowance-label">Type</span><strong id="obAllowanceType">—</strong></div>
                                        <div><span class="ob-allowance-label">Rate</span><strong id="obAllowanceRate">—</strong></div>
                                        <div><span class="ob-allowance-label">Days</span><strong id="obAllowanceDays">—</strong></div>
                                        <div><span class="ob-allowance-label">Approved by</span><strong id="obAllowanceApprover">—</strong></div>
                                    </div>
                                </div>
                                <div class="ob-allowance-remarks d-none" id="obAllowanceRemarksWrap">
                                    <span class="ob-allowance-label">Approver remarks</span>
                                    <div id="obAllowanceRemarks"></div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    Cancel
                </button>

                <button type="button" class="btn btn-outline-danger modal-btn d-none" id="btnDisapproveOb">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn d-none" id="btnApproveOb">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="submit" class="btn btn-primary modal-btn">
                    <i class="bi bi-save"></i> <span id="obSaveButtonLabel">Save Official Business</span>
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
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
                        <select class="form-select" id="employeeFilterBranch">
                            <option value="">All Branch</option>
                        </select>
                    </div>

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold">Department</label>
                        <select class="form-select" id="employeeFilterDepartment">
                            <option value="">All Department</option>
                        </select>
                    </div>

                    <div class="col-lg-5 col-md-12 d-flex justify-content-end">
                        <input
                            type="text"
                            id="employeeModalSearch"
                            class="form-control form-control-sm table-search"
                            placeholder="Search employee..."
                        >
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100" id="employeeTable">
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

@include('pages.partials.official_business.field_work_print_settings_modal')
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.dtr_filling.ob_time.index')),
        load: @json(route('transaction.dtr_filling.ob_time.load')),
        show: @json(route('transaction.dtr_filling.ob_time.show', ['id' => '__ID__'])),
        store: @json(route('transaction.dtr_filling.ob_time.store')),
        delete: @json(route('transaction.dtr_filling.ob_time.delete')),
        fieldWorkPrint: @json(route('transaction.dtr_filling.ob_time.field_work_print', ['id' => '__ID__'])),
        printSettings: @json(route('transaction.dtr_filling.ob_time.field_work_print_settings')),
        savePrintSettings: @json(route('transaction.dtr_filling.ob_time.field_work_print_settings.save')),
        approveOb: @json(route('employee_page.approval.official_business.note', ['id' => '__ID__'])),
        disapproveOb: @json(route('employee_page.approval.official_business.disapprove', ['id' => '__ID__'])),
        employees: @json(route('report.employee.list'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transaction official business') ?? false),
        download: false,
        create: @json(auth()->user()?->can('store transaction official business') ?? false),
        edit: @json(auth()->user()?->can('store transaction official business') ?? false),
        delete: @json(auth()->user()?->can('deleteBatch transaction official business') ?? false),
        print: @json(auth()->user()?->can('transaction official business') ?? false),
        approveOb: @json(auth()->user()?->can('employee approval official business') ?? false),
        managePrintSettings: @json(auth()->user()?->can('employee official business print settings manage') ?? false),
        filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'dtr.ob_time' }
    }
};
</script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/dtr_filling/ob_time.js') }}?v={{ filemtime(public_path('js/transaction/dtr_filling/ob_time.js')) }}"></script>
<script src="{{ asset('js/official_business/official_business_print.js') }}"></script>
@endpush
