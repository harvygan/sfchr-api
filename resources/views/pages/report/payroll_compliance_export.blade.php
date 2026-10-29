@extends('layouts.app')

@section('title', 'Payroll Compliance Export')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/payroll_compliance_export.css') }}">
@endpush

@section('content')
<div class="page-section" id="payrollComplianceExport" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll Compliance Export</h5>
        <small class="text-muted">Review generated payroll records and export the official Detailed payroll register workbook.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <input type="text" id="payrollComplianceSearch" class="form-control form-control-sm table-search" placeholder="Search preview...">
        @can('report payroll compliance settings manage')
        <button class="btn btn-outline-primary btn-sm px-3" id="btnPayrollComplianceSettings" type="button">
          <i class="bi bi-gear"></i> Compliance Settings
        </button>
        @endcan
        <button class="btn btn-primary btn-sm px-3" id="btnPayrollComplianceExport" type="button">
          <i class="bi bi-file-earmark-spreadsheet"></i> Export Detailed XLSX
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-xl-2 col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Month</label>
            <select id="pcMonth" class="form-select">
              @php
                $months = [
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ];
                $monthNow = (int) date('n');
                $yearNow = (int) date('Y');
              @endphp
              @foreach($months as $monthId => $monthLabel)
                <option value="{{ $monthId }}" @selected($monthId === $monthNow)>{{ $monthLabel }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-1 col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="pcYear" class="form-select">
              @for($year = $yearNow; $year >= $yearNow - 15; $year--)
                <option value="{{ $year }}" @selected($year === $yearNow)>{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select id="pcPeriod" class="form-select">
              @foreach(($periods ?? []) as $periodId => $periodTitle)
                <option value="{{ $periodId }}">{{ $periodTitle }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Coverage Type</label>
            <select id="pcCoverageType" class="form-select">
              <option value="cutoff">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-6 pc-coverage-range">
            <label class="form-label fw-semibold mb-1" for="pcCoverageRun">Available Payroll Run</label>
            <select id="pcCoverageRun" class="form-select"></select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-6 pc-coverage-range">
            <label class="form-label fw-semibold mb-1" for="pcCoverageFrom">Coverage From</label>
            <input type="date" id="pcCoverageFrom" class="form-control">
          </div>

          <div class="col-xl-2 col-lg-3 col-md-6 pc-coverage-range">
            <label class="form-label fw-semibold mb-1" for="pcCoverageTo">Coverage To</label>
            <input type="date" id="pcCoverageTo" class="form-control">
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="pcBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}" data-account-filter-enabled="{{ $branch->account_filter_enabled ? 1 : 0 }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="pcDepartment" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}" data-branch="{{ $department->combranch }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6 d-none" id="pcAccountFilter">
            <label class="form-label fw-semibold mb-1">Account</label>
            <select id="pcAccountGroup" class="form-select">
              <option value="">Select All</option>
              @foreach(($accountGroups ?? []) as $accountGroup)
                <option value="{{ $accountGroup->code }}">{{ $accountGroup->code }}</option>
              @endforeach
            </select>
          </div>

        </div>
        <div class="pc-filter-note mt-2">
          <i class="bi bi-info-circle"></i>
          <span id="pcCoverageHelp">Coverage dates are based on the selected Regular Cut-Off and may be adjusted to match the payroll run.</span>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0" id="payrollComplianceTable">
              <thead></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="pc-horizontal-scrollbar" data-pc-horizontal-scrollbar role="scrollbar" aria-label="Scroll payroll table horizontally" aria-orientation="horizontal" tabindex="0">
          <div class="pc-horizontal-scrollbar__content" data-pc-horizontal-scrollbar-content></div>
        </div>
        <div class="dt-bottom-host" data-table-host="payrollComplianceTable"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="payrollComplianceSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="payrollComplianceSettingsForm">
      @csrf
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="fw-semibold mb-1">Payroll Compliance Settings</h5>
          <small class="text-muted">Configure the Detailed workbook heading, payout date, signatories, and optional columns.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-7">
            <label class="form-label fw-semibold">Company Name</label>
            <input class="form-control" name="company_name" required maxlength="255">
          </div>
          <div class="col-md-5">
            <label class="form-label fw-semibold">Register Title</label>
            <input class="form-control" name="register_title" required maxlength="255">
          </div>
          <div class="col-md-5">
            <label class="form-label fw-semibold">Payout Days After Cutoff</label>
            <input class="form-control" type="number" name="payout_offset_days" min="0" max="31" required>
            <small class="text-muted">Example: 2 means two calendar days after the coverage end.</small>
          </div>
          <div class="col-md-7 d-flex align-items-end">
            <div class="d-flex gap-4 flex-wrap pb-2">
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="show_account_number" value="1" id="pcShowAccountNumber">
                <label class="form-check-label" for="pcShowAccountNumber">Show Account Number</label>
              </div>
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="show_tagging" value="1" id="pcShowTagging">
                <label class="form-check-label" for="pcShowTagging">Show Tagging</label>
              </div>
            </div>
          </div>

          <div class="col-md-8">
            <label class="form-label fw-semibold">Workbook Logo</label>
            <input type="hidden" name="logo_path">
            <div class="d-flex align-items-center gap-3 flex-wrap">
              <div class="border rounded p-2 bg-light pc-logo-preview-box">
                <img id="payrollComplianceLogoPreview" src="" alt="Payroll Compliance Logo">
              </div>
              <div class="flex-grow-1">
                <input class="form-control" type="file" name="logo_file" id="payrollComplianceLogoFile" accept="image/png,image/jpeg">
                <small class="text-muted d-block mt-1">PNG or JPG, maximum 2 MB. The logo appears in the exported workbook header.</small>
                <small class="text-muted" id="payrollComplianceCurrentLogoName"></small>
              </div>
            </div>
          </div>
          <div class="col-md-4 d-flex align-items-end">
            <div class="form-check form-switch mb-2">
              <input class="form-check-input" type="checkbox" name="show_logo" value="1" id="payrollComplianceShowLogo">
              <label class="form-check-label" for="payrollComplianceShowLogo">Show Logo</label>
            </div>
          </div>

          <div class="col-12"><hr class="my-1"></div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Prepared By Name</label>
            <input class="form-control" name="prepared_by_name" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Prepared By Position</label>
            <input class="form-control" name="prepared_by_position" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Verified By Name</label>
            <input class="form-control" name="verified_by_name" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Verified By Position</label>
            <input class="form-control" name="verified_by_position" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Approved By Name</label>
            <input class="form-control" name="approved_by_name" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Approved By Position</label>
            <input class="form-control" name="approved_by_position" maxlength="255">
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold">Remarks</label>
            <textarea class="form-control" name="remarks" rows="2" maxlength="500"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4" id="btnSavePayrollComplianceSettings">
          <i class="bi bi-check-circle me-1"></i> Save Settings
        </button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        preview: @json(route('report.payroll.compliance.preview')),
        coverageRuns: @json(route('report.payroll.compliance.coverage-runs')),
        export: @json(route('report.payroll.compliance.export')),
        settings: @json(route('report.payroll.compliance.settings')),
        saveSettings: @json(route('report.payroll.compliance.settings.save'))
    },
    csrfToken: @json(csrf_token()),
    detailedTemplate: {
        showAccountNumber: @json((bool) ($complianceSettings['show_account_number'] ?? false)),
        showTagging: @json((bool) ($complianceSettings['show_tagging'] ?? false))
    },
    permissions: {
        view: @json(auth()->user()?->can('report payroll compliance view') ?? false),
        export: @json(auth()->user()?->can('report payroll compliance export') ?? false),
        manageSettings: @json(auth()->user()?->can('report payroll compliance settings manage') ?? false)
    }
};
</script>
<script src="{{ asset('js/report/payroll_compliance_export.js') }}"></script>
@endpush
