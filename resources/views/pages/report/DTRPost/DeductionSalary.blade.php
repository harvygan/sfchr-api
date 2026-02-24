@extends('layouts.app')

@section('title', 'DTR Post - Salary Deduction')

@push('styles')

<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_salary_deduction" role="tabpanel">

        {{-- HEADER --}}
        <div class="payslip-header mb-3">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        
            {{-- Title --}}
            <div>
              <h4 class="fw-bold mb-1 text-uppercase">DTR POST - Salary Deduction</h4>
              <small class="text-muted">
          Select post period then view, download, or print salary deduction details.
        </small>
            </div>
        
            {{-- Buttons --}}
            <div class="d-flex gap-2 deduction-actions">
              <button class="btn btn-primary" id="btnView" type="button">
                <i class="bi bi-search"></i> View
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

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">Post Period</label>
        </div>

        {{-- Month --}}
        <div class="col-lg-2 col-md-3">
          <select class="form-select" id="filterMonth">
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

        {{-- Year --}}
        <div class="col-lg-2 col-md-2">
            @php
                $currentYear = now()->year;
            @endphp
            <select class="form-select" id="filterYear" name="year">
                @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                    <option value="{{ $year }}">{{ $year }}</option>
                @endfor
            </select>
        </div>

        {{-- Cutoff --}}
        <div class="col-lg-3 col-md-4">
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

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="deductionTable">
          <thead class="table-light">
            <tr>
              <th width="80">No.</th>
              <th>Name</th>
              <th width="220">Amount</th>
              <th>Deduction</th>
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

  const table = $('#deductionTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: [2], className: 'text-end' }
    ]
  });

  // optional: set to current month/year
  try {
    const d = new Date();
    $('#filterMonth').val(String(d.getMonth() + 1).padStart(2,'0'));
    $('#filterYear').val(String(d.getFullYear()));
  } catch(e){}

  $('#btnView').on('click', loadDeductions);
  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    window.location = '/report/dtr-post-deduction-salary/download?' + $.param({
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val()
    });
  });


  // initial load
  loadDeductions();

  function money(v){
    const n = Number(v || 0);
    return n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function loadDeductions(){
    $.ajax({
      url: '/report/dtr-post-deduction-salary/list',
      type: 'GET',
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
      },
      success: function(res){
        renderTable(res.data || []);
      },
      error: function(){
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((row, i) => {
      table.row.add([
        i + 1,
        row.employee_name ?? '',
        money(row.amount),
        row.deduction_name ?? '',
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
