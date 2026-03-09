@extends('layouts.app')

@section('title', 'Salary Grade')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Header sizing like Position */
  #salarygrade .card-header .btn{
    height: 38px; padding: 0 14px; white-space: nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #sgSearch{ height:38px; }

  /* Scroll table area */
  #salarygrade .table-scroll{
    height: 550px;
    overflow-y: auto;
    overflow-x: auto;
    width: 100%;
    border-radius: 12px;
  }

  #sgTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #sgTable th, #sgTable td{ white-space: nowrap; vertical-align: middle; }

  .action-btn{
    height:34px; padding:0 10px;
    display:inline-flex; align-items:center; gap:6px;
  }

  /* money inputs (comma live) */
  .money-input{
    text-align: right;
    font-variant-numeric: tabular-nums;
  }

  input[readonly]{
    background-color: #f8f9fa !important;
  }
</style>
@endpush

@section('content')
<div id="salarygrade">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Salary Grade</h5>
        <small class="text-muted">Manage salary grades and benefits mapping</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="sgSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:260px;">

        @can('create salarygrade')
        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openSGModal()">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="sgTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Code</th>
              <th class="text-end">Monthly Salary</th>
              <th class="text-end">Semi-Monthly Salary</th>
              <th class="text-end">Per Day</th>
              <th class="text-end">Per Hour</th>
              <th class="text-end">Per Minute</th>
              <th width="240" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>

  </div>
</div>

{{-- ADD/EDIT MODAL --}}
<div class="modal fade" id="sgModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
    <form id="sgForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="sg_id">

      <!-- Header -->
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-money-bill-wave me-2 text-warning"></i>
            <span id="sgModalTitle">Add Salary Grade</span>
          </h5>
          <small class="text-muted">Enter salary grade details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <!-- Body -->
      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-12">
            <label class="form-label">Salary Grade Code</label>
            <input type="text"
                   class="form-control"
                   name="code"
                   id="sg_code"
                   placeholder="e.g. SG-01"
                   required>
            <div class="invalid-feedback">Salary grade code is required</div>
          </div>

          <div class="col-12">
            <label class="form-label">Monthly Salary</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="sgamount"
                   id="sgamount"
                   placeholder="0.00">
          </div>

          <div class="col-12">
            <label class="form-label">Semi-Monthly Salary</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="sghalf"
                   id="sghalf"
                   placeholder="0.00"
                   readonly>
          </div>

          <div class="col-12">
            <label class="form-label">Per Day</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="dayamt"
                   id="dayamt"
                   placeholder="0.00"
                   readonly>
          </div>

          <div class="col-12">
            <label class="form-label">Per Hour</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="hramt"
                   id="hramt"
                   placeholder="0.00"
                   readonly>
          </div>

          <div class="col-12">
            <label class="form-label">Per Minute</label>
            <input type="text" inputmode="decimal"
                   class="form-control money-input"
                   name="mnamt"
                   id="mnamt"
                   placeholder="0.00"
                   readonly>
          </div>

        </div>
      </div>

      <!-- Footer -->
      <div class="modal-footer border-0 pt-0">
        <button type="button"
                class="btn btn-outline-secondary"
                data-bs-dismiss="modal">
          Cancel
        </button>

      @canany(['create salarygrade', 'update salarygrade'])
      <button type="submit"
              class="btn btn-primary px-4"
              id="sgModalSubmit">
        <i class="fas fa-save me-1"></i> Save Salary Grade
      </button>
      @endcanany
      </div>

    </form>
  </div>
</div>

{{-- BENEFITS MODAL --}}
<div class="modal fade" id="sgBenefitsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="sgBenefitsForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" id="sg_benefits_id">

      <!-- Header -->
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-gift me-2 text-warning"></i>
            <span id="sgBenefitsTitle">Salary Grade Benefits</span>
          </h5>
          <small class="text-muted">Manage benefit amounts for this salary grade</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <!-- Body -->
      <div class="modal-body pt-4">
        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th width="60">No.</th>
                <th>Benefit</th>
                <th width="180">Amount</th>
              </tr>
            </thead>
            <tbody id="sgBenefitsBody">
              {{-- Populated dynamically --}}
            </tbody>
          </table>
        </div>
      </div>

      <!-- Footer -->
      <div class="modal-footer border-0 pt-0">
        <button type="button"
                class="btn btn-outline-secondary"
                data-bs-dismiss="modal">
          Cancel
        </button>

        @can('update salarygradebenefits')
        <button type="submit"
                class="btn btn-primary px-4"
                id="sgBenefitsSubmit">
          <i class="fas fa-save me-1"></i> Save Benefits
        </button>
        @endcan
      </div>

    </form>
  </div>
</div>

<script>
/* =========================
   LIVE COMMA FORMAT (MONEY)
========================== */
function unformatNumber(val){
  if(val === null || val === undefined) return '';
  return String(val).replace(/,/g,'').trim();
}

function formatNumber(val){
  val = unformatNumber(val);
  if(val === '') return '';
  if(isNaN(val)) return '';

  const parts = val.split('.');
  const intRaw = (parts[0] || '').replace(/[^\d]/g,'');
  if(intRaw === '') return '';

  let dec = parts[1] !== undefined ? String(parts[1]).replace(/[^\d]/g,'') : '';
  if(dec.length > 2) dec = dec.slice(0,2);

  const withComma = Number(intRaw).toLocaleString('en-US');
  return dec.length ? `${withComma}.${dec}` : withComma;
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

function bindLiveMoney(){
  $(document).on('input', '.money-input', function(){
    liveFormatInput(this);
  });

  $(document).on('blur', '.money-input', function(){
    this.value = formatNumber(this.value);
  });
}

/* =========================
   AUTO COMPUTE SALARY
   Semi-Monthly = Monthly / 2
   Per Day      = Monthly / 22
   Per Hour     = Per Day / 8
   Per Minute   = Per Hour / 60
========================== */
function toMoney(num){
  num = Number(num || 0);
  return formatNumber(num.toFixed(2));
}

function computeSalaryBreakdown(){
  const monthly = parseFloat(unformatNumber($('#sgamount').val())) || 0;

  const semiMonthly = monthly / 2;
  const perDay = monthly / 22; // change to 26 if needed
  const perHour = perDay / 8;
  const perMinute = perHour / 60;

  $('#sghalf').val(toMoney(semiMonthly));
  $('#dayamt').val(toMoney(perDay));
  $('#hramt').val(toMoney(perHour));
  $('#mnamt').val(toMoney(perMinute));
}

function bindSalaryAutoCompute(){
  $(document).on('input', '#sgamount', function(){
    computeSalaryBreakdown();
  });

  $(document).on('blur', '#sgamount', function(){
    computeSalaryBreakdown();
  });
}

let sgTable;

$(document).ready(function () {

  bindLiveMoney();
  bindSalaryAutoCompute();

  sgTable = $('#sgTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    pageLength: 10,
    columnDefs: [
      { targets: [7], orderable: false, searchable: false, className: 'text-end' },
      { targets: [2,3,4,5,6], className:'text-end' }
    ]
  });

  loadSG();

  $('#sgSearch').on('keyup', function () {
    sgTable.search(this.value).draw();
  });

  $('#sgForm').on('submit', function(e){
    e.preventDefault();
    saveSG(false);
  });

  $('#sgBenefitsForm').on('submit', function(e){
    e.preventDefault();
    saveBenefits();
  });

});

function loadSG(){
  ajaxRequest({
    method:'GET',
    url:'{{ route("setup.compensation.load-salarygrade") }}',
    data:null,
    successCallback:function(res){
      const rows = res.data?.salarygrade || [];
      renderSG(rows);
    }
  });
}

function renderSG(rows){
  sgTable.clear().draw();

  const data = rows.map(r => {
    return [
      r.id,
      r.code ?? '',
      fmt(r.sgamount),
      fmt(r.sghalf),
      fmt(r.dayamt),
      fmt(r.hramt),
      fmt(r.mnamt),
      `
      @can('update salarygrade')
        <div class="d-flex justify-content-end gap-1">
          <button class="btn btn-sm btn-outline-success action-btn"
                  title="Edit"
                  data-bs-toggle="tooltip"
                  data-bs-title="Edit"
                  onclick='openSGModal(${JSON.stringify(r)})'>
            <i class="fas fa-edit"></i>
          </button>
      @endcan

      @can('update salarygradebenefits')
          <button class="btn btn-sm btn-outline-warning action-btn"
                  title="Benefits"
                  data-bs-toggle="tooltip"
                  data-bs-title="Benefits"
                  onclick="openBenefits(${r.id})">
            <i class="fas fa-gift"></i>
          </button>
      @endcan

      @can('delete salarygrade')
          <button class="btn btn-sm btn-outline-danger action-btn"
                  title="Delete"
                  data-bs-toggle="tooltip"
                  data-bs-title="Delete"
                  onclick="deleteSG(${r.id}, '${String(r.code).replace(/'/g, "\\'")}')">
            <i class="fa fa-trash"></i>
          </button>
        </div>
      @endcan
      `
    ];
  });

  sgTable.rows.add(data).draw();

  try {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.forEach(function (el) {
      new bootstrap.Tooltip(el);
    });
  } catch(e) {}
}

function fmt(v){
  v = v ?? 0;
  return Number(v).toLocaleString(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

function openSGModal(row=null){
  $('#sgForm')[0].reset();
  $('#sg_id').val('');

  if(row){
    $('#sgModalTitle').text('Edit');
    $('#sg_id').val(row.id);
    $('#sg_code').val(row.code);

    $('#sgamount').val(formatNumber(Number(row.sgamount ?? 0).toFixed(2)));
    $('#sghalf').val(formatNumber(Number(row.sghalf ?? 0).toFixed(2)));
    $('#dayamt').val(formatNumber(Number(row.dayamt ?? 0).toFixed(2)));
    $('#hramt').val(formatNumber(Number(row.hramt ?? 0).toFixed(2)));
    $('#mnamt').val(formatNumber(Number(row.mnamt ?? 0).toFixed(2)));
  }else{
    $('#sgModalTitle').text('Add New');
    $('#sgamount').val('');
    $('#sghalf').val('');
    $('#dayamt').val('');
    $('#hramt').val('');
    $('#mnamt').val('');
  }

  $('#sgModal').modal('show');
}

function saveSG(openNew){
  const isUpdate = $('#sg_id').val() !== '';

  const payload = {
    _token: '{{ csrf_token() }}',
    id: $('#sg_id').val(),
    code: $('#sg_code').val(),
    sgamount: unformatNumber($('#sgamount').val()) || 0,
    sghalf: unformatNumber($('#sghalf').val()) || 0,
    dayamt: unformatNumber($('#dayamt').val()) || 0,
    hramt: unformatNumber($('#hramt').val()) || 0,
    mnamt: unformatNumber($('#mnamt').val()) || 0,
  };

  ajaxRequest({
    method: isUpdate ? 'PUT' : 'POST',
    url: isUpdate
      ? '{{ route("setup.compensation.update-salarygrade") }}'
      : '{{ route("setup.compensation.create-salarygrade") }}',
    data: payload,
    successCallback:function(res){
      if(!res.success){
        Swal.fire('Error', res.message || 'Failed', 'error');
        return;
      }

      Swal.fire({
        icon:'success',
        title:res.message || 'Saved',
        timer:1200,
        showConfirmButton:false
      });

      loadSG();

      if(openNew){
        $('#sgForm')[0].reset();
        $('#sg_id').val('');
        $('#sg_code').focus();
      }else{
        $('#sgModal').modal('hide');
      }
    },
    errorCallback:function(xhr){
      if(xhr.status === 409){
        Swal.fire('Duplicate', xhr.responseJSON?.message || 'Duplicate code', 'warning');
        return;
      }

      if(xhr.status === 422){
        const errs = xhr.responseJSON?.errors;
        const k = errs ? Object.keys(errs)[0] : null;
        Swal.fire('Validation', k ? errs[k][0] : 'Invalid', 'warning');
        return;
      }

      Swal.fire('Server Error', 'Something went wrong.', 'error');
    }
  });
}

function deleteSG(id, code){
  Swal.fire({
    icon:'warning',
    title:'Delete?',
    html:`<b>${code}</b>`,
    showCancelButton:true,
    confirmButtonText:'Delete',
    cancelButtonText:'Cancel',
    reverseButtons:true
  }).then(r=>{
    if(!r.isConfirmed) return;

    ajaxRequest({
      method:'POST',
      url:'{{ route("setup.compensation.delete-salarygrade") }}',
      data:{ _token:'{{ csrf_token() }}', id:id },
      successCallback:function(res){
        if(res.success){
          Swal.fire({
            icon:'success',
            title:'Deleted',
            timer:1200,
            showConfirmButton:false
          });
          loadSG();
        }else{
          Swal.fire('Error', res.message || 'Delete failed', 'error');
        }
      },
      errorCallback:function(){
        Swal.fire('Error','Delete failed','error');
      }
    });
  });
}

function openBenefits(id){
  const url = "{{ route('setup.salarygrade-benefits', ['id' => ':id']) }}".replace(':id', id);

  ajaxRequest({
    method:'GET',
    url: url,
    data:null,
    successCallback:function(res){
      if(!res.success) return;

      const sg = res.data.salarygrade;
      const benefits = res.data.benefits || [];

      $('#sg_benefits_id').val(sg.id);
      $('#sgBenefitsTitle').text(`Benefits for ${sg.code}`);

      const body = benefits.map((b, idx) => {
        const amt = formatNumber(Number(b.amount ?? 0).toFixed(2));
        return `
          <tr>
            <td>${idx + 1}</td>
            <td>${b.name}</td>
            <td>
              <input type="text" inputmode="decimal"
                     class="form-control form-control-sm money-input"
                     data-benid="${b.benid}" value="${amt}">
            </td>
          </tr>
        `;
      }).join('');

      $('#sgBenefitsBody').html(body);
      $('#sgBenefitsModal').modal('show');
    }
  });
}

function saveBenefits(){
  const sgid = $('#sg_benefits_id').val();

  const items = [];
  $('#sgBenefitsBody input[data-benid]').each(function(){
    items.push({
      benid: $(this).data('benid'),
      amount: unformatNumber($(this).val()) || 0
    });
  });

  ajaxRequest({
    method:'POST',
    url:'{{ route("setup.update-salarygrade-benefits") }}',
    data:{ _token:'{{ csrf_token() }}', sgid: sgid, items: items },
    successCallback:function(res){
      if(res.success){
        Swal.fire({
          icon:'success',
          title:res.message || 'Saved',
          timer:1200,
          showConfirmButton:false
        });
        $('#sgBenefitsModal').modal('hide');
      }else{
        Swal.fire('Error', res.message || 'Failed', 'error');
      }
    },
    errorCallback:function(){
      Swal.fire('Error','Failed to save benefits','error');
    }
  });
}
</script>
@endsection