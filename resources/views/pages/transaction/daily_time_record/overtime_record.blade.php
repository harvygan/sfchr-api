@extends('layouts.app')

@section('title', 'Overtime Record')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
    <style>
        /* ===== Match EMPLOYEE header/action sizing ===== */
        #overtimerecord .card-header .btn{
            height:38px;
            padding:0 14px;
            white-space:nowrap;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }
        #otSearch{ height:38px; }

        .action-btn{
            height:34px;
            padding:0 12px;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }

        /* ===== Filters: ONE LINE / compact ===== */
        .ot-filters{
            background:#f8fafc;
            border:1px solid rgba(15,23,42,.08);
            border-radius:12px;
            padding:12px;
            margin-bottom:14px;
        }
        .ot-filters .form-select,
        .ot-filters .form-control{
            height:38px;
        }
        .ot-filters .form-label{
            margin:0;
            font-size:.85rem;
            font-weight:600;
            color:#475569;
        }

        /* one row (horizontal scroll on small screens) */
        .ot-filters-row{
            display:flex;
            align-items:flex-end;
            gap:12px;
            flex-wrap:nowrap;
            overflow-x:auto;
            padding-bottom:2px;
        }
        .ot-filters-row::-webkit-scrollbar{ height:6px; }
        .ot-filters-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }

        .ot-filters-row .filter-item{ flex:0 0 auto; min-width:170px; }
        .ot-filters-row .filter-item.w-220{ min-width:220px; }
        .ot-filters-row .filter-item.w-140{ min-width:140px; }
        .ot-filters-row .filter-item.w-200{ min-width:200px; }

        /* ===== Scroll area ===== */
        #overtimerecord .table-scroll{
            height:55vh;
            overflow-y:auto;
            overflow-x:auto;
            width:100%;
            border-radius:12px;
        }

        /* DataTables wrapper safety */
        #overtimerecord .dataTables_wrapper,
        #overtimerecord .dataTables_scroll,
        #overtimerecord .dataTables_scrollBody{
            width:100% !important;
        }
        #overtimerecord .dataTables_scrollBody{
            overflow:visible !important;
        }

        #otTable{
            width:100% !important;
            margin:0 !important;
        }
        #otTable th, #otTable td{
            white-space:nowrap;
            vertical-align:middle;
        }
    </style>
@endpush

@section('content')
    <div class="tab-pane fade show active" id="overtimerecord" role="tabpanel">

        <div class="card border-0 shadow-sm">

            {{-- HEADER --}}
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">Overtime Record</h5>
                    <small class="text-muted">Monitor employee overtime counts per monthly period.</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <input type="text" id="otSearch" class="form-control form-control-sm"
                           placeholder="Search..." style="width:260px;">
                </div>
            </div>

            <div class="card-body p-3">

                {{-- FILTERS (auto load) --}}
                <div class="ot-filters">
                    <div class="ot-filters-row">

                        <div class="filter-item w-220">
                            <label class="form-label mb-1">Branch</label>
                            <select class="form-select" id="otBranch">
                                <option value=""></option>
                                @foreach($branches as $r)
                                    <option value="{{ $r->id }}">{{ $r->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="filter-item w-220">
                            <label class="form-label mb-1">Department</label>
                            <select class="form-select" id="otDepartment">
                                <option value=""></option>
                                @foreach($departments as $r)
                                    <option value="{{ $r->id }}">{{ $r->name }}</option>
                                @endforeach
                            </select>
                            </select>
                        </div>

                        <div class="filter-item w-200">
                            <label class="form-label mb-1">Month</label>
                            <select class="form-select" id="otMonth">
                                @php
                                    $months = [
                                      1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                                      7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                                    ];
                                    $curM = (int)date('n');
                                    $curY = (int)date('Y');
                                @endphp
                                @foreach($months as $k=>$v)
                                    <option value="{{ $k }}" {{ $k===$curM ? 'selected' : '' }}>{{ $v }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="filter-item w-140">
                            <label class="form-label mb-1">Year</label>
                            <select class="form-select" id="otYear">
                                @for($y=$curY-10; $y<=$curY; $y++)
                                    <option value="{{ $y }}" {{ $y===$curY ? 'selected' : '' }}>{{ $y }}</option>
                                @endfor
                            </select>
                        </div>

                        <div class="filter-item w-220">
                            <label class="form-label mb-1">Cutoff</label>
                            <select class="form-select" id="otCutoff">
                                <option value="15" selected>15th of the Month</option>
                                <option value="30">30th of the Month</option>
                            </select>
                        </div>

                        <div class="filter-item w-220">
                            <label class="form-label mb-1">&nbsp;</label>
                            <div class="small text-muted" style="line-height:1.15;">
                                Auto-loads when you change filters.
                            </div>
                        </div>

                    </div>
                </div>

                {{-- TABLE --}}
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="otTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="120">Em ID</th>
                                <th>Name</th>
                                <th width="160" class="text-center">No. of OT</th>
                            </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <script>
        const otTable = $('#otTable').DataTable({
            deferRender:true,
            processing:true,
            paging:true,
            searching:true,
            ordering:false,
            lengthChange:true,
            autoWidth:false,
            responsive:false,
            scrollX:false,
            dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
            pageLength: 10
        });

        $(document).ready(function(){
            $('#otSearch').on('keyup', function(){
                otTable.search(this.value).draw();
            });

            $('#otBranch, #otDepartment, #otMonth, #otYear, #otCutoff')
                .on('change', loadOtRecord);

            loadOtRecord();
        });

        function getOtFilters(){
            return {
                branch: $('#otBranch').val(),
                department: $('#otDepartment').val(),
                month: $('#otMonth').val(),
                year: $('#otYear').val(),
                cutoff: $('#otCutoff').val()
            };
        }

    function loadOtRecord(){

        const branch     = $('#otBranch').val() || '';
        const department = $('#otDepartment').val() || '';
        const month      = $('#otMonth').val();
        const year       = $('#otYear').val();

        ajaxRequest({
            method: 'GET',
            url: "{{ route('transaction.daily_time_record.overtime_record.load') }}",
            data: {
                branch: branch,
                department: department,
                month: month,
                year: year,
                cutoff: $('#otCutoff').val() || '15'
            },
            successCallback: function(res){
                const list = res.data?.list || res.list || [];
                const rows = list.map((r, idx) => ([
                    (idx + 1),
                    escapeHtml(r.emp_id ?? r.em_id ?? ''),
                    escapeHtml(r.name ?? r.emp_name ?? ''),
                    (r.no_ot ?? r.ot_count ?? r.total_ot ?? 0)
                ]));
                otTable.clear().rows.add(rows).draw();
            },
            errorCallback: function(){
                Swal.fire('Error','Unable to load overtime record.','error');
            }
        });
    }

        function escapeHtml(str){
            return String(str ?? '')
                .replaceAll('&','&amp;')
                .replaceAll('<','&lt;')
                .replaceAll('>','&gt;')
                .replaceAll('"','&quot;')
                .replaceAll("'","&#039;");
        }
    </script>
@endsection
