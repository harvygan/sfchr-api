@extends('layouts.app')

@section('title', 'DTR Monthly Schedule')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
    <style>
        /* ===== Match EMPLOYEE header/action sizing ===== */
        #dtrmonthly .card-header .btn{
            height:38px;
            padding:0 14px;
            white-space:nowrap;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }
        #dtrSearch{ height:38px; }

        .action-btn{
            height:34px;
            padding:0 12px;
            display:inline-flex;
            align-items:center;
            gap:6px;
        }

        /* ===== Filters block ===== */
        .dtr-filters{
            background:#f8fafc;
            border:1px solid rgba(15,23,42,.08);
            border-radius:12px;
            padding:14px;
            margin-bottom:14px;
        }

        /* ===== Scroll area ===== */
        #dtrmonthly .table-scroll{
            height:55vh;
            overflow-y:auto;
            overflow-x:auto;
            width:100%;
        }

        /* DataTables wrapper safety */
        #dtrmonthly .dataTables_wrapper,
        #dtrmonthly .dataTables_scroll,
        #dtrmonthly .dataTables_scrollBody{
            width:100% !important;
        }
        #dtrmonthly .dataTables_scrollBody{
            overflow:visible !important;
        }

        #dtrTable{ width:100% !important; margin:0 !important; }
        #dtrTable th, #dtrTable td{ white-space:nowrap; vertical-align:middle; }

        /* ===== Schedule Modal ===== */
        .sched-table th, .sched-table td{ vertical-align:middle; white-space:nowrap; }
        .sched-table thead th{ text-transform:uppercase; font-size:12px; letter-spacing:.4px; }
        .time-cell{ min-width:140px; }
        .time-wrap{ display:flex; align-items:center; gap:8px; justify-content:center; }
        .time-wrap input[type="time"]{ height:34px; padding:0 10px; border-radius:8px; }
        .clock-btn{
            width:34px; height:34px; border-radius:8px;
            display:inline-flex; align-items:center; justify-content:center;
        }

        /* ===== Add New (Employee List) Modal ===== */
        #employeeListModal .modal-content{ border-radius:16px; }
        #employeeListModal .table-responsive{ max-height: 70vh; overflow:auto; }
        #empPickTable{ width:100% !important; margin:0 !important; }
        #empPickTable th, #empPickTable td{ white-space:nowrap; vertical-align:middle; }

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
    <div class="tab-pane fade show active" id="dtrmonthly" role="tabpanel">

        <div class="card border-0 shadow-sm">

            <!-- Header -->
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-semibold">DTR Monthly Schedule</h5>
                    <small class="text-muted">Manage employee monthly schedule (AM/PM IN/OUT)</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <input type="text" id="dtrSearch" class="form-control form-control-sm"
                           placeholder="Search..." style="width:260px;">

                    @can('transched dtrmonthsched add')
                    <button class="btn btn-primary btn-sm px-3" type="button" onclick="openAddNewEmployee()">
                        <i class="bi bi-plus-lg"></i> Add New
                    </button>
                    @endCan

                </div>
            </div>

            <div class="card-body p-3">

                <!-- Filters -->
                <div class="dtr-filters">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label fw-semibold mb-1">Period (Month)</label>
                            <select class="form-select" id="periodMonth">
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

                        <div class="col-lg-2 col-md-6">
                            <label class="form-label fw-semibold mb-1">Year</label>
                            <select class="form-select" id="periodYear">
                                @for($y=$curY-10; $y<=$curY; $y++)
                                    <option value="{{ $y }}" {{ $y===$curY ? 'selected' : '' }}>{{ $y }}</option>
                                @endfor
                            </select>
                        </div>

                        <div class="col-lg-7 col-md-12">
                            <div class="small text-muted">Changing Month/Year will auto refresh the list.</div>
                        </div>
                    </div>
                </div>

                <!-- Main Table -->
                <div class="table-responsive">
                    <div class="table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="dtrTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="80">No.</th>
                                <th>Name</th>
                                <th width="220" class="text-end">Action</th>
                            </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <!-- ========== Schedule Modal ========== -->
    <div class="modal fade" id="scheduleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <form id="scheduleForm" class="modal-content border-0 shadow-lg rounded-4">
                @csrf
                <input type="hidden" id="sched_emp_id" name="emp_id">
                <input type="hidden" name="month" id="sched_month">
                <input type="hidden" name="year" id="sched_year">

                <div class="modal-header px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Monthly Schedule</h5>
                        <small class="text-muted" id="sched_subtitle">Employee</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-3 bg-light">

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div class="small text-muted">
                            Period: <span class="fw-semibold" id="sched_period_label"></span>
                        </div>

                        <div class="d-flex gap-2">
                            @can('transched dtrmonthsched upd')
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="fillWeekdaysDefault()">
                                <i class="bi bi-magic"></i> Auto Fill Weekdays
                            </button>
                            <button type="button" class="btn btn-outline-danger btn-sm" onclick="clearAllTimes()">
                                <i class="bi bi-eraser"></i> Clear
                            </button>
                            @endCan
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered bg-white sched-table">
                            <thead>
                            <tr>
                                <th rowspan="2" style="min-width:160px;">Day</th>
                                <th colspan="2" class="text-center">AM</th>
                                <th colspan="2" class="text-center">PM</th>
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

                <div class="modal-footer px-4 py-3 border-top">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    @can('transched dtrmonthsched upd')
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-save"></i> Save Schedule
                    </button>
                    @endCan
                </div>
            </form>
        </div>
    </div>

    <!-- ========== Add New Employee List Modal (TABLE LAYOUT) ========== -->
    <div class="modal fade" id="employeeListModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Employee List</h5>
                        <small class="text-muted">Select employee to add in this monthly period</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-3 bg-light">
                    <div class="table-responsive bg-white rounded-3 shadow-sm p-2">
                        <table class="table table-hover align-middle mb-0 w-100" id="empPickTable">
                            <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="140">Code</th>
                                <th>Name</th>
                                <th>Designation</th>
                                <th>Department</th>
                                <th>Branch</th>
                                <th width="120" class="text-end">Action</th>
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
        // ============================
        // MAIN TABLE
        // ============================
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
            columnDefs: [{ targets:[2], orderable:false }]
        });

        // ============================
        // MODAL PICK TABLE
        // ============================
        var empPickTable = $('#empPickTable').DataTable({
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
            columnDefs: [{ targets:[6], orderable:false }]
        });

        $(document).ready(function(){

            $('#dtrSearch').on('keyup', function(){
                dtrTable.search(this.value).draw();
            });

            $('#periodMonth, #periodYear').on('change', function(){
                loadDtrMonthly();
            });

            loadDtrMonthly();

            // save schedule
            $('#scheduleForm').on('submit', function(e){
                e.preventDefault();

                ajaxRequest({
                    method:'POST',
                    url:"{{ route('transaction.schedule.dtr_monthly_schedule.schedule.save') }}",
                    data: collectSchedulePayload(),
                    successCallback:function(res){
                        if(res.status){
                            Swal.fire({icon:'success', title:'Saved!', timer:1200, showConfirmButton:false});
                            $('#scheduleModal').modal('hide');
                        }else{
                            Swal.fire('Error', res.message || 'Save failed.', 'error');
                        }
                    },
                    errorCallback:function(){
                        Swal.fire('Error', 'Save failed.', 'error');
                    }
                });
            });

        });

        function getPeriod(){
            return { month: $('#periodMonth').val(), year: $('#periodYear').val() };
        }

        function loadDtrMonthly(){
            var p = getPeriod();

            ajaxRequest({
                method:'GET',
                url:"{{ route('transaction.schedule.dtr_monthly_schedule.load') }}",
                data:{ month:p.month, year:p.year },
                successCallback:function(res){

                    const list = Array.isArray(res.data)
                        ? res.data
                        : (res.data?.list || []);

                    const rows = list.map((r, idx) => {

                        const name = r.name ?? '';
                        const empId = r.id ?? '';

                        const actions = `
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-warning btn-sm action-btn"
                                    onclick="openScheduleModal('${empId}','${escapeHtml(name)}')">
                                    <i class="bi bi-clock"></i> Schedule
                                </button>
                                @can('transched dtrmonthsched del')
                                <button type="button" class="btn btn-danger btn-sm action-btn"
                                    onclick="deleteMonthlyEmployee('${empId}','${escapeHtml(name)}')">
                                    <i class="bi bi-x-lg"></i> Delete
                                </button>
                                @endCan
                            </div>
                        `;

                        return [ (idx+1), escapeHtml(name), actions ];
                    });

                    dtrTable.clear().rows.add(rows).draw();
                },
                errorCallback:function(){
                    Swal.fire('Error','Unable to load employees.','error');
                }
            });
        }

        // ============================
        // ADD NEW (EMPLOYEE LIST MODAL)
        // ============================
        function openAddNewEmployee(){
            var p = getPeriod();

            // open first
            $('#employeeListModal').modal('show');

            // clear table quickly
            empPickTable.clear().rows.add([
                ['-','-','Loading...','-','-','-','']
            ]).draw();

            ajaxRequest({
                method:'GET',
                url:"{{ route('transaction.schedule.dtr_monthly_schedule.employee-options') }}",
               
                successCallback:function(res){
                    var opts = (res.data && res.data.employees) ? res.data.employees : (res.employees || []);

                    var rows = opts.map(function(e, idx){
                        var id = e.id || e.emp_id || e.employee_id || '';
                        var code = e.code || e.ecode || e.empcode || '';
                        var name = e.name || e.fullname || e.employee_name || '';
                        var desig = (e.position && e.position.title) ? e.position.title : (e.designation || '');
                        var dept  = (e.department && e.department.name) ? e.department.name : (e.department_name || '');
                        var br    = (e.branch_detail && e.branch_detail.name) ? e.branch_detail.name : (e.branch_name || '');

                        var btn = `
                            <button type="button" class="btn btn-primary btn-sm pick-btn"
                            onclick="addEmployeeToMonthly('${id}')">
                            <i class="bi bi-plus-lg"></i> Add
                            </button>
                        `;

                        return [
                            (idx+1),
                            escapeHtml(code),
                            escapeHtml(name),
                            escapeHtml(desig),
                            escapeHtml(dept),
                            escapeHtml(br),
                            '<div class="text-end">'+btn+'</div>'
                        ];
                    });

                    empPickTable.clear().rows.add(rows).draw();
                },
                errorCallback:function(){
                    empPickTable.clear().rows.add([
                        ['-','-','Unable to load employee list.','-','-','-','']
                    ]).draw();
                }
            });
        }

        function addEmployeeToMonthly(empId){
            var p = getPeriod();

            ajaxRequest({
                method:'POST',
                url:"{{ route('transaction.schedule.dtr_monthly_schedule.add-employee') }}",
                data:{
                    _token: "{{ csrf_token() }}",
                    emp_id: empId,
                    month: p.month,
                    year: p.year
                },
                successCallback:function(res){
                    if(res.status){
                        Swal.fire({icon:'success', title:'Added!', timer:1000, showConfirmButton:false});
                        $('#employeeListModal').modal('hide');
                        loadDtrMonthly();
                    }else{
                        Swal.fire('Error', res.message || 'Failed to add employee.', 'error');
                    }
                },
                errorCallback:function(){
                    Swal.fire('Error','Failed to add employee.','error');
                }
            });
        }

        // ============================
        // SCHEDULE MODAL
        // ============================
        function openScheduleModal(empId, empName){
            var p = getPeriod();

            // Set hidden fields in modal
            $('#sched_emp_id').val(empId);
            $('#sched_month').val(p.month);
            $('#sched_year').val(p.year);

            $('#sched_subtitle').text(empName);
            $('#sched_period_label').text($('#periodMonth option:selected').text() + ' ' + p.year);

            // Build table rows for the month
            buildScheduleRows(p.month, p.year);
            clearAllTimes();

            $('#scheduleModal').modal('show');

            // Load existing schedule from backend
            ajaxRequest({
                method:'GET',
                url:"{{ route('transaction.schedule.dtr_monthly_schedule.schedule.load') }}",
                data:{ emp_id: empId, month: p.month, year: p.year },
                successCallback:function(res){
                    if(res.status && res.data && res.data.schedule){
                        var sched = res.data.schedule;
                        
Object.entries(sched).forEach(([date, t]) => {
    const row = document.querySelector(`#schedBody tr[data-date="${date}"]`);
    if (!row) return;

    // Generate input HTML dynamically based on permission
    const inputHtml = (key, value) => `
        <input type="time" class="form-control form-control-sm"
               data-key="${key}"
               value="${value || ''}"
               @cannot('transched dtrmonthsched upd') readonly @endCan>
    `;

    row.innerHTML = `
        <td class="fw-semibold">${date}</td>
        <td class="text-center">${inputHtml('am_in', t.amintime)}</td>
        <td class="text-center">${inputHtml('am_out', t.amouttime)}</td>
        <td class="text-center">${inputHtml('pm_in', t.pmintime)}</td>
        <td class="text-center">${inputHtml('pm_out', t.pmouttime)}</td>
    `;
});
                    }
                },
                errorCallback:function(xhr){
                    console.warn('Schedule load failed:', xhr && xhr.status);
                }
            });
        }

        function deleteMonthlyEmployee(empId, empName){
            Swal.fire({
                icon:'warning',
                title:'Delete ' + empName + '?',
                text:'This will remove the employee from the monthly list for this period.',
                showCancelButton:true,
                confirmButtonText:'Yes, delete',
                cancelButtonText:'Cancel'
            }).then(function(r){
                if(!r.isConfirmed) return;

                var p = getPeriod();

                ajaxRequest({
                    method:'DELETE',
                    url:`{{ url('transaction/schedule/dtr_monthly_schedule/delete') }}/${empId}`,
                    data:{ _token:'{{ csrf_token() }}', month:p.month, year:p.year },
                    successCallback:function(res){
                        if(res.status){
                            Swal.fire({icon:'success', title:'Deleted!', timer:1000, showConfirmButton:false});
                            loadDtrMonthly();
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

        // ============================
        // schedule table helpers (timezone-safe)
        // ============================
        
        function pad2(n){ return String(n).padStart(2,'0'); }
        function isoDate(y,m,d){ return y + '-' + pad2(m) + '-' + pad2(d); }

        function buildScheduleRows(month, year){
            var m = parseInt(month, 10);
            var y = parseInt(year, 10);
            var daysInMonth = new Date(y, m, 0).getDate();

            var tbody = document.getElementById('schedBody');
            tbody.innerHTML = '';

            for(var d=1; d<=daysInMonth; d++){
                var iso = isoDate(y, m, d);
                var dateObj = new Date(y, m-1, d);
                var dow = dateObj.toLocaleDateString('en-US', { weekday:'short' });
                var label = iso + ' (' + dow + ')';

                tbody.insertAdjacentHTML('beforeend', `
        <tr data-date="${iso}">
          <td class="fw-semibold">${label}</td>
          ${timeCellHtml('am_in')}
          ${timeCellHtml('am_out')}
          ${timeCellHtml('pm_in')}
          ${timeCellHtml('pm_out')}
        </tr>
      `);
            }
        }

        function timeCellHtml(key){
            return `
      <td class="text-center time-cell">
        <div class="time-wrap">
          <input type="time" class="form-control form-control-sm" data-key="${key}">
        </div>
      </td>
    `;
        }

        function focusTime(btn){
            var input = btn.closest('td').querySelector('input[type="time"]');
            if(input) input.focus();
        }

        function setRowTimes(dateIso, t){
            var row = document.querySelector(`#schedBody tr[data-date="${dateIso}"]`);
            if(!row) return;

            var map = {
                am_in:  (t && t.am_in)  ? t.am_in  : '',
                am_out: (t && t.am_out) ? t.am_out : '',
                pm_in:  (t && t.pm_in)  ? t.pm_in  : '',
                pm_out: (t && t.pm_out) ? t.pm_out : ''
            };

            Object.keys(map).forEach(function(k){
                var input = row.querySelector(`input[data-key="${k}"]`);
                if(input) input.value = map[k];
            });
        }

        function collectSchedulePayload(){
            var emp_id = $('#sched_emp_id').val();
            var month = $('#sched_month').val();
            var year  = $('#sched_year').val();

            var data = [];
            document.querySelectorAll('#schedBody tr').forEach(function(tr){
                var date = tr.getAttribute('data-date');
                var get = function(k){
                    var el = tr.querySelector(`input[data-key="${k}"]`);
                    return el ? (el.value || '') : '';
                };

                data.push({
                    date: date,
                    am_in:  get('am_in'),
                    am_out: get('am_out'),
                    pm_in:  get('pm_in'),
                    pm_out: get('pm_out')
                });
            });

            return {
                _token: '{{ csrf_token() }}',
                emp_id: emp_id,
                month: month,
                year: year,
                rows: JSON.stringify(data)
            };
        }

        function fillWeekdaysDefault(){
            document.querySelectorAll('#schedBody tr').forEach(function(tr){
                var date = tr.getAttribute('data-date');
                var d = new Date(date + 'T00:00:00');
                var dow = d.getDay();
                if(dow === 0 || dow === 6) return;

                tr.querySelector('input[data-key="am_in"]').value  = '08:05';
                tr.querySelector('input[data-key="am_out"]').value = '12:00';
                tr.querySelector('input[data-key="pm_in"]').value  = '13:00';
                tr.querySelector('input[data-key="pm_out"]').value = '17:00';
            });
        }

        function clearAllTimes(){
            document.querySelectorAll('#schedBody input[type="time"]').forEach(function(i){
                i.value = '';
            });
        }

        function escapeHtml(str){
            return String(str == null ? '' : str)
                .replaceAll('&','&amp;')
                .replaceAll('<','&lt;')
                .replaceAll('>','&gt;')
                .replaceAll('"','&quot;')
                .replaceAll("'","&#039;");
        }
    </script>
@endsection
