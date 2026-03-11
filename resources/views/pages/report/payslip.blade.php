@extends('layouts.app')

@section('title', 'Payslip')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #payslipSearch{
    width:280px;
  }

  .ps-action-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="payslip" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payslip</h5>
        <small class="text-muted">Period-based • Secure payroll • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="payslipSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrintPage" type="button">
          <i class="bi bi-printer"></i> Print All
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth">
                @foreach([
                  1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                  7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
                ] as $val => $label)
                  <option value="{{ $val }}" @selected($val === (int) now()->format('n'))>{{ $label }}</option>
                @endforeach
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}" @selected($year === $currentYear)>{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Period</label>
            <select class="form-select" id="filterPeriod"></select>
          </div>

          <div class="col-lg-1 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="filterOnHold">
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="payslipTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="180">Acct #</th>
                <th width="320">Name</th>
                <th width="150" class="text-end">Salary</th>
                <th width="150" class="text-end">Overtime</th>
                <th width="150" class="text-end">Benefits</th>
                <th width="160" class="text-end">Deduction</th>
                <th width="150" class="text-end">Total</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
            <tfoot>
              <tr class="total-row">
                <td></td>
                <td></td>
                <td class="text-center">TOTAL</td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td class="text-end"></td>
                <td></td>
              </tr>
            </tfoot>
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

  const periodsUrl = @json(route('report.payslip.periods'));
  const listUrl = @json(route('report.payslip.list'));
  const downloadUrl = @json(route('report.payslip.download'));
  const printOneBaseUrl = @json(url('/report/payslip/print'));
  const printAllUrl = @json(route('report.payslip.printAll'));

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const table = $('#payslipTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
  dom:
  "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    columnDefs: [
      { targets: [3,4,5,6,7], className: 'text-end', render: d => money(d) },
      { targets: 8, orderable: false, searchable: false, className: 'text-center' }
    ],
    drawCallback: function () {
      const api = this.api();
      const sum = api.column(7,{page:'current'}).data()
        .reduce((a,b)=>toNum(a)+toNum(b),0);

      const $tfoot = $(api.table().footer());
      const $cells = $tfoot.find('tr.total-row td');
      $cells.eq(7).html(money(sum));
    }
  });

  $('#payslipSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const select2Config = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  $('#filterBranch').select2({
    ...select2Config,
    placeholder: 'All Branch',
    allowClear: true
  });

  $('#filterDepartment').select2({
    ...select2Config,
    placeholder: 'All Department',
    allowClear: true
  });

  $('#filterMonth').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  $('#filterYear').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  $('#filterPeriod').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  $('#btnPrintPage').on('click', function(){
    const periodId = $('#filterPeriod').val();
    if(!periodId){
      alert('Please select a payroll period first.');
      return;
    }

    window.open(printAllUrl + '?' + buildParams(), '_blank');
  });

  $('#btnDownload').on('click', function () {
    const periodId = $('#filterPeriod').val();
    if(!periodId){
      alert('Please select a payroll period first.');
      return;
    }

    window.location = downloadUrl + '?' + buildParams();
  });

  $('#filterBranch, #filterDepartment, #filterPeriod, #filterOnHold').on('change', loadPayslips);
  $('#filterMonth, #filterYear').on('change', loadPeriods);

  loadPeriods();

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      period_id: $('#filterPeriod').val(),
      on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    });
  }

  function loadPeriods(){
    ajaxRequest({
      method: 'GET',
      url: periodsUrl,
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
      },
      successCallback: function (res) {
        renderPeriods(res.data || []);
        loadPayslips();
      },
      errorCallback: function () {
        renderPeriods([]);
        renderTable([]);
      }
    });
  }

  function renderPeriods(rows){
    const $period = $('#filterPeriod');
    const prev = $period.val();

    if ($period.hasClass('select2-hidden-accessible')) {
      $period.select2('destroy');
    }

    $period.empty();

    if (!rows.length) {
      $period.append('<option value="">No period</option>');
    } else {
      rows.forEach((row, index) => {
        const selected = prev ? String(prev) === String(row.id) : index === 0;
        $period.append(
          $('<option>', {
            value: row.id,
            text: row.title,
            selected
          })
        );
      });
    }

    $('#filterPeriod').select2({
      ...select2Config,
      minimumResultsForSearch: Infinity
    });
  }

  function loadPayslips() {
    const periodId = $('#filterPeriod').val();
    if(!periodId){
      renderTable([]);
      return;
    }

    ajaxRequest({
      method: 'GET',
      url: listUrl,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        period_id: periodId,
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
      },
      successCallback: function (res) {
        renderTable(res.data || []);
      },
      errorCallback: function () {
        renderTable([]);
      }
    });
  }

  function renderTable(rows) {
    table.clear();

    rows.forEach((row, i) => {
      const acct = row.acct_no ?? 'N/A';
      const name = row.employee_name ?? 'Unknown';

      table.row.add([
        i + 1,
        acct,
        name,
        toNum(row.salary),
        toNum(row.overtime),
        toNum(row.benefits),
        toNum(row.deduction),
        toNum(row.total),
        `
          <div class="d-flex justify-content-center">
            <button class="btn btn-sm btn-success ps-action-btn"
                    onclick="printPayslip(${row.id ?? 0})">
              <i class="bi bi-printer"></i> Print
            </button>
          </div>
        `
      ]);
    });

    table.draw();
  }

  window.printPayslip = function(id){
    const periodId = $('#filterPeriod').val();
    if(!periodId){
      alert('Please select a payroll period first.');
      return;
    }

    window.open(`${printOneBaseUrl}/${id}?${buildParams()}`, '_blank');
  };

});
</script>
@endpush