@extends('layouts.app')

@section('title', 'Generate Other Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/transaction/payroll/other_benefits.css') }}">
@endpush

@section('content')
<div id="otherbenefits" role="tabpanel" class="page-section">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Generate Other Benefits</h5>
        <small class="text-muted">Generate batch or click an employee name to generate one employee only.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end ob-toolbar">
        @can('create payroll other benefits')
        <button class="btn btn-warning" type="button" id="btnOpenOtherBenefitsGenerate">
          <i class="bi bi-lightning-charge"></i> Generate
        </button>
        @endcan

        @can('download payroll other benefits')
        <div class="btn-group">
          <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><button class="dropdown-item btnObDownload" type="button" data-type="csv">CSV</button></li>
            <li><button class="dropdown-item btnObDownload" type="button" data-type="xls">XLS</button></li>
            <li><button class="dropdown-item btnObDownload" type="button" data-type="word">Word</button></li>
            <li><button class="dropdown-item btnObDownload" type="button" data-type="pdf">PDF</button></li>
          </ul>
        </div>
        @endcan

        @can('print payroll other benefits')
        <button class="btn btn-success" type="button" id="btnObPrint">
          <i class="bi bi-printer"></i> Print
        </button>
        @endcan

        <input type="text" id="obSearch" class="form-control form-control-sm table-search" placeholder="Search employee...">
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters ob-filter-card mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-xl-2 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="obBranch" class="form-select">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-xl-3 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="obDept" class="form-select">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select id="obMonth" class="form-select">
              @php
                $months = [
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ];
                $mNow = (int) date('n');
                $yNow = (int) date('Y');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 ob-filter-col-year">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="obYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6">
            <label class="form-label fw-semibold mb-1">Type</label>
            <select id="obType" class="form-select">
              <option value="bonus">Bonus</option>
              <option value="13th">13th Month Pay</option>
              <option value="14th">14th Month Pay</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6">
            <label class="form-label fw-semibold mb-1">Payroll Schedule</label>
            <select id="obCoverageType" class="form-select">
              <option value="cutoff">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select id="obCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-xl-1 col-lg-2 col-md-4 col-sm-6 ob-filter-col-hold">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check ob-filter-check">
              <input class="form-check-input" type="checkbox" id="obOnHold" value="1">
              <label class="form-check-label ms-2" for="obOnHold">Yes</label>
            </div>
          </div>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 otherBenefitsTable" id="obTable">
              <thead class="table-light text-uppercase small"></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="obTable"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="otherBenefitsGenerateModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0" id="otherBenefitsGenerateModalTitle">Generate Other Benefits</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <input type="hidden" id="obGenerateEmployeeId">

        <div id="obSingleEmployeeWrap" class="text-center mb-3" style="display:none;">
          <div class="benefit-modal-title-name" id="obSingleEmployeeName"></div>
        </div>

        <div id="obBatchScopeWrap">
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label fw-semibold mb-1">Branch</label>
              <select id="obGenBranch" class="form-select">
                <option value="">All Branch</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold mb-1">Department</label>
              <select id="obGenDept" class="form-select">
                <option value="">All Department</option>
              </select>
            </div>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select id="obGenMonth" class="form-select">
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="obGenYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold mb-1">Payroll Schedule</label>
            <select id="obGenCoverageType" class="form-select">
              <option value="cutoff">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select id="obGenCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-1">Type</label>
            <select id="obGenType" class="form-select">
              <option value="bonus">Bonus</option>
              <option value="13th">13th Month Pay</option>
              <option value="14th">14th Month Pay</option>
            </select>
          </div>
        </div>

        <div id="obStatusScopeWrap" class="row g-3 mb-3">
          <div class="col-md-6">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="obForRegular" checked>
              <label class="form-check-label" for="obForRegular">For Regular</label>
            </div>
          </div>
          <div class="col-md-6">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="obForProbationary">
              <label class="form-check-label" for="obForProbationary">For Probationary</label>
            </div>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6" id="obBaseOnWrap">
            <label class="form-label fw-semibold mb-2">Base on</label>
            <div class="d-flex flex-wrap gap-3">
              <div class="form-check">
                <input class="form-check-input" type="radio" name="obBaseOn" id="obBaseFull" value="full" checked>
                <label class="form-check-label" for="obBaseFull">Full Basic Salary</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="obBaseOn" id="obBaseHalf" value="half">
                <label class="form-check-label" for="obBaseHalf">Half Basic Salary</label>
              </div>
            </div>
          </div>
          <div class="col-md-6" id="obBonusAmountWrap">
            <label class="form-label fw-semibold mb-2" for="obBonusAmount">Bonus amount per employee</label>
            <input type="number" step="0.01" min="0" id="obBonusAmount" class="form-control" value="0.00">
          </div>
          <div class="col-md-6" id="obSalaryBenefitAmountWrap" style="display:none;">
            <label class="form-label fw-semibold mb-2" for="obSalaryBenefitAmount">Amount for this employee</label>
            <input type="number" step="0.01" min="0" id="obSalaryBenefitAmount" class="form-control" value="0.00">
          </div>
        </div>

        <div class="alert alert-info py-2" id="obBenefitCalculationNote" role="status"></div>

        <div class="row g-3 align-items-end">
          <div class="col-md-4">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="obWithTax">
              <label class="form-check-label" for="obWithTax">Withholding Tax</label>
            </div>
          </div>
          <div class="col-md-4 d-grid">
            <button type="button" class="btn btn-primary" id="btnStoreOtherBenefits">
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
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.payroll.other_benefits.index')),
        branches: @json(route('transaction.payroll.other_benefits.branches')),
        departments: @json(route('transaction.payroll.other_benefits.departments')),
        load: @json(route('transaction.payroll.other_benefits.load')),
        previewAmount: @json(route('transaction.payroll.other_benefits.preview-amount')),
        store: @json(route('transaction.payroll.other_benefits.store')),
        downloadBase: @json(route('transaction.payroll.other_benefits.download', 'TYPE')),
        print: @json(route('transaction.payroll.other_benefits.print'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view payroll other benefits') ?? false),
        create: @json(auth()->user()?->can('create payroll other benefits') ?? false),
        edit: false,
        delete: false,
        download: @json(auth()->user()?->can('download payroll other benefits') ?? false)
    }
};
</script>
<script src="{{ asset('js/transaction/payroll/other_benefits.js') }}"></script>
@endpush
