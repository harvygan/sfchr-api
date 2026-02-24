@extends('layouts.app')

@section('title', 'Official Business Time')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    /* ===== Match header/action sizing ===== */
    #obtime .card-header .btn{
        height:38px;
        padding:0 14px;
        white-space:nowrap;
        display:inline-flex;
        align-items:center;
        gap:6px;
    }
    #obSearch{ height:38px; }

    /* ===== Filters: ONE LINE / compact ===== */
    .ob-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:12px;
        margin-bottom:14px;
    }
    .ob-filters .form-control{
        height:38px;
    }
    .ob-filters .form-label{
        margin:0;
        font-size:.85rem;
        font-weight:600;
        color:#475569;
    }
    .ob-filters-row{
        display:flex;
        align-items:flex-end;
        gap:12px;
        flex-wrap:nowrap;
        overflow-x:auto;
        padding-bottom:2px;
    }
    .ob-filters-row::-webkit-scrollbar{ height:6px; }
    .ob-filters-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }
    .ob-filters-row .filter-item{
        flex:0 0 auto;
        min-width: 260px;
    }

    /* ===== Table scroll ===== */
    #obtime .table-scroll{
        height:55vh;
        overflow-y:auto;
        overflow-x:auto;
        width:100%;
        border-radius:12px;
    }
    #obTable{
        width:100% !important;
        margin:0 !important;
    }
    #obTable th, #obTable td{
        white-space:nowrap;
        vertical-align:middle;
    }
    #obTable thead tr:first-child th{
        text-align:center;
        vertical-align:middle;
        font-weight:700;
    }
    #obTable thead tr:last-child th{
        font-weight:700;
    }
    .td-check{ width:40px; text-align:center; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="obtime" role="tabpanel">

    <div class="card border-0 shadow-sm">

        <!-- HEADER -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Official Business Time</h5>
                <small class="text-muted">Manage OB time entries per date range.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <button class="btn btn-primary" type="button" onclick="openObModal()">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>

                <button class="btn btn-danger" type="button" onclick="deleteSelectedOb()">
                    <i class="fa fa-trash"></i> Delete
                </button>

                <input type="text" id="obSearch" class="form-control form-control-sm"
                       placeholder="Employee Name" style="width:280px;">
            </div>
        </div>

        <div class="card-body p-3">

            <!-- FILTERS (AUTO on change) -->
            @php $today = date('Y-m-d'); @endphp
            <div class="ob-filters">
                <div class="ob-filters-row">
                    <div class="filter-item">
                        <label class="form-label mb-1">From</label>
                        <input type="date" id="obFrom" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1">To</label>
                        <input type="date" id="obTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1">&nbsp;</label>
                        <div class="small text-muted" style="line-height:1.15;">
                            Auto-loads when date changes.
                        </div>
                    </div>
                </div>
            </div>

            <!-- TABLE -->
            <div class="table-responsive">
                <div class="table-scroll">
                    <table class="table table-hover align-middle mb-0 w-100" id="obTable">
                        <thead class="table-light text-uppercase small">
                        <tr>
                            <th rowspan="2" class="td-check">
                                <input type="checkbox" id="obCheckAll">
                            </th>
                            <th rowspan="2" style="width:70px; text-align:left;">No.</th>
                            <th rowspan="2" style="min-width:320px; text-align:left;">Name</th>
                            <th rowspan="2" style="width:160px; text-align:left;">Filling Date</th>
                            <th colspan="2">AM</th>
                            <th colspan="2">PM</th>
                        </tr>
                        <tr>
                            <th style="width:120px;">IN</th>
                            <th style="width:120px;">OUT</th>
                            <th style="width:120px;">IN</th>
                            <th style="width:120px;">OUT</th>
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
     OB TIME MODAL (ADD/EDIT)
========================== -->
<div class="modal fade" id="obModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="obForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="ob_id">

      <!-- HEADER -->
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-briefcase me-2 text-primary"></i>
            <span id="obModalTitle">Add OB Time</span>
          </h5>
          <small class="text-muted">Fill in the OB time details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <!-- BODY -->
      <div class="modal-body pt-4">
        <div class="row g-3">

          <!-- Filling Date -->
          <div class="col-md-6">
            <label class="form-label">Filling Date</label>
            <input type="date" class="form-control" name="filling_date" id="ob_filling_date" required>
          </div>

          <!-- Employee Name -->
          <div class="col-md-6">
            <label class="form-label">Employee</label>
            <div class="input-group">
              <input type="text" class="form-control" name="name" id="ob_name"
                     placeholder="Search employee..." required>
              <button class="btn btn-outline-secondary" type="button" onclick="openEmployeePickerOb()">
                <i class="fas fa-search"></i>
              </button>
            </div>
          </div>

          <!-- Purpose -->
          <div class="col-md-12">
            <label class="form-label">Purpose</label>
            <textarea class="form-control" name="purpose" id="ob_purpose"
                      placeholder="Reason for official business..."></textarea>
          </div>

          <!-- Date Range -->
          <div class="col-md-6">
            <label class="form-label">Date From</label>
            <input type="date" class="form-control" name="date_from" id="ob_date_from" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Date To</label>
            <input type="date" class="form-control" name="date_to" id="ob_date_to" required>
          </div>

          <!-- Divider -->
          <div class="col-12">
            <hr class="my-2">
            <label class="form-label fw-semibold">Hour (24-Hour Format)</label>
          </div>

          <!-- AM IN -->
          <div class="col-md-3">
            <label class="form-label">AM IN</label>
            <input type="time" class="form-control" name="am_in" id="ob_am_in">
          </div>

          <!-- AM OUT -->
          <div class="col-md-3">
            <label class="form-label">AM OUT</label>
            <input type="time" class="form-control" name="am_out" id="ob_am_out">
          </div>

          <!-- PM IN -->
          <div class="col-md-3">
            <label class="form-label">PM IN</label>
            <input type="time" class="form-control" name="pm_in" id="ob_pm_in">
          </div>

          <!-- PM OUT -->
          <div class="col-md-3">
            <label class="form-label">PM OUT</label>
            <input type="time" class="form-control" name="pm_out" id="ob_pm_out">
          </div>

        </div>
      </div>

      <!-- FOOTER -->
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="submit" class="btn btn-primary px-4">
          <i class="fas fa-save me-1"></i> Save OB Time
        </button>
      </div>

    </form>
  </div>
</div>

<script>
    const obTable = $('#obTable').DataTable({
        deferRender:true, processing:true, paging:true, searching:true, ordering:false,
        lengthChange:true, autoWidth:false, responsive:false, scrollX:false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10
    });

    $(document).ready(function(){
        $('#obSearch').on('keyup', function(){
            obTable.search(this.value).draw();
        });

        // ✅ auto load on date changes
        $('#obFrom, #obTo').on('change', loadObTime);

        // check all
        $('#obCheckAll').on('change', function(){
            $('.ob-check').prop('checked', $(this).is(':checked'));
        });

        $('#obForm').on('submit', function(e){
            e.preventDefault();
            saveObTime();
        });

        loadObTime();
    });

    function getObFilters(){
        return { from: $('#obFrom').val(), to: $('#obTo').val() };
    }

    function loadObTime(){
        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.dtr_filling.ob_time.load') }}",
            data: getObFilters(),
            successCallback:function(res){
                const list = res.data?.list || [];
                const rows = list.map((r, idx) => {
                    const id = r.id ?? '';
                    return [
                        `<input type="checkbox" class="form-check-input ob-check" value="${escapeHtml(id)}">`,
                        (idx+1),
                        escapeHtml(r.name ?? ''),
                        escapeHtml(r.filling_date ?? ''),
                        escapeHtml(r.am_in ?? ''),
                        escapeHtml(r.am_out ?? ''),
                        escapeHtml(r.pm_in ?? ''),
                        escapeHtml(r.pm_out ?? ''),
                    ];
                });
                obTable.clear().rows.add(rows).draw(false);
            },
            errorCallback:function(){
                Swal.fire('Error','Unable to load OB time list.','error');
            }
        });
    }

    function openObModal(){
        resetObForm();
        $('#obModal').modal('show');
    }

   function resetObForm(){
    $('#ob_id').val('');
    $('#ob_name').val('');
    $('#ob_purpose').val('');

    const from = $('#obFrom').val();
    const to   = $('#obTo').val();

    $('#ob_filling_date').val(from);
    $('#ob_date_from').val(from);
    $('#ob_date_to').val(to);

    $('#ob_am_in').val('00:00');
    $('#ob_am_out').val('00:00');
    $('#ob_pm_in').val('00:00');
    $('#ob_pm_out').val('00:00');
}
    function saveObTime(){
        const payload = {
            _token: "{{ csrf_token() }}",
            id: $('#ob_id').val(),
            name: $('#ob_name').val(),
            purpose: $('#ob_purpose').val(),
            filling_date: $('#ob_filling_date').val(),
            am_in: $('#ob_am_in').val(),
            am_out: $('#ob_am_out').val(),
            pm_in: $('#ob_pm_in').val(),
            pm_out: $('#ob_pm_out').val(),
        };

        ajaxRequest({
            method:'POST',
            url: "{{ route('transaction.dtr_filling.ob_time.store') }}",
            data: payload,
            successCallback:function(){
                Swal.fire('Saved','OB Time has been saved.','success');
                $('#obModal').modal('hide');
                loadObTime();
            },
            errorCallback:function(){
                Swal.fire('Error','Save failed.','error');
            }
        });
    }

    function deleteSelectedOb(){
        const ids = $('.ob-check:checked').map(function(){ return this.value; }).get();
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
        }).then((r)=>{
            if(!r.isConfirmed) return;

            ajaxRequest({
                method:'DELETE',
                url: "{{ route('transaction.dtr_filling.ob_time.delete') }}",
                data: { ids: ids, _token:"{{ csrf_token() }}" },
                successCallback:function(){
                    Swal.fire('Deleted','Selected records were deleted.','success');
                    loadObTime();
                },
                errorCallback:function(){
                    Swal.fire('Error','Delete failed.','error');
                }
            });
        });
    }

    function openEmployeePickerOb(){
        Swal.fire('Info','Hook your employee search modal here.','info');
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