@extends('layouts.app')

@section('title', 'Payslip')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #payslipSearch{
    width:280px;
  }

  .ps-action-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="payslip" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payslip</h5>
        <small class="text-muted">Period-based • Secure payroll • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="payslipSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        @can('report payslip print settings manage')
          <button class="btn btn-outline-primary btn-sm px-3 fw-semibold" id="btnPayslipPrintSettings" type="button">
            <i class="bi bi-gear"></i> Print Settings
          </button>
        @endcan

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrintPage" type="button">
          <i class="bi bi-printer"></i> Print All
        </button>

        <div class="btn-group" id="payslipDownloadGroup">
          <button class="btn btn-warning btn-sm px-3 fw-semibold dropdown-toggle" id="btnDownload" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li>
              <button class="dropdown-item btn-download-payslip" type="button" data-format="csv">
                CSV Summary
              </button>
            </li>
            <li>
              <button class="dropdown-item btn-download-payslip" type="button" data-format="excel">
                Excel Template (.xlsx)
              </button>
            </li>
            <li>
              <button class="dropdown-item btn-download-payslip" type="button" data-format="word">
                Word Template (.doc)
              </button>
            </li>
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

          <div class="col-lg-2 col-md-6 payslip-coverage-range">
            <label class="form-label fw-semibold mb-1">Coverage From</label>
            <input type="date" class="form-control" id="filterCoverageFrom">
          </div>

          <div class="col-lg-2 col-md-6 payslip-coverage-range">
            <label class="form-label fw-semibold mb-1">Coverage To</label>
            <input type="date" class="form-control" id="filterCoverageTo">
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="filterOnHold">
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="payslipTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="180">Acct #</th>
                <th width="320">Name</th>
                <th width="150" class="text-end">Salary</th>
                <th width="150" class="text-end">Overtime</th>
                <th width="150" class="text-end">Benefits</th>
                <th width="160" class="text-end">Deduction</th>
                <th width="150" class="text-end">Total</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
            <tfoot>
              <tr class="total-row">
                <td></td>
                <td></td>
                <td class="text-center">TOTAL</td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td class="text-end"></td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="payslipPrintSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="payslipPrintSettingsForm">
      @csrf
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="fw-semibold mb-1">Payslip Print Settings</h5>
          <small class="text-muted">Configure printed company details and signatories.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6 d-none">
            <label class="form-label fw-semibold">Company Name</label>
            <input class="form-control" name="company_name" required>
          </div>
          <div class="col-md-6 d-none">
            <label class="form-label fw-semibold">Company Address</label>
            <input class="form-control" name="company_address">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Copy Label</label>
            <input class="form-control" name="copy_label" placeholder="OFFICE COPY">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Support Email</label>
            <input class="form-control" name="support_email" type="email">
          </div>
          <div class="col-md-8">
            <label class="form-label fw-semibold">Logo</label>
            <input type="hidden" name="logo_path">
            <div class="d-flex align-items-center gap-3 flex-wrap">
              <div class="border rounded p-2 bg-light" style="width:86px;height:70px;display:flex;align-items:center;justify-content:center;">
                <img id="payslipLogoPreview" src="" alt="Payslip Logo" style="max-width:70px;max-height:54px;object-fit:contain;">
              </div>
              <div class="flex-grow-1">
                <input class="form-control" type="file" name="logo_file" id="payslipLogoFile" accept="image/png,image/jpeg,image/webp">
                <small class="text-muted d-block mt-1">Upload PNG, JPG, or WEBP. Current default uses the existing DGI logo.</small>
                <small class="text-muted" id="payslipCurrentLogoName"></small>
              </div>
            </div>
          </div>
          <div class="col-md-4 d-flex align-items-end">
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="show_logo" value="1" id="payslipShowLogo">
              <label class="form-check-label" for="payslipShowLogo">Show Logo</label>
            </div>
          </div>
          <div class="col-12"><hr class="my-1"></div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Prepared By Name</label>
            <input class="form-control" name="prepared_by_name">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Prepared By Position</label>
            <input class="form-control" name="prepared_by_position">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Approved By Name</label>
            <input class="form-control" name="approved_by_name">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Approved By Position</label>
            <input class="form-control" name="approved_by_position">
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="btnSavePayslipPrintSettings">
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
            periods: @json(route('report.payslip.periods')),
            list: @json(route('report.payslip.list')),
            download: @json(route('report.payslip.download')),
            downloadExcel: @json(route('report.payslip.downloadExcel')),
            downloadWord: @json(route('report.payslip.downloadWord')),
            print: @json(route('report.payslip.print', ['employeeId' => '__EMPLOYEE_ID__'])),
            printAll: @json(route('report.payslip.printAll')),
            printSettings: @json(route('report.payslip.settings')),
            savePrintSettings: @json(route('report.payslip.settings.save'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report payslip view') ?? false),
            download: @json(auth()->user()?->can('report download payslip view') ?? false),
            managePrintSettings: @json(auth()->user()?->can('report payslip print settings manage') ?? false)
        }
    };
</script>
<script src="{{ asset('js/report/payslip.js') }}?v={{ filemtime(public_path('js/report/payslip.js')) }}"></script>
@endpush
