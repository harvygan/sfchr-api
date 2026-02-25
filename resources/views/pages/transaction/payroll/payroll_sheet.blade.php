@extends('layouts.app')

@section('title', 'Payroll Sheet')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #payrollsheet .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #psSearch{ height:38px; }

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

  #payrollsheet .table-scroll{
    height:55vh;
    overflow-y:auto;
    overflow-x:auto;
    width:100%;
    border-radius:12px;
  }
  #payrollSheetTable{ width:100% !important; margin:0 !important; }
  #payrollSheetTable th, #payrollSheetTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.9rem;
  }

  .num{ text-align:right; font-variant-numeric: tabular-nums; }

  tfoot td{
    font-weight:700;
    background:#f8fafc;
    border-top:2px solid rgba(15,23,42,.12);
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="payrollsheet" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll Sheet</h5>
        <small class="text-muted">Auto-loads when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">

        <button class="btn btn-warning btn-sm px-3" type="button" onclick="psRelease()">
            <i class="fas fa-paper-plane me-1"></i> Release
        </button>

        <!-- Download -->
        <div class="btn-group">
          <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="psDownload('csv')">CSV</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="psDownload('xls')">XLS</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="psDownload('word')">Word</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="psDownload('pdf')">PDF</a></li>
          </ul>
        </div>

        <!-- Print -->
        <button class="btn btn-success" type="button" onclick="psPrint()">
          <i class="bi bi-printer"></i> Print
        </button>

        <!-- Search -->
        <input type="text" id="psSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">
      </div>
    </div>

    <div class="card-body p-3">

      <div class="payroll-filters">
        <div class="payroll-filters-row">

          <div class="filter-item w-260">
            <label class="form-label mb-1">Branch</label>
            <select id="psBranch" class="form-select">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="filter-item w-260">
            <label class="form-label mb-1">Department</label>
            <select id="psDept" class="form-select">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="filter-item w-180">
            <label class="form-label mb-1">Month</label>
            <select id="psMonth" class="form-select">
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
            <select id="psYear" class="form-select">
              @php $y = (int)date('Y'); @endphp
              @for($i=$y-2; $i<=$y+2; $i++)
                <option value="{{ $i }}" @selected($i===$y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="filter-item w-180">
            <label class="form-label mb-1">Cutoff</label>
            <select id="psCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
            </select>
          </div>

          <div class="filter-item w-110">
            <label class="form-label mb-1">On Hold</label>
            <div class="form-check" style="height:38px; display:flex; align-items:center;">
              <input class="form-check-input" type="checkbox" id="psOnHold" value="1">
              <label class="form-check-label ms-2" for="psOnHold">Yes</label>
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-striped table-hover align-middle mb-0 w-100" id="payrollSheetTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th style="width:60px;">No.</th>
                <th style="width:70px; text-align:center;">Hold</th>
                <th style="width:140px;">ID</th>
                <th style="min-width:320px;">Name</th>
                <th class="num" style="width:140px;">Salary</th>
                <th class="num" style="width:140px;">Total</th>
              </tr>
            </thead>

            <tbody></tbody>

            <tfoot>
              <tr>
                <td colspan="4">Total</td>
                <td class="num" id="t_salary">0.00</td>
                <td class="num" id="t_total">0.00</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<script>
  const psDT = $('#payrollSheetTable').DataTable({
    deferRender:true,
    paging:true,
    searching:true,
    ordering:false,
    autoWidth:false,
    responsive:false,
    scrollX:true,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    pageLength: 25
  });

  let psTimer = null;
  function psAutoLoad(){
    clearTimeout(psTimer);
    psTimer = setTimeout(psView, 150); // debounce
  }

  $(document).ready(function(){

    $('#psSearch').on('keyup', function(){
      psDT.search(this.value).draw();
    });

    // ✅ auto reload when filters change (no button)
    $('#psBranch, #psDept, #psMonth, #psYear, #psCutoff, #psOnHold').on('change', psAutoLoad);

    // ✅ first load
    psView();
  });

  function psFilters(){
    return {
      branch: $('#psBranch').val(),
      department: $('#psDept').val(),
      month: $('#psMonth').val(),
      year: $('#psYear').val(),
      cutoff: $('#psCutoff').val(),
      on_hold: $('#psOnHold').is(':checked') ? 1 : 0,
    };
  }

  function money(n){
    const x = parseFloat(n ?? 0);
    return x.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
  }

  function psView(){
    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.payroll.payroll_sheet.load') }}",
      data: psFilters(),
      successCallback:function(res){
        const list = res.data?.list || [];
        const totals = res.data?.totals || null;

        const rows = list.map((r, idx) => {
          const empId = r.emp_id ?? r.ecode ?? r.idno ?? '';
          const name  = r.name ?? r.fullname ?? '';
          const hold  = (r.hold ?? r.on_hold ?? 0) == 1;

          const total = r.total ?? r.grand_total ?? r.netpay ?? 0;

          return [
            (idx+1),
            `<div class="text-center"><input type="checkbox" disabled ${hold ? 'checked':''}></div>`,
            escapeHtml(empId),
            escapeHtml(name),
            `<div class="num">${money(r.salary ?? 0)}</div>`,
            `<div class="num">${money(total)}</div>`,
          ];
        });

        psDT.clear().rows.add(rows).draw(false);

        if(totals){
          $('#t_salary').text(money(totals.salary ?? 0));
          $('#t_total').text(money(totals.total ?? totals.grand_total ?? totals.netpay ?? 0));
        }else{
          const sum = (k)=> list.reduce((a,b)=> a + parseFloat(b[k] ?? 0), 0);
          $('#t_salary').text(money(sum('salary')));
          const sumTotal = list.reduce((a,b)=> a + parseFloat((b.total ?? b.grand_total ?? b.netpay ?? 0)), 0);
          $('#t_total').text(money(sumTotal));
        }
      },
      errorCallback:function(){
        Swal.fire('Error','Unable to load payroll sheet.','error');
      }
    });
  }

  function psRelease(){
    const f = psFilters();
    ajaxRequest({
      method:'POST',
      url: "{{ route('transaction.payroll.payroll_sheet.release') }}",
      data: { _token: "{{ csrf_token() }}", ...f },
      successCallback:function(res){
        Swal.fire('Released', res.message ?? 'Payroll released.', 'success');
        psView();
      },
      errorCallback:function(){
        Swal.fire('Error','Release failed.','error');
      }
    });
  }

  function psDownload(type){
    const f = psFilters();
    const qs = new URLSearchParams(f).toString();
    const url = "{{ route('transaction.payroll.payroll_sheet.download', 'TYPE') }}"
      .replace('TYPE', type) + "?" + qs;
    window.location.href = url;
  }

  function psPrint(){
    const f = psFilters();
    const qs = new URLSearchParams(f).toString();
    const url = "{{ route('transaction.payroll.payroll_sheet.print') }}" + "?" + qs;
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