@extends('layouts.app')

@section('title', 'DTR Post - Salary Overtime')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active">

  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1 text-uppercase">DTR POST - SALARY OVERTIME</h4>
        <small class="text-muted">
          Select post period and cutoff, then view, download, or print overtime list.
        </small>
      </div>

      <div class="d-flex gap-2">
        <button class="btn btn-primary" id="btnView">
          <i class="bi bi-search"></i> View
        </button>

        <button class="btn btn-warning fw-semibold" id="btnDownload">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success fw-semibold" id="btnPrint">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER --}}
  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-center">

        <div class="col-lg-2">
          <label class="form-label fw-semibold">Post Period</label>
        </div>

        {{-- MONTH 1-12 --}}
        <div class="col-lg-2">
          <select class="form-select" id="filterMonth">
            @for($m = 1; $m <= 12; $m++)
              <option value="{{ $m }}">{{ date('F', mktime(0,0,0,$m,1)) }}</option>
            @endfor
          </select>
        </div>

        {{-- YEAR --}}
        <div class="col-lg-2">
          @php $currentYear = now()->year; @endphp
          <select class="form-select" id="filterYear">
            @for($year = $currentYear; $year >= $currentYear - 10; $year--)
              <option value="{{ $year }}">{{ $year }}</option>
            @endfor
          </select>
        </div>

        {{-- CUTOFF --}}
        <div class="col-lg-3">
          <select class="form-select" id="filterCutoff">
            <option value="1">1st of the Month</option>
            <option value="15">15th of the Month</option>
            <option value="30" selected>30th of the Month</option>
          </select>
        </div>

        <div class="col-lg-3 text-end">
          <button class="btn btn-outline-secondary btn-sm" id="btnReset">
            Reset
          </button>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="overtimeTable">
          <thead class="table-light">
            <tr>
              <th width="80">No.</th>
              <th>Name</th>
              <th width="200" class="text-end">Amount</th>
              <th width="200">Benefits</th>
              <th width="140">Action</th>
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

  const table = $('#overtimeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
  });

  function loadOvertime() {

    $.ajax({
      url: "{{ route('report.dtr-post-overtime-salary.list') }}",
      method: "GET",
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
      },
      success: function (res) {
        table.clear();

        if (res.data && res.data.length > 0) {
          res.data.forEach((row, index) => {
            table.row.add([
              index + 1,
              row.employee_name ?? '',
              parseFloat(row.amount ?? 0).toLocaleString(undefined,{minimumFractionDigits:2}),
              row.benefit_name ?? 'Overtime',
              `
              <button class="btn btn-sm btn-warning" onclick="editOvertime(${row.id})">
                <i class="bi bi-pencil"></i>
              </button>
              <button class="btn btn-sm btn-danger" onclick="deleteOvertime(${row.id})">
                <i class="bi bi-trash"></i>
              </button>
              `
            ]);
          });
        }

        table.draw();
      }
    });
  }

  // VIEW
  $('#btnView').click(loadOvertime);

  // PRINT
  $('#btnPrint').click(() => window.print());

  // DOWNLOAD (ONLY IF FILTER HAS VALUE)
  $('#btnDownload').click(function(){

    const month  = $('#filterMonth').val();
    const year   = $('#filterYear').val();
    const cutoff = $('#filterCutoff').val();

    if (!month || !year || !cutoff) {
      alert('Please select filters first.');
      return;
    }

    const params = new URLSearchParams({
      month: month,
      year: year,
      cutoff: cutoff
    });

    window.location.href =
      "{{ route('report.dtr-post-overtime-salary.download') }}?" + params.toString();
  });

  // RESET
  $('#btnReset').click(function(){
    $('#filterMonth').val('1');
    $('#filterYear').val('{{ now()->year }}');
    $('#filterCutoff').val('30');
    loadOvertime();
  });

  loadOvertime();
});

function editOvertime(id){
  console.log('Edit', id);
}

function deleteOvertime(id){
  console.log('Delete', id);
}
</script>
@endpush
