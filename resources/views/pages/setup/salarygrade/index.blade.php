@extends('layouts.app')

@section('title', 'Salary Grade')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Header sizing like Position */
  #salarygrade .card-header .btn{
    height: 38px; padding: 0 14px; white-space: nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #sgSearch{ height:38px; }

  /* Scroll table area */
  #salarygrade .table-scroll{
    height: 550px;
    overflow-y: auto;
    overflow-x: auto;
    width: 100%;
    border-radius: 12px;
  }

  #sgTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #sgTable th, #sgTable td{ white-space: nowrap; vertical-align: middle; }

  .action-btn{
    height:34px; padding:0 10px;
    display:inline-flex; align-items:center; gap:6px;
  }

  /* money inputs (comma live) */
  .money-input{
    text-align: right;
    font-variant-numeric: tabular-nums;
  }

  input[readonly]{
    background-color: #f8f9fa !important;
  }
</style>
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')
<div id="salarygrade" class="page-section setup-core-pagination-page">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Salary Grade</h5>
        <small class="text-muted">Manage salary grades and benefits mapping</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="sgSearch" class="form-control form-control-sm table-search"
               placeholder="Search..." style="width:260px;">

        @can('create salarygrade')
        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openSGModal()">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="sgTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Code</th>
              <th class="text-end">Monthly Salary</th>
              <th class="text-end">Base Days</th>
              <th class="text-end">Semi-Monthly Salary</th>
              <th class="text-end">Per Day</th>
              <th class="text-end">Per Hour</th>
              <th class="text-end">Per Minute</th>
              <th width="240" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="sgTable" data-page-window="adjacent"></div>
    </div>

  </div>
</div>

{{-- ADD/EDIT MODAL --}}
<div class="modal fade" id="sgModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
    <form id="sgForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="sg_id">

      <!-- Header -->
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-money-bill-wave me-2 text-warning"></i>
            <span id="sgModalTitle">Add Salary Grade</span>
          </h5>
          <small class="text-muted">Enter salary grade details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <!-- Body -->
      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-12">
            <label class="form-label">Salary Grade Code</label>
            <input type="text"
                   class="form-control"
                   name="code"
                   id="sg_code"
                   placeholder="e.g. SG-01"
                   required>
            <div class="invalid-feedback">Salary grade code is required</div>
          </div>

          <div class="col-12">
            <label class="form-label">Monthly Salary</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="sgamount"
                   id="sgamount"
                   placeholder="0.00">
          </div>

          <div class="col-12">
            <label class="form-label">Base Days</label>
            <input type="number" inputmode="decimal"
                   class="form-control text-end"
                   name="base_days"
                   id="base_days"
                   min="0.01"
                   max="31"
                   step="0.01"
                   value="22"
                   placeholder="22.00">
          </div>

          <div class="col-12">
            <label class="form-label">Semi-Monthly Salary</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="sghalf"
                   id="sghalf"
                   placeholder="0.00"
                   readonly>
          </div>

          <div class="col-12">
            <label class="form-label">Per Day</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="dayamt"
                   id="dayamt"
                   placeholder="0.00"
                   readonly>
          </div>

          <div class="col-12">
            <label class="form-label">Per Hour</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="hramt"
                   id="hramt"
                   placeholder="0.00"
                   readonly>
          </div>

          <div class="col-12">
            <label class="form-label">Per Minute</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="mnamt"
                   id="mnamt"
                   placeholder="0.0000"
                   readonly>
          </div>

        </div>
      </div>

      <!-- Footer -->
      <div class="modal-footer border-0 pt-0">
        <button type="button"
                class="btn btn-outline-secondary"
                data-bs-dismiss="modal">
          Cancel
        </button>

      @canany(['create salarygrade', 'update salarygrade'])
      <button type="submit"
              class="btn btn-primary px-4"
              id="sgModalSubmit">
        <i class="fas fa-save me-1"></i> Save Salary Grade
      </button>
      @endcanany
      </div>

    </form>
  </div>
</div>

{{-- BENEFITS MODAL --}}
<div class="modal fade" id="sgBenefitsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="sgBenefitsForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" id="sg_benefits_id">

      <!-- Header -->
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-gift me-2 text-warning"></i>
            <span id="sgBenefitsTitle">Salary Grade Benefits</span>
          </h5>
          <small class="text-muted">Manage benefit amounts for this salary grade</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <!-- Body -->
      <div class="modal-body pt-4">
        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th width="60">No.</th>
                <th>Benefit</th>
                <th width="180">Amount</th>
              </tr>
            </thead>
            <tbody id="sgBenefitsBody">
              {{-- Populated dynamically --}}
            </tbody>
          </table>
        </div>
      </div>

      <!-- Footer -->
      <div class="modal-footer border-0 pt-0">
        <button type="button"
                class="btn btn-outline-secondary"
                data-bs-dismiss="modal">
          Cancel
        </button>

        @can('update salarygradebenefits')
        <button type="submit"
                class="btn btn-primary px-4"
                id="sgBenefitsSubmit">
          <i class="fas fa-save me-1"></i> Save Benefits
        </button>
        @endcan
      </div>

    </form>
  </div>
</div>
@endsection

@section('scripts')
<script>
  window.salaryGradeConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      load: @json(route('setup.compensation.load-salarygrade')),
      create: @json(route('setup.compensation.create-salarygrade')),
      update: @json(route('setup.compensation.update-salarygrade')),
      delete: @json(route('setup.compensation.delete-salarygrade')),
      updateBenefits: @json(route('setup.update-salarygrade-benefits'))
    },
    routeTemplates: {
      benefits: @json(route('setup.salarygrade-benefits', ['id' => ':id']))
    },
    permissions: {
      update: @can('update salarygrade') true @else false @endcan,
      delete: @can('delete salarygrade') true @else false @endcan,
      updateBenefits: @can('update salarygradebenefits') true @else false @endcan
    }
  };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/salarygrade.js') }}"></script>
@endsection
