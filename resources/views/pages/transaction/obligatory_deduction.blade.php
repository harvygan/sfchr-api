@extends('layouts.app')

@section('title', 'Transactions')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #member_obligatory_deduction .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #deductionsSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #member_obligatory_deduction .dataTables_wrapper,
  #member_obligatory_deduction .dataTables_scroll,
  #member_obligatory_deduction .dataTables_scrollBody{
    width:100% !important;
  }

  #member_obligatory_deduction .dataTables_scrollBody{
    overflow:visible !important;
  }

  #deductionsTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #deductionsTable th,
  #deductionsTable td,
  #employeeTable th,
  #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #deductionsTable thead th,
  #employeeTable thead th{
    white-space:nowrap;
  }

  #deductionsTable tbody td:nth-child(2),
  #employeeTable tbody td:nth-child(3){
    white-space:normal;
  }

  .mod-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .mod-filters .form-select,
  .mod-filters .form-control{
    height:38px;
  }

  .mod-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  /* Match the compact Retention table layout on the main page and picker. */
  #member_obligatory_deduction{
    display:flex;
    flex-direction:column;
    min-width:0;
    min-height:clamp(460px, calc(100vh - 350px), 860px);
  }

  #member_obligatory_deduction > .card{
    display:flex;
    flex:1 1 auto;
    flex-direction:column;
    min-width:0;
    min-height:0;
    overflow:hidden;
  }

  #member_obligatory_deduction > .card > .card-body{
    display:flex;
    flex:1 1 auto;
    flex-direction:column;
    min-width:0;
    min-height:0;
    gap:.85rem;
    overflow:hidden;
  }

  #member_obligatory_deduction .mod-filters{
    flex:0 0 auto;
    margin-bottom:0;
  }

  #member_obligatory_deduction .mod-table-shell,
  #employeeModal .mod-table-shell{
    display:flex;
    flex:1 1 auto;
    flex-direction:column;
    min-width:0;
    min-height:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
    border:1px solid rgba(15,23,42,.08);
    border-radius:10px;
    background:#fff;
  }

  #employeeModal .modal-body{
    display:flex;
    flex-direction:column;
    min-height:0;
    overflow:hidden;
  }

  #employeeModal .mod-table-shell{
    flex:1 1 auto;
    min-height:280px;
    max-height:60vh;
  }

  #employeeModal .mod-table-scroll{
    flex:1 1 auto;
    height:auto;
  }

  #member_obligatory_deduction .mod-table-responsive,
  #employeeModal .mod-table-responsive{
    display:flex;
    flex:1 1 auto;
    flex-direction:column;
    min-width:0;
    min-height:0;
    width:100%;
    max-width:100%;
    overflow:hidden;
  }

  #member_obligatory_deduction .mod-table-scroll,
  #employeeModal .mod-table-scroll{
    position:relative;
    display:block;
    flex:1 1 0;
    width:100%;
    height:0;
    min-width:0;
    min-height:0;
    overflow-x:auto;
    overflow-y:auto;
    border:0;
    border-radius:10px 10px 0 0;
    background:#fff;
    scrollbar-gutter:stable;
    -webkit-overflow-scrolling:touch;
  }

  #member_obligatory_deduction .mod-table-scroll .dataTables_wrapper,
  #employeeModal .mod-table-scroll .dataTables_wrapper{
    display:block;
    width:max-content;
    min-width:100%;
    overflow:visible;
  }

  #employeeModal .mod-table-scroll{
    flex:1 1 auto;
    height:auto;
    max-height:none;
  }

  #member_obligatory_deduction #deductionsTable{
    width:max-content !important;
    min-width:100% !important;
    margin:0 !important;
    border-collapse:separate;
    border-spacing:0;
  }

  #employeeModal #employeeTable{
    width:100% !important;
    min-width:720px;
    margin:0 !important;
    border-collapse:separate;
    border-spacing:0;
  }

  #employeeModal #employeeTable{
    min-width:950px;
  }

  #member_obligatory_deduction #deductionsTable thead th,
  #employeeModal #employeeTable thead th{
    position:sticky;
    top:0;
    z-index:2;
    padding:.7rem .75rem;
    background:#f8f9fa;
    color:#0f172a;
    font-size:.78rem;
    font-weight:700;
    line-height:1.25;
    white-space:nowrap;
  }

  #member_obligatory_deduction #deductionsTable tbody td,
  #employeeModal #employeeTable tbody td{
    padding:.7rem .75rem;
    color:#0f172a;
    font-size:.84rem;
    line-height:1.35;
    vertical-align:middle;
    white-space:nowrap;
  }

  #member_obligatory_deduction #deductionsTable td.dataTables_empty,
  #employeeModal #employeeTable td.dataTables_empty{
    height:64px;
    padding:.75rem 1rem;
    color:#64748b;
    text-align:center !important;
    white-space:normal;
  }

  #member_obligatory_deduction .dt-bottom-host,
  #employeeModal .dt-bottom-host{
    flex:0 0 auto;
    width:100%;
    min-width:0;
    max-width:100%;
    overflow:hidden;
    border:0;
    border-top:1px solid rgba(15,23,42,.08);
    border-radius:0 0 10px 10px;
    background:#fff;
  }

  #member_obligatory_deduction .dt-bottom-host:empty,
  #employeeModal .dt-bottom-host:empty{
    display:none;
  }

  #member_obligatory_deduction .dt-bottom,
  #employeeModal .dt-bottom{
    display:grid;
    grid-template-columns:max-content 1fr max-content;
    align-items:center;
    column-gap:16px;
    row-gap:8px;
    width:100%;
    min-width:0;
    box-sizing:border-box;
    padding:8px 10px;
    background:#fff;
  }

  #member_obligatory_deduction .dt-footer__length,
  #member_obligatory_deduction .dt-footer__info,
  #member_obligatory_deduction .dt-footer__paginate,
  #employeeModal .dt-footer__length,
  #employeeModal .dt-footer__info,
  #employeeModal .dt-footer__paginate{
    min-width:0;
  }

  #member_obligatory_deduction .dt-footer__label,
  #employeeModal .dt-footer__label{
    display:inline-flex;
    align-items:center;
    gap:8px;
    margin:0;
    color:#374151;
    font-size:13px;
    font-weight:500;
    white-space:nowrap;
  }

  #member_obligatory_deduction .dt-footer__select,
  #employeeModal .dt-footer__select{
    width:70px;
    min-width:70px;
    height:38px;
    padding:0 30px 0 12px;
    border:1px solid var(--theme-border, rgba(15,23,42,.14)) !important;
    border-radius:8px;
    background-color:var(--theme-input-bg, #fff) !important;
    background-image:var(--bs-form-select-bg-img), var(--bs-form-select-bg-icon, none) !important;
    background-repeat:no-repeat !important;
    background-position:right .75rem center !important;
    background-size:16px 12px !important;
    appearance:none !important;
    -webkit-appearance:none !important;
    -moz-appearance:none !important;
    box-shadow:none !important;
    font-size:14px;
  }

  #member_obligatory_deduction .dt-footer__info,
  #employeeModal .dt-footer__info{
    color:#374151;
    font-size:14px;
    font-weight:500;
    text-align:center;
    white-space:nowrap;
  }

  #member_obligatory_deduction .dt-footer__paginate,
  #employeeModal .dt-footer__paginate{
    display:flex;
    align-items:center;
    justify-self:end;
    gap:4px;
    white-space:nowrap;
  }

  #member_obligatory_deduction .dt-page-btn,
  #employeeModal .dt-page-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:34px;
    height:38px;
    padding:0 10px;
    border:1px solid var(--theme-border, rgba(15,23,42,.14)) !important;
    border-radius:8px !important;
    background-color:var(--theme-surface, #fff) !important;
    color:var(--theme-text, #475569) !important;
    cursor:pointer;
    font-size:14px;
    line-height:1;
    box-shadow:none !important;
    transition:background-color .15s ease, border-color .15s ease, color .15s ease;
  }

  #member_obligatory_deduction .dt-page-btn:hover:not(.is-disabled):not(.is-active),
  #employeeModal .dt-page-btn:hover:not(.is-disabled):not(.is-active){
    border-color:var(--theme-border, rgba(15,23,42,.1)) !important;
    background-color:color-mix(in srgb, var(--theme-primary, #0d6efd) 8%, var(--theme-surface, #fff)) !important;
    color:var(--theme-text, #111827) !important;
  }

  #member_obligatory_deduction .dt-page-btn.is-active,
  #employeeModal .dt-page-btn.is-active{
    border-color:var(--theme-primary, #0d6efd) !important;
    background-color:var(--theme-primary, #0d6efd) !important;
    color:var(--theme-primary-text, #fff) !important;
  }

  #member_obligatory_deduction .dt-page-btn.is-disabled,
  #employeeModal .dt-page-btn.is-disabled{
    border-color:var(--theme-border, #edf0f4) !important;
    background-color:var(--theme-surface, #fff) !important;
    color:var(--theme-muted, #adb5bd) !important;
    opacity:.55;
    cursor:not-allowed;
  }

  #member_obligatory_deduction .dt-page-ellipsis,
  #employeeModal .dt-page-ellipsis{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:24px;
    height:38px;
    color:#64748b;
  }

  @media (max-width:991.98px){
    #member_obligatory_deduction > .card > .card-header{
      align-items:flex-start !important;
    }

    #member_obligatory_deduction > .card > .card-header > div:last-child{
      width:100%;
      justify-content:flex-start;
    }

    #deductionsSearch{
      flex:1 1 220px;
    }
  }

  @media (max-width:767.98px){
    #member_obligatory_deduction > .card > .card-body{
      overflow:visible;
    }

    #member_obligatory_deduction .mod-table-shell,
    #member_obligatory_deduction .mod-table-responsive{
      flex:0 0 auto;
    }

    #member_obligatory_deduction .mod-table-scroll{
      flex:0 1 auto;
      height:auto;
      max-height:60vh;
    }

    #member_obligatory_deduction .dt-bottom,
    #employeeModal .dt-bottom{
      grid-template-columns:1fr;
      align-items:start;
      gap:.65rem;
    }

    #member_obligatory_deduction .dt-footer__length,
    #member_obligatory_deduction .dt-footer__info,
    #member_obligatory_deduction .dt-footer__paginate,
    #employeeModal .dt-footer__length,
    #employeeModal .dt-footer__info,
    #employeeModal .dt-footer__paginate{
      justify-self:stretch;
    }

    #member_obligatory_deduction .dt-footer__info,
    #employeeModal .dt-footer__info{
      text-align:left;
      white-space:normal;
    }

    #member_obligatory_deduction .dt-footer__paginate,
    #employeeModal .dt-footer__paginate{
      justify-self:start;
      flex-wrap:wrap;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="member_obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Member Obligatory Deduction</h5>
        <small class="text-muted">Select deduction then assign members.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        @can('transother oblideduc upd')
        <button
          type="button"
          class="btn btn-primary"
          id="btnAddMemberObli"
        >
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan

        <input
          type="text"
          id="deductionsSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search member..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="mod-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Deduction</label>
            <select class="form-select" id="deductionsSelect">
              <option value="">Deductions</option>
            </select>
          </div>

          <div class="col-lg-8 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Select deduction first, then click Add New to assign employee.
            </div>
          </div>

        </div>
      </div>

      <div class="mod-table-shell">
        <div class="mod-table-responsive">
          <div class="mod-table-scroll">
            <table class="table table-hover align-middle mb-0" id="deductionsTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th>No.</th>
                  <th>Name</th>
                  <th class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="deductionsTable" data-page-window="adjacent"></div>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee to add into the selected deduction</small>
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

        <div class="mod-table-shell">
          <div class="mod-table-responsive">
            <div class="mod-table-scroll">
              <table class="table table-hover align-middle w-100" id="employeeTable">
                <thead class="table-light text-uppercase small">
                  <tr>
                    <th width="70">No.</th>
                    <th width="140">Code</th>
                    <th>Name</th>
                    <th width="240">Department</th>
                    <th width="200">Branch</th>
                    <th width="120" class="text-center">Action</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="dt-bottom-host" data-table-host="employeeTable"></div>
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
        index: @json(route('transaction.member_obligatory_deduction.index')),
        deductions: @json(route('transaction.member_obligatory_deduction.deductions')),
        load: @json(route('transaction.member_obligatory_deduction.load')),
        employees: @json(route('transaction.member_obligatory_deduction.employees')),
        save: @json(route('transaction.member_obligatory_deduction.save')),
        delete: @json(route('transaction.member_obligatory_deduction.delete'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transother oblideduc') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('transother oblideduc upd') ?? false),
        delete: @json(auth()->user()?->can('transother oblideduc del') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/obligatory_deduction.js') }}?v={{ filemtime(public_path('js/transaction/obligatory_deduction.js')) }}"></script>
@endpush
