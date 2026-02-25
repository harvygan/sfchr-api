@extends('layouts.app')

@section('title', 'Holiday')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #holidaypage .card-header .btn{
    height:38px; padding:0 14px;
    white-space:nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #holidaySearch{ height:38px; }

  .holiday-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:12px;
    margin-bottom:14px;
  }
  .holiday-filters .form-select,
  .holiday-filters .form-control{ height:38px; }

  #holidaypage .table-scroll{
    height:55vh;
    overflow:auto;
    width:100%;
    border-radius:12px;
  }
  #holidayTable{ width:100% !important; margin:0 !important; }
  #holidayTable th, #holidayTable td{ white-space:nowrap; vertical-align:middle; font-size:.9rem; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="holidaypage" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- HEADER (Add New top right + search) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Holiday</h5>
        <small class="text-muted">Auto-loads when you change the year.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <button class="btn btn-primary" type="button" onclick="openHolidayModal()">
          <i class="bi bi-plus-circle"></i> Add New
        </button>

        <input type="text" id="holidaySearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">
      </div>
    </div>

    <div class="card-body p-3">

      <!-- FILTERS -->
      <div class="holiday-filters">
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:end;">
          <div style="min-width:200px;">
            <label class="form-label mb-1">Year</label>
            <select id="hYear" class="form-select" style="width:120px;">
              @php $y=(int)date('Y'); @endphp
              @for($i=$y-3; $i<=$y+3; $i++)
                <option value="{{ $i }}" @selected($i===$y)>{{ $i }}</option>
              @endfor
            </select>
          </div>
        </div>
      </div>

      <!-- TABLE -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="holidayTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:70px;">No.</th>
                <th style="width:140px;">Type</th>
                <th style="min-width:320px;">Description</th>
                <th style="width:160px;">Branch</th>
                <th style="width:140px;">Date</th>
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
     HOLIDAY MODAL (ADD/EDIT)
========================== -->
<div class="modal fade" id="holidayModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="holidayForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" id="h_id" name="id">

      <!-- HEADER -->
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-calendar-event me-2 text-primary"></i>
            <span id="holidayModalTitle">Add Holiday</span>
          </h5>
          <small class="text-muted">Fill in the holiday information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <!-- BODY -->
      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-12">
            <label class="form-label">Description</label>
            <textarea class="form-control"
                      id="h_desc"
                      name="description"
                      rows="3"
                      placeholder="Enter holiday description..."
                      required></textarea>
          </div>

          <div class="col-md-6">
            <label class="form-label">Type</label>
            <select class="form-select" id="h_type" name="type" required>
              <option value="">-- Select Type --</option>
              <option value="National">National</option>
              <option value="Local">Local</option>
              <option value="Special">Special</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Branch</label>
            <select class="form-select" id="h_branch" name="branch">
              <option value="All">All</option>
              {{-- Load branches dynamically if needed --}}
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Holiday Date</label>
            <input type="date"
                   class="form-control"
                   id="h_date"
                   name="holiday_date"
                   required>
          </div>

        </div>
      </div>

      <!-- FOOTER -->
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="button" class="btn btn-primary px-4" onclick="saveHoliday()">
          <i class="bi bi-save me-1"></i> Save Holiday
        </button>
      </div>

    </form>
  </div>
</div>

<script>
  const holidayDT = $('#holidayTable').DataTable({
    deferRender:true,
    paging:true,
    searching:true,
    ordering:false,
    autoWidth:false,
    responsive:false,
    scrollX:true,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>rt<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    pageLength: 25
  });

  let hTimer=null;
  function holidayAutoLoad(){
    clearTimeout(hTimer);
    hTimer=setTimeout(loadHoliday,150);
  }

  $(document).ready(function(){
    $('#holidaySearch').on('keyup', function(){
      holidayDT.search(this.value).draw();
    });

    $('#hYear').on('change', holidayAutoLoad);

    // first load
    loadHoliday();
  });

  function loadHoliday(){
    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.holiday.load') }}",
      data: { year: $('#hYear').val() },
      successCallback:function(res){
        const list = res.data?.list || [];
        const rows = list.map((r, idx) => ([
          (idx+1),
          escapeHtml(r.type ?? ''),
          escapeHtml(r.description ?? ''),
          escapeHtml(r.branch ?? ''),
          escapeHtml(r.holiday_date ?? '')
        ]));
        holidayDT.clear().rows.add(rows).draw(false);
      },
      errorCallback:function(){
        Swal.fire('Error','Unable to load holidays.','error');
      }
    });
  }

  function openHolidayModal(){
    resetHolidayModal();
    new bootstrap.Modal(document.getElementById('holidayModal')).show();
  }

  function resetHolidayModal(){
    $('#holidayForm')[0].reset();
    $('#h_id').val('');
    $('#holidayModalTitle').text('Insert');
  }

  function saveHoliday(){
    const payload = {
      _token: "{{ csrf_token() }}",
      id: $('#h_id').val(),
      description: $('#h_desc').val(),
      type: $('#h_type').val(),
      branch: $('#h_branch').val(),
      holiday_date: $('#h_date').val(),
    };

    ajaxRequest({
      method:'POST',
      url: "{{ route('transaction.holiday.store') }}",
      data: payload,
      successCallback:function(res){
        Swal.fire('Saved', res.message ?? 'Holiday saved.', 'success');
        bootstrap.Modal.getInstance(document.getElementById('holidayModal'))?.hide();
        loadHoliday();
      },
      errorCallback:function(){
        Swal.fire('Error','Save failed.','error');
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
</script>
@endsection