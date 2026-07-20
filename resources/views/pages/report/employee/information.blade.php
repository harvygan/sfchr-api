@extends('layouts.app')

@section('title', 'Employee Information')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #empHeaderSearch{
    width:280px;
    max-width:100%;
  }

  #employee_information{
    --sticky-no-width:72px;
    --sticky-name-width:260px;
    --sticky-name-left:72px;
  }

  #employee_information .tab-content{
    flex:1 1 auto;
    min-height:0;
    display:flex;
    flex-direction:column;
    overflow:hidden;
  }

  /* =========================================
     TABLE SHELL
  ========================================= */
  #employee_information .table-shell{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    min-width:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
  }

  #employee_information .table-responsive{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    min-width:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
    border-radius:10px 10px 0 0;
  }

  #employee_information .table-scroll{
    position:relative;
    flex:1 1 auto;
    min-height:0;
    max-height:70vh;
    overflow:auto;
    border-radius:10px 10px 0 0;
    background:#fff;
    scrollbar-gutter:stable;
    -webkit-overflow-scrolling:touch;
    isolation:isolate;
  }

  #employee_information .dataTables_wrapper{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  #employee_information .dt-scroll{
    display:block;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  /* =========================================
     EXTERNAL FOOTER HOST
  ========================================= */
  #employee_information .dt-bottom-host{
    flex:0 0 auto;
    width:100%;
    min-width:0;
    max-width:100%;
    background:#fff;
    border-top:1px solid rgba(15,23,42,.08);
    border-radius:0 0 10px 10px;
    overflow:hidden;
  }

  #employee_information .dt-bottom-host:empty{
    display:none;
  }

  #employee_information .dt-bottom{
    display:grid;
    grid-template-columns:max-content 1fr max-content;
    align-items:center;
    column-gap:16px;
    row-gap:8px;
    width:100%;
    min-width:0;
    max-width:100%;
    box-sizing:border-box;
    background:#fff;
    padding:8px 10px;
  }

  #employee_information .dt-footer__length,
  #employee_information .dt-footer__info,
  #employee_information .dt-footer__paginate{
    min-width:0;
  }

  #employee_information .dt-footer__length{
    justify-self:start;
  }

  #employee_information .dt-footer__label{
    display:inline-flex;
    align-items:center;
    gap:8px;
    margin:0;
    color:#374151;
    font-size:13px;
    font-weight:500;
    white-space:nowrap;
  }

  #employee_information .dt-footer__select{
    width:70px;
    min-width:70px;
    height:38px;
    padding:0 30px 0 12px;
    border:1px solid rgba(15,23,42,.14);
    border-radius:8px;
    background-color:#fff;
    box-shadow:none !important;
    font-size:14px;
    font-weight:500;
    line-height:38px;
  }

  #employee_information .dt-footer__select:focus{
    border-color:rgba(43,87,154,.35);
    box-shadow:0 0 0 .15rem rgba(43,87,154,.10) !important;
  }

  #employee_information .dt-footer__info{
    text-align:center;
    color:#374151;
    font-size:14px;
    font-weight:500;
    white-space:nowrap;
  }

  #employee_information .dt-footer__paginate{
    justify-self:end;
    display:flex;
    align-items:center;
    gap:4px;
    white-space:nowrap;
  }

  #employee_information .dt-page-btn{
    border:1px solid transparent;
    background:#fff;
    color:#475569;
    border-radius:8px;
    min-width:34px;
    height:38px;
    padding:0 10px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    font-size:14px;
    font-weight:500;
    line-height:1;
    cursor:pointer;
    transition:background .15s ease,border-color .15s ease,color .15s ease,box-shadow .15s ease;
  }

  #employee_information .dt-page-btn:hover:not(.is-disabled):not(.is-active){
    background:#f8fafc;
    border-color:rgba(15,23,42,.10);
    color:#111827;
  }

  #employee_information .dt-page-btn.is-active{
    background:#fff;
    border-color:rgba(15,23,42,.14);
    color:#111827;
    box-shadow:0 1px 2px rgba(15,23,42,.06);
  }

  #employee_information .dt-page-btn.is-disabled{
    opacity:.45;
    cursor:not-allowed;
  }

  /* =========================================
     TABLE
  ========================================= */
  #employeeInfoTable{
    table-layout:fixed;
    border-collapse:separate;
    border-spacing:0;
    width:max-content !important;
    min-width:100% !important;
    margin:0 !important;
  }

  #employeeInfoTable thead th,
  #employeeInfoTable tbody td{
    box-sizing:border-box;
  }

  #employeeInfoTable thead th{
    position:sticky;
    top:0;
    z-index:20;
    background:#f8fafc;
    background-clip:padding-box;
    vertical-align:middle;
    font-size:12px;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.02em;
    white-space:nowrap;
    box-shadow:inset 0 -1px 0 rgba(15,23,42,.08);
  }

  #employeeInfoTable tbody td{
    vertical-align:middle;
    white-space:nowrap;
    font-size:13px;
    background-clip:padding-box;
  }

  #employeeInfoTable tbody tr:nth-child(even) td{
    background:#fcfcfd;
  }

  #employeeInfoTable tbody tr:hover td{
    background:#f8fafc;
  }

  /* =========================================
     LOCK WIDTHS FOR STICKY COLUMNS
  ========================================= */
  #employeeInfoTable thead th:nth-child(1),
  #employeeInfoTable tbody td:nth-child(1){
    width:var(--sticky-no-width) !important;
    min-width:var(--sticky-no-width) !important;
    max-width:var(--sticky-no-width) !important;
    text-align:center;
  }

  #employeeInfoTable thead th:nth-child(2),
  #employeeInfoTable tbody td:nth-child(2){
    width:var(--sticky-name-width) !important;
    min-width:var(--sticky-name-width) !important;
    max-width:var(--sticky-name-width) !important;
    overflow:hidden;
    text-overflow:ellipsis;
  }

  /* =========================================
     STICKY COLUMNS: NO. + NAME
  ========================================= */
  #employeeInfoTable thead th:nth-child(1),
  #employeeInfoTable tbody td:nth-child(1){
    position:sticky;
    left:0;
  }

  #employeeInfoTable thead th:nth-child(2),
  #employeeInfoTable tbody td:nth-child(2){
    position:sticky;
    left:var(--sticky-name-left);
  }

  #employeeInfoTable thead th:nth-child(1){
    z-index:31;
    background:#f8fafc;
  }

  #employeeInfoTable thead th:nth-child(2){
    z-index:32;
    background:#f8fafc;
    box-shadow:
      inset 0 -1px 0 rgba(15,23,42,.08),
      2px 0 0 rgba(15,23,42,.08);
  }

  #employeeInfoTable tbody td:nth-child(1){
    z-index:11;
    background:#fff;
  }

  #employeeInfoTable tbody td:nth-child(2){
    z-index:12;
    background:#fff;
    box-shadow:2px 0 0 rgba(15,23,42,.08);
  }

  #employeeInfoTable tbody tr:nth-child(even) td:nth-child(1),
  #employeeInfoTable tbody tr:nth-child(even) td:nth-child(2){
    background:#fcfcfd;
  }

  #employeeInfoTable tbody tr:hover td:nth-child(1),
  #employeeInfoTable tbody tr:hover td:nth-child(2){
    background:#f8fafc;
  }

  @media (max-width: 991.98px){
    #employee_information .card-header{
      align-items:stretch !important;
    }

    #empHeaderSearch{
      width:100%;
    }
  }

  @media (max-width: 767.98px){
    #employee_information .dt-bottom{
      grid-template-columns:1fr;
      gap:.65rem;
    }

    #employee_information .dt-footer__length,
    #employee_information .dt-footer__info,
    #employee_information .dt-footer__paginate{
      justify-self:stretch;
    }

    #employee_information .dt-footer__info{
      text-align:left;
      white-space:normal;
    }

    #employee_information .dt-footer__paginate{
      justify-self:start;
      flex-wrap:wrap;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employee_information" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Information</h5>
        <small class="text-muted">Filter employees by status, type, branch, department, or name.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="empHeaderSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Status</label>
            <select class="form-select" id="filterStatus">
              <option value="">All</option>
              <option value="1" selected>Active</option>
              <option value="2">Inactive</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Type</label>
            <select class="form-select" id="filterType">
              <option value="">All</option>
              @foreach($emremarks as $emremark)
                <option value="{{ $emremark->id }}">{{ $emremark->title }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-3">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-3">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Employee Type</label>
            <select class="form-select" id="filterEmployeeType">
              <option value="">All Employee Types</option>
              <option value="regular">Regular</option>
              <option value="non_regularized">Non-Regularized</option>
              <option value="outsourced">Outsourced</option>
              <option value="key_personnel">Key Personnel</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Work Category</label>
            <select class="form-select" id="filterWorkCategory">
              <option value="">All Work Categories</option>
              <option value="office">Office</option>
              <option value="non_office">Non-Office</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0" id="employeeInfoTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th width="72">No.</th>
                  <th width="260">Name</th>
                  <th width="120">Em ID</th>
                  <th width="260">Present Address</th>
                  <th width="180">Current Position</th>
                  <th width="140">Contact #</th>
                  <th width="130">Date Hired</th>
                  <th width="160">Date of Permanency</th>
                  <th width="130">Date of Birth</th>
                  <th width="90" class="text-end">Age</th>
                  <th width="120">Gender</th>
                  <th width="140">Civil Status</th>
                  <th width="220">Department/Branch</th>
                  <th width="150">Employee Type</th>
                  <th width="140">Work Category</th>
                  <th width="160">Holiday Pay Eligible</th>
                  <th width="120" class="text-end">Salary Grade</th>
                  <th width="120" class="text-end">Benefits</th>
                  <th width="120" class="text-end">Total</th>
                  <th width="130">Effective Date</th>
                  <th width="140">SSS</th>
                  <th width="140">PhilHealth</th>
                  <th width="180">Pag-Ibig Tracking No.</th>
                  <th width="160">Pag-Ibig MID No.</th>
                  <th width="140">BIR</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="employeeInfoTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
  window.pageConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.employee.information.list')),
      download: @json(route('report.employee.information.download'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report employee information') ?? false),
      download: @json(auth()->user()?->can('report download employee information') ?? false),
      print: @json(auth()->user()?->can('report download employee information') ?? false)
    }
  };
</script>
<script src="{{ asset('js/report/employee/information.js') }}"></script>

<script>
  (function($){
    function syncEmployeeStickyOffsets() {
      const wrapper = document.getElementById('employee_information');
      const table = document.getElementById('employeeInfoTable');
      if (!wrapper || !table) return;

      const noHeader = table.querySelector('thead th:nth-child(1)');
      const nameHeader = table.querySelector('thead th:nth-child(2)');
      if (!noHeader || !nameHeader) return;

      const noWidth = Math.ceil(noHeader.getBoundingClientRect().width);
      const nameWidth = Math.ceil(nameHeader.getBoundingClientRect().width);

      wrapper.style.setProperty('--sticky-no-width', noWidth + 'px');
      wrapper.style.setProperty('--sticky-name-width', nameWidth + 'px');
      wrapper.style.setProperty('--sticky-name-left', noWidth + 'px');
    }

    function bindStickyObservers() {
      const table = document.getElementById('employeeInfoTable');
      if (!table) return;

      const noHeader = table.querySelector('thead th:nth-child(1)');
      const nameHeader = table.querySelector('thead th:nth-child(2)');

      if (window.ResizeObserver) {
        const observer = new ResizeObserver(function() {
          syncEmployeeStickyOffsets();
        });

        if (noHeader) observer.observe(noHeader);
        if (nameHeader) observer.observe(nameHeader);
        observer.observe(table);
      }
    }

    $(function(){
      syncEmployeeStickyOffsets();
      bindStickyObservers();

      requestAnimationFrame(syncEmployeeStickyOffsets);
      setTimeout(syncEmployeeStickyOffsets, 100);
      setTimeout(syncEmployeeStickyOffsets, 300);
      setTimeout(syncEmployeeStickyOffsets, 700);
    });

    $(document).on('draw.dt column-sizing.dt init.dt responsive-resize.dt', '#employeeInfoTable', function(){
      requestAnimationFrame(syncEmployeeStickyOffsets);
      setTimeout(syncEmployeeStickyOffsets, 0);
    });

    $(window).on('resize', function(){
      requestAnimationFrame(syncEmployeeStickyOffsets);
    });
  })(jQuery);
</script>
@endpush
