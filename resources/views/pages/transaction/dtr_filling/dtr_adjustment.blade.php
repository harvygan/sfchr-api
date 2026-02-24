@extends('layouts.app')

@section('title', 'DTR Adjustment')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    /* ===== Match header/action sizing ===== */
    #dtradjustment .card-header .btn{
        height:38px;
        padding:0 14px;
        white-space:nowrap;
        display:inline-flex;
        align-items:center;
        gap:6px;
    }
    #dtrAdjSearch{ height:38px; }

    /* ===== Filters: ONE LINE / compact ===== */
    .dtradj-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:12px;
        margin-bottom:14px;
    }
    .dtradj-filters .form-control,
    .dtradj-filters .form-select{
        height:38px;
    }
    .dtradj-filters .form-label{
        margin:0;
        font-size:.85rem;
        font-weight:600;
        color:#475569;
    }
    .dtradj-filters-row{
        display:flex;
        align-items:flex-end;
        gap:12px;
        flex-wrap:nowrap;
        overflow-x:auto;
        padding-bottom:2px;
    }
    .dtradj-filters-row::-webkit-scrollbar{ height:6px; }
    .dtradj-filters-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }
    .dtradj-filters-row .filter-item{
        flex:0 0 auto;
        min-width: 220px;
    }
    .dtradj-filters-row .filter-item.w-260{ min-width:260px; }

    /* ===== Scroll area ===== */
    #dtradjustment .table-scroll{
        height:55vh;
        overflow-y:auto;
        overflow-x:auto;
        width:100%;
        border-radius:12px;
    }

    #dtrAdjTable{
        width:100% !important;
        margin:0 !important;
    }
    #dtrAdjTable th, #dtrAdjTable td{
        white-space:nowrap;
        vertical-align:middle;
    }
    #dtrAdjTable thead tr:first-child th{
        text-align:center;
        vertical-align:middle;
        font-weight:700;
    }
    #dtrAdjTable thead tr:last-child th{
        font-weight:700;
    }
    .td-check{ width:40px; text-align:center; }

    /* ===== Modal tweaks to match screenshot ===== */
    #dtrAdjModal .modal-header{
        border-bottom:1px solid rgba(15,23,42,.08);
    }
    #dtrAdjModal .modal-title{
        font-weight:700;
    }
    #dtrAdjModal .form-label{
        font-size:.9rem;
        font-weight:600;
        color:#475569;
    }
    #dtrAdjModal textarea.form-control{
        min-height:70px;
        resize:vertical;
    }
    .hour-grid{
        display:grid;
        grid-template-columns: 70px 1fr 1fr;
        gap:10px 12px;
        align-items:center;
    }
    .hour-head{
        font-weight:700;
        color:#374151;
        text-align:center;
    }
    .hour-sub{
        font-size:.85rem;
        color:#475569;
        font-weight:600;
        margin-bottom:4px;
    }
    .time-ipt .input-group-text{
        width:42px;
        justify-content:center;
    }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtradjustment" role="tabpanel">

    <div class="card border-0 shadow-sm">

        <!-- ✅ HEADER (buttons + search) -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">DTR Adjustment</h5>
                <small class="text-muted">Adjust employee time-in/time-out entries within a date range.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <button class="btn btn-primary" type="button" onclick="openDtrAdjModal()">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>

                <button class="btn btn-danger" type="button" onclick="deleteSelectedDtrAdj()">
                    <i class="fa fa-trash"></i> Delete
                </button>

                <input type="text" id="dtrAdjSearch" class="form-control form-control-sm"
                       placeholder="Search Employee Name" style="width:280px;">
            </div>
        </div>

        <div class="card-body p-3">

            <!-- ✅ FILTERS (From/To) -->
            <div class="dtradj-filters">
                <div class="dtradj-filters-row">
                    @php $today = date('Y-m-d'); @endphp

                    <div class="filter-item w-260">
                        <label class="form-label mb-1">From</label>
                        <input type="date" id="dtrAdjFrom" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item w-260">
                        <label class="form-label mb-1">To</label>
                        <input type="date" id="dtrAdjTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1">&nbsp;</label>
                        <div class="small text-muted" style="line-height:1.15;">
                            Auto-loads when date changes.
                        </div>
                    </div>
                </div>
            </div>

            <!-- ✅ TABLE -->
            <div class="table-responsive">
                <div class="table-scroll">
                    <table class="table table-hover align-middle mb-0 w-100" id="dtrAdjTable">
                        <thead class="table-light text-uppercase small">
                        <tr>
                            <th rowspan="2" class="td-check">
                                <input type="checkbox" id="dtrAdjCheckAll">
                            </th>
                            <th rowspan="2" style="width:70px; text-align:left;">No.</th>
                            <th rowspan="2" style="min-width:320px; text-align:left;">Name</th>
                            <th rowspan="2" style="width:140px; text-align:left;">Date</th>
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
     DTR ADJUSTMENT MODAL (ADD/EDIT)
========================== -->
<div class="modal fade" id="dtrAdjModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="dtrAdjForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" name="id" id="dtrAdj_id">

      <!-- ✅ HEADER -->
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-clock me-2 text-primary"></i>
            <span id="dtrAdjModalTitle">Add DTR Adjustment</span>
          </h5>
          <small class="text-muted">Fill in the adjustment details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <!-- ✅ BODY -->
      <div class="modal-body pt-4">
        <div class="row g-3">

          <!-- Employee Name -->
          <div class="col-md-12">
            <label class="form-label">Employee</label>
            <div class="input-group">
              <input type="text" class="form-control" name="name" id="dtrAdj_name"
                     placeholder="Search employee..." required>
              <button class="btn btn-outline-secondary" type="button" onclick="openEmployeePicker()">
                <i class="fas fa-search"></i>
              </button>
            </div>
          </div>

          <!-- Purpose -->
          <div class="col-md-12">
            <label class="form-label">Purpose</label>
            <textarea class="form-control" name="purpose" id="dtrAdj_purpose"
                      placeholder="Reason for adjustment..."></textarea>
          </div>

          <!-- Date Range -->
          <div class="col-md-6">
            <label class="form-label">Date From</label>
            <input type="date" class="form-control" name="date_from" id="dtrAdj_date_from" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Date To</label>
            <input type="date" class="form-control" name="date_to" id="dtrAdj_date_to" required>
          </div>

          <!-- Divider -->
          <div class="col-12">
            <hr class="my-2">
            <label class="form-label fw-semibold">Hour (24-Hour Format)</label>
          </div>

          <!-- AM IN -->
          <div class="col-md-3">
            <label class="form-label">AM IN</label>
            <div class="input-group">
              <input type="time" class="form-control" name="am_in" id="dtrAdj_am_in">
            </div>
          </div>

          <!-- AM OUT -->
          <div class="col-md-3">
            <label class="form-label">AM OUT</label>
            <div class="input-group">
              <input type="time" class="form-control" name="am_out" id="dtrAdj_am_out">
            </div>
          </div>

          <!-- PM IN -->
          <div class="col-md-3">
            <label class="form-label">PM IN</label>
            <div class="input-group">
              <input type="time" class="form-control" name="pm_in" id="dtrAdj_pm_in">
            </div>
          </div>

          <!-- PM OUT -->
          <div class="col-md-3">
            <label class="form-label">PM OUT</label>
            <div class="input-group">
              <input type="time" class="form-control" name="pm_out" id="dtrAdj_pm_out">
            </div>
          </div>

        </div>
      </div>

      <!-- ✅ FOOTER -->
      <div class="modal-footer border-0 pt-0">

        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="submit" class="btn btn-primary px-4" id="dtrAdjModalSubmit">
          <i class="fas fa-save me-1"></i> Save Adjustment
        </button>

      </div>

    </form>
  </div>
</div>

</div>

<script>
    // ===== DataTable init (remove default search box; we use #dtrAdjSearch) =====
    const dtrAdjTable = $('#dtrAdjTable').DataTable({
        deferRender:true,
        processing:true,
        paging:true,
        searching:true,
        ordering:false,
        lengthChange:true,
        autoWidth:false,
        responsive:false,
        scrollX:false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10
    });

    $(document).ready(function(){
        // custom header search
        $('#dtrAdjSearch').on('keyup', function(){
            dtrAdjTable.search(this.value).draw();
        });

        // auto-load on date changes
        $('#dtrAdjFrom, #dtrAdjTo').on('change', loadDtrAdjustment);

        // check all
        $('#dtrAdjCheckAll').on('change', function(){
            const on = $(this).is(':checked');
            $('.dtradj-check').prop('checked', on);
        });

        // submit modal form
        $('#dtrAdjForm').on('submit', function(e){
            e.preventDefault();
            saveDtrAdjustment();
        });

        // first load
        loadDtrAdjustment();
    });

    function openDtrAdjModal(){
        resetDtrAdjForm();
        $('#dtrAdjModal').modal('show');
    }

    function resetDtrAdjForm(){
        $('#dtrAdj_id').val('');
        $('#dtrAdj_name').val('');
        $('#dtrAdj_purpose').val('');
        $('#dtrAdj_date_from').val($('#dtrAdjFrom').val());
        $('#dtrAdj_date_to').val($('#dtrAdjTo').val());

        // defaults like screenshot
        $('#dtrAdj_am_in').val('08:00');
        $('#dtrAdj_am_out').val('12:00');
        $('#dtrAdj_pm_in').val('13:00');
        $('#dtrAdj_pm_out').val('17:00');
    }

    function getDtrAdjFilters(){
        return {
            from: $('#dtrAdjFrom').val(),
            to: $('#dtrAdjTo').val(),
        };
    }

    function loadDtrAdjustment(){
        const f = getDtrAdjFilters();

        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.dtr_filling.dtr_adjustment.load') }}",
            data: f,
            successCallback:function(res){
                const list = res.data?.list || res.list || [];

                const rows = list.map((r, idx) => {
                    const id = r.id ?? r.dtr_adj_id ?? '';
                    return [
                        `<input type="checkbox" class="form-check-input dtradj-check" value="${escapeHtml(id)}">`,
                        (idx+1),
                        escapeHtml(r.name ?? r.emp_name ?? ''),
                        escapeHtml(r.date ?? r.dtr_date ?? ''),
                        escapeHtml(r.am_in ?? r.amin ?? ''),
                        escapeHtml(r.am_out ?? r.amout ?? ''),
                        escapeHtml(r.pm_in ?? r.pmin ?? ''),
                        escapeHtml(r.pm_out ?? r.pmout ?? ''),
                    ];
                });

                dtrAdjTable.clear().rows.add(rows).draw(false);
            },
            errorCallback:function(){
                Swal.fire('Error','Unable to load DTR adjustment list.','error');
            }
        });
    }

    function saveDtrAdjustment(){
        const payload = {
            _token: "{{ csrf_token() }}",
            id: $('#dtrAdj_id').val(),
            name: $('#dtrAdj_name').val(),
            purpose: $('#dtrAdj_purpose').val(),
            date_from: $('#dtrAdj_date_from').val(),
            date_to: $('#dtrAdj_date_to').val(),
            am_in: $('#dtrAdj_am_in').val(),
            am_out: $('#dtrAdj_am_out').val(),
            pm_in: $('#dtrAdj_pm_in').val(),
            pm_out: $('#dtrAdj_pm_out').val(),
        };

        ajaxRequest({
            method:'POST',
            url: "{{ route('transaction.dtr_filling.dtr_adjustment.store') }}",
            data: payload,
            successCallback:function(res){
                Swal.fire('Saved','DTR adjustment has been saved.','success');
                $('#dtrAdjModal').modal('hide');
                loadDtrAdjustment();
            },
            errorCallback:function(){
                Swal.fire('Error','Save failed.','error');
            }
        });
    }

    function deleteSelectedDtrAdj(){
        const ids = $('.dtradj-check:checked').map(function(){ return this.value; }).get();
        if(ids.length === 0){
            Swal.fire('Oops','Select at least one record to delete.','warning');
            return;
        }

        Swal.fire({
            title: 'Delete selected?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete'
        }).then((result) => {
            if(!result.isConfirmed) return;

            ajaxRequest({
                method:'DELETE',
                url: "{{ route('transaction.dtr_filling.dtr_adjustment.delete') }}",
                data: { ids: ids, _token: "{{ csrf_token() }}" },
                successCallback:function(res){
                    Swal.fire('Deleted','Selected records were deleted.','success');
                    loadDtrAdjustment();
                },
                errorCallback:function(){
                    Swal.fire('Error','Delete failed.','error');
                }
            });
        });
    }

    function openEmployeePicker(){
        // Hook your employee search modal here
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