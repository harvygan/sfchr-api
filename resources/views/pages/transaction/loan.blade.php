@extends('layouts.app')

@section('title', 'Loan')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #loanSearch{
    width:280px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #loanTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #loanTable th, #loanTable td,
  #employeeTable th, #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .loan-filter-wrap{
    max-width:100%;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .table-action{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }

  .loan-form-modal .modal-dialog{
    width:calc(100% - 1.5rem);
    max-width:900px;
    margin:.75rem auto;
  }

  .loan-form-modal .modal-content{
    display:flex;
    max-height:calc(100dvh - 1.5rem);
    overflow:hidden;
    border:0;
    border-radius:16px;
    box-shadow:0 24px 70px rgba(15,23,42,.2);
  }

  .loan-form-modal .modal-header,
  .loan-form-modal .modal-footer{
    flex:0 0 auto;
    padding:14px 20px;
    background:#fff;
  }

  .loan-form-modal .modal-header{
    border-bottom:1px solid #e5eaf1;
  }

  .loan-form-modal .modal-footer{
    border-top:1px solid #e5eaf1;
  }

  .loan-form-modal .modal-body{
    min-height:0;
    overflow-y:auto;
    padding:16px 20px;
    background:#f5f8fc;
  }

  .loan-form-modal .modal-heading,
  .sched-modal .modal-heading{
    display:flex;
    align-items:center;
    gap:12px;
  }

  .loan-form-modal .modal-heading-icon,
  .sched-modal .modal-heading-icon{
    display:inline-flex;
    flex:0 0 40px;
    align-items:center;
    justify-content:center;
    width:40px;
    height:40px;
    border-radius:12px;
    background:#eff6ff;
    color:#0d6efd;
  }

  .loan-form-section{
    padding:14px;
    border:1px solid #e4eaf2;
    border-radius:12px;
    background:#fff;
  }

  .loan-form-section-title{
    display:flex;
    align-items:center;
    gap:8px;
    margin:0 0 12px;
    color:#334155;
    font-size:.95rem;
    font-weight:700;
  }

  .loan-form-modal .form-label{
    margin-bottom:5px;
    color:#475569;
    font-size:.84rem;
    font-weight:600;
  }

  .loan-form-modal .form-control,
  .loan-form-modal .form-select,
  .loan-form-modal .select2-container .select2-selection--single{
    min-height:40px;
    border-color:#dbe3ed;
    border-radius:8px;
  }

  .loan-form-modal .select2-container{ width:100% !important; }
  .loan-form-modal .select2-container .select2-selection--single{ height:40px; }
  .loan-form-modal .select2-container .select2-selection__rendered{ line-height:38px; }
  .loan-form-modal .select2-container .select2-selection__arrow{ height:38px; }
  .loan-form-modal .input-group .form-control{ border-radius:8px 0 0 8px; }
  .loan-form-modal .input-group .btn{ min-width:82px; border-radius:0 8px 8px 0; }

  .sched-modal .modal-dialog{
    max-width:1080px;
    width:calc(100% - 1rem);
    margin:.5rem auto;
  }

  .sched-modal .modal-content{
    display:flex;
    flex-direction:column;
    max-height:calc(100dvh - 1rem);
    border:0;
    border-radius:18px;
    overflow:hidden;
    box-shadow:0 24px 80px rgba(15,23,42,.18);
  }

  .sched-modal .modal-header{
    border-bottom:1px solid rgba(15,23,42,.08);
    padding:16px 22px;
  }

  .sched-modal .modal-title{
    font-weight:700;
    display:flex;
    align-items:center;
    gap:10px;
  }

  .sched-modal .modal-body{
    min-height:0;
    overflow-y:auto;
    padding:0;
    background:#f5f8fc;
  }

  .sched-toolbar{
    padding:16px 20px 12px;
    background:transparent;
  }

  .sched-grid{
    display:grid;
    grid-template-columns:1.2fr .75fr .75fr .9fr;
    gap:12px 14px;
  }

  .sched-field label{
    display:block;
    font-size:.84rem;
    font-weight:600;
    color:#475569;
    margin-bottom:6px;
  }

  .sched-field .form-control,
  .sched-field .form-select{
    height:40px;
  }

  .sched-period-field{
    grid-column:1 / -1;
  }

  .sched-period-options{
    display:flex;
    flex-wrap:wrap;
    gap:8px;
  }

  .sched-period-option{
    display:inline-flex;
    align-items:center;
    gap:8px;
    min-height:38px;
    padding:7px 12px;
    border:1px solid #dbe3ee;
    border-radius:10px;
    background:#fff;
    color:#334155;
    cursor:pointer;
    user-select:none;
  }

  .sched-period-option:has(input:checked){
    border-color:#2563eb;
    background:#eff6ff;
    color:#1d4ed8;
  }

  .sched-period-option input{
    width:16px;
    height:16px;
    accent-color:#2563eb;
  }

  .sched-help{
    margin-top:6px;
    color:#64748b;
    font-size:.78rem;
  }

  .sched-inline-summary{
    display:grid;
    grid-template-columns:repeat(auto-fit, minmax(140px, 1fr));
    gap:14px;
    margin-top:14px;
  }

  .sched-inline-card{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:14px;
    padding:12px 14px;
  }

  .sched-inline-card .label{
    font-size:.84rem;
    color:#64748b;
    margin-bottom:2px;
  }

  .sched-inline-card .value{
    font-size:1.2rem;
    font-weight:700;
    line-height:1.2;
  }

  .sched-inline-card.primary .value{
    color:#2563eb;
  }

  .sched-inline-card.success .value{
    color:#16a34a;
  }

  .sched-inline-card.weekly .value{
    color:#7c3aed;
  }

  .sched-table-wrap{
    padding:0 20px 18px;
    background:transparent;
  }

  .sched-table-card{
    border:1px solid rgba(15,23,42,.08);
    border-radius:16px;
    overflow:hidden;
    background:#fff;
  }

  .sched-table-scroll{
    max-height:min(36vh, 360px);
    overflow:auto;
  }

  .sched-table-card table{
    margin-bottom:0;
  }

  .sched-table-card thead th{
    position:sticky;
    top:0;
    z-index:2;
    background:#f8fafc;
  }

  .sched-table-card th,
  .sched-table-card td{
    vertical-align:middle;
    white-space:nowrap;
  }

  .sched-table-card thead th:last-child,
  .sched-table-card tbody td:last-child{
    text-align:center;
  }

  .sched-modal .modal-footer{
    flex:0 0 auto;
    margin-top:auto;
    border-top:1px solid rgba(15,23,42,.08);
    padding:14px 20px;
    background:#fff;
  }

  .sched-modal .select2-container{ width:100% !important; }
  .sched-modal .select2-container .select2-selection--single{
    height:40px;
    border-color:#dbe3ed;
    border-radius:8px;
  }
  .sched-modal .select2-container .select2-selection__rendered{ line-height:38px; }
  .sched-modal .select2-container .select2-selection__arrow{ height:38px; }

  .rem-neg{
    color:#dc2626;
    font-weight:700;
  }

  @media (max-width: 992px){
    .loan-filter-wrap{
      max-width:100%;
    }
  }

  @media (max-width: 991.98px){
    .sched-grid{
      grid-template-columns:1fr 1fr;
    }

    .sched-table-scroll{
      max-height:360px;
    }
  }

  @media (max-width: 767.98px){
    .loan-form-modal .modal-dialog{
      width:calc(100% - .5rem);
      margin:.25rem auto;
    }

    .loan-form-modal .modal-header,
    .loan-form-modal .modal-body,
    .loan-form-modal .modal-footer{
      padding-left:12px;
      padding-right:12px;
    }

    .sched-modal .modal-dialog{
      width:calc(100% - .5rem);
      margin:.25rem auto;
    }

    .sched-modal .modal-header,
    .sched-toolbar,
    .sched-table-wrap,
    .sched-modal .modal-footer{
      padding-left:12px;
      padding-right:12px;
    }

    .sched-table-card{
      border-radius:12px;
    }

    .sched-table-scroll{
      max-height:min(32vh, 260px);
    }
  }

  @media (max-width: 575.98px){
    .sched-grid,
    .sched-inline-summary{
      grid-template-columns:1fr;
    }

    #loanSearch,
    #employeeModalSearch{
      width:100%;
    }
  }

  /* Keep the main loan list aligned with the shared Retention table shell. */
  #loanpage{
    display:flex;
    flex-direction:column;
    min-width:0;
    min-height:clamp(460px, calc(100vh - 350px), 860px);
  }

  #loanpage > .card{
    display:flex;
    flex:1 1 auto;
    flex-direction:column;
    min-width:0;
    min-height:0;
    overflow:hidden;
    border:0 !important;
  }

  #loanpage > .card > .card-header{
    flex:0 0 auto;
    min-height:76px;
    padding:1rem 1.25rem;
    border-bottom:1px solid #e5eaf1;
  }

  #loanpage .loan-page-tools{
    min-width:0;
  }

  #loanpage > .card > .card-body{
    display:flex;
    flex:1 1 auto;
    flex-direction:column;
    gap:1rem;
    min-height:0;
    min-width:0;
    overflow:hidden;
    padding:1rem 1.25rem 1.25rem !important;
  }

  #loanpage .page-filters{
    flex:0 0 auto;
    margin:0;
    padding:.85rem 1rem;
    border:1px solid #e3eaf3;
    border-radius:14px;
    background:#f8fafc;
  }

  #loanpage .loan-filter-grid{
    display:grid;
    grid-template-columns:repeat(3, minmax(0, 260px));
    align-items:end;
    gap:.85rem 1rem;
    justify-content:start;
  }

  #loanpage .loan-filter-field{
    min-width:0;
  }

  #loanpage .loan-filter-field .form-label{
    display:block;
    margin-bottom:5px;
    color:#64748b;
    font-size:.82rem;
    font-weight:600;
  }

  #loanpage .loan-filter-field .form-control,
  #loanpage .loan-filter-field .form-select,
  #loanpage .loan-filter-field .select2-container .select2-selection--single{
    min-height:40px;
    border-color:#dbe3ed;
    border-radius:9px;
  }

  #loanpage .loan-filter-field .select2-container{
    width:100% !important;
  }

  #loanpage .loan-filter-field .select2-container .select2-selection--single{
    height:40px;
  }

  #loanpage .loan-filter-field .select2-container .select2-selection__rendered{
    line-height:38px;
  }

  #loanpage .loan-filter-field .select2-container .select2-selection__arrow{
    height:38px;
  }

  #loanpage .loan-table-shell{
    display:flex;
    flex:1 1 0;
    flex-direction:column;
    min-height:220px;
    min-width:0;
    overflow:hidden;
    border:1px solid #e3eaf3;
    border-radius:14px;
    background:#fff;
  }

  #loanpage .loan-table-viewport{
    display:flex;
    flex:1 1 0;
    min-height:0;
    min-width:0;
    overflow:hidden;
  }

  #loanpage .loan-table-scroll{
    position:relative;
    flex:1 1 0;
    min-height:0;
    min-width:0;
    overflow-x:auto;
    overflow-y:auto;
    scrollbar-gutter:stable;
  }

  #loanpage .loan-table-scroll .dataTables_wrapper,
  #loanpage .loan-table-scroll .dt-container,
  #loanpage .loan-table-scroll .dt-scroll{
    display:block;
    width:100%;
    min-width:100%;
    overflow:visible;
  }

  #loanpage #loanTable{
    width:100% !important;
    min-width:100% !important;
    margin:0 !important;
    table-layout:fixed;
    border-collapse:separate;
    border-spacing:0;
  }

  #loanpage #loanTable th,
  #loanpage #loanTable td{
    padding:.72rem .8rem;
    white-space:nowrap;
    vertical-align:middle;
    border-bottom:1px solid #e5eaf1;
  }

  #loanpage #loanTable thead th{
    position:sticky;
    top:0;
    z-index:2;
    background:#f1f5f9;
    color:#1e293b;
    font-size:.8rem;
    font-weight:700;
    letter-spacing:.01em;
  }

  #loanpage #loanTable tbody td{
    color:#334155;
    font-size:.9rem;
  }

  #loanpage #loanTable tbody tr:nth-child(even) td{
    background:#fbfdff;
  }

  #loanpage #loanTable tbody tr:hover td{
    background:#f8fbff;
  }

  #loanpage #loanTable th:first-child,
  #loanpage #loanTable td:first-child{
    padding-left:1rem;
  }

  #loanpage #loanTable th:last-child,
  #loanpage #loanTable td:last-child{
    padding-right:1rem;
    text-align:center;
  }

  #loanpage #loanTable td.dataTables_empty,
  #loanpage #loanTable td.dt-empty{
    height:120px;
    padding:2rem 1rem;
    text-align:center !important;
    color:#64748b;
    font-size:.95rem;
    white-space:normal;
  }

  #loanpage .loan-table-shell > .dt-bottom-host{
    flex:0 0 auto;
    width:100%;
    min-width:0;
    border-top:1px solid #e5eaf1;
    background:#fff;
    overflow:hidden;
  }

  #loanpage .loan-table-shell .dt-bottom{
    display:grid;
    grid-template-columns:max-content minmax(0, 1fr) max-content;
    align-items:center;
    column-gap:1rem;
    row-gap:.5rem;
    width:100%;
    box-sizing:border-box;
    padding:.5rem .65rem;
  }

  #loanpage .loan-table-shell .dt-footer__label{
    display:inline-flex;
    align-items:center;
    gap:.5rem;
    margin:0;
    color:#334155;
    font-size:.88rem;
    font-weight:500;
    white-space:nowrap;
  }

  #loanpage .loan-table-shell .dt-footer__select{
    width:70px;
    min-width:70px;
    height:40px;
    padding:0 1.75rem 0 .7rem;
    border:1px solid #dbe3ed;
    border-radius:9px;
    background-color:#fff;
    box-shadow:none !important;
    font-size:.88rem;
  }

  #loanpage .loan-table-shell .dt-footer__info{
    min-width:0;
    color:#334155;
    font-size:.88rem;
    font-weight:500;
    text-align:center;
    white-space:nowrap;
  }

  #loanpage .loan-table-shell .dt-footer__paginate{
    display:flex;
    align-items:center;
    justify-self:end;
    gap:.25rem;
    white-space:nowrap;
  }

  #loanpage .loan-table-shell .dt-page-btn{
    display:inline-flex;
    min-width:38px;
    height:40px;
    align-items:center;
    justify-content:center;
    padding:0 .65rem;
    border:1px solid #e1e8f0;
    border-radius:9px;
    background:#fff;
    color:#64748b;
    font-size:.88rem;
    line-height:1;
    cursor:pointer;
  }

  #loanpage .loan-table-shell .dt-page-btn:hover:not(.is-disabled):not(.is-active),
  #loanpage .loan-table-shell .dt-page-btn.is-active{
    border-color:#0d6efd;
    background:#0d6efd;
    color:#fff;
  }

  #loanpage .loan-table-shell .dt-page-btn.is-disabled{
    opacity:.45;
    cursor:not-allowed;
  }

  @media (max-width: 991.98px){
    #loanpage .loan-filter-grid{
      grid-template-columns:repeat(2, minmax(0, 260px));
    }
  }

  @media (max-width: 1200px){
    #loanpage #loanTable{
      min-width:1250px !important;
      table-layout:auto;
    }
  }

  @media (max-width: 767.98px){
    #loanpage > .card > .card-header{
      align-items:stretch !important;
      flex-direction:column;
      padding:.85rem 1rem;
    }

    #loanpage .loan-page-tools{
      width:100%;
    }

    #loanpage #loanSearch{
      flex:1 1 180px;
      width:auto;
    }

    #loanpage .loan-filter-grid{
      grid-template-columns:1fr;
    }

    #loanpage > .card > .card-body{
      padding:.75rem 1rem 1rem !important;
    }

    #loanpage .loan-table-shell .dt-bottom{
      flex-wrap:wrap;
      grid-template-columns:1fr;
      justify-content:center;
      gap:.65rem;
    }

    #loanpage .loan-table-shell .dt-footer__length,
    #loanpage .loan-table-shell .dt-footer__info,
    #loanpage .loan-table-shell .dt-footer__paginate{
      justify-self:center;
    }

    #loanpage .loan-table-shell .dt-footer__info{
      order:2;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="loanpage" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan</h5>
        <small class="text-muted">Loans auto-load when you change the filters.</small>
      </div>

      <div class="loan-page-tools d-flex align-items-center gap-2 flex-wrap">
        <input
          type="text"
          id="loanSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >

        @can('transother loan add')
        <button class="btn btn-primary btn-sm px-3 fw-semibold" type="button" id="btnAddLoan">
          <i class="fas fa-plus-circle" aria-hidden="true"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="loan-filter-grid">

          <div class="loan-filter-field loan-filter-wrap">
            <label class="form-label fw-semibold mb-1">Type of Deduction</label>
            <select id="loanDeduction" class="form-select"></select>
          </div>

          <div class="loan-filter-field">
            <label class="form-label fw-semibold mb-1">Date</label>
            <input type="date" id="loanDateFrom" class="form-control">
          </div>

          <div class="loan-filter-field">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <input type="date" id="loanDateTo" class="form-control">
          </div>

        </div>
      </div>

      <div class="loan-table-shell">
        <div class="loan-table-viewport">
          <div class="loan-table-scroll" role="region" aria-label="Loan records" tabindex="0">
          <table class="table table-hover align-middle mb-0 w-100" id="loanTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px;">No.</th>
                <th style="min-width:220px;">Name</th>
                <th style="width:140px;">Account #</th>
                <th class="num" style="width:120px;">Amount</th>
                <th class="num" style="width:120px;">No. of Month</th>
                <th style="width:120px;">Start Month</th>
                <th style="width:120px;">End Month</th>
                <th class="num" style="width:120px;">Rem. Months</th>
                <th style="width:140px;" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="loanTable"></div>
      </div>

    </div>
  </div>
</div>

<div class="modal fade loan-form-modal" id="loanModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="loanForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="m_id">

      <div class="modal-header">
        <div class="modal-heading">
          <span class="modal-heading-icon" aria-hidden="true"><i class="fas fa-money-bill-wave"></i></span>
          <div>
            <h5 class="modal-title fw-semibold mb-1" id="loanModalTitle">Add Loan</h5>
            <small class="text-muted">Add the employee loan and repayment details.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <section class="loan-form-section">
          <h6 class="loan-form-section-title"><i class="fas fa-file-invoice-dollar text-primary" aria-hidden="true"></i> Loan details</h6>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="m_deduction">Deduction</label>
              <select class="form-select" id="m_deduction" name="deduction_id" required></select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="m_emp_name">Employee Name</label>
              <div class="input-group">
                <input type="hidden" id="m_emp_id" name="emp_id">
                <input type="text" class="form-control" id="m_emp_name" placeholder="Select an employee..." readonly>
                <button type="button" class="btn btn-outline-primary" id="btnPickEmployee" aria-label="Pick employee">
                  <i class="fas fa-search me-1" aria-hidden="true"></i> Pick
                </button>
              </div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="m_status">Status</label>
              <select class="form-select" id="m_status" name="status" required>
                <option value=""></option>
                <option value="1">New</option>
                <option value="2">Renew</option>
              </select>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="m_account_no">Account Number <span class="fw-normal text-muted">(optional)</span></label>
              <input type="text" class="form-control" id="m_account_no" name="account_no" placeholder="Enter account number">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="m_amount">Loan Amount</label>
              <input type="number" step="0.01" min="0" class="form-control text-end" id="m_amount" name="amount" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="m_no_months">Number of Months</label>
              <input type="number" min="1" class="form-control" id="m_no_months" name="no_months" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="m_rem_months">Remaining Months</label>
              <input type="number" class="form-control" id="m_rem_months" disabled>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="m_loan_date">Loan Date</label>
              <input type="date" class="form-control" id="m_loan_date" name="loan_date" required>
            </div>
          </div>
        </section>
      </div>

      <div class="modal-footer justify-content-end gap-2">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i> Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="loanSaveBtn">
          <i class="fas fa-save me-1" aria-hidden="true"></i> Save Loan
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee to assign loan</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="employeeFilterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="employeeFilterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="employeeModalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="200">Designation</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<div class="modal fade loan-form-modal" id="editLoanModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="editLoanForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="e_id">

      <div class="modal-header">
        <div class="modal-heading">
          <span class="modal-heading-icon" aria-hidden="true"><i class="fas fa-edit"></i></span>
          <div>
            <h5 class="modal-title fw-semibold mb-1">Edit Loan</h5>
            <small class="text-muted">Update the employee loan and repayment details.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <section class="loan-form-section">
          <h6 class="loan-form-section-title"><i class="fas fa-file-invoice-dollar text-primary" aria-hidden="true"></i> Loan details</h6>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="e_deduction">Deduction</label>
              <select class="form-select" id="e_deduction" name="deduction_id" required></select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="e_emp_name">Employee Name</label>
              <input type="text" class="form-control" id="e_emp_name" name="emp_name" disabled>
              <input type="hidden" id="e_emp_id" name="emp_id">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="e_status">Status</label>
              <select class="form-select" id="e_status" name="status" required>
                <option value=""></option>
                <option value="1">New</option>
                <option value="2">Renew</option>
              </select>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="e_account_no">Account Number <span class="fw-normal text-muted">(optional)</span></label>
              <input type="text" class="form-control" id="e_account_no" name="account_no" placeholder="Enter account number">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="e_amount">Loan Amount</label>
              <input type="number" step="0.01" min="0" class="form-control text-end" id="e_amount" name="amount" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="e_no_months">Number of Months</label>
              <input type="number" min="1" class="form-control" id="e_no_months" name="no_months" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="e_rem_months">Remaining Months</label>
              <input type="number" class="form-control" id="e_rem_months" disabled>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="e_loan_date">Loan Date</label>
              <input type="date" class="form-control" id="e_loan_date" name="loan_date" required>
            </div>
          </div>
        </section>
      </div>

      <div class="modal-footer justify-content-end gap-2">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i> Cancel</button>
        <button type="button" class="btn btn-primary px-4" id="editLoanSaveBtn">
          <i class="fas fa-save me-1" aria-hidden="true"></i> Update Loan
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade sched-modal" id="deductionScheduleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">

      <div class="modal-header">
        <div class="modal-heading">
          <span class="modal-heading-icon" aria-hidden="true"><i class="fas fa-calendar-alt"></i></span>
          <div>
            <h5 class="modal-title mb-1">Deduction Schedule</h5>
            <small class="text-muted">Review or update the loan repayment periods and monthly deductions.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

        <div class="modal-body">
        <div class="sched-toolbar">
          <input type="hidden" id="txtloanid">

          <div class="sched-grid">
            <div class="sched-field">
              <label for="txtschedname">Employee</label>
              <input type="text" id="txtschedname" class="form-control" readonly>
            </div>

            <div class="sched-field">
              <label for="txtschedloan">Loan Amount</label>
              <input type="text" id="txtschedloan" class="form-control text-end" readonly>
            </div>

            <div class="sched-field">
              <label for="selloancoverage">Coverage Type</label>
              <select id="selloancoverage" class="form-select">
                <option value="cutoff">Regular Cut-off</option>
                <option value="weekly">Weekly</option>
              </select>
            </div>

            <div class="sched-field">
              <label for="txtdeductotal">Monthly Amortization</label>
              <input type="number" class="form-control text-end" id="txtdeductotal">
            </div>

            <div class="sched-field">
              <label for="txtcalculatedmonths">No. of Months</label>
              <input type="number" class="form-control" id="txtcalculatedmonths" readonly>
            </div>

            <div class="sched-field">
              <label for="txtschedsdate">Start Month</label>
              <input type="month" class="form-control" id="txtschedsdate">
            </div>

            <div class="sched-field">
              <label for="txtschededate">End Month</label>
              <input type="month" class="form-control" id="txtschededate" readonly>
            </div>

            <div class="sched-field sched-period-field">
              <label>Deduction Periods</label>
              <div id="schedPeriodOptions" class="sched-period-options" role="group" aria-label="Deduction periods"></div>
              <div class="sched-help">Choose the payroll cut-offs or weekly periods that will receive the monthly amortization.</div>
            </div>
          </div>

          <div class="sched-inline-summary" id="schedPeriodSummary"></div>
        </div>

        <div class="sched-table-wrap">
          <div class="sched-table-card">
            <div class="sched-table-scroll">
              <table class="table table-hover table-bordered mb-0" id="reclistamor">
              <thead class="table-light" id="reclistamorHead">
                <tr>
                  <th style="width:70px">No.</th>
                  <th>Month</th>
                  <th class="text-center">15th</th>
                  <th class="text-center">30th</th>
                  <th style="width:140px" class="text-center">
                    @can('transother loan upd')
                    <button class="btn btn-outline-danger btn-sm" type="button" id="btnDeleteAllSchedule" title="Delete all schedule rows">
                      <i class="fas fa-trash" aria-hidden="true"></i> Delete All
                    </button>
                    @else
                    Delete All
                    @endcan
                  </th>
                </tr>
              </thead>

              <tbody>
                <tr>
                  <td colspan="5" class="text-center text-muted">
                    No schedule generated
                  </td>
                </tr>
              </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          <i class="fas fa-times me-1" aria-hidden="true"></i> Close
        </button>

        @can('transother loan upd')
        <button class="btn btn-primary" type="button" id="btnSaveSchedule">
          <i class="fas fa-save me-1" aria-hidden="true"></i> Save Schedule
        </button>
        @endcan
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.loan.index')),
        load: @json(route('transaction.loan.load')),
        get: @json(route('transaction.loan.get')),
        deductions: @json(route('transaction.loan.deductions')),
        employees: @json(route('transaction.loan.employees')),
        store: @json(route('transaction.loan.store')),
        update: @json(route('transaction.loan.update')),
        delete: @json(route('transaction.loan.delete')),
        scheduleLoad: @json(route('transaction.loan.schedule.load')),
        scheduleSave: @json(route('transaction.loan.schedule.save')),
        scheduleDelete: @json(route('transaction.loan.schedule.delete')),
        scheduleDeleteRow: @json(route('transaction.loan.schedule.delete-row'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transother loan') ?? false),
        create: @json(auth()->user()?->can('transother loan add') ?? false),
        edit: @json(auth()->user()?->can('transother loan upd') ?? false),
        delete: @json(auth()->user()?->can('transother loan del') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/loan.js') }}"></script>
@endpush
