@extends('layouts.app')

@section('title', 'DTR Monthly Schedule')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #dtrSearch{
    width:260px;
  }

  #dtrmonthly .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #dtrmonthly .dataTables_wrapper,
  #dtrmonthly .dataTables_scroll,
  #dtrmonthly .dataTables_scrollBody{
    width:100% !important;
  }

  #dtrmonthly .dataTables_scrollBody{
    overflow:visible !important;
  }

  #dtrTable,
  #empPickTable{
    width:100% !important;
    margin:0 !important;
  }

  #dtrTable th,
  #dtrTable td,
  #empPickTable th,
  #empPickTable td{
    vertical-align:middle;
  }

  #dtrTable thead th,
  #empPickTable thead th{
    white-space:nowrap;
  }

  #dtrTable tbody td,
  #empPickTable tbody td{
    white-space:nowrap;
  }

  #dtrTable tbody td:nth-child(2),
  #empPickTable tbody td:nth-child(3),
  #empPickTable tbody td:nth-child(4),
  #empPickTable tbody td:nth-child(5),
  #empPickTable tbody td:nth-child(6){
    white-space:normal;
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
  #employeeListModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #scheduleModal .modal-header,
  #employeeListModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9eef5;
  }

  #scheduleModal .modal-footer,
  #employeeListModal .modal-footer{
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
    min-width:150px;
  }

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

  .pick-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    border-radius:10px;
    font-weight:600;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="dtrmonthly" role="tabpanel">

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

        @can('transched dtrmonthsched add')
        <button class="btn btn-primary btn-sm px-3 fw-semibold" type="button" onclick="openAddNewEmployee()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
        @endcan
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
              @for($y = $curY - 10; $y <= $curY; $y++)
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

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="dtrTable">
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
            @can('transched dtrmonthsched upd')
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="fillWeekdaysDefault()">
              <i class="bi bi-magic"></i> Auto Fill Weekdays
            </button>
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="clearAllTimes()">
              <i class="bi bi-eraser"></i> Clear
            </button>
            @endcan
          </div>
        </div>

        <div class="modal-note mb-3">
          Update the daily AM and PM schedule below, then save the schedule for the selected month.
        </div>

        <div class="table-responsive">
          <table class="table table-bordered sched-table mb-0">
            <thead>
              <tr>
                <th rowspan="2" style="min-width:180px;">Day</th>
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

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        @can('transched dtrmonthsched upd')
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-save"></i> Save Schedule
        </button>
        @endcan
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="employeeListModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Employee List</h5>
          <small class="text-muted">Select an employee to add into the selected monthly period.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4">

        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-4">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All</option>
              @foreach(($branches ?? collect()) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All</option>
              @foreach(($departments ?? collect()) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 d-flex justify-content-lg-end">
            <button class="btn btn-outline-secondary" id="btnEmpRefresh" type="button">
              <i class="bi bi-arrow-clockwise"></i> Refresh
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="empPickTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="180">Designation</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>

      </div>

      <div class="modal-footer px-4 py-3">
        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">
          Close
        </button>
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const dtrTable = $('#dtrTable').DataTable({
    deferRender:true,
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    pageLength:10,
    language:{
      emptyTable:"No employees found for the selected monthly period."
    },
    columnDefs:[
      { targets:[2], orderable:false, searchable:false, className:'text-center' }
    ]
  });

  const empPickTable = $('#empPickTable').DataTable({
    deferRender:true,
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    pageLength:10,
    language:{
      emptyTable:"No available employees for the selected monthly period."
    },
    columnDefs:[
      { targets:[6], orderable:false, searchable:false, className:'text-center' }
    ]
  });

  $('#dtrSearch').on('keyup', function () {
    dtrTable.search(this.value).draw();
  });

  $('#periodMonth, #periodYear').on('change', function () {
    loadDtrMonthly();
  });

  $('#btnEmpRefresh').on('click', function () {
    loadEmployeeOptions();
  });

  $('#empFilterBranch, #empFilterDepartment').on('change', function () {
    loadEmployeeOptions();
  });

  $('#scheduleForm').on('submit', function (e) {
    e.preventDefault();

    ajaxRequest({
      method:'POST',
      url:"{{ route('transaction.schedule.dtr_monthly_schedule.schedule.save') }}",
      data:collectSchedulePayload(),
      successCallback:function (res) {
        if (res.status) {
          Swal.fire({
            icon:'success',
            title:'Saved!',
            timer:1200,
            showConfirmButton:false
          });
          $('#scheduleModal').modal('hide');
        } else {
          Swal.fire('Error', res.message || 'Save failed.', 'error');
        }
      },
      errorCallback:function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Save failed.', 'error');
      }
    });
  });

  $('#employeeListModal').on('shown.bs.modal', function(){
    empPickTable.columns.adjust().draw(false);
  });

  $('#scheduleModal').on('shown.bs.modal', function(){
    const modalTable = document.querySelector('#scheduleModal .sched-table');
    if (modalTable) {
      modalTable.style.width = '100%';
    }
  });

  $('#empPickTable tbody').on('click', 'button[data-pick-emp="1"]', function (e) {
    e.preventDefault();

    const empId = $(this).attr('data-id');
    addEmployeeToMonthly(empId);
  });

  if ($.fn.select2) {
    $('#periodMonth').select2({
      width:'resolve',
      dropdownAutoWidth:false,
      minimumResultsForSearch: Infinity
    });

    $('#periodYear').select2({
      width:'resolve',
      dropdownAutoWidth:false,
      minimumResultsForSearch: Infinity
    });

    $('#empFilterBranch').select2({
      width:'100%',
      placeholder:'All',
      allowClear:true,
      dropdownParent: $('#employeeListModal')
    });

    $('#empFilterDepartment').select2({
      width:'100%',
      placeholder:'All',
      allowClear:true,
      dropdownParent: $('#employeeListModal')
    });
  }

  loadDtrMonthly();

  function getPeriod() {
    return {
      month: $('#periodMonth').val(),
      year: $('#periodYear').val()
    };
  }

  function loadDtrMonthly() {
    const p = getPeriod();

    ajaxRequest({
      method:'GET',
      url:"{{ route('transaction.schedule.dtr_monthly_schedule.load') }}",
      data:{ month:p.month, year:p.year },
      successCallback:function (res) {
        const list = Array.isArray(res.data) ? res.data : (res.data?.list || []);
        renderMonthlyRows(list);
      },
      errorCallback:function () {
        renderMonthlyRows([]);
        Swal.fire('Error', 'Unable to load employees.', 'error');
      }
    });
  }

  function renderMonthlyRows(list) {
    const rows = list.map((r, idx) => {
      const name = r.name ?? '';
      const scheduleId = r.id ?? '';

     const actions = `
  <div class="d-flex justify-content-center gap-2">

    <button type="button"
  class="btn btn-sm btn-outline-success action-btn shadow-sm"
  data-bs-toggle="tooltip"
  title="Edit Schedule"
  onclick="openScheduleModal('${scheduleId}', '${escapeJs(name)}')">
  <i class="bi bi-clock"></i>
</button>

    @can('transched dtrmonthsched del')
    <button type="button" class="btn btn-sm btn-outline-danger action-btn"
            title="Delete"
            onclick="deleteMonthlyEmployee('${scheduleId}', '${escapeJs(name)}')">
      <i class="fas fa-trash"></i>
    </button>
    @else
    <div class="text-muted small align-self-center">No Access</div>
    @endcan

  </div>
`;

      return [
        idx + 1,
        escapeHtml(name),
        actions
      ];
    });

    dtrTable.clear().rows.add(rows).draw(false);
    dtrTable.columns.adjust().draw(false);
  }

  window.openAddNewEmployee = function () {
    $('#employeeListModal').modal('show');
    loadEmployeeOptions();
  };

  function loadEmployeeOptions() {
    const p = getPeriod();

    ajaxRequest({
      method:'GET',
      url:"{{ route('transaction.schedule.dtr_monthly_schedule.employee-options') }}",
      data:{
        month:p.month,
        year:p.year,
        branch_id: $('#empFilterBranch').val(),
        department_id: $('#empFilterDepartment').val()
      },
      successCallback:function (res) {
        const opts = Array.isArray(res.data?.employees) ? res.data.employees : [];
        renderEmployeeOptions(opts);
      },
      errorCallback:function (xhr) {
        renderEmployeeOptions([]);
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load employee list.', 'error');
      }
    });
  }

  function renderEmployeeOptions(opts) {
    const rows = opts.map((e, idx) => {
      const id = e.id ?? '';
      const code = e.code ?? '';
      const name = e.name ?? '';
      const desig = e.position ?? '';
      const dept = e.department ?? '';
      const branch = e.branch_detail ?? '';

      return [
        idx + 1,
        escapeHtml(code),
        escapeHtml(name),
        escapeHtml(desig),
        escapeHtml(dept),
        escapeHtml(branch),
        `<button
          type="button"
          class="btn btn-sm btn-outline-primary fw-semibold"
          data-pick-emp="1"
          data-id="${id}"
          data-name="${escapeHtml(name)}"
        >
          Select
        </button>`
      ];
    });

    empPickTable.clear().rows.add(rows).draw(false);
    empPickTable.columns.adjust().draw(false);
  }

  window.addEmployeeToMonthly = function (empId) {
    const p = getPeriod();

    ajaxRequest({
      method:'POST',
      url:"{{ route('transaction.schedule.dtr_monthly_schedule.add-employee') }}",
      data:{
        _token:"{{ csrf_token() }}",
        emp_id:empId,
        month:p.month,
        year:p.year
      },
      successCallback:function (res) {
        if (res.status) {
          Swal.fire({
            icon:'success',
            title:'Added!',
            timer:1000,
            showConfirmButton:false
          });
          $('#employeeListModal').modal('hide');
          loadDtrMonthly();
        } else {
          Swal.fire('Error', res.message || 'Failed to add employee.', 'error');
        }
      },
      errorCallback:function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to add employee.', 'error');
      }
    });
  };

  window.openScheduleModal = function (scheduleId, empName) {
    const p = getPeriod();

    $('#sched_emp_id').val(scheduleId);
    $('#sched_month').val(p.month);
    $('#sched_year').val(p.year);

    $('#sched_subtitle').text(empName);
    $('#sched_period_label').text($('#periodMonth option:selected').text() + ' ' + p.year);

    buildScheduleRows(p.month, p.year);
    clearAllTimes();

    $('#scheduleModal').modal('show');

    ajaxRequest({
      method:'GET',
      url:"{{ route('transaction.schedule.dtr_monthly_schedule.schedule.load') }}",
      data:{
        emp_id:scheduleId,
        month:p.month,
        year:p.year
      },
      successCallback:function (res) {
        if (res.status && res.data?.schedule) {
          const sched = res.data.schedule;

          Object.entries(sched).forEach(([date, t]) => {
            const row = document.querySelector(`#schedBody tr[data-date="${date}"]`);
            if (!row) return;

            const dateObj = new Date(date + 'T00:00:00');
            const dow = dateObj.toLocaleDateString('en-US', { weekday: 'short' });
            const label = `${date} (${dow})`;

            const inputHtml = (key, value) => `
              <div class="time-wrap">
                <input type="time"
                       class="form-control form-control-sm"
                       data-key="${key}"
                       value="${normalizeTime(value)}"
                       @cannot('transched dtrmonthsched upd') readonly @endcannot>
              </div>
            `;

            row.innerHTML = `
              <td class="fw-semibold">${label}</td>
              <td class="text-center time-cell">${inputHtml('am_in', t.amintime)}</td>
              <td class="text-center time-cell">${inputHtml('am_out', t.amouttime)}</td>
              <td class="text-center time-cell">${inputHtml('pm_in', t.pmintime)}</td>
              <td class="text-center time-cell">${inputHtml('pm_out', t.pmouttime)}</td>
            `;
          });
        }
      },
      errorCallback:function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load schedule.', 'error');
      }
    });
  };

  window.deleteMonthlyEmployee = function (scheduleId, empName) {
    Swal.fire({
      icon:'warning',
      title:'Delete ' + empName + '?',
      text:'This will remove the employee from the monthly list for this period.',
      showCancelButton:true,
      confirmButtonText:'Yes, delete',
      cancelButtonText:'Cancel'
    }).then(function (r) {
      if (!r.isConfirmed) return;

      const p = getPeriod();

      ajaxRequest({
        method:'DELETE',
        url:`{{ route('transaction.schedule.dtr_monthly_schedule.delete', ':id') }}`.replace(':id', scheduleId),
        data:{
          _token:'{{ csrf_token() }}',
          month:p.month,
          year:p.year
        },
        successCallback:function (res) {
          if (res.status) {
            Swal.fire({
              icon:'success',
              title:'Deleted!',
              timer:1000,
              showConfirmButton:false
            });
            loadDtrMonthly();
          } else {
            Swal.fire('Error', res.message || 'Delete failed.', 'error');
          }
        },
        errorCallback:function (xhr) {
          Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
        }
      });
    });
  };

  function pad2(n) {
    return String(n).padStart(2, '0');
  }

  function isoDate(y, m, d) {
    return y + '-' + pad2(m) + '-' + pad2(d);
  }

  function buildScheduleRows(month, year) {
    const m = parseInt(month, 10);
    const y = parseInt(year, 10);
    const daysInMonth = new Date(y, m, 0).getDate();

    const tbody = document.getElementById('schedBody');
    tbody.innerHTML = '';

    for (let d = 1; d <= daysInMonth; d++) {
      const iso = isoDate(y, m, d);
      const dateObj = new Date(y, m - 1, d);
      const dow = dateObj.toLocaleDateString('en-US', { weekday: 'short' });
      const label = iso + ' (' + dow + ')';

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

  function timeCellHtml(key) {
    return `
      <td class="text-center time-cell">
        <div class="time-wrap">
          <input type="time"
                 class="form-control form-control-sm"
                 data-key="${key}"
                 @cannot('transched dtrmonthsched upd') readonly @endcannot>
        </div>
      </td>
    `;
  }

  function collectSchedulePayload() {
    const emp_id = $('#sched_emp_id').val();
    const month = $('#sched_month').val();
    const year = $('#sched_year').val();

    const data = [];
    document.querySelectorAll('#schedBody tr').forEach(function (tr) {
      const date = tr.getAttribute('data-date');
      const get = function (k) {
        const el = tr.querySelector(`input[data-key="${k}"]`);
        return el ? normalizeTime(el.value || '') : '';
      };

      data.push({
        date: date,
        am_in: get('am_in'),
        am_out: get('am_out'),
        pm_in: get('pm_in'),
        pm_out: get('pm_out')
      });
    });

    return {
      _token:'{{ csrf_token() }}',
      emp_id:emp_id,
      month:month,
      year:year,
      rows:JSON.stringify(data)
    };
  }

  window.fillWeekdaysDefault = function () {
    document.querySelectorAll('#schedBody tr').forEach(function (tr) {
      const date = tr.getAttribute('data-date');
      const d = new Date(date + 'T00:00:00');
      const dow = d.getDay();

      if (dow === 0 || dow === 6) return;

      const amIn = tr.querySelector('input[data-key="am_in"]');
      const amOut = tr.querySelector('input[data-key="am_out"]');
      const pmIn = tr.querySelector('input[data-key="pm_in"]');
      const pmOut = tr.querySelector('input[data-key="pm_out"]');

      if (amIn) amIn.value = '08:05';
      if (amOut) amOut.value = '12:00';
      if (pmIn) pmIn.value = '13:00';
      if (pmOut) pmOut.value = '17:00';
    });
  };

  window.clearAllTimes = function () {
    document.querySelectorAll('#schedBody input[type="time"]').forEach(function (i) {
      i.value = '';
    });
  };

  function normalizeTime(value) {
    const v = String(value || '').trim();
    if (!v) return '';
    return v.length >= 5 ? v.substring(0, 5) : v;
  }

  function escapeHtml(str) {
    return String(str == null ? '' : str)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function escapeJs(str) {
    return String(str == null ? '' : str)
      .replaceAll('\\', '\\\\')
      .replaceAll("'", "\\'")
      .replaceAll('"', '\\"')
      .replaceAll('\n', '\\n')
      .replaceAll('\r', '\\r');
  }

});
</script>
@endpush