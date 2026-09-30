@extends('layouts.app')

@section('title', 'DTR Post - Salary Overtime')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRPost/dtr-post.css') }}?v={{ filemtime(public_path('assets/css/report/DTRPost/dtr-post.css')) }}">
<style>
  #otSearch{
    width:260px;
  }

  .ot-action-btn{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }

  .ot-period{
    display:flex;
    gap:.5rem;
    flex-wrap:nowrap;
    align-items:center;
  }

  .ot-period .form-select{
    min-width:160px;
  }

  @media (max-width:576px){
    .ot-period{
      flex-wrap:wrap;
    }

    .ot-period .form-select{
      width:100%;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section dtr-post-report" id="dtr_salary_overtime" role="tabpanel">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR POST - Salary Overtime</h5>
        <small class="text-muted">Select post period and cutoff, then download or print overtime list.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="otSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="dtr-filters">
        <div class="dtr-filter">
          <label>Post Period</label>
          <div class="ot-period dtr-period-controls">

              <select class="form-select" id="filterMonth">
                <option value="" selected>All Month</option>
                @for($m = 1; $m <= 12; $m++)
                  @php $mv = str_pad($m, 2, '0', STR_PAD_LEFT); @endphp
                  <option value="{{ $mv }}">{{ date('F', mktime(0,0,0,$m,1)) }}</option>
                @endfor
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                <option value="" selected>All Year</option>
                @for($year = $currentYear; $year >= $currentYear - 12; $year--)
                  <option value="{{ $year }}">{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

        <div class="dtr-filter">
            <label>Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="" selected>All Cutoff</option>
              <optgroup label="Regular Cut-Off">
                <option value="15">15th of the Month</option>
                <option value="30">30th of the Month</option>
                <option value="1530">15th &amp; 30th of the Month</option>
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

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 dtr-post-table" id="overtimeTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Name</th>
                  <th class="text-end">Amount</th>
                  <th>Benefits</th>
                  <th class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="overtimeTable"></div>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="overtimeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="OvertimeForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id" />

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-clock me-2 text-primary"></i>
            <span id="OvertimeModalTitle">Update Overtime</span>
          </h5>
          <small class="text-muted" id="OvertimeEmployeeName">Employee</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Type of Benefit</label>
            <select class="form-select" name="benid" id="otBenid">
              <option value="">— Select —</option>
              @foreach(($benefits ?? []) as $b)
                <option value="{{ $b->id }}">
                  {{ $b->name ?: $b->code }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Overtime Pay</label>
            <input type="number" step="0.01" class="form-control" name="amount" id="otAmount" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Post Period (Month)</label>
            <select class="form-select" name="month" id="otMonth">
              @for($m = 1; $m <= 12; $m++)
                @php $mv = str_pad($m, 2, '0', STR_PAD_LEFT); @endphp
                <option value="{{ $mv }}">{{ date('F', mktime(0,0,0,$m,1)) }}</option>
              @endfor
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label">Year</label>
            <select class="form-select" name="year" id="otYear">
              @for($year = $currentYear; $year >= $currentYear - 12; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label">Post Period</label>
            <select class="form-select" name="cutoff" id="otCutoff">
              <optgroup label="Regular Cut-Off">
                <option value="15">15th of the Month</option>
                <option value="30">30th of the Month</option>
                <option value="1530">15th &amp; 30th of the Month</option>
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

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Close
        </button>

        <button type="submit" class="btn btn-primary px-4" id="OvertimeModalSubmit">
          <i class="fas fa-save me-1"></i> Post
        </button>
      </div>

    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
  window.pageConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.DTRPost.OvertimeSalary.list')),
      download: @json(route('report.DTRPost.OvertimeSalary.download')),
      update: @json(route('report.DTRPost.OvertimeSalary.update')),
      delete: @json(route('report.DTRPost.OvertimeSalary.delete'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report dtrpost overtime salary') ?? false),
      download: @json(auth()->user()?->can('report download dtrpost overtime salary') ?? false),
      print: @json(auth()->user()?->can('report download dtrpost overtime salary') ?? false),
      update: @json(auth()->user()?->can('report dtrpost update overtime salary') ?? false),
      delete: @json(auth()->user()?->can('report dtrpost delete overtime salary') ?? false)
    }
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/DTRPost/OvertimeSalary.js') }}"></script>
@endpush
