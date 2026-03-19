@extends('layouts.app')

@section('title', 'Holiday')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #holidaySearch{
    width:280px;
  }

  #holidaypage .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #holidaypage .dataTables_wrapper,
  #holidaypage .dataTables_scroll,
  #holidaypage .dataTables_scrollBody{
    width:100% !important;
  }

  #holidaypage .dataTables_scrollBody{
    overflow:visible !important;
  }

  #holidayTable{
    width:100% !important;
    margin:0 !important;
  }

  #holidayTable th,
  #holidayTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.9rem;
  }

  #holidayTable thead th{
    white-space:nowrap;
  }

  #holidayTable tbody td:nth-child(3){
    white-space:normal;
  }

  .holiday-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .holiday-filters .form-select,
  .holiday-filters .form-control{
    height:38px;
  }

  .holiday-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="holidaypage" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Holiday</h5>
        <small class="text-muted">Auto-loads when you change the year.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        @can('transother holiday add')
        <button class="btn btn-primary" type="button" onclick="openHolidayModal(false)">
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan

        <input
          type="text"
          id="holidaySearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="holiday-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="hYear" class="form-select">
              <option value="">All</option>
              @php $y = (int) date('Y'); @endphp
              @for($i = $y - 15; $i <= $y + 1; $i++)
                <option value="{{ $i }}" @selected($i === $y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-9 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Change year to auto-load holiday records.
            </div>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="holidayTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th style="width:70px;">No.</th>
              <th style="width:140px;">Type</th>
              <th>Description</th>
              <th style="width:180px;">Branch</th>
              <th style="width:140px;">Date</th>
              <th style="width:120px;" class="text-center">Action</th>
              <th style="display:none;">ID</th>
              <th style="display:none;">BranchID</th>
              <th style="display:none;">TypeRaw</th>
              <th style="display:none;">DateRaw</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>
</div>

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
              <option value="0">All</option>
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

        <button type="button" class="btn btn-primary px-4" id="holidaySaveBtn">
          <i class="bi bi-save me-1"></i> Save Holiday
        </button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
const dtDom =
  "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

const holidayDT = $('#holidayTable').DataTable({
  deferRender:true,
  processing:false,
  paging:true,
  searching:true,
  ordering:false,
  lengthChange:true,
  autoWidth:false,
  responsive:false,
  scrollX:false,
  dom:dtDom,
  pageLength:25,
  language:{
    emptyTable:'No holiday records found.'
  },
  columnDefs:[
    { targets:[0], className:'text-center' },
    { targets:[5], className:'text-center', orderable:false, searchable:false },
    { targets:[6,7,8,9], visible:false, searchable:false }
  ]
});

let hTimer = null;

function holidayAutoLoad(){
  clearTimeout(hTimer);
  hTimer = setTimeout(loadHoliday, 150);
}

$(document).ready(function () {
  $('#holidaySearch').on('keyup', function () {
    holidayDT.search(this.value).draw();
  });

  $('#hYear').on('change', function () {
    holidayAutoLoad();
  });

  const s2Base = {
    width:'resolve',
    dropdownAutoWidth:false
  };

  if($.fn.select2){
    $('#hYear').select2({
      ...s2Base,
      placeholder:'All',
      allowClear:true
    });

    $('#h_type').select2({
      ...s2Base,
      placeholder:'-- Select Type --',
      dropdownParent: $('#holidayModal')
    });

    $('#h_branch').select2({
      ...s2Base,
      placeholder:'All',
      dropdownParent: $('#holidayModal')
    });
  }

  loadHoliday();
});

// ===============================
// LOAD HOLIDAYS
// ===============================
function loadHoliday() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.holiday.load') }}",
    data: {
      year: $('#hYear').val()
    },
    successCallback: function(res) {
      const list = res.data || [];

      const rows = list.map((r, idx) => {
        const holidayType = String(r.type) === '0' ? 'National' : 'Local';

        const actions = `
          <div class="d-flex justify-content-center gap-1">
            @can('transother holiday upd')
            <button
              type="button"
              class="btn btn-sm btn-outline-success"
              data-id="${r.id ?? ''}"
              onclick="editHoliday(this)">
              <i class="fas fa-edit"></i>
            </button>
            @endcan

            @can('transother holiday del')
            <button
              type="button"
              class="btn btn-sm btn-outline-danger"
              data-id="${r.id ?? ''}"
              onclick="deleteHoliday(this)">
              <i class="fas fa-trash"></i>
            </button>
            @endcan

            @cannot('transother holiday upd')
            @cannot('transother holiday del')
            <span class="text-muted small">No Access</span>
            @endcannot
            @endcannot
          </div>
        `;

        return [
          idx + 1,
          holidayType,
          escapeHtml(r.description ?? ''),
          escapeHtml(r.branch ?? ''),
          escapeHtml(r.date ?? ''),
          actions,
          r.id ?? '',
          r.branchis ?? 0,
          r.type ?? '',
          r.raw_date ?? ''
        ];
      });

      holidayDT.clear().rows.add(rows).draw(false);
      holidayDT.columns.adjust().draw(false);
    },
    errorCallback: function() {
      holidayDT.clear().draw(false);
      Swal.fire('Error','Unable to load holidays.','error');
    }
  });
}

// ===============================
// MODAL OPEN
// ===============================
function openHolidayModal(isEdit = false) {
  resetHolidayModal();

  $('#holidayModalTitle').text(isEdit ? 'Edit Holiday' : 'Add Holiday');
  $('#holidaySaveBtn')
    .html(isEdit
      ? '<i class="bi bi-save me-1"></i> Update Holiday'
      : '<i class="bi bi-save me-1"></i> Save Holiday'
    )
    .off('click')
    .on('click', isEdit ? updateHoliday : saveHoliday);

  loadBranchesForHolidayModal(function () {
    new bootstrap.Modal(document.getElementById('holidayModal')).show();
  });
}

function resetHolidayModal() {
  $('#holidayForm')[0].reset();
  $('#h_id').val('');

  if($.fn.select2){
    $('#h_type').val('').trigger('change.select2');
    $('#h_branch').val('0').trigger('change.select2');
  }else{
    $('#h_type').val('');
    $('#h_branch').val('0');
  }
}

function loadBranchesForHolidayModal(callback = null) {
  ajaxRequest({
    method:'GET',
    url:"{{ route('transaction.holiday.branch-list') }}",
    successCallback:function(res){
      const select = $('#h_branch');
      select.find('option:not([value="0"])').remove();

      (res.data || []).forEach(function (b) {
        select.append(`<option value="${b.id}">${escapeHtml(b.name)}</option>`);
      });

      if($.fn.select2){
        select.trigger('change.select2');
      }

      if(typeof callback === 'function'){
        callback();
      }
    },
    errorCallback:function(){
      Swal.fire('Error','Failed to load branches.','error');
    }
  });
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
        Object.values(xhr.responseJSON.errors || {}).forEach(function (arr) {
          msg += arr[0] + '<br>';
        });
        Swal.fire('Validation Error', msg, 'error');
      } else {
        Swal.fire('Error', xhr.responseJSON?.message ?? 'Failed to add holiday.', 'error');
      }
    }
  });
}

// ===============================
// EDIT HOLIDAY
// ===============================
function editHoliday(btn) {
  const id = $(btn).data('id');
  if (!id) {
    Swal.fire('Error','No holiday selected to update.','error');
    return;
  }

  const rowData = holidayDT.row($(btn).closest('tr')).data();
  if(!rowData){
    Swal.fire('Error','Holiday row not found.','error');
    return;
  }

  const description = rowData[2];
  const branchId = rowData[7];
  const type = rowData[8];
  const rawDate = rowData[9];

  resetHolidayModal();

  loadBranchesForHolidayModal(function () {
    $('#h_id').val(id);
    $('#h_desc').val($('<div>').html(description).text());
    $('#h_date').val(rawDate);

    if($.fn.select2){
      $('#h_type').val(String(type)).trigger('change.select2');
      $('#h_branch').val(String(branchId)).trigger('change.select2');
    }else{
      $('#h_type').val(String(type));
      $('#h_branch').val(String(branchId));
    }

    $('#holidayModalTitle').text('Edit Holiday');
    $('#holidaySaveBtn')
      .html('<i class="bi bi-save me-1"></i> Update Holiday')
      .off('click')
      .on('click', updateHoliday);

    new bootstrap.Modal(document.getElementById('holidayModal')).show();
  });
}

// ===============================
// UPDATE HOLIDAY
// ===============================
function updateHoliday() {
  const id = parseInt($('#h_id').val(), 10);

  if (isNaN(id)) {
    Swal.fire('Error','No holiday selected to update.','error');
    return;
  }

  const payload = {
    id: id,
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
        Object.values(xhr.responseJSON.errors || {}).forEach(function (arr) {
          msg += arr[0] + '<br>';
        });
        Swal.fire('Validation Error', msg, 'error');
      } else {
        Swal.fire('Error', xhr.responseJSON?.message ?? 'Failed to update holiday.', 'error');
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

  const id = rowData[6];

  Swal.fire({
    title: 'Delete Holiday?',
    text: 'This action cannot be undone.',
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
        data: {
          _token: "{{ csrf_token() }}",
          id: id
        },
        successCallback: function(res) {
          Swal.fire('Deleted', res.message ?? 'Holiday deleted.', 'success');
          loadHoliday();
        },
        errorCallback: function(xhr) {
          Swal.fire('Error', xhr.responseJSON?.message ?? 'Failed to delete holiday.', 'error');
        }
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
@endpush