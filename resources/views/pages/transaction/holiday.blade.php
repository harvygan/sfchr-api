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
        <button class="btn btn-outline-success" type="button" id="btnCopyHolidays">
          <i class="bi bi-copy"></i> Copy Holidays
        </button>
        @endcan

        @if(auth()->user()?->can('transother holiday add') || auth()->user()?->can('transother holiday upd'))
        <button class="btn btn-outline-primary" type="button" id="btnPayClassificationSettings">
          <i class="bi bi-sliders2"></i> Pay Classification Settings
        </button>
        @endif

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
              <th style="width:140px;">Scope</th>
              <th>Description</th>
              <th style="width:180px;">Branch</th>
              <th style="width:140px;">Date</th>
              <th style="width:170px;">Pay Classification</th>
              <th style="width:150px;">Pay Mode</th>
              <th style="width:130px;">Worked Pay %</th>
              <th style="width:150px;">No-Work Pay</th>
              <th style="width:105px;">No-Work %</th>
              <th style="width:110px;">OT Factor %</th>
              <th style="width:140px;">Rest-Day Work Rate %</th>
              <th style="width:120px;" class="text-center">Action</th>
              <th style="display:none;">ID</th>
              <th style="display:none;">BranchID</th>
              <th style="display:none;">TypeRaw</th>
              <th style="display:none;">DateRaw</th>
              <th style="display:none;">HolidayTypeRaw</th>
              <th style="display:none;">PayModeRaw</th>
              <th style="display:none;">PaidRaw</th>
              <th style="display:none;">NoWorkModeRaw</th>
              <th style="display:none;">NoWorkPercentageRaw</th>
              <th style="display:none;">RestDayRaw</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="classificationModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-sliders2 me-2 text-primary"></i> Pay Classification Settings
          </h5>
          <small class="text-muted">Define what each classification means, especially how no-work days are treated.</small>
        </div>
        @if(auth()->user()?->can('transother holiday add') || auth()->user()?->can('transother holiday upd'))
        <button type="button" class="btn btn-primary ms-auto" id="btnAddClassification">
          <i class="bi bi-plus-circle me-1"></i> Add New Classification
        </button>
        @endif
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-4">
          <div class="col-12">
            <div class="table-responsive border rounded-3">
              <table class="table table-hover align-middle mb-0" id="classificationTable">
                <thead class="table-light">
                  <tr>
                    <th>Classification</th>
                    <th>Purpose</th>
                    <th>No-Work Rule</th>
                    <th>Status</th>
                    <th class="text-center">Action</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>

          <div class="col-12 d-none" id="classificationFormPanel">
            <form id="classificationForm" class="border rounded-3 p-3 bg-light">
              @csrf
              <input type="hidden" id="pc_id" name="id">
              <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-semibold mb-0" id="classificationFormTitle">Add Classification</h6>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="pc_cancel">Cancel</button>
              </div>

              <div class="mb-3">
                <label class="form-label">Code</label>
                <input type="text" class="form-control" id="pc_code" name="code" placeholder="e.g. regular" required>
                <small class="text-muted">Use lowercase letters, numbers, hyphens, or underscores.</small>
              </div>

              <div class="mb-3">
                <label class="form-label">Name</label>
                <input type="text" class="form-control" id="pc_name" name="name" placeholder="e.g. Regular Holiday" required>
              </div>

              <div class="mb-3">
                <label class="form-label">What is it for?</label>
                <textarea class="form-control" id="pc_description" name="description" rows="2" placeholder="Explain when this classification applies."></textarea>
              </div>

              <div class="row g-2">
                <div class="col-6">
                  <label class="form-label">If No Work</label>
                  <select class="form-select" id="pc_no_work_mode" name="default_no_work_pay_mode">
                    <option value="no_pay">No Pay</option>
                    <option value="regular_rate">Regular Daily Rate</option>
                    <option value="percentage">Configured Percentage</option>
                  </select>
                </div>
                <div class="col-6">
                  <label class="form-label">No-Work %</label>
                  <input type="number" step="0.01" min="0" max="500" class="form-control" id="pc_no_work_percentage" name="default_no_work_pay_percentage" disabled>
                </div>
                <div class="col-6">
                  <label class="form-label">Sort Order</label>
                  <input type="number" min="0" max="9999" class="form-control" id="pc_sort_order" name="sort_order" value="0">
                </div>
              </div>

              <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" id="pc_active" name="is_active" value="1" checked>
                <label class="form-check-label" for="pc_active">Available for new holidays</label>
              </div>

              <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn btn-outline-secondary" id="pc_reset">Clear</button>
                <button type="button" class="btn btn-primary" id="pc_save"><i class="bi bi-save me-1"></i> Save Classification</button>
              </div>
            </form>
          </div>
        </div>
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
            <label class="form-label">Scope</label>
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
            <label class="form-label">Pay Classification</label>
            <select class="form-select" id="h_holiday_type" name="holiday_type">
              <option value="">Not Specified</option>
              <option value="regular">Regular</option>
              <option value="special_non_working">Special Non-Working</option>
              <option value="company">Company</option>
              <option value="other">Other</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Pay Mode</label>
            <select class="form-select" id="h_pay_mode" name="pay_mode">
              <option value="">Not Specified</option>
              <option value="percentage">Percentage</option>
              <option value="multiplier">Multiplier</option>
              <option value="double_pay">Double Pay</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Paid Holiday?</label>
            <select class="form-select" id="h_is_paid" name="is_paid">
              <option value="1">Yes</option>
              <option value="0">No</option>
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label">Worked Holiday Pay %</label>
            <input type="number" step="0.01" min="0" max="500" class="form-control" id="h_pay_percentage" name="pay_percentage">
          </div>
          <div class="col-md-4">
            <label class="form-label">OT Factor %</label>
            <input type="number" step="0.01" min="0" max="500" class="form-control" id="h_ot_percentage" name="ot_percentage">
          </div>
          <div class="col-md-4">
            <label class="form-label" id="h_rest_day_label">Rest-Day Work Rate %</label>
            <input type="number" step="0.01" min="0" max="500" class="form-control" id="h_rest_day_percentage" name="rest_day_percentage">
            <small class="text-muted" id="h_rest_day_help">Regular holiday: 200% × this rate (normally 130%) = 260% for the first 8 hours.</small>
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

<div class="modal fade" id="copyHolidayModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-copy me-2 text-success"></i> Copy Holidays
          </h5>
          <small class="text-muted">Copy selected holiday rules into the year currently selected on this page.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-md-5">
            <label class="form-label fw-semibold" for="copySourceYear">Copy from year</label>
            <select class="form-select" id="copySourceYear"></select>
          </div>
          <div class="col-md-7">
            <div class="text-muted small pb-2">Target year: <strong id="copyTargetYear"></strong></div>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
          <span class="fw-semibold">Holidays to copy</span>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="copySelectAll" checked>
            <label class="form-check-label" for="copySelectAll">Select all</label>
          </div>
        </div>

        <div id="copyHolidayList" class="list-group"></div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success" id="copyHolidayBtn">
          <i class="bi bi-copy me-1"></i> Copy Selected Holidays
        </button>
      </div>
    </div>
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
        classificationList: @json(route('transaction.holiday.classification-list')),
        add: @json(route('transaction.holiday.add')),
        copy: @json(route('transaction.holiday.copy')),
        classificationAdd: @json(route('transaction.holiday.classification-add')),
        update: @json(route('transaction.holiday.update')),
        classificationUpdate: @json(route('transaction.holiday.classification-update')),
        delete: @json(route('transaction.holiday.delete')),
        classificationDelete: @json(route('transaction.holiday.classification-delete'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transother holiday') ?? false),
        create: @json(auth()->user()?->can('transother holiday add') ?? false),
        edit: @json(auth()->user()?->can('transother holiday upd') ?? false),
        delete: @json(auth()->user()?->can('transother holiday del') ?? false),
        classificationSettings: @json((auth()->user()?->can('transother holiday add') ?? false) || (auth()->user()?->can('transother holiday upd') ?? false)),
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/holiday.js') }}?v={{ filemtime(public_path('js/transaction/holiday.js')) }}"></script>
@endpush
