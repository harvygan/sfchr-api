@extends('layouts.app')

@section('title', 'Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #deduction .card-header .btn{
    height: 38px; padding: 0 14px; white-space: nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #deductionSearch{ height: 38px; }

  #DeductionsTable{ width: 100% !important; margin: 0 !important; }
  #DeductionsTable th, #DeductionsTable td{ white-space: nowrap; vertical-align: middle; }

  #deductionModal .modal-dialog { max-width: 600px; }
  #deductionModal .modal-content{ border-radius: 12px; }

  #contributionModal .modal-dialog { max-width: 1100px; }
  #contributionModal .modal-content{ border-radius: 12px; }
  #contributionModal .modal-body{ max-height: 70vh; overflow: auto; }

  #contributionSSSModal .modal-dialog { max-width: 1200px; }
  #contributionSSSModal .modal-content{ border-radius: 12px; }
  #contributionSSSModal .modal-body{ max-height: 70vh; overflow: auto; }

  .contri-input{
    height: 34px; font-size: 13px; padding: 4px 10px;
    text-align: right; font-variant-numeric: tabular-nums;
  }
  .contri-input::placeholder{ text-align:right; }

  #contributionTaxModal input.form-control{
    text-align: right; font-variant-numeric: tabular-nums;
  }

  .btn-action-sm{
    width: 34px; height: 34px; padding: 0;
    display:inline-flex; align-items:center; justify-content:center;
  }

  .tax-input{
    height: 34px;
    font-size: 13px;
    padding: 4px 10px;
    text-align: right;
    font-variant-numeric: tabular-nums;
  }

  .sss-input{
    height: 34px;
    font-size: 13px;
    padding: 4px 10px;
    text-align: right;
    font-variant-numeric: tabular-nums;
  }
  .sss-input::placeholder{
    text-align: right;
  }
</style>
@endpush

@section('content')

@can('view deduction')
<div id="deduction" class="page-section">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0 fw-semibold">Obligatory Deductions</h5>
        <small class="text-muted">Manage employee deductions and contributions</small>
      </div>

      <div class="d-flex align-items-center">
        <input type="text" id="deductionSearch" class="form-control form-control-sm me-2 table-search"
               placeholder="Search deductions..." style="width: 250px;">

        @can('create deduction')
        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openDeductionModal()">
          <i class="fas fa-plus me-1"></i> New Deduction
        </button>
        @endcan
      </div>
    </div>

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
          <tbody></tbody>
        </table>
      </div>
    </div>

  </div>
</div>
@else
  <div class="alert alert-danger mb-0">
    You don’t have permission to view this page.
  </div>
@endcan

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
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>

        @canany(['create deduction','update deduction'])
        <button type="submit" class="btn btn-primary px-4" id="DeductionModalSubmit">
          <i class="fas fa-save me-1"></i> Save Deduction
        </button>
        @else
        <button type="button" class="btn btn-primary px-4" disabled title="No permission">
          <i class="fas fa-lock me-1"></i> Save Deduction
        </button>
        @endcanany
      </div>

    </form>
  </div>
</div>

<!-- =========================
     CONTRIBUTION MODAL (1/2)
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
          @can('create deduction table')
          <button class="btn btn-success btn-sm" type="button" onclick="createDeductionTable()">
            <i class="fas fa-plus me-1"></i> Add Row
          </button>
          @endcan

          @can('view deduction')
          <button class="btn btn-outline-success btn-sm" type="button"
                  onclick="contributionModal($('#contribution_id').val())">
            <i class="fas fa-rotate me-1"></i> Refresh
          </button>
          @endcan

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
     SSS MODAL
========================== -->
<div class="modal fade" id="contributionSSSModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <input type="hidden" id="sss_contribution_id" value="">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold mb-0">SSS Contribution Table</h5>
          <small class="text-muted">Update values; total is computed on screen only</small>
        </div>

        <div class="d-flex align-items-center gap-2">
          @can('create sss table')
          <button class="btn btn-success btn-sm" type="button" onclick="createSSSDeductionTable()">
            <i class="fas fa-plus me-1"></i> Add Row
          </button>
          @endcan

          @can('view sss table')
          <button class="btn btn-outline-success btn-sm" type="button"
                  onclick="contributionSSSModal($('#sss_contribution_id').val())">
            <i class="fas fa-rotate me-1"></i> Refresh
          </button>
          @endcan

          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body pt-3">
        <div class="table-responsive">
          <table class="table table-bordered align-middle mb-0" id="sssTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px">No.</th>
                <th style="min-width:160px">Compensation From</th>
                <th style="min-width:160px">Compensation To</th>
                <th style="min-width:150px">Monthly Salary Credit</th>
                <th style="min-width:140px">ER</th>
                <th style="min-width:140px">EE</th>
                <th style="min-width:160px">Total</th>
                <th style="width:90px" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody id="sssContributionTableBody"></tbody>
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
     CONTRIBUTION (TAX) MODAL (4)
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
          @can('add exemption')
          <button class="btn btn-success btn-sm" type="button" onclick="window.createExemptionStatus()">
            <i class="fas fa-plus me-1"></i> Exemption/Status
          </button>
          @endcan

          @can('create bracket')
          <button class="btn btn-success btn-sm" type="button" onclick="window.CreateBracket()">
            <i class="fas fa-plus me-1"></i> Add Bracket
          </button>
          @endcan

          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
      </div>

      <div class="modal-body pt-3">
        <div class="table-responsive mb-3">
          <table class="table table-bordered align-middle" id="contribution-table"></table>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered align-middle" id="salary-bracket-table">
            <thead class="table-light text-uppercase small"><tr></tr></thead>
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
const PERMS = {
  viewDeduction: @json(auth()->user()?->can('view deduction')),
  createDeduction: @json(auth()->user()?->can('create deduction')),
  updateDeduction: @json(auth()->user()?->can('update deduction')),
  deleteDeduction: @json(auth()->user()?->can('delete deduction')),
  updateContributionDeduction: @json(auth()->user()?->can('update contribution deduction')),

  createDeductionTable: @json(auth()->user()?->can('create deduction table')),
  updateDeductionTable: @json(auth()->user()?->can('update deduction table')),
  deleteDeductionTable: @json(auth()->user()?->can('delete deduction table')),

  viewDeductionArray: @json(auth()->user()?->can('view deduction array')),
  addExemption: @json(auth()->user()?->can('add exemption')),
  createBracket: @json(auth()->user()?->can('create bracket')),
  updateBracket: @json(auth()->user()?->can('update bracket')),
  updateSalary: @json(auth()->user()?->can('update salary')),

  viewSSSTable: @json(auth()->user()?->can('view sss table')),
  createSSSTable: @json(auth()->user()?->can('create sss table')),
  updateSSSTable: @json(auth()->user()?->can('update sss table')),
  deleteSSSTable: @json(auth()->user()?->can('delete sss table')),
};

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
  $(document).on('input', '.contri-field, .sss-field, .tax-input', function(){ liveFormatInput(this); });
  $(document).on('blur',  '.contri-field, .sss-field, .tax-input', function(){ this.value = formatNumber(this.value); });
}

let DeductionsTable;

window.taxNoTable = function(response){
  const headers = response.headers || [];
  const ex = response.exemptionValues || [];
  const st = response.statusValues || [];

  if(!headers.length){
    document.getElementById('contribution-table').innerHTML =
      `<div class="alert alert-info mb-0">No Exemption/Status rows yet.</div>`;
    return;
  }

  window.__taxHeaders = headers.map(h => parseInt(h,10)).filter(n=>!isNaN(n)).sort((a,b)=>a-b);

  const canEdit = PERMS.addExemption;
  const ths = headers.map(h => `<th class="text-center">NOH ${h}</th>`).join('');

  const exTds = headers.map((h,i)=>`
    <td>
      <input class="form-control form-control-sm tax-ex-input"
        data-noh="${h}" data-field="rexem"
        value="${formatNumber(ex[i] ?? 0)}"
        ${canEdit ? '' : 'disabled'}>
    </td>
  `).join('');

  const stTds = headers.map((h,i)=>`
    <td>
      <input class="form-control form-control-sm tax-st-input"
        data-noh="${h}" data-field="rstaus"
        value="${formatNumber(st[i] ?? 0)}"
        ${canEdit ? '' : 'disabled'}>
    </td>
  `).join('');

  const html = `
    <table class="table table-bordered align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th style="width:180px">Field</th>
          ${ths}
        </tr>
      </thead>
      <tbody>
        <tr>
          <th>Exemption</th>
          ${exTds}
        </tr>
        <tr>
          <th>Status</th>
          ${stTds}
        </tr>
      </tbody>
    </table>
  `;

  document.getElementById('contribution-table').innerHTML = html;
};

window.renderSalaryTable = function(grouped){
  const $theadRow = $('#salary-bracket-table thead tr');
  const $tbody = $('#salary-bracket-table tbody');

  if(!Array.isArray(grouped) || grouped.length === 0){
    $theadRow.html('<th class="text-center">No brackets yet.</th>');
    $tbody.html('');
    return;
  }

  let taxNos = Array.isArray(window.__taxHeaders) && window.__taxHeaders.length
    ? window.__taxHeaders
    : (() => {
        const set = new Set();
        grouped.forEach(b => (b.salaries || []).forEach(s => set.add(parseInt(s.taxno,10))));
        return Array.from(set).filter(n=>!isNaN(n)).sort((a,b)=>a-b);
      })();

  if(!taxNos.length){
    $theadRow.html('<th class="text-center">Please add Exemption/Status first.</th>');
    $tbody.html('');
    return;
  }

  const canEditBracket = PERMS.updateBracket;
  const canEditSalary = PERMS.updateSalary;

  $theadRow.html(`
    <th style="width:260px">Bracket</th>
    ${taxNos.map(n => `<th class="text-center">NOH ${n}</th>`).join('')}
  `);

  const rowsHtml = grouped.map(b => {
    const map = new Map((b.salaries || []).map(x => [parseInt(x.taxno,10), x.amount]));
    const titleInput = `
      <input class="form-control form-control-sm bracket-title-input"
        data-id="${b.id}"
        value="${(b.bracket_name ?? '').toString().replace(/"/g,'&quot;')}"
        ${canEditBracket ? '' : 'disabled'}>
    `;

    const cells = taxNos.map(n => `
      <td>
        <input class="form-control form-control-sm tax-input salary-input"
          data-taxtablename="${b.id}"
          data-taxno="${n}"
          value="${formatNumber(map.get(n) ?? 0)}"
          ${canEditSalary ? '' : 'disabled'}>
      </td>
    `).join('');

    return `<tr><td>${titleInput}</td>${cells}</tr>`;
  }).join('');

  $tbody.html(rowsHtml);
};

window.createExemptionStatus = function () {
  if (!PERMS.addExemption) {
    Swal.fire('Denied', 'You do not have permission to add exemption/status.', 'warning');
    return;
  }

  const deductionId = $('#deduction_id_table').val();

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.post-create-exemption-status") }}',
    data: { deduction: deductionId },
    successCallback: function (res) {
      if (res.success) {
        contributionTaxModal(deductionId);
      } else {
        Swal.fire('Error', res.message || 'Failed to add exemption/status.', 'error');
      }
    },
    errorCallback: function (err) {
      const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Request failed.';
      Swal.fire('Error', msg, 'error');
      console.error(err);
    }
  });
};

window.CreateBracket = function () {
  if (!PERMS.createBracket) {
    Swal.fire('Denied', 'You do not have permission to create bracket.', 'warning');
    return;
  }

  const deductionId = $('#deduction_id_table').val();

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.create-bracket") }}',
    data: { deduction: deductionId },
    successCallback: function (res) {
      if (res.success) {
        contributionTaxModal(deductionId);
      } else {
        Swal.fire('Error', res.message || 'Failed to create bracket.', 'error');
      }
    },
    errorCallback: function (err) {
      const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Request failed.';
      Swal.fire('Error', msg, 'error');
      console.error(err);
    }
  });
};

$(document).off('change', '#contribution-table .tax-ex-input, #contribution-table .tax-st-input')
.on('change', '#contribution-table .tax-ex-input, #contribution-table .tax-st-input', function(){
  if(!PERMS.addExemption){
    Swal.fire('Denied', 'You do not have permission to update exemption/status.', 'warning');
    return;
  }

  const deductionId = $('#deduction_id_table').val();
  const noh = $(this).data('noh');
  const field = $(this).data('field');
  const value = unformatNumber($(this).val());

  const payload = { deduction: deductionId, noh: noh };
  payload[field] = value;

  ajaxRequest({
    method: 'PUT',
    url: '{{ route("setup.compensation.update-exemption-status") }}',
    data: payload
  });
});

$(document).off('change', '#salary-bracket-table .bracket-title-input')
.on('change', '#salary-bracket-table .bracket-title-input', function(){
  if(!PERMS.updateBracket){
    Swal.fire('Denied', 'You do not have permission to update bracket.', 'warning');
    return;
  }

  const id = $(this).data('id');
  const taxtitle = $(this).val();

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.update-bracket") }}',
    data: { id, taxtitle }
  });
});

$(document).off('change', '#salary-bracket-table .salary-input')
.on('change', '#salary-bracket-table .salary-input', function(){
  if(!PERMS.updateSalary){
    Swal.fire('Denied', 'You do not have permission to update salary.', 'warning');
    return;
  }

  const taxtablename = $(this).data('taxtablename');
  const taxno = $(this).data('taxno');
  const sgamt = unformatNumber($(this).val());

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.update-salary") }}',
    data: { taxtablename, taxno, sgamt }
  });
});

$(document).ready(function () {
  bindLiveNumberFormatting();

  DeductionsTable = $('#DeductionsTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom: "<'dt-top row mb-2'l>" + "<'dt-scroll'rt>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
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

    const isUpdate = !!$('#DeductionForm input[name="id"]').val();
    if(isUpdate && !PERMS.updateDeduction){
      Swal.fire('Denied', 'You do not have permission to update deduction.', 'warning');
      return;
    }
    if(!isUpdate && !PERMS.createDeduction){
      Swal.fire('Denied', 'You do not have permission to create deduction.', 'warning');
      return;
    }

    const formArray = $(this).serializeArray();
    const formData = {};
    $.each(formArray, function(_, field) {
      formData[field.name] = field.value;
    });

    formData.obliga = $('#obligaInput').is(':checked') ? 1 : 0;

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
          Swal.fire({ icon: 'error', title: 'Oops...', text: res.message || 'Failed to save deduction' });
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
    const dt = String(row.deductype || "");

    let contriBtn = '';
    if (showContriBtn && PERMS.viewDeduction) {
      if (dt === "1" || dt === "2") {
        contriBtn = `
          <button class="btn btn-sm btn-outline-warning me-1"
                  title="Contribution Table"
                  onclick="contributionModal('${row.id}')">
            <i class="fas fa-table"></i>
          </button>`;
      } else if (dt === "3") {
        contriBtn = `
          <button class="btn btn-sm btn-outline-warning me-1"
                  title="SSS Contribution Table"
                  onclick="contributionSSSModal('${row.id}')">
            <i class="fas fa-table"></i>
          </button>`;
      } else if (dt === "4") {
        contriBtn = PERMS.viewDeductionArray ? `
          <button class="btn btn-sm btn-outline-warning me-1"
                  title="Tax Table"
                  onclick="contributionTaxModal('${row.id}')">
            <i class="fas fa-table"></i>
          </button>` : '';
      }
    }

    const contriText = row.contritype == 1 ? 'Monthly' : (row.contritype == 2 ? 'Semi-Monthly' : '—');
    const canUpdateFlags = PERMS.updateContributionDeduction;

    return [
      `${row.id}`,
      `${row.code ?? ''}`,
      `${row.name ?? ''}`,
      `${contriText}`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="obliga"
          ${String(row.obliga) === "1" ? 'checked' : ''}
          ${canUpdateFlags ? '' : 'disabled'}>`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="taxable"
          ${String(row.taxable) === "1" ? 'checked' : ''}
          ${canUpdateFlags ? '' : 'disabled'}>`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="ssscon"
          ${String(row.ssscon) === "1" ? 'checked' : ''}
          ${canUpdateFlags ? '' : 'disabled'}>`,

      `
        ${PERMS.updateDeduction ? `
          <button class="btn btn-sm btn-outline-success me-1"
              title="Edit"
              onclick='openDeductionModal(${JSON.stringify(row)})'>
              <i class="fas fa-edit"></i>
          </button>
        ` : ''}

        ${contriBtn}

        ${PERMS.deleteDeduction ? `
          <button class="btn btn-sm btn-outline-danger"
              title="Delete"
              onclick="deleteDeduction(
                ${row.id},
                '${String(row.code ?? '').replace(/'/g, "\\'")}',
                '${String(row.name ?? '').replace(/'/g, "\\'")}'
              )">
              <i class="fas fa-trash"></i>
          </button>
        ` : ''}
      `
    ];
  });

  DeductionsTable.rows.add(dataToAdd).draw();

  $('#DeductionsTable')
    .off('change', '.deduction-checkbox')
    .on('change', '.deduction-checkbox', function () {

      if(!PERMS.updateContributionDeduction){
        const isChecked = $(this).is(':checked');
        $(this).prop('checked', !isChecked);
        Swal.fire('Denied', 'You do not have permission to update deduction flags.', 'warning');
        return;
      }

      const $cb = $(this);
      const id = $cb.data('id');
      const field = $cb.data('field');
      const value = $cb.is(':checked') ? 1 : 0;

      ajaxRequest({
        method: 'POST',
        url: '{{ route("setup.compensation.update-contribution-deduction") }}',
        data: { id, field, value },
        errorCallback: function(err){
          $cb.prop('checked', !value);
          Swal.fire('Error', 'Update failed.', 'error');
        }
      });
    });
}

function openDeductionModal(deduction = null) {
  $('#DeductionForm')[0].reset();

  if (deduction) {
    if(!PERMS.updateDeduction){
      Swal.fire('Denied', 'You do not have permission to update deduction.', 'warning');
      return;
    }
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
    if(!PERMS.createDeduction){
      Swal.fire('Denied', 'You do not have permission to create deduction.', 'warning');
      return;
    }
    $('#DeductionModalTitle').text('Add Deduction');
    $('#DeductionModalSubmit').html('<i class="fas fa-save me-1"></i> Save Deduction');
    $('#DeductionForm input[name="id"]').val('');
    $('#obligaInput').prop('checked', false);
  }

  $('#deductionModal').modal('show');
}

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
                       data-field="sgrage1" value="${formatNumber(item.sgrage1 ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:160px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="sgrage2" value="${formatNumber(item.sgrage2 ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:150px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="sg" value="${formatNumber(item.sg ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:140px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="see" value="${formatNumber(item.see ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:140px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="ser" value="${formatNumber(item.ser ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:160px">
                <input type="text" class="form-control form-control-sm contri-input" readonly
                       value="${formatNumber(totalRaw)}">
              </td>

              <td class="text-center">
                ${PERMS.deleteDeductionTable ? `
                  <button class="btn btn-sm btn-outline-danger btn-action-sm btn-delete-row"
                          type="button" title="Delete Row">
                    <i class="fas fa-trash"></i>
                  </button>
                ` : ''}
              </td>
            </tr>
          `;
        });
      } else {
        rows = `
          <tr>
            <td colspan="8" class="text-center text-muted py-4">
              No contribution table yet.
              ${PERMS.createDeductionTable ? `Click <strong>Add Row</strong> to create one.` : ''}
            </td>
          </tr>
        `;
      }

      $('#contributionTableBody').html(rows);
      $('#contributionModal').modal('show');
    }
  });
}

function contributionSSSModal(contriId){
  if(!PERMS.viewSSSTable){
    Swal.fire('Denied', 'You do not have permission to view SSS table.', 'warning');
    return;
  }

  $('#sss_contribution_id').val(contriId);

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.deduction.load-sss-deduction-table") }}',
    data: { deduction_id: contriId },
    successCallback: function(res) {

      let rows = '';

      if (res.data.deduction && res.data.deduction.length > 0) {
        res.data.deduction.forEach((item, index) => {
          const er = parseFloat(item.ser || 0);
          const ee = parseFloat(item.see || 0);
          const totalRaw = (er + ee).toFixed(2);

          rows += `
            <tr data-id="${item.id}">
              <td class="text-center">${index + 1}</td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field"
                       data-field="sgrage1"
                       value="${formatNumber(item.sgrage1 ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field"
                       data-field="sgrage2"
                       value="${formatNumber(item.sgrage2 ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field"
                       data-field="sg"
                       value="${formatNumber(item.sg ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field sss-er"
                       data-field="ser"
                       value="${formatNumber(item.ser ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field sss-ee"
                       data-field="see"
                       value="${formatNumber(item.see ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-total"
                       value="${formatNumber(totalRaw)}"
                       readonly>
              </td>

              <td class="text-center">
                ${PERMS.deleteSSSTable ? `
                  <button class="btn btn-sm btn-outline-danger btn-action-sm btn-delete-sss-row"
                          type="button" title="Delete Row">
                    <i class="fas fa-trash"></i>
                  </button>
                ` : ''}
              </td>
            </tr>
          `;
        });
      } else {
        rows = `
          <tr>
            <td colspan="8" class="text-center text-muted py-4">
              No SSS table yet.
              ${PERMS.createSSSTable ? `Click <strong>Add Row</strong> to create one.` : ''}
            </td>
          </tr>
        `;
      }

      $('#sssContributionTableBody').html(rows);
      $('#contributionSSSModal').modal('show');
    }
  });
}

function createSSSDeductionTable(){
  if(!PERMS.createSSSTable){
    Swal.fire('Denied', 'You do not have permission to create SSS table rows.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.deduction.create-sss-deduction-table") }}',
    data: { deduction_id : $('#sss_contribution_id').val() },
    successCallback: function() {
      contributionSSSModal($('#sss_contribution_id').val());
    }
  });
}

$(document).off('change', '#sssContributionTableBody .sss-field')
.on('change', '#sssContributionTableBody .sss-field', function(){
  if(!PERMS.updateSSSTable){
    Swal.fire('Denied', 'You do not have permission to update SSS table.', 'warning');
    return;
  }

  const $row = $(this).closest('tr');
  const id = $row.data('id');

  const payload = {
    id: id,
    sgrage1: unformatNumber($row.find('[data-field="sgrage1"]').val()),
    sgrage2: unformatNumber($row.find('[data-field="sgrage2"]').val()),
    sg:      unformatNumber($row.find('[data-field="sg"]').val()),
    ser:     unformatNumber($row.find('[data-field="ser"]').val()),
    see:     unformatNumber($row.find('[data-field="see"]').val())
  };

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.deduction.update-sss-deduction-table") }}',
    data: payload,
    successCallback: function(res){
      if(res.success){
        const er = parseFloat(unformatNumber($row.find('[data-field="ser"]').val()) || 0);
        const ee = parseFloat(unformatNumber($row.find('[data-field="see"]').val()) || 0);
        const total = er + ee;
        $row.find('.sss-total').val(formatNumber(total.toFixed(2)));
      } else {
        Swal.fire('Error', res.message || 'Failed to update SSS row.', 'error');
      }
    },
    errorCallback: function(err){
      const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Failed to update SSS row.';
      Swal.fire('Error', msg, 'error');
      console.error(err);
    }
  });
});

$(document).off('click', '#sssContributionTableBody .btn-delete-sss-row')
.on('click', '#sssContributionTableBody .btn-delete-sss-row', function(){
  if(!PERMS.deleteSSSTable){
    Swal.fire('Denied', 'You do not have permission to delete SSS table rows.', 'warning');
    return;
  }

  const $row = $(this).closest('tr');
  const id = $row.data('id');

  Swal.fire({
    title: 'Delete row?',
    text: 'This SSS row will be permanently deleted.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#d33',
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then((result) => {
    if(!result.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: '{{ route("setup.deduction.delete-sss-deduction-table") }}',
      data: { id: id },
      successCallback: function(res){
        if(res.success){
          contributionSSSModal($('#sss_contribution_id').val());
        } else {
          Swal.fire('Error', res.message || 'Failed to delete row.', 'error');
        }
      },
      errorCallback: function(err){
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Failed to delete row.';
        Swal.fire('Error', msg, 'error');
        console.error(err);
      }
    });
  });
});

$(document).off('input', '#sssContributionTableBody .sss-er, #sssContributionTableBody .sss-ee')
.on('input', '#sssContributionTableBody .sss-er, #sssContributionTableBody .sss-ee', function(){
  const $row = $(this).closest('tr');
  const er = parseFloat(unformatNumber($row.find('.sss-er').val()) || 0);
  const ee = parseFloat(unformatNumber($row.find('.sss-ee').val()) || 0);
  const total = er + ee;
  $row.find('.sss-total').val(formatNumber(total.toFixed(2)));
});

$(document).off('change', '#contributionTableBody .contri-field')
.on('change', '#contributionTableBody .contri-field', function () {

  if(!PERMS.updateDeductionTable){
    Swal.fire('Denied', 'You do not have permission to update deduction table.', 'warning');
    return;
  }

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

$(document).off('click', '#contributionTableBody .btn-delete-row')
.on('click', '#contributionTableBody .btn-delete-row', function () {

  if(!PERMS.deleteDeductionTable){
    Swal.fire('Denied', 'You do not have permission to delete deduction table rows.', 'warning');
    return;
  }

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
  if(!PERMS.createDeductionTable){
    Swal.fire('Denied', 'You do not have permission to create deduction table rows.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: '{{ route("setup.compensation.create-deduction-table") }}',
    data: { deduction_id : $('#contribution_id').val() },
    successCallback: function() {
      contributionModal($('#contribution_id').val());
    }
  });
}

function contributionTaxModal(id) {

  if(!PERMS.viewDeductionArray){
    Swal.fire('Denied', 'You do not have permission to view deduction array (tax tables).', 'warning');
    return;
  }

  $('#contributionTaxModal').modal('show');
  $('#deduction_id_table').val(id);

  window.__taxHeaders = [];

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

function deleteDeduction(id, code = '', name = '') {
  if(!PERMS.deleteDeduction){
    Swal.fire('Denied', 'You do not have permission to delete deduction.', 'warning');
    return;
  }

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