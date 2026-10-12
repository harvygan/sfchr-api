@extends('layouts.app')

@section('title', 'Leave Credits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRPost/dtr-post.css') }}?v={{ filemtime(public_path('assets/css/report/DTRPost/dtr-post.css')) }}">
<style>
  #lcSearch{
    width:260px;
  }
</style>
@endpush

@section('content')
<div class="page-section dtr-post-report" id="leave_credits" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR POST - Leave Credits</h5>
        <small class="text-muted">Select post period then download or print leave credit balances.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lcSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="dtr-filters">
        <div class="dtr-filter">
          <label>Post Period</label>
          <div class="dtr-period-controls">
              <select class="form-select" id="filterMonth">
                <option value="" selected>All Month</option>
                @foreach([
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',
                  6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',
                  11=>'November',12=>'December'
                ] as $k=>$m)
                  <option value="{{ $k }}">{{ $m }}</option>
                @endforeach
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                <option value="" selected>All Year</option>
                @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                  <option value="{{ $year }}">{{ $year }}</option>
                @endfor
              </select>

          </div>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 dtr-post-table" id="leaveCreditsTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Name</th>
                  <th class="text-end">Sick Leave</th>
                  <th class="text-end">Vacation Leave</th>
                  <th class="text-end">Service Incentive Leave</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="leaveCreditsTable"></div>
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
      list: @json(route('report.DTRPost.LeaveCredit.list')),
      download: @json(route('report.DTRPost.LeaveCredit.download'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report dtrpost leave credit') ?? false),
      download: @json(auth()->user()?->can('report download dtrpost leave credit') ?? false),
      print: @json(auth()->user()?->can('report download dtrpost leave credit') ?? false)
    }
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/DTRPost/LeaveCredit.js') }}"></script>
@endpush
