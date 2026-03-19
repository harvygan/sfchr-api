@extends('layouts.app')

@section('title', 'Generate Other Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .other-benefits-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:nowrap;
    overflow-x:auto;
    padding-bottom:2px;
  }

  .other-benefits-filters-row::-webkit-scrollbar{ height:6px; }
  .other-benefits-filters-row::-webkit-scrollbar-thumb{
    background:rgba(15,23,42,.18);
    border-radius:999px;
  }

  .other-benefits-filter-item{
    flex:1 1 0;
    min-width:160px;
  }

  .other-benefits-filter-item.filter-item-year{
    flex:0 0 120px;
  }

  .other-benefits-filter-item.filter-item-hold{
    flex:0 0 120px;
  }

  .other-benefits-filter-item.filter-item-type{
    flex:0 0 180px;
  }
</style>
@endpush

@section('content')
<div id="otherbenefits" role="tabpanel" class="page-section">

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

        <input
          type="text"
          id="obSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
          style="width:280px;"
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="other-benefits-filters-row">

          <div class="other-benefits-filter-item">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="obBranch" class="form-select">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="other-benefits-filter-item">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="obDept" class="form-select">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="other-benefits-filter-item">
            <label class="form-label fw-semibold mb-1">Post Period</label>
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

          <div class="other-benefits-filter-item filter-item-year">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="obYear" class="form-select">
              @php $y = (int)date('Y'); @endphp
              @for($i=$y-10; $i<=$y+5; $i++)
                <option value="{{ $i }}" @selected($i===$y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="other-benefits-filter-item filter-item-type">
            <label class="form-label fw-semibold mb-1">&nbsp;</label>
            <select id="obType" class="form-select">
              <option value="bonus">Bonus</option>
              <option value="13th">13th Month Pay</option>
              <option value="14th">14th Month Pay</option>
            </select>
          </div>

          <div class="other-benefits-filter-item filter-item-hold">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check d-flex align-items-center" style="height:38px;">
              <input class="form-check-input" type="checkbox" id="obOnHold" value="1">
              <label class="form-check-label ms-2" for="obOnHold">Yes</label>
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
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

<script>
  const obDT = $('#obTable').DataTable({
    deferRender: true,
    paging: true,
    searching: true,
    ordering: false,
    autoWidth: false,
    responsive: false,
    dom:
      "<'dt-scroll'tr>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 25,
    language: {
      emptyTable: 'No employees found.'
    }
  });

  let obTimer = null;

  function obAutoLoad() {
    clearTimeout(obTimer);
    obTimer = setTimeout(obView, 150);
  }

  $(document).ready(function () {
    const s2Base = { width: 'resolve', dropdownAutoWidth: false };

    $('#obSearch').on('keyup', function () {
      obDT.search(this.value).draw();
    });

    Promise.all([
      loadObBranches(),
      loadObDepartments()
    ]).finally(function () {
      if ($.fn.select2) {
        $('#obBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
        $('#obDept').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
        $('#obMonth').select2({ ...s2Base, minimumResultsForSearch: Infinity });
        $('#obYear').select2({ ...s2Base, minimumResultsForSearch: Infinity });
        $('#obType').select2({ ...s2Base, minimumResultsForSearch: Infinity });
      }

      $('#obBranch, #obDept, #obMonth, #obYear, #obType, #obOnHold').on('change', obAutoLoad);
      obView();
    });
  });

  function loadObBranches() {
    return new Promise(function (resolve) {
      ajaxRequest({
        method: 'GET',
        url: @json(route('transaction.payroll.other_benefits.branches')),
        successCallback: function (res) {
          const rows = res.data || [];
          const $branch = $('#obBranch');
          $branch.empty().append('<option value="">All Branch</option>');
          rows.forEach(function (row) {
            $branch.append(`<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`);
          });
          resolve();
        },
        errorCallback: function () {
          resolve();
        }
      });
    });
  }

  function loadObDepartments() {
    return new Promise(function (resolve) {
      ajaxRequest({
        method: 'GET',
        url: @json(route('transaction.payroll.other_benefits.departments')),
        successCallback: function (res) {
          const rows = res.data || [];
          const $dept = $('#obDept');
          $dept.empty().append('<option value="">All Department</option>');
          rows.forEach(function (row) {
            $dept.append(`<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`);
          });
          resolve();
        },
        errorCallback: function () {
          resolve();
        }
      });
    });
  }

  function obFilters() {
    return {
      branch: $('#obBranch').val(),
      department: $('#obDept').val(),
      month: $('#obMonth').val(),
      year: $('#obYear').val(),
      type: $('#obType').val(),
      on_hold: $('#obOnHold').is(':checked') ? 1 : 0,
    };
  }

  function obView() {
    ajaxRequest({
      method:'GET',
      url: "{{ route('transaction.payroll.other_benefits.load') }}",
      data: obFilters(),
      successCallback:function(res){
        const list = res.data?.list || [];

        const rows = list.map((r, idx) => ([
          (idx + 1),
          escapeHtml(r.name ?? ''),
          `<div class="text-end">${escapeHtml(r.total ?? '0.00')}</div>`
        ]));

        obDT.clear().rows.add(rows).draw(false);
      },
      errorCallback:function(xhr){
        obDT.clear().draw(false);
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load employees.', 'error');
      }
    });
  }

  function obGenerate() {
    const f = obFilters();

    ajaxRequest({
      method:'POST',
      url: "{{ route('transaction.payroll.other_benefits.store') }}",
      data: { _token: "{{ csrf_token() }}", ...f },
      successCallback:function(res){
        Swal.fire('Generated', res.message ?? 'Other benefits generated.', 'success');
        obView();
      },
      errorCallback:function(xhr){
        Swal.fire('Error', xhr?.responseJSON?.message || 'Generate failed.', 'error');
      }
    });
  }

  function obDownload(type) {
    const f = obFilters();
    const qs = new URLSearchParams(f).toString();
    const url = "{{ route('transaction.payroll.other_benefits.download', 'TYPE') }}"
      .replace('TYPE', type) + "?" + qs;

    window.location.href = url;
  }

  function obPrint() {
    const f = obFilters();
    const qs = new URLSearchParams(f).toString();
    const url = "{{ route('transaction.payroll.other_benefits.print') }}" + "?" + qs;

    window.open(url, '_blank');
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'",'&#039;');
  }
</script>
@endsection
