@extends('layouts.app')

@section('title', 'Company Issued Items')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')
<div id="companyIssuedItems" class="page-section setup-core-pagination-page">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0 fw-semibold">Company Issued Items</h5>
        <small class="text-muted">Manage the master list of company-issued items used in employee item transactions.</small>
      </div>

      <div class="d-flex align-items-center">
        <input
          type="text"
          id="companyItemSearch"
          class="form-control form-control-sm me-2 table-search"
          placeholder="Search items..."
          style="width: 250px;"
        >

        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openCompanyItemModal()">
          <i class="fas fa-plus me-1"></i> New Item
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="companyItemsTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="260">Item Name</th>
              <th width="180">Category</th>
              <th>Description</th>
              <th width="140" class="text-end">Default Value</th>
              <th width="120" class="text-center">Status</th>
              <th width="150" class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="companyItemsTable" data-page-window="adjacent"></div>
    </div>

  </div>
</div>

<div class="modal fade" id="companyItemModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="companyItemForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-box-open me-2 text-primary"></i>
            <span id="companyItemModalTitle">Add Company Item</span>
          </h5>
          <small class="text-muted">Create or update the item master record used for company-issued assets.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Item Name</label>
            <input type="text" class="form-control" name="item_name" placeholder="e.g. ID Lace, Laptop, Headset" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Category</label>
            <input type="text" class="form-control" name="category" placeholder="Optional category">
          </div>

          <div class="col-md-6">
            <label class="form-label">Default Value</label>
            <input type="number" step="0.01" min="0" class="form-control" name="default_value" placeholder="0.00">
          </div>

          <div class="col-md-6">
            <label class="form-label">Status</label>
            <select class="form-select" name="is_active" required>
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label">Description</label>
            <textarea class="form-control" name="description" rows="4" placeholder="Optional item notes, specs, or handling instructions"></textarea>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4" id="companyItemModalSubmit">
          <i class="fas fa-save me-1"></i> Save Item
        </button>
      </div>
    </form>
  </div>
</div>
@endsection

@section('scripts')
<script>
  window.companyItemRoutes = {
    load: @json(route('setup.company-items.load')),
    create: @json(route('setup.company-items.store')),
    update: @json(route('setup.company-items.update')),
    delete: @json(route('setup.company-items.delete'))
  };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/company_issued_items.js') }}"></script>
@endsection
