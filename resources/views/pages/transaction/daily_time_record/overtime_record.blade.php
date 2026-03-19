@extends('layouts.app')

@section('title', 'Overtime Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #otSearch{
    width:260px;
  }

  #overtimerecord .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #overtimerecord .dataTables_wrapper,
  #overtimerecord .dataTables_scroll,
  #overtimerecord .dataTables_scrollBody{
    width:100% !important;
  }

  #overtimerecord .dataTables_scrollBody{
    overflow:visible !important;
  }

  #otTable,
  #otPostTable{
    width:100% !important;
    margin:0 !important;
  }

  #otTable th,
  #otTable td,
  #otPostTable th,
  #otPostTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .ot-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .ot-filters .form-select,
  .ot-filters .form-control{
    height:38px;
  }

  .ot-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .ot-num{
    text-align:center;
    font-variant-numeric:tabular-nums;
  }

  .click-pill{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:110px;
    padding:6px 14px;
    border-radius:999px;
    font-size:.95rem;
    font-weight:600;
    background:#eff6ff;
    color:#2563eb;
    border:1px solid #bfdbfe;
    text-decoration:none;
    cursor:pointer;
    transition:all .15s ease-in-out;
  }

  .click-pill:hover{
    background:#dbeafe;
    color:#1d4ed8;
    border-color:#93c5fd;
  }

  .click-pill.disabled{
    background:#f1f5f9;
    color:#64748b;
    border:1px solid #cbd5e1;
    cursor:default;
    text-decoration:none;
  }

  #otPostModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #otPostModal .modal-header,
  #otPostModal .modal-footer{
    background:#f8fafc;
    border-color:#e9eef5;
  }

  #otPostEmployeeName{
    word-break:break-word;
  }

  .ot-post-total-box{
    font-size:1.4rem;
    font-weight:700;
    line-height:1;
  }

  .ot-hours-input{
    width:72px;
    height:30px;
    text-align:right;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="overtimerecord" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Overtime Record</h5>
        <small class="text-muted">Monitor employee overtime counts per monthly period.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="otSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="ot-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="otBranch">
              <option value="">All Branch</option>
              @foreach($branches as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="otDepartment">
              <option value="">All Department</option>
              @foreach($departments as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="otMonth">
              @php
                $months = [
                  1 => 'January',
                  2 => 'February',
                  3 => 'March',
                  4 => 'April',
                  5 => 'May',
                  6 => 'June',
                  7 => 'July',
                  8 => 'August',
                  9 => 'September',
                  10 => 'October',
                  11 => 'November',
                  12 => 'December'
                ];
                $curM = (int) date('n');
                $curY = (int) date('Y');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="otYear">
              @for($y = $curY; $y >= 2015; $y--)
                <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="otCutoff">
              <option value="15" selected>15th of the Month</option>
              <option value="30">30th of the Month</option>
              <option value="1530">One Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="otTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="120">Em ID</th>
              <th>Name</th>
              <th width="160" class="text-center">No. of OT</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="otPostModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-3" id="otPostEmployeeName">Employee</div>

        <div class="table-responsive mb-3">
          <table class="table table-bordered align-middle mb-0 w-100" id="otPostTable">
            <thead class="table-light">
              <tr>
                <th width="70">No.</th>
                <th>Date</th>
                <th width="120">No of Hr</th>
                <th width="120">% Rate</th>
                <th width="140">Rate per Hr</th>
                <th width="140">Total</th>
              </tr>
            </thead>
            <tbody></tbody>
            <tfoot>
              <tr>
                <th colspan="5" class="text-end">Total</th>
                <th id="otPostGrandTotal">0.00</th>
              </tr>
            </tfoot>
          </table>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-md-2">
            <label class="form-label">Post Period</label>
            <select class="form-select" id="otPostMonth">
              @foreach($months as $k => $v)
                <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label">&nbsp;</label>
            <select class="form-select" id="otPostYear">
              @for($y = $curY; $y >= 2015; $y--)
                <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">&nbsp;</label>
            <select class="form-select" id="otPostCutoff">
              <option value="15">15th of the Month</option>
              <option value="30">30th of the Month</option>
              <option value="1530">One Month</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Type of Benefit</label>
            <select class="form-select" id="otBenefitType"></select>
          </div>
          <div class="col-md-2">
            <div class="text-muted small mb-1">Total</div>
            <div class="ot-post-total-box" id="otPostSummaryAmount">0.00</div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-success" onclick="submitOtPost()">Post</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const loadUrl = @json(route('transaction.daily_time_record.overtime_record.load'));
  const benefitUrl = @json(route('transaction.daily_time_record.overtime_record.benefits'));
  const postFormUrl = @json(route('transaction.daily_time_record.overtime_record.post_form'));
  const postSaveUrl = @json(route('transaction.daily_time_record.overtime_record.post_save'));

  let otPostModal = new bootstrap.Modal(document.getElementById('otPostModal'));
  let otPostState = {
    dtrid: '',
    employeeName: '',
    payload: null
  };

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const otTable = $('#otTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    pageLength: 10,
    language: {
      emptyTable: 'No overtime records found.'
    },
    columnDefs: [
      { targets: [3], className: 'ot-num' }
    ]
  });

  const otPostTable = $('#otPostTable').DataTable({
    deferRender: true,
    processing: false,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    pageLength: 25,
    language: {
      emptyTable: 'No overtime rows found.'
    }
  });

  const s2Base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  if ($.fn.select2) {
    $('#otBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
    $('#otDepartment').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
    $('#otMonth').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#otYear').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#otCutoff').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#otPostMonth').select2({ ...s2Base, dropdownParent: $('#otPostModal'), minimumResultsForSearch: Infinity });
    $('#otPostYear').select2({ ...s2Base, dropdownParent: $('#otPostModal'), minimumResultsForSearch: Infinity });
    $('#otPostCutoff').select2({ ...s2Base, dropdownParent: $('#otPostModal'), minimumResultsForSearch: Infinity });
    $('#otBenefitType').select2({ ...s2Base, dropdownParent: $('#otPostModal') });
  }

  $('#otSearch').on('keyup', function () {
    otTable.search(this.value).draw();
  });

  $('#otBranch, #otDepartment, #otMonth, #otYear, #otCutoff').on('change', function () {
    loadOtRecord();
  });

  loadBenefitTypes();
  loadOtRecord();

  function getOtFilters() {
    return {
      branch: $('#otBranch').val(),
      department: $('#otDepartment').val(),
      month: $('#otMonth').val(),
      year: $('#otYear').val(),
      cutoff: $('#otCutoff').val()
    };
  }

  function loadBenefitTypes() {
    ajaxRequest({
      method: 'GET',
      url: benefitUrl,
      data: null,
      successCallback: function (res) {
        const items = res.data || [];
        let html = '<option value="">Select Benefit Type</option>';
        items.forEach(function (item) {
          html += `<option value="${escapeHtml(item.value)}">${escapeHtml(item.text)}</option>`;
        });
        $('#otBenefitType').html(html).trigger('change');
      },
      errorCallback: function () {
        $('#otBenefitType').html('<option value="">Select Benefit Type</option>').trigger('change');
      }
    });
  }

  function loadOtRecord() {
    ajaxRequest({
      method: 'GET',
      url: loadUrl,
      data: getOtFilters(),
      successCallback: function (res) {
        const list = res.data?.list || [];

        const rows = list.map(function (r, idx) {
          const totalMinutes = Number(r.total_ot_minutes || 0);
          const otHtml = totalMinutes > 0
            ? `<span class="click-pill" onclick="window.openOtPostModal('${escapeJs(r.dtrid ?? '')}','${escapeJs(r.name ?? '')}')">${escapeHtml(r.no_ot ?? '0')}</span>`
            : `<span class="click-pill disabled">${escapeHtml(r.no_ot ?? '0')}</span>`;

          return [
            idx + 1,
            escapeHtml(r.employee_id ?? ''),
            escapeHtml(r.name ?? ''),
            otHtml
          ];
        });

        otTable.clear().rows.add(rows).draw(false);
        otTable.columns.adjust().draw(false);
      },
      errorCallback: function () {
        otTable.clear().draw(false);
        Swal.fire('Error', 'Unable to load overtime record.', 'error');
      }
    });
  }

  window.openOtPostModal = function (dtrid, name) {
    const filters = getOtFilters();

    otPostState.dtrid = dtrid;
    otPostState.employeeName = name;
    otPostState.payload = null;

    $('#otPostEmployeeName').text(name);
    $('#otPostMonth').val(filters.month).trigger('change');
    $('#otPostYear').val(filters.year).trigger('change');
    $('#otPostCutoff').val(filters.cutoff).trigger('change');

    otPostModal.show();

    ajaxRequest({
      method: 'GET',
      url: postFormUrl,
      data: Object.assign({ dtrid: dtrid }, filters),
      successCallback: function (res) {
        otPostState.payload = res.data || {};
        fillOtPostModal(otPostState.payload);
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load OT post form.', 'error');
      }
    });
  };

  function fillOtPostModal(data) {
    const rows = data.rows || [];
    const tableRows = rows.map(function (r, idx) {
      return [
        r.no ?? (idx + 1),
        escapeHtml(r.date ?? ''),
        `<input type="number" min="0" step="0.01" class="form-control form-control-sm ot-hours-input" value="${escapeHtml(r.hours ?? 0)}" onchange="window.updateOtRow(${idx}, this.value)">`,
        escapeHtml(r.rate_percent_text ?? '130.00'),
        escapeHtml(r.rate_per_hour_text ?? '0.00'),
        escapeHtml(r.total_text ?? '0.00')
      ];
    });

    otPostTable.clear().rows.add(tableRows).draw(false);
    $('#otPostGrandTotal').text(data.grand_total_text ?? '0.00');
    $('#otPostSummaryAmount').text(data.grand_total_text ?? '0.00');
  }

  window.updateOtRow = function (index, hoursValue) {
    if (!otPostState.payload || !otPostState.payload.rows || !otPostState.payload.rows[index]) {
      return;
    }

    const row = otPostState.payload.rows[index];
    const hours = parseFloat(hoursValue || 0);
    row.hours = hours;
    row.total = hours * parseFloat(row.rate_per_hour || 0) * (parseFloat(row.rate_percent || 0) / 100);
    row.total_text = formatMoney(row.total);

    otPostState.payload.rows[index] = row;
    otPostState.payload.grand_total = otPostState.payload.rows.reduce(function (sum, x) {
      return sum + parseFloat(x.total || 0);
    }, 0);
    otPostState.payload.grand_total_text = formatMoney(otPostState.payload.grand_total);

    fillOtPostModal(otPostState.payload);
  };

  window.submitOtPost = function () {
    const filters = getOtFilters();

    ajaxRequest({
      method: 'POST',
      url: postSaveUrl,
      data: {
        _token: '{{ csrf_token() }}',
        dtrid: otPostState.dtrid,
        month: filters.month,
        year: filters.year,
        cutoff: filters.cutoff,
        post_month: $('#otPostMonth').val(),
        post_year: $('#otPostYear').val(),
        post_cutoff: $('#otPostCutoff').val(),
        benefit_id: $('#otBenefitType').val(),
        rows: JSON.stringify(otPostState.payload?.rows || [])
      },
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Posted!', text: res.message || 'Overtime posted successfully.', timer: 1200, showConfirmButton: false });
          otPostModal.hide();
          loadOtRecord();
        } else {
          Swal.fire('Error', res.message || 'Overtime post failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Overtime post failed.', 'error');
      }
    });
  };

  function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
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

});
</script>
@endpush
