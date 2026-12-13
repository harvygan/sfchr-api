@extends('layouts.app')
@section('title','Travel Pass')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travel.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
@endpush
@section('content')
<div class="page-section employee-filing-page employee-filing-list-page" id="employeeTravel" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">My Travel Passes</h5>
                <small class="text-muted">View travel passes filed for you or listing you as a passenger.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input
                    type="text"
                    id="tpSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search travel pass..."
                >

            </div>
        </div>

        <div class="card-body p-3">
            <div class="employee-filing-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpDateFrom">Travel Date From</label>
                        <input type="date" class="form-control" id="tpDateFrom">
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="tpDateTo">To</label>
                        <input type="date" class="form-control" id="tpDateTo">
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

@endsection
@push('scripts')
<script>
window.travelPassConfig = {
    list: @json(route('employee_page.filling.travel_pass.list')),
    print: @json(route('employee_page.filling.travel_pass.print', ['id' => '__ID__'])),
    download: @json(route('employee_page.filling.travel_pass.download', ['id' => '__ID__']))
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/filling/travel_pass/travel_pass.js') }}?v={{ filemtime(public_path('js/employee_page/filling/travel_pass/travel_pass.js')) }}"></script>
@endpush