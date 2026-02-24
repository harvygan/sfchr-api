@extends('layouts.app')

@section('title', 'Birthday of the Month')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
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

      <div class="d-flex gap-2 bom-actions">
        <button class="btn btn-primary" id="btnFind" type="button">
          <i class="bi bi-search"></i> Find
        </button>
        <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
        <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR  --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-center">

        {{-- Month --}}
        <div class="col-lg-3 col-md-4">
          <label class="form-label fw-semibold mb-1">Month</label>
          <select class="form-select" id="filterMonth">
            <option value="01">January</option>
            <option value="02" selected>February</option>
            <option value="03">March</option>
            <option value="04">April</option>
            <option value="05">May</option>
            <option value="06">June</option>
            <option value="07">July</option>
            <option value="08">August</option>
            <option value="09">September</option>
            <option value="10">October</option>
            <option value="11">November</option>
            <option value="12">December</option>
          </select>
        </div>

        {{-- Branch --}}
        <div class="col-lg-4 col-md-4">
          <label class="form-label fw-semibold mb-1">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            <option>Alicia Branch</option>
            <option>Bambang Branch</option>
            <option>Cabagan Branch</option>
            <option>Cabatuan Branch</option>
            <option>Camalaniugan Branch</option>
            <option>Cauayan Branch</option>
            <option>Cordon Branch</option>
            <option>Corporate Office</option>
            <option>Echague Branch</option>
            <option>Ilagan Branch</option>
            <option>Luna Branch Lite</option>
            <option>Ramon Branch</option>
            <option>Reina Mercedes Branch Lite</option>
            <option>Roxas Branch</option>
            <option>San Manuel Branch</option>
            <option>San Mateo Branch</option>
            <option>Santiago Branch</option>
            <option>Solano Branch</option>
            <option>Tuguegarao Branch</option>
            <option>Tumauini Branch</option>
          </select>
        </div>

        {{-- Department --}}
        <div class="col-lg-5 col-md-4">
          <label class="form-label fw-semibold mb-1">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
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
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets:[4], className:'text-end' }
    ]
  });

  // optional: set default month to current month
  try{
    const m = String(new Date().getMonth()+1).padStart(2,'0');
    $('#filterMonth').val(m);
  }catch(e){}

  $('#btnFind').on('click', loadBirthdays);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect Birthday export route here'));

  loadDepartments();
  loadBirthdays();

  function loadDepartments(){
    ajaxRequest({
      method: 'GET',
      url: '/report/birthday/departments', // change to your real route
      successCallback: function(res){
        const deps = res.data || [];
        const d = $('#filterDepartment').empty().append('<option value="">All Department</option>');
        deps.forEach(x => d.append(`<option value="${x.id ?? x.name}">${x.name ?? x}</option>`));
      },
      errorCallback: function(){ /* keep default */ }
    });
  }

  function loadBirthdays(){
    ajaxRequest({
      method: 'GET',
      url: '/report/birthday-month/list', // change to your real route
      data: {
        month: $('#filterMonth').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val()
      },
      successCallback: function(res){
        render(res.data || []);
      },
      errorCallback: function(){
        render([]);
      }
    });
  }

  function calcAge(dob){
    // dob expected like YYYY-MM-DD (best). If empty, return ''
    if(!dob) return '';
    const d = new Date(dob);
    if(isNaN(d.getTime())) return '';
    const today = new Date();
    let age = today.getFullYear() - d.getFullYear();
    const m = today.getMonth() - d.getMonth();
    if(m < 0 || (m === 0 && today.getDate() < d.getDate())) age--;
    return age;
  }

  function render(rows){
    table.clear();

    rows.forEach((r, i) => {
      const dob = r.date_of_birth ?? r.birthdate ?? '';
      const age = r.age ?? calcAge(dob);

      table.row.add([
        i + 1,
        r.dtr_id ?? r.employee_id ?? r.id_number ?? '',
        r.employee_name ?? r.name ?? '',
        dob,
        age
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
