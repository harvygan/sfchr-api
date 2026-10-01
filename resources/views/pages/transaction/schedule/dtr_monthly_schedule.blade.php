@extends('layouts.app')

@section('title', 'DTR Monthly Schedule')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
    <link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
    <style>
        #dtrSearch{
            width:260px;
        }

        #employeeModalSearch{
            width:280px;
        }

        #dtrmonthly .card-header .btn{
            height:38px;
            padding:0 14px;
            white-space:nowrap;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }

        #employeeTable{
            width:100% !important;
            margin:0 !important;
        }

        #dtrTable th,
        #dtrTable td,
        #employeeTable th,
        #employeeTable td{
            vertical-align:middle;
        }

        #dtrTable thead th,
        #employeeTable thead th{
            white-space:nowrap;
        }

        #dtrTable tbody td{
            white-space:nowrap;
        }

        #dtrTable tbody td:nth-child(2){
            white-space:normal;
        }

        #employeeTable th,
        #employeeTable td{
            white-space:nowrap;
            vertical-align:middle;
        }

        .page-filters{
            background:#f8fafc;
            border:1px solid rgba(15,23,42,.08);
            border-radius:12px;
            padding:14px;
            margin-bottom:14px;
        }

        .page-filters .form-select,
        .page-filters .form-control{
            height:38px;
        }

        .page-filters .form-label{
            margin:0;
            font-size:.85rem;
            font-weight:600;
            color:#475569;
        }

        .action-btn{
            height:34px;
            padding:0 12px;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            gap:6px;
            border-radius:10px;
            white-space:nowrap;
        }

        .schedule-badge{
            display:inline-flex;
            align-items:center;
            gap:8px;
            padding:6px 12px;
            border-radius:999px;
            background:#eff6ff;
            color:#1d4ed8;
            font-weight:600;
            font-size:.85rem;
        }

        #scheduleModal .modal-content,
        #employeeModal .modal-content{
            border:0;
            border-radius:16px;
            overflow:hidden;
        }

        #scheduleModal .modal-header,
        #employeeModal .modal-header{
            background:#f8fafc;
            border-bottom:1px solid #e9eef5;
        }

        #scheduleModal .modal-footer,
        #employeeModal .modal-footer{
            background:#f8fafc;
            border-top:1px solid #e9eef5;
        }

        #scheduleModal .sched-table th,
        #scheduleModal .sched-table td{
            vertical-align:middle;
            white-space:nowrap;
        }

        #scheduleModal .sched-table thead th{
            background:#f8fafc;
            text-align:center;
            font-weight:700;
        }

        #scheduleModal .time-cell{
            min-width:138px;
        }

        #scheduleModal .status-cell{ min-width:125px; }
        #scheduleModal .night-cell{ min-width:150px; }
        #scheduleModal tr.rest-day-row{ background:#f8fafc; }

        #scheduleModal .time-wrap{
            display:flex;
            align-items:center;
            justify-content:center;
            gap:8px;
        }

        #scheduleModal .time-wrap input[type="time"]{
            height:38px;
            padding:0 10px;
            border-radius:8px;
            min-width:120px;
        }

        #scheduleModal .modal-note{
            font-size:.82rem;
            color:#64748b;
        }

        @media (max-width: 575.98px){
            #dtrSearch,
            #employeeModalSearch{
                width:100%;
            }
        }
    </style>
@endpush

@section('content')
    <div class="page-section transaction-schedule-pagination-page" id="dtrmonthly" role="tabpanel">

        <div class="card border-0 shadow-sm">

            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">DTR Monthly Schedule</h5>
                    <small class="text-muted">Manage employee monthly AM/PM IN and OUT schedule by selected period.</small>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <input
                        type="text"
                        id="dtrSearch"
                        class="form-control form-control-sm table-search"
                        placeholder="Search employee..."
                    >

                    <button class="btn btn-primary btn-sm px-3 fw-semibold" type="button" id="btnAddEmployee">
                        <i class="bi bi-plus-lg"></i> Add New
                    </button>
                </div>
            </div>

            <div class="card-body p-3">

                <div class="page-filters">
                    <div class="row g-3 align-items-end">

                        <div class="col-lg-3 col-md-6">
                            <label class="form-label fw-semibold mb-1">Month</label>
                            <select class="form-select" id="periodMonth">
                                @php
                                    $months = [
                                      1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                                      7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                                    ];
                                    $curM = (int) date('n');
                                    $curY = (int) date('Y');
                                @endphp
                                @foreach($months as $k => $v)
                                    <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-lg-2 col-md-6">
                            <label class="form-label fw-semibold mb-1">Year</label>
                            <select class="form-select" id="periodYear">
                                @for($y = $curY - 15; $y <= $curY; $y++)
                                    <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
                                @endfor
                            </select>
                        </div>

                        <div class="col-lg-7 col-md-12">
                            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
                            <div class="text-muted small">
                                Tip: Changing month or year automatically refreshes the monthly schedule list.
                            </div>
                        </div>

                    </div>
                </div>

                <div class="table-shell">
                    <div class="table-responsive">
                        <div class="table-scroll">
                            <table class="table table-hover align-middle mb-0 w-100 schedule-data-table" id="dtrTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th width="70">No.</th>
                                        <th>Name</th>
                                        <th width="220" class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="dtrTable" data-page-window="adjacent"></div>
                </div>

            </div>
        </div>

    </div>

    <div class="modal fade" id="scheduleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <form id="scheduleForm" class="modal-content border-0 shadow">
                @csrf
                <input type="hidden" id="sched_emp_id" name="emp_id">
                <input type="hidden" name="month" id="sched_month">
                <input type="hidden" name="year" id="sched_year">

                <div class="modal-header px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-semibold mb-1">Monthly Schedule</h5>
                        <small class="text-muted" id="sched_subtitle">Employee</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-4">

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div class="schedule-badge">
                            <i class="bi bi-calendar3"></i>
                            Period: <span id="sched_period_label"></span>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnAutoFillWeekdays">
                                <i class="bi bi-arrow-repeat"></i> Copy Weekly Schedule
                            </button>
                            <button type="button" class="btn btn-outline-danger btn-sm" id="btnClearAllTimes">
                                <i class="bi bi-calendar-x"></i> Set All Rest Days
                            </button>
                        </div>
                    </div>

                    <div class="modal-note mb-3">
                        This starts from the effective weekly schedule. Saving creates a monthly override; run DTR evaluation for the affected period to apply it. Deleting the override restores the weekly schedule on the next evaluation.
                        <div class="mt-1 fw-semibold" id="nightDiffRule"></div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered sched-table mb-0">
                            <thead>
                            <tr>
                                <th rowspan="2" style="min-width:180px;">Day</th>
                                <th rowspan="2" class="status-cell">Day Status</th>
                                <th colspan="2" class="text-center">AM</th>
                                <th colspan="2" class="text-center">PM</th>
                                <th rowspan="2" class="night-cell">Night Diff Preview</th>
                            </tr>
                            <tr>
                                <th class="text-center time-cell">IN</th>
                                <th class="text-center time-cell">OUT</th>
                                <th class="text-center time-cell">IN</th>
                                <th class="text-center time-cell">OUT</th>
                            </tr>
                            </thead>
                            <tbody id="schedBody"></tbody>
                        </table>
                    </div>

                </div>

                <div class="modal-footer px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary px-4" id="btnSaveSchedule">
                        <i class="bi bi-save"></i> Save Schedule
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
                        <small class="text-muted">Select an employee to assign monthly schedule</small>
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
@endsection

@push('scripts')
    <script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
    <script>
        window.pageConfig = {
            routes: {
                index: "{{ route('transaction.schedule.dtr_monthly_schedule.index') }}",
                load: "{{ route('transaction.schedule.dtr_monthly_schedule.load') }}",
                employeeOptions: "{{ route('transaction.schedule.dtr_monthly_schedule.employee-options') }}",
                addEmployee: "{{ route('transaction.schedule.dtr_monthly_schedule.add-employee') }}",
                scheduleLoad: "{{ route('transaction.schedule.dtr_monthly_schedule.schedule.load') }}",
                scheduleSave: "{{ route('transaction.schedule.dtr_monthly_schedule.schedule.save') }}",
                delete: "{{ route('transaction.schedule.dtr_monthly_schedule.delete', ':id') }}"
            },
            csrfToken: "{{ csrf_token() }}",
            permissions: {
                view: @json(auth()->user()?->can('transched dtrmonthsched') ?? false),
                add: @json(auth()->user()?->can('transched dtrmonthsched add') ?? false),
                update: @json(auth()->user()?->can('transched dtrmonthsched upd') ?? false),
                delete: @json(auth()->user()?->can('transched dtrmonthsched del') ?? false)
            }
        };
    </script>
    <script src="{{ asset('js/transaction/schedule/dtr_monthly_schedule.js') }}"></script>
@endpush
