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

    <!-- HEADER -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Holiday</h5>
        <small class="text-muted">Auto-loads when you change the year.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        @can('transother holiday add')
        <button class="btn btn-primary" type="button" onclick="openHolidayModal()">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endCan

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
                <option value="">All</option>
                @php $y=(int)date('Y'); @endphp
                @for($i=$y-5; $i<=$y+1; $i++)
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
                <th style="display:none;">No</th>
                <th style="width:120px;">Type</th>
                <th>Description</th>
                <th style="width:140px;">Branch</th>
                <th style="width:120px;">Date</th>
                <th style="width:100px;">Actions</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- HOLIDAY MODAL -->
<div class="modal fade" id="holidayModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="holidayForm" class="modal-content border-0 shadow-lg rounded-3">
      @csrf
      <input type="hidden" id="h_id" name="id">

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

      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-12">
            <label class="form-label">Description</label>
            <textarea class="form-control" id="h_desc" name="description" rows="3" required></textarea>
          </div>

          <div class="col-md-6">
            <label class="form-label">Type</label>
            <select class="form-select" id="h_type" name="type" required>
              <option value="">-- Select Type --</option>
              <option value="0">National</option>
              <option value="1">Local</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Branch</label>
            <select class="form-select" id="h_branch" name="branch">
              <option value="All">All</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Holiday Date</label>
            <input type="date" class="form-control" id="h_date" name="holiday_date" required>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>
        <button type="button" class="btn btn-primary px-4" onclick="updateHoliday()">
            <i class="bi bi-save me-1"></i> Update Holiday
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
  columnDefs: [
    { targets: 0, visible: false } // hide ID column
  ],
  dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>rt<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
  pageLength: 25
});

let hTimer = null;
function holidayAutoLoad() {
  clearTimeout(hTimer);
  hTimer = setTimeout(loadHoliday, 150);
}

$(document).ready(function() {
  $('#holidaySearch').on('keyup', function(){ holidayDT.search(this.value).draw(); });
  $('#hYear').on('change', holidayAutoLoad);
  loadHoliday();
});

// ===============================
// LOAD HOLIDAYS
// ===============================
function loadHoliday() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.holiday.load') }}",
    data: { year: $('#hYear').val() },
    successCallback: function(res) {
        const list = res.data || [];
        const rows = list.map((r) => {
            const holidayType = r.type == 0 ? 'National' : 'Local';
            return [
                r.id ?? '',
                holidayType,
                r.description ?? '',
                r.branch ?? '',
                r.date ?? '',
                ` 
                @can('transother holiday upd')
                  <button class="btn btn-sm btn-warning me-1" data-id="${r.id}" onclick="editHoliday(this)">
                      <i class="bi bi-pencil"></i>
                  </button>
                @endCan
                @can('transother holiday del')
                  <button class="btn btn-sm btn-danger" onclick="deleteHoliday(this)">
                      <i class="bi bi-trash"></i>
                  </button>
                @endCan
                @cannot('transother holiday upd')
                @cannot('transother holiday del')
                    No Access
                @endcannot
                @endcannot
                `,
                r.branchis ?? '',
                r.type ?? ''
            ];
        });
      holidayDT.clear().rows.add(rows).draw(false);
    },
    errorCallback: function() { Swal.fire('Error','Unable to load holidays.','error'); }
  });
}

// ===============================
// OPEN MODAL & LOAD BRANCHES
// ===============================
function openHolidayModal() {
  resetHolidayModal();
  $('#holidayModalTitle').text('Add Holiday');

  ajaxRequest({
    method:'GET',
    url: "{{ route('transaction.holiday.branch-list') }}",
    successCallback:function(res){
      const select = $('#h_branch');
      select.find('option:not([value="All"])').remove();
      (res.data || []).forEach(b => select.append(`<option value="${b.id}">${escapeHtml(b.name)}</option>`));
    },
    errorCallback:function(){ Swal.fire('Error','Failed to load branches.','error'); }
  });

  new bootstrap.Modal(document.getElementById('holidayModal')).show();
}

function resetHolidayModal() {
  $('#holidayForm')[0].reset();
  $('#h_id').val('');
}

// ===============================
// ADD HOLIDAY
// ===============================
function saveHoliday() {
    const payload = {
        description: $('#h_desc').val(),
        type: $('#h_type').val(),
        branch: $('#h_branch').val(),
        holiday_date: $('#h_date').val()
    };

    ajaxRequest({
        method: 'POST',
        url: "{{ route('transaction.holiday.add') }}",
        data: payload,
        successCallback: function(res) {
            Swal.fire('Added', res.message ?? 'Holiday added.', 'success');
            bootstrap.Modal.getInstance(document.getElementById('holidayModal'))?.hide();
            loadHoliday();
        },
        errorCallback: function(xhr) {
            if(xhr.status === 422){
                let msg = '';
                Object.values(xhr.responseJSON.errors || {}).forEach(arr => { msg += arr[0] + '<br>'; });
                Swal.fire('Validation Error', msg, 'error');
            }
        }
    });
}

// ===============================
// EDIT HOLIDAY
// ===============================
function editHoliday(btn) {
    const id = $(btn).data('id');
    if (!id) { Swal.fire('Error','No holiday selected to update.','error'); return; }

    const rowData = holidayDT.row($(btn).closest('tr')).data();
    const description = rowData[2];
    const holiday_date = rowData[4];
    const branchId = rowData[6];
    const type = rowData[7];

    $('#holidayModalTitle').text('Edit Holiday');
    const modal = new bootstrap.Modal(document.getElementById('holidayModal'));
    modal.show();
    $('#holidayForm')[0].reset();

    ajaxRequest({
        method: 'GET',
        url: "{{ route('transaction.holiday.branch-list') }}",
        successCallback: function(res) {
            const select = $('#h_branch');
            select.find('option:not([value="All"])').remove();
            (res.data || []).forEach(b => select.append(`<option value="${b.id}">${escapeHtml(b.name)}</option>`));

            $('#h_id').val(id);
            $('#h_desc').val(description);
            $('#h_date').val(holiday_date);
            $('#h_type').val(type);
            $('#h_branch').val(branchId);
        },
        errorCallback: function() { Swal.fire('Error', 'Failed to load branches.', 'error'); }
    });
}

// ===============================
// UPDATE HOLIDAY
// ===============================
function updateHoliday() {
    let id = $('#h_id').val();
    id = parseInt(id);
    console.log(id);
    if (isNaN(id)) {
        Swal.fire('Error','No holiday selected to update.','error');
        return;
    }

    const payload = {
        id: parseInt(id),
        description: $('#h_desc').val(),
        type: $('#h_type').val(),
        branch: $('#h_branch').val(),
        holiday_date: $('#h_date').val()
    };

    ajaxRequest({
        method: 'POST',
        url: "{{ route('transaction.holiday.update') }}",
        data: payload,
        successCallback: function(res) {
            Swal.fire('Updated', res.message ?? 'Holiday updated.', 'success');
            bootstrap.Modal.getInstance(document.getElementById('holidayModal'))?.hide();
            loadHoliday();
        },
        errorCallback: function(xhr) {
            if(xhr.status === 422){
                let msg = '';
                Object.values(xhr.responseJSON.errors || {}).forEach(arr => { msg += arr[0] + '<br>'; });
                Swal.fire('Validation Error', msg, 'error');
            } else {
                Swal.fire('Error','Failed to update holiday.','error');
            }
        }
    });
}

// ===============================
// DELETE HOLIDAY
// ===============================
function deleteHoliday(btn) {
  const rowData = holidayDT.row($(btn).closest('tr')).data();
  if (!rowData) return;

  const id = rowData[0];

  Swal.fire({
    title: 'Delete Holiday?',
    text: "This action cannot be undone.",
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#d33',
    cancelButtonColor: '#3085d6',
    confirmButtonText: 'Yes, delete it!'
  }).then((result) => {
    if(result.isConfirmed) {
      ajaxRequest({
        method: 'DELETE',
        url: "{{ route('transaction.holiday.delete') }}",
        data: { _token: "{{ csrf_token() }}", id },
        successCallback: function(res) {
          Swal.fire('Deleted', res.message ?? 'Holiday deleted.', 'success');
          loadHoliday();
        },
        errorCallback: function() { Swal.fire('Error','Failed to delete holiday.','error'); }
      });
    }
  });
}

// ===============================
// ESCAPE HTML
// ===============================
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
