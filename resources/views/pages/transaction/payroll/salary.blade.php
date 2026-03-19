@extends('layouts.app')

@section('title', 'Generate Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .payroll-filters-row{
    display:flex;
    align-items:flex-end;
    gap:12px;
    flex-wrap:nowrap;
    overflow-x:auto;
    padding-bottom:2px;
  }

  .payroll-filters-row .filter-item{ flex:0 0 auto; min-width:220px; }
  .payroll-filters-row .filter-item.w-260{ min-width:260px; }
  .payroll-filters-row .filter-item.w-180{ min-width:180px; }
  .payroll-filters-row .filter-item.w-140{ min-width:140px; }
  .payroll-filters-row .filter-item.w-110{ min-width:110px; }

  #salaryTable td,
  #salaryTable th{
    vertical-align:middle;
    white-space:nowrap;
  }

  #salaryTable td:nth-child(2),
  #salaryTable th:nth-child(2){
    white-space:normal;
  }

  .salary-grand-total{
    display:flex;
    justify-content:flex-end;
    margin-top:12px;
  }

  .salary-grand-total .grand-total-box{
    min-width:240px;
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:12px 16px;
    text-align:right;
  }

  .salary-grand-total .label{
    display:block;
    font-size:.85rem;
    color:#64748b;
    margin-bottom:2px;
  }

  .salary-grand-total .amount{
    font-size:1.15rem;
    font-weight:700;
    color:#0f172a;
  }
</style>
@endpush

@section('content')
<div id="payrollsalary" role="tabpanel" class="page-section">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Generate Salary</h5>
        <small class="text-muted">Employees auto-load when you change the filters.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <button class="btn btn-warning" type="button" onclick="storePayrollSalary()">
          <i class="bi bi-lightning-charge"></i> Generate
        </button>

        <div class="btn-group">
          <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-download"></i> Download
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('csv')">CSV</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('xls')">XLS</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('word')">Word</a></li>
            <li><a class="dropdown-item" href="javascript:void(0)" onclick="downloadPayroll('pdf')">PDF</a></li>
          </ul>
        </div>

        <button class="btn btn-success" type="button" onclick="printPayroll()">
          <i class="bi bi-printer"></i> Print
        </button>

        <input
          type="text"
          id="paySalarySearch"
          class="form-control form-control-sm table-search"
          placeholder="Search name..."
          style="width:280px;"
        >
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters">
        <div class="payroll-filters-row">

          <div class="filter-item w-260">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select id="payBranch" class="form-select">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="filter-item w-260">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select id="payDept" class="form-select">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="filter-item w-180">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select id="payMonth" class="form-select">
              @php
                $months = [
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ];
                $mNow = (int) date('n');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" @selected($k === $mNow)>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="filter-item w-140">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select id="payYear" class="form-select">
              @php $y = (int) date('Y'); @endphp
              @for($i = $y - 2; $i <= $y + 2; $i++)
                <option value="{{ $i }}" @selected($i === $y)>{{ $i }}</option>
              @endfor
            </select>
          </div>

          <div class="filter-item w-180">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select id="payCutoff" class="form-select">
              <option value="1">15th of the Month</option>
              <option value="2">End of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="salaryTable">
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

      <div class="salary-grand-total">
        <div class="grand-total-box">
          <span class="label">Grand Total</span>
          <span class="amount" id="payrollGrandTotalText">0.00</span>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  let payrollAutoTimer = null;

  const salaryDT = $('#salaryTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    autoWidth: false,
    responsive: false,
    pageLength: 10,
    language: {
      emptyTable: 'No employee salary rows found.'
    },
    dom:
      "<'dt-scroll'tr>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>"
  });

  $(document).ready(function () {
    $('#paySalarySearch').on('keyup', function () {
      salaryDT.search(this.value).draw();
    });

    if ($.fn.select2) {
      const s2Base = { width: 'resolve', dropdownAutoWidth: false };
      $('#payBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
      $('#payDept').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
      $('#payMonth').select2({ ...s2Base, minimumResultsForSearch: Infinity });
      $('#payYear').select2({ ...s2Base, minimumResultsForSearch: Infinity });
      $('#payCutoff').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    }

    $('#payBranch, #payDept, #payMonth, #payYear, #payCutoff').on('change', autoLoadPayrollEmployees);

    loadPayrollEmployees();
  });

  function autoLoadPayrollEmployees() {
    clearTimeout(payrollAutoTimer);
    payrollAutoTimer = setTimeout(function () {
      loadPayrollEmployees();
    }, 200);
  }

  function getPayrollFilters() {
    return {
      branch: $('#payBranch').val() || '',
      department: $('#payDept').val() || '',
      month: $('#payMonth').val(),
      year: $('#payYear').val(),
      cutoff: $('#payCutoff').val(),
    };
  }

  function loadPayrollEmployees() {
    ajaxRequest({
      method: 'GET',
      url: @json(route('transaction.payroll.salary.load')),
      data: getPayrollFilters(),
      successCallback: function (res) {
        const list = res.data?.list || [];

        const rows = list.map(function (r, idx) {
          return [
            r.no ?? (idx + 1),
            escapeHtml(r.name ?? ''),
            `<div class="text-end">${escapeHtml(r.total ?? '0.00')}</div>`
          ];
        });

        salaryDT.clear().rows.add(rows).draw(false);
        $('#payrollGrandTotalText').text(res.data?.grand_total ?? '0.00');
      },
      errorCallback: function (xhr) {
        salaryDT.clear().draw(false);
        $('#payrollGrandTotalText').text('0.00');
        Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load salary rows.', 'error');
      }
    });
  }

  function storePayrollSalary() {
    const f = getPayrollFilters();

    Swal.fire({
      icon: 'question',
      title: 'Generate salary?',
      text: 'This will rebuild payroll salary rows for the selected period.',
      showCancelButton: true,
      confirmButtonText: 'Generate',
      cancelButtonText: 'Cancel'
    }).then(function (result) {
      if (!result.isConfirmed) return;

      ajaxRequest({
        method: 'POST',
        url: @json(route('transaction.payroll.salary.store')),
        data: { _token: '{{ csrf_token() }}', ...f },
        successCallback: function (res) {
          Swal.fire('Generated', res.message ?? 'Payroll generated.', 'success');
          loadPayrollEmployees();
        },
        errorCallback: function (xhr) {
          Swal.fire('Error', xhr?.responseJSON?.message || 'Payroll generation failed.', 'error');
        }
      });
    });
  }

  function downloadPayroll(type) {
    const f = getPayrollFilters();
    const qs = new URLSearchParams(f).toString();
    const url = @json(route('transaction.payroll.salary.download', ['type' => 'TYPE']))
      .replace('TYPE', type) + '?' + qs;

    window.location.href = url;
  }

  function printPayroll() {
    const f = getPayrollFilters();
    const qs = new URLSearchParams(f).toString();
    const url = @json(route('transaction.payroll.salary.print')) + '?' + qs;

    window.open(url, '_blank');
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }
</script>
@endpush
