@extends('layouts.app')

@section('title', 'Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #deduction .card-header .btn{
    height: 38px; padding: 0 14px; white-space: nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #deductionSearch{ height: 38px; }

  #DeductionsTable{ width: 100% !important; margin: 0 !important; }
  #DeductionsTable th, #DeductionsTable td{ white-space: nowrap; vertical-align: middle; }

  #deductionModal .modal-dialog { max-width: 600px; }
  #deductionModal .modal-content{ border-radius: 12px; }

  #contributionModal .modal-dialog { max-width: 1100px; }
  #contributionModal .modal-content{ border-radius: 12px; }
  #contributionModal .modal-body{ max-height: 70vh; overflow: auto; }

  #contributionSSSModal .modal-dialog { max-width: 1200px; }
  #contributionSSSModal .modal-content{ border-radius: 12px; }
  #contributionSSSModal .modal-body{ max-height: 70vh; overflow: auto; }

  .contri-input{
    height: 34px; font-size: 13px; padding: 4px 10px;
    text-align: right; font-variant-numeric: tabular-nums;
  }
  .contri-input::placeholder{ text-align:right; }

  #contributionTaxModal input.form-control{
    text-align: right; font-variant-numeric: tabular-nums;
  }

  .btn-action-sm{
    width: 34px; height: 34px; padding: 0;
    display:inline-flex; align-items:center; justify-content:center;
  }

  .tax-input{
    height: 34px;
    font-size: 13px;
    padding: 4px 10px;
    text-align: right;
    font-variant-numeric: tabular-nums;
  }

  .sss-input{
    height: 34px;
    font-size: 13px;
    padding: 4px 10px;
    text-align: right;
    font-variant-numeric: tabular-nums;
  }
  .sss-input::placeholder{
    text-align: right;
  }
</style>
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')

@can('view deduction')
<div id="deduction" class="page-section setup-core-pagination-page">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0 fw-semibold">Obligatory Deductions</h5>
        <small class="text-muted">Manage employee deductions and contributions</small>
      </div>

      <div class="d-flex align-items-center">
        <input type="text" id="deductionSearch" class="form-control form-control-sm me-2 table-search"
               placeholder="Search deductions..." style="width: 250px;">

        @can('create deduction')
        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openDeductionModal()">
          <i class="fas fa-plus me-1"></i> New Deduction
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="DeductionsTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="180">Code</th>
              <th>Deduction</th>
              <th width="160">Contribution</th>
              <th width="120" class="text-center">Obligatory</th>
              <th width="120" class="text-center">Taxable</th>
              <th width="120" class="text-center">SSS Con.</th>
              <th width="160" class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="DeductionsTable" data-page-window="adjacent"></div>
    </div>

  </div>
</div>
@else
  <div class="alert alert-danger mb-0">
    You don’t have permission to view this page.
  </div>
@endcan

<!-- =========================
     DEDUCTION MODAL (ADD/EDIT)
========================== -->
<div class="modal fade" id="deductionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="DeductionForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-minus-circle me-2 text-primary"></i>
            <span id="DeductionModalTitle">Add Deduction</span>
          </h5>
          <small class="text-muted">Fill in the deduction information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Code</label>
            <input type="text" class="form-control" name="code" placeholder="e.g. Phil-Health" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Name</label>
            <input type="text" class="form-control" name="name" placeholder="Phil-Health Contribution" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Type</label>
            <select class="form-select" name="deductype">
              <option value="">-- Select Type --</option>
              <option value="1">Pag-IBIG</option>
              <option value="2">PhilHealth</option>
              <option value="3">SSS</option>
              <option value="4">Tax</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Group To</label>
            <select class="form-select" name="groupto">
              <option value="">-- Select Group --</option>
              <option value="1">Pag-IBIG</option>
              <option value="2">PhilHealth</option>
              <option value="3">SSS</option>
              <option value="4">Tax</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Contribution</label>
            <select class="form-select" name="contritype">
              <option value="">-- Select Contribution --</option>
              <option value="1">Monthly</option>
              <option value="2">Semi-Monthly</option>
            </select>
          </div>

          <div class="col-md-6 d-flex align-items-end">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="obligaInput" name="obliga" value="1">
              <label class="form-check-label" for="obligaInput">Obligatory?</label>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>

        @canany(['create deduction','update deduction'])
        <button type="submit" class="btn btn-primary px-4" id="DeductionModalSubmit">
          <i class="fas fa-save me-1"></i> Save Deduction
        </button>
        @else
        <button type="button" class="btn btn-primary px-4" disabled title="No permission">
          <i class="fas fa-lock me-1"></i> Save Deduction
        </button>
        @endcanany
      </div>

    </form>
  </div>
</div>

<!-- =========================
     CONTRIBUTION MODAL (1/2)
========================== -->
<div class="modal fade" id="contributionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <input type="hidden" id="contribution_id" value="">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold mb-0">Table Contribution</h5>
          <small class="text-muted">Update values; changes auto-save</small>
        </div>

        <div class="d-flex align-items-center gap-2">
          @can('create deduction table')
          <button class="btn btn-success btn-sm" type="button" onclick="createDeductionTable()">
            <i class="fas fa-plus me-1"></i> Add Row
          </button>
          @endcan

          @can('view deduction')
          <button class="btn btn-outline-success btn-sm" type="button"
                  onclick="contributionModal($('#contribution_id').val())">
            <i class="fas fa-rotate me-1"></i> Refresh
          </button>
          @endcan

          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body pt-3">
        <div class="table-responsive">
          <table class="table table-bordered align-middle mb-0" id="contriTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px">No.</th>
                <th colspan="2">Salary Range</th>
                <th>Salary Base</th>
                <th>Ee Share</th>
                <th>Er Share</th>
                <th>Monthly Premium</th>
                <th style="width:90px" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody id="contributionTableBody"></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer border-0">
        <button class="btn btn-light border" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- =========================
     SSS MODAL
========================== -->
<div class="modal fade" id="contributionSSSModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <input type="hidden" id="sss_contribution_id" value="">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold mb-0">SSS Contribution Table</h5>
          <small class="text-muted">Update values; total is computed on screen only</small>
        </div>

        <div class="d-flex align-items-center gap-2">
          @can('create sss table')
          <button class="btn btn-success btn-sm" type="button" onclick="createSSSDeductionTable()">
            <i class="fas fa-plus me-1"></i> Add Row
          </button>
          @endcan

          @can('view sss table')
          <button class="btn btn-outline-success btn-sm" type="button"
                  onclick="contributionSSSModal($('#sss_contribution_id').val())">
            <i class="fas fa-rotate me-1"></i> Refresh
          </button>
          @endcan

          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body pt-3">
        <div class="table-responsive">
          <table class="table table-bordered align-middle mb-0" id="sssTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px">No.</th>
                <th style="min-width:160px">Compensation From</th>
                <th style="min-width:160px">Compensation To</th>
                <th style="min-width:150px">Monthly Salary Credit</th>
                <th style="min-width:140px">ER</th>
                <th style="min-width:140px">EE</th>
                <th style="min-width:160px">Total</th>
                <th style="width:90px" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody id="sssContributionTableBody"></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer border-0">
        <button class="btn btn-light border" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- =========================
     CONTRIBUTION (TAX) MODAL (4)
========================== -->
<div class="modal fade" id="contributionTaxModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" id="deduction_id_table">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-table me-2 text-warning"></i>
            Table Contribution (Tax)
          </h5>
          <small class="text-muted">Update values; changes auto-save</small>
        </div>

        <div class="d-flex align-items-center gap-2">
          @can('add exemption')
          <button class="btn btn-success btn-sm" type="button" onclick="window.createExemptionStatus()">
            <i class="fas fa-plus me-1"></i> Exemption/Status
          </button>
          @endcan

          @can('create bracket')
          <button class="btn btn-success btn-sm" type="button" onclick="window.CreateBracket()">
            <i class="fas fa-plus me-1"></i> Add Bracket
          </button>
          @endcan

          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body pt-3">
        <div class="table-responsive mb-3">
          <table class="table table-bordered align-middle" id="contribution-table"></table>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered align-middle" id="salary-bracket-table">
            <thead class="table-light text-uppercase small"><tr></tr></thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer border-0">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>

    </div>
  </div>
</div>
@endsection

@section('scripts')
<script>
  window.deductionPermissions = {
    viewDeduction: @json(auth()->user()?->can('view deduction')),
    createDeduction: @json(auth()->user()?->can('create deduction')),
    updateDeduction: @json(auth()->user()?->can('update deduction')),
    deleteDeduction: @json(auth()->user()?->can('delete deduction')),
    updateContributionDeduction: @json(auth()->user()?->can('update contribution deduction')),

    createDeductionTable: @json(auth()->user()?->can('create deduction table')),
    updateDeductionTable: @json(auth()->user()?->can('update deduction table')),
    deleteDeductionTable: @json(auth()->user()?->can('delete deduction table')),

    viewDeductionArray: @json(auth()->user()?->can('view deduction array')),
    addExemption: @json(auth()->user()?->can('add exemption')),
    createBracket: @json(auth()->user()?->can('create bracket')),
    updateBracket: @json(auth()->user()?->can('update bracket')),
    updateSalary: @json(auth()->user()?->can('update salary')),

    viewSSSTable: @json(auth()->user()?->can('view sss table')),
    createSSSTable: @json(auth()->user()?->can('create sss table')),
    updateSSSTable: @json(auth()->user()?->can('update sss table')),
    deleteSSSTable: @json(auth()->user()?->can('delete sss table')),
  };

  window.deductionRoutes = {
    loadDeduction: "{{ route('setup.deduction.load-deduction') }}",
    createDeduction: "{{ route('setup.deduction.create-deduction') }}",
    updateDeduction: "{{ route('setup.deduction.update-deduction') }}",
    deleteDeduction: "{{ route('setup.deduction.delete-deduction') }}",

    updateContributionDeduction: "{{ route('setup.compensation.update-contribution-deduction') }}",

    loadContributionTable: "{{ route('setup.compensation.create-load-deduction') }}",
    createDeductionTable: "{{ route('setup.compensation.create-deduction-table') }}",
    updateDeductionTable: "{{ route('setup.deduction.update-deduction-table') }}",
    deleteDeductionTable: "{{ route('setup.deduction.delete-deduction-table') }}",

    loadSssTable: "{{ route('setup.deduction.load-sss-deduction-table') }}",
    createSssTable: "{{ route('setup.deduction.create-sss-deduction-table') }}",
    updateSssTable: "{{ route('setup.deduction.update-sss-deduction-table') }}",
    deleteSssTable: "{{ route('setup.deduction.delete-sss-deduction-table') }}",

    createExemptionStatus: "{{ route('setup.compensation.post-create-exemption-status') }}",
    updateExemptionStatus: "{{ route('setup.compensation.update-exemption-status') }}",
    createBracket: "{{ route('setup.compensation.create-bracket') }}",
    updateBracket: "{{ route('setup.compensation.update-bracket') }}",
    updateSalary: "{{ route('setup.compensation.update-salary') }}",
    loadDeductionArray: "{{ route('setup.compensation.post-load-deduction-array') }}",
    loadDeductionArrayBracket: "{{ route('setup.compensation.post-load-deduction-array-bracket') }}"
  };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/deduction.js') }}"></script>
@endsection
