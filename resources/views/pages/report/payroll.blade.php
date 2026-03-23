@extends('layouts.app')

@section('title', 'Payroll')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="https://cdn.datatables.net/fixedcolumns/4.3.0/css/fixedColumns.dataTables.min.css">

<style>
  #payrollSearch{
    width:280px;
  }

  .ps-action-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
  }

  #payroll .dataTables_scrollFoot,
  #payroll .dataTables_scrollFootInner{
    display:none !important;
    height:0 !important;
    overflow:hidden !important;
  }

  #payroll .dataTables_scrollHead{
    position:sticky;
    top:0;
    z-index:60;
    background:#f8fafc;
  }

  #payroll .dataTables_scrollBody{
    position:relative;
    z-index:1 !important;
  }

  #payroll .dtfc-fixed-left,
  #payroll .dtfc-fixed-right{
    z-index:30 !important;
    background:#fff;
  }

  #payroll table.dataTable thead th{
    background:#f8fafc;
    white-space:nowrap;
    vertical-align:middle;
  }

  #payroll table.dataTable tbody td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #payroll tbody tr.total-row td{
    font-weight:700;
    background:#fff;
    border-top:2px solid rgba(15,23,42,.12);
  }

  .expense-summary{
    margin-top:16px;
    border-top:1px solid rgba(15,23,42,.10);
    padding-top:12px;
  }

  .expense-row{
    display:flex;
    justify-content:space-between;
    gap:16px;
    padding:6px 0;
    font-weight:600;
  }

  .expense-row .amount{
    min-width:180px;
    text-align:right;
    font-variant-numeric:tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="payroll" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll</h5>
        <small class="text-muted">Period-based • Released payroll • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="payrollSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrintPage" type="button">
          <i class="bi bi-printer"></i> Print All
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth">
                @foreach([
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ] as $val => $label)
                  <option value="{{ $val }}" @selected($val === (int) now()->format('n'))>{{ $label }}</option>
                @endforeach
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}" @selected($year === $currentYear)>{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Period</label>
            <select class="form-select" id="filterPeriod"></select>
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="filterOnHold">
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="payrollTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="120">ID</th>
                <th width="180">Acct #</th>
                <th width="320">Name</th>
                <th width="160" class="text-end">Salary</th>
                <th width="160" class="text-end">Total Deduction</th>
                <th width="150" class="text-end">Total</th>
              </tr>
            </thead>
            <tbody></tbody>
            <tfoot></tfoot>
          </table>
        </div>
      </div>

      <div class="expense-summary" id="expenseSummary" style="display:none;"></div>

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
            periods: @json(route('report.payroll.periods')),
            list: @json(route('report.payroll.list')),
            download: @json(route('report.payroll.download'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report payroll view') ?? false),
            download: @json(auth()->user()?->can('report download payroll view') ?? false)
        }
    };
</script>
<script src="{{ asset('js/report/payroll.js') }}"></script>
@endpush