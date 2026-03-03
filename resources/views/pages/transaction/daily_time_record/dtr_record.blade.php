{{-- resources/views/pages/transaction/daily_time_record/dtr_record.blade.php --}}
@extends('layouts.app')

@section('title', 'DTR Record')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
    <style>
        #dtrrecord .card-header .btn{
            height:38px; padding:0 14px; white-space:nowrap;
            display:inline-flex; align-items:center; gap:6px;
        }
        #dtrSearch{ height:38px; }

        .action-btn{
            height:34px; padding:0 12px;
            display:inline-flex; align-items:center; gap:6px;
        }

        .dtr-filters{
            background:#f8fafc;
            border:1px solid rgba(15,23,42,.08);
            border-radius:12px;
            padding:14px;
            margin-bottom:14px;
        }

        /* compact inputs */
        .dtr-filters .form-select,
        .dtr-filters .form-control{ height:38px; }

        #dtrrecord .table-scroll{
            height:55vh;
            overflow:auto;
            border-radius:12px;
        }

        #dtrTable th, #dtrTable td{
            white-space:nowrap;
            vertical-align:middle;
        }

        /* Modal rounding */
        #importModal .modal-content,
        #monthlyModal .modal-content{ border-radius:16px; }
    </style>
@endpush

@section('content')
    <div class="tab-pane fade show active" id="dtrrecord">

        <div class="card border-0 shadow-sm">

            {{-- ✅ HEADER (Buttons belong here) --}}
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">

                <div>
                    <h5 class="mb-0 fw-semibold">DTR Record</h5>
                    <small class="text-muted">Import, evaluate, and manage employee daily time records.</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    {{-- Search --}}
                    <input type="text" id="dtrSearch" class="form-control form-control-sm"
                           placeholder="Search..." style="width:240px;">

                    {{-- ✅ Evaluate moved to TOP --}}
                    <button class="btn btn-success btn-sm" type="button" onclick="evaluateDtrAll()">
                        <i class="bi bi-check2-square"></i> Evaluate DTR
                    </button>

                    {{-- Import --}}
                    <button class="btn btn-warning btn-sm" type="button" onclick="openImportModal()">
                        <i class="bi bi-file-earmark-arrow-up"></i> Import Data
                    </button>

                    {{-- Monthly --}}
                    <button class="btn btn-primary btn-sm" type="button" onclick="openMonthlyModal()">
                        <i class="bi bi-calendar3"></i> Monthly DTR
                    </button>

                    {{-- Delete --}}
                    <button class="btn btn-danger btn-sm" type="button" onclick="deleteDtrBatch()">
                        <i class="bi bi-trash"></i> Delete DTR
                    </button>
                </div>

            </div>

            <div class="card-body p-3">

                {{-- ✅ FILTERS (Auto-load, no refresh button) --}}
                <div class="dtr-filters">
                    <div class="row g-3 align-items-end">

                        <div class="col-lg-3 col-md-6">
                            <label class="form-label fw-semibold mb-1">Branch</label>
                            <select class="form-select" id="branch"></select>
                        </div>

                        <div class="col-lg-3 col-md-6">
                            <label class="form-label fw-semibold mb-1">Department</label>
                            <select class="form-select" id="department"></select>
                        </div>

                        <div class="col-lg-3 col-md-6">
                            <label class="form-label fw-semibold mb-1">Period</label>
                            <div class="d-flex gap-2">
                                <select class="form-select" id="periodMonth"></select>
                                <select class="form-select" id="periodYear"></select>
                                <select class="form-select" id="periodCutoff">
                                    <option value="1" selected>15th</option>
                                    <option value="2">30th</option>
                                    <option value="3">One Month</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-lg-3 col-md-6">
                            <label class="form-label fw-semibold mb-1">Base Date</label>
                            <div class="d-flex gap-2">
                                <input type="date" class="form-control" id="baseDateFrom">
                                <input type="date" class="form-control" id="baseDateTo">
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="small text-muted">
                                Filters auto-refresh the list.
                            </div>
                        </div>

                    </div>
                </div>

                {{-- ✅ TABLE --}}
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="dtrTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th>DTR ID</th>
                                <th>Em ID</th>
                                <th>Name</th>
                                <th>Status</th>
                                <th>Late</th>
                                <th>OT</th>
                                <th class="text-end">DTR All</th>
                            </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </div>

    {{-- =========================
       IMPORT MODAL
    ========================= --}}
    <div class="modal fade" id="importModal" tabindex="-1">
        <div class="modal-dialog modal-md modal-dialog-centered">
            <form id="importForm" class="modal-content border-0 shadow-lg" enctype="multipart/form-data">
                @csrf

                <div class="modal-header px-4 py-3">
                    <h5 class="modal-title fw-semibold mb-0">Import Files</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-3">
                    {{-- ✅ FIXED: add id importFile used by JS --}}
                    <input type="file" name="file" id="importFile" class="form-control" required>

                    {{-- ✅ FIXED: hidden inputs used by JS --}}
                    <input type="hidden" name="branch" id="imp_branch">
                    <input type="hidden" name="department" id="imp_department">
                    <input type="hidden" name="month" id="imp_month">
                    <input type="hidden" name="year" id="imp_year">
                    <input type="hidden" name="cutoff" id="imp_cutoff">
                    <input type="hidden" name="base_from" id="imp_base_from">
                    <input type="hidden" name="base_to" id="imp_base_to">
                </div>

                <div class="modal-footer px-4 py-3 border-top">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check2"></i> OK
                    </button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- =========================
       MONTHLY MODAL
    ========================= --}}
    <div class="modal fade" id="monthlyModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header px-4 py-3">
                    <h5 class="modal-title fw-semibold mb-0">Monthly Schedule List</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-3 bg-light">
                    <div class="table-responsive bg-white rounded-3 p-2 shadow-sm">
                        {{-- ✅ FIXED: add id monthlyTable for DataTables --}}
                        <table class="table table-hover align-middle mb-0 w-100" id="monthlyTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="80">No.</th>
                                <th>Name</th>
                                <th width="220" class="text-end">
                                    <button type="button" class="btn btn-primary btn-sm" onclick="evaluateMonthlyAll()">
                                        <i class="bi bi-check2-square"></i> Evaluate
                                    </button>
                                </th>
                            </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

                <div class="modal-footer px-4 py-3 border-top">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // =========================
        // DataTables
        // =========================
        var dtrTable = $('#dtrTable').DataTable({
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
            columnDefs: [{ targets:[7], orderable:false }]
        });

        var monthlyTable = $('#monthlyTable').DataTable({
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
            columnDefs: [{ targets:[2], orderable:false }]
        });

        // =========================
        // Auto-load (debounced)
        // =========================
        let dtrAutoTimer = null;
        function autoLoadDtr(){
            clearTimeout(dtrAutoTimer);
            dtrAutoTimer = setTimeout(loadDtrRecords, 250); // debounce
        }

        $(document).ready(function(){
            // header search
            $('#dtrSearch').on('keyup', function(){
                dtrTable.search(this.value).draw();
            });

            // ✅ auto reload when filters change (no Refresh button)
            $('#branch, #department, #periodMonth, #periodYear, #periodCutoff, #baseDateFrom, #baseDateTo')
                .on('change', autoLoadDtr);

            // initial dropdown loads + initial table load
            initPage();

            // import submit
            $('#importForm').on('submit', function(e){
                e.preventDefault();

                var file = document.getElementById('importFile').files[0];
                if(!file){
                    Swal.fire('Validation', 'Please choose a file.', 'warning');
                    return;
                }

                var fd = new FormData(this);
                fd.append('_token', '{{ csrf_token() }}');

                ajaxRequest({
                    method:'POST',
                    url: "{{ route('transaction.daily_time_record.dtr_record.import') }}",
                    data: fd,
                    processData: false,
                    contentType: false,
                    successCallback: function(res){
                        if(res.status){
                            Swal.fire({icon:'success', title:'Imported!', timer:1200, showConfirmButton:false});
                            $('#importModal').modal('hide');
                            loadDtrRecords();
                        }else{
                            Swal.fire('Error', res.message || 'Import failed.', 'error');
                        }
                    },
                    errorCallback: function(){
                        Swal.fire('Error', 'Import failed.', 'error');
                    }
                });
            });
        });

        function initPage(){
            Promise.all([ load_Branch(), load_Department(), initPeriodDropdowns() ])
                .then(function(){
                    setDefaultBaseDates();
                    loadDtrRecords();
                }).catch(function(){
                setDefaultBaseDates();
                loadDtrRecords();
            });
        }

        function initPeriodDropdowns(){
            return new Promise(function(resolve){
                // Month/Year options (client-side)
                const months = [
                    {v:1,t:'January'},{v:2,t:'February'},{v:3,t:'March'},{v:4,t:'April'},{v:5,t:'May'},{v:6,t:'June'},
                    {v:7,t:'July'},{v:8,t:'August'},{v:9,t:'September'},{v:10,t:'October'},{v:11,t:'November'},{v:12,t:'December'}
                ];
                const now = new Date();
                const curM = now.getMonth()+1;
                const curY = now.getFullYear();

                const $m = $('#periodMonth');
                $m.empty();
                months.forEach(x => $m.append(`<option value="${x.v}" ${x.v===curM?'selected':''}>${x.t}</option>`));

                const $y = $('#periodYear');
                $y.empty();
                for(let yy=curY-10; yy<=curY; yy++){
                    $y.append(`<option value="${yy}" ${yy===curY?'selected':''}>${yy}</option>`);
                }

                resolve();
            });
        }

        function getFilters(){
            return {
                branch: $('#branch').val() || '',
                department: $('#department').val() || '',
                month: $('#periodMonth').val(),
                year: $('#periodYear').val(),
                cutoff: $('#periodCutoff').val(),
                base_from: $('#baseDateFrom').val(),
                base_to: $('#baseDateTo').val(),
            };
        }

        function setDefaultBaseDates(){
            var today = new Date().toISOString().slice(0,10);
            if(!$('#baseDateFrom').val()) $('#baseDateFrom').val(today);
            if(!$('#baseDateTo').val()) $('#baseDateTo').val(today);
        }

        // =========================
        // Dropdown loaders (change URLs if needed)
        // =========================
        function load_Branch(){
            return new Promise(function(resolve){
                ajaxRequest({
                    method:'GET',
                    url: "{{ route('setup.branch.load-branch') }}",
                    data:null,
                    successCallback:function(res){
                        var branches = res.data?.branches || res.branches || [];
                        var $b = $('#branch');
                        $b.empty().append('<option value="">All Branch</option>');
                        branches.forEach(function(x){
                            $b.append(`<option value="${x.id}">${escapeHtml(x.name ?? '')}</option>`);
                        });
                        resolve();
                        console.log('Branches:', res);
                    },
                    errorCallback:function(){
                        $('#branch').empty().append('<option value="">All Branch</option>');
                        resolve();
                    }
                });
            });
        }

        function load_Department(){
            return new Promise(function(resolve){
                ajaxRequest({
                    method:'GET',
                    url: "{{ route('setup.department.load-department') }}",
                    data:null,
                    successCallback:function(res){
                        var depts = res.data?.department || res.data?.departments || res.department || [];
                        var $d = $('#department');
                        $d.empty().append('<option value="">All Department</option>');
                        depts.forEach(function(x){
                            $d.append(`<option value="${x.id}">${escapeHtml(x.name ?? '')}</option>`);
                        });
                        resolve();
                        console.log('Departments:', res);
                    },
                    errorCallback:function(){
                        $('#department').empty().append('<option value="">All Department</option>');
                        resolve();
                    }
                });
            });
        }

        // =========================
        // Main table load
        // =========================
        function loadDtrRecords(){
            var f = getFilters();

            ajaxRequest({
                method:'GET',
                url: "{{ route('transaction.daily_time_record.load') }}",
                data: f,
                successCallback:function(res){
                    var list = res.data?.list || res.data?.rows || res.list || [];

                    var rows = list.map(function(r, idx){
                        var dtrid = r.dtrid || r.dtr_id || '';
                        var empid = r.empid || r.em_id || r.ecode || '';
                        var name  = r.name || r.fullname || r.employee_name || '';
                        var status = r.status || '';
                        var late  = r.late || r.total_late || '';
                        var ot    = r.ot || r.total_ot || '';

                        var act = `
                            <div class="d-flex justify-content-end">
                            <button type="button" class="btn btn-outline-primary btn-sm action-btn"
                                onclick="openDtrAll('${escapeHtml(dtrid)}','${escapeHtml(empid)}')">
                                <i class="bi bi-list-check"></i> DTR All
                            </button>
                            </div>
                        `;

                        return [
                            (idx+1),
                            escapeHtml(dtrid),
                            escapeHtml(empid),
                            escapeHtml(name),
                            escapeHtml(status),
                            escapeHtml(late),
                            escapeHtml(ot),
                            act
                        ];
                    });

                    dtrTable.clear().rows.add(rows).draw();
                },
                errorCallback:function(){
                    Swal.fire('Error','Unable to load DTR records.', 'error');
                    dtrTable.clear().draw();
                }
            });
        }

        // =========================
        // Actions
        // =========================
        function openImportModal(){
            var f = getFilters();

            $('#imp_branch').val(f.branch);
            $('#imp_department').val(f.department);
            $('#imp_month').val(f.month);
            $('#imp_year').val(f.year);
            $('#imp_cutoff').val(f.cutoff);
            $('#imp_base_from').val(f.base_from);
            $('#imp_base_to').val(f.base_to);

            $('#importModal').modal('show');
        }

        function openMonthlyModal(){
            $('#monthlyModal').modal('show');

            var f = getFilters();

            ajaxRequest({
                method:'GET',
                url: "{{ route('transaction.daily_time_record.monthly.list') }}",
                data: f,
                successCallback:function(res){
                    var list = res.data?.list || res.list || [];

                    var rows = list.map(function(r, idx){
                        var empId = r.emp_id || r.employee_id || r.id || '';
                        var name  = r.name || r.fullname || r.employee_name || '';

                        var btn = `
            <button type="button" class="btn btn-warning btn-sm"
              onclick="evaluateOneMonthly('${escapeHtml(empId)}')">
              <i class="bi bi-clock-history"></i> Evaluate
            </button>
          `;

                        return [ (idx+1), escapeHtml(name), `<div class="text-end">${btn}</div>` ];
                    });

                    monthlyTable.clear().rows.add(rows).draw();
                },
                errorCallback:function(){
                    monthlyTable.clear().rows.add([
                        ['-', 'Unable to load monthly schedule list (backend not ready).', '']
                    ]).draw();
                }
            });
        }

        function evaluateDtrAll(){
            var f = getFilters();

            ajaxRequest({
                method:'POST',
                url: "{{ route('transaction.daily_time_record.evaluate') }}",
                data: Object.assign({_token:'{{ csrf_token() }}'}, f),
                successCallback:function(res){
                    if(res.status){
                        Swal.fire({icon:'success', title:'Evaluated!', timer:1200, showConfirmButton:false});
                        loadDtrRecords();
                    }else{
                        Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
                    }
                },
                errorCallback:function(){
                    Swal.fire('Error', 'Evaluate failed.', 'error');
                }
            });
        }

        function evaluateMonthlyAll(){
            var f = getFilters();

            ajaxRequest({
                method:'POST',
                url: "{{ route('transaction.daily_time_record.evaluate.monthly.all') }}",
                data: Object.assign({_token:'{{ csrf_token() }}'}, f),
                successCallback:function(res){
                    if(res.status){
                        Swal.fire({icon:'success', title:'Evaluated!', timer:1200, showConfirmButton:false});
                        $('#monthlyModal').modal('hide');
                        loadDtrRecords();
                    }else{
                        Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
                    }
                },
                errorCallback:function(){
                    Swal.fire('Error', 'Evaluate failed.', 'error');
                }
            });
        }

        function evaluateOneMonthly(empId){
            var f = getFilters();

            ajaxRequest({
                method:'POST',
                url: "{{ route('transaction.daily_time_record.evaluate.one') }}",
                data: Object.assign({_token:'{{ csrf_token() }}', emp_id: empId}, f),
                successCallback:function(res){
                    if(res.status){
                        Swal.fire({icon:'success', title:'Evaluated!', timer:900, showConfirmButton:false});
                        loadDtrRecords();
                    }else{
                        Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
                    }
                },
                errorCallback:function(){
                    Swal.fire('Error', 'Evaluate failed.', 'error');
                }
            });
        }

        function deleteDtrBatch(){
            var f = getFilters();

            Swal.fire({
                icon:'warning',
                title:'Delete DTR?',
                text:'This will delete DTR records for the selected filters.',
                showCancelButton:true,
                confirmButtonText:'Yes, delete',
                cancelButtonText:'Cancel'
            }).then(function(r){
                if(!r.isConfirmed) return;

                ajaxRequest({
                    method:'DELETE',
                    url: "{{ route('transaction.daily_time_record.delete') }}",
                    data: Object.assign({_token:'{{ csrf_token() }}'}, f),
                    successCallback:function(res){
                        if(res.status){
                            Swal.fire({icon:'success', title:'Deleted!', timer:1100, showConfirmButton:false});
                            loadDtrRecords();
                        }else{
                            Swal.fire('Error', res.message || 'Delete failed.', 'error');
                        }
                    },
                    errorCallback:function(){
                        Swal.fire('Error', 'Delete failed.', 'error');
                    }
                });
            });
        }

        function openDtrAll(dtrid, empid){
            Swal.fire({
                icon:'info',
                title:'DTR All',
                html:`<div class="text-start">
        <div><b>DTR ID:</b> ${escapeHtml(dtrid)}</div>
        <div><b>Em ID:</b> ${escapeHtml(empid)}</div>
      </div>`,
                confirmButtonText:'Close'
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
