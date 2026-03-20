@extends('layouts.app')

@section('title', 'DTR Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #dtrSearch{
    width:260px;
  }

  #dtrrecord .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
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

  #dtrTable tbody td:nth-child(4),
  #monthlyTable tbody td:nth-child(2){
    white-space:normal;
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

  .click-pill.disabled{
    background:#f1f5f9;
    color:#64748b;
    border:1px solid #cbd5e1;
    cursor:default;
    text-decoration:none;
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

  .post-value-cell{
    background:#fff;
  }

  .ot-post-total-box{
    font-size:1.4rem;
    font-weight:700;
    line-height:1;
  }

  @media (max-width: 1199.98px){
    .filters-flex .filter-item{
      flex:1 1 calc(25% - 12px);
      min-width:160px;
    }
  }

  @media (max-width: 991.98px){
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
    .filters-flex .filter-item{
      flex:1 1 100%;
      min-width:100%;
    }

    #dtrSearch{
      width:100%;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="dtrrecord" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Record</h5>
        <small class="text-muted">Import, review, and manage employee daily time records.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <button class="btn btn-warning btn-sm" type="button" onclick="openImportModal()">
          <i class="bi bi-file-earmark-arrow-up"></i> Import DTR
        </button>

        <button class="btn btn-primary btn-sm" type="button" onclick="openMonthlyModal()">
          <i class="bi bi-calendar3"></i> Monthly DTR
        </button>

        <button class="btn btn-success btn-sm text-white" type="button" onclick="printAllDtr()">
          <i class="bi bi-printer"></i> Print All
        </button>

        <button class="btn btn-danger btn-sm" type="button" onclick="deleteDtrBatch()">
          <i class="bi bi-trash"></i> Delete DTR
        </button>

        <button class="btn btn-info btn-sm" type="button" onclick="evaluateDtrAll()">
          <i class="bi bi-check2-square"></i> Evaluate DTR
        </button>

        <input
          type="text"
          id="dtrSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="dtr-filters">
        <div class="filters-flex">
          <div class="filter-item branch-col">
            <label class="form-label">Branch</label>
            <select class="form-select" id="branch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="filter-item department-col">
            <label class="form-label">Department</label>
            <select class="form-select" id="department">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="filter-item month-col">
            <label class="form-label">Month</label>
            <select class="form-select" id="periodMonth"></select>
          </div>

          <div class="filter-item year-col">
            <label class="form-label">Year</label>
            <select class="form-select" id="periodYear"></select>
          </div>

          <div class="filter-item cutoff-col">
            <label class="form-label">Cutoff</label>
            <select class="form-select" id="periodCutoff">
              <option value="1" selected>15th</option>
              <option value="2">30th</option>
              <option value="3">One Month</option>
            </select>
          </div>

          <div class="filter-item base-from-col">
            <label class="form-label">Base Date From</label>
            <input type="date" class="form-control" id="baseDateFrom">
          </div>

          <div class="filter-item base-to-col">
            <label class="form-label">Base Date To</label>
            <input type="date" class="form-control" id="baseDateTo">
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="dtrTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="120">DTR ID</th>
              <th width="120">Em ID</th>
              <th>Name</th>
              <th width="120">Status</th>
              <th width="100" class="text-center">Late</th>
              <th width="100" class="text-center">OT</th>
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
        <h5 class="modal-title fw-semibold mb-0">Import Files</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <input type="file" name="file" id="importFile" class="form-control" required>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="submit" class="btn btn-primary px-4">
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
          <h5 class="modal-title fw-semibold mb-1">Monthly Schedule List</h5>
          <small class="text-muted">Evaluate employee monthly DTR records for the selected period.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <div class="table-responsive bg-white rounded-3 p-2 shadow-sm">
          <table class="table table-hover align-middle mb-0 w-100" id="monthlyTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="220" class="text-end">
                  <button type="button" class="btn btn-primary btn-sm fw-semibold" onclick="evaluateMonthlyAll()">
                    <i class="bi bi-check2-square"></i> Evaluate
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
          <h5 class="modal-title fw-semibold mb-1">DTR Detail</h5>
          <small class="text-muted" id="dtrAllTitle">Employee DTR details</small>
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
        <button type="button" class="btn btn-primary" onclick="submitAdjustPassword()">OK</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="adjustModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Adjust DTR</h5>
          <small class="text-muted" id="adjustTitle">Employee DTR adjustment</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <div class="table-responsive bg-white rounded-3 p-2 shadow-sm">
          <table class="table table-hover align-middle mb-0 w-100" id="adjustTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="90">Day</th>
                <th width="120">Date</th>
                <th width="90">Weekday</th>
                <th>AM In</th>
                <th>AM Out</th>
                <th>PM In</th>
                <th>PM Out</th>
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

<div class="modal fade" id="latePostModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg late-post-wrap">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">Post Form</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-2" id="latePostEmployeeName">Employee</div>

        <ul class="nav nav-tabs mb-3" id="latePostTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active" id="late-salary-tab" data-bs-toggle="tab" data-bs-target="#lateSalaryPane" type="button" role="tab">
              Salary
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="late-leave-tab" data-bs-toggle="tab" data-bs-target="#lateLeavePane" type="button" role="tab">
              Leave Credit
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
              <div class="col-md-3">
                <label class="form-label">&nbsp;</label>
                <select class="form-select" id="lateSalaryPostCutoff">
                  <option value="1">15th of the Month</option>
                  <option value="2">30th of the Month</option>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label">Deduction</label>
                <select class="form-select" id="lateSalaryDeductionType"></select>
              </div>
              <div class="col-md-2 d-grid">
                <button type="button" class="btn btn-success" onclick="submitLateSalaryPost()">Post</button>
              </div>
            </div>
          </div>

          <div class="tab-pane fade" id="lateLeavePane" role="tabpanel">
            <div class="table-responsive">
              <table class="table table-bordered summary-table mb-3">
                <thead>
                  <tr>
                    <th>SL Rem: <span id="lateLeaveSlRem">0</span></th>
                    <th>VL Rem: <span id="lateLeaveVlRem">0</span></th>
                    <th colspan="3">Total Leave Remaining: <span id="lateLeaveTotalRem">0</span></th>
                  </tr>
                  <tr>
                    <th class="label-cell"></th>
                    <th>Late</th>
                    <th>Equivalent</th>
                    <th>SL Post</th>
                    <th>VL Post</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="label-cell">Day(s)</td>
                    <td id="lateLeaveLateDays">0</td>
                    <td id="lateLeaveEqDays">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveSlDays"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveVlDays"></td>
                  </tr>
                  <tr>
                    <td class="label-cell">Hour(s)</td>
                    <td id="lateLeaveLateHours">0</td>
                    <td id="lateLeaveEqHours">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveSlHours"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveVlHours"></td>
                  </tr>
                  <tr>
                    <td class="label-cell">Minute(s)</td>
                    <td id="lateLeaveLateMinutes">0</td>
                    <td id="lateLeaveEqMinutes">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="0.0001" class="form-control form-control-sm post-mini-input" id="lateLeaveSlMinutes"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="0.0001" class="form-control form-control-sm post-mini-input" id="lateLeaveVlMinutes"></td>
                  </tr>
                  <tr>
                    <td colspan="3" class="text-end late-post-total">Total</td>
                    <td class="late-post-total" id="lateLeaveSlTotal">0.000</td>
                    <td class="late-post-total" id="lateLeaveVlTotal">0.000</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="row g-2 align-items-end post-form-actions">
              <div class="col-md-4">
                <label class="form-label">Post Date</label>
                <input type="date" class="form-control" id="lateLeavePostDate">
              </div>
              <div class="col-md-2 d-grid">
                <button type="button" class="btn btn-success" onclick="submitLateLeavePost()">Post</button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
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
        <div class="table-responsive mb-3">
          <table class="table table-bordered align-middle mb-0 w-100" id="otPostTable">
            <thead class="table-light">
              <tr>
                <th width="80">No.</th>
                <th>Date</th>
                <th width="140">No of Hr</th>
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
            <select class="form-select" id="otPostMonth"></select>
          </div>
          <div class="col-md-2">
            <label class="form-label">&nbsp;</label>
            <select class="form-select" id="otPostYear"></select>
          </div>
          <div class="col-md-3">
            <label class="form-label">&nbsp;</label>
            <select class="form-select" id="otPostCutoff">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Type of Benefit</label>
            <select class="form-select" id="otPostBenefitType"></select>
          </div>
          <div class="col-md-2">
            <div class="text-muted small mb-1">Total</div>
            <div class="ot-post-total-box" id="otPostSummaryAmount">0.00</div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-success" onclick="submitOtPost()">Post</button>
        <button type="button" class="btn btn-danger" onclick="cancelOtPost()">Cancel</button>
        <button type="button" class="btn btn-warning text-white" data-bs-dismiss="modal">Close</button>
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
let dtrAutoTimer = null;
let importModal = null;
let monthlyModal = null;
let dtrAllModal = null;
let adjustPasswordModal = null;
let adjustModal = null;
let latePostModal = null;
let otPostModal = null;
let postListModal = null;
let postListMode = 'late';

let latePostState = {
  dtrid: '',
  employeeName: '',
  payload: null
};

let otPostState = {
  dtrid: '',
  employeeName: '',
  payload: null
};

const dtDom =
  "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

const dtrTable = $('#dtrTable').DataTable({
  deferRender: true,
  processing: true,
  paging: true,
  searching: true,
  ordering: false,
  lengthChange: true,
  autoWidth: false,
  responsive: false,
  scrollX: false,
  dom: dtDom,
  pageLength: 10,
  language: {
    emptyTable: 'No DTR records found.'
  },
  columnDefs: [
    { targets: [7], orderable: false, searchable: false, className: 'text-center' }
  ]
});

const monthlyTable = $('#monthlyTable').DataTable({
  deferRender: true,
  processing: true,
  paging: true,
  searching: true,
  ordering: false,
  lengthChange: true,
  autoWidth: false,
  responsive: false,
  scrollX: false,
  dom: dtDom,
  pageLength: 10,
  language: {
    emptyTable: 'No monthly schedule records found.'
  },
  columnDefs: [
    { targets: [2], orderable: false, searchable: false, className: 'text-end' }
  ]
});

const dtrAllTable = $('#dtrAllTable').DataTable({
  deferRender: true,
  processing: true,
  paging: true,
  searching: true,
  ordering: false,
  lengthChange: true,
  autoWidth: false,
  responsive: false,
  scrollX: false,
  dom: dtDom,
  pageLength: 10,
  language: {
    emptyTable: 'No DTR detail records found.'
  }
});

const adjustTable = $('#adjustTable').DataTable({
  deferRender: true,
  processing: true,
  paging: true,
  searching: false,
  ordering: false,
  lengthChange: false,
  autoWidth: false,
  responsive: false,
  scrollX: false,
  dom: "t",
  language: {
    emptyTable: 'No adjustment records found.'
  }
});

const otPostTable = $('#otPostTable').DataTable({
  deferRender: true,
  processing: false,
  paging: false,
  searching: false,
  ordering: false,
  lengthChange: false,
  autoWidth: false,
  responsive: false,
  scrollX: false,
  info: false,
  dom: 't',
  language: {
    emptyTable: 'No OT posting rows found.'
  }
});

let postListTable = null;

function buildPostListTable(mode) {
  const headHtml = mode === 'late'
    ? `<tr><th width="70">No.</th><th>Period</th><th width="160">No of Late</th><th width="160">Remark</th><th width="90"></th></tr>`
    : `<tr><th width="70">No.</th><th>Source Period</th><th>Post Period</th><th width="140">Total</th><th>Benefit</th><th width="90"></th></tr>`;

  $('#postListTableWrap').html(`
    <table class="table table-hover align-middle mb-0 w-100" id="postListTable">
      <thead class="table-light text-uppercase small">${headHtml}</thead>
      <tbody></tbody>
    </table>
  `);

  postListTable = $('#postListTable').DataTable({
    deferRender: true,
    processing: false,
    paging: true,
    searching: false,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    pageLength: 10,
    language: {
      emptyTable: mode === 'late' ? 'No posted late records found.' : 'No posted OT records found.'
    }
  });
}

$(document).ready(function () {
  importModal = new bootstrap.Modal(document.getElementById('importModal'));
  monthlyModal = new bootstrap.Modal(document.getElementById('monthlyModal'));
  dtrAllModal = new bootstrap.Modal(document.getElementById('dtrAllModal'));
  adjustPasswordModal = new bootstrap.Modal(document.getElementById('adjustPasswordModal'));
  adjustModal = new bootstrap.Modal(document.getElementById('adjustModal'));
  latePostModal = new bootstrap.Modal(document.getElementById('latePostModal'));
  otPostModal = new bootstrap.Modal(document.getElementById('otPostModal'));
  postListModal = new bootstrap.Modal(document.getElementById('postListModal'));
  buildPostListTable('late');

  const s2Base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  $('#dtrSearch').on('keyup', function () {
    dtrTable.search(this.value).draw();
  });

  $('#branch, #department, #baseDateFrom, #baseDateTo').on('change', function () {
    autoLoadDtr();
  });

  $('#periodMonth, #periodYear, #periodCutoff').on('change', function () {
    syncLegacyBaseDates();
    autoLoadDtr();
  });

  $('#importForm').on('submit', function (e) {
    e.preventDefault();

    const file = document.getElementById('importFile').files[0];
    if (!file) {
      Swal.fire('Validation', 'Please choose a file.', 'warning');
      return;
    }

    const fd = new FormData(this);

    ajaxRequest({
      method: 'POST',
      url: @json(route('transaction.daily_time_record.dtr_record.import')),
      data: fd,
      processData: false,
      contentType: false,
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({
            icon: 'success',
            title: 'Imported!',
            text: res.message || 'Import complete.',
            timer: 1200,
            showConfirmButton: false
          });
          importModal.hide();
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Import failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Import failed.', 'error');
      }
    });
  });

  $('#lateSalaryPostDays, #lateSalaryPostHours, #lateSalaryPostMinutes, #lateSalaryRateDays, #lateSalaryRateHours, #lateSalaryRateMinutes').on('input', computeLateSalaryTotals);
  $('#lateLeaveSlDays, #lateLeaveSlHours, #lateLeaveSlMinutes, #lateLeaveVlDays, #lateLeaveVlHours, #lateLeaveVlMinutes').on('input', computeLateLeaveTotals);

initPage().then(function () {
  if ($.fn.select2) {

   
    $('#branch').select2({
      ...s2Base,
      placeholder: 'All Branch',
      allowClear: true
    });

    $('#department').select2({
      ...s2Base,
      placeholder: 'All Department',
      allowClear: true
    });

    $('#periodMonth, #periodYear, #periodCutoff').select2({
      ...s2Base  
    });

    $('#lateSalaryPostMonth, #lateSalaryPostYear, #lateSalaryPostCutoff, #lateSalaryDeductionType').select2({
      ...s2Base,
      dropdownParent: $('#latePostModal') // required for modal
    });

    $('#otPostMonth, #otPostYear, #otPostCutoff, #otPostBenefitType').select2({
      ...s2Base,
      dropdownParent: $('#otPostModal') // required for modal
    });
  }
});
});

function autoLoadDtr() {
  clearTimeout(dtrAutoTimer);
  dtrAutoTimer = setTimeout(function () {
    loadDtrRecords();
  }, 250);
}

function initPage() {
  return Promise.all([
    loadBranches(),
    loadDepartments(),
    initPeriodDropdowns(),
    loadDeductions(),
    loadBenefits()
  ]).then(function () {
    syncLegacyBaseDates();
    loadDtrRecords();
  }).catch(function () {
    syncLegacyBaseDates();
    loadDtrRecords();
  });
}

function initPeriodDropdowns() {
  return new Promise(function (resolve) {
    const months = [
      { v: 1, t: 'January' },
      { v: 2, t: 'February' },
      { v: 3, t: 'March' },
      { v: 4, t: 'April' },
      { v: 5, t: 'May' },
      { v: 6, t: 'June' },
      { v: 7, t: 'July' },
      { v: 8, t: 'August' },
      { v: 9, t: 'September' },
      { v: 10, t: 'October' },
      { v: 11, t: 'November' },
      { v: 12, t: 'December' }
    ];

    const now = new Date();
    const curM = now.getMonth() + 1;
    const curY = now.getFullYear();

    const $m = $('#periodMonth, #lateSalaryPostMonth, #otPostMonth');
    $m.empty();

    months.forEach(function (x) {
      $m.append(`<option value="${x.v}" ${x.v === curM ? 'selected' : ''}>${x.t}</option>`);
    });

    const $y = $('#periodYear, #lateSalaryPostYear, #otPostYear');
    $y.empty();

    for (let yy = curY; yy >= 2005; yy--) {
      $y.append(`<option value="${yy}" ${yy === curY ? 'selected' : ''}>${yy}</option>`);
    }

    const defaultPostCutoff = ['1', '2'].includes(String($('#periodCutoff').val() || '1'))
      ? String($('#periodCutoff').val() || '1')
      : '1';

    $('#lateSalaryPostCutoff').val(defaultPostCutoff);
    $('#otPostCutoff').val(defaultPostCutoff);

    resolve();
  });
}

function syncLegacyBaseDates() {
  const month = parseInt($('#periodMonth').val(), 10);
  const year = parseInt($('#periodYear').val(), 10);
  const cutoff = String($('#periodCutoff').val() || '1');

  if (!month || !year) {
    return;
  }

  let start;

  if (cutoff === '1') {
    start = new Date(year, month - 2, 26);
    const end = new Date(start);
    end.setDate(end.getDate() + 15);

    $('#baseDateFrom').val(toIsoDate(start));
    $('#baseDateTo').val(toIsoDate(end));
    return;
  }

  if (cutoff === '2') {
    start = new Date(year, month - 1, 11);
    const end = new Date(start);
    end.setDate(end.getDate() + 15);

    $('#baseDateFrom').val(toIsoDate(start));
    $('#baseDateTo').val(toIsoDate(end));
    return;
  }

  const daysInMonth = new Date(year, month, 0).getDate();
  start = new Date(year, month - 1, 1);
  const end = new Date(start);
  end.setDate(end.getDate() + daysInMonth - 1);

  $('#baseDateFrom').val(toIsoDate(start));
  $('#baseDateTo').val(toIsoDate(end));
}

function getFilters() {
  const month = parseInt($('#periodMonth').val(), 10);
  const year = parseInt($('#periodYear').val(), 10);
  const cutoff = parseInt($('#periodCutoff').val(), 10);

  return {
    branch: $('#branch').val() || '',
    department: $('#department').val() || '',
    month: Number.isNaN(month) ? '' : month,
    year: Number.isNaN(year) ? '' : year,
    cutoff: Number.isNaN(cutoff) ? '' : cutoff,
    base_from: $('#baseDateFrom').val() || '',
    base_to: $('#baseDateTo').val() || ''
  };
}

function toIsoDate(dateObj) {
  const y = dateObj.getFullYear();
  const m = String(dateObj.getMonth() + 1).padStart(2, '0');
  const d = String(dateObj.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

function loadBranches() {
  return new Promise(function (resolve) {
    ajaxRequest({
      method: 'GET',
      url: @json(route('transaction.daily_time_record.dtr_record.branches')),
      data: null,
      successCallback: function (res) {
        const rows = res.data || [];
        const $branch = $('#branch');
        $branch.empty().append('<option value="">All Branch</option>');

        rows.forEach(function (row) {
          $branch.append(`<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`);
        });

        if ($('#branch').hasClass('select2-hidden-accessible')) { $('#branch').trigger('change.select2'); }
        resolve();
      },
      errorCallback: function () {
        $('#branch').empty().append('<option value="">All Branch</option>');
        if ($('#branch').hasClass('select2-hidden-accessible')) { $('#branch').trigger('change.select2'); }
        resolve();
      }
    });
  });
}

function loadDepartments() {
  return new Promise(function (resolve) {
    ajaxRequest({
      method: 'GET',
      url: @json(route('transaction.daily_time_record.dtr_record.departments')),
      data: null,
      successCallback: function (res) {
        const rows = res.data || [];
        const $department = $('#department');
        $department.empty().append('<option value="">All Department</option>');

        rows.forEach(function (row) {
          $department.append(`<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`);
        });

        if ($('#department').hasClass('select2-hidden-accessible')) { $('#department').trigger('change.select2'); }
        resolve();
      },
      errorCallback: function () {
        $('#department').empty().append('<option value="">All Department</option>');
        if ($('#department').hasClass('select2-hidden-accessible')) { $('#department').trigger('change.select2'); }
        resolve();
      }
    });
  });
}


function loadDeductions() {
  return new Promise(function (resolve) {
    ajaxRequest({
      method: 'GET',
      url: @json(route('transaction.daily_time_record.dtr_record.deductions')),
      data: null,
      successCallback: function (res) {
        const rows = res.data || [];
        const $el = $('#lateSalaryDeductionType');
        $el.empty().append('<option value="">Select Deduction</option>');

        rows.forEach(function (row) {
          const label = row.code ? `${row.code} - ${row.name || ''}` : (row.name || '');
          $el.append(`<option value="${row.id}">${escapeHtml(label)}</option>`);
        });

        resolve();
      },
      errorCallback: function () {
        $('#lateSalaryDeductionType').empty().append('<option value="">Select Deduction</option>');
        resolve();
      }
    });
  });
}

function loadBenefits() {
  return new Promise(function (resolve) {
    ajaxRequest({
      method: 'GET',
      url: @json(route('transaction.daily_time_record.dtr_record.benefits')),
      data: null,
      successCallback: function (res) {
        const rows = res.data || [];
        const $el = $('#otPostBenefitType');
        $el.empty().append('<option value="">Select Benefit Type</option>');

        rows.forEach(function (row) {
          const label = row.code ? `${row.code} - ${row.name || ''}` : (row.name || '');
          $el.append(`<option value="${row.id}">${escapeHtml(label)}</option>`);
        });

        resolve();
      },
      errorCallback: function () {
        $('#otPostBenefitType').empty().append('<option value="">Select Benefit Type</option>');
        resolve();
      }
    });
  });
}

function loadDtrRecords() {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.load')),
    data: f,
    successCallback: function (res) {
      const list = res.data?.list || [];

      const rows = list.map(function (r, idx) {
        const dtrid = r.dtrid || '';
        const empid = r.empid || '';
        const name = r.name || '';
        const status = r.status || '';
        const late = r.late || '0';
        const ot = r.ot || '0';
        const employeeRowId = r.employee_row_id || '';
        const lateMinutes = Number(r.late_minutes || 0);
        const otMinutes = Number(r.ot_minutes || 0);

        const postedLateMinutes = Number(r.posted_late_minutes || 0);
        const postedLateCount = Number(r.posted_late_count || 0);
        const postedLateLabel = r.posted_late || late || '0';
        const postedOtCount = Number(r.posted_ot_count || 0);
        const postedOtLabel = r.posted_ot_label || (ot || 'Posted');

        const lateHtml = postedLateCount > 0
          ? `<span class="click-pill posted" onclick="openLatePostedList('${escapeJs(dtrid)}','${escapeJs(name)}')">${escapeHtml(postedLateLabel)}</span>`
          : (lateMinutes > 0
              ? `<span class="click-pill" onclick="openLatePostModal('${escapeJs(dtrid)}','${escapeJs(name)}')">${escapeHtml(late)}</span>`
              : `<span class="click-pill disabled">${escapeHtml(late)}</span>`);

        const otHtml = postedOtCount > 0
          ? `<span class="click-pill posted" onclick="openOtPostedList('${escapeJs(dtrid)}','${escapeJs(name)}')">${escapeHtml(postedOtLabel)}</span>`
          : (otMinutes > 0
              ? `<span class="click-pill" onclick="openOtPostModal('${escapeJs(dtrid)}','${escapeJs(name)}')">${escapeHtml(ot)}</span>`
              : `<span class="click-pill disabled">${escapeHtml(ot)}</span>`);

        const printOneUrl = @json(route('transaction.daily_time_record.dtr_record.print_one')) +
          '?employee_id=' + encodeURIComponent(employeeRowId) +
          '&dtrid=' + encodeURIComponent(dtrid) +
          '&month=' + encodeURIComponent(f.month) +
          '&year=' + encodeURIComponent(f.year) +
          '&cutoff=' + encodeURIComponent(f.cutoff) +
          '&base_from=' + encodeURIComponent(f.base_from || '') +
          '&base_to=' + encodeURIComponent(f.base_to || '');

        const actions = `
          <div class="d-flex justify-content-center gap-1">
            <button type="button" class="btn btn-outline-secondary" title="DTR Detail" onclick="openDtrAll('${escapeJs(dtrid)}','${escapeJs(name)}')">
              <i class="bi bi-list-ul"></i>
            </button>
            <button type="button" class="btn btn-outline-success " title="Adjust" onclick="openAdjustPassword('${escapeJs(dtrid)}','${escapeJs(name)}')">
              <i class="bi bi-pencil-square"></i>
            </button>
            <button type="button" class="btn btn-outline-primary" title="Evaluate" onclick="evaluateOneMonthly('${escapeJs(dtrid)}','${escapeJs(name)}')">
              <i class="bi bi-check2-square"></i>
            </button>
            <button type="button" class="btn btn-outline-primary" title="OT Evaluate" onclick="evaluateOneOt('${escapeJs(dtrid)}')">
              <i class="bi bi-check2"></i>
            </button>
            <button type="button" class="btn btn-outline-success" title="Print" onclick="window.open('${printOneUrl}', '_blank')">
              <i class="bi bi-printer"></i>
            </button>
            <button type="button" class="btn btn-outline-danger" title="Delete" onclick="deleteOneDtr('${escapeJs(dtrid)}','${escapeJs(name)}')">
              <i class="fas fa-trash"></i>
            </button>
          </div>
        `;

        return [
          r.no ?? (idx + 1),
          escapeHtml(dtrid),
          escapeHtml(empid),
          escapeHtml(name),
          escapeHtml(status),
          lateHtml,
          otHtml,
          actions
        ];
      });

      dtrTable.clear().rows.add(rows).draw(false);
      dtrTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR records.', 'error');
      dtrTable.clear().draw(false);
    }
  });
}

function openImportModal() {
  document.getElementById('importFile').value = '';
  importModal.show();
}

function openMonthlyModal() {
  monthlyModal.show();

  const f = getFilters();

  if (!f.month || !f.year) {
    return;
  }

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.monthly.list')),
    data: f,
    successCallback: function (res) {
      const list = res.data?.list || [];

      const rows = list.map(function (r, idx) {
        return [
          r.no ?? (idx + 1),
          escapeHtml(r.employee_name || ''),
          `<div class="text-end">
            <button type="button" class="btn btn-warning btn-sm" onclick="evaluateMonthlyOne('${escapeJs(r.employee_id)}')">
              Evaluate
            </button>
          </div>`
        ];
      });

      monthlyTable.clear().rows.add(rows).draw(false);
      monthlyTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      monthlyTable.clear().draw(false);
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load monthly schedule list.', 'error');
    }
  });
}

function openDtrAll(dtrid, name) {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  $('#dtrAllTitle').text(name + ' (' + dtrid + ')');
  dtrAllModal.show();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.dtr_all')),
    data: Object.assign({ dtrid: dtrid }, f),
    successCallback: function (res) {
      const list = res.data?.list || [];

      const rows = list.map(function (r) {
        return [
          escapeHtml(r.dtrdate ?? ''),
          escapeHtml(r.amin ?? ''),
          escapeHtml(r.amout ?? ''),
          escapeHtml(r.pmin ?? ''),
          escapeHtml(r.pmout ?? ''),
          escapeHtml(r.otin ?? ''),
          escapeHtml(r.otout ?? ''),
          escapeHtml(r.olev ?? ''),
          escapeHtml(r.cntprob ?? ''),
          escapeHtml(r.otdtr ?? '')
        ];
      });

      dtrAllTable.clear().rows.add(rows).draw(false);
      dtrAllTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      dtrAllTable.clear().draw(false);
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR detail.', 'error');
    }
  });
}

function openLatePostModal(dtrid, name) {
  const f = getFilters();

  latePostState.dtrid = dtrid;
  latePostState.employeeName = name;
  latePostState.payload = null;

  $('#latePostEmployeeName').text(name);
  $('#lateSalaryPostMonth').val(f.month);
  $('#lateSalaryPostYear').val(f.year);
  $('#lateSalaryPostCutoff').val(['1', '2'].includes(String(f.cutoff)) ? String(f.cutoff) : '1');
  $('#lateLeavePostDate').val(new Date().toISOString().slice(0, 10));

  latePostModal.show();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.late_post_form')),
    data: Object.assign({ dtrid: dtrid }, f),
    successCallback: function (res) {
      latePostState.payload = res.data || null;
      fillLatePostModal(res.data || {});
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load late post form.', 'error');
    }
  });
}

function fillLatePostModal(data) {
  const salary = data.salary || {};
  const leave = data.leave || {};

  $('#lateSalaryLateDays').text(salary.days?.late ?? 0);
  $('#lateSalaryEqDays').text(salary.days?.equivalent ?? 0);
  $('#lateSalaryPostDays').val(salary.days?.post ?? 0);
  $('#lateSalaryRateDays').val(salary.days?.rate ?? 0);
  $('#lateSalaryTotalDays').text(formatMoney(salary.days?.total ?? 0));

  $('#lateSalaryLateHours').text(salary.hours?.late ?? 0);
  $('#lateSalaryEqHours').text(salary.hours?.equivalent ?? 0);
  $('#lateSalaryPostHours').val(salary.hours?.post ?? 0);
  $('#lateSalaryRateHours').val(salary.hours?.rate ?? 0);
  $('#lateSalaryTotalHours').text(formatMoney(salary.hours?.total ?? 0));

  $('#lateSalaryLateMinutes').text(salary.minutes?.late ?? 0);
  $('#lateSalaryEqMinutes').text(salary.minutes?.equivalent ?? 0);
  $('#lateSalaryPostMinutes').val(salary.minutes?.post ?? 0);
  $('#lateSalaryRateMinutes').val(salary.minutes?.rate ?? 0);
  $('#lateSalaryTotalMinutes').text(formatMoney(salary.minutes?.total ?? 0));
  $('#lateSalaryGrandTotal').text(formatMoney(salary.grand_total ?? 0));

  $('#lateLeaveSlRem').text(formatLeaveTotal(leave.sl_remaining ?? 0));
  $('#lateLeaveVlRem').text(formatLeaveTotal(leave.vl_remaining ?? 0));
  $('#lateLeaveTotalRem').text(formatLeaveTotal(leave.total_remaining ?? 0));

  $('#lateLeaveLateDays').text(leave.days?.late ?? 0);
  $('#lateLeaveEqDays').text(leave.days?.equivalent ?? 0);
  $('#lateLeaveSlDays').val(leave.days?.sl_post ?? 0);
  $('#lateLeaveVlDays').val(leave.days?.vl_post ?? 0);

  $('#lateLeaveLateHours').text(leave.hours?.late ?? 0);
  $('#lateLeaveEqHours').text(leave.hours?.equivalent ?? 0);
  $('#lateLeaveSlHours').val(leave.hours?.sl_post ?? 0);
  $('#lateLeaveVlHours').val(leave.hours?.vl_post ?? 0);

  $('#lateLeaveLateMinutes').text(leave.minutes?.late ?? 0);
  $('#lateLeaveEqMinutes').text(leave.minutes?.equivalent ?? 0);
  $('#lateLeaveSlMinutes').val(leave.minutes?.sl_post ?? 0);
  $('#lateLeaveVlMinutes').val(leave.minutes?.vl_post ?? 0);

  $('#lateLeaveSlTotal').text(formatLeaveTotal(leave.sl_total ?? 0));
  $('#lateLeaveVlTotal').text(formatLeaveTotal(leave.vl_total ?? 0));

  computeLateSalaryTotals();
  computeLateLeaveTotals();
}

function computeLateSalaryTotals() {
  const postDays = parseFloat($('#lateSalaryPostDays').val() || 0);
  const postHours = parseFloat($('#lateSalaryPostHours').val() || 0);
  const postMinutes = parseFloat($('#lateSalaryPostMinutes').val() || 0);

  const dayRate = parseFloat($('#lateSalaryRateDays').val() || 0);
  const hourRate = parseFloat($('#lateSalaryRateHours').val() || 0);
  const minuteRate = parseFloat($('#lateSalaryRateMinutes').val() || 0);

  const totalDays = postDays * dayRate;
  const totalHours = postHours * hourRate;
  const totalMinutes = postMinutes * minuteRate;

  $('#lateSalaryTotalDays').text(formatMoney(totalDays));
  $('#lateSalaryTotalHours').text(formatMoney(totalHours));
  $('#lateSalaryTotalMinutes').text(formatMoney(totalMinutes));
  $('#lateSalaryGrandTotal').text(formatMoney(totalDays + totalHours + totalMinutes));
}

function computeLateLeaveTotals() {
  const slTotal =
    parseFloat($('#lateLeaveSlDays').val() || 0) +
    parseFloat($('#lateLeaveSlHours').val() || 0) +
    parseFloat($('#lateLeaveSlMinutes').val() || 0);

  const vlTotal =
    parseFloat($('#lateLeaveVlDays').val() || 0) +
    parseFloat($('#lateLeaveVlHours').val() || 0) +
    parseFloat($('#lateLeaveVlMinutes').val() || 0);

  $('#lateLeaveSlTotal').text(formatLeaveTotal(slTotal));
  $('#lateLeaveVlTotal').text(formatLeaveTotal(vlTotal));
}

function submitLateSalaryPost() {
  const f = getFilters();

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.late_post_salary')),
    data: {
      _token: '{{ csrf_token() }}',
      dtrid: latePostState.dtrid,
      month: f.month,
      year: f.year,
      cutoff: f.cutoff,
      base_from: f.base_from,
      base_to: f.base_to,
      post_month: $('#lateSalaryPostMonth').val(),
      post_year: $('#lateSalaryPostYear').val(),
      post_cutoff: $('#lateSalaryPostCutoff').val(),
      deduction_id: $('#lateSalaryDeductionType').val(),
      post_days: $('#lateSalaryPostDays').val(),
      post_hours: $('#lateSalaryPostHours').val(),
      post_minutes: $('#lateSalaryPostMinutes').val(),
      salary_day: $('#lateSalaryRateDays').val(),
      salary_hour: $('#lateSalaryRateHours').val(),
      salary_minute: $('#lateSalaryRateMinutes').val()
    },
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({ icon: 'success', title: 'Posted!', timer: 1200, showConfirmButton: false });
        latePostModal.hide();
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'Late salary post failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Late salary post failed.', 'error');
    }
  });
}

function submitLateLeavePost() {
  const f = getFilters();

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.late_post_leave')),
    data: {
      _token: '{{ csrf_token() }}',
      dtrid: latePostState.dtrid,
      month: f.month,
      year: f.year,
      cutoff: f.cutoff,
      base_from: f.base_from,
      base_to: f.base_to,
      post_date: $('#lateLeavePostDate').val(),
      sl_days: $('#lateLeaveSlDays').val(),
      sl_hours: $('#lateLeaveSlHours').val(),
      sl_minutes: $('#lateLeaveSlMinutes').val(),
      vl_days: $('#lateLeaveVlDays').val(),
      vl_hours: $('#lateLeaveVlHours').val(),
      vl_minutes: $('#lateLeaveVlMinutes').val()
    },
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({ icon: 'success', title: 'Posted!', timer: 1200, showConfirmButton: false });
        latePostModal.hide();
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'Late leave post failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Late leave post failed.', 'error');
    }
  });
}

function openOtPostModal(dtrid, name) {
  const f = getFilters();

  otPostState.dtrid = dtrid;
  otPostState.employeeName = name;
  otPostState.payload = null;

  $('#otPostEmployeeName').text(name);
  $('#otPostMonth').val(f.month);
  $('#otPostYear').val(f.year);
  $('#otPostCutoff').val(['1', '2'].includes(String(f.cutoff)) ? String(f.cutoff) : '1');

  otPostModal.show();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.ot_post_form')),
    data: Object.assign({ dtrid: dtrid }, f),
    successCallback: function (res) {
      otPostState.payload = res.data || null;
      fillOtPostModal(res.data || {});
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load OT post form.', 'error');
    }
  });
}

function fillOtPostModal(data) {
  const rows = data.rows || [];
  const tableRows = rows.map(function (r, idx) {
    return [
      r.no ?? (idx + 1),
      escapeHtml(String(r.date ?? '').slice(0, 10)),
      `<input type="number" min="0" step="0.01" class="form-control form-control-sm text-end" value="${escapeHtml(r.hours ?? 0)}" onchange="updateOtRow(${idx}, this.value)">`,
      escapeHtml(r.rate_percent_text ?? '130.00'),
      escapeHtml(r.rate_per_hour_text ?? '0.00'),
      escapeHtml(r.total_text ?? '0.00')
    ];
  });

  otPostTable.clear().rows.add(tableRows).draw(false);
  $('#otPostGrandTotal').text(data.grand_total_text ?? '0.00');
  $('#otPostSummaryAmount').text(data.grand_total_text ?? '0.00');
}

function updateOtRow(index, hoursValue) {
  if (!otPostState.payload || !otPostState.payload.rows || !otPostState.payload.rows[index]) {
    return;
  }

  const row = otPostState.payload.rows[index];
  const hours = parseFloat(hoursValue || 0);
  row.hours = hours;
  row.total = hours * parseFloat(row.rate_per_hour || 0) * (parseFloat(row.rate_percent || 0) / 100);

  otPostState.payload.rows[index] = row;
  otPostState.payload.grand_total = otPostState.payload.rows.reduce(function (sum, x) {
    return sum + parseFloat(x.total || 0);
  }, 0);
  otPostState.payload.grand_total_text = formatMoney(otPostState.payload.grand_total);

  fillOtPostModal(otPostState.payload);
}

function submitOtPost() {
  const f = getFilters();

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.ot_post_save')),
    data: {
      _token: '{{ csrf_token() }}',
      dtrid: otPostState.dtrid,
      month: f.month,
      year: f.year,
      cutoff: f.cutoff,
      base_from: f.base_from,
      base_to: f.base_to,
      post_month: $('#otPostMonth').val(),
      post_year: $('#otPostYear').val(),
      post_cutoff: $('#otPostCutoff').val(),
      benefit_id: $('#otPostBenefitType').val(),
      rows: JSON.stringify(otPostState.payload?.rows || [])
    },
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({ icon: 'success', title: 'Posted!', timer: 1200, showConfirmButton: false });
        otPostModal.hide();
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'OT post failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'OT post failed.', 'error');
    }
  });
}

function cancelOtPost() {
  otPostModal.hide();
}

function printAllDtr() {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  const printAllUrl = @json(route('transaction.daily_time_record.dtr_record.print_all')) +
    '?branch=' + encodeURIComponent(f.branch || '') +
    '&department=' + encodeURIComponent(f.department || '') +
    '&month=' + encodeURIComponent(f.month) +
    '&year=' + encodeURIComponent(f.year) +
    '&cutoff=' + encodeURIComponent(f.cutoff) +
    '&base_from=' + encodeURIComponent(f.base_from || '') +
    '&base_to=' + encodeURIComponent(f.base_to || '');

  window.open(printAllUrl, '_blank');
}

function openAdjustPassword(dtrid, name) {
  $('#adjustDtrid').val(dtrid);
  $('#adjustEmpName').val(name);
  $('#adjustPassword').val('');
  adjustPasswordModal.show();
}

function submitAdjustPassword() {
  const password = $('#adjustPassword').val();

  if (!password) {
    Swal.fire('Validation', 'Please enter password.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.verify_adjust_password')),
    data: {
      _token: '{{ csrf_token() }}',
      password: password
    },
    successCallback: function (res) {
      if (res.status) {
        adjustPasswordModal.hide();
        openAdjustModal($('#adjustDtrid').val(), $('#adjustEmpName').val());
      } else {
        Swal.fire('Error', 'Password verification failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Password verification failed.', 'error');
    }
  });
}

function openAdjustModal(dtrid, name) {
  const f = getFilters();

  $('#adjustTitle').text(name + ' (' + dtrid + ')');
  adjustModal.show();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.adjustment_grid')),
    data: {
      dtrid: dtrid,
      month: f.month,
      year: f.year
    },
    successCallback: function (res) {
      const list = res.data?.list || [];

      const rows = list.map(function (r) {
        return [
          escapeHtml(r.day_no ?? ''),
          escapeHtml(r.date ?? ''),
          escapeHtml(r.weekday ?? ''),
          adjustmentInput(r, 'amin'),
          adjustmentInput(r, 'amout'),
          adjustmentInput(r, 'pmin'),
          adjustmentInput(r, 'pmout')
        ];
      });

      adjustTable.clear().rows.add(rows).draw(false);
      adjustTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      adjustTable.clear().draw(false);
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load adjustment grid.', 'error');
    }
  });
}

function adjustmentInput(row, field) {
  const recordId = row.record_id ?? '';
  const dtrid = $('#adjustDtrid').val() || '';
  const date = row.date ?? '';
  const value = row[field] ?? '';

  return `
    <input
      type="text"
      class="form-control form-control-sm adjust-input"
      value="${escapeHtml(value)}"
      data-prev="${escapeHtml(value)}"
      onchange="saveAdjustment(this, '${escapeJs(recordId)}','${escapeJs(dtrid)}','${escapeJs(date)}','${escapeJs(field)}')"
    >
  `;
}

function saveAdjustment(el, recordId, dtrid, date, field) {
  const value = el.value;
  const oldValue = el.dataset.prev || '';
  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.update_adjustment')),
    data: {
      _token: '{{ csrf_token() }}',
      record_id: recordId,
      dtrid: dtrid,
      date: date,
      field: field,
      value: value,
      old_value: oldValue
    },
    successCallback: function (res) {
      if (res.status) {
        el.dataset.prev = value;
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'Unable to save adjustment.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to save adjustment.', 'error');
    }
  });
}

function evaluateDtrAll() {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  Swal.fire({
    icon: 'question',
    title: 'Evaluate DTR?',
    text: 'DTR Evaluating may take a while. Continue?',
    showCancelButton: true,
    confirmButtonText: 'Yes',
    cancelButtonText: 'No'
  }).then(function (r) {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: @json(route('transaction.daily_time_record.dtr_record.evaluate')),
      data: Object.assign({ _token: '{{ csrf_token() }}' }, f),
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Evaluated!', timer: 1200, showConfirmButton: false });
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Evaluate failed.', 'error');
      }
    });
  });
}

function evaluateMonthlyAll() {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.evaluate.monthly.all')),
    data: Object.assign({ _token: '{{ csrf_token() }}' }, f),
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({ icon: 'success', title: 'Evaluated!', timer: 1200, showConfirmButton: false });
        monthlyModal.hide();
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Evaluate failed.', 'error');
    }
  });
}

function evaluateMonthlyOne(empDtrId) {
  const f = getFilters();

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.evaluate.one')),
    data: Object.assign({
      _token: '{{ csrf_token() }}',
      emp_id: empDtrId,
      monthly_mode: 1
    }, f),
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({ icon: 'success', title: 'Evaluated!', timer: 900, showConfirmButton: false });
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Evaluate failed.', 'error');
    }
  });
}

function evaluateOneMonthly(dtrid, name) {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  Swal.fire({
    icon: 'question',
    title: 'Evaluate DTR?',
    text: `Evaluate DTR for ${name}?`,
    showCancelButton: true,
    confirmButtonText: 'Yes',
    cancelButtonText: 'No'
  }).then(function (r) {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: @json(route('transaction.daily_time_record.dtr_record.evaluate.one')),
      data: Object.assign({ _token: '{{ csrf_token() }}', emp_id: dtrid }, f),
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Evaluated!', timer: 900, showConfirmButton: false });
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Evaluate failed.', 'error');
      }
    });
  });
}

function evaluateOneOt(dtrid) {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.evaluate.ot.one')),
    data: Object.assign({ _token: '{{ csrf_token() }}', emp_id: dtrid }, f),
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({ icon: 'success', title: 'OT Evaluated!', timer: 900, showConfirmButton: false });
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'OT Evaluate failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'OT Evaluate failed.', 'error');
    }
  });
}

function deleteDtrBatch() {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  Swal.fire({
    icon: 'warning',
    title: 'Delete DTR?',
    text: 'This will delete DTR records for the selected period.',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then(function (r) {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'DELETE',
      url: @json(route('transaction.daily_time_record.dtr_record.delete')),
      data: Object.assign({ _token: '{{ csrf_token() }}' }, f),
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Deleted!', timer: 1100, showConfirmButton: false });
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Delete failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
      }
    });
  });
}

function deleteOneDtr(dtrid, name) {
  const f = getFilters();

  if (!f.month || !f.year || !f.cutoff) {
    return;
  }

  Swal.fire({
    icon: 'warning',
    title: 'Delete employee DTR?',
    text: `The DTR record of ${name} for the selected period will be deleted. Continue?`,
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then(function (r) {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'DELETE',
      url: @json(route('transaction.daily_time_record.dtr_record.delete_one')),
      data: Object.assign({ _token: '{{ csrf_token() }}', dtrid: dtrid }, f),
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Deleted!', timer: 1100, showConfirmButton: false });
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Delete failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
      }
    });
  });
}


function openLatePostedList(dtrid, name) {
  postListMode = 'late';
  $('#postListEmployeeName').text(name);
  $('#postListTitle').text('Posted late records');
  buildPostListTable('late');
  postListModal.show();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.late_post_history')),
    data: { dtrid: dtrid },
    successCallback: function (res) {
      const list = res.data?.list || [];
      const rows = list.map(function (r) {
        return [
          r.no ?? '',
          escapeHtml(r.period ?? ''),
          escapeHtml(r.late ?? ''),
          escapeHtml(r.remark ?? ''),
          `<div class="text-center"><button type="button" class="btn btn-outline-danger " onclick="deleteLatePosted('${escapeJs(dtrid)}','${escapeJs(r.recmon)}','${escapeJs(r.recyr)}','${escapeJs(r.rtype)}','${escapeJs(r.crtype)}')"><i class="fas fa-trash"></i></button></div>`
        ];
      });
      postListTable.clear().rows.add(rows).draw(false);
      postListTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      postListTable.clear().draw(false);
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load posted late records.', 'error');
    }
  });
}

function openOtPostedList(dtrid, name) {
  postListMode = 'ot';
  otPostState.dtrid = dtrid;
  $('#postListEmployeeName').text(name);
  $('#postListTitle').text('Posted OT records');
  buildPostListTable('ot');
  postListModal.show();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.ot_post_history')),
    data: { dtrid: dtrid },
    successCallback: function (res) {
      const list = res.data?.list || [];
      const rows = list.map(function (r) {
        return [
          r.no ?? '',
          escapeHtml(r.source_period ?? ''),
          escapeHtml(r.post_period ?? ''),
          escapeHtml(r.total ?? ''),
          escapeHtml(r.benefit ?? ''),
          `<div class="text-center"><button type="button" class="btn btn-outline-danger " onclick="deleteOtPosted('${escapeJs(r.id)}')"><i class="fas fa-trash"></i></button></div>`
        ];
      });
      postListTable.clear().rows.add(rows).draw(false);
      postListTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      postListTable.clear().draw(false);
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load posted OT records.', 'error');
    }
  });
}


function deleteLatePosted(dtrid, recmon, recyr, rtype, crtype) {
  Swal.fire({
    icon: 'warning',
    title: 'Delete posted late record?',
    text: 'This will remove the posted late entry and linked posting record.',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then(function (r) {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'DELETE',
      url: @json(route('transaction.daily_time_record.dtr_record.late_post_history_delete')),
      data: {
        _token: '{{ csrf_token() }}',
        dtrid: dtrid,
        recmon: recmon,
        recyr: recyr,
        rtype: rtype,
        crtype: crtype
      },
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Deleted!', timer: 900, showConfirmButton: false });
          openLatePostedList(dtrid, $('#postListEmployeeName').text());
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Delete failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
      }
    });
  });
}

function deleteOtPosted(id) {
  Swal.fire({
    icon: 'warning',
    title: 'Delete posted OT record?',
    text: 'This will remove the OT posting record.',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then(function (r) {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'DELETE',
      url: @json(route('transaction.daily_time_record.dtr_record.ot_post_history_delete')),
      data: {
        _token: '{{ csrf_token() }}',
        id: id
      },
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Deleted!', timer: 900, showConfirmButton: false });
          openOtPostedList(otPostState.dtrid || $('#adjustDtrid').val() || '', $('#postListEmployeeName').text());
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Delete failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
      }
    });
  });
}

function formatMoney(value) {
  return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function formatLeaveTotal(value) {
  return Number(value || 0).toFixed(3);
}

function escapeHtml(str) {
  return String(str ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

function escapeJs(str) {
  return String(str ?? '')
    .replaceAll('\\', '\\\\')
    .replaceAll("'", "\\'")
    .replaceAll('"', '\\"')
    .replaceAll('\n', '\\n')
    .replaceAll('\r', '\\r');
}
</script>
@endpush