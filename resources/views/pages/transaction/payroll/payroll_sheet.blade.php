{{-- /resources/views/pages/transaction/payroll/payroll_sheet.blade.php --}}
@extends('layouts.app')

@section('title', 'Payroll Sheet')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #payrollSheetSearch{
    width:280px;
  }

  #payrollSheetTable{
    width:100% !important;
    margin:0 !important;
  }

  #payroll_sheet .dataTables_scrollFoot,
  #payroll_sheet .dataTables_scrollFootInner{
    display:none !important;
    height:0 !important;
    overflow:hidden !important;
  }

  #payroll_sheet .dataTables_scrollHead{
    position:sticky;
    top:0;
    z-index:60;
    background:#f8fafc;
  }

  #payroll_sheet .dataTables_scrollBody{
    position:relative;
    z-index:1 !important;
  }

  #payroll_sheet .dtfc-fixed-left,
  #payroll_sheet .dtfc-fixed-right{
    z-index:30 !important;
    background:#fff !important;
  }

  #payroll_sheet table.dataTable thead th{
    background:#f8fafc;
    white-space:nowrap;
    vertical-align:middle;
  }

  #payroll_sheet table.dataTable tbody td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #payroll_sheet tbody tr.total-row td{
    font-weight:700;
    background:#fff;
    border-top:2px solid rgba(15,23,42,.12);
  }

  .payroll-sheet-status{
    display:none;
    padding:10px 12px;
    font-size:.875rem;
    color:#64748b;
  }

  .payroll-sheet-status.is-visible{
    display:block;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .ps-col-no{
    min-width:60px;
    width:60px;
  }

  .ps-col-hold{
    min-width:70px;
    width:70px;
  }

  .ps-col-id{
    min-width:110px;
    width:110px;
  }

  .ps-col-acct{
    min-width:140px;
    width:140px;
  }

  .ps-col-name{
    min-width:220px;
    width:220px;
  }

  .ps-col-salary{
    min-width:125px;
    width:125px;
  }

  .ps-col-total{
    min-width:140px;
    width:140px;
  }

  @media (max-width:1200px){
    .ps-col-name{
      min-width:190px;
      width:190px;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="payroll_sheet" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll Sheet</h5>
        <small class="text-muted">Legacy-compatible payroll sheet from payrelease.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-warning btn-sm px-3" id="btnReleasePayrollSheet" type="button">
          <i class="fas fa-paper-plane me-1"></i> Release
        </button>

        <div class="btn-group" id="payrollSheetDownloadGroup">
          <button class="btn btn-primary btn-sm px-3 dropdown-toggle" data-bs-toggle="dropdown" type="button">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item payroll-sheet-download" href="#" data-type="csv">CSV</a></li>
            <li><a class="dropdown-item payroll-sheet-download" href="#" data-type="xls">XLS</a></li>
            <li><a class="dropdown-item payroll-sheet-download" href="#" data-type="word">Word</a></li>
            <li><a class="dropdown-item payroll-sheet-download" href="#" data-type="pdf">PDF</a></li>
          </ul>
        </div>

        <button class="btn btn-success btn-sm px-3" id="btnPrintPayrollSheet" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <input
          type="text"
          id="payrollSheetSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="psBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="psDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select id="psMonth" class="form-select">
              @php
                $months = [
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ];
                $mNow = (int) date('n');
                $yNow = (int) date('Y');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="psYear" class="form-select">
              @for($year = $yNow; $year >= $yNow - 15; $year--)
                <option value="{{ $year }}" @selected($year === $yNow)>{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select id="psCutoff" class="form-select">
              @foreach(($periods ?? []) as $periodId => $periodTitle)
                <option value="{{ $periodId }}">{{ $periodTitle }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check d-flex align-items-center" style="height:40px;">
              <input class="form-check-input" type="checkbox" id="psOnHold" value="1">
              <label class="form-check-label ms-2" for="psOnHold">Yes</label>
            </div>
          </div>
        </div>
      </div>

      <div class="payroll-sheet-status is-visible" id="payrollSheetStatus">Loading payroll sheet...</div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="payrollSheetTable">
            <thead class="table-light text-uppercase small"></thead>
            <tbody></tbody>
            <tfoot></tfoot>
          </table>
        </div>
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
        load: @json(route('transaction.payroll.payroll_sheet.load')),
        release: @json(route('transaction.payroll.payroll_sheet.release')),
        toggleHold: @json(route('transaction.payroll.payroll_sheet.toggle_hold')),
        print: @json(route('transaction.payroll.payroll_sheet.print')),
        download: @json(route('transaction.payroll.payroll_sheet.download', ['type' => '__TYPE__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view payroll sheet') ?? false),
        create: @json(auth()->user()?->can('release payroll sheet') ?? false),
        edit: @json(auth()->user()?->can('update payroll sheet hold') ?? false),
        delete: false,
        download: @json(auth()->user()?->can('download payroll sheet') ?? false)
    }
};
</script>
<script src="{{ asset('js/transaction/payroll/payroll_sheet.js') }}"></script>
@endpush