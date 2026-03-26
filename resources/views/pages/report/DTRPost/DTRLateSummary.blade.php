@extends('layouts.app')

@section('title', 'DTR Late Records')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lateSearch{
    width:260px;
    max-width:100%;
  }

  #dtr_late_records .table-shell{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    min-width:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
  }

  #dtr_late_records .table-responsive{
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

  #dtr_late_records .table-scroll{
    flex:1 1 auto;
    min-height:0;
    max-height:70vh;
    overflow:auto;
    border-radius:10px 10px 0 0;
    background:#fff;
    scrollbar-gutter:stable;
    -webkit-overflow-scrolling:touch;
    isolation:isolate;
  }

  #dtr_late_records .dataTables_wrapper{
    display:flex;
    flex-direction:column;
    flex:1 1 auto;
    min-height:0;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  #dtr_late_records .dt-scroll{
    display:block;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  #dtr_late_records .dt-bottom-host{
    flex:0 0 auto;
    width:100%;
    min-width:0;
    max-width:100%;
    background:#fff;
    border-top:1px solid rgba(15,23,42,.08);
    border-radius:0 0 10px 10px;
    overflow:hidden;
  }

  #dtr_late_records .dt-bottom-host:empty{
    display:none;
  }

  #dtr_late_records .dt-bottom{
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

  #dtr_late_records .dt-footer__length,
  #dtr_late_records .dt-footer__info,
  #dtr_late_records .dt-footer__paginate{
    min-width:0;
  }

  #dtr_late_records .dt-footer__length{
    justify-self:start;
  }

  #dtr_late_records .dt-footer__label{
    display:inline-flex;
    align-items:center;
    gap:8px;
    margin:0;
    color:#374151;
    font-size:13px;
    font-weight:500;
    white-space:nowrap;
  }

  #dtr_late_records .dt-footer__select{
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

  #dtr_late_records .dt-footer__select:focus{
    border-color:rgba(43,87,154,.35);
    box-shadow:0 0 0 .15rem rgba(43,87,154,.10) !important;
  }

  #dtr_late_records .dt-footer__info{
    text-align:center;
    color:#374151;
    font-size:14px;
    font-weight:500;
    white-space:nowrap;
  }

  #dtr_late_records .dt-footer__paginate{
    justify-self:end;
    display:flex;
    align-items:center;
    gap:4px;
    white-space:nowrap;
  }

  #dtr_late_records .dt-page-btn{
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

  #dtr_late_records .dt-page-btn:hover:not(.is-disabled):not(.is-active){
    background:#f8fafc;
    border-color:rgba(15,23,42,.10);
    color:#111827;
  }

  #dtr_late_records .dt-page-btn.is-active{
    background:#fff;
    border-color:rgba(15,23,42,.14);
    color:#111827;
    box-shadow:0 1px 2px rgba(15,23,42,.06);
  }

  #dtr_late_records .dt-page-btn.is-disabled{
    opacity:.45;
    cursor:not-allowed;
  }

  #lateTable{
    table-layout:auto;
    border-collapse:separate;
    border-spacing:0;
    width:max-content;
    min-width:100%;
    margin:0 !important;
  }

  #lateTable thead th{
    position:sticky;
    top:0;
    z-index:5;
    background:#f8fafc;
    text-align:center;
    vertical-align:middle;
    font-size:13px;
    font-weight:600;
    padding:.55rem .6rem;
    white-space:normal;
    line-height:1.25;
    box-shadow:inset 0 -1px 0 rgba(15,23,42,.08);
  }

  #lateTable tbody td{
    font-size:13px;
    padding:.5rem .6rem;
    text-align:center;
    vertical-align:middle;
    white-space:normal;
    line-height:1.3;
    word-break:break-word;
  }

  #lateTable th.sticky-left,
  #lateTable td.sticky-left{
    position:sticky;
    left:0;
    z-index:6;
    background:#fff;
  }

  #lateTable th.sticky-left-2,
  #lateTable td.sticky-left-2{
    position:sticky;
    left:70px;
    z-index:6;
    background:#fff;
  }

  #lateTable thead .sticky-left,
  #lateTable thead .sticky-left-2{
    z-index:8;
    background:#f1f5f9;
  }

  #lateTable th.mini{
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:.03em;
  }

  #lateTable .col-no{
    width:70px;
    min-width:70px;
  }

  #lateTable .col-name{
    min-width:240px;
    width:auto;
    text-align:left !important;
  }

  #lateTable .col-day{
    min-width:56px;
    width:auto;
  }

  #lateTable .col-total{
    min-width:95px;
    width:auto;
  }

  #lateTable .col-days{
    min-width:75px;
    width:auto;
  }

  #lateTable td.sticky-left,
  #lateTable td.sticky-left-2{
    box-shadow:1px 0 0 rgba(15,23,42,.06);
  }

  #lateTable .employee-name{
    display:block;
    white-space:normal !important;
    word-break:break-word;
    text-align:left;
    font-weight:600;
    line-height:1.3;
  }

  #lateTable .cell-value{
    display:block;
    white-space:normal;
    word-break:break-word;
    text-align:center;
  }

  #lateTable tbody tr:nth-child(even) td{
    background:#fcfcfd;
  }

  #lateTable tbody tr:hover td{
    background:#f8fafc;
  }

  #lateTable tbody tr:hover td.sticky-left,
  #lateTable tbody tr:hover td.sticky-left-2{
    background:#f8fafc;
  }

  @media (max-width: 991.98px){
    #dtr_late_records .card-header{
      align-items:stretch !important;
    }

    #lateSearch{
      width:100%;
    }
  }

  @media (max-width: 767.98px){
    #dtr_late_records .dt-bottom{
      grid-template-columns:1fr;
      gap:.65rem;
    }

    #dtr_late_records .dt-footer__length,
    #dtr_late_records .dt-footer__info,
    #dtr_late_records .dt-footer__paginate{
      justify-self:stretch;
    }

    #dtr_late_records .dt-footer__info{
      text-align:left;
      white-space:normal;
    }

    #dtr_late_records .dt-footer__paginate{
      justify-self:start;
      flex-wrap:wrap;
    }

    #lateTable th.sticky-left,
    #lateTable td.sticky-left,
    #lateTable th.sticky-left-2,
    #lateTable td.sticky-left-2{
      position:static;
      left:auto;
      box-shadow:none;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="dtr_late_records" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Late Records</h5>
        <small class="text-muted">Late / Undertime record per employee</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lateSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-primary btn-sm px-3" id="btnView" type="button">
          <i class="bi bi-arrow-repeat"></i> View
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-4">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              @foreach([
                '01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June',
                '07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'
              ] as $k=>$m)
                <option value="{{ $k }}">{{ $m }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-1 col-md-2">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear" name="year">
              @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-bordered align-middle mb-0" id="lateTable">
              <thead class="table-light" id="lateThead"></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="lateTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
  window.pageConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.DTRPost.DTRLateSummary.list')),
      download: @json(route('report.DTRPost.DTRLateSummary.download'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report dtrpost late summary') ?? false),
      download: @json(auth()->user()?->can('report download dtrpost late summary') ?? false),
      print: @json(auth()->user()?->can('report download dtrpost late summary') ?? false)
    }
  };
</script>
<script src="{{ asset('js/report/DTRPost/DTRLateSummary.js') }}"></script>
@endpush