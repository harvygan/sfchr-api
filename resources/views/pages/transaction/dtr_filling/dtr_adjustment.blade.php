@extends('layouts.app')

@section('title', 'DTR Adjustment')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/dtradjustment.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
@endpush

@section('content')
<div class="page-section transaction-dtr-pagination-page" id="employeeDtrAdjustment" role="tabpanel">
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">DTR Adjustment</h5>
                <small class="text-muted">Maintain DTR adjustment entries and apply corrected time logs to official DTR records.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap dtradj-toolbar">
                <button class="btn btn-primary btn-sm px-3 fw-semibold" type="button" id="btnOpenDtrAdjModal">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>

                <input
                    type="text"
                    id="dtrAdjSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search DTR adjustment..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="page-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dtrAdjFrom">From</label>
                        <input type="date" id="dtrAdjFrom" class="form-control" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dtrAdjTo">To</label>
                        <input type="date" id="dtrAdjTo" class="form-control" value="{{ now()->endOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="col-lg-6 col-md-12">
                        <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="text-muted small">
                            Tip: Change date range to auto-load DTR adjustment records.
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 adjTable dtr-data-table" id="dtrAdjTable">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="col-no text-start">No.</th>
                                    <th rowspan="2" class="col-name text-start">Name</th>
                                    <th rowspan="2" class="col-date text-start">Date</th>
                                    <th colspan="2" class="text-center">AM</th>
                                    <th colspan="2" class="text-center">PM</th>
                                    <th rowspan="2" class="col-action text-end">Action</th>
                                </tr>
                                <tr>
                                    <th class="col-time">IN</th>
                                    <th class="col-time">OUT</th>
                                    <th class="col-time">IN</th>
                                    <th class="col-time">OUT</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="dtrAdjTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="dtrAdjModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="dtrAdjForm" class="modal-content">
            @csrf
            <input type="hidden" name="id" id="dtrAdj_id">

            <div class="modal-header">
                <div class="dtradj-modal-title">
                    <div class="dtradj-modal-title-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="dtrAdjModalTitle">Add DTR Adjustment</h4>
                        <small class="text-muted">Fill in the adjustment details below.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="dtradj-panel">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="dtrAdj_name">Employee</label>
                            <div class="input-group">
                                <input type="hidden" name="employee_id" id="dtrAdj_employee_id" value="">
                                <input
                                    type="text"
                                    class="form-control"
                                    name="name"
                                    id="dtrAdj_name"
                                    value=""
                                    placeholder="Select employee..."
                                    required
                                    readonly
                                >
                                <button class="btn btn-outline-primary" type="button" id="btnPickEmployee" title="Search employee">
                                    <i class="bi bi-search"></i>
                                </button>
                                <button class="btn btn-outline-danger" type="button" id="btnClearEmployee" title="Clear employee">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="dtrAdj_purpose">Purpose</label>
                            <textarea
                                class="form-control"
                                name="purpose"
                                id="dtrAdj_purpose"
                                rows="3"
                                placeholder="Reason for adjustment..."
                            ></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="dtrAdj_date_from">Date From</label>
                            <input type="date" class="form-control" name="date_from" id="dtrAdj_date_from" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="dtrAdj_date_to">Date To</label>
                            <input type="date" class="form-control" name="date_to" id="dtrAdj_date_to" required>
                        </div>

                        <div class="col-12">
                            <div class="dtradj-hour-label">Hour (24-Hour Format)</div>
                        </div>

                        <div class="col-12">
                            <div class="hour-grid">
                                <div>
                                    <label class="form-label" for="dtrAdj_am_in">AM IN</label>
                                    <input type="time" class="form-control" name="am_in" id="dtrAdj_am_in">
                                </div>

                                <div>
                                    <label class="form-label" for="dtrAdj_am_out">AM OUT</label>
                                    <input type="time" class="form-control" name="am_out" id="dtrAdj_am_out">
                                </div>

                                <div>
                                    <label class="form-label" for="dtrAdj_pm_in">PM IN</label>
                                    <input type="time" class="form-control" name="pm_in" id="dtrAdj_pm_in">
                                </div>

                                <div>
                                    <label class="form-label" for="dtrAdj_pm_out">PM OUT</label>
                                    <input type="time" class="form-control" name="pm_out" id="dtrAdj_pm_out">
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

                <button type="submit" class="btn btn-primary modal-btn" id="dtrAdjModalSubmit">
                    <i class="bi bi-check2-circle"></i> Save Adjustment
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
                    <h5 class="modal-title fw-bold mb-0">Employee List</h5>
                    <small class="text-muted">Select employee for DTR adjustment</small>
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
        index: @json(route('transaction.dtr_filling.dtr_adjustment.index')),
        list: @json(route('transaction.dtr_filling.dtr_adjustment.list')),
        store: @json(route('transaction.dtr_filling.dtr_adjustment.store')),
        show: @json(route('transaction.dtr_filling.dtr_adjustment.show', ['id' => '__ID__'])),
        delete: @json(route('transaction.dtr_filling.dtr_adjustment.delete')),
        employees: @json(route('report.employee.list'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transact dtr adjustment view') ?? false),
        download: false,
        create: @json(auth()->user()?->can('transact dtr adjustment create') ?? false),
        edit: @json(auth()->user()?->can('transact dtr adjustment edit') ?? false),
        delete: @json(auth()->user()?->can('transact dtr adjustment delete') ?? false)
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/dtr_filling/dtr_adjustment.js') }}?v={{ filemtime(public_path('js/transaction/dtr_filling/dtr_adjustment.js')) }}"></script>
@endpush
