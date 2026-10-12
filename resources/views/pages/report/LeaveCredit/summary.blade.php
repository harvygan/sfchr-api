@extends('layouts.app')
@section('title', 'Leave Credit Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}?v={{ filemtime(public_path('assets/css/report/payslip.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/LeaveCredit/Summary.css') }}?v={{ filemtime(public_path('assets/css/report/LeaveCredit/Summary.css')) }}">
<style>
  #lcsSearch{
    width:280px;
  }

  .lcs-num{
    text-align:right;
    font-variant-numeric: tabular-nums;
  }

  #leaveCreditSummaryTable thead th{
    vertical-align: bottom;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Summary</h5>
        <small class="text-muted">Summary of leave credits by employee • Filterable • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lcsSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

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
              @isset($branches)
                @foreach($branches as $branch)
                  <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                @endforeach
              @endisset
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @isset($departments)
                @foreach($departments as $department)
                  <option value="{{ $department->id }}">{{ $department->name }}</option>
                @endforeach
              @endisset
            </select>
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

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Use the search box on the header to filter names fast.
            </div>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="leaveCreditSummaryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="260">Employee</th>
                <th width="190">Status / Source</th>
                <th width="120" class="text-end">Entitlement</th>
                <th width="120" class="text-end">Consumed</th>
                <th width="120" class="text-end">Funded / Paid</th>
                <th width="120" class="text-end">Unfunded / Unpaid</th>
                <th width="120" class="text-end">Reserved</th>
                <th width="120" class="text-end">Available</th>
                <th width="150" class="text-end">Opening<br>VL / SL / SIL</th>
                <th width="150" class="text-end">Accrued<br>VL / SL / SIL</th>
                <th width="150" class="text-end">Adjustments<br>VL / SL / SIL</th>
                <th width="150" class="text-end">Earned<br>VL / SL / SIL</th>
                <th width="150" class="text-end">Consumed<br>VL / SL / SIL</th>
                <th width="150" class="text-end">Monetized<br>VL / SL / SIL</th>
                <th width="150" class="text-end">Remaining<br>VL / SL / SIL</th>
                <th width="150" class="text-end">Available<br>VL / SL / SIL</th>
                <th width="150" class="text-end">Remaining Leave Value</th>
                <th width="120">As Of</th>
              </tr>
            </thead>
            <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="leaveCreditSummaryTable" data-hide-page-numbers="true"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
    window.pageConfig = {
        routes: {
            index: @json(route('report.LeaveCredit.summary.index')),
            list: @json(route('report.LeaveCredit.summary.list')),
            download: @json(route('report.LeaveCredit.summary.download'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report leave credit summary')),
            download: @json(auth()->user()?->can('report download leave credit summary'))
        }
    };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/LeaveCredit/summary.js') }}?v={{ filemtime(public_path('js/report/LeaveCredit/summary.js')) }}"></script>
@endpush
