@extends('layouts.app')

@section('title', 'Contribution')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>

/* ===============================
   HEADER BUTTON STYLE
================================ */
#contribution .card-header .btn{
  height:38px;
  padding:0 14px;
  white-space:nowrap;
  display:inline-flex;
  align-items:center;
  gap:6px;
}

#contributionSearch{
  height:38px;
}

/* ===============================
   DATATABLE FIXES
================================ */
#contribution .dataTables_wrapper,
#contribution .dataTables_scroll,
#contribution .dataTables_scrollBody{
  width:100% !important;
}

#contribution .dataTables_scrollBody{
  overflow:visible !important;
}

#contributionTable{
  width:100% !important;
  margin:0 !important;
}

#contributionTable th,
#contributionTable td{
  white-space:nowrap;
  vertical-align:middle;
}

/* ===============================
   FILTER CARD STYLE
================================ */
.contrib-filters{
  background:#f8fafc;
  border:1px solid rgba(15,23,42,.08);
  border-radius:12px;
  padding:14px;
  margin-bottom:14px;
}

/* ===============================
   ONE-LINE FLEX FILTER SYSTEM
================================ */
.contrib-flex-row{
  display:flex;
  flex-wrap:nowrap !important;  /* prevents wrapping */
  gap:16px;
  width:100%;
}

/* Each filter grows equally */
.contrib-flex-row > [class*="col-"]{
  flex:1 1 0;
  min-width:180px;   /* prevents too much shrinking */
  max-width:none;
}

/* Monthly Period slightly wider */
.contrib-flex-row > .col-lg-3:nth-child(4){
  flex:1.4 1 0;
}

/* Label styling */
.contrib-filters .form-label{
  font-weight:600;
  font-size:13px;
  margin-bottom:4px;
  white-space:nowrap;
}

/* Select height consistency */
.contrib-filters .form-select{
  height:38px;
}

/* Make Select2 full width */
.contrib-filters .select2-container{
  width:100% !important;
}

/* Make Month + Year flex evenly */
.contrib-filters .d-flex.gap-2 > .form-select{
  flex:1 1 0;
}
</style>
@endpush


@section('content')
<div class="tab-pane fade show active" id="contribution" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Contribution</h5>
        <small class="text-muted">
          Generate contribution reports by branch, department, contribution type, period, and cut-off.
        </small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="contributionSearch"
               class="form-control form-control-sm"
               placeholder="Search employees..."
               style="width:260px;">

        <button class="btn btn-primary btn-sm fw-semibold" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- ================= FILTERS ================= -->
      <div class="contrib-filters">
        <div class="row g-3 align-items-end contrib-flex-row">

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Contribution</label>
            <select class="form-select" id="filterContribution">
              <option value="">All Contribution</option>
              @foreach($contributions as $c)
                <option value="{{ $c->id }}">{{ $c->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Monthly Period</label>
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

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="1">1st of the Month</option>
              <option value="15" selected>15th of the Month</option>
              <option value="30">End of the Month</option>
            </select>
          </div>

        </div>
      </div>
      <!-- ================= END FILTERS ================= -->

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="contributionTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="60">No.</th>
              <th width="160">ID Number</th>
              <th>Name</th>
              <th width="150" class="text-end">Employer</th>
              <th width="150" class="text-end">Employee</th>
              <th width="150" class="text-end">Total</th>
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

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{ minimumFractionDigits:2, maximumFractionDigits:2 });

  const s2 = { width: 'resolve', dropdownAutoWidth: false };

  $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
  $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
  $('#filterContribution').select2({ ...s2, placeholder:'All Contribution', allowClear:true });
  $('#filterMonth').select2({ ...s2, minimumResultsForSearch:Infinity });
  $('#filterYear').select2({ ...s2, minimumResultsForSearch:Infinity });
  $('#filterCutoff').select2({ ...s2, minimumResultsForSearch:Infinity });

  const table = $('#contributionTable').DataTable({
    deferRender:true,
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs:[
      { targets:[3,4,5], className:'text-end', render:d=>money(d) }
    ],
    drawCallback:function(){
      $('#contributionTable tbody tr.total-row').remove();

      const api = this.api();
      const sumEmployer = api.column(3,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);
      const sumEmployee = api.column(4,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);
      const sumTotal    = api.column(5,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);

      $(api.table().body()).append(`
        <tr class="total-row fw-bold">
          <td></td>
          <td></td>
          <td class="text-center">TOTAL</td>
          <td class="text-end">${money(sumEmployer)}</td>
          <td class="text-end">${money(sumEmployee)}</td>
          <td class="text-end">${money(sumTotal)}</td>
        </tr>
      `);
    }
  });

  $('#contributionSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // View button (like old)
  $('#btnView').on('click', loadContribution);

  // optional auto reload
  $('#filterBranch, #filterDepartment, #filterContribution, #filterMonth, #filterYear, #filterCutoff')
    .on('change', function(){
      // comment this out if you want strict "View" only:
      loadContribution();
    });

  $('#btnDownload').on('click', function () {
    const params = $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      contribution_id: $('#filterContribution').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val()
    });

    window.location = "{{ route('report.contribution.download') }}" + "?" + params;
  });

  // initial
  loadContribution();

  function loadContribution(){
    $.ajax({
      method:'GET',
      url:"{{ route('report.contribution.list') }}",
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        contribution_id: $('#filterContribution').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val()
      },
      success:function(res){
        render(res.data || []);
      },
      error:function(xhr){
        console.error("Contribution load error:", xhr.responseText);
        render([]);
      }
    });
  }

  function render(rows){
    table.clear();
    rows.forEach((r,i)=>{
      table.row.add([
        i+1,
        r.id_number ?? '',
        r.employee_name ?? '',
        toNum(r.employer_share ?? 0),
        toNum(r.employee_share ?? 0),
        toNum(r.total ?? 0),
      ]);
    });
    table.draw();
  }

});
</script>
@endpush