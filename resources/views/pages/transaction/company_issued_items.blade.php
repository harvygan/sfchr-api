@extends('layouts.app')

@section('title', 'Issued Items Transactions')

@push('styles')
<style>
  #issuedItemsSearch{
    width:280px;
  }

  #issueditemspage .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #issueditemspage .dataTables_wrapper,
  #issueditemspage .dataTables_scroll,
  #issueditemspage .dataTables_scrollBody{
    width:100% !important;
  }

  #issueditemspage .dataTables_scrollBody{
    overflow:visible !important;
  }

  #issueditemspage .table-shell{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    min-width:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
  }

  #issueditemspage .table-responsive{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    min-width:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
    border-radius:10px 10px 0 0;
  }

  #issueditemspage .table-scroll{
    position:relative;
    flex:1 1 auto;
    min-height:0;
    max-height:70vh;
    overflow:auto;
    border-radius:10px 10px 0 0;
    background:#fff;
    scrollbar-gutter:stable;
    -webkit-overflow-scrolling:touch;
    isolation:isolate;
    border:1px solid #e9ecef;
    border-bottom:0;
  }

  #issueditemspage .dataTables_wrapper{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  #issueditemspage .dt-scroll{
    display:block;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  #issueditemspage .dt-bottom-host{
    flex:0 0 auto;
    width:100%;
    min-width:0;
    max-width:100%;
    background:#fff;
    border:1px solid #e9ecef;
    border-top:1px solid rgba(15,23,42,.08);
    border-radius:0 0 10px 10px;
    overflow:hidden;
  }

  #issueditemspage .dt-bottom-host:empty{
    display:none;
  }

  #issueditemspage .dt-bottom{
    display:grid;
    grid-template-columns:max-content 1fr max-content;
    align-items:center;
    column-gap:16px;
    row-gap:8px;
    width:100%;
    min-width:0;
    max-width:100%;
    box-sizing:border-box;
    background:#fff;
    padding:8px 10px;
  }

  #issueditemspage .dt-footer__length,
  #issueditemspage .dt-footer__info,
  #issueditemspage .dt-footer__paginate{
    min-width:0;
  }

  #issueditemspage .dt-footer__length{
    justify-self:start;
  }

  #issueditemspage .dt-footer__label{
    display:inline-flex;
    align-items:center;
    gap:8px;
    margin:0;
    color:#374151;
    font-size:13px;
    font-weight:500;
    white-space:nowrap;
  }

  #issueditemspage .dt-footer__select{
    width:70px;
    min-width:70px;
    height:38px;
    padding:0 30px 0 12px;
    border:1px solid rgba(15,23,42,.14);
    border-radius:8px;
    background-color:#fff;
    box-shadow:none !important;
    font-size:14px;
    font-weight:500;
    line-height:38px;
  }

  #issueditemspage .dt-footer__info{
    text-align:center;
    color:#374151;
    font-size:14px;
    font-weight:500;
    white-space:nowrap;
  }

  #issueditemspage .dt-footer__paginate{
    justify-self:end;
    display:flex;
    align-items:center;
    gap:4px;
    white-space:nowrap;
  }

  #issueditemspage .dt-page-btn{
    border:1px solid transparent;
    background:#fff;
    color:#475569;
    border-radius:8px;
    min-width:34px;
    height:38px;
    padding:0 10px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    font-size:14px;
    font-weight:500;
    line-height:1;
    cursor:pointer;
    transition:background .15s ease,border-color .15s ease,color .15s ease,box-shadow .15s ease;
  }

  #issueditemspage .dt-page-btn:hover:not(.is-disabled):not(.is-active){
    background:#f8fafc;
    border-color:rgba(15,23,42,.10);
    color:#111827;
  }

  #issueditemspage .dt-page-btn.is-active{
    background:#fff;
    border-color:rgba(15,23,42,.14);
    color:#111827;
    box-shadow:0 1px 2px rgba(15,23,42,.06);
  }

  #issueditemspage .dt-page-btn.is-disabled{
    opacity:.45;
    cursor:not-allowed;
  }

  .issued-items-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .issued-items-filters .form-select,
  .issued-items-filters .form-control{
    height:38px;
  }

  .issued-items-filter-row{
    display:grid;
    grid-template-columns:1fr 1fr 1fr 0.9fr 0.9fr;
    gap:14px;
    align-items:end;
  }

  #issuedItemsTable{
    width:100% !important;
    margin:0 !important;
  }

  #issuedItemsTable th,
  #issuedItemsTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.9rem;
  }

  #issuedItemsTable thead th{
    white-space:nowrap;
  }

  #issuedItemsTable tbody td:nth-child(3),
  #issuedItemsTable tbody td:nth-child(12){
    white-space:normal;
  }

  @media (max-width: 575.98px){
    #issuedItemsSearch{
      width:100%;
    }
  }

  @media (max-width: 1199.98px){
    .issued-items-filter-row{
      grid-template-columns:repeat(3, minmax(0, 1fr));
    }
  }

  @media (max-width: 767.98px){
    .issued-items-filter-row{
      grid-template-columns:repeat(2, minmax(0, 1fr));
    }
  }

  @media (max-width: 575.98px){
    .issued-items-filter-row{
      grid-template-columns:1fr;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="issueditemspage" role="tabpanel">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Issued Items Transactions</h5>
        <small class="text-muted">Track issued items per employee, including partial returned, lost, and damaged quantities.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <button class="btn btn-primary" type="button" id="btnAddIssuedItem">
          <i class="bi bi-plus-circle"></i> Issue Item
        </button>

        <input
          type="text"
          id="issuedItemsSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="issued-items-filters">
        <div class="issued-items-filter-row">
          <div>
            <label class="form-label fw-semibold mb-1">Status</label>
            <select id="issuedStatusFilter" class="form-select">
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
            <label class="form-label fw-semibold mb-1">Employee</label>
            <select id="issuedEmployeeFilter" class="form-select">
              <option value="">All Employee</option>
            </select>
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Item</label>
            <select id="issuedItemFilter" class="form-select">
              <option value="">All Item</option>
            </select>
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Date From</label>
            <input type="date" id="issuedDateFrom" class="form-control">
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Date To</label>
            <input type="date" id="issuedDateTo" class="form-control">
          </div>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="issuedItemsTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th style="width:70px;">No.</th>
                  <th style="min-width:220px;">Employee</th>
                  <th style="min-width:200px;">Item</th>
                  <th style="width:90px;" class="text-center">Issued</th>
                  <th style="width:90px;" class="text-center">Returned</th>
                  <th style="width:90px;" class="text-center">Lost</th>
                  <th style="width:90px;" class="text-center">Damaged</th>
                  <th style="width:90px;" class="text-center">On Hand</th>
                  <th style="width:120px;">Issued Date</th>
                  <th style="width:160px;">Issued By</th>
                  <th style="width:120px;">Condition</th>
                  <th style="min-width:220px;">Remarks</th>
                  <th style="width:120px;" class="text-center">Status</th>
                  <th style="width:120px;">Updated</th>
                  <th style="width:190px;" class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="issuedItemsTable"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="issuedItemModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="issuedItemForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="issued_id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-box-seam me-2 text-primary"></i>
            <span id="issuedItemModalTitle">Issue Company Item</span>
          </h5>
          <small class="text-muted">Assign items to employees and track their current item status.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Employee</label>
            <select class="form-select" id="issued_employee_id" name="employee_id" required></select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Item</label>
            <select class="form-select" id="issued_company_item_id" name="company_item_id" required></select>
          </div>

          <div class="col-md-3">
            <label class="form-label">Quantity</label>
            <input type="number" min="1" class="form-control" id="issued_quantity" name="quantity" value="1" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Date Issued</label>
            <input type="date" class="form-control" id="issued_date_issued" name="date_issued" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Condition</label>
            <select class="form-select" id="issued_item_condition" name="item_condition">
              <option value="">Select condition</option>
              <option value="new">New</option>
              <option value="used">Used</option>
              <option value="damaged">Damaged</option>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label">Remarks</label>
            <textarea class="form-control" id="issued_remarks" name="remarks" rows="4" placeholder="Optional notes, accountability remarks, or return/loss details"></textarea>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4" id="issuedItemSaveBtn">
          <i class="bi bi-save me-1"></i> Save Transaction
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="issuedAccountabilityModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="issuedAccountabilityForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="accountability_id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-clipboard-data me-2 text-primary"></i>
            Update Item Accountability
          </h5>
          <small class="text-muted">Record partial returned, lost, and damaged quantities for this issued item.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Employee</label>
            <input type="text" class="form-control" id="accountability_employee" readonly>
          </div>

          <div class="col-md-6">
            <label class="form-label">Item</label>
            <input type="text" class="form-control" id="accountability_item" readonly>
          </div>

          <div class="col-md-3">
            <label class="form-label">Issued Quantity</label>
            <input type="number" class="form-control" id="accountability_quantity" readonly>
          </div>

          <div class="col-md-3">
            <label class="form-label">Returned Qty</label>
            <input type="number" min="0" class="form-control" id="accountability_returned_quantity" name="returned_quantity" value="0" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Lost Qty</label>
            <input type="number" min="0" class="form-control" id="accountability_lost_quantity" name="lost_quantity" value="0" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Damaged Qty</label>
            <input type="number" min="0" class="form-control" id="accountability_damaged_quantity" name="damaged_quantity" value="0" required>
          </div>

          <div class="col-md-4">
            <label class="form-label">Remaining On Hand</label>
            <input type="number" class="form-control" id="accountability_active_quantity" readonly>
          </div>

          <div class="col-md-4">
            <label class="form-label">Update Date</label>
            <input type="date" class="form-control" id="accountability_date_updated" name="date_updated">
          </div>

          <div class="col-md-4">
            <label class="form-label">Current Status</label>
            <input type="text" class="form-control" id="accountability_status" readonly>
          </div>

          <div class="col-12">
            <label class="form-label">Remarks</label>
            <textarea class="form-control" id="accountability_remarks" name="remarks" rows="4" placeholder="Optional notes about returned, lost, or damaged quantities"></textarea>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-save me-1"></i> Save Accountability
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
    load: @json(route('transaction.company-issued-items.load')),
    employees: @json(route('transaction.company-issued-items.employees')),
    items: @json(route('transaction.company-issued-items.items')),
    get: @json(route('transaction.company-issued-items.get')),
    store: @json(route('transaction.company-issued-items.store')),
    update: @json(route('transaction.company-issued-items.update')),
    accountability: @json(route('transaction.company-issued-items.accountability')),
    delete: @json(route('transaction.company-issued-items.delete'))
  },
  csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/transaction/company_issued_items.js') }}"></script>
@endpush
