@extends('layouts.app')

@section('title', 'Employee Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  /* keep controls aligned like your other pages */
  .eb-controls .form-select,
  .eb-controls .form-control,
  .eb-controls .btn { height: 38px; }

  .eb-controls .btn{
    padding: 0 14px;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  /* datatable look like your screenshot */
  table.dataTable thead th{
    font-weight: 800;
    vertical-align: bottom;
    white-space: normal; /* allow wrap for long headers */
  }

  /* input fields inside table */
  .benefit-input{
    height: 34px;
    padding: 6px 10px;
    text-align: right;
    min-width: 110px;
  }

  .benefit-input[readonly]{
    background: #f8fafc;
    cursor: not-allowed;
  }

  /* make name column wider */
  #benefitsTable td.name-col{ white-space: nowrap; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="employee_benefits" role="tabpanel">

  {{-- HEADER (same layout as your other pages) --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Employee Benefits</h4>
        <small class="text-muted">Filter by branch and department, then update employee benefit amounts.</small>
      </div>

      <div class="d-flex gap-2">
        <button class="btn btn-primary fw-semibold" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>

        <button class="btn btn-success fw-semibold" id="btnSaveAll" type="button">
          <i class="bi bi-save2"></i> Save All
        </button>
      </div>
    </div>
  </div>

  {{-- TOP FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body eb-controls">
      <div class="row g-3 align-items-end">

        {{-- Branch --}}
        <div class="col-lg-3 col-md-4">
          <label class="form-label fw-semibold mb-1">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">-- All Branch --</option>
            {{-- filled by ajax --}}
          </select>
        </div>

        {{-- Department --}}
        <div class="col-lg-4 col-md-5">
          <label class="form-label fw-semibold mb-1">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">-- All Department --</option>
            {{-- filled by ajax --}}
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="benefitsTable">
          <thead class="table-light">
            <tr id="headerRow">
              <th width="80">No.</th>
              <th width="280">Name</th>
              {{-- Headers will be injected here --}}
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

      <small class="text-muted d-block mt-2">
        Tip: You can edit values directly in the table then click <b>Save All</b>.
      </small>
    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
  let benefitsDT;
$(document).ready(function () {

  // =============================
  // Helpers
  // =============================
  const money = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    const val = isNaN(n) ? 0 : n;
    return val.toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});
  };

  const toNumber = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  // =============================
  // DataTable
  // =============================
  const benefitsDT = $('#benefitsTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true,
    // optional: add vertical scroll like screenshot
    scrollY: '420px',
    scrollCollapse: true,
    columnDefs: [
      { targets: [2], className: 'text-end', render: d => money(d) },
      { targets: [0], className: 'text-center' },
    ]
  });

  // =============================
  // Load dropdowns
  // =============================
  loadBranches();

  function loadBranches(){
    ajaxRequest({
      method: 'GET',
      url: '/branches/list', // ✅ change to your branch route
      data: {},
      successCallback: function(res){
        const rows = res.data || res || [];
        const $b = $('#filterBranch');
        $b.empty().append(`<option value="">-- All Branch --</option>`);
        rows.forEach(r=>{
          const id = r.id ?? r.branch_id ?? '';
          const name = r.name ?? r.branch_name ?? '';
          $b.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });
        loadDepartments(); // initial
      },
      errorCallback: function(){ /* ignore */ }
    });
  }

  // if your departments depend on branch, keep this
  $('#filterBranch').on('change', function(){
    loadDepartments();
  });

  function loadDepartments(){
    ajaxRequest({
      method: 'GET',
      url: '/departments/list', // ✅ change to your department route
      data: { branch_id: $('#filterBranch').val() },
      successCallback: function(res){
        const rows = res.data || res || [];
        const $d = $('#filterDepartment');
        $d.empty().append(`<option value="">-- All Department --</option>`);
        rows.forEach(r=>{
          const id = r.id ?? r.department_id ?? '';
          const name = r.name ?? r.department_name ?? '';
          $d.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });
      },
      errorCallback: function(){ /* ignore */ }
    });
  }

  // =============================
  // View (load table)
  // =============================
  $('#btnView').on('click', loadBenefits);
  loadBenefits();

  function loadBenefits(){
    ajaxRequest({
      method: 'GET',
      url: '/reports/employee-benefits/list', // ✅ change to your route
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
      },
      successCallback: function(res){
        renderBenefits(res.data || []);
      },
      errorCallback: function(){
        renderBenefits([]);
      }
    });
  }

  function makeInput(employeeId, field, value){
    const v = toNumber(value);
    return `
      <input type="number"
        class="form-control form-control-sm benefit-input benefit-field"
        step="0.01" min="0"
        value="${v}"
        data-employee-id="${employeeId}"
        data-field="${field}">
    `;
  }

    function renderBenefits(res) {
        const columns = res.columns || []; // from 'benefit' table
        const rows = res.data || [];       // from 'employee' + 'embenefit'
        const headerRow = $('#benefitsTable thead tr');

        // 1. RESET HEADERS: Keep "No." and "Name", remove the rest
        headerRow.find('th:gt(1)').remove();

        // 2. BUILD DYNAMIC HEADERS
        columns.forEach(col => {
            headerRow.append(`<th class="text-end">${escapeHtml(col.name)}</th>`);
        });

        // 3. DESTROY DATATABLE (Required to change DOM structure)
        if ($.fn.DataTable.isDataTable('#benefitsTable')) {
            $('#benefitsTable').DataTable().destroy();
        }
        $('#benefitsTable tbody').empty();

        // 4. BUILD ROWS
        rows.forEach((emp, i) => {
            let rowHtml = `<tr>
                <td class="text-center">${i + 1}</td>
                <td><span class="name-col">${escapeHtml(emp.name)}</span></td>`;

            // Loop through the benefits columns defined in step 2
            columns.forEach(col => {
                // emp.benefits is the keyed array [benefitid => amt]
                const amount = emp.benefits[col.id] || 0; 
                
                rowHtml += `<td>
                    <input type="number" 
                        class="form-control form-control-sm benefit-input benefit-field" 
                        step="0.01" 
                        value="${amount}" 
                        data-employee-id="${emp.id}" 
                        data-benefit-id="${col.id}">
                </td>`;
            });

            rowHtml += `</tr>`;
            $('#benefitsTable tbody').append(rowHtml);
        });

        // 5. RE-INITIALIZE DATATABLE
        benefitsDT = $('#benefitsTable').DataTable({
            scrollX: true,
            scrollY: '450px',
            scrollCollapse: true,
            paging: false, // Usually better for "Save All" screens
            fixedColumns: { left: 2 } // Keep Name visible while scrolling
        });
    }

  // =============================
  // Save All (collect edited values)
  // =============================
  $('#btnSaveAll').on('click', function(){
    const payload = {}; // { employeeId: {field:value,...}, ... }

    $('.benefit-field').each(function(){
      const empId = $(this).data('employee-id');
      const field = $(this).data('field');
      const value = toNumber($(this).val());

      if(!empId) return;
      if(!payload[empId]) payload[empId] = {};
      payload[empId][field] = value;
    });

    ajaxRequest({
      method: 'POST',
      url: '/reports/employee-benefits/save', // ✅ change to your save route
      data: { items: payload },
      successCallback: function(res){
        Swal.fire({
          icon: 'success',
          title: 'Saved!',
          text: res.message || 'Employee benefits updated.',
          timer: 1600,
          showConfirmButton: false
        });
        loadBenefits();
      },
      errorCallback: function(){
        Swal.fire({
          icon: 'error',
          title: 'Failed',
          text: 'Unable to save changes. Please try again.'
        });
      }
    });
  });

});
</script>
@endpush
