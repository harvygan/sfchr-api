@extends('layouts.app')

@section('title', 'Generate Other Benefits')

@push('styles')
<style>
  #obSearch{ width:280px; }

  .employee-pill{
    display:inline-flex;
    align-items:center;
    justify-content:flex-start;
    gap:.4rem;
    width:230px;
    max-width:230px;
    border:none;
    background:#eef2ff;
    color:#3730a3;
    padding:.55rem .8rem;
    border-radius:999px;
    font-weight:600;
    transition:all .15s ease;
    cursor:pointer;
    text-align:left;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
  }

  .employee-pill:hover{
    background:#e0e7ff;
    transform:translateY(-1px);
  }

  .value-pill{
    display:inline-flex;
    align-items:center;
    justify-content:flex-end;
    min-width:88px;
    padding:.35rem .7rem;
    border-radius:999px;
    background:#f8fafc;
    border:1px solid #e2e8f0;
    font-weight:600;
  }

  .table-scroll{ overflow-x:auto; }
  .table-scroll table{ min-width:900px; }
  .ob-filter-card .form-label{ font-size:.83rem; }
  .benefit-modal-title-name{ font-size:1.5rem; font-weight:700; color:#0f172a; }

  @media (max-width: 991.98px){
    .employee-pill{
      width:200px;
      max-width:200px;
    }
  }
</style>
@endpush

@section('content')
<div id="otherbenefits" role="tabpanel" class="page-section">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Generate Other Benefits</h5>
        <small class="text-muted">Legacy PS flow: generate batch or click an employee name to generate one employee only.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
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

        <input type="text" id="obSearch" class="form-control form-control-sm table-search" placeholder="Search...">
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters ob-filter-card mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-md-3">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="obBranch" class="form-select">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="obDept" class="form-select">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-md-2">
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

          <div class="col-md-1">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="obYear" class="form-select">
              @for($i = $yNow; $i >= $yNow - 15; $i--)
                <option value="{{ $i }}" @selected($i === $yNow)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="col-md-2">
            <label class="form-label fw-semibold mb-1">Type</label>
            <select id="obType" class="form-select">
              <option value="bonus">Bonus</option>
              <option value="13th">13th Month Pay</option>
              <option value="14th">14th Month Pay</option>
            </select>
          </div>

          <div class="col-md-1">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check d-flex align-items-center" style="height:38px;">
              <input class="form-check-input" type="checkbox" id="obOnHold" value="1">
              <label class="form-check-label ms-2" for="obOnHold">Yes</label>
            </div>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="obTable">
            <thead class="table-light text-uppercase small"></thead>
            <tbody></tbody>
          </table>
        </div>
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
          <div class="col-md-4">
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
          <div class="col-md-6">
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
          <div class="col-md-6">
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
          <div class="col-md-6">
            <label class="form-label fw-semibold mb-2">Extra bonus</label>
            <div class="d-flex gap-2 align-items-center">
              <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="obBonusEnabled">
                <label class="form-check-label" for="obBonusEnabled">+ Bonus</label>
              </div>
              <input type="number" step="0.01" min="0" id="obBonusAmount" class="form-control" value="0.00" disabled>
            </div>
          </div>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-md-6">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="obWithTax">
              <label class="form-check-label" for="obWithTax">Withholding Tax</label>
            </div>
          </div>
          <div class="col-md-6 d-grid">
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