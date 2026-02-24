@extends('layouts.app')

@section('title', 'Generate Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #payrollsalary .card-header .btn{
    height:38px; padding:0 14px;
    white-space:nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #paySalarySearch{ height:38px; }

  .payroll-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:12px;
    margin-bottom:14px;
  }
  .payroll-filters .form-select,
  .payroll-filters .form-control{
    height:38px;
  }
  .payroll-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }
  .payroll-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:nowrap;
    overflow-x:auto;
    padding-bottom:2px;
  }
  .payroll-filters-row::-webkit-scrollbar{ height:6px; }
  .payroll-filters-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }
  .payroll-filters-row .filter-item{ flex:0 0 auto; min-width:220px; }
  .payroll-filters-row .filter-item.w-260{ min-width:260px; }
  .payroll-filters-row .filter-item.w-180{ min-width:180px; }
  .payroll-filters-row .filter-item.w-140{ min-width:140px; }
  .payroll-filters-row .filter-item.w-110{ min-width:110px; }

  #payrollsalary .table-scroll{
    height:55vh;
    overflow-y:auto;
    overflow-x:auto;
    width:100%;
    border-radius:12px;
  }
  #salaryTable{ width:100% !important; margin:0 !important; }
  #salaryTable th, #salaryTable td{ white-space:nowrap; vertical-align:middle; }

  /* dropdown button alignment */
  .btn-group .dropdown-menu .dropdown-item{
    display:flex; align-items:center; gap:8px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="payrollsalary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- HEADER -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Generate Salary</h5>
        <small class="text-muted">Employees auto-load when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">

        <!-- ✅ Generate -->
        <button class="btn btn-warning" type="button" onclick="storePayrollSalary()">
          <i class="bi bi-lightning-charge"></i> Generate
        </button>

        <!-- ✅ Download dropdown -->
        <div class="btn-group">
          <button type="button" class="btn btn-outline-warning dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('csv')"><i class="bi bi-filetype-csv"></i> CSV</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('xls')"><i class="bi bi-file-earmark-excel"></i> XLS</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('word')"><i class="bi bi-file-earmark-word"></i> Word</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('pdf')"><i class="bi bi-file-earmark-pdf"></i> PDF</a></li>
          </ul>
        </div>

        <!-- ✅ Print -->
        <button class="btn btn-success" type="button" onclick="printPayroll()">
          <i class="bi bi-printer"></i> Print
        </button>

        <!-- Delete -->
        <button class="btn btn-outline-secondary" type="button" onclick="deleteSelectedPayrollSalary()">
          <i class="fa fa-trash"></i> Delete
        </button>

        <!-- Search -->
        <input type="text" id="paySalarySearch" class="form-control form-control-sm"
               placeholder="Search name..." style="width:280px;">
      </div>
    </div>

    <div class="card-body p-3">

      <!-- FILTERS -->
      <div class="payroll-filters">
        <div class="payroll-filters-row">

          <div class="filter-item w-260">
            <label class="form-label mb-1">Branch</label>
            <select id="payBranch" class="form-select">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="filter-item w-260">
            <label class="form-label mb-1">Department</label>
            <select id="payDept" class="form-select">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="filter-item w-180">
            <label class="form-label mb-1">Month</label>
            <select id="payMonth" class="form-select">
              @php
                $months = [
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ];
                $mNow = (int)date('n');
              @endphp
              @foreach($months as $k=>$v)
                <option value="{{ $k }}" @selected($k===$mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="filter-item w-140">
            <label class="form-label mb-1">Year</label>
            <select id="payYear" class="form-select">
              @php $y = (int)date('Y'); @endphp
              @for($i=$y-2; $i<=$y+2; $i++)
                <option value="{{ $i }}" @selected($i===$y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="filter-item w-180">
            <label class="form-label mb-1">Cutoff</label>
            <select id="payCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">End of the Month</option>
            </select>
          </div>

          <div class="filter-item w-110">
            <label class="form-label mb-1">On Hold</label>
            <div class="form-check" style="height:38px; display:flex; align-items:center;">
              <input class="form-check-input" type="checkbox" id="payOnHold" value="1">
              <label class="form-check-label ms-2" for="payOnHold">Yes</label>
            </div>
          </div>

        </div>
      </div>

      <!-- TABLE -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="salaryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:40px; text-align:center;">
                  <input type="checkbox" id="payCheckAll">
                </th>
                <th style="width:70px;">No.</th>
                <th style="min-width:320px;">Name</th>
                <th style="width:140px; text-align:right;">Total</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<script>
  const salaryDT = $('#salaryTable').DataTable({
    deferRender:true,
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    pageLength: 10
  });

  $(document).ready(function(){

    // custom search
    $('#paySalarySearch').on('keyup', function(){
      salaryDT.search(this.value).draw();
    });

    // check all
    $('#payCheckAll').on('change', function(){
      const on = $(this).is(':checked');
      $('.pay-check').prop('checked', on);
    });

    // auto reload when filters change
    $('#payBranch, #payDept, #payMonth, #payYear, #payCutoff, #payOnHold').on('change', loadPayrollEmployees);

    // first load
    loadPayrollEmployees();
  });

  function getPayrollFilters(){
    return {
      branch: $('#payBranch').val(),
      department: $('#payDept').val(),
      month: $('#payMonth').val(),
      year: $('#payYear').val(),
      cutoff: $('#payCutoff').val(),
      on_hold: $('#payOnHold').is(':checked') ? 1 : 0,
    };
  }

  function loadPayrollEmployees(){
    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.payroll.salary.load') }}",
      data: getPayrollFilters(),
      successCallback:function(res){
        const list = res.data?.list || [];

        const rows = list.map((r, idx) => {
          const id = r.id ?? '';
          return [
            `<input type="checkbox" class="form-check-input pay-check" value="${escapeHtml(id)}">`,
            (idx+1),
            escapeHtml(r.name ?? ''),
            `<div class="text-end">${escapeHtml(r.total ?? '0.00')}</div>`
          ];
        });

        salaryDT.clear().rows.add(rows).draw(false);
        $('#payCheckAll').prop('checked', false);
      },
      errorCallback:function(){
        Swal.fire('Error','Unable to load employees.','error');
      }
    });
  }

  function storePayrollSalary(){
    const f = getPayrollFilters();

    ajaxRequest({
      method:'POST',
      url: "{{ route('transaction.payroll.salary.store') }}",
      data: { _token: "{{ csrf_token() }}", ...f },
      successCallback:function(res){
        Swal.fire('Generated', res.message ?? 'Payroll generated/saved.', 'success');
        loadPayrollEmployees();
      },
      errorCallback:function(xhr){
        Swal.fire('Error', 'Generate/Save failed.', 'error');
      }
    });
  }

  function deleteSelectedPayrollSalary(){
    const ids = $('.pay-check:checked').map(function(){ return this.value; }).get();

    if(ids.length === 0){
      Swal.fire('Oops','Select at least one record to delete.','warning');
      return;
    }

    Swal.fire({
      title: 'Delete selected?',
      text: 'This action cannot be undone.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Delete'
    }).then((result) => {
      if(!result.isConfirmed) return;

      ajaxRequest({
        method:'DELETE',
        url: "{{ route('transaction.payroll.salary.delete') }}",
        data: { ids, _token: "{{ csrf_token() }}" },
        successCallback:function(res){
          Swal.fire('Deleted', res.message ?? 'Selected records were deleted.', 'success');
          loadPayrollEmployees();
        },
        errorCallback:function(){
          Swal.fire('Error','Delete failed.','error');
        }
      });
    });
  }

  // ✅ Download with current filters
  function downloadPayroll(type){
    const f = getPayrollFilters();
    const qs = new URLSearchParams(f).toString();
    const url = "{{ route('transaction.payroll.salary.download', 'TYPE') }}".replace('TYPE', type) + "?" + qs;
    window.location.href = url;
  }

  // ✅ Print with current filters
  function printPayroll(){
    const f = getPayrollFilters();
    const qs = new URLSearchParams(f).toString();
    const url = "{{ route('transaction.payroll.salary.print') }}" + "?" + qs;
    window.open(url, '_blank');
  }

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }
</script>
@endsection