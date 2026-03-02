@extends('layouts.app')

@section('title', 'Birthday of the Month')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #birthday_month .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #bomSearch{ height:38px; }

  /* ===== Filters block (Employee style) ===== */
  .bom-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .bom-filters .form-select,
  .bom-filters .form-control{
    height:38px;
  }

  /* Prevent DataTables from forcing scroll wrappers */
  #birthday_month .dataTables_wrapper,
  #birthday_month .dataTables_scroll,
  #birthday_month .dataTables_scrollBody{
    width:100% !important;
  }
  #birthday_month .dataTables_scrollBody{
    overflow: visible !important;
  }
  #birthdayMonthTable{
    width:100% !important;
    margin:0 !important;
  }
  #birthdayMonthTable th, #birthdayMonthTable td{
    white-space: nowrap;
    vertical-align: middle;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="birthday_month" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Birthday of the Month</h5>
        <small class="text-muted">View employees celebrating birthdays for the selected month.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="bomSearch" class="form-control form-control-sm"
               placeholder="Search employee..." style="width:280px;">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Employee-style) -->
      <div class="bom-filters">
        <div class="row g-3 align-items-end">

          {{-- Month --}}
          <div class="col-lg-2 col-md-4">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              @foreach([
                1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
              ] as $k=>$m)
                <option value="{{ $k }}">{{ $m }}</option>
              @endforeach
            </select>
          </div>

          {{-- Branch --}}
          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          {{-- Department --}}
          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="birthdayMonthTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th width="160">DTR ID</th>
                <th>Name</th>
                <th width="180">Date of Birth</th>
                <th width="120" class="text-end">Age</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  // ---------- helpers ----------
  function calcAge(dob){
    if(!dob) return '';
    const b = new Date(dob);
    if(isNaN(b.getTime())) return '';
    const today = new Date();
    let age = today.getFullYear() - b.getFullYear();
    const m = today.getMonth() - b.getMonth();
    if(m < 0 || (m === 0 && today.getDate() < b.getDate())) age--;
    return age;
  }

  function debounce(fn, delay=350){
    let t;
    return function(){
      clearTimeout(t);
      const args = arguments;
      t = setTimeout(()=>fn.apply(this,args), delay);
    }
  }

  // ---------- datatable ----------
  const table = $('#birthdayMonthTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets:[4], className:'text-end' }
    ]
  });

  // default month to current month
  try{
    const d = new Date();
    $('#filterMonth').val(String(d.getMonth()+1));
  }catch(e){}

  // ✅ Select2 for filters (safe)
  const s2 = { width:'resolve', dropdownAutoWidth:false };
  if($.fn.select2){
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
  }

  // header search only
  $('#bomSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // auto reload on filter change
  const autoReload = debounce(loadBirthdays, 300);
  $('#filterMonth, #filterBranch, #filterDepartment').on('change', autoReload);

  // print
  $('#btnPrint').on('click', () => window.print());

  // download
  $('#btnDownload').on('click', function() {
    const params = new URLSearchParams({
      month: $('#filterMonth').val(),
      branch: $('#filterBranch').val(),
      department: $('#filterDepartment').val()
    });

    window.location.href =
      `{{ route('report.employee.BirthdayOfTheMonth.download') }}?${params.toString()}`;
  });

  // initial load
  loadBirthdays();

  function loadBirthdays() {
    ajaxRequest({
      method: 'GET',
      url: '/report/employee-birthday-of-the-month/list',
      data: {
        month: $('#filterMonth').val() || null,
        branch: $('#filterBranch').val() || null,
        department: $('#filterDepartment').val() || null
      },
      successCallback: function(res) {
        renderTable(res.data || []);
      },
      errorCallback: function() {
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((r, i) => {
      const dob  = r.bday ?? '';
      const dtrId = r.dtrid ?? r.dtr_id ?? r.id ?? '';
      const fname = r.fname ?? '';
      const lname = r.lname ?? '';
      const name = `${lname}, ${fname}`.replace(/^,\s*/,'').trim();

      const age = r.age ?? calcAge(dob);

      table.row.add([
        i + 1,
        dtrId,
        name,
        dob,
        age
      ]);
    });

    table.draw();
  }

});
</script>
@endpush