@extends('layouts.app')

@section('title', 'Late Record')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
    <style>
        /* ===== Match EMPLOYEE header/action sizing ===== */
        #laterecord .card-header .btn{
            height:38px;
            padding:0 14px;
            white-space:nowrap;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }
        #lateSearch{ height:38px; }

        .action-btn{
            height:34px;
            padding:0 12px;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }

        /* ===== Filters: ONE LINE / compact ===== */
        .late-filters{
            background:#f8fafc;
            border:1px solid rgba(15,23,42,.08);
            border-radius:12px;
            padding:12px;
            margin-bottom:14px;
        }
        .late-filters .form-select,
        .late-filters .form-control{
            height:38px;
        }
        .late-filters .form-label{
            margin:0;
            font-size:.85rem;
            font-weight:600;
            color:#475569;
        }
        /* a single row that scrolls horizontally on small screens */
        .late-filters-row{
            display:flex;
            align-items:flex-end;
            gap:12px;
            flex-wrap:nowrap;
            overflow-x:auto;
            padding-bottom:2px;
        }
        .late-filters-row::-webkit-scrollbar{ height:6px; }
        .late-filters-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }
        .late-filters-row .filter-item{
            flex:0 0 auto;
            min-width: 170px;
        }
        .late-filters-row .filter-item.w-220{ min-width:220px; }
        .late-filters-row .filter-item.w-140{ min-width:140px; }
        .late-filters-row .filter-item.w-200{ min-width:200px; }

        /* ===== Scroll area ===== */
        #laterecord .table-scroll{
            height:55vh;
            overflow-y:auto;
            overflow-x:auto;
            width:100%;
            border-radius:12px;
        }

        /* DataTables wrapper safety */
        #laterecord .dataTables_wrapper,
        #laterecord .dataTables_scroll,
        #laterecord .dataTables_scrollBody{
            width:100% !important;
        }
        #laterecord .dataTables_scrollBody{
            overflow:visible !important;
        }

        #lateTable{
            width:100% !important;
            margin:0 !important;
        }
        #lateTable th, #lateTable td{
            white-space:nowrap;
            vertical-align:middle;
        }
    </style>
@endpush

@section('content')
    <div class="tab-pane fade show active" id="laterecord" role="tabpanel">

        <div class="card border-0 shadow-sm">

            <!-- ✅ HEADER (search only; removed View button) -->
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">Late Record</h5>
                    <small class="text-muted">Monitor employee late counts per monthly period.</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <input type="text" id="lateSearch" class="form-control form-control-sm"
                           placeholder="Search..." style="width:260px;">
                </div>
            </div>

            <div class="card-body p-3">

                <!-- ✅ FILTERS (ONE LINE) + AUTO LOAD on change -->
                <div class="late-filters">
                    <div class="late-filters-row">
                        <div class="filter-item w-220">
                            <label class="form-label mb-1">Branch</label>
                            <select class="form-select" id="lateBranch">
                                <option value=""></option>
                                @foreach($branches as $r)
                                    <option value="{{ $r->id }}">{{ $r->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="filter-item w-220">
                            <label class="form-label mb-1">Department</label>
                            <select class="form-select" id="lateDepartment">
                                <option value=""></option>
                                @foreach($departments as $r)
                                    <option value="{{ $r->id }}">{{ $r->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="filter-item w-200">
                            <label class="form-label mb-1">Month</label>
                            <select class="form-select" id="lateMonth">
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
                            <select class="form-select" id="lateYear">
                                @for($y=$curY-10; $y<=$curY+1; $y++)
                                    <option value="{{ $y }}" {{ $y===$curY ? 'selected' : '' }}>{{ $y }}</option>
                                @endfor
                            </select>
                        </div>

                        <div class="filter-item w-220">
                            <label class="form-label mb-1">Cutoff</label>
                            <select class="form-select" id="lateCutoff">
                                <option value="1" selected>15th of the Month</option>
                                <option value="2">30th of the Month</option>
                            </select>
                        </div>

                    </div>
                </div>

                <!-- ✅ TABLE -->
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="lateTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="120">Em ID</th>
                                <th>Name</th>
                                <th width="140" class="text-center">No. of Late</th>
                                <th width="140" class="text-center"># post Late</th>
                                <th width="160" class="text-center"># of Acc Late</th>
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
        // ===== DataTable init (remove default search box; we use #lateSearch) =====
        const lateTable = $('#lateTable').DataTable({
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

            // custom header search
            $('#lateSearch').on('keyup', function(){
                lateTable.search(this.value).draw();
            });

            // ✅ Auto load when filters change (no View button)
            $('#lateBranch, #lateDepartment, #lateMonth, #lateYear, #lateCutoff')
                .on('change', loadLateRecord);

            // optional: first load
            loadLateRecord();
        });

        function getLateFilters(){
            return {
                branch: $('#lateBranch').val(),
                department: $('#lateDepartment').val(),
                month: $('#lateMonth').val(),
                year: $('#lateYear').val(),
                cutoff: $('#lateCutoff').val()
            };
        }

        function loadLateRecord(){
            const f = getLateFilters();

            ajaxRequest({
                method:'GET',
                url: "{{ route('transaction.daily_time_record.late_record.load') }}",
                data: f,
                successCallback:function(res){
                    const list = res.data?.list || res.list || [];
                    
                    console.log(list);

                    const rows = list.map((r, idx) => {
                        return [
                            (idx+1),
                            escapeHtml(r.emp_id ?? r.em_id ?? ''),
                            escapeHtml(r.name ?? r.emp_name ?? ''),
                            (r.no_late ?? r.late_count ?? 0),
                            (r.post_late ?? 0),
                            (r.acc_late ?? r.accumulated_late ?? 0)
                        ];
                    });

                    lateTable.clear().rows.add(rows).draw();
                },
                errorCallback:function(){
                    Swal.fire('Error','Unable to load late record.','error');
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
