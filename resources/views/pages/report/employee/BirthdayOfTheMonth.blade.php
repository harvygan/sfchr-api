@extends('layouts.app')

@section('title', 'Birthday of the Month')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .bom-actions .btn{
    height: 38px;
    padding: 0 14px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  .dataTables_wrapper .dataTables_paginate .paginate_button{
    padding: .25rem .6rem !important;
    margin-left: .15rem !important;
    border-radius: .4rem !important;
  }

  .dataTables_wrapper .dataTables_paginate .paginate_button.current{
    background: #0d6efd !important;
    color: #fff !important;
    border: 1px solid #0d6efd !important;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="birthday_month" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Birthday of the Month</h4>
        <small class="text-muted">View employees celebrating birthdays for the selected month.</small>
      </div>

      <div class="d-flex gap-2 leave-actions">
        <button class="btn btn-primary" id="btnView" type="button">
          <i class="bi bi-search"></i> Search
        </button>
        <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
        <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-center">

        {{-- Month --}}
        <div class="col-lg-2 col-md-4">
          <label class="form-label fw-semibold mb-1">Month</label>
          <select class="form-select" id="filterMonth">
            <option value="1">January</option>
            <option value="2">February</option>
            <option value="3">March</option>
            <option value="4">April</option>
            <option value="5">May</option>
            <option value="6">June</option>
            <option value="7">July</option>
            <option value="8">August</option>
            <option value="9">September</option>
            <option value="10">October</option>
            <option value="11">November</option>
            <option value="12">December</option>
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

        {{-- Employee --}}
        <div class="col-lg-4 col-md-12">
          <label class="form-label fw-semibold mb-1">Employee</label>
          <div class="input-group">
            <input type="text" class="form-control" id="filterEmployee" placeholder="Type name">
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="birthdayMonthTable">
          <thead class="table-light">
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
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const table = $('#birthdayMonthTable').DataTable({
    processing: true,
    paging: true,
    searching: false, // filter handled via inputs
    ordering: false,
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets:[4], className:'text-end' }
    ]
  });

  // Set default month to current month
  const currentMonth = String(new Date().getMonth() + 1).padStart(2,'0');
  $('#filterMonth').val(currentMonth);

  // Load initial data
  loadBirthdays();

  // Event bindings
  $('#btnSearch, #btnEmployeeSearch').on('click', loadBirthdays);
  $('#filterMonth, #filterBranch, #filterDepartment').on('change', loadBirthdays);
  $('#filterEmployee').on('keypress', function(e){
    if(e.which === 13) loadBirthdays();
  });

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function() {
    const params = new URLSearchParams({
        month: $('#filterMonth').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
        employee: $('#filterEmployee').val()
    });

    // Use Laravel's route() helper in Blade to get the correct URL
    window.location.href = `{{ route('report.employee-birthday-of-the-month.download') }}?${params.toString()}`;
  });


  // AJAX loader function
  function loadBirthdays() {
      const params = {
          month: $('#filterMonth').val() || null,
          branch: $('#filterBranch').val() || null,
          department: $('#filterDepartment').val() || null,
          employee: $('#filterEmployee').val() || null
      };

      ajaxRequest({
          method: 'GET',
          url: '/report/employee-birthday-of-the-month/list', // match your route
          data: params,
          successCallback: function(res) {
              renderTable(res.data || []);
          },
          errorCallback: function() {
              renderTable([]);
          }
      });
  }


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

function renderTable(rows){
    table.clear();

    rows.forEach((r, i) => {
        const dob = r.bday ?? '';
        const fname = r.fname ?? '';
        const lname = r.lname ?? '';
        const name = `${fname} ${lname}`.trim();
        const dtrId = r.dtrid ?? r.id ?? '';

        // Skip row if critical data is missing
        if (!dob || !fname || !lname || !dtrId) return;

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
