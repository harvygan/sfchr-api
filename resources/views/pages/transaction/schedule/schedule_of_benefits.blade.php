@extends('layouts.app')

@section('title', 'Schedule of Benefits')

@push('styles')
<style>
  #sobSearch{
    width:260px;
  }

  #schedbenefits .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }

  #schedbenefits .dataTables_wrapper,
  #schedbenefits .dataTables_scroll,
  #schedbenefits .dataTables_scrollBody{
    width:100% !important;
  }

  #schedbenefits .dataTables_scrollBody{
    overflow:visible !important;
  }

  #sobTable,
  #sobPickTable{
    width:100% !important;
    margin:0 !important;
  }

  #sobTable th,
  #sobTable td,
  #sobPickTable th,
  #sobPickTable td{
    vertical-align:middle;
  }

  #sobTable thead th,
  #sobPickTable thead th{
    white-space:nowrap;
  }

  #sobTable tbody td,
  #sobPickTable tbody td{
    white-space:nowrap;
  }

  #sobTable tbody td:nth-child(2),
  #sobPickTable tbody td:nth-child(3){
    white-space:normal;
  }

  .sob-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .sob-filters .form-select,
  .sob-filters .form-control{
    height:38px;
  }

  .sob-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .rate-select,
  .schedtype-select{
    height:36px;
    min-width:170px;
  }

  .schedule-pill{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:6px 12px;
    border-radius:999px;
    background:#f8fafc;
    border:1px solid #e2e8f0;
    color:#334155;
    font-weight:600;
    font-size:.82rem;
    white-space:nowrap;
  }

  .pick-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    border-radius:10px;
    font-weight:600;
    white-space:nowrap;
  }

  .action-btn{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:10px;
  }

  #sobModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #sobModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9eef5;
  }

  #sobModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9eef5;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="schedbenefits" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Schedule of Benefits</h5>
        <small class="text-muted">Manage scheduled benefits and employee benefit share per payroll period.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="sobSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search benefit..."
        >

        @can('Benefit Schedule Create')
        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openSobModal()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="sob-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">View Schedule Type</label>
            <select class="form-select" id="monthlyPeriod">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3" selected>15th and 30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-8 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Changing schedule type automatically refreshes the scheduled benefits list.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="sobTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Benefit Name</th>
              <th width="220">Employee Share</th>
              <th width="220" class="text-center">Schedule Type</th>
              <th width="120" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="sobModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="sobAddForm" class="modal-content border-0 shadow">
      @csrf

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">Add Benefit Schedule</h5>
          <small class="text-muted">Select the schedule type first, then choose the benefit to include.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-4">

        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Schedule Type</label>
            <select class="form-select" id="sob_modal_period">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th and 30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-8 col-md-6">
            <label class="form-label fw-semibold d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Only benefits not yet assigned to the selected schedule type will appear below.
            </div>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="sobPickTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Benefit Name</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>

      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Close
        </button>
      </div>

    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const sobTable = $('#sobTable').DataTable({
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
      emptyTable: 'No scheduled benefits found.'
    },
    columnDefs: [
      { targets: 0, className: 'text-center' },
      { targets: 2, orderable: false, searchable: false },
      { targets: 3, className: 'text-center', orderable: false, searchable: false },
      { targets: 4, className: 'text-center', orderable: false, searchable: false }
    ]
  });

  const sobPickTable = $('#sobPickTable').DataTable({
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
      emptyTable: 'No available benefits found.'
    },
    columnDefs: [
      { targets: 0, className: 'text-center' },
      { targets: 3, className: 'text-center', orderable: false, searchable: false }
    ]
  });

  const s2Base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  if ($.fn.select2) {
    $('#monthlyPeriod').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity
    });

    $('#sob_modal_period').select2({
      ...s2Base,
      minimumResultsForSearch: Infinity,
      dropdownParent: $('#sobModal')
    });
  }

  $('#sobSearch').on('keyup', function () {
    sobTable.search(this.value).draw();
  });

  $('#monthlyPeriod').on('change', function () {
    loadScheduleBenefits();
  });

  $('#sob_modal_period').on('change', function () {
    loadBenefitOptions();
  });

  $('#sobTable tbody').on('change', '.rate-select', function () {
    const schedId = $(this).data('id');
    const rate = $(this).val();
    saveBenefitRate(schedId, rate);
  });

  loadScheduleBenefits();

  function getPeriod() {
    return $('#monthlyPeriod').val();
  }

  function getModalPeriod() {
    return $('#sob_modal_period').val();
  }

  function periodLabel(period) {
    if (String(period) === '1') return '15th of the Month';
    if (String(period) === '2') return '30th of the Month';
    if (String(period) === '3') return '15th and 30th of the Month';
    return '-';
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function loadScheduleBenefits() {
    ajaxRequest({
      method: 'GET',
      url: "{{ route('transaction.schedule.schedule_of_benefits.load') }}",
      data: {
        period: getPeriod()
      },
      successCallback: function (res) {
        const list = Array.isArray(res.data) ? res.data : (res.data?.list || []);
        renderScheduleBenefits(list);
      },
      errorCallback: function (xhr) {
        renderScheduleBenefits([]);
        Swal.fire(
          'Error',
          xhr?.responseJSON?.message || 'Unable to load schedule of benefits.',
          'error'
        );
      }
    });
  }

  function renderScheduleBenefits(rows) {
    sobTable.clear();

    rows.forEach(function (row, index) {
      const schedId = row.id ?? '';
      const benefitName = row.name ?? '';
      const rateVal = String(row.rate ?? '100');
      const schedType = row.schedtype ?? '';

      const rateSelect = `
        <select class="form-select form-select-sm rate-select" data-id="${schedId}" @cannot('Benefit Schedule Update') disabled @endcannot>
          <option value="50" ${rateVal === '50' ? 'selected' : ''}>50%</option>
          <option value="100" ${rateVal === '100' ? 'selected' : ''}>100%</option>
        </select>
      `;

      const scheduleType = `
        <span class="schedule-pill">${escapeHtml(periodLabel(schedType))}</span>
      `;

      const action = `
        @can('Benefit Schedule Delete')
         <div class="d-flex justify-content-end">
        <button
          type="button"
          class="btn btn-sm btn-outline-danger action-btn"
          onclick="deleteScheduleBenefit('${schedId}')"
          title="Delete">
          <i class="fas fa-trash"></i>
        </button>
         </div>
        @else
        <span class="text-muted small">No Access</span>
        @endcan
      `;

      sobTable.row.add([
        index + 1,
        escapeHtml(benefitName),
        rateSelect,
        scheduleType,
        action
      ]);
    });

    sobTable.draw(false);
    sobTable.columns.adjust().draw(false);
  }

  window.openSobModal = function () {
    $('#sob_modal_period').val(getPeriod()).trigger('change');
    $('#sobModal').modal('show');
    loadBenefitOptions();
  };

  function loadBenefitOptions() {
    ajaxRequest({
      method: 'GET',
      url: "{{ route('transaction.schedule.schedule_of_benefits.options') }}",
      data: {
        period: getModalPeriod()
      },
      successCallback: function (res) {
        const rows = res.data?.benefits || [];
        renderBenefitOptions(rows);
      },
      errorCallback: function (xhr) {
        renderBenefitOptions([]);
        Swal.fire(
          'Error',
          xhr?.responseJSON?.message || 'Unable to load available benefits.',
          'error'
        );
      }
    });
  }

  function renderBenefitOptions(rows) {
    sobPickTable.clear();

    rows.forEach(function (row, index) {
      const id = row.id ?? '';
      const code = row.code ?? '';
      const benefitName = row.name ?? '';

      sobPickTable.row.add([
        index + 1,
        escapeHtml(code),
        escapeHtml(benefitName),
        `
          <button
            type="button"
            class="btn btn-sm btn-primary pick-btn"
            onclick="selectBenefit('${id}')">
            <i class="bi bi-check2"></i> Select
          </button>
        `
      ]);
    });

    sobPickTable.draw(false);
    sobPickTable.columns.adjust().draw(false);
  }

  window.selectBenefit = function (benefitId) {
    ajaxRequest({
      method: 'POST',
      url: "{{ route('transaction.schedule.schedule_of_benefits.add') }}",
      data: {
        _token: "{{ csrf_token() }}",
        period: getModalPeriod(),
        benefit_id: benefitId
      },
      successCallback: function (res) {
        if (res.status) {
          Swal.fire({
            icon: 'success',
            title: 'Added!',
            text: res.message || 'Benefit has been added to schedule.',
            timer: 1200,
            showConfirmButton: false
          });

          loadBenefitOptions();
          loadScheduleBenefits();
        } else {
          Swal.fire('Error', res.message || 'Failed to add benefit.', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire(
          'Error',
          xhr?.responseJSON?.message || 'Failed to add benefit.',
          'error'
        );
      }
    });
  };

  function saveBenefitRate(schedId, rate) {
    ajaxRequest({
      method: 'POST',
      url: "{{ route('transaction.schedule.schedule_of_benefits.save-rate') }}",
      data: {
        _token: "{{ csrf_token() }}",
        id: schedId,
        rate: rate
      },
      successCallback: function (res) {
        if (!res.status) {
          Swal.fire('Error', res.message || 'Failed to save rate.', 'error');
          loadScheduleBenefits();
        }
      },
      errorCallback: function () {
        Swal.fire('Error', 'Failed to save rate.', 'error');
        loadScheduleBenefits();
      }
    });
  }

  window.deleteScheduleBenefit = function (id) {
    Swal.fire({
      icon: 'warning',
      title: 'Delete this benefit?',
      text: 'This will remove it from the selected schedule.',
      showCancelButton: true,
      confirmButtonText: 'Yes, delete',
      cancelButtonText: 'Cancel'
    }).then(function (result) {
      if (!result.isConfirmed) return;

      ajaxRequest({
        method: 'DELETE',
        url: `{{ route('transaction.schedule.schedule_of_benefits.delete', ':id') }}`.replace(':id', id),
        data: {
          _token: "{{ csrf_token() }}"
        },
        successCallback: function (res) {
          if (res.status) {
            Swal.fire({
              icon: 'success',
              title: 'Deleted!',
              timer: 1000,
              showConfirmButton: false
            });
            loadScheduleBenefits();
            loadBenefitOptions();
          } else {
            Swal.fire('Error', res.message || 'Delete failed.', 'error');
          }
        },
        errorCallback: function () {
          Swal.fire('Error', 'Delete failed.', 'error');
        }
      });
    });
  };

});
</script>
@endpush