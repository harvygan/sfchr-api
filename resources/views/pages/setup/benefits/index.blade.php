@extends('layouts.app')

@section('title', 'Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Header buttons same height like Deduction/Branch */
  #benefits .card-header .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #benefitSearch{ height: 38px; }
</style>
@endpush
@section('content')
<!-- =========================
     BENEFITS
========================== -->
<div id="benefits">
  <div class="card border-0 shadow-sm">

    <!-- Header (same structure as Branch/Deduction) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0 fw-semibold">Benefits</h5>
        <small class="text-muted">Manage employee benefits and contribution settings</small>
      </div>

      <div class="d-flex align-items-center">
        <!-- Custom Search Input -->
        <input type="text" id="benefitSearch" class="form-control form-control-sm me-2"
               placeholder="Search benefits..." style="width: 250px;">

        @can('create benefit')
        <button class="btn btn-primary btn-sm px-3" type="button" onclick="openBenefitModal()">
          <i class="fas fa-plus me-1"></i> New Benefit
        </button>
        @endcan
      </div>
    </div>

    <!-- Table -->
    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="BenefitTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="180">Code</th>
              <th>Benefit</th>
              <th width="180" class="text-center">Contribution Included</th>
              <th width="120" class="text-center">Taxable</th>
              <th width="120" class="text-center">SSS Con.</th>
              <th width="160" class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            {{-- Dynamic rows --}}
          </tbody>
        </table>
      </div>
    </div>

  </div>
</div>

<!-- =========================
     BENEFIT MODAL (ADD/EDIT)
========================== -->
<div class="modal fade" id="benefitModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="BenefitForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-gift me-2 text-primary"></i>
            <span id="BenefitModalTitle">Add Benefit</span>
          </h5>
          <small class="text-muted">Fill in the benefit information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Code</label>
            <input type="text" class="form-control" name="code" placeholder="Enter code" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Benefit Name</label>
            <input type="text" class="form-control" name="name" placeholder="Enter benefit name" required>
          </div>

          <div class="col-md-6">
            <label class="form-label">Type Of Benefit</label>
            <select class="form-select" name="typebeni" id="BenefitTypeSelect" required>
              <option value="1">Regular</option>
              <option value="2">Over Time</option>
            </select>
          </div>

          <div class="col-md-6" id="BenefitRateWrapper" style="display:none;">
            <label class="form-label">Benefit Rate</label>
            <input type="text" class="form-control" name="ratebeni" placeholder="Enter rate (required for OT)">
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        @can('create benefit')
        <button type="submit" class="btn btn-primary px-4" id="BenefitModalSubmit">
          <i class="fas fa-save me-1"></i> Save Benefit
        </button>
        @endcan
      </div>
    </form>
  </div>
</div>

<script>
let BenefitTable;

$(document).ready(function () {

  // init datatable (remove default search like Branch/Deduction)
  BenefitTable = $('#BenefitTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
     dom:
  "<'dt-top row mb-2'l>" +
  "<'dt-scroll'rt>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets: 6, orderable: false, searchable: false, className: 'text-end' },
      { targets: [3,4,5], orderable: false, searchable: false, className: 'text-center' }
    ]
  });

  // load on start
  toggleBenefitRate();
  load_BenefitData();

  // custom header search
  $('#benefitSearch').on('keyup', function () {
    BenefitTable.search(this.value).draw();
  });

  // toggle OT rate field
  $('#BenefitTypeSelect').on('change', function () {
    toggleBenefitRate();
  });

  // edit button (reliable with delegation)
  $('#BenefitTable tbody').on('click', '.btn-edit-benefit', function () {
    const benefitData = $(this).data('benefit');
    const benefit = typeof benefitData === 'string'
      ? JSON.parse(benefitData.replace(/&apos;/g, "'"))
      : benefitData;

    openBenefitModal(benefit);
  });

  // submit add/update
  $('#BenefitForm').on('submit', function(e) {
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};
    $.each(formArray, function(_, field) {
      formData[field.name] = field.value;
    });

    const isUpdate = formData.id && formData.id !== '';
    const url = isUpdate
      ? '{{ route("setup.compensation.update-benefit") }}'
      : '{{ route("setup.compensation.create-benefit") }}';
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function(res) {

        if(res.success){
          $('#benefitModal').modal('hide');

          $('#benefitModal').one('hidden.bs.modal', function () {
            Swal.fire({
              icon: 'success',
              title: isUpdate ? 'Benefit Updated!' : 'Benefit Saved!',
              text: res.message,
              timer: 2000,
              showConfirmButton: false
            });

            load_BenefitData();
          });

        } else {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Failed to save Benefit'
          });
        }
      },
      errorCallback: function(err) {
        if(err.status === 422 && err.responseJSON && err.responseJSON.errors){
          let errors = '';
          $.each(err.responseJSON.errors, function(key, messages){
            errors += messages.join(', ') + '\n';
          });
          Swal.fire({
            icon: 'error',
            title: 'Validation Error',
            text: errors
          });
        } else if(err.status === 409 && err.responseJSON && err.responseJSON.message){
          Swal.fire({
            icon: 'error',
            title: 'Duplicate Benefit Code',
            text: err.responseJSON.message
          });
        } else {
          const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong. Please try again later.';
          Swal.fire({
            icon: 'error',
            title: 'Server Error',
            text: msg
          });
        }
        console.error('Error saving benefit:', err);
      }
    });
  });

  // ✅ checkbox handler (send id/field/value)
  $('#BenefitTable')
    .off('change', '.benefit-checkbox')
    .on('change', '.benefit-checkbox', function () {

      let id = $(this).data('id');
      let field = $(this).data('field');
      let value = $(this).is(':checked') ? 1 : 0;

      ajaxRequest({
        method: 'POST',
        url: '{{ route("setup.compensation.update-contribution") }}',
        data: { id, field, value },
        successCallback: function(res) {
          // optional: reload to sync if backend changes anything
          // load_BenefitData();
        },
        errorCallback: function(err){
          // rollback UI if failed
          $(this).prop('checked', !$(this).is(':checked'));
          const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Update failed.';
          Swal.fire({ icon:'error', title:'Error', text: msg });
        }.bind(this)
      });
    });

});

/* =========================
   LOAD BENEFITS
========================== */
function load_BenefitData() {
  ajaxRequest({
    method: 'GET',
    url: '{{ route("setup.compensation.load-benefit") }}',
    data: null,
    successCallback: function(response) {
      parseBenefit(response.data.Benefit || []);
    }
  });
}

/* =========================
   PARSE TABLE
========================== */
function parseBenefit(res) {
  BenefitTable.clear().draw();

  if (!res || res.length === 0) {
    BenefitTable.draw();
    return;
  }

  const dataToAdd = res.map(row => {
    return [
      `${row.id}`,
      `${row.code ?? ''}`,
      `${row.name ?? ''}`,

      `<input class="form-check-input benefit-checkbox" type="checkbox"
          data-id="${row.id}" data-field="contri"
          ${String(row.contri) === "1" ? 'checked' : ''}
          @cannot('check-uncheck contribution') disabled @endCan>`,

      `<input class="form-check-input benefit-checkbox" type="checkbox"
          data-id="${row.id}" data-field="tax"
          ${String(row.tax) === "1" ? 'checked' : ''}
          @cannot('check-uncheck tax') disabled @endCan>`,

      `<input class="form-check-input benefit-checkbox" type="checkbox"
          data-id="${row.id}" data-field="ssscon"
          ${String(row.ssscon) === "1" ? 'checked' : ''}
          @cannot('check-uncheck ssscon') disabled @endCan>`,

      `
        @can('update benefit')
        <button class="btn btn-sm btn-outline-success me-1 btn-edit-benefit"
          title="Edit"
          data-benefit='${JSON.stringify(row).replace(/'/g, "&apos;")}'>
          <i class="fas fa-edit"></i>
        </button>
        @endcan

        @can('delete benefit')
        <button class="btn btn-sm btn-outline-danger"
          title="Delete"
          onclick="deleteBenefit(
            ${row.id},
            '${String(row.code ?? '').replace(/'/g, "\\'")}',
            '${String(row.name ?? '').replace(/'/g, "\\'")}'
          )">
          <i class="fas fa-trash"></i>
        </button>
        @endCan
      `
    ];
  });

  BenefitTable.rows.add(dataToAdd).draw();
}

/* =========================
   OPEN MODAL (ADD/EDIT)
========================== */
function openBenefitModal(Benefit = null) {
  $('#BenefitForm')[0].reset();

  if (Benefit) {
    $('#BenefitModalTitle').text('Update Benefit');
    $('#BenefitModalSubmit').html('<i class="fas fa-save me-1"></i> Update Benefit');

    $('#BenefitForm input[name="id"]').val(Benefit.id);
    $('#BenefitForm input[name="code"]').val(Benefit.code);
    $('#BenefitForm input[name="name"]').val(Benefit.name);
    $('#BenefitForm select[name="typebeni"]').val(Benefit.typebeni);
    $('#BenefitForm input[name="ratebeni"]').val(Benefit.ratebeni);

    toggleBenefitRate();
  } else {
    $('#BenefitModalTitle').text('Add Benefit');
    $('#BenefitModalSubmit').html('<i class="fas fa-save me-1"></i> Save Benefit');
    $('#BenefitForm input[name="id"]').val('');
    toggleBenefitRate();
  }

  $('#benefitModal').modal('show');
}

function toggleBenefitRate() {
  let selected = $('#BenefitTypeSelect').val();
  if (String(selected) === "2") {
    $('#BenefitRateWrapper').show();
  } else {
    $('#BenefitRateWrapper').hide();
    $('#BenefitForm input[name="ratebeni"]').val('');
  }
}

/* =========================
   DELETE BENEFIT
========================== */
function deleteBenefit(id, code = '', name = '') {
  Swal.fire({
    icon: 'warning',
    title: 'Delete Benefit?',
    html: `
      <div class="text-start">
        <div><strong>${code || '-'}</strong> ${name || ''}</div>
        <div class="mt-2 text-muted">This action cannot be undone.</div>
      </div>
    `,
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel',
    reverseButtons: true
  }).then((result) => {
    if (!result.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: '{{ route("setup.compensation.delete-benefit") }}',
      data: { id: id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            text: res.message || 'Benefit deleted.',
            timer: 2000,
            showConfirmButton: false
          });
          load_BenefitData();
        } else {
          Swal.fire({ icon: 'error', title: 'Oops...', text: res.message || 'Delete failed' });
        }
      },
      errorCallback: function (err) {
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        Swal.fire({ icon: 'error', title: 'Server Error', text: msg });
        console.error(err);
      }
    });
  });
}
window.deleteBenefit = deleteBenefit;

</script>

@endsection
