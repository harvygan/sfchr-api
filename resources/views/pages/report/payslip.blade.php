@extends('layouts.app')

@section('title', 'Payslip')

@section('content')

<div class="tab-pane fade show active" id="dtr_monthly_schedule" role="tabpanel">

  <!-- FILTER BAR -->
  <div class="card shadow-sm border-0 rounded-3 mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-end">

        <!-- Branch -->
        <div class="col-md-3">
          <label class="form-label fw-semibold mb-1">Branch</label>
          <select class="form-select" id="filterBranch" name="branch_id">
            <option value="">-- All Branch --</option>
          </select>
        </div>

        <!-- Department -->
        <div class="col-md-3">
          <label class="form-label fw-semibold mb-1">Department</label>
          <select class="form-select" id="filterDepartment" name="department_id">
            <option value="">-- All Department --</option>
          </select>
        </div>

        <!-- Monthly -->
        <div class="col-md-2">
          <label class="form-label fw-semibold mb-1">Monthly</label>
          <select class="form-select" id="filterMonth" name="month">
            <option value="01">January</option>
            <option value="02">February</option>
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

        <!-- On Hold -->
        <div class="col-md-2">
          <label class="form-label fw-semibold mb-1">On Hold</label>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="filterOnHold">
            <label class="form-check-label" for="filterOnHold">Yes</label>
          </div>
        </div>

        <!-- Buttons -->
        <div class="col-md-2 d-flex gap-2 justify-content-end">
          <button class="btn btn-primary w-100" id="btnView">
            <i class="bi bi-search me-1"></i> View
          </button>
          <button class="btn btn-success w-100" id="btnPrint">
            <i class="bi bi-printer me-1"></i> Print
          </button>
          <button class="btn btn-warning w-100" id="btnDownload">
            <i class="bi bi-download me-1"></i> Download
          </button>
        </div>

      </div>
    </div>
  </div>

  <!-- TABLE -->
  <div class="card shadow-sm border-0 rounded-3">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-semibold mb-0">DTR Monthly Schedule</h5>
        <button class="btn btn-primary btn-sm" id="btnNew">
          <i class="bi bi-plus-lg me-1"></i> New
        </button>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="dtrMonthlyTable">
          <thead class="table-light">
            <tr>
              <th width="80">No.</th>
              <th>Name</th>
              <th width="180">Branch</th>
              <th width="180">Department</th>
              <th width="140">Status</th>
              <th width="200">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>


<script>
$(document).ready(function () {

  const dtrTable = $('#dtrMonthlyTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true
  });

  loadFilters();
  loadDtrMonthly();

  $('#btnView').on('click', function () {
    loadDtrMonthly();
  });

  $('#btnPrint').on('click', function () {
    window.print();
  });

  $('#btnDownload').on('click', function () {
    alert('Download clicked (connect export route)');
  });

  function loadFilters(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/filters',
      data: null,
      successCallback: function(res){

        const branches = res.data?.branches ?? [];
        const depts = res.data?.departments ?? [];

        const $b = $('#filterBranch');
        $b.empty().append('<option value="">-- All Branch --</option>');
        branches.forEach(x => {
          $b.append(`<option value="${x.id}">${x.name}</option>`);
        });

        const $d = $('#filterDepartment');
        $d.empty().append('<option value="">-- All Department --</option>');
        depts.forEach(x => {
          $d.append(`<option value="${x.id}">${x.name}</option>`);
        });
      }
    });
  }

  function loadDtrMonthly(){
    const filters = {
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    };

    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/monthly',
      data: filters,
      successCallback: function(res){
        renderTable(res.data || []);
      }
    });
  }

  function renderTable(rows){
    dtrTable.clear();

    rows.forEach((row, i) => {
      dtrTable.row.add([
        i + 1,
        row.employee_name ?? '',
        row.branch_name ?? '',
        row.department_name ?? '',
        row.status ?? '',
        `
          <button class="btn btn-sm btn-outline-primary me-1" onclick="viewRow(${row.id})">
            <i class="bi bi-eye"></i>
          </button>
          <button class="btn btn-sm btn-outline-danger" onclick="deleteRow(${row.id})">
            <i class="bi bi-trash"></i>
          </button>
        `
      ]);
    });

    dtrTable.draw();
  }

});

function viewRow(id){
  console.log('view', id);
}

function deleteRow(id){
  console.log('delete', id);
}
</script>

@endsection
