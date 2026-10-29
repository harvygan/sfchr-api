let branchTable;

$(document).ready(function () {
  branchTable = $('#branchTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom: "<'dt-scroll'tr>",
    pageLength: 10,
    columnDefs: [
      { targets: 6, orderable: false, searchable: false, className: 'text-end' }
    ]
  });
  window.LeaveCreditDataTableFooter?.bind(branchTable);

  load_Branch();

  $('#branchSearch').on('keyup', function () {
    branchTable.search(this.value).draw();
  });

  $('#branchForm').submit(function (e) {
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};
    $.each(formArray, function (_, field) {
      formData[field.name] = field.value;
    });

    if (!validateBranchCoordinates(formData)) return;

    const isUpdate = formData.id && formData.id !== '';
    const url = isUpdate
                ? window.branchRoutes.update
                : window.branchRoutes.create;
      
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function (res) {
        if (res.success) {
          $('#branchModal').modal('hide');

          $('#branchModal').one('hidden.bs.modal', function () {
            Swal.fire({
              icon: 'success',
              title: isUpdate ? 'Branch Updated!' : 'Branch Saved!',
              text: res.message,
              timer: 2000,
              showConfirmButton: false
            });

            load_Branch();
          });

        } else {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Failed to save branch'
          });
        }
      },
      errorCallback: function (err) {
        if (err.status === 422 && err.responseJSON && err.responseJSON.errors) {
          let errors = '';
          $.each(err.responseJSON.errors, function (key, messages) {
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
            title: 'Duplicate Branch Code',
            text: err.responseJSON.message
          });
        } else {
          const serverMessage = err?.responseJSON?.message || err?.responseJSON?.error;
          Swal.fire({
            icon: 'error',
            title: 'Server Error',
            text: serverMessage || 'Something went wrong. Please try again later.'
          });
        }
        console.error('Error saving branch:', err);
      }
    });
  });

  $('#getBranchLocation').on('click', getBranchLocation);

});

function validateBranchCoordinates(formData) {
  const latitude = formData.emplat === '' ? null : Number(formData.emplat);
  const longitude = formData.emplng === '' ? null : Number(formData.emplng);

  if (latitude !== null && (!Number.isFinite(latitude) || latitude < -90 || latitude > 90)) {
    showBranchGeolocationMessage('Latitude must be between -90 and 90.', true);
    $('#branchLatitude').trigger('focus');
    return false;
  }

  if (longitude !== null && (!Number.isFinite(longitude) || longitude < -180 || longitude > 180)) {
    showBranchGeolocationMessage('Longitude must be between -180 and 180.', true);
    $('#branchLongitude').trigger('focus');
    return false;
  }

  return true;
}

function getBranchLocation() {
  if (!navigator.geolocation) {
    showBranchGeolocationMessage('Geolocation is not supported by this browser.', true);
    return;
  }

  const $button = $('#getBranchLocation');
  $button.prop('disabled', true);
  showBranchGeolocationMessage('Getting your current location...', false);

  requestBranchLocation(false, function () {
    $button.prop('disabled', false);
  });
}

function requestBranchLocation(useHighAccuracy, finished) {
  navigator.geolocation.getCurrentPosition(
    function (position) {
      $('#branchLatitude').val(position.coords.latitude.toFixed(6));
      $('#branchLongitude').val(position.coords.longitude.toFixed(6));
      showBranchGeolocationMessage('Current location loaded. Review the coordinates before saving.', false);
      finished();
    },
    function (error) {
      // Desktop browsers often resolve normal location faster than high accuracy.
      // If that first request times out, retry once using the more precise provider.
      if (!useHighAccuracy && error.code === 3) {
        showBranchGeolocationMessage('Still locating you… trying a more precise location request.', false);
        requestBranchLocation(true, finished);
        return;
      }

      let message = 'Unable to get your current location.';

      if (error.code === 1) {
        message = 'Location permission was denied.';
      } else if (error.code === 3) {
        message = 'Unable to determine your location. Check that Windows location services are enabled, then try again.';
      } else if (error.code === 2) {
        message = 'Your current location is unavailable. Check your device location settings and try again.';
      }

      showBranchGeolocationMessage(message, true);
      finished();
    },
    {
      enableHighAccuracy: useHighAccuracy,
      timeout: useHighAccuracy ? 60000 : 30000,
      maximumAge: useHighAccuracy ? 0 : 60000
    }
  );
}

function showBranchGeolocationMessage(message, isError) {
  const $message = $('#branchGeolocationMessage');
  $message.text(message)
    .toggleClass('text-danger', isError)
    .toggleClass('text-muted', !isError);

  if (isError && message && typeof Swal !== 'undefined') {
    Swal.fire({
      icon: 'warning',
      title: 'Geolocation',
      text: message
    });
  }
}

// Open modal for adding/updating branch
function openBranchModal(branch = null) {
  $('#branchForm')[0].reset();

  if (branch) {
    $('#branchModalTitle').text('Update Branch');
    $('#branchModalSubmit').html('<i class="fas fa-save me-1"></i> Update Branch');

    $('#branchForm input[name="id"]').val(branch.id);
    $('#branchForm input[name="code"]').val(branch.code);
    $('#branchForm input[name="name"]').val(branch.name);
    $('#branchForm select[name="headid"]').val(branch.headid || '');
    $('#branchForm input[name="address"]').val(branch.address);
    $('#branchForm input[name="telno"]').val(branch.telno);
    $('#branchLatitude').val(branch.emplat ?? '');
    $('#branchLongitude').val(branch.emplng ?? '');
    $('#branchAccountFilterEnabled').prop('checked', Boolean(Number(branch.account_filter_enabled)));
  } else {
    $('#branchModalTitle').text('Add Branch');
    $('#branchModalSubmit').html('<i class="fas fa-save me-1"></i> Save Branch');
    $('#branchForm input[name="id"]').val('');
    $('#branchLatitude').val('');
    $('#branchLongitude').val('');
    $('#branchAccountFilterEnabled').prop('checked', false);
  }

  showBranchGeolocationMessage('', false);

  $('#branchModal').modal('show');
}

// Load branches and managers
function load_Branch() {
  ajaxRequest({
    method: 'GET',
    url: window.branchRoutes.load,
    data: null,
    successCallback: function (response) {
      parseBranch(response.data.branches);
      parseManager(response);
    }
  });
}

function parseBranch(branches) {
  branchTable.clear().draw();

  if (branches && branches.length > 0) {
    const dataToAdd = branches.map(row => {

      let managerName = '';
      if (row.head) managerName = row.head.fullname || row.head.username || row.head.uname || '';

            const actions = `
            ${window.branchPermissions.update ? `
                <button class="btn btn-sm btn-outline-success me-1" title="Edit"
                    onclick='openBranchModal(${JSON.stringify(row)})'>
                <i class="fas fa-edit"></i>
                </button>` : ''}

            ${window.branchPermissions.delete ? `
                <button class="btn btn-sm btn-outline-danger" title="Delete"
                    onclick="deleteBranch(${row.id}, '${String(row.code ?? '').replace(/'/g, "\\'")}', '${String(row.name ?? '').replace(/'/g, "\\'")}')">
                <i class="fas fa-trash"></i>
                </button>` : ''}
            `;

      return [
        `${row.id}`,
        `${row.code}`,
        `${row.name}`,
        managerName,
        `${row.address ?? ''}`,
        `${row.telno ?? ''}`,
         actions
      ];
    });

    branchTable.rows.add(dataToAdd).draw();
  }
}

// Populate manager dropdown
function parseManager(response) {
  if (response.status && response.data && response.data.users) {
    const $dropdown = $('#branchForm select[name="headid"]');
    $dropdown.empty();
    $dropdown.append('<option value="">-- Select Manager --</option>');

    $.each(response.data.users, function (index, user) {
      const fullname = user.fullname || user.username || user.uname || 'No Name';
      $dropdown.append(`<option value="${user.id}">${fullname}</option>`);
    });
  } else {
    console.error('No users found in response');
  }
}

/* =========================
   DELETE BRANCH (GLOBAL)
========================== */
function deleteBranch(id, code = '', name = '') {
  Swal.fire({
    icon: 'warning',
    title: 'Delete Branch?',
    html: `
      <div class="text-start">
        <div><strong>Code:</strong> ${code || '-'}</div>
        <div><strong>Branch:</strong> ${name || '-'}</div>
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
      url: window.branchRoutes.delete,
      data: { id: id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            text: res.message || 'Branch deleted.',
            timer: 2000,
            showConfirmButton: false
          });
          load_Branch();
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

// ✅ IMPORTANT: make sure onclick can see it
window.deleteBranch = deleteBranch;
