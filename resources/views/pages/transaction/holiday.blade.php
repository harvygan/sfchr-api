@extends('layouts.app')

@section('title', 'Holiday')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #holidaySearch{
    width:280px;
  }

  #holidaypage .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #holidaypage .dataTables_wrapper,
  #holidaypage .dataTables_scroll,
  #holidaypage .dataTables_scrollBody{
    width:100% !important;
  }

  #holidaypage .dataTables_scrollBody{
    overflow:visible !important;
  }

  #holidayTable{
    width:100% !important;
    margin:0 !important;
  }

  #holidayTable th,
  #holidayTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.9rem;
  }

  #holidayTable thead th{
    white-space:nowrap;
  }

  #holidayTable tbody td:nth-child(3){
    white-space:normal;
  }

  .holiday-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .holiday-filters .form-select,
  .holiday-filters .form-control{
    height:38px;
  }

  .holiday-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="holidaypage" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Holiday</h5>
        <small class="text-muted">Auto-loads when you change the year.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        @can('transother holiday add')
        <button class="btn btn-primary" type="button" id="btnAddHoliday">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan

        <input
          type="text"
          id="holidaySearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="holiday-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="hYear" class="form-select">
              <option value="">All</option>
              @php $y = (int) date('Y'); @endphp
              @for($i = $y - 15; $i <= $y + 1; $i++)
                <option value="{{ $i }}" @selected($i === $y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-9 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Change year to auto-load holiday records.
            </div>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="holidayTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th style="width:70px;">No.</th>
              <th style="width:140px;">Type</th>
              <th>Description</th>
              <th style="width:180px;">Branch</th>
              <th style="width:140px;">Date</th>
              <th style="width:150px;">Holiday Type</th>
              <th style="width:130px;">Pay Mode</th>
              <th style="width:90px;">Pay %</th>
              <th style="width:90px;">OT %</th>
              <th style="width:110px;">Rest Day %</th>
              <th style="width:120px;" class="text-center">Action</th>
              <th style="display:none;">ID</th>
              <th style="display:none;">BranchID</th>
              <th style="display:none;">TypeRaw</th>
              <th style="display:none;">DateRaw</th>
              <th style="display:none;">HolidayTypeRaw</th>
              <th style="display:none;">PayModeRaw</th>
              <th style="display:none;">PaidRaw</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="holidayModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="holidayForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" id="h_id" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-calendar-event me-2 text-primary"></i>
            <span id="holidayModalTitle">Add Holiday</span>
          </h5>
          <small class="text-muted">Fill in the holiday information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-12">
            <label class="form-label">Description</label>
            <textarea class="form-control" id="h_desc" name="description" rows="3" required></textarea>
          </div>

          <div class="col-md-6">
            <label class="form-label">Type</label>
            <select class="form-select" id="h_type" name="type" required>
              <option value="">-- Select Type --</option>
              <option value="0">National</option>
              <option value="1">Local</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Branch</label>
            <select class="form-select" id="h_branch" name="branch">
              <option value="0">All</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Holiday Date</label>
            <input type="date" class="form-control" id="h_date" name="holiday_date" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Holiday Type</label>
            <select class="form-select" id="h_holiday_type" name="holiday_type">
              <option value="">Legacy / Not Specified</option>
              <option value="regular">Regular</option>
              <option value="special_non_working">Special Non-Working</option>
              <option value="company">Company</option>
              <option value="other">Other</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Pay Mode</label>
            <select class="form-select" id="h_pay_mode" name="pay_mode">
              <option value="">Legacy / Not Specified</option>
              <option value="percentage">Percentage</option>
              <option value="multiplier">Multiplier</option>
              <option value="double_pay">Double Pay</option>
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label">Pay Percentage</label>
            <input type="number" step="0.01" min="0" max="500" class="form-control" id="h_pay_percentage" name="pay_percentage">
          </div>
          <div class="col-md-4">
            <label class="form-label">OT Percentage</label>
            <input type="number" step="0.01" min="0" max="500" class="form-control" id="h_ot_percentage" name="ot_percentage">
          </div>
          <div class="col-md-4">
            <label class="form-label">Rest Day Percentage</label>
            <input type="number" step="0.01" min="0" max="500" class="form-control" id="h_rest_day_percentage" name="rest_day_percentage">
          </div>

          <div class="col-md-6">
            <label class="form-label">Paid Holiday?</label>
            <select class="form-select" id="h_is_paid" name="is_paid">
              <option value="1">Yes</option>
              <option value="0">No</option>
            </select>
          </div>
          <div class="col-12">
            <div class="small text-muted">Percentages are used for payroll and overtime computation. Example: 30 means 30% additional.</div>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="button" class="btn btn-primary px-4" id="holidaySaveBtn">
          <i class="bi bi-save me-1"></i> Save Holiday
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
        index: @json(route('transaction.holiday.index')),
        load: @json(route('transaction.holiday.load')),
        branchList: @json(route('transaction.holiday.branch-list')),
        add: @json(route('transaction.holiday.add')),
        update: @json(route('transaction.holiday.update')),
        delete: @json(route('transaction.holiday.delete'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transother holiday') ?? false),
        create: @json(auth()->user()?->can('transother holiday add') ?? false),
        edit: @json(auth()->user()?->can('transother holiday upd') ?? false),
        delete: @json(auth()->user()?->can('transother holiday del') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/holiday.js') }}"></script>
@endpush
