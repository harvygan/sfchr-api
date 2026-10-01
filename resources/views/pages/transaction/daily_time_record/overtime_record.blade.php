@extends('layouts.app')

@section('title', 'Overtime Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/transaction/schedule_tables.css') }}?v={{ filemtime(public_path('css/transaction/schedule_tables.css')) }}">
<style>
  #otSearch{
    width:260px;
  }

  #overtimerecord .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #otPostTable{
    width:100% !important;
    margin:0 !important;
  }

  #otTable th,
  #otTable td,
  #otPostTable th,
  #otPostTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .ot-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .ot-filters .form-select,
  .ot-filters .form-control{
    height:38px;
  }

  .ot-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .ot-num{
    text-align:center;
    font-variant-numeric:tabular-nums;
  }

  .click-pill{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:110px;
    padding:6px 14px;
    border-radius:999px;
    font-size:.95rem;
    font-weight:600;
    background:#eff6ff;
    color:#2563eb;
    border:1px solid #bfdbfe;
    text-decoration:none;
    cursor:pointer;
    transition:all .15s ease-in-out;
  }

  .click-pill:hover{
    background:#dbeafe;
    color:#1d4ed8;
    border-color:#93c5fd;
  }

  .click-pill.disabled{
    background:#f1f5f9;
    color:#64748b;
    border:1px solid #cbd5e1;
    cursor:default;
    text-decoration:none;
  }

  #otPostModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #otPostModal .modal-header,
  #otPostModal .modal-footer{
    background:#f8fafc;
    border-color:#e9eef5;
  }

  #otPostEmployeeName{
    word-break:break-word;
  }

  .ot-post-total-box{
    font-size:1.4rem;
    font-weight:700;
    line-height:1;
  }

  .ot-hours-input{
    width:72px;
    height:30px;
    text-align:right;
  }
</style>
@endpush

@section('content')
<div class="page-section transaction-dtr-pagination-page" id="overtimerecord" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Overtime Record</h5>
        <small class="text-muted">Monitor employee overtime counts per monthly period.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="otSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="ot-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="otBranch">
              <option value="">All Branch</option>
              @foreach($branches as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="otDepartment">
              <option value="">All Department</option>
              @foreach($departments as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="otMonth">
              @php
                $months = [
                  1 => 'January',
                  2 => 'February',
                  3 => 'March',
                  4 => 'April',
                  5 => 'May',
                  6 => 'June',
                  7 => 'July',
                  8 => 'August',
                  9 => 'September',
                  10 => 'October',
                  11 => 'November',
                  12 => 'December'
                ];
                $curM = (int) date('n');
                $curY = (int) date('Y');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="otYear">
              @for($y = $curY; $y >= 2015; $y--)
                <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="otCutoff">
              <optgroup label="Regular Cut-Off">
                <option value="15" selected>15th of the Month</option>
                <option value="30">30th of the Month</option>
                <option value="1530">15th and 30th of the Month</option>
              </optgroup>
              <optgroup label="Weekly">
                <option value="4">1st Week</option>
                <option value="5">2nd Week</option>
                <option value="6">3rd Week</option>
                <option value="7">4th Week</option>
                <option value="8">5th Week</option>
              </optgroup>
            </select>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100 dtr-data-table" id="otTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th width="70">No.</th>
                  <th width="120">Em ID</th>
                  <th>Name</th>
                  <th width="160" class="text-center">No. of OT</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="otTable" data-page-window="adjacent"></div>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="otPostModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-3" id="otPostEmployeeName">Employee</div>

        <div class="table-responsive mb-3">
          <table class="table table-bordered align-middle mb-0 w-100" id="otPostTable">
            <thead class="table-light">
              <tr>
                <th width="70">No.</th>
                <th>Date</th>
                <th width="120">No of Hr</th>
                <th width="120">% Rate</th>
                <th width="140">Rate per Hr</th>
                <th width="140">Total</th>
              </tr>
            </thead>
            <tbody></tbody>
            <tfoot>
              <tr>
                <th colspan="5" class="text-end">Total</th>
                <th id="otPostGrandTotal">0.00</th>
              </tr>
            </tfoot>
          </table>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-md-2">
            <label class="form-label">Post Period</label>
            <select class="form-select" id="otPostMonth">
              @foreach($months as $k => $v)
                <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label">&nbsp;</label>
            <select class="form-select" id="otPostYear">
              @for($y = $curY; $y >= 2015; $y--)
                <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">&nbsp;</label>
            <select class="form-select" id="otPostCutoff">
              <optgroup label="Regular Cut-Off">
                <option value="15">15th of the Month</option>
                <option value="30">30th of the Month</option>
                <option value="1530">15th and 30th of the Month</option>
              </optgroup>
              <optgroup label="Weekly">
                <option value="4">1st Week</option>
                <option value="5">2nd Week</option>
                <option value="6">3rd Week</option>
                <option value="7">4th Week</option>
                <option value="8">5th Week</option>
              </optgroup>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Type of Benefit</label>
            <select class="form-select" id="otBenefitType"></select>
          </div>
          <div class="col-md-2">
            <div class="text-muted small mb-1">Total</div>
            <div class="ot-post-total-box" id="otPostSummaryAmount">0.00</div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-success" id="btnSubmitOtPost">Post</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.daily_time_record.overtime_record.index')),
        load: @json(route('transaction.daily_time_record.overtime_record.load')),
        benefits: @json(route('transaction.daily_time_record.overtime_record.benefits')),
        postForm: @json(route('transaction.daily_time_record.overtime_record.post_form')),
        postSave: @json(route('transaction.daily_time_record.overtime_record.post_save'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transact overtime record view') ?? false),
        download: false,
        post: @json(auth()->user()?->can('transact overtime record post') ?? false)
    }
};
</script>
<script src="{{ asset('js/transaction/daily_time_record/overtime_record.js') }}?v={{ filemtime(public_path('js/transaction/daily_time_record/overtime_record.js')) }}"></script>
@endpush
