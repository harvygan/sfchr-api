{{-- /resources/views/pages/transaction/payroll/salary.blade.php --}}
@extends('layouts.app')

@section('title', 'Generate Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/payroll/salary.css') }}?v={{ filemtime(public_path('assets/css/transaction/payroll/salary.css')) }}">
@endpush

@section('content')
@php
  $months = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
  $mNow = (int) date('n');
  $yNow = (int) date('Y');

  $canViewPayrollSalary = auth()->user()?->can('transaction payroll salary') ?? false;
  $canCreatePayrollSalary = auth()->user()?->can('transaction payroll salary generate') ?? false;
  $canDeletePayrollSalary = auth()->user()?->can('transaction payroll salary delete') ?? false;
  $canDownloadPayrollSalary = auth()->user()?->can('transaction payroll salary download') ?? false;
@endphp

<div id="payrollsalary" role="tabpanel" class="page-section">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Generate Salary</h5>
        <small class="text-muted">Payroll rows auto-load when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end payroll-toolbar">
        <button class="btn btn-warning" type="button" id="btnOpenSalaryGenerateModal">
          <i class="bi bi-lightning-charge"></i> Generate
        </button>

        <div class="btn-group">
          <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" id="btnSalaryDownload">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><button class="dropdown-item btn-salary-download" type="button" data-type="csv">CSV</button></li>
            <li><button class="dropdown-item btn-salary-download" type="button" data-type="xls">XLS</button></li>
            <li><button class="dropdown-item btn-salary-download" type="button" data-type="word">Word</button></li>
            <li><button class="dropdown-item btn-salary-download" type="button" data-type="pdf">PDF</button></li>
          </ul>
        </div>

        <button class="btn btn-success" type="button" id="btnSalaryPrint">
          <i class="bi bi-printer"></i> Print
        </button>

        <input
          type="text"
          id="paySalarySearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters payroll-page-filters">
        <div class="row g-3 align-items-end">
          <div class="col-xl-2 col-lg-4 col-md-6 payroll-filter-col payroll-filter-col-branch">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="payBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}" data-account-filter-enabled="{{ $branch->account_filter_enabled ? 1 : 0 }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-3 col-lg-4 col-md-6 payroll-filter-col payroll-filter-col-department">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="payDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6 payroll-filter-col d-none" id="payAccountFilter">
            <label class="form-label fw-semibold mb-1">Account</label>
            <select id="payAccountGroup" class="form-select">
              <option value="">Select All</option>
              @foreach(($accountGroups ?? []) as $accountGroup)
                <option value="{{ $accountGroup->code }}">{{ $accountGroup->code }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6 payroll-filter-col payroll-filter-col-month">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select id="payMonth" class="form-select">
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 payroll-filter-col payroll-filter-col-year">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="payYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 payroll-filter-col payroll-filter-col-cutoff">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select id="payCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 payroll-filter-col">
            <label class="form-label fw-semibold mb-1">Coverage Type</label>
            <select id="payCoverageType" class="form-select">
              <option value="cutoff">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 payroll-filter-col pay-coverage-range">
            <label class="form-label fw-semibold mb-1">Coverage From</label>
            <input type="date" id="payCoverageFrom" class="form-control">
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 payroll-filter-col pay-coverage-range">
            <label class="form-label fw-semibold mb-1">Coverage To</label>
            <input type="date" id="payCoverageTo" class="form-control">
          </div>

          <div class="col-xl-1 col-lg-2 col-md-4 col-sm-6 payroll-filter-col payroll-filter-col-hold">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check payroll-filter-check">
              <input class="form-check-input" type="checkbox" id="payOnHold" value="1">
              <label class="form-check-label ms-2" for="payOnHold">Yes</label>
            </div>
          </div>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 payrollSalaryTable" id="salaryTable">
              <thead></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="salaryTable"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryGenerateModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0" id="salaryGenerateModalTitle">Generate Payroll</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <input type="hidden" id="genEmployeeId">

        <div class="alert alert-info d-flex gap-2 align-items-start" role="alert">
          <i class="bi bi-shield-lock-fill mt-1"></i>
          <div>
            <strong>Draft payroll only.</strong>
            Generating again replaces matching draft rows. Released payroll is locked and will not be changed or deleted.
          </div>
        </div>

        <div id="salaryGenerationProgress" class="salary-generation-progress mb-3" role="status" aria-live="polite" hidden>
          <div class="salary-generation-progress__visual" aria-hidden="true">
            <span class="salary-generation-progress__ring salary-generation-progress__ring--outer"></span>
            <span class="salary-generation-progress__ring salary-generation-progress__ring--inner"></span>
            <i class="bi bi-calculator-fill"></i>
          </div>

          <div class="salary-generation-progress__content">
            <div class="d-flex justify-content-between align-items-start gap-3">
              <div>
                <div class="salary-generation-progress__title" id="salaryGenerationProgressTitle">Generating payroll</div>
                <div class="salary-generation-progress__message" id="salaryGenerationProgressMessage">Preparing employee payroll records…</div>
              </div>
              <span class="salary-generation-progress__time" id="salaryGenerationElapsed">0:00</span>
            </div>

            <div class="salary-generation-progress__track mt-3" aria-hidden="true">
              <span class="salary-generation-progress__bar"></span>
            </div>

            <div class="salary-generation-progress__hint mt-2">
              Payroll is processed in small batches to avoid request timeouts. Keep this window open until generation finishes.
            </div>
          </div>
        </div>

        <div id="generateSingleEmployeeWrap" class="text-center mb-3" style="display:none;">
          <div class="fs-2 fw-bold" id="generateSingleEmployeeName"></div>
        </div>

        <div class="row g-3 mb-3" id="generateScopeFilters">
          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="genPayBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}" data-account-filter-enabled="{{ $branch->account_filter_enabled ? 1 : 0 }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="genPayDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6 d-none" id="genPayAccountFilter">
            <label class="form-label fw-semibold mb-1">Account</label>
            <select id="genPayAccountGroup" class="form-select">
              <option value="">Select All</option>
              @foreach(($accountGroups ?? []) as $accountGroup)
                <option value="{{ $accountGroup->code }}">{{ $accountGroup->code }}</option>
              @endforeach
            </select>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Coverage Type</label>
            <select id="genPayCoverageType" class="form-select">
              <option value="cutoff">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Coverage Date From</label>
            <input type="date" id="baseDateFrom" class="form-control">
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Coverage Date To</label>
            <input type="date" id="baseDateTo" class="form-control">
          </div>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-md-4">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select id="genPayMonth" class="form-select">
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-2">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="genPayYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="genPayCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-md-3 d-grid">
            <button type="button" class="btn btn-primary" id="btnStorePayrollSalary">
              <i class="bi bi-lightning-charge"></i> Generate
            </button>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0" id="salaryDetailTitle">Salary Breakdown</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-3" id="salaryDetailEmployee">Employee</div>
        <div class="small text-muted mb-3 d-none" id="salaryDetailSummary"></div>
        <div class="small bg-light rounded p-3 mb-2 d-none" id="salaryDetailCalculation"></div>
        <div class="small text-warning-emphasis bg-warning-subtle rounded p-3 mb-3 d-none" id="salaryDetailTaxNote">
          <span id="salaryDetailTaxNoteText"></span>
          <div class="small mt-2">
            References:
            <a href="https://bir-cdn.bir.gov.ph/local/pdf/RR%20No.%2011-2018.pdf" target="_blank" rel="noopener noreferrer">RR 11-2018 (withholding procedure)</a>
            · <a href="https://bir-cdn.bir.gov.ph/local/pdf/Annex%20E%20RR%2011-2018.pdf" target="_blank" rel="noopener noreferrer">Annex E (withholding table effective January 1, 2023 onward)</a>
            · <a href="https://bir-cdn.bir.gov.ph/BIR/pdf/RR%20No.%204-2025.pdf" target="_blank" rel="noopener noreferrer">RR 4-2025 (de minimis benefit updates)</a>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered salary-detail-table mb-0">
            <thead class="table-light">
              <tr>
                <th style="width:70px;">No.</th>
                <th>Title</th>
                <th style="width:190px;" class="text-end" id="salaryDetailAmountHeader">Amount</th>
              </tr>
            </thead>
            <tbody id="salaryDetailTbody">
              <tr>
                <td colspan="3" class="text-center text-muted">No detail available.</td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <th colspan="2" class="text-end" id="salaryDetailTotalLabel">Total</th>
                <th class="text-end" id="salaryDetailTotal">0.00</th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  window.pageConfig = {
    routes: {
      index: @json(route('transaction.payroll.salary.index')),
      load: @json(route('transaction.payroll.salary.load')),
      plan: @json(route('transaction.payroll.salary.plan')),
      store: @json(route('transaction.payroll.salary.store')),
      delete: @json(route('transaction.payroll.salary.delete')),
      download: @json(route('transaction.payroll.salary.download', ['type' => '__TYPE__'])),
      print: @json(route('transaction.payroll.salary.print')),
      breakdown: @json(route('transaction.payroll.salary.breakdown')),
      detail: @json(route('transaction.payroll.salary.detail'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
      view: @json($canViewPayrollSalary),
      create: @json($canCreatePayrollSalary),
      edit: false,
      delete: @json($canDeletePayrollSalary),
      download: @json($canDownloadPayrollSalary)
    }
  };
</script>
<script src="{{ asset('js/transaction/payroll/salary.js') }}?v={{ md5_file(public_path('js/transaction/payroll/salary.js')) }}"></script>
@endpush
