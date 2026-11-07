@extends('layouts.app')
@section('title','Travel Pass')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/travelorder.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
@endpush
@section('content')
<div class="page-section transaction-dtr-pagination-page" id="travelorder" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Travel Pass</h5>
                <small class="text-muted">Manage all travel pass records.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end to-toolbar">
                @can('travel pass print settings manage')
                <button type="button" class="btn btn-outline-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#tpSettings">
                    <i class="bi bi-gear me-1"></i> Print Settings
                </button>
                @endcan

                <input
                    type="text"
                    id="tpSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search travel pass..."
                >
            </div>
        </div>
        <div class="card-body p-3">
            <div class="page-filters travel-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpFrom">From</label>
                        <input type="date" class="form-control" id="tpFrom">
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpTo">To</label>
                        <input type="date" class="form-control" id="tpTo">
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpStatus">Status</label>
                        <select class="form-select" id="tpStatus">
                            <option value="">All Status</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpBranch">Branch</label>
                        <select class="form-select" id="tpBranch">
                            <option value="">All Branches</option>
                            @foreach(($branches ?? []) as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpDepartment">Department</label>
                        <select class="form-select" id="tpDepartment">
                            <option value="">All Departments</option>
                            @foreach(($departments ?? []) as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6 d-flex align-items-end">
                        <button type="button" class="btn btn-outline-secondary w-100" id="tpResetFilters">Reset Filters</button>
                    </div>
                </div>
            </div>
            <div class="table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 travelTable dtr-data-table" id="tpAdminTable">
                            <thead>
                        <tr>
                            <th class="col-date">Date</th>
                            <th class="col-name">Employee</th>
                            <th>Branch</th>
                            <th>Driver</th>
                            <th>Vehicle</th>
                            <th class="col-status">Status</th>
                            <th class="col-action text-end">Action</th>
                        </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="tpAdminTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>
@include('pages.partials.travel_pass_print_settings_modal')
@endsection
@push('scripts')
<script>
window.travelPassAdminConfig = {
    list: @json(route('transaction.dtr_filling.travel_pass.list')),
    print: @json(route('transaction.dtr_filling.travel_pass.print', ['id' => '__ID__'])),
    settings: @json(route('transaction.dtr_filling.travel_pass.settings')),
    save: @json(route('transaction.dtr_filling.travel_pass.settings.save')),
    csrf: @json(csrf_token()),
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'dtr.travel_pass' }
};
</script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/travel_pass/admin.js') }}?v={{ filemtime(public_path('js/travel_pass/admin.js')) }}"></script>
@endpush
