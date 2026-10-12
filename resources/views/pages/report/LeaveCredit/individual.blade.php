@extends('layouts.app')

@section('title', 'Leave Credit Individual')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}?v={{ filemtime(public_path('assets/css/report/payslip.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/LeaveCredit/Individual.css') }}?v={{ filemtime(public_path('assets/css/report/LeaveCredit/Individual.css')) }}">

<style>
  #lciSearch{
    width:280px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #summaryTable,
  #sickTable,
  #vacationTable,
  #silTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #summaryTable th, #summaryTable td,
  #sickTable th, #sickTable td,
  #vacationTable th, #vacationTable td,
  #silTable th, #silTable td,
  #employeeTable th, #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .lci-emp-wrap{
    max-width:680px;
  }

  #employeeName{
    height:38px;
  }

  .lci-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  .lci-canonical-summary{
    border:1px solid rgba(13,110,253,.18);
    background:#f8fbff;
  }

  .lci-canonical-summary .summary-value{
    font-variant-numeric:tabular-nums;
    white-space:nowrap;
  }

  @media (max-width: 992px){
    .lci-emp-wrap{
      max-width:100%;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit_individual" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Individual</h5>
        <small class="text-muted">Pick employee then view leave credits by tab (Summary / SL / VL / SIL)</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="lciSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-8 col-md-12 lci-emp-wrap">
            <label class="form-label fw-semibold mb-1">Employee Name</label>
            <div class="input-group">
              <input type="hidden" id="employeeId" value="">
              <input
                type="text"
                class="form-control"
                id="employeeName"
                placeholder="Select an employee..."
                readonly
              >

              <button
                type="button"
                class="btn btn-outline-primary lci-pick-btn"
                id="btnPickEmployee"
                title="Search employee"
              >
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

      <ul class="nav nav-tabs lci-tabs mb-3" id="lciTabs" role="tablist">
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
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-sil" data-bs-toggle="tab" data-bs-target="#pane-sil" type="button" role="tab">
            Service Incentive Leave
          </button>
        </li>
      </ul>

      <div class="tab-content" id="lciTabContent">

        <div class="tab-pane fade show active" id="pane-summary" role="tabpanel" aria-labelledby="tab-summary">
          <section id="lciCanonicalSummary" class="lci-canonical-summary rounded-3 p-3 mb-3 d-none" aria-live="polite">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
              <div>
                <h6 class="mb-0 fw-semibold">Current Authority Summary</h6>
                <small class="text-muted">Authoritative pooled position as of the selected year.</small>
              </div>
              <span id="lciSummaryEmployee" class="fw-semibold"></span>
            </div>
            <div class="row g-2 small">
              <div class="col-6 col-md-3"><span class="text-muted d-block">Authority State</span><span id="lciAuthorityState" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Policy</span><span id="lciPolicy" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Policy Revision</span><span id="lciPolicyRevision" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Authority Revision</span><span id="lciAuthorityRevision" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Entitlement</span><span id="lciEntitlement" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Consumed</span><span id="lciConsumed" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Funded / Paid</span><span id="lciFunded" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Unfunded / Unpaid</span><span id="lciUnfunded" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Reserved</span><span id="lciReserved" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">Available</span><span id="lciAvailable" class="summary-value fw-semibold"></span></div>
              <div class="col-6 col-md-3"><span class="text-muted d-block">As Of</span><span id="lciAsOf" class="summary-value fw-semibold"></span></div>
            </div>
          </section>
          <div class="table-shell lci-summary-table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered table-hover align-middle mb-0 w-100" id="summaryTable">
                <thead class="table-light text-uppercase small">
                  <tr>
                    <th width="90">No.</th>
                    <th width="260">Employee</th>
                    <th width="190">Status / Source</th>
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
            <div class="dt-bottom-host" data-table-host="summaryTable" data-hide-page-numbers="true"></div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-sl" role="tabpanel" aria-labelledby="tab-sl">
          <div class="table-shell lci-simple-table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered table-hover align-middle mb-0 w-100" id="sickTable">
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
            <div class="dt-bottom-host" data-table-host="sickTable" data-hide-page-numbers="true"></div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-vl" role="tabpanel" aria-labelledby="tab-vl">
          <div class="table-shell lci-simple-table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered table-hover align-middle mb-0 w-100" id="vacationTable">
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
            <div class="dt-bottom-host" data-table-host="vacationTable" data-hide-page-numbers="true"></div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-sil" role="tabpanel" aria-labelledby="tab-sil">
          <div class="table-shell lci-simple-table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered table-hover align-middle mb-0 w-100" id="silTable">
                <thead class="table-light text-uppercase small">
                  <tr>
                    <th width="90">No.</th>
                    <th width="420">Name</th>
                    <th width="220" class="text-end">Service Incentive Leave</th>
                  </tr>
                </thead>
                <tbody></tbody>
                </table>
              </div>
            </div>
            <div class="dt-bottom-host" data-table-host="silTable" data-hide-page-numbers="true"></div>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee to load leave credit</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All Branch</option>
              @foreach(($branches ?? collect()) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All Department</option>
              @foreach(($departments ?? collect()) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="employeeModalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="employee-list-shell">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="200">Designation</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
              </table>
            </div>
          <div class="dt-bottom-host" data-table-host="employeeTable" data-hide-page-numbers="true"></div>
          </div>
        </div>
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
      summary: @json(route('report.LeaveCredit.individual.summary')),
      sick: @json(route('report.LeaveCredit.individual.sick')),
      vacation: @json(route('report.LeaveCredit.individual.vacation')),
      sil: @json(route('report.LeaveCredit.individual.sil')),
      download: @json(route('report.LeaveCredit.individual.download')),
      employeeList: @json(route('report.employee.list'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report leave credit individual') ?? false),
      download: @json(auth()->user()?->can('report download leave credit individual') ?? false),
      print: @json(auth()->user()?->can('report download leave credit individual') ?? false)
    }
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/LeaveCredit/individual.js') }}?v={{ filemtime(public_path('js/report/LeaveCredit/individual.js')) }}"></script>
@endpush
