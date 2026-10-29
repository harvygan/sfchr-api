{{-- /resources/views/pages/transaction/payroll/payroll_sheet.blade.php --}}
@extends('layouts.app')

@section('title', 'Payroll Sheet')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/payroll/payroll_sheet.css') }}">
@endpush

@section('content')
<div class="page-section" id="payroll_sheet" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll Sheet</h5>
        <small class="text-muted">Payroll sheet for the selected period.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end payroll-sheet-toolbar">
        <button class="btn btn-warning btn-sm px-3" id="btnReleaseAllPayrollSheet" type="button">
          <i class="fas fa-paper-plane me-1"></i> Release All
        </button>

        <button class="btn btn-outline-danger btn-sm px-3" id="btnUnreleaseAllPayrollSheet" type="button">
          <i class="fas fa-rotate-left me-1"></i> Unrelease All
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
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-xl-2 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="psBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}" data-account-filter-enabled="{{ $branch->account_filter_enabled ? 1 : 0 }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-3 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="psDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6 d-none" id="psAccountFilter">
            <label class="form-label fw-semibold mb-1">Account</label>
            <select id="psAccountGroup" class="form-select">
              <option value="">Select All</option>
              @foreach(($accountGroups ?? []) as $accountGroup)
                <option value="{{ $accountGroup->code }}">{{ $accountGroup->code }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6">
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

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 ps-filter-col-year">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="psYear" class="form-select">
              @for($year = $yNow; $year >= $yNow - 15; $year--)
                <option value="{{ $year }}" @selected($year === $yNow)>{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select id="psCutoff" class="form-select">
                @foreach(($periods ?? []) as $periodId => $periodTitle)
                <option value="{{ $periodId }}">{{ $periodTitle }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6">
            <label class="form-label fw-semibold mb-1">Coverage Type</label>
            <select id="psCoverageType" class="form-select">
              <option value="cutoff">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 ps-coverage-range">
            <label class="form-label fw-semibold mb-1">Coverage From</label>
            <input type="date" id="psCoverageFrom" class="form-control">
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 ps-coverage-range">
            <label class="form-label fw-semibold mb-1">Coverage To</label>
            <input type="date" id="psCoverageTo" class="form-control">
          </div>

          <div class="col-xl-1 col-lg-2 col-md-4 col-sm-6 ps-filter-col-hold">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check payroll-sheet-filter-check">
              <input class="form-check-input" type="checkbox" id="psOnHold" value="1">
              <label class="form-check-label ms-2" for="psOnHold">Yes</label>
            </div>
          </div>
        </div>
      </div>

      <div class="payroll-sheet-status is-visible" id="payrollSheetStatus">Loading payroll sheet...</div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 payrollSheetTable" id="payrollSheetTable">
              <thead class="table-light text-uppercase small"></thead>
              <tbody></tbody>
              <tfoot></tfoot>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="payrollSheetTable"></div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        load: @json(route('transaction.payroll.payroll_sheet.load')),
        release: @json(route('transaction.payroll.payroll_sheet.release')),
        releaseAll: @json(route('transaction.payroll.payroll_sheet.release_all')),
        unreleaseAll: @json(route('transaction.payroll.payroll_sheet.unrelease_all')),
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
