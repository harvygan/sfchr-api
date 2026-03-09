@extends('layouts.app')

@section('title', 'Birthday of the Month')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #bomSearch{
    width:280px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="birthday_month" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Birthday of the Month</h5>
        <small class="text-muted">View employees celebrating birthdays.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="bomSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-4">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              <option value="">All Month</option>
              @foreach([
                1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
              ] as $k=>$m)
                <option value="{{ $k }}">{{ $m }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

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

  function debounce(fn, delay=350){
    let t;
    return function(){
      clearTimeout(t);
      const args = arguments;
      const ctx = this;
      t = setTimeout(() => fn.apply(ctx, args), delay);
    }
  }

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
    ],
    language: {
      emptyTable: 'No birthday celebrants found.'
    }
  });

  const s2 = { width:'resolve', dropdownAutoWidth:false };
  if($.fn.select2){
    $('#filterMonth').select2({ ...s2, placeholder:'All Month', allowClear:true });
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
  }

  $('#bomSearch').on('keyup', debounce(function(){
    loadBirthdays();
  }, 300));

  const autoReload = debounce(loadBirthdays, 300);
  $('#filterMonth, #filterBranch, #filterDepartment').on('change', autoReload);

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function() {
    const params = new URLSearchParams({
      month: $('#filterMonth').val() || '',
      branch: $('#filterBranch').val() || '',
      department: $('#filterDepartment').val() || '',
      employee: $('#bomSearch').val() || ''
    });

    window.location.href =
      `{{ route('report.employee.BirthdayOfTheMonth.download') }}?${params.toString()}`;
  });

  loadBirthdays();

  function loadBirthdays() {
    ajaxRequest({
      method: 'GET',
      url: `{{ route('report.employee.BirthdayOfTheMonth.list') }}`,
      data: {
        month: $('#filterMonth').val() || null,
        branch: $('#filterBranch').val() || null,
        department: $('#filterDepartment').val() || null,
        employee: $('#bomSearch').val() || null
      },
      successCallback: function(res) {
        renderTable(res.data || []);
      },
      errorCallback: function(xhr) {
        console.error(xhr);
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((r, i) => {

      const dob   = r.bdate ?? '';
      const dtrId = r.dtrid ?? '';
      const fname = r.fname ?? '';
      const lname = r.lname ?? '';
      const name  = `${lname}, ${fname}`.replace(/^,\s*/,'').trim();
      const age   = r.age ?? '';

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