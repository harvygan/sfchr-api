@extends('layouts.app')

@section('title', 'Leave Credit Individual')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #leave_credit_individual .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }
  #lciSearch{ height:38px; }

  #leave_credit_individual .dataTables_wrapper,
  #leave_credit_individual .dataTables_scroll,
  #leave_credit_individual .dataTables_scrollBody{
    width:100% !important;
  }
  #leave_credit_individual .dataTables_scrollBody{
    overflow: visible !important;
  }

  #summaryTable, #sickTable, #vacationTable, #employeeTable{
    width:100% !important;
    margin:0 !important;
  }
  #summaryTable th, #summaryTable td,
  #sickTable th, #sickTable td,
  #vacationTable th, #vacationTable td,
  #employeeTable th, #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .lci-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .lci-emp-wrap{ max-width: 680px; }
  #employeeName{ height:38px; }

  .lci-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  @media (max-width: 992px){
    .lci-emp-wrap{ max-width: 100%; }
  }

  .lci-tabs .nav-link{ font-weight:600; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit_individual" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Individual</h5>
        <small class="text-muted">Pick employee then view leave credits by tab (Summary / SL / VL)</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lciSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="lci-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-8 col-md-12 lci-emp-wrap">
            <label class="form-label fw-semibold mb-1">Employee Name</label>
            <div class="input-group">
              <input type="hidden" id="employeeId" value="">
              <input type="text" class="form-control" id="employeeName"
                     placeholder="Select an employee..." readonly>

              <button type="button" class="btn btn-outline-primary lci-pick-btn"
                      id="btnPickEmployee" title="Search employee">
                <i class="bi bi-search"></i> Pick
              </button>
            </div>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear">
              @for($y = $currentYear; $y >= $currentYear - 10; $y--)
                <option value="{{ $y }}" {{ $y == $currentYear ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Pick employee
            </div>
          </div>

        </div>
      </div>

      <ul class="nav nav-tabs lci-tabs" id="lciTabs" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active" id="tab-summary" data-bs-toggle="tab" data-bs-target="#pane-summary" type="button" role="tab">
            Summary
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-sl" data-bs-toggle="tab" data-bs-target="#pane-sl" type="button" role="tab">
            Sick Leave
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-vl" data-bs-toggle="tab" data-bs-target="#pane-vl" type="button" role="tab">
            Vacation Leave
          </button>
        </li>
      </ul>

      <div class="tab-content pt-3" id="lciTabContent">

        <div class="tab-pane fade show active" id="pane-summary" role="tabpanel" aria-labelledby="tab-summary">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-hover align-middle mb-0 w-100" id="summaryTable">
                <thead class="table-light text-uppercase small">
                  <tr>
                    <th width="90">No.</th>
                    <th width="320">Name</th>
                    <th width="180" class="text-end" id="hdrPrevVl">Prev. Rem. VL</th>
                    <th width="180" class="text-end" id="hdrPrevSl">Prev. Rem. SL</th>
                    <th width="160" class="text-end">Monthly VL</th>
                    <th width="160" class="text-end">Monthly SL</th>
                    <th width="160" class="text-end">Annually</th>
                    <th width="160" class="text-end">Total</th>
                    <th width="160" class="text-end">Used VL</th>
                    <th width="160" class="text-end">Used SL</th>
                    <th width="160" class="text-end">Rem. Leave</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-sl" role="tabpanel" aria-labelledby="tab-sl">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-hover align-middle mb-0 w-100" id="sickTable">
                <thead class="table-light text-uppercase small">
                  <tr>
                    <th width="90">No.</th>
                    <th width="420">Name</th>
                    <th width="220" class="text-end">Sick Leave</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-vl" role="tabpanel" aria-labelledby="tab-vl">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-hover align-middle mb-0 w-100" id="vacationTable">
                <thead class="table-light text-uppercase small">
                  <tr>
                    <th width="90">No.</th>
                    <th width="420">Name</th>
                    <th width="220" class="text-end">Vacation Leave</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <h5 class="modal-title fw-bold">Employee List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">

        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-4">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All</option>
              @foreach($departments as $department)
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
          <div class="table-scroll">
            <table class="table table-hover align-middle w-100" id="employeeTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th width="80">No.</th>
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

      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const summaryUrl  = @json(route('report.LeaveCredit.individual.summary'));
  const sickUrl     = @json(route('report.LeaveCredit.individual.sick'));
  const vacationUrl = @json(route('report.LeaveCredit.individual.vacation'));
  const downloadUrl = @json(route('report.LeaveCredit.individual.download'));
  const employeeUrl = @json(route('report.employee.list'));

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const numFmt = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const summaryTable = $('#summaryTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    columnDefs: [
      { targets:[2,3,4,5,6,7,8,9,10], className:'text-end', render: d => numFmt(d) }
    ]
  });

  const sickTable = $('#sickTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    columnDefs: [
      { targets:[2], className:'text-end', render: d => numFmt(d) }
    ]
  });

  const vacationTable = $('#vacationTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    columnDefs: [
      { targets:[2], className:'text-end', render: d => numFmt(d) }
    ]
  });

  const employeeTable = $('#employeeTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    columnDefs: [
      { targets:-1, orderable:false, searchable:false, className:'text-center' }
    ]
  });

  const s2 = { width:'resolve', dropdownAutoWidth:false };
  if($.fn.select2){
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });

    $('#empFilterBranch').select2({
      ...s2,
      placeholder:'All',
      allowClear:true,
      dropdownParent: $('#employeeModal')
    });

    $('#empFilterDepartment').select2({
      ...s2,
      placeholder:'All',
      allowClear:true,
      dropdownParent: $('#employeeModal')
    });
  }

  const empModalEl = document.getElementById('employeeModal');
  const empModal = new bootstrap.Modal(empModalEl);

  function updateSummaryHeaders(){
    $('#hdrPrevVl').text('Prev. Rem. VL');
    $('#hdrPrevSl').text('Prev. Rem. SL');
  }
  updateSummaryHeaders();

  function getActiveTabKey(){
    const id = document.querySelector('#lciTabs .nav-link.active')?.id;
    if(id === 'tab-sl') return 'sl';
    if(id === 'tab-vl') return 'vl';
    return 'summary';
  }

  function getActiveTable(){
    const k = getActiveTabKey();
    if(k === 'sl') return sickTable;
    if(k === 'vl') return vacationTable;
    return summaryTable;
  }

  function loadActiveTab(){
    const k = getActiveTabKey();
    if(k === 'summary') return loadSummary();
    if(k === 'sl') return loadSick();
    return loadVacation();
  }

  $('#lciSearch').on('keyup', function(){
    getActiveTable().search(this.value).draw();
  });

  $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function(){
    if($('#employeeId').val()) {
      loadActiveTab();
    }
    getActiveTable().search($('#lciSearch').val()).draw();
  });

  $('#btnPrint').on('click', function(){
    window.print();
  });

  $('#btnDownload').on('click', function(){
    if(!$('#employeeId').val()){
      alert('Please select an employee first.');
      return;
    }

    const params = $.param({
      employee_id: $('#employeeId').val(),
      year: $('#filterYear').val(),
      tab: getActiveTabKey()
    });

    window.location = downloadUrl + '?' + params;
  });

  $('#filterYear').on('change', function(){
    updateSummaryHeaders();
    if($('#employeeId').val()) {
      loadActiveTab();
    }
  });

  $('#btnPickEmployee').on('click', function(){
    loadEmployees();
    empModal.show();
  });

  $('#btnEmpRefresh').on('click', function(){
    loadEmployees();
  });

  $('#empFilterBranch, #empFilterDepartment').on('change', function(){
    loadEmployees();
  });

  function loadSummary(){
    ajaxRequest({
      method:'GET',
      url: summaryUrl,
      data:{
        employee_id: $('#employeeId').val(),
        year: $('#filterYear').val()
      },
      successCallback: function(res){
        renderSummary((res && res.data) ? res.data : []);
      },
      errorCallback: function(){
        renderSummary([]);
      }
    });
  }

  function loadSick(){
    ajaxRequest({
      method:'GET',
      url: sickUrl,
      data:{
        employee_id: $('#employeeId').val(),
        year: $('#filterYear').val()
      },
      successCallback: function(res){
        renderSick((res && res.data) ? res.data : []);
      },
      errorCallback: function(){
        renderSick([]);
      }
    });
  }

  function loadVacation(){
    ajaxRequest({
      method:'GET',
      url: vacationUrl,
      data:{
        employee_id: $('#employeeId').val(),
        year: $('#filterYear').val()
      },
      successCallback: function(res){
        renderVacation((res && res.data) ? res.data : []);
      },
      errorCallback: function(){
        renderVacation([]);
      }
    });
  }

  function loadEmployees(){
    ajaxRequest({
      method:'GET',
      url: employeeUrl,
      data:{
        branch_id: $('#empFilterBranch').val(),
        department_id: $('#empFilterDepartment').val()
      },
      successCallback: function(res){
        renderEmployees((res && res.data) ? res.data : []);
      },
      errorCallback: function(){
        renderEmployees([]);
      }
    });
  }

  function renderSummary(rows){
    summaryTable.clear();
    rows.forEach((r,i)=>{
      summaryTable.row.add([
        i+1,
        r.employee_name ?? '',
        toNum(r.prev_rem_vl ?? 0),
        toNum(r.prev_rem_sl ?? 0),
        toNum(r.monthly_vl ?? 0),
        toNum(r.monthly_sl ?? 0),
        toNum(r.annually ?? 0),
        toNum(r.total ?? 0),
        toNum(r.used_vl ?? 0),
        toNum(r.used_sl ?? 0),
        toNum(r.rem_leave ?? 0),
      ]);
    });
    summaryTable.draw();
  }

  function renderSick(rows){
    sickTable.clear();
    rows.forEach((r,i)=>{
      sickTable.row.add([
        i+1,
        r.employee_name ?? '',
        toNum(r.sick_leave ?? 0),
      ]);
    });
    sickTable.draw();
  }

  function renderVacation(rows){
    vacationTable.clear();
    rows.forEach((r,i)=>{
      vacationTable.row.add([
        i+1,
        r.employee_name ?? '',
        toNum(r.vacation_leave ?? 0),
      ]);
    });
    vacationTable.draw();
  }

  function renderEmployees(rows){
    employeeTable.clear();

    rows.forEach((r,i)=>{
      const id = r.id ?? r.employee_id ?? '';
      const name = r.employee_name ?? r.name ?? '';

      employeeTable.row.add([
        i+1,
        r.code ?? r.emp_code ?? r.employee_code ?? r.id_number ?? '',
        name,
        r.designation ?? r.position ?? '',
        r.department ?? r.department_name ?? '',
        r.branch ?? r.branch_name ?? '',
        `<button
  type="button"
  class="btn btn-sm btn-outline-primary fw-semibold"
  data-pick-emp="1"
  data-id="${id}"
  data-name="${escapeHtml(name)}"
>
  Select
</button>`
      ]);
    });

    employeeTable.draw(false);
    employeeTable.columns.adjust().draw(false);
  }

  $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function(e){
    e.preventDefault();

    const id = $(this).attr('data-id');
    const name = $(this).attr('data-name');

    $('#employeeId').val(id);
    $('#employeeName').val($('<div>').html(name).text());

    empModal.hide();
    loadActiveTab();
    getActiveTable().search($('#lciSearch').val()).draw();
  });

  $(empModalEl).on('shown.bs.modal', function () {
    employeeTable.columns.adjust().draw(false);
  });

});
</script>
@endpush