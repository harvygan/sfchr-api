@extends('layouts.app')

@section('title', 'Payroll')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #payrollSearch{
    width:280px;
    max-width:100%;
  }

  .ps-action-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
  }

  #payroll .table-shell{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    min-width:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
  }

  #payroll .table-responsive{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    min-width:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
    border-radius:10px 10px 0 0;
  }

  #payroll .table-scroll{
    flex:1 1 auto;
    min-height:0;
    max-height:70vh;
    overflow:auto;
    border-radius:10px 10px 0 0;
    background:#fff;
    scrollbar-gutter:stable;
    -webkit-overflow-scrolling:touch;
    isolation:isolate;
  }

  #payroll .dataTables_wrapper{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  #payroll .dt-scroll{
    display:block;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  #payroll .dt-bottom-host{
    flex:0 0 auto;
    width:100%;
    min-width:0;
    max-width:100%;
    background:#fff;
    border-top:1px solid rgba(15,23,42,.08);
    border-radius:0 0 10px 10px;
    overflow:hidden;
  }

  #payroll .dt-bottom-host:empty{
    display:none;
  }

  #payroll .dt-bottom{
    display:grid;
    grid-template-columns:max-content 1fr max-content;
    align-items:center;
    column-gap:16px;
    row-gap:8px;
    width:100%;
    min-width:0;
    max-width:100%;
    box-sizing:border-box;
    background:#fff;
    padding:8px 10px;
  }

  #payroll .dt-footer__length,
  #payroll .dt-footer__info,
  #payroll .dt-footer__paginate{
    min-width:0;
  }

  #payroll .dt-footer__length{
    justify-self:start;
  }

  #payroll .dt-footer__label{
    display:inline-flex;
    align-items:center;
    gap:8px;
    margin:0;
    color:#374151;
    font-size:13px;
    font-weight:500;
    white-space:nowrap;
  }

  #payroll .dt-footer__select{
    width:70px;
    min-width:70px;
    height:38px;
    padding:0 30px 0 12px;
    border:1px solid rgba(15,23,42,.14);
    border-radius:8px;
    background-color:#fff;
    box-shadow:none !important;
    font-size:14px;
    font-weight:500;
    line-height:38px;
  }

  #payroll .dt-footer__select:focus{
    border-color:rgba(43,87,154,.35);
    box-shadow:0 0 0 .15rem rgba(43,87,154,.10) !important;
  }

  #payroll .dt-footer__info{
    text-align:center;
    color:#374151;
    font-size:14px;
    font-weight:500;
    white-space:nowrap;
  }

  #payroll .dt-footer__paginate{
    justify-self:end;
    display:flex;
    align-items:center;
    gap:4px;
    white-space:nowrap;
  }

  #payroll .dt-page-btn{
    border:1px solid transparent;
    background:#fff;
    color:#475569;
    border-radius:8px;
    min-width:34px;
    height:38px;
    padding:0 10px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    font-size:14px;
    font-weight:500;
    line-height:1;
    cursor:pointer;
    transition:background .15s ease,border-color .15s ease,color .15s ease,box-shadow .15s ease;
  }

  #payroll .dt-page-btn:hover:not(.is-disabled):not(.is-active){
    background:#f8fafc;
    border-color:rgba(15,23,42,.10);
    color:#111827;
  }

  #payroll .dt-page-btn.is-active{
    background:#fff;
    border-color:rgba(15,23,42,.14);
    color:#111827;
    box-shadow:0 1px 2px rgba(15,23,42,.06);
  }

  #payroll .dt-page-btn.is-disabled{
    opacity:.45;
    cursor:not-allowed;
  }

  #payrollTable{
    table-layout:auto;
    border-collapse:separate;
    border-spacing:0;
    width:max-content;
    min-width:100%;
    margin:0 !important;
  }

  #payrollTable thead th{
    position:sticky;
    top:0;
    z-index:5;
    background:#f8fafc;
    text-align:center;
    vertical-align:middle;
    font-size:13px;
    font-weight:600;
    padding:.55rem .6rem;
    white-space:nowrap;
    line-height:1.25;
    box-shadow:inset 0 -1px 0 rgba(15,23,42,.08);
    text-transform:uppercase;
  }

  #payrollTable tbody td{
    font-size:13px;
    padding:.5rem .6rem;
    vertical-align:middle;
    white-space:nowrap;
    line-height:1.3;
  }

  #payrollTable th.sticky-col-1,
  #payrollTable td.sticky-col-1{
    position:sticky;
    left:0;
    z-index:6;
    background:#fff;
  }

  #payrollTable th.sticky-col-2,
  #payrollTable td.sticky-col-2{
    position:sticky;
    left:70px;
    z-index:6;
    background:#fff;
  }

  #payrollTable th.sticky-col-3,
  #payrollTable td.sticky-col-3{
    position:sticky;
    left:190px;
    z-index:6;
    background:#fff;
  }

  #payrollTable th.sticky-col-4,
  #payrollTable td.sticky-col-4{
    position:sticky;
    left:370px;
    z-index:6;
    background:#fff;
  }

  #payrollTable thead .sticky-col-1,
  #payrollTable thead .sticky-col-2,
  #payrollTable thead .sticky-col-3,
  #payrollTable thead .sticky-col-4{
    z-index:8;
    background:#f1f5f9;
  }

  #payrollTable .col-no{
    width:70px;
    min-width:70px;
    text-align:center;
  }

  #payrollTable .col-id{
    width:120px;
    min-width:120px;
  }

  #payrollTable .col-acct{
    width:180px;
    min-width:180px;
  }

  #payrollTable .col-name{
    width:320px;
    min-width:320px;
    text-align:left !important;
  }

  #payrollTable .money-col{
    min-width:160px;
    text-align:right !important;
  }

  #payrollTable td.sticky-col-1,
  #payrollTable td.sticky-col-2,
  #payrollTable td.sticky-col-3,
  #payrollTable td.sticky-col-4{
    box-shadow:1px 0 0 rgba(15,23,42,.06);
  }

  #payrollTable .employee-name{
    display:block;
    white-space:normal !important;
    word-break:break-word;
    text-align:left;
    font-weight:600;
    line-height:1.3;
  }

  #payrollTable .cell-value{
    display:block;
    white-space:nowrap;
  }

  #payrollTable .money-value{
    display:block;
    text-align:right;
    white-space:nowrap;
    font-variant-numeric:tabular-nums;
  }

  #payrollTable tbody tr:nth-child(even) td{
    background:#fcfcfd;
  }

  #payrollTable tbody tr:hover td{
    background:#f8fafc;
  }

  #payrollTable tbody tr:hover td.sticky-col-1,
  #payrollTable tbody tr:hover td.sticky-col-2,
  #payrollTable tbody tr:hover td.sticky-col-3,
  #payrollTable tbody tr:hover td.sticky-col-4{
    background:#f8fafc;
  }

  #payroll tbody tr.total-row td{
    font-weight:700;
    background:#fff;
    border-top:2px solid rgba(15,23,42,.12);
  }

  #payroll tbody tr.total-row td.sticky-col-1,
  #payroll tbody tr.total-row td.sticky-col-2,
  #payroll tbody tr.total-row td.sticky-col-3,
  #payroll tbody tr.total-row td.sticky-col-4{
    background:#fff;
  }

.expense-summary{
  margin-top:6px;
  border-top:1px solid rgba(15,23,42,.08);
  padding-top:4px;
}

.expense-row{
  display:flex;
  justify-content:space-between;
  gap:8px;
  padding:2px 0;
  font-weight:600;
  font-size:12px;
  line-height:1.2;
}

.expense-row .amount{
  min-width:110px;
  text-align:right;
  font-variant-numeric:tabular-nums;
}

  @media (max-width: 991.98px){
    #payroll .card-header{
      align-items:stretch !important;
    }

    #payrollSearch{
      width:100%;
    }
  }

  @media (max-width: 767.98px){
    #payroll .dt-bottom{
      grid-template-columns:1fr;
      gap:.65rem;
    }

    #payroll .dt-footer__length,
    #payroll .dt-footer__info,
    #payroll .dt-footer__paginate{
      justify-self:stretch;
    }

    #payroll .dt-footer__info{
      text-align:left;
      white-space:normal;
    }

    #payroll .dt-footer__paginate{
      justify-self:start;
      flex-wrap:wrap;
    }

    #payrollTable th.sticky-col-1,
    #payrollTable td.sticky-col-1,
    #payrollTable th.sticky-col-2,
    #payrollTable td.sticky-col-2,
    #payrollTable th.sticky-col-3,
    #payrollTable td.sticky-col-3,
    #payrollTable th.sticky-col-4,
    #payrollTable td.sticky-col-4{
      position:static;
      left:auto;
      box-shadow:none;
    }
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

        <button class="btn btn-outline-primary btn-sm px-3 fw-semibold" id="btnUbReplenishmentSettings" type="button">
          <i class="bi bi-gear"></i> UB Settings
        </button>
        <button class="btn btn-outline-primary btn-sm px-3 fw-semibold" id="btnPayrollLetterSettings" type="button">
          <i class="bi bi-envelope-paper"></i> Letter Settings
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrintPage" type="button">
          <i class="bi bi-printer"></i> Print All
        </button>

        <div class="btn-group" id="payrollDownloadGroup">
          <button class="btn btn-warning btn-sm px-3 fw-semibold dropdown-toggle" type="button"
                  data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <li>
              <button class="dropdown-item" id="btnDownload" type="button">
                <i class="bi bi-filetype-csv me-2"></i>Payroll CSV
              </button>
            </li>
            <li>
              <button class="dropdown-item" id="btnDownloadUbReplenishment" type="button">
                <i class="bi bi-file-earmark-spreadsheet me-2"></i>UB Replenishment XLSX
              </button>
            </li>
            <li><a class="dropdown-item" id="btnDownloadPayrollLetter" href="#"><i class="bi bi-file-earmark-excel me-2"></i>Payroll Approval Letter XLSX</a></li>
            <li><a class="dropdown-item" id="btnDownloadPayrollLetterPdf" href="#"><i class="bi bi-filetype-pdf me-2"></i>Payroll Approval Letter PDF</a></li>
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

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Coverage Type</label>
            <select class="form-select" id="filterCoverageType">
              <option value="cutoff">Regular Cutoff</option>
              <option value="weekly">Weekly</option>
              <option value="custom">Custom Date Range</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Available Payroll Run</label>
            <select class="form-select" id="filterCoverageRun">
              <option value="">Manual Selection</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6 payroll-coverage-range">
            <label class="form-label fw-semibold mb-1">Coverage From</label>
            <input type="date" class="form-control" id="filterCoverageFrom">
          </div>

          <div class="col-lg-2 col-md-6 payroll-coverage-range">
            <label class="form-label fw-semibold mb-1">Coverage To</label>
            <input type="date" class="form-control" id="filterCoverageTo">
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="filterOnHold">
            </div>
          </div>

          <div class="col-12 mt-2">
            <small class="text-muted" id="payrollCoverageRunNote">
              <i class="bi bi-info-circle me-1"></i>Selecting the available released payroll coverage...
            </small>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0" id="payrollTable">
              <thead>
                <tr>
                  <th class="sticky-col-1 col-no">No.</th>
                  <th class="sticky-col-2 col-id">ID</th>
                  <th class="sticky-col-3 col-acct">Acct #</th>
                  <th class="sticky-col-4 col-name">Name</th>
                  <th class="money-col text-end">Salary</th>
                  <th class="money-col text-end">Total Deduction</th>
                  <th class="money-col text-end">Total</th>
                </tr>
              </thead>
              <tbody></tbody>
              <tfoot></tfoot>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="payrollTable"></div>
      </div>

      <div class="expense-summary" id="expenseSummary" style="display:none;"></div>

    </div>
  </div>

</div>

<div class="modal fade" id="ubReplenishmentSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="ubReplenishmentSettingsForm">
      @csrf
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="fw-semibold mb-1">UB Replenishment Settings</h5>
          <small class="text-muted">Configure the official company heading, four signatory blocks, and optional hold-salary row.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label fw-semibold">Company Name</label>
            <input class="form-control" name="company_name" required maxlength="255">
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Prepared By Name</label>
            <input class="form-control" name="prepared_by_name" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Prepared By Position</label>
            <input class="form-control" name="prepared_by_position" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Released By Name</label>
            <input class="form-control" name="released_by_name" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Released By Position</label>
            <input class="form-control" name="released_by_position" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Reviewed By Name</label>
            <input class="form-control" name="reviewed_by_name" maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Reviewed By Position</label>
            <input class="form-control" name="reviewed_by_position" maxlength="255">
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
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" name="show_hold_salary_row" value="1" id="ubShowHoldSalaryRow">
              <label class="form-check-label" for="ubShowHoldSalaryRow">Show the ADGI Hold Salary row in print and Excel</label>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4" id="btnSaveUbReplenishmentSettings">
          <i class="bi bi-check-circle me-1"></i> Save Settings
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="payrollLetterSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><form class="modal-content" id="payrollLetterSettingsForm" enctype="multipart/form-data">
    @csrf
    <div class="modal-header"><h5 class="modal-title">Payroll Approval Letter Settings</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><div id="payrollLetterSettingsErrors" class="alert alert-danger d-none"></div>
      <div class="mb-3"><label class="form-label fw-semibold">Settings Scope</label><div><label class="me-3"><input type="radio" name="letter_settings_scope" value="global" checked> Global</label><label><input type="radio" name="letter_settings_scope" value="branch"> Branch</label></div></div>
      <div class="mb-3 d-none" id="payrollLetterBranchWrap"><label class="form-label">Branch</label><select class="form-select" id="payrollLetterBranch" name="branch_id"><option value="">Select Branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></div>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Company Name</label><input class="form-control" name="company_name" id="letterSettingCompanyName"></div><div class="col-md-6"><label class="form-label">Recipient / To</label><input class="form-control" name="recipient" id="letterSettingRecipient"></div>
        <div class="col-12"><label class="form-label">Subject Template</label><input class="form-control" name="subject" id="letterSettingSubject"><small class="text-muted">Placeholders: {company_name}, {period}, {month}, {year}, {date}, {coverage_from}, {coverage_to}</small></div>
        <div class="col-12"><label class="form-label">Opening / Body Text</label><textarea class="form-control" name="body" id="letterSettingBody" rows="3"></textarea></div><div class="col-12"><label class="form-label">Closing Text</label><textarea class="form-control" name="closing" id="letterSettingClosing" rows="2"></textarea></div>
        <div class="col-md-3"><label class="form-label">Bank Payment Label / Thru</label><input class="form-control" name="bank_payment_label" id="letterSettingBankLabel"></div><div class="col-md-3"><label class="form-label">Address</label><input class="form-control" name="address" id="letterSettingAddress"></div><div class="col-md-3"><label class="form-label">Contact Number</label><input class="form-control" name="contact_number" id="letterSettingContact"></div><div class="col-md-3"><label class="form-label">Email</label><input class="form-control" type="email" name="email" id="letterSettingEmail"></div>
        <div class="col-12"><label class="form-label">Logo</label><div id="payrollLetterLogoPreview" class="mb-2"></div><input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/gif"></div>
        @foreach(['prepared','reviewed','approved'] as $signatory)<div class="col-12"><hr><h6>{{ ucfirst($signatory) }} Signatory</h6></div><div class="col-md-4"><label class="form-label">Label</label><input class="form-control" name="{{ $signatory }}_by_label"></div><div class="col-md-4"><label class="form-label">Name</label><input class="form-control" name="{{ $signatory }}_by_name"></div><div class="col-md-4"><label class="form-label">Position</label><input class="form-control" name="{{ $signatory }}_by_position"></div>@endforeach
        <div class="col-md-3"><label><input type="hidden" name="show_logo" value="0"><input type="checkbox" name="show_logo" value="1" id="letterSettingShowLogo"> Show Logo</label></div><div class="col-md-3"><label><input type="hidden" name="show_address" value="0"><input type="checkbox" name="show_address" value="1" id="letterSettingShowAddress"> Show Address</label></div><div class="col-md-3"><label><input type="hidden" name="show_email" value="0"><input type="checkbox" name="show_email" value="1" id="letterSettingShowEmail"> Show Email</label></div>
      </div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="btnSavePayrollLetterSettings" type="submit">Save Settings</button></div>
  </form></div>
</div>
@endsection

@push('scripts')
<script>
    window.pageConfig = {
        routes: {
            periods: @json(route('report.payroll.periods')),
            coverageRuns: @json(route('report.payroll.coverage-runs')),
            list: @json(route('report.payroll.list')),
            download: @json(route('report.payroll.download')),
            downloadPayrollLetter: @json(route('report.payroll.download-payroll-letter')),
            downloadPayrollLetterPdf: @json(route('report.payroll.download-payroll-letter-pdf')),
            downloadUbReplenishment: @json(route('report.payroll.download-ub-replenishment')),
            printUbReplenishment: @json(route('report.payroll.print-ub-replenishment')),
            ubSettings: @json(route('report.payroll.ub-replenishment-settings')),
            saveUbSettings: @json(route('report.payroll.ub-replenishment-settings.save')),
            letterSettings: @json(route('report.payroll.payroll-letter-settings')),
            saveLetterSettings: @json(route('report.payroll.payroll-letter-settings.save'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report payroll view') ?? false),
            download: @json(auth()->user()?->can('report download payroll view') ?? false),
            manageUbSettings: @json(auth()->user()?->can('report payroll ub replenishment settings manage') ?? false),
            manageLetterSettings: @json(auth()->user()?->can('report payroll letter settings manage') ?? false)
        }
    };
</script>
<script src="{{ asset('js/report/payroll.js') }}"></script>
@endpush
