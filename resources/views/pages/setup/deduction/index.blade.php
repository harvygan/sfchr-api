@extends('layouts.app')

@section('title', 'Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>

  #deduction .card-header .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #deductionSearch{ height: 38px; }

/* table wrapper should scroll */
#deduction .table-responsive{
  max-height: 70vh;
  overflow-y: auto;
  overflow-x: hidden;
  border-radius: 10px;
}

/* table itself stays normal */
#DeductionsTable{
  width: 100% !important;
  margin: 0 !important;
}

#DeductionsTable th,
#DeductionsTable td{
  white-space: nowrap;
  vertical-align: middle;
}

   /* Deduction Modal */
   #deductionModal .modal-dialog { max-width: 600px; }
   #deductionModal .modal-content{ border-radius: 12px; }

   /* Contribution Modal */
  
  
  #contributionModal .modal-dialog { max-width: 1100px; }
  #contributionModal .modal-content{ border-radius: 12px; }

  #contributionModal .modal-body{
    max-height: 70vh;
    overflow: auto;
  }

  .contri-input{
    height: 34px;
    font-size: 13px;
    padding: 4px 10px;
    text-align: right;
    font-variant-numeric: tabular-nums;
  }
  .contri-input::placeholder{ text-align:right; }

  /* Tax modal numeric alignment */
  #contributionTaxModal input.form-control{
    text-align: right;
    font-variant-numeric: tabular-nums;
  }

  /* Small action button */
  .btn-action-sm{
    width: 34px;
    height: 34px;
    padding: 0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }
</style>
@endpush
@section('content')
<!-- =========================
     OBLIGATORY DEDUCTIONS
========================== -->
<div id="deduction">
  <div class="card border-0 shadow-sm">

    <!-- Header -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0 fw-semibold">Obligatory Deductions</h5>
        <small class="text-muted">Manage employee deductions and contributions</small>
      </div>

      <div class="d-flex align-items-center">
        <input type="text" id="deductionSearch" class="form-control form-control-sm me-2"
               placeholder="Search deductions..." style="width: 250px;">

        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openDeductionModal()">
          <i class="fas fa-plus me-1"></i> New Deduction
        </button>
      </div>
    </div>

    <!-- Table -->
    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="DeductionsTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="180">Code</th>
              <th>Deduction</th>
              <th width="160">Contribution</th>
              <th width="120" class="text-center">Obligatory</th>
              <th width="120" class="text-center">Taxable</th>
              <th width="120" class="text-center">SSS Con.</th>
              <th width="160" class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            {{-- Data populated dynamically --}}
          </tbody>
        </table>
      </div>
    </div>

  </div>
</div>

<!-- =========================
     DEDUCTION MODAL (ADD/EDIT)
========================== -->
<div class="modal fade" id="deductionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="DeductionForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-minus-circle me-2 text-primary"></i>
            <span id="DeductionModalTitle">Add Deduction</span>
          </h5>
          <small class="text-muted">Fill in the deduction information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Code</label>
            <input type="text" class="form-control" name="code" placeholder="e.g. Phil-Health" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Name</label>
            <input type="text" class="form-control" name="name" placeholder="Phil-Health Contribution" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Type</label>
            <select class="form-select" name="deductype">
              <option value="">-- Select Type --</option>
              <option value="1">Pag-IBIG</option>
              <option value="2">PhilHealth</option>
              <option value="3">SSS</option>
              <option value="4">Tax</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Group To</label>
            <select class="form-select" name="groupto">
              <option value="">-- Select Group --</option>
              <option value="1">Pag-IBIG</option>
              <option value="2">PhilHealth</option>
              <option value="3">SSS</option>
              <option value="4">Tax</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Contribution</label>
            <select class="form-select" name="contritype">
              <option value="">-- Select Contribution --</option>
              <option value="1">Monthly</option>
              <option value="2">Semi-Monthly</option>
            </select>
          </div>

          <div class="col-md-6 d-flex align-items-end">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="obligaInput" name="obliga" value="1">
              <label class="form-check-label" for="obligaInput">Obligatory?</label>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="submit" class="btn btn-primary px-4" id="DeductionModalSubmit">
          <i class="fas fa-save me-1"></i> Save Deduction
        </button>
      </div>

    </form>
  </div>
</div>

<!-- =========================
     CONTRIBUTION MODAL (MONTHLY)  ✅ DESIGN YOU WANT
========================== -->
<div class="modal fade" id="contributionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <input type="hidden" id="contribution_id" value="">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold mb-0">Table Contribution</h5>
          <small class="text-muted">Update values; changes auto-save</small>
        </div>

        <div class="d-flex align-items-center gap-2">
          <button class="btn btn-success btn-sm" type="button" onclick="createDeductionTable()">
            <i class="fas fa-plus me-1"></i> Add Row
          </button>

          <button class="btn btn-outline-success btn-sm" type="button"
                  onclick="contributionModal($('#contribution_id').val())">
            <i class="fas fa-rotate me-1"></i> Refresh
          </button>

          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body pt-3">
        <div class="table-responsive">
          <table class="table table-bordered align-middle mb-0" id="contriTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px">No.</th>
                <th colspan="2">Salary Range</th>
                <th>Salary Base</th>
                <th>Ee Share</th>
                <th>Er Share</th>
                <th>Monthly Premium</th>
                <th style="width:90px" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody id="contributionTableBody"></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer border-0">
        <button class="btn btn-light border" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- =========================
     CONTRIBUTION (TAX) MODAL
========================== -->
<div class="modal fade" id="contributionTaxModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" id="deduction_id_table">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-table me-2 text-warning"></i>
            Table Contribution (Tax)
          </h5>
          <small class="text-muted">Update values; changes auto-save</small>
        </div>

        <div class="d-flex align-items-center gap-2">
          <button class="btn btn-success btn-sm" type="button" onclick="createExemptionStatus()">
            <i class="fas fa-plus me-1"></i> Exemption/Status
          </button>

          <button class="btn btn-success btn-sm" type="button" onclick="CreateBracket()">
            <i class="fas fa-plus me-1"></i> Add Bracket
          </button>

          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body pt-3">
        <div class="table-responsive mb-3">
          <table class="table table-bordered align-middle" id="contribution-table"></table>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered align-middle" id="salary-bracket-table">
            <thead class="table-light text-uppercase small">
              <tr></tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer border-0">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>

    </div>
  </div>
</div>

<script>
/* =========================================================
   ✅ LIVE COMMA FORMAT (PAYROLL STYLE)
   - shows commas WHILE typing
   - keeps cursor stable
   - send RAW numbers (no commas) to backend
========================================================= */
function unformatNumber(val){
  if(val === null || val === undefined) return '';
  return String(val).replace(/,/g,'').trim();
}

function formatNumber(val){
  val = unformatNumber(val);
  if(val === '') return '';
  if(isNaN(val)) return '';

  const parts = val.split('.');
  const intPartRaw = (parts[0] || '').replace(/[^\d]/g,'');
  if(intPartRaw === '') return '';
  let decPart = parts[1] !== undefined ? String(parts[1]).replace(/[^\d]/g,'') : '';

  if(decPart.length > 2) decPart = decPart.slice(0,2);

  const withComma = Number(intPartRaw).toLocaleString('en-US');
  return decPart.length ? `${withComma}.${decPart}` : withComma;
}

function liveFormatInput(el){
  const start = el.selectionStart ?? el.value.length;
  const old = el.value;

  const rawBeforeCaret = unformatNumber(old.slice(0, start));
  const formatted = formatNumber(old);

  el.value = formatted;

  const formattedBeforeCaret = formatNumber(rawBeforeCaret);
  const newPos = formattedBeforeCaret.length;

  try{ el.setSelectionRange(newPos, newPos); }catch(e){}
}

function bindLiveNumberFormatting(){
  // monthly contribution (only our fields)
  $(document).on('input', '.contri-field', function(){ liveFormatInput(this); });
  $(document).on('blur', '.contri-field', function(){ this.value = formatNumber(this.value); });

  // tax modal numeric inputs
  $(document).on('input', '#contribution-table input, #salary-bracket-table input', function(){
    liveFormatInput(this);
  });
  $(document).on('blur', '#contribution-table input, #salary-bracket-table input', function(){
    this.value = formatNumber(this.value);
  });
}

let DeductionsTable;

$(document).ready(function () {

  bindLiveNumberFormatting();

  DeductionsTable = $('#DeductionsTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    columnDefs: [
      { targets: 7, orderable: false, searchable: false, className: 'text-end' },
      { targets: [4,5,6], orderable: false, searchable: false, className: 'text-center' }
    ]
  });

  loadDeductions();

  $('#deductionSearch').on('keyup', function () {
    DeductionsTable.search(this.value).draw();
  });

  $('#DeductionForm').on('submit', function(e){
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};
    $.each(formArray, function(_, field) {
      formData[field.name] = field.value;
    });

    formData.obliga = $('#obligaInput').is(':checked') ? 1 : 0;

    const isUpdate = formData.id && formData.id !== '';
    const url = isUpdate
      ? '{{ route("setup.deduction.update-deduction") }}'
      : '{{ route("setup.deduction.create-deduction") }}';
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function(res) {
        if(res.success){
          $('#deductionModal').modal('hide');

          $('#deductionModal').one('hidden.bs.modal', function () {
            Swal.fire({
              icon: 'success',
              title: isUpdate ? 'Deduction Updated!' : 'Deduction Saved!',
              text: res.message,
              timer: 2000,
              showConfirmButton: false
            });
            loadDeductions();
          });

        } else {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Failed to save deduction'
          });
        }
      },
      errorCallback: function(err) {
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        Swal.fire({ icon: 'error', title: 'Error', text: msg });
        console.error(err);
      }
    });
  });

});

/* =========================
   LOAD + PARSE MAIN TABLE
========================== */
function loadDeductions() {
  ajaxRequest({
    method: 'GET',
    url: '{{ route("setup.deduction.load-deduction") }}',
    data: null,
    successCallback: function(response) {
      parseDeduction(response.data.deduction || []);
    }
  });
}

function parseDeduction(res) {
  DeductionsTable.clear().draw();

  if (!res || res.length === 0) {
    DeductionsTable.draw();
    return;
  }

  const dataToAdd = res.map(row => {
    const showContriBtn = !(String(row.deductype) === "0" && String(row.groupto) === "0");

    const contriBtn = showContriBtn
      ? (String(row.contritype) === "1"
          ? `<button class="btn btn-sm btn-outline-warning me-1"
                title="Contribution Table"
                onclick="contributionModal('${row.id}')">
                <i class="fas fa-table"></i>
             </button>`
          : `<button class="btn btn-sm btn-outline-warning me-1"
                title="Tax Table"
                onclick="contributionTaxModal('${row.id}')">
                <i class="fas fa-table"></i>
             </button>`
        )
      : '';

    return [
      `${row.id}`,
      `${row.code ?? ''}`,
      `${row.name ?? ''}`,
      `${String(row.contritype) === "1" ? 'Monthly' : 'Semi-Monthly'}`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="obliga"
          ${String(row.obliga) === "1" ? 'checked' : ''}>`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="taxable"
          ${String(row.taxable) === "1" ? 'checked' : ''}>`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="ssscon"
          ${String(row.ssscon) === "1" ? 'checked' : ''}>`,

      `
        <button class="btn btn-sm btn-outline-success me-1"
            title="Edit"
            onclick='openDeductionModal(${JSON.stringify(row)})'>
            <i class="fas fa-edit"></i>
        </button>

        ${contriBtn}

        <button class="btn btn-sm btn-outline-danger"
            title="Delete"
            onclick="deleteDeduction(
              ${row.id},
              '${String(row.code ?? '').replace(/'/g, "\\'")}',
              '${String(row.name ?? '').replace(/'/g, "\\'")}'
            )">
            <i class="fas fa-trash"></i>
        </button>
      `
    ];
  });

  DeductionsTable.rows.add(dataToAdd).draw();

  $('#DeductionsTable')
  .off('change', '.deduction-checkbox')
  .on('change', '.deduction-checkbox', function () {

    const $cb = $(this);
    const id = $cb.data('id');
    const field = $cb.data('field');
    const value = $cb.is(':checked') ? 1 : 0;

    ajaxRequest({
      method: 'POST',
      url: '{{ route("setup.compensation.update-contribution-deduction") }}',
      data: { id, field, value },
      successCallback: function(res){
      },
      errorCallback: function(err){
        // rollback if failed
        $cb.prop('checked', !value);
        Swal.fire('Error', 'Update failed.', 'error');
      }
    });
  });

}

/* =========================
   OPEN DEDUCTION MODAL
========================== */
function openDeductionModal(deduction = null) {
  $('#DeductionForm')[0].reset();

  if (deduction) {
    $('#DeductionModalTitle').text('Update Deduction');
    $('#DeductionModalSubmit').html('<i class="fas fa-save me-1"></i> Update Deduction');

    $('#DeductionForm input[name="id"]').val(deduction.id);
    $('#DeductionForm input[name="code"]').val(deduction.code);
    $('#DeductionForm input[name="name"]').val(deduction.name);
    $('#DeductionForm select[name="contritype"]').val(deduction.contritype);
    $('#DeductionForm select[name="deductype"]').val(deduction.deductype);
    $('#DeductionForm select[name="groupto"]').val(deduction.groupto);

    $('#obligaInput').prop('checked', String(deduction.obliga) === "1");

  } else {
    $('#DeductionModalTitle').text('Add Deduction');
    $('#DeductionModalSubmit').html('<i class="fas fa-save me-1"></i> Save Deduction');
    $('#DeductionForm input[name="id"]').val('');
    $('#obligaInput').prop('checked', false);
  }

  $('#deductionModal').modal('show');
}

/* =========================
   MONTHLY CONTRIBUTION MODAL (NEW DESIGN)
========================== */
function contributionModal(contriId){
  $('#contribution_id').val(contriId);

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.create-load-deduction") }}',
    data: { deduction_id: contriId },
    successCallback: function(res) {

      let rows = '';

      if (res.data.deduction && res.data.deduction.length > 0) {

        res.data.deduction.forEach((item, index) => {
          const ee = parseFloat(item.see || 0);
          const er = parseFloat(item.ser || 0);
          const totalRaw = (ee + er).toFixed(2);

          rows += `
            <tr data-id="${item.id}">
              <td class="text-center">${index + 1}</td>

              <td style="min-width:160px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="sgrage1" value="${formatNumber(item.sgrage1 ?? '')}">
              </td>

              <td style="min-width:160px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="sgrage2" value="${formatNumber(item.sgrage2 ?? '')}">
              </td>

              <td style="min-width:150px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="sg" value="${formatNumber(item.sg ?? '')}">
              </td>

              <td style="min-width:140px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="see" value="${formatNumber(item.see ?? '')}">
              </td>

              <td style="min-width:140px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="ser" value="${formatNumber(item.ser ?? '')}">
              </td>

              <td style="min-width:160px">
                <input type="text" class="form-control form-control-sm contri-input" readonly
                       value="${formatNumber(totalRaw)}">
              </td>

              <td class="text-center">
                <button class="btn btn-sm btn-outline-danger btn-action-sm btn-delete-row"
                        type="button" title="Delete Row">
                  <i class="fas fa-trash"></i>
                </button>
              </td>
            </tr>
          `;
        });

      } else {
        rows = `
          <tr>
            <td colspan="8" class="text-center text-muted py-4">
              No contribution table yet. Click <strong>Add Row</strong> to create one.
            </td>
          </tr>
        `;
      }

      $('#contributionTableBody').html(rows);
      $('#contributionModal').modal('show');
    }
  });
}

/* =========================
   AUTO SAVE ON CHANGE (SEND RAW)
========================== */
$(document).off('change', '#contributionTableBody .contri-field')
.on('change', '#contributionTableBody .contri-field', function () {

  const $row = $(this).closest('tr');
  const id = $row.data('id');

  const payload = {
    id: id,
    sgrage1: unformatNumber($row.find('[data-field="sgrage1"]').val()),
    sgrage2: unformatNumber($row.find('[data-field="sgrage2"]').val()),
    sg:      unformatNumber($row.find('[data-field="sg"]').val()),
    ser:     unformatNumber($row.find('[data-field="ser"]').val()),
    see:     unformatNumber($row.find('[data-field="see"]').val()),
  };

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.deduction.update-deduction-table") }}',
    data: payload,
    successCallback: function() {
      contributionModal($('#contribution_id').val());
    }
  });
});

/* =========================
   DELETE ROW (TRASH)
========================== */
$(document).off('click', '#contributionTableBody .btn-delete-row')
.on('click', '#contributionTableBody .btn-delete-row', function () {

  const $row = $(this).closest('tr');
  const id = $row.data('id');

  Swal.fire({
    title: 'Delete row?',
    text: 'This record will be permanently deleted.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#d33',
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then((result) => {
    if(!result.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: '{{ route("setup.deduction.delete-deduction-table") }}',
      data: { id: id },
      successCallback: function() {
        contributionModal($('#contribution_id').val());
      }
    });
  });
});

function createDeductionTable(){
  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.create-deduction-table") }}',
    data: { deduction_id : $('#contribution_id').val() },
    successCallback: function() {
      contributionModal($('#contribution_id').val());
    }
  });
}

/* =========================
   TAX MODAL
========================== */
function contributionTaxModal(id) {
  $('#contributionTaxModal').modal('show');
  $('#deduction_id_table').val(id);

  document.getElementById('contribution-table').innerHTML = '';
  document.querySelector('#salary-bracket-table tbody').innerHTML = '';
  document.querySelector('#salary-bracket-table thead tr').innerHTML = '';

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.post-load-deduction-array") }}',
    data: { deduction_id: id },
    successCallback: function (response) {
      window.taxNoTable(response);
    }
  });

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.post-load-deduction-array-bracket") }}',
    data: { deduction_id: id },
    successCallback: function (response) {
      window.renderSalaryTable(response);
    }
  });
}

window.CreateBracket = function() {
  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.create-bracket") }}',
    data: { deduction: $('#deduction_id_table').val() },
    successCallback: function() {
      contributionTaxModal($('#deduction_id_table').val());
    }
  });
};

window.createExemptionStatus = function(){
  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.post-create-exemption-status") }}',
    data: { deduction: $('#deduction_id_table').val() },
    successCallback: function() {
      contributionTaxModal($('#deduction_id_table').val());
    }
  });
};

window.taxNoTable = function(data) {
  const headers = data.headers || [];
  const exemptionValues = data.exemptionValues || [];
  const statusValues = data.statusValues || [];

  const table = document.getElementById('contribution-table');
  table.innerHTML = '';

  const thead = document.createElement('thead');
  thead.classList.add('table-light');
  const headerRow = document.createElement('tr');

  const leftEmpty = document.createElement('th');
  leftEmpty.style.width = "200px";
  headerRow.appendChild(leftEmpty);

  headers.forEach(h => {
    const th = document.createElement('th');
    th.textContent = h;
    headerRow.appendChild(th);
  });

  thead.appendChild(headerRow);
  table.appendChild(thead);

  const tbody = document.createElement('tbody');

  const exRow = document.createElement('tr');
  const leftCell = document.createElement('th');
  leftCell.setAttribute('rowspan','2');
  leftCell.className = 'text-start align-middle bg-light-subtle';
  leftCell.innerHTML = `
    <div><strong>Exemption</strong></div>
    <div><strong>Status</strong></div>
  `;
  exRow.appendChild(leftCell);

  exemptionValues.forEach((v,i) => {
    const td = document.createElement('td');
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'form-control form-control-sm text-end';
    input.value = formatNumber(v ?? '');
    input.dataset.field = 'rexem';
    input.dataset.noh = headers[i];
    td.appendChild(input);
    exRow.appendChild(td);
  });
  tbody.appendChild(exRow);

  const stRow = document.createElement('tr');
  statusValues.forEach((v,i) => {
    const td = document.createElement('td');
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'form-control form-control-sm text-end';
    input.value = formatNumber(v ?? '');
    input.dataset.field = 'rstaus';
    input.dataset.noh = headers[i];
    td.appendChild(input);
    stRow.appendChild(td);
  });
  tbody.appendChild(stRow);

  table.appendChild(tbody);

  // autosave raw
  table.querySelectorAll('input').forEach(input => {
    input.addEventListener('change', function() {
      const deduction = $('#deduction_id_table').val();
      const field = this.dataset.field;
      const noh = this.dataset.noh;
      const value = unformatNumber(this.value);

      ajaxRequest({
        method: 'PUT',
        url: '{{ route("setup.compensation.update-exemption-status") }}',
        data: { deduction, noh, [field]: value },
        successCallback: function() {}
      });
    });
  });
};

window.renderSalaryTable = function(data) {
  const theadRow = document.querySelector('#salary-bracket-table thead tr');
  const tbody = document.querySelector('#salary-bracket-table tbody');
  tbody.innerHTML = '';
  theadRow.innerHTML = '';

  if (!data || data.length === 0) {
    theadRow.innerHTML = `<th>Bracket Name</th><th>Salary</th>`;
    tbody.innerHTML = `<tr><td colspan="2" class="text-center text-muted">No data found</td></tr>`;
    return;
  }

  const columnCount = Math.max(...data.map(r => r.salaries.length || 0));

  theadRow.innerHTML = `
    <th style="width:260px;">Bracket Name</th>
    <th colspan="${columnCount}">Salary</th>
  `;

  data.forEach(row => {
    const tr = document.createElement('tr');

    const nameTd = document.createElement('td');
    const nameInput = document.createElement('input');
    nameInput.type = 'text';
    nameInput.className = 'form-control form-control-sm';
    nameInput.value = row.bracket_name || '';
    nameInput.dataset.id = row.id;

    nameInput.addEventListener('change', function() {
      ajaxRequest({
        method: 'POST',
        url: '{{ route("setup.compensation.update-bracket") }}',
        data: { id: this.dataset.id, taxtitle: this.value },
        successCallback: function() {
          contributionTaxModal($('#deduction_id_table').val());
        }
      });
    });

    nameTd.appendChild(nameInput);
    tr.appendChild(nameTd);

    row.salaries.forEach(s => {
      const td = document.createElement('td');
      const input = document.createElement('input');
      input.type = 'text';
      input.className = 'form-control form-control-sm text-end';
      input.value = formatNumber(parseFloat(s.amount || 0).toFixed(2));

      input.addEventListener('change', function() {
        ajaxRequest({
          method: 'POST',
          url: '{{ route("setup.compensation.update-salary") }}',
          data: {
            taxtablename: row.id,
            taxno: s.taxno,
            sgamt: unformatNumber(this.value)
          },
          successCallback: function() {}
        });
      });

      td.appendChild(input);
      tr.appendChild(td);
    });

    tbody.appendChild(tr);
  });
};

/* =========================
   DELETE MAIN DEDUCTION
========================== */
function deleteDeduction(id, code = '', name = '') {
  Swal.fire({
    icon: 'warning',
    title: 'Delete Permanently',
    html: `
      <div class="text-start">
        <div><strong>${code}</strong> ${name}</div>
        <div class="mt-2 text-muted">Are you sure you want to delete this record?</div>
      </div>
    `,
    showCancelButton: true,
    confirmButtonText: 'Yes',
    cancelButtonText: 'No',
    reverseButtons: true
  }).then((result) => {
    if (!result.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: '{{ route("setup.deduction.delete-deduction") }}',
      data: { id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            text: res.message || 'Deleted successfully.',
            timer: 2000,
            showConfirmButton: false
          });
          loadDeductions();
        } else {
          Swal.fire({ icon: 'error', title: 'Oops...', text: res.message || 'Delete failed' });
        }
      },
      errorCallback: function (err) {
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        Swal.fire({ icon: 'error', title: 'Server Error', text: msg });
        console.error(err);
      }
    });
  });
}
window.deleteDeduction = deleteDeduction;
</script>

@endsection
