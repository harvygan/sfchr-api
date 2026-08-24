let BenefitTable;

$(document).ready(function () {
  BenefitTable = $('#BenefitTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom:
     "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    columnDefs: [
      { targets: 7, orderable: false, searchable: false, className: 'text-end' },
      { targets: [4, 5, 6], orderable: false, searchable: false, className: 'text-center' }
    ]
  });

  toggleBenefitRate();
  syncBenefitComputationVisibility();
  load_BenefitData();

  $('#benefitSearch').on('keyup', function () {
    BenefitTable.search(this.value).draw();
  });

  $('#BenefitTypeSelect').on('change', function () {
    toggleBenefitRate();
    syncBenefitComputationVisibility();
  });

  $('#BenefitForm select[name="computation_type"]').on('change', function () {
    toggleBenefitHalfDayMode();
  });

  $('#BenefitTable tbody').on('click', '.btn-edit-benefit', function () {
    const benefitData = $(this).attr('data-benefit');
    const benefit = JSON.parse(benefitData);
    openBenefitModal(benefit);
  });

  $('#BenefitForm').on('submit', function (e) {
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};

    $.each(formArray, function (_, field) {
      formData[field.name] = field.value;
    });

    const isUpdate = formData.id && formData.id !== '';
    const url = isUpdate ? window.benefitRoutes.update : window.benefitRoutes.create;
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function (res) {
        if (res.success) {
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
      errorCallback: function (err) {
        if (err.status === 422 && err.responseJSON && err.responseJSON.errors) {
          let errors = '';
          $.each(err.responseJSON.errors, function (_, messages) {
            errors += messages.join(', ') + '\n';
          });

          Swal.fire({
            icon: 'error',
            title: 'Validation Error',
            text: errors
          });
        } else if (err.status === 409 && err.responseJSON && err.responseJSON.message) {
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

  $('#BenefitTable')
    .off('change', '.benefit-checkbox')
    .on('change', '.benefit-checkbox', function () {
      const checkbox = $(this);
      const id = checkbox.data('id');
      const field = checkbox.data('field');
      const value = checkbox.is(':checked') ? 1 : 0;

      ajaxRequest({
        method: 'POST',
        url: window.benefitRoutes.updateContribution,
        data: { id, field, value },
        successCallback: function () {
        },
        errorCallback: function (err) {
          checkbox.prop('checked', !checkbox.is(':checked'));

          const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Update failed.';
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: msg
          });
        }
      });
    });
});

function load_BenefitData() {
  ajaxRequest({
    method: 'GET',
    url: window.benefitRoutes.load,
    data: null,
    successCallback: function (response) {
      parseBenefit(response.data.Benefit || []);
    }
  });
}

function parseBenefit(res) {
  BenefitTable.clear().draw();

  if (!res || res.length === 0) {
    BenefitTable.draw();
    return;
  }

  const dataToAdd = res.map(row => {
    const canCheckContri = window.benefitPermissions.checkContribution ? '' : 'disabled';
    const canCheckTax = window.benefitPermissions.checkTax ? '' : 'disabled';
    const canCheckSsscon = window.benefitPermissions.checkSsscon ? '' : 'disabled';

    const actions = `
      ${window.benefitPermissions.update ? `
        <button class="btn btn-sm btn-outline-success me-1 btn-edit-benefit"
          title="Edit"
          data-benefit='${JSON.stringify(row).replace(/'/g, "&apos;")}'>
          <i class="fas fa-edit"></i>
        </button>
      ` : ''}

      ${window.benefitPermissions.delete ? `
        <button class="btn btn-sm btn-outline-danger"
          title="Delete"
          onclick="deleteBenefit(
            ${row.id},
            '${String(row.code ?? '').replace(/'/g, "\\'")}',
            '${String(row.name ?? '').replace(/'/g, "\\'")}'
          )">
          <i class="fas fa-trash"></i>
        </button>
      ` : ''}
    `;

    return [
      `${row.id}`,
      `${row.code ?? ''}`,
      `${row.name ?? ''}`,
      String(row.computation_type || 'fixed') === 'per_day_present' ? 'Per Day Present' : 'Fixed Amount',

      `<input class="form-check-input benefit-checkbox" type="checkbox"
          data-id="${row.id}" data-field="contri"
          ${String(row.contri) === "1" ? 'checked' : ''}
          ${canCheckContri}>`,

      `<input class="form-check-input benefit-checkbox" type="checkbox"
          data-id="${row.id}" data-field="tax"
          ${String(row.tax) === "1" ? 'checked' : ''}
          ${canCheckTax}>`,

      `<input class="form-check-input benefit-checkbox" type="checkbox"
          data-id="${row.id}" data-field="ssscon"
          ${String(row.ssscon) === "1" ? 'checked' : ''}
          ${canCheckSsscon}>`,

      actions
    ];
  });

  BenefitTable.rows.add(dataToAdd).draw();
}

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
    $('#BenefitForm select[name="computation_type"]').val(Benefit.computation_type || 'fixed');
    $('#BenefitForm select[name="per_day_half_day_mode"]').val(Benefit.per_day_half_day_mode || 'half');

    toggleBenefitRate();
    syncBenefitComputationVisibility();
  } else {
    $('#BenefitModalTitle').text('Add Benefit');
    $('#BenefitModalSubmit').html('<i class="fas fa-save me-1"></i> Save Benefit');
    $('#BenefitForm input[name="id"]').val('');
    $('#BenefitForm select[name="computation_type"]').val('fixed');
    $('#BenefitForm select[name="per_day_half_day_mode"]').val('half');
    toggleBenefitRate();
    syncBenefitComputationVisibility();
  }

  $('#benefitModal').modal('show');
}

function toggleBenefitHalfDayMode() {
  const isOvertime = String($('#BenefitForm select[name="typebeni"]').val()) === '2';
  const isPerDayPresent = !isOvertime &&
    String($('#BenefitForm select[name="computation_type"]').val()) === 'per_day_present';
  $('#BenefitHalfDayWrapper').toggle(isPerDayPresent);
}

function syncBenefitComputationVisibility() {
  const isOvertime = String($('#BenefitForm select[name="typebeni"]').val()) === '2';
  const $computationType = $('#BenefitForm select[name="computation_type"]');

  if (isOvertime) {
    // Overtime benefits use their own rate calculation; computation type is irrelevant.
    $computationType.val('fixed');
  }

  $('#BenefitComputationWrapper').toggle(!isOvertime);
  toggleBenefitHalfDayMode();
}

function toggleBenefitRate() {
  const selected = $('#BenefitTypeSelect').val();

  if (String(selected) === '2') {
    $('#BenefitRateWrapper').show();
  } else {
    $('#BenefitRateWrapper').hide();
    $('#BenefitForm input[name="ratebeni"]').val('');
  }
}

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
      url: window.benefitRoutes.delete,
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
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Delete failed'
          });
        }
      },
      errorCallback: function (err) {
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        Swal.fire({
          icon: 'error',
          title: 'Server Error',
          text: msg
        });
        console.error(err);
      }
    });
  });
}

window.openBenefitModal = openBenefitModal;
window.deleteBenefit = deleteBenefit;
