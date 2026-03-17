@extends('layouts.app')

@section('title', 'DTR Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #dtrSearch{
    width:240px;
  }

  #dtrrecord .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #dtrTable,
  #monthlyTable,
  #dtrAllTable{
    width:100% !important;
    margin:0 !important;
  }

  #dtrTable th, #dtrTable td,
  #monthlyTable th, #monthlyTable td,
  #dtrAllTable th, #dtrAllTable td{
    vertical-align:middle;
    white-space:nowrap;
  }

  .action-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    border-radius:10px;
    white-space:nowrap;
  }

  .mini-btn{
    width:28px;
    height:26px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:4px;
    font-size:11px;
  }

  .dtr-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .dtr-filters .form-select,
  .dtr-filters .form-control{
    height:38px;
  }

  .dtr-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  #importModal .modal-content,
  #monthlyModal .modal-content,
  #dtrAllModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #importModal .modal-header,
  #monthlyModal .modal-header,
  #dtrAllModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9eef5;
  }

  #importModal .modal-footer,
  #monthlyModal .modal-footer,
  #dtrAllModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9eef5;
  }

  .monthly-note{
    font-size:.82rem;
    color:#64748b;
  }

  .late-wrap{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:8px;
  }

  .late-posted{
    color:#dc2626;
    font-size:12px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="dtrrecord" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Record</h5>
        <small class="text-muted">Import, review, and manage employee daily time records.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input
          type="text"
          id="dtrSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="dtr-filters mb-3">
        <div class="row g-3 align-items-center">

          <div class="col-lg-2 col-md-12">
            <button class="btn btn-warning btn-sm fw-semibold w-100" type="button" onclick="openImportModal()">
              <i class="bi bi-file-earmark-arrow-up"></i> Import DTR
            </button>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="branch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="department">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <button class="btn btn-danger btn-sm fw-semibold w-100" type="button" onclick="deleteDtrBatch()">
              <i class="bi bi-trash"></i> Delete DTR
            </button>
          </div>

          <div class="col-lg-2 col-md-6">
            <button class="btn btn-primary btn-sm fw-semibold w-100" type="button" onclick="openMonthlyModal()">
              <i class="bi bi-calendar3"></i> Monthly DTR
            </button>
          </div>
        </div>
      </div>

      <div class="dtr-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-12">
            <label class="form-label fw-semibold mb-1">Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="periodMonth"></select>
              <select class="form-select" id="periodYear"></select>
              <select class="form-select" id="periodCutoff">
                <option value="1" selected>15th</option>
                <option value="2">30th</option>
                <option value="3">One Month</option>
              </select>
            </div>
          </div>

          <div class="col-lg-4 col-md-12">
            <label class="form-label fw-semibold mb-1">Base Date</label>
            <div class="d-flex gap-2">
              <input type="date" class="form-control" id="baseDateFrom">
              <input type="date" class="form-control" id="baseDateTo">
            </div>
          </div>

          <div class="col-lg-2 col-md-6">
            <button class="btn btn-success btn-sm fw-semibold w-100" type="button" onclick="loadDtrRecords()">
              <i class="bi bi-arrow-clockwise"></i> Refresh
            </button>
          </div>

          <div class="col-lg-2 col-md-6">
            <button class="btn btn-primary btn-sm fw-semibold w-100" type="button" onclick="evaluateDtrAll()">
              <i class="bi bi-check2-square"></i> Evaluate DTR
            </button>
          </div>

          <div class="col-12">
            <div class="text-muted small">
              Tip: Filters auto-refresh the list.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="dtrTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>DTR ID</th>
              <th>Em ID</th>
              <th>Name</th>
              <th>Status</th>
              <th width="140">Late</th>
              <th width="120">OT</th>
              <th width="180" class="text-center">DTR All</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered">
    <form id="importForm" class="modal-content border-0 shadow-lg" enctype="multipart/form-data">
      @csrf

      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">Import Files</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <input type="file" name="file" id="importFile" class="form-control" required>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-check2"></i> OK
        </button>
        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Cancel
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="monthlyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Monthly Schedule List</h5>
          <small class="text-muted">Evaluate employee monthly DTR records for the selected period.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <div class="monthly-note mb-3">
          The list below uses the current branch, department, month, year, and cutoff filters.
        </div>

        <div class="table-responsive bg-white rounded-3 p-2 shadow-sm">
          <table class="table table-hover align-middle mb-0 w-100" id="monthlyTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="220" class="text-end">
                  <button type="button" class="btn btn-primary btn-sm fw-semibold" onclick="evaluateMonthlyAll()">
                    <i class="bi bi-check2-square"></i> Evaluate
                  </button>
                </th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="dtrAllModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">DTR All</h5>
          <small class="text-muted" id="dtrAllTitle">Employee DTR details</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <div class="table-responsive bg-white rounded-3 p-2 shadow-sm">
          <table class="table table-hover align-middle mb-0 w-100" id="dtrAllTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th>Date</th>
                <th>AM In</th>
                <th>AM Out</th>
                <th>PM In</th>
                <th>PM Out</th>
                <th>OT In</th>
                <th>OT Out</th>
                <th>Leave</th>
                <th>Prob</th>
                <th>OT DTR</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
const dtDom =
  "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

const dtrTable = $('#dtrTable').DataTable({
  deferRender: true,
  processing: true,
  paging: true,
  searching: true,
  ordering: false,
  lengthChange: true,
  autoWidth: false,
  responsive: false,
  scrollX: true,
  dom: dtDom,
  pageLength: 10,
  language: {
    emptyTable: 'No DTR records found.'
  },
  columnDefs: [
    { targets: [7], orderable: false, searchable: false, className: 'text-center' }
  ]
});

const monthlyTable = $('#monthlyTable').DataTable({
  deferRender: true,
  processing: true,
  paging: true,
  searching: true,
  ordering: false,
  lengthChange: true,
  autoWidth: false,
  responsive: false,
  scrollX: true,
  dom: dtDom,
  pageLength: 10,
  language: {
    emptyTable: 'No monthly schedule records found.'
  },
  columnDefs: [
    { targets: [2], orderable: false, searchable: false, className: 'text-end' }
  ]
});

const dtrAllTable = $('#dtrAllTable').DataTable({
  deferRender: true,
  processing: true,
  paging: true,
  searching: true,
  ordering: false,
  lengthChange: true,
  autoWidth: false,
  responsive: false,
  scrollX: true,
  dom: dtDom,
  pageLength: 10,
  language: {
    emptyTable: 'No DTR detail records found.'
  }
});

let dtrAutoTimer = null;
let importModal = null;
let monthlyModal = null;
let dtrAllModal = null;

$(document).ready(function () {
  importModal = new bootstrap.Modal(document.getElementById('importModal'));
  monthlyModal = new bootstrap.Modal(document.getElementById('monthlyModal'));
  dtrAllModal = new bootstrap.Modal(document.getElementById('dtrAllModal'));

  $('#dtrSearch').on('keyup', function () {
    dtrTable.search(this.value).draw();
  });

  $('#branch, #department, #periodMonth, #periodYear, #periodCutoff, #baseDateFrom, #baseDateTo').on('change', function () {
    autoLoadDtr();
  });

  $('#importForm').on('submit', function (e) {
    e.preventDefault();

    const file = document.getElementById('importFile').files[0];
    if (!file) {
      Swal.fire('Validation', 'Please choose a file.', 'warning');
      return;
    }

    const fd = new FormData(this);

    ajaxRequest({
      method: 'POST',
      url: @json(route('transaction.daily_time_record.dtr_record.import')),
      data: fd,
      processData: false,
      contentType: false,
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({
            icon: 'success',
            title: 'Imported!',
            text: res.message || 'Import complete.',
            timer: 1200,
            showConfirmButton: false
          });
          importModal.hide();
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Import failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Import failed.', 'error');
      }
    });
  });

  const s2Base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  if ($.fn.select2) {
    $('#branch').select2({
      ...s2Base,
      placeholder: 'All Branch',
      allowClear: true
    });

    $('#department').select2({
      ...s2Base,
      placeholder: 'All Department',
      allowClear: true
    });

    $('#periodMonth').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });

    $('#periodYear').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });

    $('#periodCutoff').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });
  }

  initPage();
});

function autoLoadDtr() {
  clearTimeout(dtrAutoTimer);
  dtrAutoTimer = setTimeout(function () {
    loadDtrRecords();
  }, 250);
}

function initPage() {
  Promise.all([
    load_Branch(),
    load_Department(),
    initPeriodDropdowns()
  ]).then(function () {
    setDefaultBaseDates();
    loadDtrRecords();
  }).catch(function () {
    setDefaultBaseDates();
    loadDtrRecords();
  });
}

function initPeriodDropdowns() {
  return new Promise(function (resolve) {
    const months = [
      { v: '01', t: 'January' },
      { v: '02', t: 'February' },
      { v: '03', t: 'March' },
      { v: '04', t: 'April' },
      { v: '05', t: 'May' },
      { v: '06', t: 'June' },
      { v: '07', t: 'July' },
      { v: '08', t: 'August' },
      { v: '09', t: 'September' },
      { v: '10', t: 'October' },
      { v: '11', t: 'November' },
      { v: '12', t: 'December' }
    ];

    const now = new Date();
    const curM = String(now.getMonth() + 1).padStart(2, '0');
    const curY = now.getFullYear();

    const $m = $('#periodMonth');
    $m.empty();

    months.forEach(function (x) {
      $m.append(`<option value="${x.v}" ${x.v === curM ? 'selected' : ''}>${x.t}</option>`);
    });

    const $y = $('#periodYear');
    $y.empty();

    for (let yy = curY - 10; yy <= curY; yy++) {
      $y.append(`<option value="${yy}" ${yy === curY ? 'selected' : ''}>${yy}</option>`);
    }

    if ($.fn.select2) {
      $m.trigger('change.select2');
      $y.trigger('change.select2');
      $('#periodCutoff').trigger('change.select2');
    }

    resolve();
  });
}

function getFilters() {
  return {
    branch: $('#branch').val() || '',
    department: $('#department').val() || '',
    month: $('#periodMonth').val(),
    year: $('#periodYear').val(),
    cutoff: $('#periodCutoff').val(),
    base_from: $('#baseDateFrom').val(),
    base_to: $('#baseDateTo').val()
  };
}

function setDefaultBaseDates() {
  const today = new Date().toISOString().slice(0, 10);

  if (!$('#baseDateFrom').val()) {
    $('#baseDateFrom').val(today);
  }

  if (!$('#baseDateTo').val()) {
    $('#baseDateTo').val(today);
  }
}

function load_Branch() {
  return new Promise(function (resolve) {
    ajaxRequest({
      method: 'GET',
      url: @json(route('setup.branch.load-branch')),
      data: null,
      successCallback: function (res) {
        const branches = res.data?.branches || res.branches || [];
        const $b = $('#branch');

        $b.empty().append('<option value="">All Branch</option>');

        branches.forEach(function (x) {
          $b.append(`<option value="${x.id}">${escapeHtml(x.name ?? '')}</option>`);
        });

        if ($.fn.select2) {
          $b.trigger('change.select2');
        }

        resolve();
      },
      errorCallback: function () {
        $('#branch').empty().append('<option value="">All Branch</option>');
        if ($.fn.select2) {
          $('#branch').trigger('change.select2');
        }
        resolve();
      }
    });
  });
}

function load_Department() {
  return new Promise(function (resolve) {
    ajaxRequest({
      method: 'GET',
      url: @json(route('setup.department.load-department')),
      data: null,
      successCallback: function (res) {
        const depts = res.data?.department || res.data?.departments || res.department || [];
        const $d = $('#department');

        $d.empty().append('<option value="">All Department</option>');

        depts.forEach(function (x) {
          $d.append(`<option value="${x.id}">${escapeHtml(x.name ?? '')}</option>`);
        });

        if ($.fn.select2) {
          $d.trigger('change.select2');
        }

        resolve();
      },
      errorCallback: function () {
        $('#department').empty().append('<option value="">All Department</option>');
        if ($.fn.select2) {
          $('#department').trigger('change.select2');
        }
        resolve();
      }
    });
  });
}

function loadDtrRecords() {
  const f = getFilters();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.load')),
    data: f,
    successCallback: function (res) {
      const list = res.data?.list || [];

      const rows = list.map(function (r) {
        const dtrid = r.dtrid || '';
        const empid = r.empid || '';
        const name = r.name || '';
        const status = r.status || '';
        const late = r.late || '0';
        const ot = r.ot || '0';

        const actions = `
          <div class="d-flex justify-content-center gap-1">
            <button type="button" class="btn btn-warning mini-btn" title="Adjust" onclick="adjustDtr('${escapeJs(dtrid)}','${escapeJs(name)}')">
              <i class="bi bi-pencil-square"></i>
            </button>
            <button type="button" class="btn btn-primary mini-btn" title="Evaluate" onclick="evaluateOneMonthly('${escapeJs(dtrid)}')">
              <i class="bi bi-check2-square"></i>
            </button>
            <button type="button" class="btn btn-primary mini-btn" title="OT Evaluate" onclick="evaluateOneOt('${escapeJs(dtrid)}')">
              <i class="bi bi-check2"></i>
            </button>
            <button type="button" class="btn btn-success mini-btn" title="Print" onclick="printDtrAll('${escapeJs(dtrid)}','${escapeJs(name)}')">
              <i class="bi bi-printer"></i>
            </button>
            <button type="button" class="btn btn-danger mini-btn" title="Delete" onclick="deleteOneDtr('${escapeJs(dtrid)}','${escapeJs(name)}')">
              <i class="bi bi-x-lg"></i>
            </button>
          </div>
        `;

        return [
          r.no ?? '',
          escapeHtml(dtrid),
          escapeHtml(empid),
          escapeHtml(name),
          escapeHtml(status),
          escapeHtml(late),
          escapeHtml(ot),
          actions
        ];
      });

      dtrTable.clear().rows.add(rows).draw(false);
      dtrTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR records.', 'error');
      dtrTable.clear().draw();
    }
  });
}

function openImportModal() {
  document.getElementById('importFile').value = '';
  importModal.show();
}

function openMonthlyModal() {
  monthlyModal.show();

  const f = getFilters();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.monthly.list')),
    data: f,
    successCallback: function (res) {
      const list = res.data?.list || [];

      const rows = list.map(function (r) {
        const empId = r.employee_id || '';
        const name = r.employee_name || '';

        const btn = `
          <button type="button" class="btn btn-warning btn-sm action-btn"
                  onclick="evaluateOneMonthly('${escapeJs(empId)}')">
            <i class="bi bi-clock-history"></i> Evaluate
          </button>
        `;

        return [
          r.no ?? '',
          escapeHtml(name),
          `<div class="text-end">${btn}</div>`
        ];
      });

      monthlyTable.clear().rows.add(rows).draw(false);
      monthlyTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      monthlyTable.clear().draw(false);
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load monthly schedule list.', 'error');
    }
  });
}

function adjustDtr(dtrid, name) {
  openDtrAll(dtrid, name);
}

function openDtrAll(dtrid, name) {
  const f = getFilters();

  $('#dtrAllTitle').text(name + ' (' + dtrid + ')');
  dtrAllModal.show();

  ajaxRequest({
    method: 'GET',
    url: @json(route('transaction.daily_time_record.dtr_record.dtr_all')),
    data: Object.assign({ dtrid: dtrid }, f),
    successCallback: function (res) {
      const list = res.data?.list || [];

      const rows = list.map(function (r) {
        return [
          escapeHtml(r.dtrdate ?? ''),
          escapeHtml(r.amin ?? ''),
          escapeHtml(r.amout ?? ''),
          escapeHtml(r.pmin ?? ''),
          escapeHtml(r.pmout ?? ''),
          escapeHtml(r.otin ?? ''),
          escapeHtml(r.otout ?? ''),
          escapeHtml(r.olev ?? ''),
          escapeHtml(r.cntprob ?? ''),
          escapeHtml(r.otdtr ?? '')
        ];
      });

      dtrAllTable.clear().rows.add(rows).draw(false);
      dtrAllTable.columns.adjust().draw(false);
    },
    errorCallback: function (xhr) {
      dtrAllTable.clear().draw(false);
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR detail.', 'error');
    }
  });
}

function printDtrAll(dtrid, name) {
  openDtrAll(dtrid, name);
}

function evaluateDtrAll() {
  const f = getFilters();

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.evaluate')),
    data: Object.assign({ _token: '{{ csrf_token() }}' }, f),
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({
          icon: 'success',
          title: 'Evaluated!',
          timer: 1200,
          showConfirmButton: false
        });
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Evaluate failed.', 'error');
    }
  });
}

function evaluateMonthlyAll() {
  const f = getFilters();

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.evaluate.monthly.all')),
    data: Object.assign({ _token: '{{ csrf_token() }}' }, f),
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({
          icon: 'success',
          title: 'Evaluated!',
          timer: 1200,
          showConfirmButton: false
        });
        monthlyModal.hide();
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Evaluate failed.', 'error');
    }
  });
}

function evaluateOneMonthly(empId) {
  const f = getFilters();

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.evaluate.one')),
    data: Object.assign({ _token: '{{ csrf_token() }}', emp_id: empId }, f),
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({
          icon: 'success',
          title: 'Evaluated!',
          timer: 900,
          showConfirmButton: false
        });
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Evaluate failed.', 'error');
    }
  });
}

function evaluateOneOt(dtrid) {
  const f = getFilters();

  ajaxRequest({
    method: 'POST',
    url: @json(route('transaction.daily_time_record.dtr_record.evaluate.ot.one')),
    data: Object.assign({ _token: '{{ csrf_token() }}', emp_id: dtrid }, f),
    successCallback: function (res) {
      if (res.status) {
        Swal.fire({
          icon: 'success',
          title: 'Evaluated!',
          timer: 900,
          showConfirmButton: false
        });
        loadDtrRecords();
      } else {
        Swal.fire('Error', res.message || 'OT Evaluate failed.', 'error');
      }
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'OT Evaluate failed.', 'error');
    }
  });
}

function deleteDtrBatch() {
  const f = getFilters();

  Swal.fire({
    icon: 'warning',
    title: 'Delete DTR?',
    text: 'This will delete DTR records for the selected filters.',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then(function (r) {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'DELETE',
      url: @json(route('transaction.daily_time_record.dtr_record.delete')),
      data: Object.assign({ _token: '{{ csrf_token() }}' }, f),
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            timer: 1100,
            showConfirmButton: false
          });
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Delete failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
      }
    });
  });
}

function deleteOneDtr(dtrid, name) {
  const f = getFilters();

  Swal.fire({
    icon: 'warning',
    title: 'Delete employee DTR?',
    text: 'This will delete the selected employee DTR for the period.',
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel'
  }).then(function (r) {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'DELETE',
      url: @json(route('transaction.daily_time_record.dtr_record.delete_one')),
      data: Object.assign({ _token: '{{ csrf_token() }}', dtrid: dtrid }, f),
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            timer: 1100,
            showConfirmButton: false
          });
          loadDtrRecords();
        } else {
          Swal.fire('Error', res.message || 'Delete failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
      }
    });
  });
}

function escapeHtml(str) {
  return String(str ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

function escapeJs(str) {
  return String(str ?? '')
    .replaceAll('\\', '\\\\')
    .replaceAll("'", "\\'")
    .replaceAll('"', '\\"')
    .replaceAll('\n', '\\n')
    .replaceAll('\r', '\\r');
}
</script>
@endpush