@extends('layouts.app')

@section('title', 'Adjustment Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="adjustment_deduction" role="tabpanel">

  {{-- ✅ HEADER (Copied from Benefit Page) --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Adjustment Deduction</h4>
        <small class="text-muted">
          Filter by month period, then view or add new deduction adjustments.
        </small>
      </div>

      <div class="d-flex gap-2">
        <button class="btn btn-primary fw-semibold" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>

        <button type="button" class="btn btn-success fw-semibold" id="btnAddNew">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body ad-controls">
      <div class="row g-3 align-items-end">

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">Month Period</label>
        </div>

        {{-- Month --}}
        <div class="col-lg-2 col-md-3">
          <select class="form-select" id="filterMonth">
            <option value="01">January</option>
            <option value="02" selected>February</option>
            <option value="03">March</option>
            <option value="04">April</option>
            <option value="05">May</option>
            <option value="06">June</option>
            <option value="07">July</option>
            <option value="08">August</option>
            <option value="09">September</option>
            <option value="10">October</option>
            <option value="11">November</option>
            <option value="12">December</option>
          </select>
        </div>
        
        {{-- Year --}}
        <div class="col-lg-2 col-md-3">
          <select class="form-select" id="filterYear">
              @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                  <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>
                      {{ $y }}
                  </option>
              @endfor
          </select>
        </div>

        {{-- Period --}}
        <div class="col-lg-3 col-md-4">
          <select class="form-select" id="filterPeriod">
            <option value="1">1st of the Month</option>
            <option value="15" selected>15th of the Month</option>
            <option value="30">End of the Month</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="deductionTable">
          <thead class="table-light">
            <tr>
              <th width="90">No.</th>
              <th>Name</th>
              <th width="180" class="text-center">Amount</th>
              <th width="180" class="text-center">Deduction</th>
              <th width="160" class="text-center">Month</th>
              <th width="140" class="text-center">Year</th>
              <th width="170" class="text-center">Period</th>
              <th width="160" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

{{-- ADD NEW MODAL --}}
<div class="modal fade" id="addDeductionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <h5 class="modal-title fw-semibold">Add Record</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3">

          {{-- Deduction --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-2 col-form-label">Deduction</label>
              <div class="col-md-10">
                <select class="form-select" id="mDeduction">
                  <option value="">-- Select Deduction --</option>
                </select>
              </div>
            </div>
          </div>

          {{-- Name --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-2 col-form-label">Name</label>
              <div class="col-md-10">
                <div class="input-group">
                  <input type="text" class="form-control bg-light" id="mName" readonly>
                  <button class="btn btn-outline-secondary" type="button" id="btnFindEmployee">
                    <i class="bi bi-search"></i>
                  </button>
                </div>

                <input type="hidden" id="mEmployeeId">
                <input type="hidden" id="mEmployeeCode">
              </div>
            </div>
          </div>

          {{-- Amount --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-2 col-form-label">Amount</label>
              <div class="col-md-4">
                <input type="number" class="form-control" id="mAmount" step="0.01" min="0">
              </div>
            </div>
          </div>

          {{-- Post Period --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-2 col-form-label">Post Period</label>
              <div class="col-md-10">
                <div class="row g-2">
                  <div class="col-md-4">
                    <select class="form-select" id="mMonth">
                      <option value="01">January</option>
                      <option value="02">February</option>
                      <option value="03">March</option>
                      <option value="04">April</option>
                      <option value="05">May</option>
                      <option value="06">June</option>
                      <option value="07">July</option>
                      <option value="08">August</option>
                      <option value="09">September</option>
                      <option value="10">October</option>
                      <option value="11">November</option>
                      <option value="12">December</option>
                    </select>
                  </div>

                  <div class="col-md-3">
                    <select class="form-select" id="mYear">
                      @for($y = date('Y'); $y >= 2018; $y--)
                        <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>
                          {{ $y }}
                        </option>
                      @endfor
                    </select>
                  </div>

                  <div class="col-md-5">
                    <select class="form-select" id="mPeriod">
                      <option value="1">1st of the Month</option>
                      <option value="15" selected>15th of the Month</option>
                      <option value="30">End of the Month</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-warning text-white" type="button" id="btnModalSave">
          <i class="bi bi-download"></i> Save
        </button>
        <button class="btn btn-success text-white" type="button" id="btnModalNew">
          <i class="bi bi-plus-lg"></i> New
        </button>
        <button class="btn btn-danger" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>

{{-- EMPLOYEE LIST MODAL --}}
<div class="modal fade" id="employeeListModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <h5 class="modal-title fw-semibold">Employee List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light">
              <tr>
                <th width="80">No.</th>
                <th width="130">Code</th>
                <th>Name</th>
                <th width="170">Designation</th>
                <th width="220">Department</th>
                <th width="200">Branch</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>
@endsection


@push('scripts')
<script>
$(document).ready(function () {

  const money = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    const val = isNaN(n) ? 0 : n;
    return val.toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});
  };

  // main table
  const deductionTable = $('#deductionTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets: 2, className: 'text-end', render: d => money(d) }
    ]
  });

  // view
  $('#btnView').on('click', loadDeductions);

  // add new
  $('#btnAddNew').on('click', function(){
    $('#mMonth').val($('#filterMonth').val());
    $('#mYear').val($('#filterYear').val());
    $('#mPeriod').val($('#filterPeriod').val());
    $('#addDeductionModal').modal('show');
  });

  // modal new
  $('#btnModalNew').on('click', function(){
    $('#mDeduction').val('');
    $('#mEmployeeId').val('');
    $('#mEmployeeCode').val('');
    $('#mName').val('');
    $('#mAmount').val('');
    $('#mMonth').val($('#filterMonth').val());
    $('#mYear').val($('#filterYear').val());
    $('#mPeriod').val($('#filterPeriod').val());
  });

  // modal save (hook your save route)
  $('#btnModalSave').on('click', function(){
    alert('Connect SAVE route for adjustment deduction here');
  });

  // initial
  loadDeductions();

  function loadDeductions(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/employee/adjustment_deductions/list', // ✅ change to your route
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        period: $('#filterPeriod').val()
      },
      successCallback: function(res){
        renderDeductions(res.data || []);
      },
      errorCallback: function(){
        renderDeductions([]);
      }
    });
  }

  function renderDeductions(rows){
    deductionTable.clear();

    rows.forEach((r,i)=>{
      deductionTable.row.add([
        i+1,
        r.employee_name ?? r.name ?? '',
        r.amount ?? 0,
        r.deduction ?? r.deduction_name ?? '',
        r.month ?? '',
        r.year ?? '',
        r.period ?? '',
        '' // action column
      ]);
    });

    deductionTable.draw();
  }

  // =============================
  // Employee picker
  // =============================
  let employeeDT = null;

  $('#btnFindEmployee').on('click', function(){
    $('#employeeListModal').modal('show');
    loadEmployees();
  });

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: '/employee/list', // ✅ change to your real employee list route
      data: {},
      successCallback: function(res){
        renderEmployees(res.data || res || []);
      },
      errorCallback: function(){
        renderEmployees([]);
      }
    });
  }

  function renderEmployees(rows){
    if(employeeDT){
      employeeDT.clear();
      rows.forEach((r,i)=> employeeDT.row.add(makeEmployeeRow(r,i)));
      employeeDT.draw();
      return;
    }

    employeeDT = $('#employeeTable').DataTable({
      processing: true,
      paging: true,
      searching: true,
      ordering: false,
      lengthChange: true,
      scrollX: true
    });

    rows.forEach((r,i)=> employeeDT.row.add(makeEmployeeRow(r,i)));
    employeeDT.draw();
  }

  function makeEmployeeRow(r,i){
    const id   = r.id ?? r.employee_id ?? '';
    const code = r.code ?? r.emp_code ?? r.employee_code ?? '';
    const name = r.name ?? r.employee_name ?? r.full_name ?? '';
    const des  = r.designation ?? r.position ?? '';
    const dept = r.department ?? r.department_name ?? '';
    const br   = r.branch ?? r.branch_name ?? '';

    return [
      i+1,
      `<a href="#" class="pick-emp text-decoration-none"
          data-id="${id}"
          data-code="${escapeHtml(code)}"
          data-name="${escapeHtml(name)}">${escapeHtml(code)}</a>`,
      `<a href="#" class="pick-emp text-decoration-none"
          data-id="${id}"
          data-code="${escapeHtml(code)}"
          data-name="${escapeHtml(name)}">${escapeHtml(name)}</a>`,
      escapeHtml(des),
      escapeHtml(dept),
      escapeHtml(br),
    ];
  }

  $(document).on('click', '.pick-emp', function(e){
    e.preventDefault();
    $('#mEmployeeId').val($(this).data('id'));
    $('#mEmployeeCode').val($(this).data('code'));
    $('#mName').val($(this).data('name'));
    $('#employeeListModal').modal('hide');
  });

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

});
</script>
@endpush
