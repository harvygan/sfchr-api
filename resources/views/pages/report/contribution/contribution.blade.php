@extends('layouts.app')

@section('title', 'Contribution')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #contribution .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #contributionSearch{ height:38px; }

  /* stop DataTables wrapper from causing spill */
  #contribution .dataTables_wrapper,
  #contribution .dataTables_scroll,
  #contribution .dataTables_scrollBody{
    width: 100% !important;
  }

  /* IMPORTANT: let OUR wrapper handle scroll */
  #contribution .dataTables_scrollBody{
    overflow: visible !important;
  }

  #contributionTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #contributionTable th, #contributionTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Employee style) ===== */
  .contrib-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;

    /* ✅ allow tiny button to sit top-right */
    position: relative;
    padding-top: 22px; /* space so it won't overlap labels */
  }
  .contrib-filters .form-select,
  .contrib-filters .form-control{
    height:38px;
  }


  /* place button at top-right of filter box */
  .contrib-reset-wrap{
    position:absolute;
    top:6px;
    right:8px;
    z-index:2;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="contribution" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Contribution</h5>
        <small class="text-muted">Generate contribution reports by branch, department, period, and cut-off.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="contributionSearch" class="form-control form-control-sm"
               placeholder="Search employees..." style="width:260px;">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        {{-- ✅ removed reset from header --}}
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Employee-style) -->
      <div class="contrib-filters">

        <!-- ✅ SUPER TINY clockwise reset button (top-right of filter only) -->
        <div class="contrib-reset-wrap">
          <button class="btn btn-light border btn-reset-tiny"
                  id="btnReset"
                  type="button"
                  title="Reset Filters">
            <i class="bi bi-arrow-counterclockwise"></i>
          </button>
        </div>

        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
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

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="1">1st of the Month</option>
              <option value="15" selected>15th of the Month</option>
              <option value="30">End of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <!-- Table (Employee structure: responsive + table-scroll) -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="contributionTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="60">No.</th>
                <th width="160">ID Number</th>
                <th>Name</th>
                <th width="180" class="text-end">Withholding Tax</th>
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

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };
  const money = (v) => toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const s2 = { width: 'resolve', dropdownAutoWidth: false };

  $('#filterBranch').select2({ ...s2, placeholder: 'All Branch', allowClear: true });
  $('#filterDepartment').select2({ ...s2, placeholder: 'All Department', allowClear: true });
  $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
  $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
  $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });

  const table = $('#contributionTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets: [3], className:'text-end', render: d => money(d) }
    ],
    drawCallback: function(){
      $('#contributionTable tbody tr.total-row').remove();

      const api = this.api();
      const sum = api.column(3,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);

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

  // ✅ header search (employee pattern)
  $('#contributionSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // ✅ AUTO reload on filter change (NO View button)
  $('#filterBranch, #filterDepartment, #filterMonth, #filterYear, #filterCutoff')
    .on('change', loadContribution);

  // Download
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

  // ✅ Reset (tiny button in filter)
  $('#btnReset').on('click', () => {
    $('#filterBranch').val('').trigger('change.select2');
    $('#filterDepartment').val('').trigger('change.select2');
    $('#filterMonth').val('01').trigger('change.select2');
    $('#filterYear').val('{{ now()->year }}').trigger('change.select2');
    $('#filterCutoff').val('15').trigger('change.select2');

    $('#contributionSearch').val('');
    table.search('').draw();
    loadContribution();
  });

  // initial load
  loadContribution();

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
      successCallback: (r) => render(r.data || []),
      errorCallback: () => render([])
    });
  }

  function render(rows){
    table.clear();

    rows.forEach((r,i)=>{
      table.row.add([
        i+1,
        r.id_number ?? '',
        r.employee_name ?? '',
        toNum(r.total ?? r.withholding_tax ?? 0)  // ✅ supports either field name
      ]);
    });

    table.draw();
  }

});
</script>
@endpush