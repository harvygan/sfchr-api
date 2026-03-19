@extends('layouts.app')

@section('title', 'Payroll Sheet')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .payroll-sheet-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:nowrap;
    overflow-x:auto;
    padding-bottom:2px;
  }

  .payroll-sheet-filter-item{
    flex:1 1 0;
    min-width:160px;
  }

  .payroll-sheet-filter-item.filter-item-year{
    flex:0 0 120px;
  }

  .payroll-sheet-filter-item.filter-item-hold{
    flex:0 0 120px;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  #payrollSheetTable tfoot td{
    font-weight:700;
    background:#f8fafc;
    border-top:2px solid rgba(15,23,42,.12);
  }
</style>
@endpush

@section('content')
<div class="page-section" id="payrollsheet" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- HEADER -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payroll Sheet</h5>
        <small class="text-muted">Auto-loads when filters change.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">

        <button class="btn btn-warning" onclick="psRelease()">
          <i class="fas fa-paper-plane me-1"></i> Release
        </button>

        <div class="btn-group">
          <button class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" onclick="psDownload('csv')">CSV</a></li>
            <li><a class="dropdown-item" onclick="psDownload('xls')">XLS</a></li>
            <li><a class="dropdown-item" onclick="psDownload('word')">Word</a></li>
            <li><a class="dropdown-item" onclick="psDownload('pdf')">PDF</a></li>
          </ul>
        </div>

        <button class="btn btn-success" onclick="psPrint()">
          <i class="bi bi-printer"></i> Print
        </button>

        <input
          type="text"
          id="psSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
          style="width:260px;"
        >
      </div>
    </div>

    <div class="card-body p-3">

      <!-- FILTERS -->
      <div class="page-filters">
        <div class="payroll-sheet-filters-row">

          <div class="payroll-sheet-filter-item">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="psBranch" class="form-select">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="payroll-sheet-filter-item">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="psDept" class="form-select">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="payroll-sheet-filter-item">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select id="psMonth" class="form-select">
              @php
                $months=[1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
                $mNow=(int)date('n');
              @endphp
              @foreach($months as $k=>$v)
                <option value="{{ $k }}" @selected($k===$mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="payroll-sheet-filter-item filter-item-year">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="psYear" class="form-select">
              @php $y=(int)date('Y'); @endphp
              @for($i=$y-2;$i<=$y+2;$i++)
                <option value="{{ $i }}" @selected($i===$y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="payroll-sheet-filter-item">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select id="psCutoff" class="form-select">
              <option value="1">15th</option>
              <option value="2">30th</option>
            </select>
          </div>

          <div class="payroll-sheet-filter-item filter-item-hold">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check d-flex align-items-center" style="height:38px;">
              <input class="form-check-input" type="checkbox" id="psOnHold">
              <label class="ms-2">Yes</label>
            </div>
          </div>

        </div>
      </div>

      <!-- TABLE -->
      <div class="table-responsive">
        <table class="table table-striped table-hover align-middle mb-0 w-100" id="payrollSheetTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th>No.</th>
              <th class="text-center">Hold</th>
              <th>ID</th>
              <th>Name</th>
              <th class="num">Salary</th>
              <th class="num">Total</th>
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

<script>
const dtDom =
  "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

const psDT = $('#payrollSheetTable').DataTable({
  processing: true,
  paging: true,
  searching: true,
  ordering: false,
  autoWidth: false,
  responsive: false,
  scrollX: false,
  dom: dtDom,
  pageLength: 25
});

let psTimer = null;

function psAutoLoad() {
  clearTimeout(psTimer);
  psTimer = setTimeout(psView, 150);
}

$(document).ready(function () {
  $('#psSearch').keyup(function () {
    psDT.search(this.value).draw();
  });

  const s2Base = { width: 'resolve', dropdownAutoWidth: false };
  $('#psBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
  $('#psDept').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
  $('#psMonth').select2({ ...s2Base, minimumResultsForSearch: Infinity });
  $('#psYear').select2({ ...s2Base, minimumResultsForSearch: Infinity });
  $('#psCutoff').select2({ ...s2Base, minimumResultsForSearch: Infinity });

  $('#psBranch,#psDept,#psMonth,#psYear,#psCutoff,#psOnHold').change(psAutoLoad);

  psView();
});

function psFilters() {
  return {
    branch: $('#psBranch').val(),
    department: $('#psDept').val(),
    month: $('#psMonth').val(),
    year: $('#psYear').val(),
    cutoff: $('#psCutoff').val(),
    on_hold: $('#psOnHold').is(':checked') ? 1 : 0
  };
}

function money(n) {
  return parseFloat(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2 });
}

function psView() {
  ajaxRequest({
    method: 'GET',
    url: "{{ route('transaction.payroll.payroll_sheet.load') }}",
    data: psFilters(),
    successCallback: function (res) {
      const list = res.data?.list || [];

      const rows = list.map((r, i) => [
        i + 1,
        `<div class="text-center"><input type="checkbox" disabled ${(r.hold ?? 0) ? 'checked' : ''}></div>`,
        r.emp_id ?? '',
        r.name ?? '',
        `<div class="num">${money(r.salary)}</div>`,
        `<div class="num">${money(r.total)}</div>`
      ]);

      psDT.clear().rows.add(rows).draw(false);

      $('#t_salary').text(money(res.data?.totals?.salary));
      $('#t_total').text(money(res.data?.totals?.total));
    }
  });
}

function psRelease() {
  ajaxRequest({
    method: 'POST',
    url: "{{ route('transaction.payroll.payroll_sheet.release') }}",
    data: { _token: "{{ csrf_token() }}", ...psFilters() },
    successCallback: function () {
      Swal.fire('Released', 'Payroll released', 'success');
      psView();
    }
  });
}

function psDownload(type) {
  const qs = new URLSearchParams(psFilters()).toString();
  window.location.href =
    "{{ route('transaction.payroll.payroll_sheet.download','TYPE') }}"
      .replace('TYPE', type) + '?' + qs;
}

function psPrint() {
  const qs = new URLSearchParams(psFilters()).toString();
  window.open("{{ route('transaction.payroll.payroll_sheet.print') }}?" + qs);
}
</script>
@endsection