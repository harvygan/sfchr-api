@extends('layouts.app')

@section('title', 'DTR Post - Salary Overtime')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #dtr_salary_overtime .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #otSearch{ height:38px; width:260px; }

  .ot-action-btn{
    width:34px; height:34px; padding:0;
    display:inline-flex; align-items:center; justify-content:center;
  }

  #dtr_salary_overtime .dataTables_wrapper,
  #dtr_salary_overtime .dataTables_scroll,
  #dtr_salary_overtime .dataTables_scrollBody{
    width:100% !important;
  }
  #dtr_salary_overtime .dataTables_scrollBody{ overflow: visible !important; }

  #overtimeTable{ width:100% !important; margin:0 !important; }
  #overtimeTable th, #overtimeTable td{ white-space: nowrap; vertical-align: middle; }

  .ot-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .ot-filters .form-select, .ot-filters .form-control{ height:38px; }

  .ot-period{
    display:flex;
    gap:.5rem;
    flex-wrap:nowrap;
    align-items:center;
  }
  .ot-period .form-select{ min-width: 160px; }
  @media (max-width:576px){
    .ot-period{ flex-wrap:wrap; }
    .ot-period .form-select{ width:100%; }
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_salary_overtime" role="tabpanel">
  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR POST - Salary Overtime</h5>
        <small class="text-muted">Select post period and cutoff, then download or print overtime list.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="otSearch" class="form-control form-control-sm" placeholder="Search employee...">

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="ot-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-5 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <div class="ot-period">

              {{-- ✅ All Month + month values 01..12 --}}
              <select class="form-select" id="filterMonth">
                <option value="" selected>All Month</option>
                @for($m = 1; $m <= 12; $m++)
                  @php $mv = str_pad($m, 2, '0', STR_PAD_LEFT); @endphp
                  <option value="{{ $mv }}">{{ date('F', mktime(0,0,0,$m,1)) }}</option>
                @endfor
              </select>

              {{-- ✅ All Year --}}
              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                <option value="" selected>All Year</option>
                @for($year = $currentYear; $year >= $currentYear - 12; $year--)
                  <option value="{{ $year }}">{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="" selected>All Cutoff</option>
              <option value="15">15th of the Month</option>
              <option value="30">30th of the Month</option>
              <option value="1530">15th &amp; 30th of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="overtimeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="200" class="text-end">Amount</th>
                <th width="220">Benefits</th>
                <th width="140" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- =========================
     OVERTIME MODAL (EDIT)
========================== -->
<div class="modal fade" id="overtimeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="OvertimeForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id" />

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-clock me-2 text-primary"></i>
            <span id="OvertimeModalTitle">Update Overtime</span>
          </h5>
          <small class="text-muted" id="OvertimeEmployeeName">Employee</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Type of Benefit</label>
            <select class="form-select" name="benid" id="otBenid">
              <option value="">— Select —</option>
              @foreach(($benefits ?? []) as $b)
                <option value="{{ $b->id }}">
                  {{ $b->name ?: $b->code }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Overtime Pay</label>
            <input type="number" step="0.01" class="form-control" name="amount" id="otAmount" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Post Period (Month)</label>
            <select class="form-select" name="month" id="otMonth">
              @for($m = 1; $m <= 12; $m++)
                @php $mv = str_pad($m, 2, '0', STR_PAD_LEFT); @endphp
                <option value="{{ $mv }}">{{ date('F', mktime(0,0,0,$m,1)) }}</option>
              @endfor
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label">Year</label>
            <select class="form-select" name="year" id="otYear">
              @for($year = $currentYear; $year >= $currentYear - 12; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label">Cutoff</label>
            <select class="form-select" name="cutoff" id="otCutoff">
              <option value="15">15th of the Month</option>
              <option value="30">30th of the Month</option>
              <option value="1530">15th &amp; 30th of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Close
        </button>

        {{-- change these permissions to your actual spatie permission names --}}
     
        <button type="submit" class="btn btn-primary px-4" id="OvertimeModalSubmit">
          <i class="fas fa-save me-1"></i> Post
        </button>
      
      </div>

    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const csrf = $('meta[name="csrf-token"]').attr('content');

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const s2 = { width: 'resolve', dropdownAutoWidth: false };
  if ($.fn.select2) {
    $('#filterMonth').select2({ ...s2, placeholder:'All Month', allowClear:true, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, placeholder:'All Year', allowClear:true, minimumResultsForSearch: Infinity });
    $('#filterCutoff').select2({ ...s2, placeholder:'All Cutoff', allowClear:true, minimumResultsForSearch: Infinity });

    $('#otBenid').select2({ ...s2, dropdownParent: $('#overtimeModal') });
    $('#otMonth').select2({ ...s2, dropdownParent: $('#overtimeModal'), minimumResultsForSearch: Infinity });
    $('#otYear').select2({ ...s2, dropdownParent: $('#overtimeModal'), minimumResultsForSearch: Infinity });
    $('#otCutoff').select2({ ...s2, dropdownParent: $('#overtimeModal'), minimumResultsForSearch: Infinity });
  }

  const table = $('#overtimeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets:[2], className:'text-end', render: d => money(d) },
      { targets:[4], className:'text-center', orderable:false, searchable:false }
    ]
  });

  $('#otSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  function ajaxSend(opts){
    // uses your ajaxRequest helper if present, else fallback
    if (typeof ajaxRequest === 'function') {
      ajaxRequest({
        method: opts.method,
        url: opts.url,
        data: opts.data,
        successCallback: opts.success,
        errorCallback: opts.error
      });
      return;
    }

    $.ajax({
      method: opts.method,
      url: opts.url,
      data: opts.data,
      headers: { 'X-CSRF-TOKEN': csrf },
      success: opts.success,
      error: opts.error
    });
  }

  function paytypeToUiCutoff(paytype){
    const p = String(paytype ?? '');
    if (p === '1') return '15';
    if (p === '2') return '30';
    if (p === '3') return '1530';
    return '30';
  }

  function loadOvertime() {
    $.ajax({
      url: "{{ route('report.DTRPost.OvertimeSalary.list') }}",
      method: "GET",
      data: {
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
      },
      success: function (res) {
        // fallback info from controller (used period)
        if(res.used){
          if(res.used.month !== null && res.used.month !== undefined){
            $('#filterMonth').val(res.used.month).trigger('change.select2');
          }
          if(res.used.year !== null && res.used.year !== undefined){
            $('#filterYear').val(res.used.year).trigger('change.select2');
          }
          if(res.used.paytype !== null && res.used.paytype !== undefined){
            $('#filterCutoff').val(paytypeToUiCutoff(res.used.paytype)).trigger('change.select2');
          }
        }
        renderTable(res.data || []);
      },
      error: function(xhr){
        console.log('OT LIST ERROR:', xhr.status, xhr.responseText);
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((row, index) => {
      const safeRow = JSON.stringify(row).replace(/'/g, "&apos;");

      table.row.add([
        index + 1,
        row.employee_name ?? '',
        toNum(row.amount ?? 0),
        row.benefit_name ?? 'N/A',
        `
        
          <button class="btn btn-sm btn-outline-success me-1 ot-action-btn btn-edit-ot"
            title="Edit"
            data-ot='${safeRow}'>
            <i class="fas fa-edit"></i>
          </button>
         

         
          <button class="btn btn-sm btn-outline-danger ot-action-btn"
            title="Delete"
            onclick="deleteOvertime(${row.ot_id}, '${String(row.employee_name ?? '').replace(/'/g,"\\'")}')">
            <i class="fas fa-trash"></i>
          </button>
         
        `
      ]);
    });

    table.draw();
  }

  // ✅ EDIT button click (delegated)
  $(document).on('click', '.btn-edit-ot', function(){
    const ot = $(this).data('ot');

    $('#OvertimeForm')[0].reset();
    $('#OvertimeModalTitle').text('Update Overtime');
    $('#OvertimeModalSubmit').html('<i class="fas fa-save me-1"></i> Post');

    $('#OvertimeEmployeeName').text(ot.employee_name ?? 'Employee');
    $('#OvertimeForm input[name="id"]').val(ot.ot_id);

    $('#otBenid').val(ot.benid ?? '').trigger('change.select2');
    $('#otAmount').val(toNum(ot.amount ?? 0));

    // month/year/cutoff
    $('#otMonth').val(String(ot.paymon ?? '01').padStart(2,'0')).trigger('change.select2');
    $('#otYear').val(String(ot.payyr ?? new Date().getFullYear())).trigger('change.select2');
    $('#otCutoff').val(paytypeToUiCutoff(ot.paytype)).trigger('change.select2');

    $('#overtimeModal').modal('show');
  });

  // ✅ SAVE/UPDATE
  $('#OvertimeForm').on('submit', function(e){
    e.preventDefault();

    const payload = {
      id: $('input[name="id"]').val(),
      benid: $('#otBenid').val(),
      amount: $('#otAmount').val(),
      month: $('#otMonth').val(),
      year: $('#otYear').val(),
      cutoff: $('#otCutoff').val(),
    };

    ajaxSend({
      method: 'POST',
      url: "{{ route('report.DTRPost.OvertimeSalary.update') }}",
      data: payload,
      success: function(res){
        if(res?.success){
          if (typeof Swal !== 'undefined') {
            Swal.fire({ icon:'success', title:'Saved!', text: res.message || 'Updated', timer:1500, showConfirmButton:false });
          }
          $('#overtimeModal').modal('hide');
          loadOvertime();
        } else {
          if (typeof Swal !== 'undefined') Swal.fire({ icon:'error', title:'Oops...', text: res.message || 'Update failed' });
        }
      },
      error: function(err){
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        if (typeof Swal !== 'undefined') Swal.fire({ icon:'error', title:'Server Error', text: msg });
        console.error(err);
      }
    });
  });

  // PRINT
  $('#btnPrint').on('click', () => window.print());

  // DOWNLOAD
  $('#btnDownload').on('click', function(){
    const params = new URLSearchParams({
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val(),
    });
    window.location.href = "{{ route('report.DTRPost.OvertimeSalary.download') }}?" + params.toString();
  });

  // Auto reload
  $('#filterMonth, #filterYear, #filterCutoff').on('change', loadOvertime);

  // Initial load
  loadOvertime();
});

// ✅ DELETE (global like your example)
function deleteOvertime(id, name=''){
  if (typeof Swal === 'undefined') {
    if (!confirm('Delete overtime?')) return;
  }

  const doDelete = () => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    if (typeof ajaxRequest === 'function') {
      ajaxRequest({
        method: 'POST',
        url: "{{ route('report.DTRPost.OvertimeSalary.delete') }}",
        data: { id },
        successCallback: function(res){
          if(res?.success){
            Swal?.fire?.({ icon:'success', title:'Deleted!', timer:1200, showConfirmButton:false });
            location.reload(); // simplest guaranteed refresh
          } else {
            Swal?.fire?.({ icon:'error', title:'Oops...', text: res.message || 'Delete failed' });
          }
        },
        errorCallback: function(err){
          const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
          Swal?.fire?.({ icon:'error', title:'Server Error', text: msg });
          console.error(err);
        }
      });
      return;
    }

    $.ajax({
      method: 'POST',
      url: "{{ route('report.DTRPost.OvertimeSalary.delete') }}",
      data: { id },
      headers: { 'X-CSRF-TOKEN': csrf },
      success: function(res){
        if(res?.success){
          Swal?.fire?.({ icon:'success', title:'Deleted!', timer:1200, showConfirmButton:false });
          location.reload();
        } else {
          Swal?.fire?.({ icon:'error', title:'Oops...', text: res.message || 'Delete failed' });
        }
      },
      error: function(err){
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        Swal?.fire?.({ icon:'error', title:'Server Error', text: msg });
        console.error(err);
      }
    });
  };

  if (typeof Swal !== 'undefined') {
    Swal.fire({
      icon: 'warning',
      title: 'Delete Overtime?',
      html: `
        <div class="text-start">
          <div><strong>${name || '-'}</strong></div>
          <div class="mt-2 text-muted">This action cannot be undone.</div>
        </div>
      `,
      showCancelButton: true,
      confirmButtonText: 'Yes, delete',
      cancelButtonText: 'Cancel',
      reverseButtons: true
    }).then((result) => {
      if (!result.isConfirmed) return;
      doDelete();
    });
  } else {
    doDelete();
  }
}
window.deleteOvertime = deleteOvertime;
</script>
@endpush