@extends('layouts.app')

@section('title', 'Late Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #lateSearch{
    width:260px;
  }

  #laterecord .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #laterecord .dataTables_wrapper,
  #laterecord .dataTables_scroll,
  #laterecord .dataTables_scrollBody{
    width:100% !important;
  }

  #laterecord .dataTables_scrollBody{
    overflow:visible !important;
  }

  #lateTable,
  #latePostedTable{
    width:100% !important;
    margin:0 !important;
  }

  #lateTable th,
  #lateTable td,
  #latePostedTable th,
  #latePostedTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .late-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .late-filters .form-select,
  .late-filters .form-control{
    height:38px;
  }

  .late-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .late-num{
    text-align:center;
    font-variant-numeric:tabular-nums;
  }

  .mini-btn{
    width:30px;
    height:28px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:6px;
    font-size:12px;
  }

  #latePostModal .modal-content,
  #latePostedListModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #latePostModal .modal-header,
  #latePostedListModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9eef5;
  }

  #latePostModal .modal-footer,
  #latePostedListModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9eef5;
  }

  #latePostEmployeeName,
  #latePostedEmployeeName{
    word-break:break-word;
  }

  .post-mini-input{
    width:100%;
    max-width:110px;
    height:32px;
    text-align:right;
    margin:0 auto;
  }

  .late-post-wrap table,
  .late-post-wrap td,
  .late-post-wrap th{
    font-size:.95rem;
  }

  .late-post-wrap .nav-tabs .nav-link{
    border-radius:8px 8px 0 0;
  }

  .late-post-wrap .summary-table td,
  .late-post-wrap .summary-table th{
    padding:.45rem .6rem;
    text-align:center;
  }

  .late-post-wrap .summary-table td.label-cell,
  .late-post-wrap .summary-table th.label-cell{
    text-align:left;
    width:110px;
  }

  .late-post-total{
    font-weight:700;
  }

  .post-form-actions .form-select,
  .post-form-actions .form-control{
    height:38px;
  }

  .post-value-cell{
    background:#fff;
  }

  .posted-delete-btn{
    width:28px;
    height:28px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:6px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="laterecord" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Late Record</h5>
        <small class="text-muted">Monitor employee late counts per monthly period.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="lateSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="late-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="lateBranch">
              <option value="">All Branch</option>
              @foreach($branches as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="lateDepartment">
              <option value="">All Department</option>
              @foreach($departments as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="lateMonth">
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
            <select class="form-select" id="lateYear">
              @for($y = $curY; $y >= 2015; $y--)
                <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="lateCutoff">
              <option value="1" selected>15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">One Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="lateTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="120">Em ID</th>
              <th>Name</th>
              <th width="140" class="text-center">No. of Late</th>
              <th width="140" class="text-center"># post Late</th>
              <th width="160" class="text-center"># of Acc Late</th>
              <th width="110" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="latePostModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg late-post-wrap">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">Post Form</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-2" id="latePostEmployeeName">Employee</div>

        <ul class="nav nav-tabs mb-3" id="latePostTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active" id="late-salary-tab" data-bs-toggle="tab" data-bs-target="#lateSalaryPane" type="button" role="tab">
              Salary
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="late-leave-tab" data-bs-toggle="tab" data-bs-target="#lateLeavePane" type="button" role="tab">
              Leave Credit
            </button>
          </li>
        </ul>

        <div class="tab-content">
          <div class="tab-pane fade show active" id="lateSalaryPane" role="tabpanel">
            <div class="table-responsive">
              <table class="table table-bordered summary-table mb-3">
                <thead>
                  <tr>
                    <th class="label-cell"></th>
                    <th>Late</th>
                    <th>Post</th>
                    <th>Salary</th>
                    <th>Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="label-cell">Day(s)</td>
                    <td id="lateSalaryLateDays">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryPostDays"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateDays"></td>
                    <td id="lateSalaryTotalDays">0.00</td>
                  </tr>
                  <tr>
                    <td class="label-cell">Hour(s)</td>
                    <td id="lateSalaryLateHours">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryPostHours"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateHours"></td>
                    <td id="lateSalaryTotalHours">0.00</td>
                  </tr>
                  <tr>
                    <td class="label-cell">Minute(s)</td>
                    <td id="lateSalaryLateMinutes">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryPostMinutes"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateMinutes"></td>
                    <td id="lateSalaryTotalMinutes">0.00</td>
                  </tr>
                  <tr>
                    <td colspan="4" class="text-end late-post-total">Total</td>
                    <td class="late-post-total" id="lateSalaryGrandTotal">0.00</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="row g-2 align-items-end post-form-actions">
              <div class="col-md-3">
                <label class="form-label">Post Period</label>
                <select class="form-select" id="lateSalaryPostMonth">
                  @foreach($months as $k => $v)
                    <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">&nbsp;</label>
                <select class="form-select" id="lateSalaryPostYear">
                  @for($y = $curY; $y >= 2015; $y--)
                    <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
                  @endfor
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label">&nbsp;</label>
                <select class="form-select" id="lateSalaryPostCutoff">
                  <option value="1">15th of the Month</option>
                  <option value="2">30th of the Month</option>
                  <option value="3">One Month</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Deduction</label>
                <select class="form-select" id="lateSalaryDeductionType"></select>
              </div>
              <div class="col-md-2 d-grid">
                <button type="button" class="btn btn-success" onclick="submitLateSalaryPost()">Post</button>
              </div>
            </div>
          </div>

          <div class="tab-pane fade" id="lateLeavePane" role="tabpanel">
            <div class="table-responsive">
              <table class="table table-bordered summary-table mb-3">
                <thead>
                  <tr>
                    <th>SL Rem: <span id="lateLeaveSlRem">0</span></th>
                    <th>VL Rem: <span id="lateLeaveVlRem">0</span></th>
                    <th colspan="2">Total Leave Remaining: <span id="lateLeaveTotalRem">0</span></th>
                  </tr>
                  <tr>
                    <th class="label-cell"></th>
                    <th>Late</th>
                    <th>SL Post</th>
                    <th>VL Post</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="label-cell">Day(s)</td>
                    <td id="lateLeaveLateDays">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveSlDays"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveVlDays"></td>
                  </tr>
                  <tr>
                    <td class="label-cell">Hour(s)</td>
                    <td id="lateLeaveLateHours">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveSlHours"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveVlHours"></td>
                  </tr>
                  <tr>
                    <td class="label-cell">Minute(s)</td>
                    <td id="lateLeaveLateMinutes">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveSlMinutes"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveVlMinutes"></td>
                  </tr>
                  <tr>
                    <td colspan="2" class="text-end late-post-total">Total</td>
                    <td class="late-post-total" id="lateLeaveSlTotal">0.000</td>
                    <td class="late-post-total" id="lateLeaveVlTotal">0.000</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="row g-2 align-items-end post-form-actions">
              <div class="col-md-4">
                <label class="form-label">Post Date</label>
                <input type="date" class="form-control" id="lateLeavePostDate">
              </div>
              <div class="col-md-2 d-grid">
                <button type="button" class="btn btn-success" onclick="submitLateLeavePost()">Post</button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="latePostedListModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-3" id="latePostedEmployeeName">Employee</div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="latePostedTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Period</th>
                <th width="150">No of Late</th>
                <th width="150">Remark</th>
                <th width="70" class="text-center"></th>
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
$(document).ready(function () {

  const loadUrl = @json(route('transaction.daily_time_record.late_record.load'));
  const latePostFormUrl = @json(route('transaction.daily_time_record.late_record.post_form'));
  const latePostSalaryUrl = @json(route('transaction.daily_time_record.late_record.post_salary'));
  const latePostLeaveUrl = @json(route('transaction.daily_time_record.late_record.post_leave'));
  const latePostedListUrl = @json(route('transaction.daily_time_record.late_record.posted_list'));
  const latePostedDeleteUrl = @json(route('transaction.daily_time_record.late_record.posted_delete'));
  const lateDeductionsUrl = @json(route('transaction.daily_time_record.late_record.deductions'));

  let latePostModal = new bootstrap.Modal(document.getElementById('latePostModal'));
  let latePostedListModal = new bootstrap.Modal(document.getElementById('latePostedListModal'));

  let latePostState = {
    dtrid: '',
    employeeName: '',
    payload: null
  };

  let lateListState = {
    dtrid: '',
    employeeName: ''
  };

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const lateTable = $('#lateTable').DataTable({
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
      emptyTable: 'No late records found.'
    },
    columnDefs: [
      { targets: [3, 4, 5], className: 'late-num' },
      { targets: [6], className: 'text-center', orderable: false, searchable: false }
    ]
  });

  const latePostedTable = $('#latePostedTable').DataTable({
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
      emptyTable: 'No posted late records found.'
    },
    columnDefs: [
      { targets: [4], className: 'text-center', orderable: false, searchable: false }
    ]
  });

  const s2Base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  if ($.fn.select2) {
    $('#lateBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
    $('#lateDepartment').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
    $('#lateMonth').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#lateYear').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#lateCutoff').select2({ ...s2Base, minimumResultsForSearch: Infinity });
    $('#lateSalaryPostMonth').select2({ ...s2Base, dropdownParent: $('#latePostModal'), minimumResultsForSearch: Infinity });
    $('#lateSalaryPostYear').select2({ ...s2Base, dropdownParent: $('#latePostModal'), minimumResultsForSearch: Infinity });
    $('#lateSalaryPostCutoff').select2({ ...s2Base, dropdownParent: $('#latePostModal'), minimumResultsForSearch: Infinity });
    $('#lateSalaryDeductionType').select2({ ...s2Base, dropdownParent: $('#latePostModal') });
  }

  $('#lateSearch').on('keyup', function () {
    lateTable.search(this.value).draw();
  });

  $('#lateBranch, #lateDepartment, #lateMonth, #lateYear, #lateCutoff').on('change', function () {
    loadLateRecord();
  });

  $('#lateSalaryPostDays, #lateSalaryPostHours, #lateSalaryPostMinutes, #lateSalaryRateDays, #lateSalaryRateHours, #lateSalaryRateMinutes').on('input', computeLateSalaryTotals);
  $('#lateLeaveSlDays, #lateLeaveSlHours, #lateLeaveSlMinutes, #lateLeaveVlDays, #lateLeaveVlHours, #lateLeaveVlMinutes').on('input', computeLateLeaveTotals);

  loadLateRecord();

  function getLateFilters() {
    return {
      branch: $('#lateBranch').val(),
      department: $('#lateDepartment').val(),
      month: $('#lateMonth').val(),
      year: $('#lateYear').val(),
      cutoff: $('#lateCutoff').val()
    };
  }

  function loadLateRecord() {
    ajaxRequest({
      method: 'GET',
      url: loadUrl,
      data: getLateFilters(),
      successCallback: function (res) {
        const list = res.data?.list || [];

        const rows = list.map(function (r, idx) {
          const hasAcc = Number(r.acc_minutes || 0) > 0;

          const actionHtml = `
            <div class="d-flex justify-content-center gap-1">
              <button
                type="button"
                class="btn btn-sm btn-outline-success"
                title="Post"
                onclick="window.openLatePostModalFromLateRecord('${escapeJs(r.dtrid ?? '')}','${escapeJs(r.name ?? '')}')"
                ${hasAcc ? '' : 'disabled'}
              >
                <i class="bi bi-pencil-square"></i>
              </button>
              <button
                type="button"
                class="btn btn-outline-primary mini-btn"
                title="View List"
                onclick="window.openLatePostedListFromLateRecord('${escapeJs(r.dtrid ?? '')}','${escapeJs(r.name ?? '')}')"
              >
                <i class="bi bi-eye"></i>
              </button>
            </div>
          `;

          return [
            idx + 1,
            escapeHtml(r.emp_id ?? ''),
            escapeHtml(r.name ?? ''),
            escapeHtml(r.no_late ?? '0'),
            escapeHtml(r.post_late ?? '0'),
            escapeHtml(r.acc_late ?? '0'),
            actionHtml
          ];
        });

        lateTable.clear().rows.add(rows).draw(false);
        lateTable.columns.adjust().draw(false);
      },
      errorCallback: function () {
        lateTable.clear().draw(false);
        Swal.fire('Error', 'Unable to load late record.', 'error');
      }
    });
  }

  window.openLatePostModalFromLateRecord = function (dtrid, name) {
    const filters = getLateFilters();

    latePostState.dtrid = dtrid;
    latePostState.employeeName = name;
    latePostState.payload = null;

    $('#latePostEmployeeName').text(name);
    $('#lateSalaryPostMonth').val(filters.month).trigger('change');
    $('#lateSalaryPostYear').val(filters.year).trigger('change');
    $('#lateSalaryPostCutoff').val(filters.cutoff).trigger('change');
    $('#lateLeavePostDate').val(new Date().toISOString().slice(0, 10));

    loadDeductions();
    latePostModal.show();

    ajaxRequest({
      method: 'GET',
      url: latePostFormUrl,
      data: Object.assign({ dtrid: dtrid }, filters),
      successCallback: function (res) {
        latePostState.payload = res.data || {};
        fillLatePostModal(latePostState.payload);
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load post form.', 'error');
      }
    });
  };

  function loadDeductions() {
    ajaxRequest({
      method: 'GET',
      url: lateDeductionsUrl,
      data: null,
      successCallback: function (res) {
        const items = res.data || [];
        let html = '<option value="">Select Deduction</option>';

        items.forEach(function (item) {
          html += `<option value="${escapeHtml(item.value)}">${escapeHtml(item.text)}</option>`;
        });

        $('#lateSalaryDeductionType').html(html).trigger('change');
      },
      errorCallback: function () {
        $('#lateSalaryDeductionType').html('<option value="">Select Deduction</option>').trigger('change');
      }
    });
  }

  window.openLatePostedListFromLateRecord = function (dtrid, name) {
    lateListState.dtrid = dtrid;
    lateListState.employeeName = name;

    $('#latePostedEmployeeName').text(name);
    latePostedListModal.show();

    ajaxRequest({
      method: 'GET',
      url: latePostedListUrl,
      data: { dtrid: dtrid },
      successCallback: function (res) {
        const list = res.data?.list || [];
        const rows = list.map(function (r, idx) {
          return [
            idx + 1,
            escapeHtml(r.period ?? ''),
            escapeHtml(r.no_late ?? '0'),
            escapeHtml(r.remark ?? ''),
            `
              <button
                type="button"
                class="btn btn-danger posted-delete-btn"
                onclick="window.deleteLatePostedItem('${escapeJs(r.id)}')"
                title="Delete"
              >
                <i class="bi bi-x-lg"></i>
              </button>
            `
          ];
        });

        latePostedTable.clear().rows.add(rows).draw(false);
        latePostedTable.columns.adjust().draw(false);
      },
      errorCallback: function (xhr) {
        latePostedTable.clear().draw(false);
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load posted list.', 'error');
      }
    });
  };

  window.deleteLatePostedItem = function (id) {
    Swal.fire({
      icon: 'warning',
      title: 'Delete posted item?',
      text: 'This posted late entry will be removed.',
      showCancelButton: true,
      confirmButtonText: 'Yes, delete',
      cancelButtonText: 'Cancel'
    }).then(function (r) {
      if (!r.isConfirmed) {
        return;
      }

      ajaxRequest({
        method: 'DELETE',
        url: latePostedDeleteUrl,
        data: {
          _token: '{{ csrf_token() }}',
          id: id
        },
        successCallback: function (res) {
          if (res.status) {
            Swal.fire({ icon: 'success', title: 'Deleted!', timer: 1000, showConfirmButton: false });
            window.openLatePostedListFromLateRecord(lateListState.dtrid, lateListState.employeeName);
            loadLateRecord();
          } else {
            Swal.fire('Error', res.message || 'Delete failed.', 'error');
          }
        },
        errorCallback: function (xhr) {
          Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
        }
      });
    });
  };

  function fillLatePostModal(data) {
    const salary = data.salary || {};
    const leave = data.leave || {};

    $('#lateSalaryLateDays').text(salary.days?.late ?? 0);
    $('#lateSalaryPostDays').val(salary.days?.post ?? 0);
    $('#lateSalaryRateDays').val(salary.days?.rate ?? 0);
    $('#lateSalaryTotalDays').text(formatMoney(salary.days?.total ?? 0));

    $('#lateSalaryLateHours').text(salary.hours?.late ?? 0);
    $('#lateSalaryPostHours').val(salary.hours?.post ?? 0);
    $('#lateSalaryRateHours').val(salary.hours?.rate ?? 0);
    $('#lateSalaryTotalHours').text(formatMoney(salary.hours?.total ?? 0));

    $('#lateSalaryLateMinutes').text(salary.minutes?.late ?? 0);
    $('#lateSalaryPostMinutes').val(salary.minutes?.post ?? 0);
    $('#lateSalaryRateMinutes').val(salary.minutes?.rate ?? 0);
    $('#lateSalaryTotalMinutes').text(formatMoney(salary.minutes?.total ?? 0));
    $('#lateSalaryGrandTotal').text(formatMoney(salary.grand_total ?? 0));

    $('#lateLeaveSlRem').text(formatLeaveTotal(leave.sl_remaining ?? 0));
    $('#lateLeaveVlRem').text(formatLeaveTotal(leave.vl_remaining ?? 0));
    $('#lateLeaveTotalRem').text(formatLeaveTotal(leave.total_remaining ?? 0));

    $('#lateLeaveLateDays').text(leave.days?.late ?? 0);
    $('#lateLeaveSlDays').val(leave.days?.sl_post ?? 0);
    $('#lateLeaveVlDays').val(leave.days?.vl_post ?? 0);

    $('#lateLeaveLateHours').text(leave.hours?.late ?? 0);
    $('#lateLeaveSlHours').val(leave.hours?.sl_post ?? 0);
    $('#lateLeaveVlHours').val(leave.hours?.vl_post ?? 0);

    $('#lateLeaveLateMinutes').text(leave.minutes?.late ?? 0);
    $('#lateLeaveSlMinutes').val(leave.minutes?.sl_post ?? 0);
    $('#lateLeaveVlMinutes').val(leave.minutes?.vl_post ?? 0);

    $('#lateLeaveSlTotal').text(formatLeaveTotal(leave.sl_total ?? 0));
    $('#lateLeaveVlTotal').text(formatLeaveTotal(leave.vl_total ?? 0));

    computeLateSalaryTotals();
    computeLateLeaveTotals();
  }

  function computeLateSalaryTotals() {
    const postDays = parseFloat($('#lateSalaryPostDays').val() || 0);
    const postHours = parseFloat($('#lateSalaryPostHours').val() || 0);
    const postMinutes = parseFloat($('#lateSalaryPostMinutes').val() || 0);

    const dayRate = parseFloat($('#lateSalaryRateDays').val() || 0);
    const hourRate = parseFloat($('#lateSalaryRateHours').val() || 0);
    const minuteRate = parseFloat($('#lateSalaryRateMinutes').val() || 0);

    const totalDays = postDays * dayRate;
    const totalHours = postHours * hourRate;
    const totalMinutes = postMinutes * minuteRate;

    $('#lateSalaryTotalDays').text(formatMoney(totalDays));
    $('#lateSalaryTotalHours').text(formatMoney(totalHours));
    $('#lateSalaryTotalMinutes').text(formatMoney(totalMinutes));
    $('#lateSalaryGrandTotal').text(formatMoney(totalDays + totalHours + totalMinutes));
  }

  function computeLateLeaveTotals() {
    const slTotal =
      parseFloat($('#lateLeaveSlDays').val() || 0) +
      parseFloat($('#lateLeaveSlHours').val() || 0) +
      parseFloat($('#lateLeaveSlMinutes').val() || 0);

    const vlTotal =
      parseFloat($('#lateLeaveVlDays').val() || 0) +
      parseFloat($('#lateLeaveVlHours').val() || 0) +
      parseFloat($('#lateLeaveVlMinutes').val() || 0);

    $('#lateLeaveSlTotal').text(formatLeaveTotal(slTotal));
    $('#lateLeaveVlTotal').text(formatLeaveTotal(vlTotal));
  }

  window.submitLateSalaryPost = function () {
    const filters = getLateFilters();

    ajaxRequest({
      method: 'POST',
      url: latePostSalaryUrl,
      data: {
        _token: '{{ csrf_token() }}',
        dtrid: latePostState.dtrid,
        month: filters.month,
        year: filters.year,
        cutoff: filters.cutoff,
        post_month: $('#lateSalaryPostMonth').val(),
        post_year: $('#lateSalaryPostYear').val(),
        post_cutoff: $('#lateSalaryPostCutoff').val(),
        deduction_type: $('#lateSalaryDeductionType').val(),
        post_days: $('#lateSalaryPostDays').val(),
        post_hours: $('#lateSalaryPostHours').val(),
        post_minutes: $('#lateSalaryPostMinutes').val(),
        salary_day: $('#lateSalaryRateDays').val(),
        salary_hour: $('#lateSalaryRateHours').val(),
        salary_minute: $('#lateSalaryRateMinutes').val()
      },
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Posted!', text: res.message || 'Late salary posted successfully.', timer: 1200, showConfirmButton: false });
          latePostModal.hide();
          loadLateRecord();
        } else {
          Swal.fire('Error', res.message || 'Late salary post failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Late salary post failed.', 'error');
      }
    });
  };

  window.submitLateLeavePost = function () {
    const filters = getLateFilters();

    ajaxRequest({
      method: 'POST',
      url: latePostLeaveUrl,
      data: {
        _token: '{{ csrf_token() }}',
        dtrid: latePostState.dtrid,
        month: filters.month,
        year: filters.year,
        cutoff: filters.cutoff,
        post_date: $('#lateLeavePostDate').val(),
        sl_days: $('#lateLeaveSlDays').val(),
        sl_hours: $('#lateLeaveSlHours').val(),
        sl_minutes: $('#lateLeaveSlMinutes').val(),
        vl_days: $('#lateLeaveVlDays').val(),
        vl_hours: $('#lateLeaveVlHours').val(),
        vl_minutes: $('#lateLeaveVlMinutes').val()
      },
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({ icon: 'success', title: 'Posted!', text: res.message || 'Late leave credit posted successfully.', timer: 1200, showConfirmButton: false });
          latePostModal.hide();
          loadLateRecord();
        } else {
          Swal.fire('Error', res.message || 'Late leave post failed.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Late leave post failed.', 'error');
      }
    });
  };

  function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function formatLeaveTotal(value) {
    return Number(value || 0).toFixed(3);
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
