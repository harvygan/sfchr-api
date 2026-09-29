@extends('layouts.app')

@section('title', 'DTR Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #dtrSearch{
    width:220px;
  }

  #dtrrecord .card-header .btn{
    height:36px;
    padding:0 10px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
    font-size:.88rem;
  }

  #dtrrecord .card-header .btn-dtr-cyan{
    color:#055160;
    background-color:var(--theme-info);
    border-color:var(--theme-info);
  }

  #dtrrecord .card-header .btn-dtr-cyan:hover{
    color:#055160;
    background-color:color-mix(in srgb, var(--theme-info) 94%, black);
    border-color:color-mix(in srgb, var(--theme-info) 94%, black);
  }

  #dtrrecord .card-header .btn-dtr-cyan:focus-visible{
    color:#055160;
    background-color:color-mix(in srgb, var(--theme-info) 94%, black);
    border-color:color-mix(in srgb, var(--theme-info) 94%, black);
    box-shadow:0 0 0 .2rem color-mix(in srgb, var(--theme-info) 35%, transparent);
  }

  #dtrrecord .card-header .btn-dtr-cyan:active{
    color:#055160;
    background-color:color-mix(in srgb, var(--theme-info) 94%, black);
    border-color:color-mix(in srgb, var(--theme-info) 94%, black);
  }

  #dtrrecord .dtr-header-actions{
    margin-left:auto;
    justify-content:flex-end;
    flex:1 1 680px;
    max-width:100%;
    flex-wrap:wrap;
    overflow-x:visible;
  }

  #dtrrecord .dtr-header-title{
    flex:1 1 360px;
    min-width:310px;
  }

  #dtrrecord .dtr-btn-short{
    display:none;
  }

  #dtrrecord .dataTables_wrapper,
  #dtrrecord .dataTables_scroll,
  #dtrrecord .dataTables_scrollBody{
    width:100% !important;
  }

  #dtrrecord .dataTables_scrollBody{
    overflow:visible !important;
  }

  #dtrTable,
  #monthlyTable,
  #dtrAllTable,
  #adjustTable,
  #otPostTable{
    width:100% !important;
    margin:0 !important;
  }

  #dtrTable th, #dtrTable td,
  #monthlyTable th, #monthlyTable td,
  #dtrAllTable th, #dtrAllTable td,
  #adjustTable th, #adjustTable td,
  #otPostTable th, #otPostTable td{
    vertical-align:middle;
  }

  #dtrTable thead th,
  #monthlyTable thead th,
  #dtrAllTable thead th,
  #adjustTable thead th,
  #otPostTable thead th{
    white-space:nowrap;
  }

  #dtrTable tbody td,
  #monthlyTable tbody td,
  #dtrAllTable tbody td,
  #adjustTable tbody td,
  #otPostTable tbody td{
    white-space:nowrap;
  }

  #otPostTable thead th:first-child,
  #otPostTable tbody td:first-child{
    text-align:center;
  }

  #dtrTable tbody td:nth-child(4),
  #monthlyTable tbody td:nth-child(2){
    white-space:normal;
  }

  #bulkPostTableWrap{
    max-height:360px;
    overflow:auto;
  }

  #bulkPostTable th,
  #bulkPostTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .dtr-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .dtr-filters .form-select,
  .dtr-filters .form-control{
    height:38px;
  }

  .dtr-filters .form-label{
    margin:0 0 6px;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
    white-space:nowrap;
    display:block;
  }

  .mini-btn{
    width:30px;
    height:28px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:6px;
    font-size:12px;
  }

  .click-pill{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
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
    line-height:1.2;
  }

  .click-pill:hover{
    background:#dbeafe;
    color:#1d4ed8;
    border-color:#93c5fd;
  }

  .click-pill.posted{
    background:#fef2f2;
    color:#dc2626;
    border:1px solid #fecaca;
  }

  .click-pill.posted:hover{
    background:#fee2e2;
    color:#b91c1c;
    border-color:#fca5a5;
  }

  .click-pill.partially-posted{
    background:#fffbeb;
    color:#b45309;
    border:1px solid #fcd34d;
  }

  .click-pill.partially-posted:hover{
    background:#fef3c7;
    color:#92400e;
    border-color:#f59e0b;
  }

  .allocation-pill-summary{
    display:inline-flex;
    flex-direction:column;
    align-items:center;
    gap:2px;
  }

  .allocation-pill-summary small{
    font-size:.72rem;
    font-weight:600;
    line-height:1.1;
  }

  .click-pill.disabled{
    background:#f1f5f9;
    color:#64748b;
    border:1px solid #cbd5e1;
    cursor:default;
    text-decoration:none;
  }

  .dtr-operation-progress{
    padding:4px 4px 2px;
    text-align:left;
  }

  .dtr-operation-progress__icon{
    width:54px;
    height:54px;
    margin:0 auto 14px;
    border-radius:50%;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#0d6efd;
    background:#eaf3ff;
    font-size:1.8rem;
  }

  .dtr-operation-progress__icon i{
    animation:dtr-progress-spin 1.1s linear infinite;
  }

  .dtr-operation-progress__message{
    min-height:24px;
    margin:0 0 12px;
    color:#475569;
    text-align:center;
  }

  .dtr-operation-progress__track{
    position:relative;
    height:14px;
    overflow:hidden;
    border-radius:999px;
    background:#e9eef5;
    box-shadow:inset 0 1px 2px rgba(15,23,42,.1);
  }

  .dtr-operation-progress__bar{
    position:relative;
    height:100%;
    min-width:6px;
    border-radius:inherit;
    background:linear-gradient(90deg,#0d6efd,#38bdf8,#0d6efd);
    background-size:200% 100%;
    transition:width .35s ease;
    animation:dtr-progress-shimmer 1.25s linear infinite;
  }

  .dtr-operation-progress__meta{
    display:flex;
    justify-content:space-between;
    margin-top:8px;
    color:#334155;
    font-size:.84rem;
    font-weight:600;
  }

  .dtr-operation-progress__hint{
    display:block;
    margin-top:10px;
    color:#94a3b8;
    text-align:center;
  }

  @keyframes dtr-progress-spin{
    to{transform:rotate(360deg)}
  }

  @keyframes dtr-progress-shimmer{
    to{background-position:-200% 0}
  }

  @media (prefers-reduced-motion:reduce){
    .dtr-operation-progress__icon i,
    .dtr-operation-progress__bar{
      animation:none;
    }
  }

  .dtr-header-post-btn{
    border:1px solid #bfdbfe;
    background:#eff6ff;
    color:#1d4ed8;
    font:inherit;
    font-weight:700;
    text-transform:uppercase;
    padding:6px 12px;
    border-radius:8px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    min-width:86px;
    transition:all .15s ease-in-out;
  }

  .dtr-header-post-btn:hover{
    background:#dbeafe;
    border-color:#93c5fd;
    color:#1e40af;
  }

  .dtr-late-post-shortcut{
    width:30px;
    height:30px;
    padding:0;
    font-size:1rem;
    line-height:1;
  }

  #importModal .modal-content,
  #monthlyModal .modal-content,
  #dtrAllModal .modal-content,
  #adjustPasswordModal .modal-content,
  #adjustModal .modal-content,
  #latePostModal .modal-content,
  #otPostModal .modal-content,
  #postListModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #importModal .modal-header,
  #monthlyModal .modal-header,
  #dtrAllModal .modal-header,
  #adjustPasswordModal .modal-header,
  #adjustModal .modal-header,
  #latePostModal .modal-header,
  #otPostModal .modal-header,
  #postListModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9eef5;
  }

  #importModal .modal-footer,
  #monthlyModal .modal-footer,
  #dtrAllModal .modal-footer,
  #adjustPasswordModal .modal-footer,
  #adjustModal .modal-footer,
  #latePostModal .modal-footer,
  #otPostModal .modal-footer,
  #postListModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9eef5;
  }

  #dtrAllTitle,
  #adjustTitle,
  #latePostEmployeeName,
  #otPostEmployeeName{
    word-break:break-word;
  }

  .filters-flex{
    display:flex;
    flex-wrap:wrap;
    gap:12px;
    align-items:flex-end;
    width:100%;
  }

  .filters-flex .filter-item{
    flex:1 1 150px;
    min-width:140px;
  }

  .filters-flex .filter-item.branch-col,
  .filters-flex .filter-item.department-col{
    flex:1.25 1 180px;
  }

  .filters-flex .filter-item.month-col{
    flex:.95 1 140px;
  }

  .filters-flex .filter-item.year-col{
    flex:.75 1 110px;
  }

  .filters-flex .filter-item.cutoff-col{
    flex:.9 1 125px;
  }

  .filters-flex .filter-item.base-from-col,
  .filters-flex .filter-item.base-to-col{
    flex:1 1 165px;
  }

  .filters-flex .filter-item > .form-select,
  .filters-flex .filter-item > .form-control{
    width:100%;
  }

  .adjust-input{
    min-width:90px;
    height:34px;
  }

  .post-mini-input{
    width:80px;
    height:32px;
    text-align:right;
  }

  .late-post-wrap table,
  .late-post-wrap td,
  .late-post-wrap th,
  .ot-post-wrap table,
  .ot-post-wrap td,
  .ot-post-wrap th{
    font-size:.95rem;
  }

  .late-post-wrap .nav-tabs .nav-link{
    border-radius:8px 8px 0 0;
  }

  .late-post-wrap .summary-table td,
  .late-post-wrap .summary-table th{
    padding:.45rem .6rem;
    text-align:center;
  }

  .late-post-wrap .summary-table td.label-cell,
  .late-post-wrap .summary-table th.label-cell{
    text-align:left;
    width:120px;
  }

  .late-post-total{
    font-weight:700;
  }

  .post-form-actions .form-select,
  .post-form-actions .form-control{
    height:38px;
  }

  .late-leave-panel{
    padding:16px;
    background:#f8fafc;
    border:1px solid #e5e7eb;
    border-radius:14px;
  }

  .late-leave-section-title{
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    gap:16px;
    margin-bottom:14px;
  }

  .late-leave-stat{
    height:100%;
    padding:12px 14px;
    background:#fff;
    border:1px solid #e5e7eb;
    border-radius:10px;
  }

  .late-leave-stat .stat-label{
    margin-bottom:5px;
    color:#64748b;
    font-size:.72rem;
    font-weight:700;
    letter-spacing:.04em;
    line-height:1.25;
    text-transform:uppercase;
  }

  .late-leave-stat .stat-value{
    min-height:38px;
    color:#0f172a;
    font-size:1.15rem;
    font-weight:700;
  }

  .late-leave-stat .form-control{
    min-height:38px;
  }

  .late-leave-selection-card{
    height:100%;
    padding:14px;
    background:#fff;
    border:1px solid #e5e7eb;
    border-radius:10px;
  }

  .late-leave-selection-card .selection-title{
    color:#334155;
    font-size:.78rem;
    font-weight:700;
    letter-spacing:.04em;
    text-transform:uppercase;
  }

  .late-leave-selected-bucket{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    margin-top:10px;
    padding:10px 12px;
    color:#1e3a8a;
    background:#eff6ff;
    border:1px solid #bfdbfe;
    border-radius:8px;
  }

  .late-leave-selected-bucket .bucket-name{
    font-weight:700;
  }

  .late-leave-selected-bucket .bucket-code{
    padding:3px 8px;
    color:#1d4ed8;
    background:#dbeafe;
    border-radius:999px;
    font-size:.72rem;
    font-weight:700;
  }

  .late-leave-balance-grid{
    display:grid;
    grid-template-columns:repeat(3, minmax(0, 1fr));
    gap:12px;
  }

  .late-leave-bucket-card{
    width:100%;
    padding:13px;
    color:#334155;
    text-align:left;
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:10px;
    transition:border-color .15s ease, box-shadow .15s ease, background .15s ease;
  }

  .late-leave-bucket-card:hover:not(:disabled){
    border-color:#93c5fd;
    background:#f8fbff;
  }

  .late-leave-bucket-card.is-active{
    color:#1e3a8a;
    background:#eff6ff;
    border-color:#2563eb;
    box-shadow:0 0 0 2px rgba(37,99,235,.12);
  }

  .late-leave-bucket-card:disabled{
    cursor:not-allowed;
    opacity:.48;
  }

  .late-leave-bucket-card .bucket-card-header,
  .late-leave-bucket-card .bucket-card-metric{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:8px;
  }

  .late-leave-bucket-card .bucket-card-header{
    margin-bottom:10px;
    font-weight:700;
  }

  .late-leave-bucket-card .bucket-card-code{
    color:#64748b;
    font-size:.72rem;
    font-weight:700;
  }

  .late-leave-bucket-card .bucket-card-metric{
    color:#64748b;
    font-size:.78rem;
  }

  .late-leave-bucket-card .bucket-card-metric + .bucket-card-metric{
    margin-top:5px;
  }

  .late-leave-bucket-card .bucket-card-metric strong{
    color:#0f172a;
    font-size:.9rem;
  }

  .late-leave-bucket-card .bucket-card-after{
    margin-top:8px;
    padding-top:8px;
    border-top:1px dashed #cbd5e1;
  }

  .late-leave-balance-grid .late-leave-bucket-card.is-active .bucket-card-metric strong{
    color:#1e3a8a;
  }

  @media (max-width: 767.98px){
    .late-leave-balance-grid{
      grid-template-columns:1fr;
    }
  }

  .late-leave-post-period{
    padding:16px;
    background:#eff6ff;
    border:1px solid #bfdbfe;
    border-radius:14px;
  }

  .late-leave-post-period .form-label{
    color:#1e3a8a;
    font-weight:600;
  }

  @media (max-width: 767.98px){
    .late-leave-section-title{
      align-items:stretch;
      flex-direction:column;
    }
  }

  .post-value-cell{
    background:#fff;
  }

  .ot-post-total-box{
    font-size:1.4rem;
    font-weight:700;
    line-height:1;
  }

  @media (max-width: 1199.98px){
    #dtrrecord .dtr-header-actions{
      flex:1 1 520px;
      flex-wrap:wrap;
    }

    #dtrrecord .dtr-btn-full{
      display:none;
    }

    #dtrrecord .dtr-btn-short{
      display:inline;
    }

    .filters-flex .filter-item{
      flex:1 1 calc(25% - 12px);
      min-width:160px;
    }
  }

  @media (max-width: 991.98px){
    #dtrrecord .card-header{
      flex-wrap:wrap;
    }

    #dtrrecord .dtr-header-title,
    #dtrrecord .dtr-header-actions{
      flex:1 1 100%;
      min-width:100%;
    }

    #dtrrecord .dtr-header-actions{
      margin-left:0;
      justify-content:flex-start;
    }

    .filters-flex .filter-item{
      flex:1 1 calc(33.333% - 12px);
      min-width:160px;
    }
  }

  @media (max-width: 767.98px){
    .filters-flex .filter-item{
      flex:1 1 calc(50% - 12px);
      min-width:150px;
    }
  }

  @media (max-width: 575.98px){
    #dtrrecord .dtr-header-actions{
      align-items:stretch !important;
    }

    #dtrrecord .dtr-header-actions .btn,
    #dtrrecord .dtr-header-actions #dtrSearch{
      width:100%;
      justify-content:center;
    }

    .filters-flex .filter-item{
      flex:1 1 100%;
      min-width:100%;
    }
  }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_record_redesign.css') }}?v={{ filemtime(public_path('assets/css/transaction/dtr_record_redesign.css')) }}">
@endpush

@section('content')
<div class="page-section" id="dtrrecord" role="tabpanel">

  <div class="card border-0 shadow-sm dtr-page-card">

    <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2 dtr-page-header">
      <div class="dtr-header-title">
        <h4 class="mb-0 fw-semibold">Final DTR Record</h4>
        <small class="text-muted">Import Raw Machine Logs, review Evaluated DTR, and manage final employee daily time records.</small>
      </div>

      <div class="dtr-header-actions d-flex align-items-center gap-2">
        <button class="btn btn-warning btn-sm" type="button" id="btnImportDtr">
          <i class="fas fa-file-upload" aria-hidden="true"></i>
          <span class="dtr-btn-full">Import Raw Machine Logs</span>
          <span class="dtr-btn-short">Import Logs</span>
        </button>

        <button class="btn btn-primary btn-sm" type="button" id="btnMonthlyDtr">
          <i class="fas fa-calendar-alt" aria-hidden="true"></i>
          <span class="dtr-btn-full">Monthly Schedule Evaluation</span>
          <span class="dtr-btn-short">Monthly DTR</span>
        </button>

        <button class="btn btn-outline-secondary btn-sm" type="button" id="btnPrintAllDtr">
          <i class="fas fa-print" aria-hidden="true"></i> Print All
        </button>

        <button class="btn btn-danger btn-sm" type="button" id="btnDeleteDtrBatch">
          <i class="fas fa-trash" aria-hidden="true"></i> Delete DTR
        </button>

        <button class="btn btn-success btn-sm text-white" type="button" id="btnEvaluateDtrAll">
          <i class="fas fa-check-square" aria-hidden="true"></i>
          <span class="dtr-btn-full">Evaluate Raw Logs</span>
          <span class="dtr-btn-short">Evaluate Logs</span>
        </button>

        <button class="btn btn-outline-secondary btn-sm" type="button" id="btnRefreshDtr">
          <i class="fas fa-sync-alt" aria-hidden="true"></i> Refresh
        </button>

        <input
          type="text"
          id="dtrSearch"
          name="dtr_record_table_search"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
          autocomplete="off"
          autocapitalize="off"
          autocorrect="off"
          spellcheck="false"
        >
      </div>
    </div>

    <div class="card-body p-3 dtr-page-body">
      <div class="dtr-filters" aria-label="Filter DTR records">
        <div class="filters-flex">
          <div class="filter-item branch-col">
            <label class="form-label" for="branch">Branch</label>
            <select class="form-select" id="branch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="filter-item department-col">
            <label class="form-label" for="department">Department</label>
            <select class="form-select" id="department">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="filter-item month-col">
            <label class="form-label" for="periodMonth">Month</label>
            <select class="form-select" id="periodMonth"></select>
          </div>

          <div class="filter-item year-col">
            <label class="form-label" for="periodYear">Year</label>
            <select class="form-select" id="periodYear"></select>
          </div>

          <div class="filter-item cutoff-col" hidden>
            <label class="form-label" for="periodCutoff">Cutoff</label>
            <select class="form-select" id="periodCutoff">
              <option value="1" selected>15th</option>
              <option value="2">30th</option>
              <option value="3">15th and 30th of the Month</option>
            </select>
          </div>

          <div class="filter-item base-from-col">
            <label class="form-label" for="baseDateFrom">Base Date From</label>
            <input type="date" class="form-control" id="baseDateFrom">
          </div>

          <div class="filter-item base-to-col">
            <label class="form-label" for="baseDateTo">Base Date To</label>
            <input type="date" class="form-control" id="baseDateTo">
          </div>
        </div>
      </div>

      <div class="dtr-table-shell">
        <table class="table table-hover align-middle mb-0 w-100" id="dtrTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="120">DTR ID</th>
              <th width="120">Em ID</th>
              <th>Name</th>
              <th width="120">Status</th>
              <th width="100" class="text-center">
                <button type="button" class="dtr-header-post-btn" id="btnBulkLatePost" title="Select all late rows and post" aria-label="Post late rows for all filtered employees">
                  <i class="fas fa-paper-plane" aria-hidden="true"></i> Late
                </button>
              </th>
              <th width="100" class="text-center">
                <button type="button" class="dtr-header-post-btn" id="btnBulkOtPost" title="Select all OT rows and post" aria-label="Post overtime rows for all filtered employees">
                  <i class="fas fa-paper-plane" aria-hidden="true"></i> OT
                </button>
              </th>
              <th width="220" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered">
    <form id="importForm" class="modal-content border-0 shadow-lg" enctype="multipart/form-data">
      @csrf
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">Import Raw Machine Log Files</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <input type="file" name="file" id="importFile" class="form-control" accept=".csv,.txt,.dat,.log" required>
        <small class="text-muted d-block mt-2">Supported machine-log files: CSV, TXT, DAT, and LOG.</small>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="submit" class="btn btn-primary px-4" id="btnSubmitImport">
          <i class="bi bi-check2"></i> OK
        </button>
        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Cancel
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="monthlyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Monthly Schedule Evaluation</h5>
          <small class="text-muted">Activate a saved monthly schedule or revert the employee to the weekly schedule.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <div class="bg-white rounded-3 p-3 shadow-sm mb-3">
          <div class="row g-3 align-items-end">
            <div class="col-md-4">
              <label for="monthlyPeriodMonth" class="form-label fw-semibold mb-1">Schedule Month</label>
              <select id="monthlyPeriodMonth" class="form-select">
                @foreach ([1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'] as $monthNumber => $monthName)
                  <option value="{{ $monthNumber }}">{{ $monthName }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-3">
              <label for="monthlyPeriodYear" class="form-label fw-semibold mb-1">Schedule Year</label>
              <select id="monthlyPeriodYear" class="form-select">
                @for ($monthlyYear = (int) date('Y') - 15; $monthlyYear <= (int) date('Y') + 5; $monthlyYear++)
                  <option value="{{ $monthlyYear }}">{{ $monthlyYear }}</option>
                @endfor
              </select>
            </div>
            <div class="col-md-5">
              <div class="small text-muted">
                Evaluate activates the monthly override. Revert keeps the saved schedule but immediately recalculates that month from the weekly schedule.
              </div>
            </div>
          </div>
        </div>
        <div class="table-responsive bg-white rounded-3 p-2 shadow-sm">
          <table class="table table-hover align-middle mb-0 w-100" id="monthlyTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="130" class="text-center">Status</th>
                <th width="260" class="text-end">
                  <button type="button" class="btn btn-primary btn-sm fw-semibold" id="btnEvaluateMonthlyAll">
                    <i class="bi bi-check2-square"></i> Evaluate All
                  </button>
                </th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="dtrAllModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Evaluated DTR Detail</h5>
          <small class="text-muted" id="dtrAllTitle">Processed attendance detail after schedule and adjustment rules</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <div class="table-responsive bg-white rounded-3 p-2 shadow-sm">
          <table class="table table-hover align-middle mb-0 w-100" id="dtrAllTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th>Date</th>
                <th>AM In</th>
                <th>AM Out</th>
                <th>PM In</th>
                <th>PM Out</th>
                <th>OT In</th>
                <th>OT Out</th>
                <th>Leave</th>
                <th>Prob</th>
                <th>OT DTR</th>
                <th>Allocation Status</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="adjustPasswordModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-sm modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">Password Verification</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <input type="hidden" id="adjustDtrid">
        <input type="hidden" id="adjustEmpName">
        <label class="form-label fw-semibold mb-1">Password</label>
        <input type="password" id="adjustPassword" class="form-control" placeholder="Enter password">
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-primary" id="btnSubmitAdjustPassword">OK</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="adjustModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3 d-flex justify-content-between align-items-center">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Adjust Final DTR Record</h5>
          <small class="text-muted" id="adjustTitle">Manual correction to the final HR/payroll DTR record</small>
        </div>
        <div class="d-flex align-items-center gap-2">
          <button type="button" class="btn btn-outline-primary btn-sm px-3" id="btnAutoFillSchedule">
            <i class="bi bi-magic me-1"></i> Auto Fill Missing Schedule
          </button>
          <button type="button" class="btn-close ms-1" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <div class="table-responsive bg-white rounded-3 p-2 shadow-sm">
          <table class="table table-hover align-middle mb-0 w-100" id="adjustTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">Day</th>
                <th width="110">Date</th>
                <th width="80">Weekday</th>
                <th>AM In</th>
                <th>AM Out</th>
                <th>PM In</th>
                <th>PM Out</th>
                <th>OT In</th>
                <th>OT Out</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-primary px-4" id="btnSaveAdjustments">
          <i class="bi bi-save me-1"></i> Save Changes
        </button>
        <button type="button" class="btn btn-outline-secondary ms-1" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="latePostModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable dtr-post-dialog">
    <div class="modal-content border-0 shadow-lg late-post-wrap dtr-post-modal">
      <div class="modal-header px-4 py-3 dtr-post-header">
        <div class="dtr-modal-heading">
          <span class="dtr-modal-icon"><i class="fas fa-clipboard-list" aria-hidden="true"></i></span>
          <div>
            <h5 class="modal-title fw-semibold mb-1">Late Posting</h5>
            <div class="small text-muted">Post eligible late time to salary or convert it to pooled leave credit.</div>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-3 dtr-post-body">
        <div class="dtr-post-employee mb-3">
          <span class="dtr-employee-icon"><i class="fas fa-user" aria-hidden="true"></i></span>
          <div>
            <div class="dtr-employee-label">Employee</div>
            <div class="dtr-employee-name" id="latePostEmployeeName">Employee</div>
          </div>
        </div>

        <ul class="nav nav-tabs dtr-post-tabs mb-3" id="latePostTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active" id="late-salary-tab" data-bs-toggle="tab" data-bs-target="#lateSalaryPane" type="button" role="tab">
              <i class="fas fa-money-bill-wave" aria-hidden="true"></i> Salary
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="late-leave-tab" data-bs-toggle="tab" data-bs-target="#lateLeavePane" type="button" role="tab">
              <i class="fas fa-calendar-check" aria-hidden="true"></i> Leave Credit
            </button>
          </li>
        </ul>

        <div class="tab-content">
          <div class="tab-pane fade show active" id="lateSalaryPane" role="tabpanel">
            <div class="table-responsive">
              <table class="table table-bordered summary-table mb-3">
                <thead>
                  <tr>
                    <th class="label-cell"></th>
                    <th>Late</th>
                    <th>Equivalent</th>
                    <th>Post</th>
                    <th>Salary</th>
                    <th>Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="label-cell">Day(s)</td>
                    <td id="lateSalaryLateDays">0</td>
                    <td id="lateSalaryEqDays">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryPostDays"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateDays"></td>
                    <td id="lateSalaryTotalDays">0.00</td>
                  </tr>
                  <tr>
                    <td class="label-cell">Hour(s)</td>
                    <td id="lateSalaryLateHours">0</td>
                    <td id="lateSalaryEqHours">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryPostHours"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateHours"></td>
                    <td id="lateSalaryTotalHours">0.00</td>
                  </tr>
                  <tr>
                    <td class="label-cell">Minute(s)</td>
                    <td id="lateSalaryLateMinutes">0</td>
                    <td id="lateSalaryEqMinutes">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="0.0001" class="form-control form-control-sm post-mini-input" id="lateSalaryPostMinutes"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateMinutes"></td>
                    <td id="lateSalaryTotalMinutes">0.00</td>
                  </tr>
                  <tr>
                    <td colspan="5" class="text-end late-post-total">Total</td>
                    <td class="late-post-total" id="lateSalaryGrandTotal">0.00</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="row g-2 align-items-end post-form-actions">
              <div class="col-md-2">
                <label class="form-label">Post Period</label>
                <select class="form-select" id="lateSalaryPostMonth"></select>
              </div>
              <div class="col-md-2">
                <label class="form-label">&nbsp;</label>
                <select class="form-select" id="lateSalaryPostYear"></select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Coverage Type</label>
                <select class="form-select" id="lateSalaryPostSchedule">
                  <option value="regular" selected>Regular Cut-Off</option>
                  <option value="weekly">Weekly</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Post Period</label>
                <select class="form-select" id="lateSalaryPostCutoff"></select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Deduction</label>
                <select class="form-select" id="lateSalaryDeductionType"></select>
              </div>
              <div class="col-md-2 d-grid">
                <button type="button" class="btn btn-success" id="btnSubmitLateSalaryPost"><i class="fas fa-check me-1" aria-hidden="true"></i>Post</button>
              </div>
            </div>
          </div>

          <div class="tab-pane fade" id="lateLeavePane" role="tabpanel">
            <div class="late-leave-panel mb-3">
              <div class="late-leave-section-title">
                <div>
                  <div class="fw-semibold"><i class="fas fa-calendar-check me-2 text-primary" aria-hidden="true"></i>Leave Credit Allocation</div>
                  <div class="small text-muted">Set how many eligible late minutes to convert. Eligible sources are pooled automatically, oldest first, while retaining each source date's schedule basis.</div>
                </div>
                <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border" id="lateLeaveModeBadge">Leave Credit</span>
              </div>
              <div class="row g-3 align-items-stretch">
                <div class="col-lg-5 d-none" id="lateLeaveBucketWrap">
                  <div class="late-leave-selection-card">
                    <div class="selection-title"><i class="fas fa-layer-group me-1" aria-hidden="true"></i>Allocation method</div>
                    <div class="small text-muted mt-1">The system applies leave credit automatically from eligible source dates.</div>
                    <div class="late-leave-selected-bucket">
                      <span class="bucket-name" id="lateLeaveSelectedBucketLabel">Pooled Leave Credit</span>
                      <span class="bucket-code" id="lateLeaveSelectedBucketCode">POOL</span>
                    </div>
                    <input type="hidden" id="lateLeaveBucket" value="">
                    <div class="form-text mt-2" id="lateLeaveBucketHint">Eligible sources are selected automatically from the frozen policy.</div>
                  </div>
                </div>
                <div class="col-lg-7" id="lateLeaveMinutesWrap">
                  <div class="late-leave-selection-card">
                    <div class="selection-title"><i class="fas fa-stopwatch me-1" aria-hidden="true"></i>Minutes to convert</div>
                    <label class="form-label fw-semibold mt-2 mb-1" for="lateLeaveMinutesToPost">Leave credit minutes to post</label>
                    <input type="number" min="1" step="1" class="form-control form-control-lg" id="lateLeaveMinutesToPost" value="0">
                    <div class="d-flex justify-content-between gap-3 mt-2 small text-muted">
                      <span>Eligible: <strong id="lateLeaveTotalEligibleMinutes">0</strong> min</span>
                      <span>Remaining for salary: <strong id="lateLeaveRemainingSalaryMinutes">0</strong> min</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <div class="late-leave-panel late-leave-summary-card mb-3" id="lateLeaveCreditSummary" aria-live="polite">
                <div class="late-leave-section-title mb-2">
                  <div>
                    <div class="fw-semibold">Leave Credit Summary</div>
                    <div class="small text-muted">Server-authoritative preview; posting revalidates the current balance.</div>
                  </div>
                </div>
              <div class="late-leave-summary-grid">
                <div class="late-leave-summary-item"><div class="small text-muted">Total Available Leave Credit</div><div class="fw-semibold"><span id="lateLeaveAvailableBefore">0.000</span> days</div></div>
                <div class="late-leave-summary-item"><div class="small text-muted">Minutes to Convert</div><div class="fw-semibold"><span id="lateLeaveMinutesPreview">0</span> min</div></div>
                <div class="late-leave-summary-item"><div class="small text-muted">Leave Credit to Use</div><div class="fw-semibold"><span id="lateLeaveCreditToUse">0.000</span> days</div></div>
                <div class="late-leave-summary-item"><div class="small text-muted">Remaining After Posting</div><div class="fw-semibold"><span id="lateLeaveRemainingAfter">0.000</span> days</div></div>
                <div class="late-leave-summary-item"><div class="small text-muted">Uncovered Minutes</div><div class="fw-semibold"><span id="lateLeaveUncoveredMinutes">0</span> min</div></div>
                </div>
                <div class="alert alert-warning py-2 px-3 mt-3 mb-0 d-none" id="lateLeavePreviewWarning" role="alert"></div>
                <div id="lateLeaveModeHelp">
                <div class="form-text mt-3">The preview uses server-verified balances. Posting checks the balance again before saving.</div>
              </div>
              </div>
            <div class="late-leave-panel mb-3 d-none" id="lateLeaveCreditBalances">
              <div class="late-leave-section-title mb-2">
                <div>
                  <div class="fw-semibold">Employee leave-credit balances</div>
                  <div class="small text-muted">Select a card to choose the leave type. Remaining is the current balance; Available is the amount that can be posted.</div>
                </div>
              </div>
              <div class="late-leave-balance-grid">
                <button type="button" class="late-leave-bucket-card" data-bucket="vl" aria-pressed="false">
                  <span class="bucket-card-header"><span>Vacation Leave</span><span class="bucket-card-code">VL</span></span>
                  <span class="bucket-card-metric"><span>Remaining</span><strong id="lateLeaveCreditVlRemaining">0.000</strong></span>
                  <span class="bucket-card-metric"><span>Available</span><strong id="lateLeaveCreditVlAvailable">0.000</strong></span>
                  <span class="bucket-card-metric bucket-card-after"><span>After posting</span><strong id="lateLeaveCreditVlAfter">0.000</strong></span>
                </button>
                <button type="button" class="late-leave-bucket-card" data-bucket="sl" aria-pressed="false">
                  <span class="bucket-card-header"><span>Sick Leave</span><span class="bucket-card-code">SL</span></span>
                  <span class="bucket-card-metric"><span>Remaining</span><strong id="lateLeaveCreditSlRemaining">0.000</strong></span>
                  <span class="bucket-card-metric"><span>Available</span><strong id="lateLeaveCreditSlAvailable">0.000</strong></span>
                  <span class="bucket-card-metric bucket-card-after"><span>After posting</span><strong id="lateLeaveCreditSlAfter">0.000</strong></span>
                </button>
                <button type="button" class="late-leave-bucket-card" id="lateLeaveCreditSilBalance" data-bucket="sil" aria-pressed="false">
                  <span class="bucket-card-header"><span>Service Incentive Leave</span><span class="bucket-card-code">SIL</span></span>
                  <span class="bucket-card-metric"><span>Remaining</span><strong id="lateLeaveCreditSilRemaining">0.000</strong></span>
                  <span class="bucket-card-metric"><span>Available</span><strong id="lateLeaveCreditSilAvailable">0.000</strong></span>
                  <span class="bucket-card-metric bucket-card-after"><span>After posting</span><strong id="lateLeaveCreditSilAfter">0.000</strong></span>
                </button>
              </div>
            </div>
            <div class="late-leave-panel mb-3">
              <div class="late-leave-section-title mb-2">
                <div>
                  <div class="fw-semibold"><i class="fas fa-calendar-alt me-2 text-primary" aria-hidden="true"></i>Source coverage</div>
                  <div class="small text-muted">Review the DTR dates included in this allocation.</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="lateLeaveSourceBreakdownToggle">
                  <i class="fas fa-list-alt me-1" aria-hidden="true"></i> View source breakdown
                </button>
              </div>
              <div class="row g-3 mb-0">
                <div class="col-md-4"><div class="small text-muted">Base date frame</div><div class="fw-semibold" id="lateLeaveBaseDateFrame">—</div></div>
                <div class="col-md-4"><div class="small text-muted">Coverage type</div><div class="fw-semibold" id="lateLeaveCoverageType">Regular Cut-Off</div></div>
                <div class="col-md-4"><div class="small text-muted">Schedule basis</div><div class="fw-semibold">Per source date</div></div>
              </div>
            </div>
            <div class="table-responsive d-none mb-3" id="lateLeaveSourceBreakdownWrap">
              <table class="table table-sm table-bordered align-middle mb-0">
                <thead><tr><th>Date</th><th>Source minutes</th><th>Scheduled minutes</th><th>Leave allocated</th><th>Salary allocated</th><th>Unallocated</th></tr></thead>
                <tbody id="lateLeaveSourceBreakdown"></tbody>
              </table>
            </div>
            <div class="late-leave-post-period mb-3">
              <div class="late-leave-section-title">
                <div>
                  <div class="fw-semibold"><i class="fas fa-calendar-alt me-2 text-primary" aria-hidden="true"></i>Payroll Posting Period</div>
                  <div class="small text-muted">Select the payroll month, year, coverage type, and period that will receive this DTR posting.</div>
                </div>
              </div>
              <div class="row g-3 align-items-end post-form-actions">
              <div class="col-md-3">
                <label class="form-label" for="lateLeavePostMonth">Payroll month</label>
                <select class="form-select" id="lateLeavePostMonth" aria-label="Payroll month">
                  @foreach($months as $k => $v)
                    <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label" for="lateLeavePostYear">Payroll year</label>
                <select class="form-select" id="lateLeavePostYear" aria-label="Payroll year">
                  @for($y = $curY; $y >= 2015; $y--)
                    <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
                  @endfor
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label" for="lateLeavePostCoverageType">Coverage Type</label>
                <select class="form-select" id="lateLeavePostCoverageType" aria-label="Coverage Type">
                  <option value="regular" selected>Regular Cut-Off</option>
                  <option value="weekly">Weekly</option>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label" for="lateLeavePostCutoff">Post Period</label>
                <select class="form-select" id="lateLeavePostCutoff" aria-label="Payroll period">
                </select>
              </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top justify-content-between">
        <div class="d-flex align-items-center gap-2 ms-auto">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
            <i class="fas fa-times me-1" aria-hidden="true"></i>Close
          </button>
          <button type="button" class="btn btn-success d-none" id="btnSubmitLateLeavePost">
            <i class="fas fa-check-circle me-1" aria-hidden="true"></i> Post Leave Credit
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="otPostModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg ot-post-wrap">
      <div class="modal-header px-4 py-3">
        <div class="fw-semibold fs-5" id="otPostEmployeeName">Employee</div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <ul class="nav nav-tabs mb-3" id="otPostTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active" id="otToPostTab" data-bs-toggle="tab" data-bs-target="#otToPostPane" type="button" role="tab">To Post</button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="otPostedTab" data-bs-toggle="tab" data-bs-target="#otPostedPane" type="button" role="tab">Posted</button>
          </li>
        </ul>

        <div class="tab-content">
          <div class="tab-pane fade show active" id="otToPostPane" role="tabpanel">
            <div class="table-responsive mb-3">
              <table class="table table-bordered align-middle mb-0 w-100" id="otPostTable">
                <thead class="table-light">
                  <tr>
                    <th width="65" class="text-center">Post</th>
                    <th width="65">No.</th>
                    <th>Date</th>
                    <th width="165">Time Range</th>
                    <th width="120">No of Hr<br><small class="fw-normal">decimal / H:MM</small></th>
                    <th width="120">% Rate</th>
                    <th width="140">Rate per Hr</th>
                    <th width="220">Benefit</th>
                    <th width="140">Total</th>
                  </tr>
                </thead>
                <tbody></tbody>
                <tfoot>
                  <tr>
                    <th colspan="8" class="text-end">Selected Total</th>
                    <th id="otPostGrandTotal">0.00</th>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>

          <div class="tab-pane fade" id="otPostedPane" role="tabpanel">
            <div class="alert alert-light border small py-2 mb-3" id="otPostedCoverage">Posted rows for the selected base period.</div>
            <div class="table-responsive">
              <table class="table table-bordered align-middle mb-0 w-100" id="otPostedTable">
                <thead class="table-light">
                  <tr>
                    <th>No.</th>
                    <th>Date</th>
                    <th>Time Range</th>
                    <th>Benefit</th>
                    <th class="text-end">Total</th>
                    <th width="70"></th>
                  </tr>
                </thead>
                <tbody id="otPostedTableBody">
                  <tr><td colspan="6" class="text-center text-muted py-4">Select the Posted tab to load records.</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="row g-3 align-items-end" id="otPostControls">
          <div class="col-md-2">
            <label class="form-label">Post Period</label>
            <select class="form-select" id="otPostMonth"></select>
          </div>
          <div class="col-md-2">
            <label class="form-label">&nbsp;</label>
            <select class="form-select" id="otPostYear"></select>
          </div>
          <div class="col-md-2">
            <label class="form-label">Schedule Type</label>
            <select class="form-select" id="otPostSchedule">
              <option value="regular" selected>Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Post Period</label>
            <select class="form-select" id="otPostCutoff"></select>
          </div>
          <div class="col-md-2">
            <div class="text-muted small mb-1">Total</div>
            <div class="ot-post-total-box" id="otPostSummaryAmount">0.00</div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-success" id="btnSubmitOtPost">Post</button>
        <button type="button" class="btn btn-danger" id="btnCancelOtPost">Cancel</button>
        <button type="button" class="btn btn-warning text-white" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="bulkPostModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1" id="bulkPostTitle">Bulk Post</h5>
          <small class="text-muted" id="bulkPostSubtitle">Selected employees</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body px-4 py-3">
        <div class="table-responsive border rounded-3" id="bulkPostTableWrap">
          <table class="table table-bordered align-middle mb-0" id="bulkPostTable">
            <thead class="table-light" id="bulkPostTableHead"></thead>
            <tbody id="bulkPostTableBody"></tbody>
            <tfoot id="bulkPostTableFoot"></tfoot>
          </table>
        </div>

        <div class="row g-3 align-items-end mt-3">
          <div class="col-md-2">
            <label class="form-label">Post Period</label>
            <select class="form-select" id="bulkPostMonth"></select>
          </div>
          <div class="col-md-2">
            <label class="form-label">&nbsp;</label>
            <select class="form-select" id="bulkPostYear"></select>
          </div>
          <div class="col-md-2">
            <label class="form-label">Schedule Type</label>
            <select class="form-select" id="bulkPostSchedule">
              <option value="regular" selected>Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Post Period</label>
            <select class="form-select" id="bulkPostCutoff"></select>
          </div>
          <div class="col-md-3" id="bulkLateDeductionWrap">
            <label class="form-label">Deduction</label>
            <select class="form-select" id="bulkLateDeductionType"></select>
          </div>
          <div class="col-md-3" id="bulkOtBenefitWrap">
            <label class="form-label">Type of Benefit</label>
            <select class="form-select" id="bulkOtBenefitType"></select>
          </div>
          <div class="col-md-2">
            <div class="text-muted small mb-1">Total</div>
            <div class="ot-post-total-box" id="bulkPostGrandTotal">0.00</div>
          </div>
        </div>
      </div>
      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-success" id="btnSubmitBulkPost">
          <i class="bi bi-send-check"></i> Post
        </button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="postListModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">List</h5>
          <small class="text-muted" id="postListTitle">Posted records</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body px-4 py-3 bg-light">
        <div class="fw-semibold mb-2" id="postListEmployeeName"></div>
        <div class="table-responsive bg-white rounded-3 p-2 shadow-sm" id="postListTableWrap"></div>
      </div>
      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
  routes: {
    index: "{{ route('transaction.daily_time_record.dtr_record.index') }}",
    branches: "{{ route('transaction.daily_time_record.dtr_record.branches') }}",
    departments: "{{ route('transaction.daily_time_record.dtr_record.departments') }}",
    deductions: "{{ route('transaction.daily_time_record.dtr_record.deductions') }}",
    benefits: "{{ route('transaction.daily_time_record.dtr_record.benefits') }}",
    load: "{{ route('transaction.daily_time_record.dtr_record.load') }}",
    import: "{{ route('transaction.daily_time_record.dtr_record.import') }}",
    delete: "{{ route('transaction.daily_time_record.dtr_record.delete') }}",
    deleteOne: "{{ route('transaction.daily_time_record.dtr_record.delete_one') }}",
    monthlyList: "{{ route('transaction.daily_time_record.dtr_record.monthly.list') }}",
    dtrAll: "{{ route('transaction.daily_time_record.dtr_record.dtr_all') }}",
    leaveCreditSourceOptions: "{{ route('transaction.daily_time_record.dtr_record.leave_credit_source_options') }}",
    adjustmentGrid: "{{ route('transaction.daily_time_record.dtr_record.adjustment_grid') }}",
    verifyAdjustPassword: "{{ route('transaction.daily_time_record.dtr_record.verify_adjust_password') }}",
    updateAdjustment: "{{ route('transaction.daily_time_record.dtr_record.update_adjustment') }}",
    printOne: "{{ route('transaction.daily_time_record.dtr_record.print_one') }}",
    printAll: "{{ route('transaction.daily_time_record.dtr_record.print_all') }}",
    evaluate: "{{ route('transaction.daily_time_record.dtr_record.evaluate') }}",
    evaluatePlan: "{{ route('transaction.daily_time_record.dtr_record.evaluate.plan') }}",
    evaluateBatch: "{{ route('transaction.daily_time_record.dtr_record.evaluate.batch') }}",
    evaluateMonthlyAll: "{{ route('transaction.daily_time_record.dtr_record.evaluate.monthly.all') }}",
    evaluateMonthlyOne: "{{ route('transaction.daily_time_record.dtr_record.evaluate.monthly.one') }}",
    revertMonthlyOne: "{{ route('transaction.daily_time_record.dtr_record.revert.monthly.one') }}",
    evaluateOne: "{{ route('transaction.daily_time_record.dtr_record.evaluate.one') }}",
    evaluateOtOne: "{{ route('transaction.daily_time_record.dtr_record.evaluate.ot.one') }}",
    lateBreakdown: "{{ route('transaction.daily_time_record.dtr_record.late_breakdown') }}",
    otBreakdown: "{{ route('transaction.daily_time_record.dtr_record.ot_breakdown') }}",
    latePostForm: "{{ route('transaction.daily_time_record.dtr_record.late_post_form') }}",
    latePostSalary: "{{ route('transaction.daily_time_record.dtr_record.late_post_salary') }}",
    bulkLatePostForm: "{{ route('transaction.daily_time_record.dtr_record.bulk_late_post_form') }}",
    bulkLatePostSalary: "{{ route('transaction.daily_time_record.dtr_record.bulk_late_post_salary') }}",
    latePostLeave: "{{ route('transaction.daily_time_record.dtr_record.late_post_leave') }}",
    latePostHistory: "{{ route('transaction.daily_time_record.dtr_record.late_post_history') }}",
    latePostHistoryDelete: "{{ route('transaction.daily_time_record.dtr_record.late_post_history_delete') }}",
    otPostForm: "{{ route('transaction.daily_time_record.dtr_record.ot_post_form') }}",
    otPostSave: "{{ route('transaction.daily_time_record.dtr_record.ot_post_save') }}",
    bulkOtPostForm: "{{ route('transaction.daily_time_record.dtr_record.bulk_ot_post_form') }}",
    bulkOtPostSave: "{{ route('transaction.daily_time_record.dtr_record.bulk_ot_post_save') }}",
    otPostHistory: "{{ route('transaction.daily_time_record.dtr_record.ot_post_history') }}",
    otPostHistoryDelete: "{{ route('transaction.daily_time_record.dtr_record.ot_post_history_delete') }}"
  },
  csrfToken: "{{ csrf_token() }}",
  permissions: {
    view: @json(auth()->user()?->can('transdtr dtrrecord') ?? false),
    import: @json(auth()->user()?->can('transdtr dtrrecord import') ?? false),
    print: @json(auth()->user()?->can('transdtr dtrrecord print') ?? false),
    delete: @json(auth()->user()?->can('transdtr dtrrecord delete') ?? false),
    evaluate: @json(auth()->user()?->can('transdtr dtrrecord evaluate') ?? false),
    adjust: @json(auth()->user()?->can('transdtr dtrrecord adjust') ?? false),
    postLate: @json(auth()->user()?->can('transdtr dtrrecord post late') ?? false),
    postOt: @json(auth()->user()?->can('transdtr dtrrecord post ot') ?? false)
  }
};
</script>
<script src="{{ asset('js/transaction/daily_time_record/dtr_record.js') }}?v={{ filemtime(public_path('js/transaction/daily_time_record/dtr_record.js')) }}"></script>
@endpush
