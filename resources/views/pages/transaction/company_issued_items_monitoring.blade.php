@extends('layouts.app')

@section('title', 'Company Issued Items Report')

@push('styles')
<style>
  #issuedMonitoringSearch{
    width:280px;
  }

  .issued-monitoring-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .issued-monitoring-filters .form-select,
  .issued-monitoring-filters .form-control{
    height:38px;
  }

  .issued-monitoring-tabs .nav-link{
    font-weight:600;
  }

  .issued-monitoring-table{
    width:100% !important;
    margin:0 !important;
  }

  .issued-monitoring-table th,
  .issued-monitoring-table td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.92rem;
  }

  .issued-monitoring-table tbody td:nth-child(2),
  .issued-monitoring-table tbody td:nth-child(3),
  .issued-monitoring-table tbody td:nth-child(6),
  .issued-monitoring-table tbody td:nth-child(8){
    white-space:normal;
  }

  @media (max-width: 575.98px){
    #issuedMonitoringSearch{
      width:100%;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="issueditemsmonitoringpage" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Company Issued Items Report</h5>
        <small class="text-muted">Review active holdings, returned, lost, damaged, and full item accountability history.</small>
      </div>

      <input
        type="text"
        id="issuedMonitoringSearch"
        class="form-control form-control-sm table-search"
        placeholder="Search current tab..."
      >
    </div>

    <div class="card-body p-3">
      <div class="issued-monitoring-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Employee</label>
            <select id="issuedMonitoringEmployeeFilter" class="form-select">
              <option value="">All Employee</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Item</label>
            <select id="issuedMonitoringItemFilter" class="form-select">
              <option value="">All Item</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Date From</label>
            <input type="date" id="issuedMonitoringDateFrom" class="form-control">
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Date To</label>
            <input type="date" id="issuedMonitoringDateTo" class="form-control">
          </div>
        </div>
      </div>

      <ul class="nav nav-tabs issued-monitoring-tabs mb-3" id="issuedMonitoringTabs" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active" id="active-holdings-tab" data-bs-toggle="tab" data-bs-target="#active-holdings-pane" type="button" role="tab">
            Active Issued Items
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="employee-summary-tab" data-bs-toggle="tab" data-bs-target="#employee-summary-pane" type="button" role="tab">
            Employee View
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="history-log-tab" data-bs-toggle="tab" data-bs-target="#history-log-pane" type="button" role="tab">
            Item History Logs
          </button>
        </li>
      </ul>

      <div class="tab-content">
        <div class="tab-pane fade show active" id="active-holdings-pane" role="tabpanel">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 issued-monitoring-table" id="issuedMonitoringActiveTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th style="width:70px;">No.</th>
                  <th style="min-width:220px;">Employee</th>
                  <th style="min-width:220px;">Item</th>
                  <th style="width:90px;" class="text-center">Issued</th>
                  <th style="width:90px;" class="text-center">On Hand</th>
                  <th style="width:120px;">Issued Date</th>
                  <th style="min-width:150px;">Issued By</th>
                  <th style="width:120px;">Condition</th>
                  <th style="min-width:220px;">Accountability Remarks</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>

        <div class="tab-pane fade" id="employee-summary-pane" role="tabpanel">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 issued-monitoring-table" id="issuedMonitoringEmployeeTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th style="width:70px;">No.</th>
                  <th style="min-width:240px;">Employee</th>
                  <th style="width:120px;" class="text-center">Active Qty</th>
                  <th style="width:120px;" class="text-center">Returned Qty</th>
                  <th style="width:120px;" class="text-center">Lost Qty</th>
                  <th style="width:120px;" class="text-center">Damaged Qty</th>
                  <th style="width:130px;" class="text-center">Transactions</th>
                  <th style="width:140px;">Latest Issue</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>

        <div class="tab-pane fade" id="history-log-pane" role="tabpanel">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 issued-monitoring-table" id="issuedMonitoringHistoryTable">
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
                  <th style="min-width:140px;">Issued By</th>
                  <th style="width:120px;">Condition</th>
                  <th style="min-width:220px;">Accountability Remarks</th>
                  <th style="width:120px;" class="text-center">Status</th>
                  <th style="width:120px;">Updated</th>
                  <th style="min-width:140px;">Processed By</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
  routes: {
    monitoringLoad: @json(route('report.company-issued-items.monitoring.load')),
    employees: @json(route('transaction.company-issued-items.employees')),
    items: @json(route('transaction.company-issued-items.items'))
  }
};
</script>
<script src="{{ asset('js/transaction/company_issued_items_monitoring.js') }}"></script>
@endpush
