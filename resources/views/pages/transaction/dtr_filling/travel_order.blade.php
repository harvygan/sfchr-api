@extends('layouts.app')

@section('title', 'Travel Order')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #travelorder .card-header .btn{
    height:38px; padding:0 14px;
    white-space:nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #toSearch{ height:38px; }

  .to-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:12px;
    margin-bottom:14px;
  }
  .to-filters .form-control{ height:38px; }
  .to-filters .form-label{
    margin:0; font-size:.85rem; font-weight:600; color:#475569;
  }
  .to-row{
    display:flex; align-items:flex-end; gap:12px;
    flex-wrap:nowrap; overflow-x:auto; padding-bottom:2px;
  }
  .to-row::-webkit-scrollbar{ height:6px; }
  .to-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }
  .to-row .filter-item{ flex:0 0 auto; min-width:260px; }

  #travelorder .table-scroll{
    height:55vh;
    overflow-y:auto;
    overflow-x:auto;
    width:100%;
    border-radius:12px;
  }
  #toTable{ width:100% !important; margin:0 !important; }
  #toTable th, #toTable td{ white-space:nowrap; vertical-align:middle; }
  .td-check{ width:40px; text-align:center; }

  /* modal */
  #toModal .form-label{ font-size:.9rem; font-weight:600; color:#475569; }
  #toModal textarea.form-control{ min-height:70px; resize:vertical; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="travelorder" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- HEADER: buttons + search -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Travel Order</h5>
        <small class="text-muted">Auto-loads when you change the date range.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <button class="btn btn-primary" type="button" onclick="openToModal()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>

        <button class="btn btn-danger" type="button" onclick="deleteSelectedTO()">
          <i class="fa fa-trash"></i> Delete
        </button>

        <input type="text" id="toSearch" class="form-control form-control-sm"
               placeholder="Search Employee Name" style="width:280px;">
      </div>
    </div>

    <div class="card-body p-3">

      <!-- FILTERS (AUTO) -->
      @php $today = date('Y-m-d'); @endphp
      <div class="to-filters">
        <div class="to-row">
          <div class="filter-item">
            <label class="form-label mb-1">From</label>
            <input type="date" id="toFrom" class="form-control" value="{{ $today }}">
          </div>
          <div class="filter-item">
            <label class="form-label mb-1">To</label>
            <input type="date" id="toTo" class="form-control" value="{{ $today }}">
          </div>
          <div class="filter-item" style="min-width:220px;">
            <label class="form-label mb-1">&nbsp;</label>
            <div class="small text-muted" style="line-height:1.15;">Auto-loads on date change.</div>
          </div>
        </div>
      </div>

      <!-- TABLE -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="toTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th class="td-check"><input type="checkbox" id="toCheckAll"></th>
                <th width="70">No.</th>
                <th style="min-width:320px;">Name</th>
                <th width="140">Filling Date</th>
                <th colspan="2" class="text-center">AM</th>
                <th colspan="2" class="text-center">PM</th>
              </tr>
              <tr>
                <th></th><th></th><th></th><th></th>
                <th width="120">IN</th>
                <th width="120">OUT</th>
                <th width="120">IN</th>
                <th width="120">OUT</th>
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
     TRAVEL ORDER MODAL (ADD/EDIT)
========================== -->
<div class="modal fade" id="toModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="toForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="to_id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-route me-2 text-primary"></i>
            <span id="toModalTitle">Add Travel Order</span>
          </h5>
          <small class="text-muted">Fill in the travel order details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <!-- Filing Date -->
          <div class="col-md-6">
            <label class="form-label">Date</label>
            <input type="date" class="form-control" name="filing_date" id="to_filing_date" required>
          </div>

          <!-- Name with search icon -->
          <div class="col-md-12">
            <label class="form-label">Name</label>
            <div class="input-group">
              <input type="text" class="form-control" name="name" id="to_name" placeholder="Search employee..." required>
              <button class="btn btn-outline-secondary" type="button" onclick="openEmployeePickerTO()">
                <i class="fas fa-search"></i>
              </button>
            </div>
          </div>

          <!-- Purpose -->
          <div class="col-md-12">
            <label class="form-label">Purpose</label>
            <textarea class="form-control" name="purpose" id="to_purpose" placeholder="Purpose..."></textarea>
          </div>

          <!-- Date range -->
          <div class="col-md-6">
            <label class="form-label">From Date</label>
            <input type="date" class="form-control" name="date_from" id="to_date_from" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">To Date</label>
            <input type="date" class="form-control" name="date_to" id="to_date_to" required>
          </div>

          <div class="col-12">
            <hr class="my-2">
            <label class="form-label fw-semibold">Hour (24-Hour Format)</label>
          </div>

          <div class="col-md-3">
            <label class="form-label">AM IN</label>
            <input type="time" class="form-control" name="am_in" id="to_am_in">
          </div>
          <div class="col-md-3">
            <label class="form-label">AM OUT</label>
            <input type="time" class="form-control" name="am_out" id="to_am_out">
          </div>
          <div class="col-md-3">
            <label class="form-label">PM IN</label>
            <input type="time" class="form-control" name="pm_in" id="to_pm_in">
          </div>
          <div class="col-md-3">
            <label class="form-label">PM OUT</label>
            <input type="time" class="form-control" name="pm_out" id="to_pm_out">
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4" id="toModalSubmit">
          <i class="fas fa-save me-1"></i> Save
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  const toDT = $('#toTable').DataTable({
    deferRender:true, processing:true, paging:true, searching:true, ordering:false,
    lengthChange:true, autoWidth:false, responsive:false, scrollX:false,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    pageLength: 10
  });

  $(document).ready(function(){
    $('#toSearch').on('keyup', function(){ toDT.search(this.value).draw(); });

    // ✅ auto load
    $('#toFrom, #toTo').on('change', loadTO);

    // check all
    $('#toCheckAll').on('change', function(){
      $('.to-check').prop('checked', $(this).is(':checked'));
    });

    // submit form
    $('#toForm').on('submit', function(e){
      e.preventDefault();
      saveTO();
    });

    loadTO();
  });

  function toFilters(){
    return { from: $('#toFrom').val(), to: $('#toTo').val() };
  }

  function loadTO(){
    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.dtr_filling.travel_order.load') }}",
      data: toFilters(),
      successCallback:function(res){
        const list = res.data?.list || res.list || [];
        const rows = list.map((r, idx) => {
          const id = r.id ?? '';
          return [
            `<input type="checkbox" class="form-check-input to-check" value="${escapeHtml(id)}">`,
            (idx+1),
            escapeHtml(r.name ?? r.employee_name ?? ''),
            escapeHtml(r.filing_date ?? ''),
            escapeHtml(r.am_in ?? ''),
            escapeHtml(r.am_out ?? ''),
            escapeHtml(r.pm_in ?? ''),
            escapeHtml(r.pm_out ?? ''),
          ];
        });
        toDT.clear().rows.add(rows).draw(false);
      },
      errorCallback:function(){
        Swal.fire('Error','Unable to load travel orders.','error');
      }
    });
  }

  function openToModal(){
    resetTOForm();
    $('#toModal').modal('show');
  }

  function resetTOForm(){
    $('#to_id').val('');
    $('#to_filing_date').val($('#toFrom').val());
    $('#to_name').val('');
    $('#to_purpose').val('');
    $('#to_date_from').val($('#toFrom').val());
    $('#to_date_to').val($('#toTo').val());

    // defaults like screenshot
    $('#to_am_in').val('08:00');
    $('#to_am_out').val('12:00');
    $('#to_pm_in').val('13:00');
    $('#to_pm_out').val('17:00');
  }

  function saveTO(){
    const payload = {
      _token: "{{ csrf_token() }}",
      id: $('#to_id').val(),
      filing_date: $('#to_filing_date').val(),
      name: $('#to_name').val(),
      purpose: $('#to_purpose').val(),
      date_from: $('#to_date_from').val(),
      date_to: $('#to_date_to').val(),
      am_in: $('#to_am_in').val(),
      am_out: $('#to_am_out').val(),
      pm_in: $('#to_pm_in').val(),
      pm_out: $('#to_pm_out').val(),
    };

    ajaxRequest({
      method:'POST',
      url: "{{ route('transaction.dtr_filling.travel_order.store') }}",
      data: payload,
      successCallback:function(){
        Swal.fire('Saved','Travel order has been saved.','success');
        $('#toModal').modal('hide');
        loadTO();
      },
      errorCallback:function(){
        Swal.fire('Error','Save failed.','error');
      }
    });
  }

  function deleteSelectedTO(){
    const ids = $('.to-check:checked').map(function(){ return this.value; }).get();
    if(ids.length === 0){
      Swal.fire('Oops','Select at least one record to delete.','warning');
      return;
    }

    Swal.fire({
      title:'Delete selected?',
      text:'This action cannot be undone.',
      icon:'warning',
      showCancelButton:true,
      confirmButtonText:'Delete'
    }).then((res)=>{
      if(!res.isConfirmed) return;

      ajaxRequest({
        method:'DELETE',
        url: "{{ route('transaction.dtr_filling.travel_order.delete') }}",
        data: { ids: ids, _token: "{{ csrf_token() }}" },
        successCallback:function(){
          Swal.fire('Deleted','Selected records were deleted.','success');
          loadTO();
        },
        errorCallback:function(){
          Swal.fire('Error','Delete failed.','error');
        }
      });
    });
  }

  function openEmployeePickerTO(){
    // hook your employee search modal here
    Swal.fire('Info','Open employee search modal here.','info');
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