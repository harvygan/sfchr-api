{{-- /resources/views/pages/transaction/payroll/salary.blade.php --}}
@extends('layouts.app')

@section('title', 'Generate Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="https://cdn.datatables.net/fixedcolumns/4.3.0/css/fixedColumns.dataTables.min.css">

<style>
  #paySalarySearch{
    width:280px;
  }

  .salary-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:nowrap;
    overflow-x:auto;
    padding-bottom:2px;
  }

  .salary-filter-item{
    flex:1 1 0;
    min-width:160px;
  }

  .salary-filter-item.w-branch,
  .salary-filter-item.w-dept{
    flex:1.2 1 0;
    min-width:220px;
  }

  .salary-filter-item.w-month{
    min-width:180px;
  }

  .salary-filter-item.w-year{
    flex:0 0 120px;
    min-width:120px;
  }

  .salary-filter-item.w-period{
    min-width:180px;
  }

  .salary-filter-item.w-hold{
    flex:0 0 120px;
    min-width:120px;
  }

  #salaryTable{
    width:100% !important;
    margin:0 !important;
  }

  #payrollsalary .dataTables_scrollFoot,
  #payrollsalary .dataTables_scrollFootInner{
    display:none !important;
    height:0 !important;
    overflow:hidden !important;
  }

  #payrollsalary .dataTables_scrollHead{
    position:sticky;
    top:0;
    z-index:60;
    background:#f8fafc;
  }

  #payrollsalary .dataTables_scrollBody{
    position:relative;
    z-index:1 !important;
  }

  #payrollsalary .dtfc-fixed-left,
  #payrollsalary .dtfc-fixed-right{
    z-index:30 !important;
    background:#fff !important;
  }

  #payrollsalary table.dataTable thead th{
    background:#f8fafc !important;
    white-space:nowrap;
    vertical-align:middle;
    font-size:.9rem;
    border:none !important;
    box-shadow:inset 0 -1px 0 #dbe3ee;
  }

  #payrollsalary table.dataTable tbody td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.9rem;
    border:none !important;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .col-no{
    min-width:70px;
    width:70px;
  }

  .col-name{
    min-width:260px;
    width:260px;
  }

  .col-salary{
    min-width:150px;
    width:150px;
  }

  .col-total{
    min-width:150px;
    width:150px;
  }

  .employee-pill{
    display:inline-flex;
    align-items:center;
    justify-content:flex-start;
    width:230px;
    max-width:230px;
    min-height:34px;
    padding:0 12px;
    border-radius:999px;
    font-size:.84rem;
    font-weight:700;
    background:#eff6ff;
    color:#1d4ed8;
    border:1px solid #bfdbfe;
    text-decoration:none;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    transition:all .15s ease;
  }

  .employee-pill:hover{
    background:#dbeafe;
    border-color:#93c5fd;
    color:#1e40af;
  }

  .value-pill{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:96px;
    padding:6px 10px;
    border-radius:999px;
    font-size:.78rem;
    font-weight:700;
    background:#eff6ff;
    color:#1d4ed8;
    border:1px solid #bfdbfe;
    text-decoration:none;
    cursor:pointer;
    transition:all .15s ease;
  }

  .value-pill:hover{
    background:#dbeafe;
    border-color:#93c5fd;
    color:#1e40af;
  }

  .value-zero{
    color:#94a3b8;
    font-weight:600;
  }

  .value-text{
    color:#111827;
    font-weight:600;
  }

  .salary-detail-table th,
  .salary-detail-table td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #generateSingleEmployeeName{
    line-height:1.15;
    color:#0f172a;
  }

  .payroll-page-filters .form-select,
  .payroll-page-filters .form-control{
    height:40px;
  }

  .table-scroll::-webkit-scrollbar{
    width:10px;
    height:10px;
  }

  .table-scroll::-webkit-scrollbar-thumb{
    background:#cbd5e1;
    border-radius:999px;
  }

  .table-scroll::-webkit-scrollbar-track{
    background:#f1f5f9;
  }

  @media (max-width: 991.98px){
    .col-name{
      min-width:220px;
      width:220px;
    }

    .employee-pill{
      width:200px;
      max-width:200px;
    }
  }
</style>
@endpush

@section('content')
@php
  $months = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
  $mNow = (int) date('n');
  $yNow = (int) date('Y');

  $canViewPayrollSalary = auth()->user()?->can('transaction payroll salary') ?? false;
  $canCreatePayrollSalary = auth()->user()?->can('transaction payroll salary generate') ?? false;
  $canDeletePayrollSalary = auth()->user()?->can('transaction payroll salary delete') ?? false;
  $canDownloadPayrollSalary = auth()->user()?->can('transaction payroll salary download') ?? false;
@endphp

<div id="payrollsalary" role="tabpanel" class="page-section">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Generate Salary</h5>
        <small class="text-muted">Payroll rows auto-load when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-warning" type="button" id="btnOpenSalaryGenerateModal">
          <i class="bi bi-lightning-charge"></i> Generate
        </button>

        <div class="btn-group">
          <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" id="btnSalaryDownload">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><button class="dropdown-item btn-salary-download" type="button" data-type="csv">CSV</button></li>
            <li><button class="dropdown-item btn-salary-download" type="button" data-type="xls">XLS</button></li>
            <li><button class="dropdown-item btn-salary-download" type="button" data-type="word">Word</button></li>
            <li><button class="dropdown-item btn-salary-download" type="button" data-type="pdf">PDF</button></li>
          </ul>
        </div>

        <button class="btn btn-success" type="button" id="btnSalaryPrint">
          <i class="bi bi-printer"></i> Print
        </button>

        <input
          type="text"
          id="paySalarySearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters payroll-page-filters">
        <div class="salary-filters-row">
          <div class="salary-filter-item w-branch">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="payBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="salary-filter-item w-dept">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="payDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="salary-filter-item w-month">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select id="payMonth" class="form-select">
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="salary-filter-item w-year">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="payYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="salary-filter-item w-period">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select id="payCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="salary-filter-item w-hold">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check d-flex align-items-center" style="height:40px;">
              <input class="form-check-input" type="checkbox" id="payOnHold" value="1">
              <label class="form-check-label ms-2" for="payOnHold">Yes</label>
            </div>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="salaryTable">
            <thead class="table-light text-uppercase small"></thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryGenerateModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0" id="salaryGenerateModalTitle">Generate Payroll</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <input type="hidden" id="genEmployeeId">

        <div id="generateSingleEmployeeWrap" class="text-center mb-3" style="display:none;">
          <div class="fs-2 fw-bold" id="generateSingleEmployeeName"></div>
        </div>

        <div class="row g-3 mb-3" id="generateScopeFilters">
          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="genPayBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="genPayDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Base Date From</label>
            <input type="date" id="baseDateFrom" class="form-control">
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Base Date To</label>
            <input type="date" id="baseDateTo" class="form-control">
          </div>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select id="genPayMonth" class="form-select">
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-2">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="genPayYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="genPayCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-md-3 d-grid">
            <button type="button" class="btn btn-primary" id="btnStorePayrollSalary">
              <i class="bi bi-lightning-charge"></i> Generate
            </button>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0" id="salaryDetailTitle">Salary Breakdown</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-3" id="salaryDetailEmployee">Employee</div>

        <div class="table-responsive">
          <table class="table table-bordered salary-detail-table mb-0">
            <thead class="table-light">
              <tr>
                <th style="width:70px;">No.</th>
                <th>Title</th>
                <th style="width:160px;" class="text-end">Amount</th>
              </tr>
            </thead>
            <tbody id="salaryDetailTbody">
              <tr>
                <td colspan="3" class="text-center text-muted">No detail available.</td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <th colspan="2" class="text-end">Total</th>
                <th class="text-end" id="salaryDetailTotal">0.00</th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.datatables.net/fixedcolumns/4.3.0/js/dataTables.fixedColumns.min.js"></script>
<script src="https://cdn.datatables.net/fixedheader/3.4.0/js/dataTables.fixedHeader.min.js"></script>

<script>
  window.pageConfig = {
    routes: {
      index: @json(route('transaction.payroll.salary.index')),
      load: @json(route('transaction.payroll.salary.load')),
      store: @json(route('transaction.payroll.salary.store')),
      delete: @json(route('transaction.payroll.salary.delete')),
      download: @json(route('transaction.payroll.salary.download', ['type' => '__TYPE__'])),
      print: @json(route('transaction.payroll.salary.print')),
      breakdown: @json(route('transaction.payroll.salary.breakdown')),
      detail: @json(route('transaction.payroll.salary.detail'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
      view: @json($canViewPayrollSalary),
      create: @json($canCreatePayrollSalary),
      edit: false,
      delete: @json($canDeletePayrollSalary),
      download: @json($canDownloadPayrollSalary)
    }
  };
</script>
<script src="{{ asset('public/js/transaction/payroll/salary.js') }}"></script>
@endpush