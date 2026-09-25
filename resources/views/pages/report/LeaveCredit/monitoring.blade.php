@extends('layouts.app')

@section('title', 'Leave Credit Monitoring')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/LeaveCredit/Monitoring.css') }}">

@endpush

@section('content')
<div class="page-section" id="leave_credit_monitoring" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Monitoring</h5>
        <small class="text-muted">Monitoring of Leave Credits for the selected month</small>
      </div>

      <div class="lcm-toolbar">
        @can('report leave credit monitoring settings manage')
        <button class="btn btn-outline-primary btn-sm" id="btnLeaveReportSettings" type="button"><i class="bi bi-gear"></i> Report Settings</button>
        @endcan
        <input type="text"
               id="lcmSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnView" type="button">
          <i class="bi bi-arrow-repeat"></i> View
        </button>

        <div class="btn-group">
          <button class="btn btn-warning btn-sm px-3 fw-semibold dropdown-toggle" id="btnLeaveReportDownload" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="btnLeaveReportDownload">
            <li><button class="dropdown-item" id="btnLeaveReportExcel" type="button"><i class="bi bi-file-earmark-excel me-2"></i>Excel</button></li>
            <li><button class="dropdown-item" id="btnLeaveReportPdf" type="button"><i class="bi bi-filetype-pdf me-2"></i>PDF</button></li>
          </ul>
        </div>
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

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth" style="min-width:160px;">
                <option value="1">January</option>
                <option value="2">February</option>
                <option value="3">March</option>
                <option value="4">April</option>
                <option value="5">May</option>
                <option value="6">June</option>
                <option value="7">July</option>
                <option value="8">August</option>
                <option value="9">September</option>
                <option value="10">October</option>
                <option value="11">November</option>
                <option value="12">December</option>
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear" style="min-width:120px;">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}" {{ $year == $currentYear ? 'selected' : '' }}>{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-2 col-md-12"></div>

          <div class="col-lg-3 col-md-6"><label class="form-label fw-semibold mb-1">Date From</label><input type="date" class="form-control" id="reportDateFrom"></div>
          <div class="col-lg-3 col-md-6"><label class="form-label fw-semibold mb-1">Date To</label><input type="date" class="form-control" id="reportDateTo"></div>

        </div>
      </div>

      <ul class="nav nav-tabs lcm-tabs mb-3" id="lcTabs" role="tablist">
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

      <div class="tab-content">

        <div class="tab-pane fade show active" id="pane-summary" role="tabpanel">
          <div class="table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered align-middle mb-0 lc-table" id="tblSummary">
                  <thead id="summaryHead"></thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>
            <div class="dt-bottom-host" data-table-host="tblSummary"></div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-sl" role="tabpanel">
          <div class="table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered align-middle mb-0 lc-table" id="tblSL">
                  <thead id="slHead"></thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>
            <div class="dt-bottom-host" data-table-host="tblSL"></div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-vl" role="tabpanel">
          <div class="table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered align-middle mb-0 lc-table" id="tblVL">
                  <thead id="vlHead"></thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>
            <div class="dt-bottom-host" data-table-host="tblVL"></div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-sil" role="tabpanel">
          <div class="table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered align-middle mb-0 lc-table" id="tblSIL">
                  <thead id="silHead"></thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>
            <div class="dt-bottom-host" data-table-host="tblSIL"></div>
          </div>
        </div>

      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="leaveReportSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><form class="modal-content" id="leaveReportSettingsForm" enctype="multipart/form-data">
    @csrf
    <div class="modal-header"><h5 class="modal-title">Leave Report Settings</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><div id="leaveSettingsErrors" class="alert alert-danger d-none"></div>
      <div class="mb-3"><label class="form-label fw-semibold">Settings Scope</label><div><label class="me-3"><input type="radio" name="settings_scope" value="global" checked> Global</label><label><input type="radio" name="settings_scope" value="branch"> Branch</label></div></div>
      <div class="mb-3 d-none" id="leaveSettingsBranchWrap"><label class="form-label">Branch</label><select class="form-select" id="leaveSettingsBranch" name="branch_id"><option value="">Select Branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></div>
      <div class="row g-3"><div class="col-md-6"><label class="form-label">Company Name</label><input class="form-control" name="company_name" id="leaveSettingCompanyName"></div><div class="col-md-6"><label class="form-label">Report Heading</label><input class="form-control" name="report_title" id="leaveSettingTitle" placeholder="Optional"></div><div class="col-12"><label class="form-label">Optional Subtitle</label><input class="form-control" name="subtitle" id="leaveSettingSubtitle"></div><div class="col-12"><label class="form-label">Footer Notes</label><textarea class="form-control" name="footer_notes" id="leaveSettingFooter" rows="2"></textarea></div><div class="col-md-4"><label class="form-label">Address</label><input class="form-control" name="address" id="leaveSettingAddress"></div><div class="col-md-4"><label class="form-label">Email</label><input class="form-control" type="email" name="email" id="leaveSettingEmail"></div><div class="col-md-4"><label class="form-label">Contact Number</label><input class="form-control" name="contact_number" id="leaveSettingContact"></div><div class="col-12"><label class="form-label">Logo</label><div id="leaveSettingLogoPreview" class="mb-2"></div><input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/gif"></div></div>
      <div class="mt-3 row g-2"><div class="col-md-3"><label><input type="hidden" name="show_logo" value="0"><input type="checkbox" name="show_logo" value="1" id="leaveSettingShowLogo"> Show Logo</label></div><div class="col-md-3"><label><input type="hidden" name="show_address" value="0"><input type="checkbox" name="show_address" value="1" id="leaveSettingShowAddress"> Show Address</label></div><div class="col-md-3"><label><input type="hidden" name="show_email" value="0"><input type="checkbox" name="show_email" value="1" id="leaveSettingShowEmail"> Show Email</label></div><div class="col-md-3"><label><input type="hidden" name="show_contact_number" value="0"><input type="checkbox" name="show_contact_number" value="1" id="leaveSettingShowContact"> Show Contact</label></div></div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="btnSaveLeaveReportSettings" type="submit">Save Settings</button></div>
  </form></div>
</div>
@endsection

@push('scripts')
<script>
    window.pageConfig = {
        routes: {
            index: @json(route('report.LeaveCredit.monitoring.index')),
            summary: @json(route('report.LeaveCredit.monitoring.summary')),
            sick: @json(route('report.LeaveCredit.monitoring.sick')),
            vacation: @json(route('report.LeaveCredit.monitoring.vacation')),
            sil: @json(route('report.LeaveCredit.monitoring.sil')),
            download: @json(route('report.LeaveCredit.monitoring.download')),
            reportExcel: @json(route('report.LeaveCredit.monitoring.report-excel')),
            reportPdf: @json(route('report.LeaveCredit.monitoring.report-pdf'))
            ,settings: @json(route('report.LeaveCredit.monitoring.export-settings'))
            ,saveSettings: @json(route('report.LeaveCredit.monitoring.export-settings.save'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report leave credit monitoring') ?? false),
            download: @json(auth()->user()?->can('report download leave credit monitoring') ?? false)
            ,manageSettings: @json(auth()->user()?->can('report leave credit monitoring settings manage') ?? false)
        }
    };
</script>
<script src="{{ asset('js/report/LeaveCredit/monitoring.js') }}"></script>
@endpush
