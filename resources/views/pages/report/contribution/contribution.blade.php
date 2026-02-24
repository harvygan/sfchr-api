@extends('layouts.app')

@section('title', 'Contribution')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="contribution" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Contribution</h4>
        <small class="text-muted">
          Generate contribution reports by branch, department, period, and cut-off.
        </small>
      </div>

      {{-- ACTION BUTTONS --}}
      <div class="d-flex gap-2">
        <button class="btn btn-primary" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>
        <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>
  </div>

  {{-- FILTERS --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="fw-semibold">
          Filter Contribution
          <span class="text-muted small ms-1">Choose scope and reporting period</span>
        </div>
        <button class="btn btn-sm btn-outline-secondary" id="btnReset">
          <i class="bi bi-arrow-counterclockwise"></i> Reset
        </button>
      </div>

      <div class="row g-3 align-items-end">

        {{-- Branch --}}
        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            @foreach($branches as $branch)
              <option value="{{ $branch->id }}">{{ $branch->name }}</option>
            @endforeach
          </select>
        </div>

        {{-- Department --}}
        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
            @foreach($departments as $department)
              <option value="{{ $department->id }}">{{ $department->name }}</option>
            @endforeach
          </select>
        </div>

        {{-- Month + Year --}}
        <div class="col-lg-6 col-md-6">
          <label class="form-label fw-semibold">Monthly Period</label>
          <div class="d-flex gap-2">
            <select class="form-select" id="filterMonth">
              @for($m=1;$m<=12;$m++)
                <option value="{{ str_pad($m,2,'0',STR_PAD_LEFT) }}">
                  {{ DateTime::createFromFormat('!m',$m)->format('F') }}
                </option>
              @endfor
            </select>

            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear">
              @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>
        </div>

        {{-- Cutoff --}}
        <div class="col-lg-6 col-md-6">
          <label class="form-label fw-semibold">Cutoff</label>
          <select class="form-select" id="filterCutoff">
            <option value="1">1st of the Month</option>
            <option value="15" selected>15th of the Month</option>
            <option value="30">End of the Month</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-semibold mb-0">Contribution List</h6>
        <span class="text-muted small">Use search or filters to find employees</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="contributionTable">
          <thead class="table-light">
            <tr>
              <th width="60">No.</th>
              <th width="160">ID Number</th>
              <th>Name</th>
              <th width="140" class="text-end">WithHolding Tax</th>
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

  const toNum = v => isNaN(v = Number(v)) ? 0 : v;
  const money = v => toNum(v).toLocaleString(undefined,{minimumFractionDigits:2});

  const table = $('#contributionTable').DataTable({
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: [3], className:'text-end', render: d => money(d) }
    ],
    footerCallback: function () {
      const api = this.api();
      const sum = api.column(3,{page:'current'}).data()
                  .reduce((a,b)=>toNum(a)+toNum(b),0);

      $('#contributionTable tbody tr.total-row').remove();
      $(api.table().body()).append(`
        <tr class="total-row fw-bold">
          <td></td>
          <td></td>
          <td class="text-center">TOTAL</td>
          <td class="text-end">${money(sum)}</td>
        </tr>
      `);
    }
  });

  loadContribution();

  $('#btnView').on('click', loadContribution);

  $('#btnDownload').on('click', function () {
    const params = $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val()
    });
    window.location = '/report/contribution/download?' + params;
  });

  $('#btnReset').on('click', () => {
    $('#filterBranch').val('');
    $('#filterDepartment').val('');
    $('#filterMonth').val('01');
    $('#filterYear').val('{{ now()->year }}');
    $('#filterCutoff').val('15');
    loadContribution();
  });

  function loadContribution(){
    ajaxRequest({
      method:'GET',
      url:'/report/contribution/list',
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val()
      },
      successCallback:r=>render(r.data||[]),
      errorCallback:()=>render([])
    });
  }

  function render(rows){
    table.clear();
    rows.forEach((r,i)=>{
      const total = toNum(r.total); // assumes API sends a 'total' field
      table.row.add([
        i+1,
        r.id_number ?? '',
        r.employee_name ?? '',
        total
      ]);
    });
    table.draw();
  }

});
</script>
@endpush
