@extends('layouts.app')

@section('title', 'Employees Deduction (Leave)')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/employee/employee-reports.css') }}?v={{ filemtime(public_path('assets/css/report/employee/employee-reports.css')) }}">
@endpush

@section('content')
<div class="page-section employee-report-page" id="employee_deduction_leave" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employees Deduction (Leave)</h5>
        <small class="text-muted">Filter by post period. Results update automatically.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="leaveSearch"
               class="form-control form-control-sm table-search"
               aria-label="Search employees"
               placeholder="Search name...">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body">

      <div class="page-filters">
        <div class="report-filter">
          <label for="filterMonth">Month</label>
          <select class="form-select" id="filterMonth">
            <option value="" selected>All Month</option>
            @foreach([
              '01'=>'January','02'=>'February','03'=>'March','04'=>'April',
              '05'=>'May','06'=>'June','07'=>'July','08'=>'August',
              '09'=>'September','10'=>'October','11'=>'November','12'=>'December'
            ] as $val=>$label)
              <option value="{{ $val }}">{{ $label }}</option>
            @endforeach
          </select>
        </div>

        <div class="report-filter">
          <label for="filterYear">Year</label>
          <select class="form-select" id="filterYear">
            <option value="" selected>All Year</option>
            @php $currentYear = now()->year; @endphp
            @for($y = $currentYear; $y >= $currentYear - 12; $y--)
              <option value="{{ $y }}">{{ $y }}</option>
            @endfor
          </select>
        </div>

        <div class="report-filter">
          <label for="filterCutoff">Cutoff</label>
          <select class="form-select" id="filterCutoff">
            <option value="" selected>All Cutoff</option>
            <option value="1">15th of the Month</option>
            <option value="2">30th of the Month</option>
            <option value="3">15th &amp; 30th of the Month</option>
          </select>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 report-table" id="leaveDeductionTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Name</th>
                  <th class="text-center">No. of Days</th>
                  <th>Remarks</th>
                  <th class="text-end">Computation</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="leaveDeductionTable" data-page-window="adjacent"></div>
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
      list: @json(route('report.employee.DeductionLeave.list')),
      download: @json(route('report.employee.DeductionLeave.download'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report employee deduction leave') ?? false),
      download: @json(auth()->user()?->can('report download employee deduction leave') ?? false),
      print: @json(auth()->user()?->can('report download employee deduction leave') ?? false)
    }
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/employee/DeductionLeave.js') }}"></script>
@endpush
