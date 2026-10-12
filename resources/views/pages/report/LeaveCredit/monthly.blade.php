@extends('layouts.app')
@section('title', 'Leave Credit Monthly')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}?v={{ filemtime(public_path('assets/css/report/payslip.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/LeaveCredit/Monthly.css') }}?v={{ filemtime(public_path('assets/css/report/LeaveCredit/Monthly.css')) }}">

<style>
#lcmSearch{
    width:280px;
}

.lcm-num{
    text-align:right;
    font-variant-numeric:tabular-nums;
}
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit_monthly" role="tabpanel">

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Leave Credit Monthly</h5>
                <div class="small text-muted">This is Monthly Leave Credit Usage / Posted Consumption. Zero means no Leave Credit was consumed or posted in the selected period.</div>
                <small class="text-muted">Monthly credit source usage / posted consumption • Leave type is not inferred from these source columns.</small>
            </div>

            <div class="d-flex align-items-center gap-2">
                <input
                    type="text"
                    id="lcmSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search..."
                >

                <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
                    <i class="bi bi-download"></i> Download
                </button>
            </div>
        </div>

        <div class="card-body p-3">

            <div class="page-filters">
                <div class="row g-3 align-items-end">

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Department</label>

                        <select class="form-select" id="filterDepartment">
                            <option value="">All Department</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">
                                    {{ $department->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-8 col-md-6">
                        <label class="form-label fw-semibold mb-1">Monthly Period</label>

                        <div class="lcm-period-controls">
                            <select class="form-select" id="filterMonth">
                                <option value="">All Month</option>
                                <option value="1">January</option>
                                <option value="2">February</option>
                                <option value="3">March</option>
                                <option value="4">April</option>
                                <option value="5">May</option>
                                <option value="6">June</option>
                                <option value="7">July</option>
                                <option value="8">August</option>
                                <option value="9">September</option>
                                <option value="10">October</option>
                                <option value="11">November</option>
                                <option value="12">December</option>
                            </select>

                            @php
                                $currentYear = now()->year;
                            @endphp

                            <select class="form-select" id="filterYear">
                                <option value="">All Year</option>
                                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                                    <option value="{{ $year }}">
                                        {{ $year }}
                                    </option>
                                @endfor
                            </select>
                        </div>
                    </div>

                </div>
            </div>

            <div class="table-shell">
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="leaveCreditMonthlyTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th width="90">No.</th>
                                    <th>Name</th>
                                    <th width="220" class="text-end">Vacation / VL<br>Source Usage</th>
                                    <th width="220" class="text-end">Sick / SL<br>Source Usage</th>
                                    <th width="220" class="text-end">Service Incentive / SIL<br>Source Usage</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="leaveCreditMonthlyTable" data-hide-page-numbers="true"></div>
            </div>

        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
    window.pageConfig = {
        routes: {
            index: @json(route('report.LeaveCredit.monthly.index')),
            list: @json(route('report.LeaveCredit.monthly.list')),
            download: @json(route('report.LeaveCredit.monthly.download'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report leave credit monthly')),
            download: @json(auth()->user()?->can('report download leave credit monthly'))
        }
    };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/LeaveCredit/monthly.js') }}?v={{ filemtime(public_path('js/report/LeaveCredit/monthly.js')) }}"></script>
@endpush
