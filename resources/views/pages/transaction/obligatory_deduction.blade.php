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

  #member_obligatory_deduction .dataTables_wrapper,
  #member_obligatory_deduction .dataTables_scroll,
  #member_obligatory_deduction .dataTables_scrollBody{
    width:100% !important;
  }

  #member_obligatory_deduction .dataTables_scrollBody{
    overflow:visible !important;
  }

  #deductionsTable{
    width:100% !important;
    margin:0 !important;
  }

  #deductionsTable th,
  #deductionsTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #deductionsTable thead th{
    white-space:nowrap;
  }

  #deductionsTable tbody td:nth-child(2){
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

  .dependent-select{
    min-width:220px;
    height:36px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="member_obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Member Obligatory Deduction</h5>
        <small class="text-muted">Select deduction then assign dependent per member.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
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
              Tip: Changing deduction or typing in search will auto-load the list.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="deductionsTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Name</th>
              <th width="260">Dependent</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function(){

  const deductionsUrl = @json(route('transaction.member_obligatory_deduction.deductions'));
  const loadUrl = @json(route('transaction.member_obligatory_deduction.load'));
  const saveUrl = @json(route('transaction.member_obligatory_deduction.save'));

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const deductionsTable = $('#deductionsTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    pageLength:10,
    language:{
      emptyTable:'No member obligatory deduction records found.'
    },
    columnDefs:[
      { targets:[0], className:'text-center' }
    ]
  });

  const s2Base = {
    width:'resolve',
    dropdownAutoWidth:false
  };

  if($.fn.select2){
    $('#deductionsSelect').select2({
      ...s2Base,
      placeholder:'Deductions',
      allowClear:true
    });
  }

  $('#deductionsSearch').on('keyup', function(){
    deductionsTable.search(this.value).draw();
  });

  let searchTimer = null;

  $('#deductionsSearch').on('keyup', function(){
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function(){
      loadDeductionsTable();
    }, 400);
  });

  $('#deductionsSelect').on('change', function(){
    loadDeductionsTable();
  });

  $('#deductionsTable tbody').on('change', '.dependent-select', function(){
    const memberId = $(this).data('id');
    const deductionId = $('#deductionsSelect').val();
    const dependentId = $(this).val();

    if(!deductionId){
      Swal.fire('Error','Please select a deduction first.','error');
      return;
    }

    ajaxRequest({
      method:'POST',
      url:saveUrl,
      data:{
        _token:"{{ csrf_token() }}",
        member_id: memberId,
        deduction_id: deductionId,
        dependent_id: dependentId
      },
      successCallback:function(res){
        if(res.status){
          Swal.fire({
            icon:'success',
            title:'Saved!',
            text:res.message || 'Dependent saved successfully.',
            timer:1200,
            showConfirmButton:false
          });
        }else{
          Swal.fire('Error', res.message || 'Save failed.', 'error');
        }
      },
      errorCallback:function(xhr){
        Swal.fire('Error', xhr?.responseJSON?.message || 'Save failed.', 'error');
      }
    });
  });

  function loadDeductionsOptions(){
    ajaxRequest({
      method:'GET',
      url:deductionsUrl,
      successCallback:function(res){
        const select = $('#deductionsSelect');
        const list = Array.isArray(res.data) ? res.data : [];

        select.empty().append('<option value="">Deductions</option>');

        list.forEach(function(d){
          select.append(
            `<option value="${d.id}">${escapeHtml(d.name)}</option>`
          );
        });

        if($.fn.select2){
          select.trigger('change.select2');
        }
      },
      errorCallback:function(){
        Swal.fire('Error','Failed to load deductions.','error');
      }
    });
  }

  function loadDeductionsTable(){
    const deductionId = $('#deductionsSelect').val();
    const search = $('#deductionsSearch').val();

    ajaxRequest({
      method:'GET',
      url:loadUrl,
      data:{
        deduction_id: deductionId,
        search: search
      },
      successCallback:function(res){
        const list = Array.isArray(res.data) ? res.data : [];

        const rows = list.map(function(r, index){
          const dependentSelect = `
            <select
              class="form-select form-select-sm dependent-select"
              data-id="${r.id}"
              data-dmid="${r.deducmember_id || ''}"
              @cannot('transother oblideduc upd') disabled @endcannot
            >
              <option value=""></option>
              ${
                Array.isArray(r.dependents)
                  ? r.dependents.map(function(d){
                      return `<option value="${d.id}" ${d.selected ? 'selected' : ''}>${escapeHtml(d.name)}</option>`;
                    }).join('')
                  : ''
              }
            </select>
          `;

          return [
            index + 1,
            escapeHtml(r.name),
            dependentSelect
          ];
        });

        deductionsTable.clear().rows.add(rows).draw(false);
      },
      errorCallback:function(){
        deductionsTable.clear().draw(false);
        Swal.fire('Error','Failed to load table data.','error');
      }
    });
  }

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  loadDeductionsOptions();
  loadDeductionsTable();

});
</script>
@endpush