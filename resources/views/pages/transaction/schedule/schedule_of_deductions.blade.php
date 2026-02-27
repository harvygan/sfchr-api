@extends('layouts.app')

@section('title', 'Schedule of Deductions')

@push('styles')
    <style>
        /* ===== Match EMPLOYEE header/action sizing ===== */
        #schedductions .card-header .btn{
            height:38px;
            padding:0 14px;
            white-space:nowrap;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }
        #sodSearch{ height:38px; }

        .action-btn{
            height:34px;
            padding:0 12px;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }

        /* filters block */
        .sod-filters{
            background:#f8fafc;
            border:1px solid rgba(15,23,42,.08);
            border-radius:12px;
            padding:14px;
            margin-bottom:14px;
        }

        /* scroll area */
        #schedductions .table-scroll{
            height:55vh;
            overflow-y:auto;
            overflow-x:auto;
            width:100%;
            border-radius:12px;
        }

        /* stop DataTables wrapper from causing spill */
        #schedductions .dataTables_wrapper,
        #schedductions .dataTables_scroll,
        #schedductions .dataTables_scrollBody{
            width:100% !important;
        }
        #schedductions .dataTables_scrollBody{
            overflow: visible !important; /* let OUR wrapper handle scroll */
        }

        /* table sizing */
        #sodTable{
            width:100% !important;
            margin:0 !important;
        }
        #sodTable th, #sodTable td{
            white-space:nowrap;
            vertical-align:middle;
        }

        /* contribution select */
        .contri-select{
            height:34px;
            border-radius:8px;
            padding:0 10px;
            min-width:140px;
        }

        /* ===== Modal (Add New) table ===== */
        #sodModal .modal-content{ border-radius:16px; }
        #sodModal .table-responsive{ max-height:65vh; overflow:auto; }
        #sodPickTable{
            width:100% !important;
            margin:0 !important;
        }
        #sodPickTable th, #sodPickTable td{
            white-space:nowrap;
            vertical-align:middle;
        }
        .pick-btn{
            height:30px;
            padding:0 12px;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }
    </style>
@endpush

@section('content')
    <div class="tab-pane fade show active" id="schedductions" role="tabpanel">

        <div class="card border-0 shadow-sm">

            <!-- Header -->
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">Schedule of Deductions</h5>
                    <small class="text-muted">Manage monthly scheduled deductions and contribution rates.</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <input type="text" id="sodSearch" class="form-control form-control-sm"
                        placeholder="Search..." style="width:260px;">

                        @can('transched deducsched add')
                            <button class="btn btn-primary btn-sm px-3" type="button" onclick="openSodModal()">
                                <i class="bi bi-plus-lg"></i> Add New
                            </button>
                        @endCan
                </div>
            </div>

            <div class="card-body p-3">

                <!-- Filters -->
                <div class="sod-filters">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-4 col-md-6">
                            <label class="form-label fw-semibold mb-1">Monthly Period</label>
                            <select class="form-select" id="monthlyPeriod">
                                <option value="1" selected>15th of the Month</option>
                                <option value="2">30th of the Month</option>
                                <option value="3">15th & 30th of the Month</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Table -->
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="sodTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="80">No.</th>
                                <th>Deduction</th>
                                <th width="220">Contribution Eme</th>
                                <th width="220">Contribution Emr</th>
                                <th width="160" class="text-end">Action</th>
                            </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <!-- ========== Add New Modal ========== -->
    <div class="modal fade" id="sodModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form id="sodAddForm" class="modal-content border-0 shadow-lg">
                @csrf

                <input type="hidden" name="period" id="sod_period_hidden">

                <div class="modal-header px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Add New</h5>
                        <small class="text-muted">Select deduction to add into schedule</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-3 bg-light">
                    <div class="table-responsive bg-white rounded-3 shadow-sm p-2">
                        <table class="table table-hover align-middle mb-0 w-100" id="sodPickTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="160">Code</th>
                                <th>Deduction</th>
                                <th width="140" class="text-end">Action</th>
                            </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

                <div class="modal-footer px-4 py-3 border-top">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>

            </form>
        </div>
    </div>

    <script>
        // ===== Main table =====
        var sodTable = $('#sodTable').DataTable({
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
            pageLength: 10,
            columnDefs: [{ targets:[2,3,4], orderable:false }]
        });

        // ===== Modal pick table =====
        var sodPickTable = $('#sodPickTable').DataTable({
            deferRender:true,
            processing:true,
            paging:true,
            searching:true,
            ordering:false,
            lengthChange:true,
            autoWidth:false,
            responsive:false,
            scrollX:false,
            pageLength: 10,
            columnDefs: [{ targets:[3], orderable:false }]
        });

        $(document).ready(function(){

            // custom search
            $('#sodSearch').on('keyup', function(){
                sodTable.search(this.value).draw();
            });

            // reload list on period change
            $('#monthlyPeriod').on('change', function(){
                loadScheduleDeductions();
            });

            // initial load
            loadScheduleDeductions();

            // contribution change (delegate)
            $('#sodTable tbody').on('change', '.eme-select, .emr-select', function(){
                var schedId = $(this).data('id');
                saveDeductionRate(schedId);
            });

        });

        function getPeriod(){
            return $('#monthlyPeriod').val();
        }

        function loadScheduleDeductions(){
            var period = getPeriod();

            ajaxRequest({
                method:'GET',
                url: "{{ route('transaction.schedule.schedule_of_deductions.load') }}",
                data:{ period: period },
                successCallback:function(res){
                    var list = (res.data && res.data.list) ? res.data.list : [];

                    var rows = (list || []).map(function(r, idx){
                        var schedId = r.id || r.sched_id || '';
                        var name = r.name || r.deduction || r.title || '';

                        var emeVal = (r.eme_rate ?? r.eme ?? r.contri_eme ?? '100');
                        var emrVal = (r.emr_rate ?? r.emr ?? r.contri_emr ?? '100');

                        var emeSelect = `
                            <select class="form-select form-select-sm contri-select eme-select" data-id="${schedId}"
                            @cannot('transched deducsched upd') disabled @endCan>
                                <option value="0"   ${String(emeVal)==='0'?'selected':''}>0%</option>
                                <option value="50"  ${String(emeVal)==='50'?'selected':''}>50%</option>
                                <option value="75"  ${String(emeVal)==='75'?'selected':''}>75%</option>
                                <option value="100" ${String(emeVal)==='100'?'selected':''}>100%</option>
                            </select>
                        `;

                        var emrSelect = `
                            <select class="form-select form-select-sm contri-select emr-select" data-id="${schedId}"
                            @cannot('transched deducsched upd') disabled @endCan>
                                <option value="0"   ${String(emrVal)==='0'?'selected':''}>0%</option>
                                <option value="50"  ${String(emrVal)==='50'?'selected':''}>50%</option>
                                <option value="75"  ${String(emrVal)==='75'?'selected':''}>75%</option>
                                <option value="100" ${String(emrVal)==='100'?'selected':''}>100%</option>
                            </select>
                        `;

                        var actions = `
                            @can('transched deducsched del')
                            <div class="d-flex justify-content-end">
                            <button type="button" class="btn btn-danger btn-sm action-btn"
                                onclick="deleteScheduleDeduction('${schedId}')">
                                <i class="bi bi-trash"></i> Delete
                            </button>
                            </div>
                            @else
                                No Access
                            @endCan
                        `;

                        return [
                            (idx+1),
                            escapeHtml(name),
                            emeSelect,
                            emrSelect,
                            actions
                        ];
                    });

                    sodTable.clear().rows.add(rows).draw();
                },
                errorCallback:function(){
                    Swal.fire('Error','Unable to load schedule of deductions.','error');
                }
            });
        }

        function openSodModal(){
            var period = getPeriod();
            $('#sod_period_hidden').val(period);

            // ✅ show modal FIRST (opens even if backend fails)
            $('#sodModal').modal('show');

            ajaxRequest({
                method:'GET',
                url: "{{ route('transaction.schedule.schedule_of_deductions.options') }}",
                data:{ period: period },
                successCallback:function(res){
                    var opts = (res.data && (res.data.deductions || res.data.list)) ? (res.data.deductions || res.data.list) : (res.deductions || []);

                    var rows = (opts || []).map(function(d, idx){
                        var id = d.id || '';
                        var code = d.code || '';
                        var name = d.name || d.title || d.deduction || '';

                        var btn = `
                            <button type="button" class="btn btn-success btn-sm pick-btn"
                            onclick="selectDeduction('${id}')">
                            <i class="bi bi-check2"></i> Select
                            </button>
                        `;

                        return [
                            (idx+1),
                            escapeHtml(code),
                            escapeHtml(name),
                            `<div class="text-end">${btn}</div>`
                        ];
                    });

                    sodPickTable.clear().rows.add(rows).draw();
                },
                errorCallback:function(){
                    // keep modal open; show placeholder row
                    sodPickTable.clear().rows.add([
                        ['-', '-', 'Unable to load deductions list (backend not ready).', '']
                    ]).draw();
                }
            });
        }

        function selectDeduction(deductionId){
            var period = getPeriod();

            ajaxRequest({
                method:'POST',
                url: "{{ route('transaction.schedule.schedule_of_deductions.add') }}",
                data:{
                    _token: "{{ csrf_token() }}",
                    period: period,
                    deduction_id: deductionId
                },
                successCallback:function(res){
                    if(res.status){
                        Swal.fire({icon:'success', title:'Added!', timer:1000, showConfirmButton:false});
                        $('#sodModal').modal('hide');
                        loadScheduleDeductions();
                    }else{
                        Swal.fire('Error', res.message || 'Failed to add deduction.', 'error');
                    }
                },
                errorCallback:function(){
                    Swal.fire('Error','Failed to add deduction.','error');
                }
            });
        }

        function saveDeductionRate(schedId){
            var $eme = $('.eme-select[data-id="'+schedId+'"]');
            var $emr = $('.emr-select[data-id="'+schedId+'"]');

            var eme = $eme.val();
            var emr = $emr.val();

            ajaxRequest({
                method:'POST',
                url: "{{ route('transaction.schedule.schedule_of_deductions.save-rate') }}",
                data:{
                    _token: "{{ csrf_token() }}",
                    id: schedId,
                    period: getPeriod(),
                    eme: eme,
                    emr: emr
                },
                successCallback:function(res){
                    if(!res.status){
                        Swal.fire('Error', res.message || 'Failed to save rate.', 'error');
                        loadScheduleDeductions();
                    }
                },
                errorCallback:function(){
                    Swal.fire('Error','Failed to save rate.','error');
                    loadScheduleDeductions();
                }
            });
        }

        function deleteScheduleDeduction(id){
            Swal.fire({
                icon:'warning',
                title:'Delete this deduction?',
                text:'This will remove it from the schedule.',
                showCancelButton:true,
                confirmButtonText:'Yes, delete',
                cancelButtonText:'Cancel'
            }).then(function(r){
                if(!r.isConfirmed) return;

                ajaxRequest({
                    method:'DELETE',
                    url:`{{ url('transaction/schedule/schedule_of_deductions/delete') }}/${id}`,
                    data:{
                        _token: "{{ csrf_token() }}",
                        period: getPeriod()
                    },
                    successCallback:function(res){
                        if(res.status){
                            Swal.fire({icon:'success', title:'Deleted!', timer:900, showConfirmButton:false});
                            loadScheduleDeductions();
                        }else{
                            Swal.fire('Error', res.message || 'Delete failed.', 'error');
                        }
                    },
                    errorCallback:function(){
                        Swal.fire('Error','Delete failed.','error');
                    }
                });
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
