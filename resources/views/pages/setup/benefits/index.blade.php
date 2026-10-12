@extends('layouts.app')

@section('title', 'Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')
<!-- =========================
     BENEFITS
========================== -->
<div id="benefits" class="page-section setup-core-pagination-page">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0 fw-semibold">Benefits</h5>
        <small class="text-muted">Manage employee benefits and contribution settings</small>
      </div>

      <div class="d-flex align-items-center">
        <input type="text" id="benefitSearch" class="form-control form-control-sm me-2 table-search"
               placeholder="Search benefits..." style="width: 250px;">

        @can('create benefit')
        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openBenefitModal()">
          <i class="fas fa-plus me-1"></i> New Benefit
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="BenefitTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="180">Code</th>
              <th>Benefit</th>
              <th width="180">Computation Type</th>
              <th width="180" class="text-center">Contribution Included</th>
              <th width="120" class="text-center">Taxable</th>
              <th width="120" class="text-center">SSS Con.</th>
              <th width="160" class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="BenefitTable" data-page-window="adjacent"></div>
    </div>

  </div>
</div>

<!-- =========================
     BENEFIT MODAL (ADD/EDIT)
========================== -->
<div class="modal fade" id="benefitModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="BenefitForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-gift me-2 text-primary"></i>
            <span id="BenefitModalTitle">Add Benefit</span>
          </h5>
          <small class="text-muted">Fill in the benefit information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Code</label>
            <input type="text" class="form-control" name="code" placeholder="Enter code" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Benefit Name</label>
            <input type="text" class="form-control" name="name" placeholder="Enter benefit name" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Type Of Benefit</label>
            <select class="form-select" name="typebeni" id="BenefitTypeSelect" required>
              <option value="1">Regular</option>
              <option value="2">Over Time</option>
            </select>
          </div>

          <div class="col-md-6" id="BenefitRateWrapper" style="display:none;">
            <label class="form-label">Benefit Rate</label>
            <input type="text" class="form-control" name="ratebeni" placeholder="Enter rate (required for OT)">
          </div>

          <div class="col-12" id="BenefitComputationWrapper">
            <label class="form-label">Computation Type</label>
            <select class="form-select" name="computation_type">
              <option value="fixed">Fixed Amount</option>
              <option value="per_day_present">Per Day Present</option>
            </select>
            <div class="form-text">Per Day Present means the amount is multiplied by the employee's actual days present in the selected payroll period.</div>
          </div>

          <div class="col-12" id="BenefitHalfDayWrapper" style="display:none;">
            <label class="form-label">Half-Day Treatment</label>
            <select class="form-select" name="per_day_half_day_mode">
              <option value="half">Count half-day as 0.5 day</option>
              <option value="exclude">Do not count half-days</option>
              <option value="whole">Count half-day as 1 full day</option>
            </select>
            <div class="form-text">Used only for Per Day Present benefits.</div>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        @can('create benefit')
        <button type="submit" class="btn btn-primary px-4" id="BenefitModalSubmit">
          <i class="fas fa-save me-1"></i> Save Benefit
        </button>
        @endcan
      </div>
    </form>
  </div>
</div>
@endsection

@section('scripts')
<script>
  window.benefitRoutes = {
    load: "{{ route('setup.compensation.load-benefit') }}",
    create: "{{ route('setup.compensation.create-benefit') }}",
    update: "{{ route('setup.compensation.update-benefit') }}",
    delete: "{{ route('setup.compensation.delete-benefit') }}",
    updateContribution: "{{ route('setup.compensation.update-contribution') }}"
  };

  window.benefitPermissions = {
    update: @can('update benefit') true @else false @endcan,
    delete: @can('delete benefit') true @else false @endcan,
    checkContribution: @can('check-uncheck contribution') true @else false @endcan,
    checkTax: @can('check-uncheck tax') true @else false @endcan,
    checkSsscon: @can('check-uncheck ssscon') true @else false @endcan
  };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/benefits.js') }}"></script>
@endsection
