@extends('layouts.app')

@section('title', 'Employees Deduction (Leave)')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #leaveSearch{
    width:260px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employee_deduction_leave" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employees Deduction (Leave)</h5>
        <small class="text-muted">Filter by post period. Results update automatically.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="leaveSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search name...">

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

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              <option value="" selected>All Month</option>
              @foreach([
                '01'=>'January','02'=>'February','03'=>'March','04'=>'April',
                '05'=>'May','06'=>'June','07'=>'July','08'=>'August',
                '09'=>'September','10'=>'October','11'=>'November','12'=>'December'
              ] as $val=>$label)
                <option value="{{ $val }}">{{ $label }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-2">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="filterYear">
              <option value="" selected>All Year</option>
              @php $currentYear = now()->year; @endphp
              @for($y = $currentYear; $y >= $currentYear - 12; $y--)
                <option value="{{ $y }}">{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="" selected>All Cutoff</option>
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="leaveDeductionTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="160" class="text-center">No. of Days</th>
                <th>Remarks</th>
                <th width="220" class="text-end">Computation</th>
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
      t = setTimeout(() => fn.apply(this,args), delay);
    }
  }

  const table = $('#leaveDeductionTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    scrollX: false,
    dom:
      "<'dt-scroll'tr>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    columnDefs: [
      { targets:[2], className:'text-center' },
      { targets:[4], className:'text-end' }
    ],
    language: {
      emptyTable: 'No deduction leave records found.'
    }
  });

  const s2 = { width:'resolve', dropdownAutoWidth:false };
  if($.fn.select2){
    $('#filterMonth').select2({ ...s2, placeholder:'All Month', allowClear:true });
    $('#filterYear').select2({ ...s2, placeholder:'All Year', allowClear:true });
    $('#filterCutoff').select2({ ...s2, placeholder:'All Cutoff', allowClear:true });
  }

  $('#leaveSearch').on('keyup', debounce(function(){
    loadLeaveDeductions();
  }, 300));

  const autoReload = debounce(loadLeaveDeductions, 300);
  $('#filterMonth, #filterYear, #filterCutoff').on('change', autoReload);

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    const params = new URLSearchParams({
      month: $('#filterMonth').val() || '',
      year: $('#filterYear').val() || '',
      cutoff: $('#filterCutoff').val() || '',
      search: $('#leaveSearch').val() || ''
    });

    window.location.href =
      `{{ route('report.employee.DeductionLeave.download') }}?${params.toString()}`;
  });

  loadLeaveDeductions();

  function loadLeaveDeductions(){
    ajaxRequest({
      method: 'GET',
      url: `{{ route('report.employee.DeductionLeave.list') }}`,
      data: {
        month: $('#filterMonth').val() || '',
        year: $('#filterYear').val() || '',
        cutoff: $('#filterCutoff').val() || '',
        search: $('#leaveSearch').val() || ''
      },
      successCallback: function(res){
        renderTable(res.data || []);
      },
      errorCallback: function(xhr){
        console.error(xhr);
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((r, i) => {
      table.row.add([
        i + 1,
        r.employee_name ?? '',
        r.no_of_days ?? '',
        r.remarks ?? '',
        r.computation ?? ''
      ]);
    });

    table.draw();

    const kw = $('#leaveSearch').val();
    if (kw) {
      table.search(kw).draw(false);
    }
  }

});
</script>
@endpush