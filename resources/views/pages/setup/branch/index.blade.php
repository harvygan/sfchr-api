@extends('layouts.app')

@section('title', 'Branch')


{{-- @push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush --}}

@push('styles')
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')
<!-- =========================
     BRANCH SECTION
========================== -->
<div id="branch" class="page-section setup-core-pagination-page">

    <div class="card border-0 shadow-sm">
        <!-- Header  -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Branches</h5>
                <small class="text-muted">Manage company branches and assignments</small>
            </div>

            <div class="d-flex align-items-center">
                <!-- Custom Search Input  -->
                <input type="text" id="branchSearch" class="form-control form-control-sm me-2 table-search"
                       placeholder="Search branches..." style="width: 250px;">

                @can('create branch')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openBranchModal()">
                    <i class="fas fa-plus me-1"></i> New Branch
                </button>
                @endCan
            </div>
        </div>

        <!-- Table -->
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="branchTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">#</th>
                            <th width="140">Code</th>
                            <th>Branch</th>
                            <th width="200">Manager</th>
                            <th>Address</th>
                            <th width="140">Tel</th>
                            <th width="140" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Data populated dynamically --}}
                    </tbody>
                </table>
            </div>
            <div class="dt-bottom-host" data-table-host="branchTable" data-page-window="adjacent"></div>
        </div>
    </div>

</div>

<!-- =========================
     BRANCH MODAL
========================== -->
<div class="modal fade" id="branchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="branchForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-sitemap me-2 text-primary"></i>
            <span id="branchModalTitle">Add Branch</span>
          </h5>
          <small class="text-muted">Fill in the branch information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Branch Code</label>
            <input type="text" class="form-control" name="code" placeholder="e.g. BR-001" required>
            <div class="invalid-feedback">Branch code is required</div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Branch Name</label>
            <input type="text" class="form-control" name="name" placeholder="Main Office" required>
            <div class="invalid-feedback">Branch name is required</div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Branch Manager</label>
            <select class="form-select" name="headid" required>
              <option value="" disabled selected>Select manager</option>
            </select>
            <div class="invalid-feedback">Please select a manager</div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Telephone</label>
            <input type="tel" class="form-control" name="telno" placeholder="+1 234 567 890" required>
            <div class="invalid-feedback">Telephone is required</div>
          </div>

          <div class="col-12">
            <label class="form-label">Address</label>
            <input type="text" class="form-control" name="address" placeholder="Street, City, Country">
          </div>

          <div class="col-12">
            <label class="form-label">Geolocation</label>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label small text-muted mb-1" for="branchLatitude">Latitude</label>
                <input type="number" class="form-control" id="branchLatitude" name="emplat"
                       min="-90" max="90" step="0.000001" inputmode="decimal"
                       placeholder="e.g. 14.123456">
              </div>

              <div class="col-md-6">
                <label class="form-label small text-muted mb-1" for="branchLongitude">Longitude</label>
                <input type="number" class="form-control" id="branchLongitude" name="emplng"
                       min="-180" max="180" step="0.000001" inputmode="decimal"
                       placeholder="e.g. 121.123456">
              </div>
            </div>

            <button type="button" class="btn btn-outline-secondary btn-sm mt-3" id="getBranchLocation">
              <i class="fas fa-location-crosshairs me-1"></i> Get Current Location
            </button>
            <div id="branchGeolocationMessage" class="small mt-2" role="status" aria-live="polite"></div>
          </div>

          <div class="col-12">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" name="account_filter_enabled" value="1" id="branchAccountFilterEnabled">
              <label class="form-check-label fw-semibold" for="branchAccountFilterEnabled">Enable Account Filter</label>
            </div>
            <small class="text-muted">When enabled, this branch allows Account filtering on payroll pages.</small>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        @canany(['create branch', 'update branch'])
        <button type="submit" class="btn btn-primary px-4" id="branchModalSubmit">
          <i class="fas fa-save me-1"></i> Save Branch
        </button>
        @endcanany
      </div>

    </form>
  </div>
</div>

@endsection

@section('scripts')
<script>    
    window.branchRoutes = {
        update: "{{ route('setup.branch.update-branch') }}",
        create: "{{ route('setup.branch.create-branch') }}",
        load: "{{ route('setup.branch.load-branch') }}",
        delete: "{{ route('setup.branch.delete-branch') }}"
    };

    window.branchPermissions = {
    update: @can('update branch') true @else false @endcan,
    delete: @can('delete branch') true @else false @endcan
};
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/branch.js') }}"></script>

@endsection
