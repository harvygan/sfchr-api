@extends('layouts.app')

@section('title', 'Schedule of Deductions')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
    <style>
        #sodSearch{
            width:260px;
        }

        #schedductions .card-header .btn{
            height:38px;
            padding:0 14px;
            white-space:nowrap;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }

        #sodPickTable{
            width:100% !important;
            margin:0 !important;
        }

        #sodTable th, #sodTable td,
        #sodPickTable th, #sodPickTable td{
            white-space:nowrap;
            vertical-align:middle;
        }

        #sodTable thead th,
        #sodPickTable thead th{
            white-space:nowrap;
        }

        .contri-select,
        .schedtype-select{
            height:36px;
            min-width:150px;
            border-radius:10px;
            text-align-last:center;
        }

        .action-btn,
        .pick-btn{
            height:34px;
            padding:0 12px;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            gap:6px;
            border-radius:10px;
            white-space:nowrap;
        }

        .sod-filters{
            background:#f8fafc;
            border:1px solid rgba(15,23,42,.08);
            border-radius:12px;
            padding:14px;
            margin-bottom:14px;
        }

        .sod-filters .form-select,
        .sod-filters .form-control{
            height:38px;
        }

        .sod-filters .form-label{
            margin:0;
            font-size:.85rem;
            font-weight:600;
            color:#475569;
        }

        .summary-chip{
            display:inline-flex;
            align-items:center;
            gap:6px;
            background:#f1f5f9;
            color:#334155;
            border-radius:999px;
            padding:6px 12px;
            font-size:.82rem;
            font-weight:600;
        }

        .deduction-pill{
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

        #sodModal .modal-content{
            border:0;
            border-radius:18px;
            overflow:hidden;
        }

        #sodModal .modal-header{
            background:#fff;
            border-bottom:1px solid #eef2f7;
        }

        #sodModal .modal-body{
            background:#f8fafc;
        }

        #sodModal .inner-card{
            background:#fff;
            border-radius:14px;
            border:1px solid #eef2f7;
            padding:14px;
        }

        .modal-section-title{
            font-size:.82rem;
            font-weight:700;
            color:#475569;
            text-transform:uppercase;
            letter-spacing:.04em;
            margin-bottom:6px;
        }
    </style>
@endpush

@section('content')
    <div class="page-section transaction-schedule-pagination-page" id="schedductions" role="tabpanel">

        <div class="card border-0 shadow-sm">

            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">Schedule of Deductions</h5>
                    <small class="text-muted">Manage scheduled deductions and employee/employer contribution shares.</small>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <input
                        type="text"
                        id="sodSearch"
                        class="form-control form-control-sm table-search"
                        placeholder="Search deduction..."
                    >

                    <button
                        class="btn btn-primary btn-sm px-3 fw-semibold"
                        type="button"
                        id="btnSodAdd"
                    >
                        <i class="bi bi-plus-lg"></i> Add New
                    </button>
                </div>
            </div>

            <div class="card-body p-3">

                <div class="sod-filters">
                    <div class="row g-3 align-items-end">

                        <div class="col-lg-3 col-md-6">
                            <label class="form-label fw-semibold mb-1">Payroll Type</label>
                            <select class="form-select" id="sodScheduleType">
                                <option value="regular" selected>Regular Cut-Off</option>
                                <option value="weekly">Weekly</option>
                            </select>
                        </div>

                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1">View Schedule Period</label>
                            <select class="form-select" id="monthlyPeriod">
                                <option value="1" selected>15th of the Month</option>
                                <option value="2">30th of the Month</option>
                                <option value="3">15th and 30th of the Month</option>
                            </select>
                        </div>

                        <div class="col-lg-7 col-md-6">
                            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
                            <div class="text-muted small">
                                Filter affects the table view only. Employee and employer shares can be set independently for each schedule period.
                            </div>
                        </div>

                    </div>
                </div>

                <div class="table-shell">
                    <div class="table-responsive">
                        <div class="table-scroll">
                            <table class="table table-hover align-middle mb-0 w-100 schedule-data-table" id="sodTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th width="80">No.</th>
                                        <th>Deduction Name</th>
                                        <th width="220" class="text-center">Employee Share</th>
                                        <th width="220" class="text-center">Employer Share</th>
                                        <th width="180" class="text-center">Schedule Type</th>
                                        <th width="140" class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="sodTable" data-page-window="adjacent"></div>
                </div>

            </div>
        </div>

    </div>

    <div class="modal fade" id="sodModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <form id="sodAddForm" class="modal-content shadow-lg">
                @csrf

                <div class="modal-header px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-semibold mb-1">Add Deduction Schedule</h5>
                        <small class="text-muted">Select the schedule type first, then choose the deduction to include.</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-3">

                    <div class="inner-card mb-3">
                        <div class="row g-3 align-items-end">
                            <div class="col-lg-4">
                                <label class="modal-section-title">Payroll Type</label>
                                <select class="form-select schedtype-select" id="sod_modal_schedule_type">
                                    <option value="regular" selected>Regular Cut-Off</option>
                                    <option value="weekly">Weekly</option>
                                </select>
                            </div>

                            <div class="col-lg-4">
                                <label class="modal-section-title">Schedule Period</label>
                                <select class="form-select schedtype-select" id="sod_modal_period">
                                    <option value="1">15th of the Month</option>
                                    <option value="2">30th of the Month</option>
                                    <option value="3">15th and 30th of the Month</option>
                                </select>
                            </div>

                            <div class="col-lg-4">
                                <label class="modal-section-title">Quick Info</label>
                                <div class="deduction-pill">
                                    <i class="bi bi-calendar2-check"></i>
                                    Only deductions not yet assigned to the selected schedule will appear below.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="inner-card">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100" id="sodPickTable">
                                <thead class="table-light text-uppercase small">
                                <tr>
                                    <th width="70">No.</th>
                                    <th width="180">Code</th>
                                    <th>Deduction Name</th>
                                    <th width="140" class="text-end">Action</th>
                                </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                </div>

                <div class="modal-footer px-4 py-3 border-top bg-white">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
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
                index: "{{ route('transaction.schedule.schedule_of_deductions.index') }}",
                load: "{{ route('transaction.schedule.schedule_of_deductions.load') }}",
                options: "{{ route('transaction.schedule.schedule_of_deductions.options') }}",
                add: "{{ route('transaction.schedule.schedule_of_deductions.add') }}",
                saveRate: "{{ route('transaction.schedule.schedule_of_deductions.save-rate') }}",
                delete: "{{ route('transaction.schedule.schedule_of_deductions.delete', ':id') }}"
            },
            csrfToken: "{{ csrf_token() }}",
            permissions: {
                view: @json(auth()->user()?->can('transched deducsched') ?? false),
                add: @json(auth()->user()?->can('transched deducsched add') ?? false),
                update: @json(auth()->user()?->can('transched deducsched upd') ?? false),
                delete: @json(auth()->user()?->can('transched deducsched del') ?? false)
            }
        };
    </script>
    <script src="{{ asset('js/transaction/schedule/schedule_of_deductions.js') }}"></script>
@endpush
