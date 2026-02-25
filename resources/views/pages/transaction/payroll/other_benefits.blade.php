@extends('layouts.app')

@section('title', 'Generate Other Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #otherbenefits .card-header .btn{
    height:38px; padding:0 14px;
    white-space:nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }
  #obSearch{ height:38px; }

  .payroll-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:12px;
    margin-bottom:14px;
  }
  .payroll-filters .form-select,
  .payroll-filters .form-control{ height:38px; }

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

  #otherbenefits .table-scroll{
    height:55vh;
    overflow-y:auto;
    overflow-x:auto;
    width:100%;
    border-radius:12px;
  }
  #obTable{ width:100% !important; margin:0 !important; }
  #obTable th, #obTable td{ white-space:nowrap; vertical-align:middle; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="otherbenefits" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Generate Other Benefits</h5>
        <small class="text-muted">Employees auto-load when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">

        <button class="btn btn-warning" type="button" onclick="obGenerate()">
          <i class="bi bi-lightning-charge"></i> Generate
        </button>

        <div class="btn-group">
          <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="obDownload('csv')">CSV</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="obDownload('xls')">XLS</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="obDownload('word')">Word</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="obDownload('pdf')">PDF</a></li>
          </ul>
        </div>

        <button class="btn btn-success" type="button" onclick="obPrint()">
          <i class="bi bi-printer"></i> Print
        </button>

        <input type="text" id="obSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">
      </div>
    </div>

    <div class="card-body p-3">

      <div class="payroll-filters">
        <div class="payroll-filters-row">

          <div class="filter-item w-260">
            <label class="form-label mb-1">Branch</label>
            <select id="obBranch" class="form-select">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="filter-item w-260">
            <label class="form-label mb-1">Department</label>
            <select id="obDept" class="form-select">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="filter-item w-180">
            <label class="form-label mb-1">Post Period</label>
            <select id="obMonth" class="form-select">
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
            <label class="form-label mb-1">&nbsp;</label>
            <select id="obYear" class="form-select">
              @php $y = (int)date('Y'); @endphp
              @for($i=$y-2; $i<=$y+2; $i++)
                <option value="{{ $i }}" @selected($i===$y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="filter-item w-180">
            <label class="form-label mb-1">&nbsp;</label>
            <select id="obType" class="form-select">
              <option value="bonus">Bonus</option>
              <option value="13th">13th Month Pay</option>
              <option value="14th">14th Month Pay</option>
            </select>
          </div>

          <div class="filter-item w-110">
            <label class="form-label mb-1">On Hold</label>
            <div class="form-check" style="height:38px; display:flex; align-items:center;">
              <input class="form-check-input" type="checkbox" id="obOnHold" value="1">
              <label class="form-check-label ms-2" for="obOnHold">Yes</label>
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="obTable">
            <thead class="table-light text-uppercase small">
              <tr>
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
  const obDT = $('#obTable').DataTable({
    deferRender:true,
    paging:true,
    searching:true,
    ordering:false,
    autoWidth:false,
    responsive:false,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    pageLength: 25
  });

  let obTimer = null;
  function obAutoLoad(){
    clearTimeout(obTimer);
    obTimer = setTimeout(obView, 150); // debounce
  }

  $(document).ready(function(){
    $('#obSearch').on('keyup', function(){
      obDT.search(this.value).draw();
    });

    // ✅ auto-load when filters change (no View button)
    $('#obBranch, #obDept, #obMonth, #obYear, #obType, #obOnHold').on('change', obAutoLoad);

    obView();
  });

  function obFilters(){
    return {
      branch: $('#obBranch').val(),
      department: $('#obDept').val(),
      month: $('#obMonth').val(),
      year: $('#obYear').val(),
      type: $('#obType').val(),
      on_hold: $('#obOnHold').is(':checked') ? 1 : 0,
    };
  }

  function obView(){
    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.payroll.other_benefits.load') }}",
      data: obFilters(),
      successCallback:function(res){
        const list = res.data?.list || [];

        const rows = list.map((r, idx) => ([
          (idx+1),
          escapeHtml(r.name ?? ''),
          `<div class="text-end">${escapeHtml((parseFloat(r.total ?? 0)).toFixed(2))}</div>`
        ]));

        obDT.clear().rows.add(rows).draw(false);
      },
      errorCallback:function(){
        Swal.fire('Error','Unable to load employees.','error');
      }
    });
  }

  function obGenerate(){
    const f = obFilters();
    ajaxRequest({
      method:'POST',
      url: "{{ route('transaction.payroll.other_benefits.store') }}",
      data: { _token: "{{ csrf_token() }}", ...f },
      successCallback:function(res){
        Swal.fire('Generated', res.message ?? 'Other benefits generated.', 'success');
        obView();
      },
      errorCallback:function(){
        Swal.fire('Error','Generate failed.','error');
      }
    });
  }

  function obDownload(type){
    const f = obFilters();
    const qs = new URLSearchParams(f).toString();
    const url = "{{ route('transaction.payroll.other_benefits.download', 'TYPE') }}"
      .replace('TYPE', type) + "?" + qs;
    window.location.href = url;
  }

  function obPrint(){
    const f = obFilters();
    const qs = new URLSearchParams(f).toString();
    const url = "{{ route('transaction.payroll.other_benefits.print') }}" + "?" + qs;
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