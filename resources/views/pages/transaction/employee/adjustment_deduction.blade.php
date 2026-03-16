@extends('layouts.app')

@section('title', 'Adjustment Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #adSearch{
    width:280px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #adjustment_deduction .table-scroll{
    height:55vh;
  }

  #deductionTable th,
  #deductionTable td,
  #employeeTable th,
  #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #deductionTable th,
  #deductionTable td{
    font-size:.9rem;
  }

  .num{
    text-align:right;
    font-variant-numeric: tabular-nums;
  }

  .action-btn{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }

  .period-badge{
    display:inline-flex;
    align-items:center;
    padding:6px 10px;
    border-radius:999px;
    font-size:.78rem;
    font-weight:600;
    background:#eff6ff;
    color:#1d4ed8;
    border:1px solid #bfdbfe;
  }

  #addDeductionModal .modal-header,
  #editDeductionModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9ecef;
  }

  #addDeductionModal .modal-footer,
  #editDeductionModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9ecef;
  }

  #addDeductionModal .form-select,
  #addDeductionModal .form-control,
  #editDeductionModal .form-select,
  #editDeductionModal .form-control{
    height:40px;
    border-radius:8px;
    border:1px solid #ced4da;
    box-shadow:none !important;
  }

  #addDeductionModal .form-select:focus,
  #addDeductionModal .form-control:focus,
  #editDeductionModal .form-select:focus,
  #editDeductionModal .form-control:focus{
    border-color:#86b7fe;
  }

  #addDeductionModal .col-form-label,
  #editDeductionModal .col-form-label{
    color:#374151;
  }

  #addDeductionModal #adAmount,
  #editDeductionModal #edAmount{
    text-align:right;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="adjustment_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Adjustment Deduction</h5>
        <small class="text-muted">Manage and review employee deduction adjustments by payroll period.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        @can('create adjustment deduction')
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddNew">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan

        <input type="text"
               id="adSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              <option value="">All Month</option>
              @foreach(range(1,12) as $m)
                <option value="{{ $m }}">
                  {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="filterYear">
              <option value="">All Year</option>
              @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                <option value="{{ $y }}">{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Period</label>
            <select class="form-select" id="filterPeriod">
              <option value="">All Period</option>
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <div class="text-muted small">
              Records auto-load when you change the filters.
            </div>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="deductionTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px;">No.</th>
                <th>Employee Name</th>
                <th class="text-end" style="width:140px;">Amount</th>
                <th style="width:220px;">Deduction Type</th>
                <th style="width:140px;">Month</th>
                <th style="width:110px;">Year</th>
                <th style="width:170px;">Period</th>
                <th style="width:120px;" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

{{-- ADD MODAL --}}
<div class="modal fade" id="addDeductionModal" tabindex="-1" aria-labelledby="addDeductionModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow" style="border-radius:14px; overflow:hidden;">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold" id="addDeductionModalLabel">Add Record</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4">
        <form id="addDeductionForm">
          @csrf
          <input type="hidden" id="adEmployeeId" name="emid">

          <div class="row g-3">
            <div class="col-12">
              <div class="row align-items-center">
                <label for="adDeduction" class="col-md-2 col-form-label fw-semibold">Deduction</label>
                <div class="col-md-10">
                  <select class="form-select" id="adDeduction" name="deducid">
                    <option value="">Select deduction</option>
                    @foreach($deductions as $deduction)
                      <option value="{{ $deduction->id }}">
                        {{ $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Deduction '.$deduction->id }}
                      </option>
                    @endforeach
                  </select>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label class="col-md-2 col-form-label fw-semibold">Name</label>
                <div class="col-md-10">
                  <div class="input-group">
                    <input type="text"
                           class="form-control"
                           id="adEmployeeName"
                           placeholder="Select employee..."
                           readonly>
                    <button type="button"
                            class="btn btn-outline-primary"
                            id="btnPickAddEmployee">
                      <i class="bi bi-search"></i> Pick
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label for="adAmount" class="col-md-2 col-form-label fw-semibold">Amount</label>
                <div class="col-md-4">
                  <input type="text" class="form-control" id="adAmount" name="amt" placeholder="0.00" autocomplete="off">
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label class="col-md-2 col-form-label fw-semibold">Post Period</label>
                <div class="col-md-10">
                  <div class="row g-2">
                    <div class="col-md-4">
                      <select class="form-select" id="adMonth" name="mnth">
                        <option value="">Month</option>
                        @for($m = 1; $m <= 12; $m++)
                          <option value="{{ $m }}">
                            {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                          </option>
                        @endfor
                      </select>
                    </div>

                    <div class="col-md-3">
                      <select class="form-select" id="adYear" name="yr">
                        <option value="">Year</option>
                        @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                          <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                      </select>
                    </div>

                    <div class="col-md-5">
                      <select class="form-select" id="adPeriod" name="period">
                        <option value="">Select period</option>
                        <option value="1">15th of the Month</option>
                        <option value="2">30th of the Month</option>
                      </select>
                    </div>
                  </div>
                </div>
              </div>
            </div>

          </div>
        </form>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-primary px-4" id="btnSaveDeduction">
          <i class="bi bi-save me-1"></i> Save
        </button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>
      </div>
    </div>
  </div>
</div>

{{-- EDIT MODAL --}}
<div class="modal fade" id="editDeductionModal" tabindex="-1" aria-labelledby="editDeductionModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow" style="border-radius:14px; overflow:hidden;">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold" id="editDeductionModalLabel">Edit Record</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body px-4 py-4">
        <form id="editDeductionForm">
          @csrf
          <input type="hidden" id="edId" name="id">
          <input type="hidden" id="edEmployeeId" name="emid">

          <div class="row g-3">
            <div class="col-12">
              <div class="row align-items-center">
                <label for="edDeduction" class="col-md-2 col-form-label fw-semibold">Deduction</label>
                <div class="col-md-10">
                  <select class="form-select" id="edDeduction" name="deducid">
                    <option value="">Select deduction</option>
                    @foreach($deductions as $deduction)
                      <option value="{{ $deduction->id }}">
                        {{ $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Deduction '.$deduction->id }}
                      </option>
                    @endforeach
                  </select>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label class="col-md-2 col-form-label fw-semibold">Name</label>
                <div class="col-md-10">
                  <div class="input-group">
                    <input type="text"
                           class="form-control"
                           id="edEmployeeName"
                           placeholder="Select employee..."
                           readonly>
                    <button type="button"
                            class="btn btn-outline-primary"
                            id="btnPickEditEmployee">
                      <i class="bi bi-search"></i> Pick
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label for="edAmount" class="col-md-2 col-form-label fw-semibold">Amount</label>
                <div class="col-md-4">
                  <input type="text" class="form-control" id="edAmount" name="amt" placeholder="0.00" autocomplete="off">
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="row align-items-center">
                <label class="col-md-2 col-form-label fw-semibold">Post Period</label>
                <div class="col-md-10">
                  <div class="row g-2">
                    <div class="col-md-4">
                      <select class="form-select" id="edMonth" name="mnth">
                        <option value="">Month</option>
                        @for($m = 1; $m <= 12; $m++)
                          <option value="{{ $m }}">
                            {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                          </option>
                        @endfor
                      </select>
                    </div>

                    <div class="col-md-3">
                      <select class="form-select" id="edYear" name="yr">
                        <option value="">Year</option>
                        @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                          <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                      </select>
                    </div>

                    <div class="col-md-5">
                      <select class="form-select" id="edPeriod" name="period">
                        <option value="">Select period</option>
                        <option value="1">15th of the Month</option>
                        <option value="2">30th of the Month</option>
                      </select>
                    </div>
                  </div>
                </div>
              </div>
            </div>

          </div>
        </form>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-primary px-4" id="btnUpdateDeduction">
          <i class="bi bi-save me-1"></i> Update
        </button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>
      </div>
    </div>
  </div>
</div>

{{-- EMPLOYEE PICKER MODAL --}}
<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee</small>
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
            <input type="text"
                   id="employeeModalSearch"
                   class="form-control form-control-sm table-search"
                   placeholder="Search employee...">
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
@endsection

@push('scripts')
<script>
let EMPLOYEE_MODAL_ROWS = [];
let employeePickTarget = 'add';

$(document).ready(function () {
  const canUpdate = @json(auth()->user()?->can('update adjustment deduction'));
  const canDelete = @json(auth()->user()?->can('delete adjustment deduction'));

  const addDeductionModal = new bootstrap.Modal(document.getElementById('addDeductionModal'));
  const editDeductionModal = new bootstrap.Modal(document.getElementById('editDeductionModal'));
  const employeeModal = new bootstrap.Modal(document.getElementById('employeeModal'));

  const monthNames = {
    '01': 'January',
    '02': 'February',
    '03': 'March',
    '04': 'April',
    '05': 'May',
    '06': 'June',
    '07': 'July',
    '08': 'August',
    '09': 'September',
    '10': 'October',
    '11': 'November',
    '12': 'December'
  };

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  function toastSuccess(message) {
    Swal.fire({
      icon: 'success',
      title: 'Success',
      text: message,
      timer: 1600,
      showConfirmButton: false
    });
  }

  function toastError(message) {
    Swal.fire({
      icon: 'error',
      title: 'Error',
      text: message
    });
  }

  function money(value) {
    const num = Number(String(value ?? 0).replace(/,/g, ''));
    return isNaN(num) ? '0.00' : num.toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function monthLabel(month) {
    const m = String(month).padStart(2, '0');
    return monthNames[m] ?? month ?? '';
  }

  function periodLabel(period) {
    if (String(period) === '1') return '15th of the Month';
    if (String(period) === '2') return '30th of the Month';
    return period ?? '';
  }

  function restrictMoneyInput(selector) {
    $(document).on('input', selector, function () {
      let value = $(this).val().replace(/[^0-9.]/g, '');
      const parts = value.split('.');

      if (parts.length > 2) {
        value = parts[0] + '.' + parts.slice(1).join('');
      }

      const parts2 = value.split('.');
      if (parts2[1]) {
        parts2[1] = parts2[1].substring(0, 2);
        value = parts2[0] + '.' + parts2[1];
      }

      $(this).val(value);
    });

    $(document).on('blur', selector, function () {
      let value = $(this).val().replace(/,/g, '').trim();

      if (value === '' || isNaN(value)) {
        $(this).val('');
        return;
      }

      $(this).val(parseFloat(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      }));
    });
  }

  restrictMoneyInput('#adAmount');
  restrictMoneyInput('#edAmount');

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const deductionTable = $('#deductionTable').DataTable({
    paging: true,
    searching: true,
    ordering: false,
    info: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    language: {
      emptyTable: 'No records available for the selected period.'
    },
    columnDefs: [
      { targets: 0, className: 'text-center' },
      { targets: 2, className: 'text-end' },
      { targets: 7, className: 'text-center' }
    ]
  });

  const employeeTable = $('#employeeTable').DataTable({
    processing:false,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom: dtDom,
    language:{
      emptyTable:'No employees found.'
    },
    columnDefs:[
      { targets:-1, orderable:false, searchable:false, className:'text-center' }
    ]
  });

  $('#adSearch').on('keyup', function(){
    deductionTable.search(this.value).draw();
  });

  $('#employeeModalSearch').on('keyup', function(){
    employeeTable.search(this.value).draw();
  });

  $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function(){
    renderEmployeeModalRows(EMPLOYEE_MODAL_ROWS);
  });

  $('#employeeModal').on('shown.bs.modal', function () {
    employeeTable.columns.adjust().draw(false);
  });

  const s2Base = { width:'resolve', dropdownAutoWidth:false };

  if($.fn.select2){
    $('#filterMonth').select2({
      ...s2Base,
      placeholder:'All Month',
      allowClear:true,
      minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
      ...s2Base,
      placeholder:'All Year',
      allowClear:true
    });

    $('#filterPeriod').select2({
      ...s2Base,
      placeholder:'All Period',
      allowClear:true,
      minimumResultsForSearch: Infinity
    });

    $('#employeeFilterBranch').select2({
      ...s2Base,
      placeholder:'All Branch',
      allowClear:true,
      dropdownParent: $('#employeeModal')
    });

    $('#employeeFilterDepartment').select2({
      ...s2Base,
      placeholder:'All Department',
      allowClear:true,
      dropdownParent: $('#employeeModal')
    });

    $('#adDeduction').select2({
      ...s2Base,
      dropdownParent: $('#addDeductionModal')
    });

    $('#adMonth').select2({
      ...s2Base,
      dropdownParent: $('#addDeductionModal')
    });

    $('#adYear').select2({
      ...s2Base,
      dropdownParent: $('#addDeductionModal')
    });

    $('#adPeriod').select2({
      ...s2Base,
      dropdownParent: $('#addDeductionModal')
    });

    $('#edDeduction').select2({
      ...s2Base,
      dropdownParent: $('#editDeductionModal')
    });

    $('#edMonth').select2({
      ...s2Base,
      dropdownParent: $('#editDeductionModal')
    });

    $('#edYear').select2({
      ...s2Base,
      dropdownParent: $('#editDeductionModal')
    });

    $('#edPeriod').select2({
      ...s2Base,
      dropdownParent: $('#editDeductionModal')
    });
  }

  function renderActionButtons(row) {
    let html = `<div class="d-inline-flex gap-1">`;

    if (canUpdate) {
      html += `
        <button type="button" class="btn btn-sm btn-outline-success action-btn btn-edit" data-id="${row.id}" title="Edit">
          <i class="bi bi-pencil-square"></i>
        </button>
      `;
    }

    if (canDelete) {
      html += `
        <button type="button" class="btn btn-sm btn-outline-danger action-btn btn-delete" data-id="${row.id}" title="Delete">
          <i class="bi bi-trash"></i>
        </button>
      `;
    }

    html += `</div>`;
    return html;
  }

  function renderDeductions(rows = []) {
    deductionTable.clear();

    rows.forEach((row, index) => {
      deductionTable.row.add([
        index + 1,
        row.employee_name ?? '',
        money(row.amt ?? 0),
        row.deduction_name ?? '',
        monthLabel(row.mnth),
        row.yr ?? '',
        `<span class="period-badge">${periodLabel(row.period)}</span>`,
        renderActionButtons(row)
      ]);
    });

    deductionTable.draw(false);
  }

  function loadDeductions() {
    $.ajax({
      url: '{{ route('transaction.employee.adjustment_deductions.list') }}',
      method: 'GET',
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        period: $('#filterPeriod').val()
      },
      success: function (res) {
        renderDeductions(res.data ?? []);
      },
      error: function (xhr) {
        console.error(xhr);
        renderDeductions([]);
        toastError(xhr.responseJSON?.message ?? 'Failed to load adjustment deduction records.');
      }
    });
  }

  function resetAddForm() {
    $('#addDeductionForm')[0].reset();
    $('#adEmployeeId').val('');
    $('#adEmployeeName').val('');
    $('#adDeduction').val('').trigger('change');
    $('#adMonth').val('').trigger('change');
    $('#adYear').val('').trigger('change');
    $('#adPeriod').val('').trigger('change');
  }

  function loadEmployees(q = ''){
    $.ajax({
      url: '{{ route('transaction.employee.adjustment_deductions.employee-list') }}',
      type: 'GET',
      data: {
        branch_id: $('#employeeFilterBranch').val(),
        department_id: $('#employeeFilterDepartment').val()
      },
      success: function (response) {
        const rows = response.data || [];
        EMPLOYEE_MODAL_ROWS = rows;
        hydrateEmployeeFilters(rows);
        renderEmployeeModalRows(rows);
        $('#employeeModalSearch').val(q);
        employeeTable.search(q).draw();
      },
      error: function (xhr) {
        console.error(xhr);
        EMPLOYEE_MODAL_ROWS = [];
        renderEmployeeModalRows([]);
        toastError(xhr.responseJSON?.message ?? 'Failed to load employee list.');
      }
    });
  }

  function hydrateEmployeeFilters(rows){
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDept = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    const seenBranches = new Set();
    const seenDepts = new Set();

    rows.forEach(r => {
      const branchId = String(r.branch_id ?? '');
      const branchName = r.branch ?? '';
      if(branchId && branchName && !seenBranches.has(branchId)){
        seenBranches.add(branchId);
        $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
      }

      const deptId = String(r.department_id ?? '');
      const deptName = r.department ?? '';
      if(deptId && deptName && !seenDepts.has(deptId)){
        seenDepts.add(deptId);
        $('#employeeFilterDepartment').append(new Option(deptName, deptId, false, false));
      }
    });

    if(currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length){
      $('#employeeFilterBranch').val(currentBranch);
    } else {
      $('#employeeFilterBranch').val('');
    }

    if(currentDept && $('#employeeFilterDepartment option[value="' + currentDept + '"]').length){
      $('#employeeFilterDepartment').val(currentDept);
    } else {
      $('#employeeFilterDepartment').val('');
    }

    $('#employeeFilterBranch').trigger('change.select2');
    $('#employeeFilterDepartment').trigger('change.select2');
  }

  function renderEmployeeModalRows(rows){
    const branchId = $('#employeeFilterBranch').val();
    const deptId = $('#employeeFilterDepartment').val();

    const filtered = rows.filter(r => {
      const rowBranch = String(r.branch_id ?? '');
      const rowDept = String(r.department_id ?? '');

      if(branchId && rowBranch !== String(branchId)) return false;
      if(deptId && rowDept !== String(deptId)) return false;

      return true;
    });

    employeeTable.clear();

    filtered.forEach((e, idx) => {
      employeeTable.row.add([
        idx + 1,
        e.code ?? '',
        e.employee_name ?? '',
        e.designation ?? '',
        e.department ?? '',
        e.branch ?? '',
        `<button type="button"
                class="btn btn-sm btn-outline-primary fw-semibold"
                data-pick="1"
                data-id="${e.id ?? ''}"
                data-name="${escapeHtml(e.employee_name ?? '')}">
            Select
         </button>`
      ]);
    });

    employeeTable.draw(false);
  }

  function assignPickedEmployee(id, name){
    const decodedName = $('<div>').html(name).text();

    if(employeePickTarget === 'edit'){
      $('#edEmployeeId').val(id);
      $('#edEmployeeName').val(decodedName);
    } else {
      $('#adEmployeeId').val(id);
      $('#adEmployeeName').val(decodedName);
    }

    employeeModal.hide();
  }

  $('#employeeTable tbody').on('click', 'button[data-pick="1"]', function(){
    const id = $(this).data('id');
    const name = $(this).data('name');
    assignPickedEmployee(id, name);
  });

  $('#btnAddNew').on('click', function () {
    resetAddForm();
    addDeductionModal.show();
  });

  $('#btnPickAddEmployee').on('click', function(){
    employeePickTarget = 'add';
    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');
    $('#employeeModalSearch').val('');
    loadEmployees('');
    employeeModal.show();
  });

  $('#btnPickEditEmployee').on('click', function(){
    employeePickTarget = 'edit';
    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');
    $('#employeeModalSearch').val('');
    loadEmployees('');
    employeeModal.show();
  });

  $('#filterMonth, #filterYear, #filterPeriod').on('change', function () {
    loadDeductions();
  });

  $('#btnSaveDeduction').on('click', function () {
    const formData = {
      deducid: $('#adDeduction').val(),
      emid: $('#adEmployeeId').val(),
      amt: $('#adAmount').val().replace(/,/g, ''),
      mnth: $('#adMonth').val(),
      yr: $('#adYear').val(),
      period: $('#adPeriod').val(),
      _token: '{{ csrf_token() }}'
    };

    $.ajax({
      url: '{{ route('transaction.employee.adjustment_deductions.store') }}',
      method: 'POST',
      data: formData,
      success: function (res) {
        addDeductionModal.hide();
        loadDeductions();
        toastSuccess(res.message ?? 'Record added successfully.');
      },
      error: function (xhr) {
        console.error(xhr);
        toastError(xhr.responseJSON?.message ?? 'Failed to save record.');
      }
    });
  });

  $(document).on('click', '.btn-edit', function () {
    const id = $(this).data('id');

    $.ajax({
      url: '{{ url("transaction/employee/adjustment_deductions") }}/' + id,
      method: 'GET',
      success: function (res) {
        const row = res.data || {};

        $('#edId').val(row.id ?? '');
        $('#edDeduction').val(row.deducid ?? '').trigger('change');
        $('#edEmployeeId').val(row.emid ?? '');
        $('#edEmployeeName').val(row.employee_name ?? '');
        $('#edAmount').val(money(row.amt));
        $('#edMonth').val(row.mnth ?? '').trigger('change');
        $('#edYear').val(row.yr ?? '').trigger('change');
        $('#edPeriod').val(row.period ?? '').trigger('change');

        editDeductionModal.show();
      },
      error: function (xhr) {
        console.error(xhr);
        toastError(xhr.responseJSON?.message ?? 'Failed to fetch record.');
      }
    });
  });

  $('#btnUpdateDeduction').on('click', function () {
    const id = $('#edId').val();

    const formData = {
      deducid: $('#edDeduction').val(),
      emid: $('#edEmployeeId').val(),
      amt: $('#edAmount').val().replace(/,/g, ''),
      mnth: $('#edMonth').val(),
      yr: $('#edYear').val(),
      period: $('#edPeriod').val(),
      _token: '{{ csrf_token() }}',
      _method: 'PUT'
    };

    $.ajax({
      url: '{{ url("transaction/employee/adjustment_deductions/update") }}/' + id,
      method: 'POST',
      data: formData,
      success: function (res) {
        editDeductionModal.hide();
        loadDeductions();
        toastSuccess(res.message ?? 'Record updated successfully.');
      },
      error: function (xhr) {
        console.error(xhr);
        toastError(xhr.responseJSON?.message ?? 'Failed to update record.');
      }
    });
  });

  $(document).on('click', '.btn-delete', function () {
    const id = $(this).data('id');

    Swal.fire({
      icon: 'warning',
      title: 'Delete this record?',
      text: 'This action cannot be undone.',
      showCancelButton: true,
      confirmButtonText: 'Yes, delete',
      cancelButtonText: 'Cancel',
      reverseButtons: true
    }).then((result) => {
      if (!result.isConfirmed) return;

      $.ajax({
        url: '{{ url("transaction/employee/adjustment_deductions/delete") }}/' + id,
        method: 'POST',
        data: {
          _token: '{{ csrf_token() }}',
          _method: 'DELETE'
        },
        success: function (res) {
          loadDeductions();
          toastSuccess(res.message ?? 'Record deleted successfully.');
        },
        error: function (xhr) {
          console.error(xhr);
          toastError(xhr.responseJSON?.message ?? 'Failed to delete record.');
        }
      });
    });
  });

  loadDeductions();
});
</script>
@endpush