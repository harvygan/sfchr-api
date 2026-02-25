@extends('layouts.app')

@section('title', 'Loan')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #loanpage .card-header .btn{
    height:38px; padding:0 14px;
    white-space:nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #loanSearch{ height:38px; }

  .loan-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:12px;
    margin-bottom:14px;
  }
  .loan-filters .form-select,
  .loan-filters .form-control{ height:38px; }

  .loan-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .loan-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:nowrap;
    overflow-x:auto;
    padding-bottom:2px;
  }
  .loan-filters-row::-webkit-scrollbar{ height:6px; }
  .loan-filters-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }

  .loan-filters-row .filter-item{ flex:0 0 auto; min-width:220px; }
  .loan-filters-row .filter-item.w-260{ min-width:260px; }
  .loan-filters-row .filter-item.w-200{ min-width:200px; }
  .loan-filters-row .filter-item.w-180{ min-width:180px; }

  #loanpage .table-scroll{
    height:55vh;
    overflow:auto;
    width:100%;
    border-radius:12px;
  }
  #loanTable{ width:100% !important; margin:0 !important; }
  #loanTable th, #loanTable td{
    white-space:nowrap; vertical-align:middle; font-size:.9rem;
  }
  .num{ text-align:right; font-variant-numeric: tabular-nums; }

  /* employee results dropdown */
  #empResults{
    position:relative;
    z-index: 2000;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="loanpage" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- HEADER (Add New here + search) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan</h5>
        <small class="text-muted">Loans auto-load when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">

        <button class="btn btn-primary" type="button" onclick="openLoanModal()">
          <i class="bi bi-plus-circle"></i> Add New
        </button>

        <input type="text" id="loanSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">
      </div>
    </div>

    <div class="card-body p-3">

      <!-- FILTERS (auto-load on change, no View button) -->
      <div class="loan-filters">
        <div class="loan-filters-row">

          <div class="filter-item w-260">
            <label class="form-label mb-1">Type of Deduction</label>
            <select id="loanDeduction" class="form-select"></select>
          </div>

          <div class="filter-item w-200">
            <label class="form-label mb-1">Date</label>
            <input type="date" id="loanDateFrom" class="form-control">
          </div>

          <div class="filter-item w-200">
            <label class="form-label mb-1">&nbsp;</label>
            <input type="date" id="loanDateTo" class="form-control">
          </div>

        </div>
      </div>

      <!-- TABLE -->
      <div class="table-responsive">
        <div class="table-scroll">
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
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>


<!-- =========================
     LOAN MODAL (ADD/EDIT)  ✅ same structure style as your sample modal
========================== -->
<div class="modal fade" id="loanModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="loanForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="m_id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-cash-coin me-2 text-primary"></i>
            <span id="loanModalTitle">Add Loan</span>
          </h5>
          <small class="text-muted">Fill in the loan information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Deduction</label>
            <select class="form-select" id="m_deduction" name="deduction_id" required></select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Name</label>
            <div class="input-group">
              <input type="text" class="form-control" id="m_emp_name" placeholder="Search employee..." autocomplete="off">
              <button class="btn btn-outline-primary" type="button" onclick="searchEmployee()">
                <i class="bi bi-search"></i>
              </button>
            </div>
            <input type="hidden" id="m_emp_id" name="emp_id">
            <div id="empResults" class="list-group mt-1" style="max-height:160px; overflow:auto; display:none;"></div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Status</label>
            <select class="form-select" id="m_status" name="status" required>
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Account Number</label>
            <input type="text" class="form-control" id="m_account_no" name="account_no" placeholder="Optional">
          </div>

          <div class="col-md-6">
            <label class="form-label">Loan Amount</label>
            <input type="number" step="0.01" min="0" class="form-control" id="m_amount" name="amount" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">No. of Month</label>
            <input type="number" min="1" class="form-control" id="m_no_months" name="no_months" required>
          </div>

          <div class="col-md-3">
            <label class="form-label">Rem. Month</label>
            <input type="number" class="form-control" id="m_rem_months" disabled>
          </div>

          <div class="col-md-6">
            <label class="form-label">Date</label>
            <input type="date" class="form-control" id="m_loan_date" name="loan_date" required>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="button" class="btn btn-primary px-4" onclick="saveLoan()">
          <i class="bi bi-save me-1"></i> Save Loan
        </button>
      </div>

    </form>
  </div>
</div>


<script>
  const loanDT = $('#loanTable').DataTable({
    deferRender:true,
    paging:true,
    searching:true,
    ordering:false,
    autoWidth:false,
    responsive:false,
    scrollX:true,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>rt<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    pageLength: 25
  });

  let loanTimer = null;
  function loanAutoLoad(){
    clearTimeout(loanTimer);
    loanTimer = setTimeout(loadLoans, 150);
  }

  $(document).ready(function(){
    $('#loanSearch').on('keyup', function(){
      loanDT.search(this.value).draw();
    });

    const today = new Date().toISOString().slice(0,10);
    $('#loanDateFrom').val(today);
    $('#loanDateTo').val(today);
    $('#m_loan_date').val(today);

    loadDeductionOptions();

    // ✅ auto-load on filter change
    $('#loanDeduction, #loanDateFrom, #loanDateTo').on('change', loanAutoLoad);

    loadLoans();

    $('#m_no_months').on('input', function(){
      $('#m_rem_months').val(this.value || 0);
    });

    // if user types, auto search employee
    $('#m_emp_name').on('keyup', function(e){
      if(e.key === 'Enter') return;
      const q = $(this).val().trim();
      if(q.length >= 2) searchEmployee();
      if(q.length === 0) $('#empResults').hide().empty();
    });
  });

  function filters(){
    return {
      deduction_id: $('#loanDeduction').val(),
      date_from: $('#loanDateFrom').val(),
      date_to: $('#loanDateTo').val(),
    };
  }

  function loadDeductionOptions(){
    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.loan.deductions') }}",
      successCallback:function(res){
        const list = res.data?.list || [];
        const optFilter = ['<option value="">All</option>']
          .concat(list.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`))
          .join('');
        $('#loanDeduction').html(optFilter);

        const optModal = list.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`).join('');
        $('#m_deduction').html(optModal);
      }
    });
  }

  function loadLoans(){
    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.loan.load') }}",
      data: filters(),
      successCallback:function(res){
        const list = res.data?.list || [];
        const rows = list.map((r, idx) => ([
          (idx+1),
          escapeHtml(r.name ?? ''),
          escapeHtml(r.account_no ?? ''),
          `<div class="num">${money(r.amount ?? 0)}</div>`,
          `<div class="num">${escapeHtml(r.no_months ?? '')}</div>`,
          escapeHtml(r.start_month ?? ''),
          escapeHtml(r.end_month ?? ''),
          `<div class="num">${escapeHtml(r.rem_months ?? '')}</div>`
        ]));
        loanDT.clear().rows.add(rows).draw(false);
      },
      errorCallback:function(){
        Swal.fire('Error','Unable to load loans.','error');
      }
    });
  }

  function openLoanModal(){
    resetLoanModal();
    new bootstrap.Modal(document.getElementById('loanModal')).show();
  }

  function resetLoanModal(){
    $('#loanForm')[0].reset();
    $('#m_id').val('');
    $('#m_emp_id').val('');
    $('#m_emp_name').val('');
    $('#empResults').hide().empty();

    const today = new Date().toISOString().slice(0,10);
    $('#m_loan_date').val(today);
    $('#m_rem_months').val(0);
    $('#loanModalTitle').text('Add Loan');
  }

  function searchEmployee(){
    const q = $('#m_emp_name').val().trim();
    if(!q){
      $('#empResults').hide().empty();
      return;
    }

    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.loan.employees') }}",
      data: { q },
      successCallback:function(res){
        const list = res.data?.list || [];
        if(list.length === 0){
          $('#empResults').show().html(`<div class="list-group-item text-muted">No results</div>`);
          return;
        }

        const html = list.map(e => `
          <button type="button" class="list-group-item list-group-item-action"
                  onclick="pickEmployee('${e.id}', '${escapeHtml(e.name)}')">
            ${escapeHtml(e.name)}
          </button>
        `).join('');

        $('#empResults').show().html(html);
      }
    });
  }

  function pickEmployee(id, name){
    $('#m_emp_id').val(id);
    $('#m_emp_name').val(name);
    $('#empResults').hide().empty();
  }

  function saveLoan(){
    const payload = {
      _token: "{{ csrf_token() }}",
      id: $('#m_id').val(),
      deduction_id: $('#m_deduction').val(),
      emp_id: $('#m_emp_id').val(),
      status: $('#m_status').val(),
      account_no: $('#m_account_no').val(),
      amount: $('#m_amount').val(),
      no_months: $('#m_no_months').val(),
      loan_date: $('#m_loan_date').val(),
    };

    if(!payload.emp_id){
      Swal.fire('Oops','Please select an employee name.','warning');
      return;
    }

    ajaxRequest({
      method:'POST',
      url: "{{ route('transaction.loan.store') }}",
      data: payload,
      successCallback:function(res){
        Swal.fire('Saved', res.message ?? 'Loan saved.', 'success');
        bootstrap.Modal.getInstance(document.getElementById('loanModal'))?.hide();
        loadLoans();
      },
      errorCallback:function(){
        Swal.fire('Error','Save failed.','error');
      }
    });
  }

  function money(n){
    const x = parseFloat(n ?? 0);
    return x.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
  }

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }
</script>
@endsection