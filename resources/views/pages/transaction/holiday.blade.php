@extends('layouts.app')

@section('title', 'Holiday')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #holidaypage{
    display:flex;
    min-width:0;
    min-height:clamp(460px, calc(100vh - 350px), 860px);
    flex-direction:column;
  }

  #holidaypage > .card{
    display:flex;
    min-width:0;
    min-height:0;
    flex:1 1 auto;
    flex-direction:column;
    overflow:hidden;
  }

  #holidaypage > .card > .card-header{
    min-height:76px;
    padding:1rem 1.25rem;
    border-bottom:1px solid var(--bs-border-color);
  }

  #holidaypage > .card > .card-header > div:first-child{
    min-width:0;
    flex:1 1 auto;
  }

  #holidaypage .holiday-page-tools{
    display:flex;
    flex:0 0 auto;
    align-items:center;
    justify-content:flex-end;
    flex-wrap:wrap;
    gap:.5rem;
  }

  #holidaypage .card-header .btn{
    min-height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #holidaySearch{
    width:280px;
    min-height:38px;
  }

  #holidaypage > .card > .card-body{
    display:flex;
    min-width:0;
    min-height:0;
    flex:1 1 auto;
    flex-direction:column;
    gap:1rem;
    overflow:hidden;
    padding:1rem 1.25rem 1.25rem !important;
  }

  .holiday-filters{
    display:grid;
    grid-template-columns:minmax(0,260px) minmax(0,260px);
    gap:.85rem 1rem;
    justify-content:start;
    flex:0 0 auto;
    padding:.85rem 1rem;
    border:1px solid var(--bs-border-color);
    border-radius:.65rem;
    background:#f8fafc;
  }

  .holiday-filter-field{
    min-width:0;
  }

  .holiday-filters .form-select,
  .holiday-filters .form-control{
    height:38px;
  }

  .holiday-filters .form-label{
    display:block;
    margin-bottom:.35rem !important;
    color:#475569;
    font-size:.85rem;
    font-weight:600;
  }

  .holiday-filter-help{
    display:flex;
    align-items:flex-end;
    padding-bottom:.55rem;
    color:#64748b;
    font-size:.9rem;
  }

  .holiday-table-shell{
    display:flex;
    min-width:0;
    min-height:220px;
    flex:1 1 auto;
    flex-direction:column;
    overflow:hidden;
    border:1px solid var(--bs-border-color);
    border-radius:.65rem;
    background:#fff;
  }

  .holiday-table-viewport{
    display:flex;
    min-width:0;
    min-height:0;
    flex:1 1 auto;
    flex-direction:column;
    overflow:hidden;
  }

  .holiday-table-scroll{
    position:relative;
    min-width:0;
    min-height:0;
    height:0;
    flex:1 1 0;
    overflow-x:auto;
    overflow-y:auto;
    background:#fff;
    scrollbar-gutter:stable;
    -webkit-overflow-scrolling:touch;
  }

  .holiday-table-scroll .dt-container,
  .holiday-table-scroll .dataTables_wrapper,
  .holiday-table-scroll .dt-scroll{
    display:block;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  .holiday-table-scroll .dt-container,
  .holiday-table-scroll .dataTables_wrapper{
    display:flex;
    flex-direction:column;
  }

  #holidayTable{
    width:max-content !important;
    min-width:1580px !important;
    margin:0 !important;
    table-layout:auto;
    border-collapse:separate;
    border-spacing:0;
  }

  #holidayTable th,
  #holidayTable td{
    padding:.65rem .75rem;
    vertical-align:middle;
    white-space:nowrap;
  }

  #holidayTable thead th{
    position:sticky;
    top:0;
    z-index:30;
    color:#1f2937;
    font-size:.875rem;
    font-weight:700;
    line-height:1.25;
    background:#f8fafc;
    background-clip:padding-box;
    border-bottom:1px solid #cfd7e1;
  }

  #holidayTable tbody td{
    color:#334155;
    font-size:.9rem;
    line-height:1.3;
    background:#fff;
  }

  #holidayTable tbody td:nth-child(3){
    max-width:220px;
    white-space:normal;
  }

  #holidayTable tbody tr:nth-child(even) td{
    background:#fcfcfd;
  }

  #holidayTable tbody tr:hover td{
    background:#f8fbff;
  }

  #holidayTable tbody tr td.dataTables_empty,
  #holidayTable tbody tr td.dt-empty{
    width:100%;
    min-width:0 !important;
    height:52px;
    padding:12px 16px !important;
    color:#64748b;
    text-align:center !important;
    vertical-align:middle;
    background:#fff !important;
    white-space:normal !important;
  }

  #holidayTable th:last-child,
  #holidayTable td:last-child{
    min-width:120px;
    text-align:center;
  }

  .holiday-table-shell .btn{
    min-height:34px;
    padding:.25rem .65rem;
    white-space:nowrap;
  }

  .holiday-table-shell .dt-bottom-host{
    flex:0 0 auto;
    width:100%;
    min-width:0;
    max-width:100%;
    background:#fff;
    border-top:1px solid rgba(15,23,42,.08);
    overflow:hidden;
  }

  .holiday-table-shell .dt-bottom-host:empty{display:none;}

  .holiday-table-shell .dt-bottom{
    display:grid;
    grid-template-columns:max-content 1fr max-content;
    align-items:center;
    column-gap:16px;
    row-gap:8px;
    width:100%;
    box-sizing:border-box;
    padding:8px 10px;
  }

  .holiday-table-shell .dt-footer__label{
    display:inline-flex;
    align-items:center;
    gap:8px;
    margin:0;
    color:#374151;
    font-size:13px;
    font-weight:500;
    white-space:nowrap;
  }

  .holiday-table-shell .dt-footer__select{
    width:70px;
    min-width:70px;
    height:38px;
    padding:0 30px 0 12px;
    border:1px solid rgba(15,23,42,.14);
    border-radius:8px;
    background:#fff;
    box-shadow:none !important;
    font-size:14px;
    font-weight:500;
  }

  .holiday-table-shell .dt-footer__info{
    min-width:0;
    color:#374151;
    font-size:14px;
    font-weight:500;
    text-align:center;
    white-space:nowrap;
  }

  .holiday-table-shell .dt-footer__paginate{
    display:flex;
    align-items:center;
    justify-self:end;
    gap:4px;
    white-space:nowrap;
  }

  .holiday-table-shell .dt-page-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:34px;
    height:38px;
    padding:0 10px;
    border:1px solid transparent;
    border-radius:8px;
    background:#fff;
    color:#475569;
    font-size:14px;
    font-weight:500;
    line-height:1;
    cursor:pointer;
  }

  .holiday-table-shell .dt-page-btn:hover:not(.is-disabled):not(.is-active),
  .holiday-table-shell .dt-page-btn.is-active{
    border-color:rgba(15,23,42,.14);
    background:#f8fafc;
    color:#111827;
  }

  .holiday-table-shell .dt-page-btn.is-disabled{
    cursor:not-allowed;
    opacity:.45;
  }

  @media (max-width:991.98px){
    #holidaypage .holiday-page-tools{
      width:100%;
      justify-content:flex-end;
    }
    .holiday-filters{
      grid-template-columns:repeat(2,minmax(0,260px));
    }
  }

  @media (max-width:767.98px){
    #holidaypage > .card > .card-header{
      align-items:flex-start !important;
      flex-direction:column;
    }
    #holidaypage .holiday-page-tools{
      width:100%;
      justify-content:flex-start;
    }
    #holidaySearch{width:100%;min-width:0;}
    #holidaypage > .card > .card-body{padding:.75rem !important;}
    .holiday-filters{grid-template-columns:1fr;}
    .holiday-filter-help{padding-bottom:0;}
    .holiday-table-shell .dt-bottom{
      grid-template-columns:1fr;
      justify-items:center;
    }
    .holiday-table-shell .dt-footer__paginate{justify-self:center;}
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

      <div class="holiday-page-tools">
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

    <div class="card-body">

      <div class="holiday-filters">
          <div class="holiday-filter-field">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="hYear" class="form-select">
              <option value="">All</option>
              @php $y = (int) date('Y'); @endphp
              @for($i = $y - 15; $i <= $y + 1; $i++)
                <option value="{{ $i }}" @selected($i === $y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="holiday-filter-field holiday-filter-help">
            Tip: Change year to auto-load holiday records.
          </div>
      </div>

      <div class="holiday-table-shell">
        <div class="holiday-table-viewport">
          <div class="holiday-table-scroll" role="region" aria-label="Holiday records" tabindex="0">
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
        <div class="dt-bottom-host" data-table-host="holidayTable"></div>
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
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/holiday.js') }}?v={{ filemtime(public_path('js/transaction/holiday.js')) }}"></script>
@endpush
