let departmentTable;

$(document).ready(function () {
  departmentTable = $('#departmentTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom:
     "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    columnDefs: [
      { targets: 4, orderable: false, searchable: false, className: 'text-end' }
    ]
  });

  load_Department();

  $('#departmentSearch').on('keyup', function () {
    departmentTable.search(this.value).draw();
  });

  $('#departmentForm').on('submit', function (e) {
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};

    $.each(formArray, function (_, field) {
      formData[field.name] = field.value;
    });

    const isUpdate = formData.id && formData.id !== '';
    const url = isUpdate
      ? window.departmentRoutes.update
      : window.departmentRoutes.create;
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function (res) {
        if (res.success) {
          $('#departmentModal').modal('hide');

          $('#departmentModal').one('hidden.bs.modal', function () {
            Swal.fire({
              icon: 'success',
              title: isUpdate ? 'Department Updated!' : 'Department Saved!',
              text: res.message,
              timer: 2000,
              showConfirmButton: false
            });

            load_Department();
          });
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Failed to save department'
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
            title: 'Duplicate Department Code',
            text: err.responseJSON.message
          });
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Server Error',
            text: 'Something went wrong. Please try again later.'
          });
        }

        console.error('Error saving department:', err);
      }
    });
  });
});

function load_Department() {
  ajaxRequest({
    method: 'GET',
    url: window.departmentRoutes.load,
    data: null,
    successCallback: function (response) {
      parseDepartment(response.data.department);
      parseHead(response.data.users);
    }
  });
}

function parseDepartment(res) {
  departmentTable.clear().draw();

  if (res && res.length > 0) {
    const rows = res.map(row => {
      const headName = row.head ? (row.head.fullname || row.head.username || row.head.uname || '') : '';

      const actions = `
        ${window.departmentPermissions.update ? `
          <button class="btn btn-sm btn-outline-success me-1" title="Edit"
                  onclick='openDepartmentModal(${JSON.stringify(row)})'>
            <i class="fas fa-edit"></i>
          </button>
        ` : ''}

        ${window.departmentPermissions.delete ? `
          <button class="btn btn-sm btn-outline-danger" title="Delete"
                  onclick="deleteDepartment(${row.id}, '${String(row.code ?? '').replace(/'/g, "\\'")}', '${String(row.name ?? '').replace(/'/g, "\\'")}')">
            <i class="fas fa-trash"></i>
          </button>
        ` : ''}
      `;

      return [
        `${row.id}`,
        `${row.code ?? ''}`,
        `${row.name ?? ''}`,
        headName,
        actions
      ];
    });

    departmentTable.rows.add(rows).draw();
  }
}

function parseHead(users) {
  const $dropdown = $('#departmentForm select[name="headid"]');
  $dropdown.empty();
  $dropdown.append('<option value="">-- Select Head --</option>');

  $.each(users, function (_, user) {
    const fullname = user.fullname || user.username || user.uname || 'No Name';
    $dropdown.append(`<option value="${user.id}">${fullname}</option>`);
  });
}

function openDepartmentModal(dept = null) {
  $('#departmentForm')[0].reset();

  if (dept) {
    $('#departmentModalTitle').text('Update Department');
    $('#departmentModalSubmit').html('<i class="fas fa-save me-1"></i> Update Department');

    $('#departmentForm input[name="id"]').val(dept.id);
    $('#departmentForm input[name="code"]').val(dept.code);
    $('#departmentForm input[name="name"]').val(dept.name);
    $('#departmentForm select[name="headid"]').val(dept.headid || '');
  } else {
    $('#departmentModalTitle').text('Add Department');
    $('#departmentModalSubmit').html('<i class="fas fa-save me-1"></i> Save Department');
    $('#departmentForm input[name="id"]').val('');
    $('#departmentForm select[name="headid"]').val('');
  }

  $('#departmentModal').modal('show');
}

function deleteDepartment(id, code = '', name = '') {
  Swal.fire({
    icon: 'warning',
    title: 'Delete Department?',
    html: `
      <div class="text-start">
        <div><strong>Code:</strong> ${code || '-'}</div>
        <div><strong>Department:</strong> ${name || '-'}</div>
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
      url: window.departmentRoutes.delete,
      data: { id: id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            text: res.message || 'Department deleted.',
            timer: 2000,
            showConfirmButton: false
          });

          load_Department();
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

window.openDepartmentModal = openDepartmentModal;
window.deleteDepartment = deleteDepartment;