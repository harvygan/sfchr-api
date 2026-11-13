@extends('layouts.app')

@section('title', 'DTR Schedule')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">

<style>
  #dtrSearch{
    width:260px;
  }

  #dtr_schedule .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #dtr_schedule .dataTables_wrapper,
  #dtr_schedule .dataTables_scroll,
  #dtr_schedule .dataTables_scrollBody{
    width:100% !important;
  }

  #dtr_schedule .dataTables_scrollBody{
    overflow:visible !important;
  }

  #dtrTable{
    width:100% !important;
    margin:0 !important;
  }

  #dtrTable th,
  #dtrTable td{
    vertical-align:middle;
  }

  #dtrTable thead th{
    white-space:nowrap;
  }

  #dtrTable tbody td{
    white-space:nowrap;
  }

  #dtrTable tbody td:nth-child(4),
  #dtrTable tbody td:nth-child(5),
  #dtrTable tbody td:nth-child(6),
  #dtrTable tbody td:nth-child(7){
    white-space:normal;
  }

  .dtr-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .dtr-filters .form-select,
  .dtr-filters .form-control{
    height:38px;
  }

  .dtr-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .btn-dtr{
    height:34px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    border-radius:10px;
    font-weight:600;
    background:#16a34a !important;
    border:1px solid #16a34a !important;
    color:#fff !important;
    white-space:nowrap;
  }

  .btn-dtr:hover{
    background:#15803d !important;
    border-color:#15803d !important;
    color:#fff !important;
  }

  #schedModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #schedModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9eef5;
  }

  #schedModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9eef5;
  }

  #schedModal .sched-table th,
  #schedModal .sched-table td{
    vertical-align:middle;
    white-space:nowrap;
  }

  #schedModal .sched-table thead th{
    background:#f8fafc;
    text-align:center;
    font-weight:700;
  }

  #schedModal .sched-input{
    height:38px;
    text-align:center;
    border-radius:8px;
    min-width:120px;
  }

  #schedModal .modal-body { min-height:0; overflow-y:auto; }
  #schedModal .schedule-history-version { border:1px solid #dbe3ea; border-radius:12px; margin-top:16px; overflow:hidden; }
  #schedModal .schedule-history-version.is-selected { border-color:#0d6efd; }
  #schedModal .schedule-history-heading { padding:12px 16px; background:#f8fafc; display:flex; align-items:center; justify-content:space-between; gap:12px; }
  #schedModal .schedule-history-version table { margin:0; font-size:.9rem; }
  #schedModal .schedule-history-version th, #schedModal .schedule-history-version td { padding:8px 12px; white-space:nowrap; }
</style>
@endpush

@section('content')
<div class="page-section transaction-employee-pagination-page" id="dtr_schedule" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Schedule</h5>
        <small class="text-muted">Manage employee DTR schedule records.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="dtrSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
        @can('update dtr schedule')
        <button class="btn btn-outline-primary btn-sm" type="button" id="btnDtrSettings">
          <i class="bi bi-sliders"></i> DTR Settings
        </button>
        <button class="btn btn-primary btn-sm" type="button" id="btnAssignAllSchedule">
          <i class="bi bi-people"></i> Assign All Schedule
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="dtr-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-6 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Change branch or department to auto-load employee schedule records.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="dtrTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="110">DTR ID</th>
              <th width="110">Code</th>
              <th>Name</th>
              <th>Designation</th>
              <th>Department</th>
              <th>Branch</th>
              <th width="150" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="dtrTable" data-page-window="adjacent"></div>

    </div>
  </div>

</div>

<div class="modal fade" id="assignAllScheduleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content border-0 shadow" id="assignAllScheduleForm">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Assign Schedule</h5>
          <small class="text-muted">Copy one employee/template weekly schedule to the employees selected in the employee picker.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-4">
        <div class="row g-3">
          <div class="col-md-12">
            <label class="form-label fw-semibold">Schedule</label>
            <select class="form-select" id="assignScheduleEmployee" name="schedule_employee_id" required>
              <option value="">Select schedule source</option>
            </select>
            <div class="form-text">This copies the selected employee/template weekly schedule.</div>
          </div>

          <div class="col-md-12">
            <label class="form-label fw-semibold">Target Employees</label>
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <button type="button" class="btn btn-outline-primary" id="btnOpenAssignTargetEmployeePicker">
                <i class="bi bi-people me-1"></i> Select Employees
              </button>
            <span class="text-muted small" id="assignTargetEmployeeSummary">No employees selected.</span>
            </div>
            <div id="assignTargetEmployeeInputs"></div>
            <div class="form-text">Select at least one employee in the picker before assigning the schedule.</div>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Effective Date</label>
            <input type="date" class="form-control" id="assignEffectiveDate" name="effective_date" required>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">End Date <span class="text-muted fw-normal">(optional)</span></label>
            <input type="date" class="form-control" id="assignEndDate" name="end_date">
          </div>

          <div class="col-md-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" value="1" id="assignOverwrite" name="overwrite">
              <label class="form-check-label fw-semibold" for="assignOverwrite">
                Overwrite existing schedule?
              </label>
              <div class="form-text">If unchecked, employees with an existing schedule for this period are skipped.</div>
            </div>
          </div>

          <div class="col-md-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" value="1" id="assignConfirmed" name="confirmed" required>
              <label class="form-check-label fw-semibold" for="assignConfirmed">
                I understand this will assign the selected schedule to multiple employees.
              </label>
            </div>
          </div>

          <div class="col-md-12">
            <div class="alert alert-info d-none mb-0" id="assignAllSummary"></div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="submit" class="btn btn-primary" id="btnSubmitAssignAll">
          <i class="bi bi-check2-circle"></i> Assign Schedule
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="assignTargetEmployeePickerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1"><i class="bi bi-people-fill me-2 text-primary"></i>Employee List</h5>
          <small class="text-muted">Select employees to assign this schedule.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body px-4 py-4">
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="assignBranch" name="branch_id">
              <option value="">All Branch</option>
            </select>
          </div>
          <div class="col-md-5">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="assignDepartment" name="department_id">
              <option value="">All Department</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Search</label>
            <input type="text" class="form-control" id="assignTargetEmployeeSearch" placeholder="Search employee...">
          </div>
        </div>
        <div class="d-flex justify-content-between align-items-center mb-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="assignTargetSelectAllVisible">
            <label class="form-check-label fw-semibold" for="assignTargetSelectAllVisible">Select all visible</label>
          </div>
          <div class="d-flex align-items-center gap-2">
            <span class="text-muted small" id="assignTargetEmployeeSelectedCount">0 selected</span>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnClearAssignTargetEmployees">Clear</button>
          </div>
        </div>
        <div class="table-responsive border rounded">
          <table class="table table-hover align-middle w-100 mb-0" id="assignTargetEmployeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="70" class="text-center">Pick</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="200">Designation</th>
                <th width="220">Department</th>
                <th width="200">Branch</th>
              </tr>
            </thead>
            <tbody id="assignTargetEmployeePickerBody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="btnApplyAssignTargetEmployees">
          <i class="bi bi-check2-circle me-1"></i> Apply Selection
        </button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="dtrSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content border-0 shadow" id="dtrSettingsForm">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">DTR Settings</h5>
          <small class="text-muted">Configure attendance evaluation rules.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body px-4 py-3">
        <div class="row g-4">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold mb-1">Employee Late Grace Period</label>
            <div class="input-group">
              <input type="number" min="0" max="120" step="1" class="form-control" id="lateGraceMinutes" name="dtr_late_grace_minutes" required>
              <span class="input-group-text">minutes</span>
            </div>
            <div class="form-text">Late minutes start after this time-in grace.</div>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" role="switch" id="lateGracePerPunch" name="dtr_late_grace_per_punch">
              <label class="form-check-label fw-semibold" for="lateGracePerPunch">Give grace at each time-in</label>
            </div>
            <div class="form-text small">On: full grace for every AM/PM time-in. Off: one grace allowance for the entire cutoff.</div>
            <div class="border-top mt-3 pt-3">
              <label class="form-label fw-semibold mb-1" for="approverLateGraceMinutes">Approver Late Grace Period</label>
              <div class="input-group">
                <input type="number" min="0" max="120" step="1" class="form-control" id="approverLateGraceMinutes" name="dtr_approver_late_grace_minutes" required>
                <span class="input-group-text">minutes</span>
              </div>
              <div class="form-text">Late minutes start after this time-in grace.</div>
              <div class="form-check form-switch mt-2">
                <input class="form-check-input" type="checkbox" role="switch" id="approverLateGracePerDay" name="dtr_approver_late_grace_per_day">
                <label class="form-check-label fw-semibold" for="approverLateGracePerDay">Give grace each day</label>
              </div>
              <div class="form-text small">On: one grace allowance for each day, shared across AM/PM time-ins. Off: one allowance for the entire cutoff.</div>
            </div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold mb-1">Undertime Grace Period</label>
            <div class="input-group">
              <input type="number" min="0" max="120" step="1" class="form-control" id="undertimeGraceMinutes" name="dtr_undertime_grace_minutes" required>
              <span class="input-group-text">minutes</span>
            </div>
            <div class="form-text">Early minutes are ignored up to this time-out grace.</div>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" role="switch" id="undertimeGracePerPunch" name="dtr_undertime_grace_per_punch">
              <label class="form-check-label fw-semibold" for="undertimeGracePerPunch">Give grace at each time-out</label>
            </div>
            <div class="form-text small">On: full grace for every AM/PM time-out. Off: one grace allowance for the entire cutoff; excess early time is counted in full.</div>
            <div class="border-top mt-3 pt-3">
              <label class="form-label fw-semibold mb-1" for="approverUndertimeGraceMinutes">Approver Undertime Grace Period</label>
              <div class="input-group">
                <input type="number" min="0" max="120" step="1" class="form-control" id="approverUndertimeGraceMinutes" name="dtr_approver_undertime_grace_minutes" required>
                <span class="input-group-text">minutes</span>
              </div>
              <div class="form-text">Early minutes are ignored up to this time-out grace.</div>
              <div class="form-check form-switch mt-2">
                <input class="form-check-input" type="checkbox" role="switch" id="approverUndertimeGracePerDay" name="dtr_approver_undertime_grace_per_day">
                <label class="form-check-label fw-semibold" for="approverUndertimeGracePerDay">Give grace each day</label>
              </div>
              <div class="form-text small">On: one grace allowance for each day, shared across AM/PM time-outs. Off: one allowance for the entire cutoff; excess early time is counted in full.</div>
            </div>
          </div>
        </div>

        <hr class="my-3">
        <div class="mb-2">
          <h6 class="fw-semibold mb-1">Re-evaluate saved DTR</h6>
          <div class="form-text">Saving settings recalculates late and undertime for employees with saved DTRs in this date range. Select one payroll cutoff. Existing punches are preserved. Night differential settings apply when payroll is calculated.</div>
        </div>
        <div class="row g-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold mb-1" for="settingsReevaluateFrom">Period From</label>
            <input type="date" class="form-control" id="settingsReevaluateFrom" name="reevaluate_from" required>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold mb-1" for="settingsReevaluateTo">Period To</label>
            <input type="date" class="form-control" id="settingsReevaluateTo" name="reevaluate_to" required>
          </div>
        </div>

        <hr class="my-3">
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" value="1" id="nightDiffEnabled" name="night_diff_enabled">
          <label class="form-check-label fw-semibold" for="nightDiffEnabled">Enable Night Shift Differential</label>
        </div>
        <div class="row g-2">
          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Night Starts</label>
            <input type="time" class="form-control" id="nightDiffStartTime" name="night_diff_start_time" required>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Night Ends</label>
            <input type="time" class="form-control" id="nightDiffEndTime" name="night_diff_end_time" required>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Premium Rate</label>
            <div class="input-group">
              <input type="number" min="0" max="100" step="0.01" class="form-control" id="nightDiffRatePercent" name="night_diff_rate_percent" required>
              <span class="input-group-text">%</span>
            </div>
          </div>
        </div>
        <div class="form-text mt-2 small">
          Default: 10:00 PM to 5:00 AM at 10%. Computation: daily rate ÷ 8 × night hours × premium rate.
        </div>
      </div>
      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="submit" class="btn btn-primary" id="btnSaveDtrSettings">
          <i class="bi bi-save"></i> Save Settings
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="schedModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Regular DTR Schedule</h5>
          <small class="text-muted" id="schedModalSubtitle">Weekly employee schedule</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-4">
        <input type="hidden" id="schedEmployeeId">
        <input type="hidden" id="schedDtrId">

        <div class="d-flex flex-wrap gap-2 mb-3">
          <button type="button" class="btn btn-outline-primary btn-sm" id="btnScheduleEditor"><i class="bi bi-calendar-plus"></i> New Schedule</button>
          <button type="button" class="btn btn-outline-primary btn-sm" id="btnScheduleHistory"><i class="bi bi-clock-history"></i> Schedule History</button>
        </div>

        <div id="scheduleEditorPane">
        <div class="alert alert-light border small" id="scheduleEditorNotice">The newly saved schedule overrides older weekly schedules within its applicable dates. After it ends, the previous applicable schedule resumes.</div>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Applies From</label>
            <input type="date" class="form-control" id="schedEffectiveDate" required>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Applies Until <span class="text-muted fw-normal">(optional)</span></label>
            <input type="date" class="form-control" id="schedEndDate">
          </div>
        </div>

        <div class="mb-3 d-none" id="scheduleCorrectionWrap">
          <label class="form-label fw-semibold" for="scheduleCorrectionReason">Reason for Correction</label>
          <textarea class="form-control" id="scheduleCorrectionReason" rows="2" maxlength="1000" placeholder="Explain why this saved schedule needs correcting"></textarea>
          <div class="form-text">Affected stored DTR is reevaluated. Review affected payroll before generating or releasing it again.</div>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered sched-table mb-0">
            <thead>
              <tr>
                <th rowspan="2" style="width:180px;">Day</th>
                <th colspan="2">AM</th>
                <th colspan="2">PM</th>
              </tr>
              <tr>
                <th style="width:160px;">IN</th>
                <th style="width:160px;">OUT</th>
                <th style="width:160px;">IN</th>
                <th style="width:160px;">OUT</th>
              </tr>
            </thead>
            <tbody id="schedBody"></tbody>
          </table>
        </div>
        </div>

        <div id="scheduleHistoryPane" class="d-none">
          <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
            <div><label class="form-label fw-semibold" for="scheduleHistoryMonth">Month</label>
              <select class="form-select" id="scheduleHistoryMonth">
                @foreach(range(1, 12) as $month)
                  <option value="{{ $month }}" @selected($month === now()->month)>{{ \Carbon\Carbon::create(2000, $month, 1)->format('F') }}</option>
                @endforeach
              </select>
            </div>
            <div><label class="form-label fw-semibold" for="scheduleHistoryYear">Year</label><input type="number" min="1900" max="9999" class="form-control" id="scheduleHistoryYear" value="{{ now()->year }}" style="width:120px"></div>
          </div>
          <div id="scheduleDateResult" class="mb-3" aria-live="polite"></div>
          <p class="small text-muted">Each date shows its applicable weekly schedule. The most recently saved schedule takes priority within its date range. Active monthly schedules take priority in DTR.</p>
          <div id="scheduleHistoryVersions" aria-live="polite"></div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Close
        </button>

        @can('update dtr schedule')
        <button type="button" class="btn btn-primary" id="btnSaveSchedule">
          <i class="bi bi-save"></i> Save Schedule
        </button>
        @endcan
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    historyDefaults: { month: @json(now()->month), year: @json(now()->year) },
    routes: {
        index: @json(route('transaction.employee.dtr-schedule.index')),
        list: @json(route('transaction.employee.dtr-schedule.list')),
        getSchedule: @json(route('transaction.employee.dtr-schedule.get-schedule')),
        updateSchedule: @json(route('transaction.employee.dtr-schedule.update-schedule')),
        saveSchedule: @json(route('transaction.employee.dtr-schedule.save-schedule')),
        scheduleHistory: @json(route('transaction.employee.dtr-schedule.history')),
        updateHistory: @json(route('transaction.employee.dtr-schedule.history.update')),
        scheduleOptions: @json(route('transaction.employee.dtr-schedule.schedule-options')),
        assignAll: @json(route('transaction.employee.dtr-schedule.assign-all')),
        settings: @json(route('transaction.employee.dtr-schedule.settings')),
        saveSettings: @json(route('transaction.employee.dtr-schedule.settings.save')),
        loadBranch: @json(route('setup.branch.load-branch')),
        loadDepartment: @json(route('setup.department.load-department'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view dtr schedule') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update dtr schedule') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/employee/dtr_schedule.js') }}?v={{ filemtime(public_path('js/transaction/employee/dtr_schedule.js')) }}"></script>
@endpush
