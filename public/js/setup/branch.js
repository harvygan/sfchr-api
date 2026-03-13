let branchTable;

function getBranchResponsivePageLength() {
  const container = document.querySelector('#branch .card-body');
  const table = document.querySelector('#branchTable');

  if (!container || !table) return 10;

  const containerHeight = container.clientHeight || 400;
  const theadHeight = table.querySelector('thead')?.offsetHeight || 45;

  let rowHeight = table.querySelector('tbody tr')?.offsetHeight || 46;

  // reserve space for datatable controls
  const topControls = document.querySelector('#branch .dt-top')?.offsetHeight || 42;
  const bottomControls = document.querySelector('#branch .dt-bottom')?.offsetHeight || 56;
  const extraSpace = 24;

  const usableHeight = containerHeight - theadHeight - topControls - bottomControls - extraSpace;
  const rows = Math.floor(usableHeight / rowHeight);

  return Math.max(3, Math.min(10, rows));
}


function adjustBranchTableRows() {
  if (!branchTable) return;

  const rows = getBranchResponsivePageLength();
  if (branchTable.page.len() !== rows) {
    branchTable.page.len(rows).draw(false);
  } else {
    branchTable.columns.adjust().draw(false);
  }
}

$(document).ready(function () {

  // init datatable
  branchTable = $('#branchTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    pageLength: 10,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets: 6, orderable: false, searchable: false, className: 'text-end' }
    ]
  });

  // load branches on page load
  load_Branch();

  // connect custom search input
  $('#branchSearch').on('keyup', function () {
    branchTable.search(this.value).draw();
  });

  // resize rows on screen resize
  let resizeTimer;
  $(window).on('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      adjustBranchTableRows();
    }, 120);
  });

  // Handle form submission
  $('#branchForm').submit(function (e) {
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};
    $.each(formArray, function (_, field) {
      formData[field.name] = field.value;
    });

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
          Swal.fire({
            icon: 'error',
            title: 'Server Error',
            text: 'Something went wrong. Please try again later.'
          });
        }
        console.error('Error saving branch:', err);
      }
    });
  });

});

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
  } else {
    $('#branchModalTitle').text('Add Branch');
    $('#branchModalSubmit').html('<i class="fas fa-save me-1"></i> Save Branch');
    $('#branchForm input[name="id"]').val('');
  }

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

      setTimeout(function () {
        adjustBranchTableRows();
      }, 120);
    }
  });
}


// Parse and render branch table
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

  setTimeout(function () {
    adjustBranchTableRows();
  }, 80);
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


