@extends('layouts.app')

@section('title', $pageTitle ?? 'My Issued Items')

@push('styles')
<style>
  #employeeIssuedItemsSearch{
    width:280px;
  }

  .employee-issued-items-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .employee-issued-filter-row{
    display:grid;
    grid-template-columns:1fr 1fr 0.9fr 0.9fr;
    gap:14px;
    align-items:end;
  }

  .employee-issued-items-filters .form-select,
  .employee-issued-items-filters .form-control{
    height:38px;
  }

  #employeeIssuedItemsTable{
    width:max-content !important;
    min-width:100%;
    margin:0 !important;
  }

  #employeeIssuedItemsTable th,
  #employeeIssuedItemsTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.92rem;
  }

  #employeeIssuedItemsTable tbody td:nth-child(2),
  #employeeIssuedItemsTable tbody td:nth-child(7),
  #employeeIssuedItemsTable tbody td:nth-child(11){
    white-space:normal;
  }

  .employee-issued-qty{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:34px;
    padding:4px 10px;
    border-radius:999px;
    font-size:.82rem;
    font-weight:700;
    background:#eff6ff;
    color:#1d4ed8;
  }

  .employee-issued-qty.is-returned{
    background:#ecfdf5;
    color:#15803d;
  }

  .employee-issued-qty.is-lost{
    background:#fef2f2;
    color:#dc2626;
  }

  .employee-issued-qty.is-damaged{
    background:#f5f3ff;
    color:#7c3aed;
  }

  .employee-issued-qty.is-active{
    background:#fff7ed;
    color:#c2410c;
  }

  @media (max-width: 991.98px){
    .employee-issued-filter-row{
      grid-template-columns:repeat(2, minmax(0, 1fr));
    }
  }

  @media (max-width: 575.98px){
    #employeeIssuedItemsSearch{
      width:100%;
    }

    .employee-issued-filter-row{
      grid-template-columns:1fr;
    }
  }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-list-page" id="employee_issued_items_page" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">My Issued Items</h5>
        <small class="text-muted">View company items issued to your account, including returned and lost item history.</small>
      </div>

      <input
        type="text"
        id="employeeIssuedItemsSearch"
        class="form-control form-control-sm table-search"
        placeholder="Search items..."
      >
    </div>

    <div class="card-body p-3">
      <div class="employee-issued-items-filters employee-other-list-filters">
        <div class="employee-issued-filter-row employee-other-list-filter-row">
          <div>
            <label class="form-label fw-semibold mb-1">Status</label>
            <select id="employeeIssuedStatusFilter" class="form-select">
              <option value="">All Status</option>
              <option value="issued">Issued</option>
              <option value="partial">Partial</option>
              <option value="returned">Returned</option>
              <option value="lost">Lost</option>
              <option value="damaged">Damaged</option>
              <option value="mixed">Mixed</option>
            </select>
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Item</label>
            <select id="employeeIssuedItemFilter" class="form-select">
              <option value="">All Item</option>
            </select>
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Date From</label>
            <input type="date" id="employeeIssuedDateFrom" class="form-control">
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Date To</label>
            <input type="date" id="employeeIssuedDateTo" class="form-control">
          </div>
        </div>
      </div>

      <div class="employee-filing-table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="employeeIssuedItemsTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th style="width:70px;">No.</th>
                  <th style="min-width:220px;">Item</th>
                  <th style="width:90px;" class="text-center">Issued</th>
                  <th style="width:90px;" class="text-center">Returned</th>
                  <th style="width:90px;" class="text-center">Lost</th>
                  <th style="width:90px;" class="text-center">Damaged</th>
                  <th style="width:90px;" class="text-center">On Hand</th>
                  <th style="width:120px;">Issued Date</th>
                  <th style="min-width:150px;">Issued By</th>
                  <th style="width:120px;">Condition</th>
                  <th style="min-width:220px;">Remarks</th>
                  <th style="width:120px;" class="text-center">Status</th>
                  <th style="width:120px;">Updated</th>
                  <th style="min-width:140px;">Processed By</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="employeeIssuedItemsTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.employeeIssuedItemsConfig = {
  routes: {
    list: @json(route('employee_page.employee_issued_items.list')),
    items: @json(route('employee_page.employee_issued_items.items'))
  }
};
</script>
<script src="{{ asset('js/employee_page/employee_issued_items/employee_issued_items.js') }}"></script>
@endpush
