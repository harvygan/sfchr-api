@extends('layouts.app')

@section('title', 'Schedule of Benefits')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
    <style>
        #sobSearch{
            width:260px;
        }

        #schedbenefits .card-header .btn{
            height:38px;
            padding:0 14px;
            display:inline-flex;
            align-items:center;
            gap:6px;
            white-space:nowrap;
        }

        #sobPickTable{
            width:100% !important;
            margin:0 !important;
        }

        #sobTable th,
        #sobTable td,
        #sobPickTable th,
        #sobPickTable td{
            vertical-align:middle;
        }

        #sobTable thead th,
        #sobPickTable thead th{
            white-space:nowrap;
        }

        #sobTable tbody td,
        #sobPickTable tbody td{
            white-space:nowrap;
        }

        #sobTable tbody td:nth-child(2),
        #sobPickTable tbody td:nth-child(3){
            white-space:normal;
        }

        .sob-filters{
            background:#f8fafc;
            border:1px solid rgba(15,23,42,.08);
            border-radius:12px;
            padding:14px;
            margin-bottom:14px;
        }

        .sob-filters .form-select,
        .sob-filters .form-control{
            height:38px;
        }

        .sob-filters .form-label{
            margin:0;
            font-size:.85rem;
            font-weight:600;
            color:#475569;
        }

        .rate-select,
        .schedtype-select{
            height:36px;
            min-width:170px;
        }

        .schedule-pill{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            padding:6px 12px;
            border-radius:999px;
            background:#f8fafc;
            border:1px solid #e2e8f0;
            color:#334155;
            font-weight:600;
            font-size:.82rem;
            white-space:nowrap;
        }

        .pick-btn{
            height:34px;
            padding:0 12px;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            gap:6px;
            border-radius:10px;
            font-weight:600;
            white-space:nowrap;
        }

        .action-btn{
            width:34px;
            height:34px;
            padding:0;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            border-radius:10px;
        }

        #sobModal .modal-content{
            border:0;
            border-radius:16px;
            overflow:hidden;
        }

        #sobModal .modal-header{
            background:#f8fafc;
            border-bottom:1px solid #e9eef5;
        }

        #sobModal .modal-footer{
            background:#f8fafc;
            border-top:1px solid #e9eef5;
        }
    </style>
@endpush

@section('content')
    <div class="page-section transaction-schedule-pagination-page" id="schedbenefits" role="tabpanel">

        <div class="card border-0 shadow-sm">

            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">Schedule of Benefits</h5>
                    <small class="text-muted">Manage scheduled benefits and employee benefit share per payroll period.</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <input
                        type="text"
                        id="sobSearch"
                        class="form-control form-control-sm table-search"
                        placeholder="Search benefit..."
                    >

                    <button class="btn btn-primary btn-sm px-3" type="button" id="btnAddSob">
                        <i class="bi bi-plus-lg"></i> Add New
                    </button>
                </div>
            </div>

            <div class="card-body p-3">

                <div class="sob-filters">
                    <div class="row g-3 align-items-end">

                        <div class="col-lg-3 col-md-6">
                            <label class="form-label fw-semibold mb-1">Payroll Type</label>
                            <select class="form-select" id="sobScheduleType">
                                <option value="regular" selected>Regular Cut-Off</option>
                                <option value="weekly">Weekly</option>
                            </select>
                        </div>

                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1">View Schedule Period</label>
                            <select class="form-select" id="monthlyPeriod">
                                <option value="1">15th of the Month</option>
                                <option value="2">30th of the Month</option>
                                <option value="3" selected>15th and 30th of the Month</option>
                            </select>
                        </div>

                        <div class="col-lg-5 col-md-6">
                            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
                            <div class="text-muted small">
                                Employee benefit share can be maintained independently for each schedule period.
                            </div>
                        </div>

                    </div>
                </div>

                <div class="table-shell">
                    <div class="table-responsive">
                        <div class="table-scroll">
                            <table class="table table-hover align-middle mb-0 w-100 schedule-data-table" id="sobTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th width="70">No.</th>
                                        <th>Benefit Name</th>
                                        <th width="220">Employee Share</th>
                                        <th width="220" class="text-center">Schedule Type</th>
                                        <th width="120" class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="sobTable" data-page-window="adjacent"></div>
                </div>

            </div>
        </div>

    </div>

    <div class="modal fade" id="sobModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <form id="sobAddForm" class="modal-content border-0 shadow">
                @csrf

                <div class="modal-header px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-semibold mb-1">Add Benefit Schedule</h5>
                        <small class="text-muted">Select the schedule type first, then choose the benefit to include.</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-4">

                    <div class="row g-3 align-items-end mb-3">
                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold">Payroll Type</label>
                            <select class="form-select" id="sob_modal_schedule_type">
                                    <option value="regular" selected>Regular Cut-Off</option>
                                <option value="weekly">Weekly</option>
                            </select>
                        </div>

                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold">Schedule Period</label>
                            <select class="form-select" id="sob_modal_period">
                                <option value="1">15th of the Month</option>
                                <option value="2">30th of the Month</option>
                                <option value="3">15th and 30th of the Month</option>
                            </select>
                        </div>

                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold d-none d-lg-block">&nbsp;</label>
                            <div class="text-muted small">
                                Only benefits not yet assigned to the selected schedule will appear below.
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100" id="sobPickTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="140">Code</th>
                                <th>Benefit Name</th>
                                <th width="120" class="text-center">Action</th>
                            </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>

                </div>

                <div class="modal-footer px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        Close
                    </button>
                </div>

            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
    <script>
        window.pageConfig = {
            routes: {
                index: @json(route('transaction.schedule.schedule_of_benefits.index')),
                load: @json(route('transaction.schedule.schedule_of_benefits.load')),
                options: @json(route('transaction.schedule.schedule_of_benefits.options')),
                add: @json(route('transaction.schedule.schedule_of_benefits.add')),
                saveRate: @json(route('transaction.schedule.schedule_of_benefits.save-rate')),
                delete: @json(route('transaction.schedule.schedule_of_benefits.delete', ['id' => '__ID__']))
            },
            csrfToken: @json(csrf_token()),
            permissions: {
                view: @json(auth()->user()?->can('transaction schedule of benefits view') ?? false),
                create: @json(auth()->user()?->can('transaction schedule of benefits create') ?? false),
                update: @json(auth()->user()?->can('transaction schedule of benefits update') ?? false),
                delete: @json(auth()->user()?->can('transaction schedule of benefits delete') ?? false)
            }
        };
    </script>
    <script src="{{ asset('js/transaction/schedule/schedule_of_benefits.js') }}"></script>
@endpush
